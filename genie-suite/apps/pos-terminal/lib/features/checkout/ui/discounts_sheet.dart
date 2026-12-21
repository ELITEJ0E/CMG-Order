import 'dart:math' as math;

import 'package:flutter/rendering.dart' show OverflowBoxFit;
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/checkout/domain/discount_offers.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/members/ui/find_member_flow.dart';
import 'package:pos_terminal/features/members/ui/member_parts.dart';
import 'package:pos_terminal/features/members/ui/member_words.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';

/// Opens the Member & Benefits sheet (e09) for order [orderId], from the
/// bill's Discounts & vouchers. Its toasts sit over Checkout's console.
///
/// A discount that needs a manager closes the sheet for the approval, as
/// the prototype's one overlay does: approved, the discount applies and the
/// sheet comes back with it on (no toast, the chip says it); cancelled,
/// both are gone. Find member closes it too, and it comes back after.
Future<void> showDiscountsSheet(
  BuildContext context,
  WidgetRef ref,
  String orderId,
) async {
  final toast = CheckoutScope.of(context).toast;
  final l10n = context.l10n;
  while (true) {
    if (!context.mounted) return;
    final asked = await showPosDialog<SheetExit>(
      context: context,
      builder: (_) => DiscountsSheet(orderId: orderId, toast: toast),
    );
    if (asked == null || !context.mounted) return;
    final order = ref.read(bookOrderProvider(orderId)).value;
    if (order == null) return;
    if (asked is! ApprovalAsked) {
      await showFindMember(
        context,
        source: TicketSource.of(order),
        orderId: orderId,
        member: TicketMember.of(order.member),
        toast: toast,
      );
      if (!context.mounted) return;
      continue;
    }
    final offer = asked.offer;
    final permission = offer.permission;
    if (permission == null) return;
    final approved = await requestApproval(
      context,
      permission,
      what: l10n.discountApprovalWhat(offer.discount.name, order.displayNumber),
      approveLabel: l10n.discountApprove,
    );
    if (approved == null) return;
    final source = TicketSource.of(order);
    try {
      await ref
          .read(ticketControllerProvider(source).notifier)
          .applyDiscount(
            orderId,
            offer.id,
            approval: CommandApproval(approved.approverId, permission),
          );
    } on CommandRejected catch (refused) {
      toast(l10n.orderRefused(refused.code), tone: ToastTone.failure);
    }
  }
}

/// What the sheet closes for, when not for good.
sealed class SheetExit {
  const new();
}

/// [offer] needs a manager's approval.
final class ApprovalAsked extends SheetExit {
  const new(this.offer);

  final DiscountOffer offer;
}

final class MemberAsked extends SheetExit {
  const new();
}

/// The sheet's tabs. Vouchers & Points waits for the CDP to serve them.
enum _SheetTab { discounts, partner }

/// The Member & Benefits sheet (`.sheet.k64`): 640 wide, 24 from the top,
/// at most min(680, height − 48) tall, radius 20, a 1px outline: the member
/// strip, the Discounts and Partner tabs, the applied chips, the bill and
/// item discounts, and the footer's
/// savings and Done. Apply on a discount that needs a manager pops an
/// [ApprovalAsked], and Find member or Switch a [MemberAsked], for
/// [showDiscountsSheet] to ask.
class DiscountsSheet extends ConsumerStatefulWidget {
  const new({required this.orderId, required this.toast, super.key});

  final String orderId;
  final void Function(String text, {ToastTone tone}) toast;

  static const width = 640.0;
  static const maxHeight = 680.0;

  @override
  ConsumerState<DiscountsSheet> createState() => _DiscountsSheetState();
}

class _DiscountsSheetState extends ConsumerState<DiscountsSheet> {
  _SheetTab _tab = _SheetTab.discounts;

  /// `.k-mb-card`'s outline and shadow.
  static const _outline = Color(0x1F0F172A);
  static const _shadow = [
    BoxShadow(
      color: Color(0x7A0F172A),
      offset: Offset(0, 28),
      blurRadius: 64,
      spreadRadius: -16,
    ),
  ];

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final orderId = widget.orderId;
    final order = ref.watch(bookOrderProvider(orderId)).value;
    final catalog = ref.watch(catalogProvider).value;
    final device = ref.watch(deviceSessionProvider).value;
    final staff = ref.watch(signedInStaffProvider);
    final now = ref.watch(wallClockProvider).value ?? ref.read(clockProvider)();
    final offers = order == null || catalog == null || device == null
        ? null
        : DiscountOffers.of(
            catalog: catalog,
            order: order,
            now: now,
            timezone: device.outletTimezone,
            holds: (permission) => staff?.holds(permission) ?? false,
          );
    final radius = BorderRadius.circular(tokens.radii.sheet);

    return KeyboardLift(
      margin: EdgeInsets.zero,
      child: LayoutBuilder(
        builder: (context, constraints) => Align(
          alignment: Alignment.topCenter,
          child: Padding(
            padding: const EdgeInsets.only(top: 24),
            child: ConstrainedBox(
              constraints: BoxConstraints(
                maxWidth: math.min(
                  DiscountsSheet.width,
                  constraints.maxWidth - 48,
                ),
                maxHeight: math.min(
                  DiscountsSheet.maxHeight,
                  constraints.maxHeight - 48,
                ),
              ),
              child: Container(
                // The outline insets the content (a Container pads by its
                // border), as CSS's border does.
                decoration: BoxDecoration(
                  color: tokens.colors.surface,
                  borderRadius: radius,
                  border: Border.all(color: _outline),
                  boxShadow: _shadow,
                ),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(tokens.radii.sheet - 1),
                  child: order == null || offers == null
                      ? const SizedBox(width: DiscountsSheet.width, height: 200)
                      : _Body(
                          order: order,
                          offers: offers,
                          tab: _tab,
                          onTab: (tab) => setState(() => _tab = tab),
                          onApply: _apply,
                          onRemove: _remove,
                          onFindMember: _findMember,
                        ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  /// The ticket the order is on: a table's order on its table's.
  TicketSource get _source =>
      switch (ref.read(bookOrderProvider(widget.orderId)).value) {
        final order? => TicketSource.of(order),
        null => const TakeawayTicket(),
      };

  /// In training the sheet stays, with the reason in a toast.
  void _findMember() {
    if (trainingBlocks(context, toast: widget.toast)) return;
    Navigator.of(context).pop(const MemberAsked());
  }

  Future<void> _apply(DiscountOffer offer) async {
    if (offer.needsApproval && offer.permission != null) {
      Navigator.of(context).pop(ApprovalAsked(offer));
      return;
    }
    final ticket = ref.read(ticketControllerProvider(_source).notifier);
    await _run(() => ticket.applyDiscount(widget.orderId, offer.id));
  }

  Future<void> _remove(DiscountOffer offer) {
    final ticket = ref.read(ticketControllerProvider(_source).notifier);
    return _run(() => ticket.removeDiscount(widget.orderId, offer.id));
  }

  Future<void> _run(Future<Object?> Function() action) async {
    final l10n = context.l10n;
    try {
      await action();
    } on CommandRejected catch (refused) {
      widget.toast(l10n.orderRefused(refused.code), tone: ToastTone.failure);
    }
  }
}

class _Body extends ConsumerWidget {
  const new({
    required this.order,
    required this.offers,
    required this.tab,
    required this.onTab,
    required this.onApply,
    required this.onRemove,
    required this.onFindMember,
  });

  final OrderDocument order;
  final DiscountOffers offers;
  final _SheetTab tab;
  final ValueChanged<_SheetTab> onTab;
  final ValueChanged<DiscountOffer> onApply;
  final ValueChanged<DiscountOffer> onRemove;
  final VoidCallback onFindMember;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final applied = offers.applied;
    final fixed = order.holdsPayment;

    Widget section(String heading, String? note, List<DiscountOffer> rows) =>
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              children: [
                Text(
                  heading,
                  style: tokens.text.sm.bold.body.copyWith(color: c.ink),
                ),
                if (note != null) ...[
                  const SizedBox(width: 8),
                  Flexible(
                    child: Text(
                      note,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
                    ),
                  ),
                ],
              ],
            ),
            for (final offer in rows) ...[
              const SizedBox(height: 8),
              _OfferRow(
                offer: offer,
                onApply: () => onApply(offer),
                onRemove: () => onRemove(offer),
              ),
            ],
          ],
        );

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Head(order: order, onFindMember: onFindMember),
        Padding(
          padding: const EdgeInsets.fromLTRB(24, 16, 24, 0),
          child: Align(
            alignment: Alignment.centerLeft,
            child: _TabBar(
              labels: [l10n.discountTab, l10n.discountPartnerTab],
              selected: tab.index,
              onSelect: (i) => onTab(_SheetTab.values[i]),
            ),
          ),
        ),
        if (applied.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(24, 12, 24, 0),
            child: Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final offer in applied)
                  _AppliedChip(
                    name: offer.discount.name,
                    onRemove: offer.canRemove ? () => onRemove(offer) : null,
                  ),
              ],
            ),
          ),
        // `.k-mb-body` scrolls without a mask (e09 cuts the last row).
        Flexible(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(24, 16, 24, 16),
            child: switch (tab) {
              _SheetTab.discounts => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (offers.bill.isNotEmpty)
                    section(
                      l10n.discountBillHeading,
                      l10n.discountBillNote,
                      offers.bill,
                    ),
                  if (offers.bill.isNotEmpty && offers.item.isNotEmpty)
                    const SizedBox(height: 16),
                  if (offers.item.isNotEmpty)
                    section(l10n.discountItemHeading, null, offers.item),
                ],
              ),
              // Partner vouchers need a partner list and serial checks no
              // contract has yet: `.k64-emp` says so.
              _SheetTab.partner => Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 16,
                  vertical: 12,
                ),
                decoration: BoxDecoration(
                  color: CheckoutColors.tray,
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Text(
                  l10n.discountPartnerNotYet,
                  style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
                ),
              ),
            },
          ),
        ),
        // `.k-mb-foot`: 16 around Done's 48; its lip hangs outside in CSS,
        // so it takes 4 of the bottom 16, and the text centres on the face.
        Container(
          padding: const EdgeInsets.fromLTRB(24, 16, 24, 12),
          decoration: BoxDecoration(
            border: Border(top: BorderSide(color: c.lineDialog)),
          ),
          child: Row(
            children: [
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.only(bottom: 4),
                  child: fixed
                      ? Text(
                          l10n.discountFixed,
                          style: tokens.text.xs.body.copyWith(
                            color: c.inkSubtle,
                          ),
                        )
                      : applied.isEmpty
                      ? Text(
                          // Not for a Tenant without members, nor once the
                          // order has one.
                          ref.watch(membersOnProvider) && order.member == null
                              ? l10n.discountMemberHelp
                              : '',
                          style: tokens.text.xs.body.copyWith(
                            color: c.inkSubtle,
                          ),
                        )
                      : Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              l10n.discountTotalSavings,
                              style: tokens.text.xs.body.copyWith(
                                color: c.inkMuted,
                              ),
                            ),
                            Text(
                              '−${formatRinggit(offers.savings)}',
                              style: tokens.text.md.bold.body.tabular.copyWith(
                                color: c.positive,
                              ),
                            ),
                          ],
                        ),
                ),
              ),
              const SizedBox(width: 16),
              PosButton(
                label: l10n.discountDone,
                variant: PosButtonVariant.primary,
                keycap: true,
                onPressed: () => Navigator.of(context).pop(),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// `.k-mb-top`: the order's member, with their tier and points, and Switch;
/// or "No member" over the hint and Find member. Either opens Find member
/// ([onFindMember]). A Tenant without the CDP has the sheet's title alone.
class _Head extends ConsumerWidget {
  const new({required this.order, required this.onFindMember});

  final OrderDocument order;
  final VoidCallback onFindMember;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final on = ref.watch(membersOnProvider);
    final member = on ? TicketMember.of(order.member) : null;
    final profile = profileOf(member, ref.watch(knownMembersProvider));
    final points = ref.watch(pointsShownProvider);

    final (String name, String? line) = switch (member) {
      _ when !on => (l10n.checkoutDiscounts, null),
      null => (l10n.discountNoMember, l10n.discountFindMemberHint),
      SavedNumber() => (l10n.memberNumberSaved, l10n.memberAddedOncePaid),
      LinkedTicketMember() when profile == null => (l10n.memberLinked, null),
      LinkedTicketMember() => (
        l10n.memberName(profile!),
        points ? l10n.memberPointsOf(profile) : null,
      ),
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 16),
      decoration: const BoxDecoration(
        color: CheckoutColors.tray,
        border: Border(bottom: BorderSide(color: Color(0xFFE2E7F2))),
      ),
      child: Row(
        children: [
          if (on) ...[
            // `.k64 .k-mb-av`, the latest layer's: #E5EAF3, ink.
            MemberAvatar(initials: memberInitials(profile)),
            const SizedBox(width: 12),
          ],
          Expanded(
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 44),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.center,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Semantics(
                    header: !on,
                    child: NameAndTag(
                      height: 24,
                      name: Text(
                        name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: tokens.text.md.bold
                            .lineHeight(24 / 18)
                            .copyWith(color: c.ink),
                      ),
                      tag: switch (profile?.tier) {
                        null => null,
                        // Taller than the name's line, not stretching it.
                        final tier => OverflowBox(
                          minHeight: 0,
                          maxHeight: 40,
                          fit: OverflowBoxFit.deferToChild,
                          child: TierTag(tier: tier),
                        ),
                      },
                    ),
                  ),
                  if (line != null)
                    Text(
                      line,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: tokens.text.xs
                          .lineHeight(20 / 14)
                          .copyWith(color: c.inkSubtle),
                    ),
                ],
              ),
            ),
          ),
          const SizedBox(width: 12),
          if (on) ...[
            if (member == null)
              PosButton(
                label: l10n.discountFindMember,
                size: PosButtonSize.sm,
                variant: PosButtonVariant.tonal,
                onPressed: onFindMember,
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(LucideIcons.search, size: 16),
                    const SizedBox(width: 8),
                    Text(l10n.discountFindMember),
                  ],
                ),
              )
            else
              PosButton(
                label: l10n.memberSwitch,
                size: PosButtonSize.sm,
                variant: PosButtonVariant.tonal,
                onPressed: onFindMember,
              ),
            const SizedBox(width: 12),
          ],
          const DialogCloseButton(),
        ],
      ),
    );
  }
}

/// The tab bar (`.k-oh-seg`): Discounts and Partner; the open tab white, the
/// others flat in ink2.
/// No counts: they count what a member can use, hidden at 0.
class _TabBar extends StatelessWidget {
  const new({
    required this.labels,
    required this.selected,
    required this.onSelect,
  });

  final List<String> labels;
  final int selected;
  final ValueChanged<int> onSelect;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: CheckoutColors.track,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          for (final (i, label) in labels.indexed) ...[
            if (i > 0) const SizedBox(width: 4),
            Semantics(
              selected: i == selected,
              button: true,
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () => onSelect(i),
                child: Container(
                  height: 40,
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  decoration: i == selected
                      ? BoxDecoration(
                          color: c.surface,
                          borderRadius: BorderRadius.circular(8),
                          boxShadow: const [
                            BoxShadow(
                              color: Color(0x1F0F172A),
                              offset: Offset(0, 1),
                              blurRadius: 3,
                            ),
                          ],
                        )
                      : null,
                  child: Center(
                    widthFactor: 1,
                    child: Text(
                      label,
                      style: tokens.text.sm.bold.copyWith(
                        color: i == selected ? c.ink : CheckoutColors.ink2,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// An applied discount (`.k-mb-chip`): emerald, a check, the name and its
/// own remove.
class _AppliedChip extends StatelessWidget {
  const new({required this.name, required this.onRemove});

  final String name;
  final VoidCallback? onRemove;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return Container(
      height: 32,
      padding: EdgeInsets.only(left: 12, right: onRemove == null ? 12 : 0),
      decoration: BoxDecoration(
        color: c.positiveSoft,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(LucideIcons.check, size: 16, color: c.positive),
          const SizedBox(width: 8),
          Text(name, style: tokens.text.xs.bold.copyWith(color: c.positive)),
          if (onRemove != null)
            Semantics(
              button: true,
              label: l10n.discountRemoveNamed(name),
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: onRemove,
                child: SizedBox(
                  width: 32,
                  height: 32,
                  child: Icon(LucideIcons.x, size: 16, color: c.positive),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// A discount (`.k-ben-row`): a tag icon, the name over its terms, then
/// Apply, Remove or Locked. At least 64 tall, radius 14, a 1.5 border;
/// emerald when applied, faded when locked.
class _OfferRow extends StatelessWidget {
  const new({
    required this.offer,
    required this.onApply,
    required this.onRemove,
  });

  final DiscountOffer offer;
  final VoidCallback onApply;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final on = offer.state == OfferState.applied;
    final locked =
        offer.state == OfferState.lockedDay ||
        offer.state == OfferState.lockedNoItem;
    final warn = offer.state == OfferState.lockedNoItem;

    final Widget action;
    if (on) {
      action = PosButton(
        label: l10n.discountRemove,
        size: PosButtonSize.sm,
        variant: PosButtonVariant.tonal,
        padding: 12,
        onPressed: offer.canRemove ? onRemove : null,
      );
    } else if (locked) {
      action = CheckoutPill(
        label: l10n.discountLocked,
        background: CheckoutColors.track,
      );
    } else {
      action = PosButton(
        label: l10n.discountApply,
        size: PosButtonSize.sm,
        padding: 12,
        onPressed: offer.canApply ? onApply : null,
      );
    }

    return Container(
      constraints: const BoxConstraints(minHeight: 64),
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      decoration: BoxDecoration(
        color: on
            ? const Color(0xFFF2FBF7)
            : locked
            ? const Color(0xFFF8FAFD)
            : c.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: on
              ? c.positive
              : locked
              ? const Color(0xFFE5EAF3)
              : const Color(0xFFDCE2EE),
          width: 1.5,
        ),
      ),
      child: Row(
        children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
              color: on
                  ? c.positiveSoft
                  : locked
                  ? CheckoutColors.track
                  : const Color(0xFFF1F4FA),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(
              LucideIcons.tag,
              size: 20,
              color: on
                  ? c.positive
                  : locked
                  ? c.inkSubtle
                  : CheckoutColors.ink2,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                // `.k64-nm b` and `.k64-ln`: line height 1.35; a locked
                // row's name in ink2 (`.k64-row.locked` is not faded).
                Text(
                  offer.discount.name,
                  style: tokens.text.sm.bold
                      .lineHeight(1.35)
                      .copyWith(color: locked ? CheckoutColors.ink2 : c.ink),
                ),
                Text(
                  _line(l10n, offer),
                  style: (warn ? tokens.text.xs.bold : tokens.text.xs)
                      .lineHeight(1.35)
                      .copyWith(color: warn ? c.attentionInk : c.inkSubtle),
                ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          action,
        ],
      ),
    );
  }

  /// The row's line: a bill discount's terms, an item discount's
  /// description, or why it is locked.
  static String _line(AppLocalizations l10n, DiscountOffer offer) {
    final discount = offer.discount;
    switch (offer.state) {
      case OfferState.lockedDay:
        return l10n.discountOnlyOn(_days(l10n, offer.days));
      case OfferState.lockedNoItem:
        return l10n.discountNeedsItem(offer.categoryName ?? '');
      case OfferState.ready:
      case OfferState.applied:
        break;
    }
    if (!offer.isBill && discount.description != null) {
      return discount.description!;
    }
    final percent = discount.percentBp;
    final cap = discount.cap;
    final terms = percent != null
        ? cap != null
              ? l10n.discountPercentOffMax(
                  formatPercent(Rate.basisPoints(percent)),
                  formatRinggit(Money.sen(cap)),
                )
              : l10n.discountPercentOff(
                  formatPercent(Rate.basisPoints(percent)),
                )
        : l10n.discountAmountOff(
            formatRinggit(Money.sen(discount.amount ?? 0)),
          );
    return offer.permission == null ? terms : l10n.discountNeedsApproval(terms);
  }

  /// "Tuesdays", "Tuesdays and Thursdays", "Mondays, Tuesdays and
  /// Fridays" (ISO weekdays, 1 is Monday).
  static String _days(AppLocalizations l10n, List<int> days) {
    final names = [
      for (final day in [...days]..sort())
        switch (day) {
          1 => l10n.discountMondays,
          2 => l10n.discountTuesdays,
          3 => l10n.discountWednesdays,
          4 => l10n.discountThursdays,
          5 => l10n.discountFridays,
          6 => l10n.discountSaturdays,
          _ => l10n.discountSundays,
        },
    ];
    if (names.length < 2) return names.join();
    return l10n.discountDaysAnd(
      names.sublist(0, names.length - 1).join(', '),
      names.last,
    );
  }
}

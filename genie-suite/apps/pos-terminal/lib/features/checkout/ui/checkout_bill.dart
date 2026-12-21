import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';
import 'package:pos_terminal/features/checkout/ui/bill_row.dart';
import 'package:pos_terminal/features/checkout/ui/check_items.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';
import 'package:pos_terminal/features/checkout/ui/discounts_sheet.dart';
import 'package:pos_terminal/features/checkout/ui/share_checks_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/split_words.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/members/ui/member_parts.dart';
import 'package:pos_terminal/features/members/ui/member_words.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_flow.dart';

/// Checkout's bill (`.k60-bill`): the order's header, its lines, the
/// totals and the footer's Discounts & vouchers and Tax invoice. While a
/// split by item is set up the items no check has are in their place (e28);
/// while a check is being paid the lines and totals are that check's (e29).
class CheckoutBill extends ConsumerWidget {
  const new({required this.order, required this.catalog, super.key});

  final OrderDocument order;
  final Catalog catalog;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(checkoutControllerProvider(order.id));
    final stage = CheckoutStage.of(order, state);
    return CheckoutPanel(
      shadow: CheckoutPanel.billShadow,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _Header(order: order),
          if (order.note.isNotEmpty) _Note(note: order.note),
          ...switch (stage) {
            SetUp(:final setup) when setup.mode == SplitMode.item => [
              Expanded(child: _items(context, ref, setup)),
            ],
            _ => _bill(_checkOf(stage)),
          },
        ],
      ),
    );
  }

  /// The check [stage] is taking money for; null for any other bill, and
  /// for a split stored without its checks' bills.
  _PayingCheck? _checkOf(CheckoutStage stage) {
    if (stage is! PayPart || stage.target.mode != SplitMode.item) return null;
    final partId = stage.target.partId;
    final view = partId == null ? null : SplitView.of(order)?.part(partId);
    final part = order.split!.parts.where((part) => part.id == partId);
    final bill = part.firstOrNull?.bill;
    if (view == null || bill == null) return null;
    return (view: view, part: part.first, bill: bill);
  }

  List<OrderLine> get _kept => [
    for (final line in order.lines)
      if (line.status != LineStatus.voided) line,
  ];

  List<Widget> _bill(_PayingCheck? check) {
    final held = check == null ? null : _linesOf(check);
    return [
      Expanded(
        child: ScrollFade(
          child: ListView(
            padding: EdgeInsets.zero,
            children: [
              if (held != null)
                for (final (index, (line, share)) in held.indexed)
                  BillRow(
                    line: line,
                    share: _partOf(line, share),
                    ruled: index < held.length - 1,
                  )
              else
                for (final (index, line) in _kept.indexed)
                  BillRow(line: line, ruled: index < _kept.length - 1),
            ],
          ),
        ),
      ),
      _Totals(order: order, catalog: catalog, check: check),
      _Footer(order: order, catalog: catalog),
    ];
  }

  /// What [check] holds, in the order's own order.
  List<(OrderLine, SplitPartLine)> _linesOf(_PayingCheck check) => [
    for (final line in order.lines)
      if (line.status != LineStatus.voided)
        for (final share in check.part.lines)
          if (share.lineId == line.id) (line, share),
  ];

  /// [share] of [line], against the line's weight on every check.
  LinePart _partOf(OrderLine line, SplitPartLine share) {
    final total = [
      for (final part in order.split!.parts)
        for (final each in part.lines)
          if (each.lineId == line.id) each.weight,
    ].fold(0, (sum, weight) => sum + weight);
    final units = line.quantity * share.weight;
    return (
      quantity: shareText(
        quantity: line.quantity,
        weight: share.weight,
        total: total,
      ),
      units: units % total == 0 ? units ~/ total : 1,
      amount: share.gross,
    );
  }

  Widget _items(BuildContext context, WidgetRef ref, SplitSetup setup) {
    final controller = ref.read(checkoutControllerProvider(order.id).notifier);
    return CheckItems(
      order: order,
      setup: setup,
      onPick: controller.pickUnit,
      onShare: () async {
        final checks = await showShareChecksDialog(
          context,
          units: [
            for (final line in order.lines)
              for (final unit in setup.picked)
                if (unit.lineId == line.id) line.unitPrice,
          ],
          checks: setup.checks.count,
        );
        if (checks != null && context.mounted) controller.sharePicked(checks);
      },
    );
  }
}

/// The check being paid: where it stands, what it holds and its bill.
typedef _PayingCheck = ({SplitPartView view, SplitPart part, BillTotals bill});

/// `.k-co3-th`: back, "Order T1-0421" over "Takeaway" (a table's: "Table
/// T3" over "4 guests", e34), and Split bill, or the split's tag; padded
/// 12 16 over a hairline.
class _Header extends ConsumerWidget {
  const new({required this.order});

  final OrderDocument order;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final scope = CheckoutScope.of(context);
    final table = switch (order.tableId) {
      final tableId? => l10n.tableTitle(ref.watch(floorViewProvider), tableId),
      null => null,
    };
    final tag = l10n.splitTag(
      order,
      ref.watch(checkoutControllerProvider(order.id)),
    );
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      decoration: const BoxDecoration(
        border: Border(bottom: BorderSide(color: CheckoutColors.hairline)),
      ),
      child: Row(
        children: [
          Semantics(
            button: true,
            label: table == null
                ? l10n.checkoutBack
                : l10n.checkoutBackToTable(table),
            child: GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTap: () => CheckoutScope.back(context, order),
              child: Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: c.surfaceTonal,
                  shape: BoxShape.circle,
                ),
                child: Icon(
                  LucideIcons.chevronLeft,
                  size: tokens.sizes.icon,
                  color: c.ink,
                ),
              ),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Semantics(
                  header: true,
                  child: Text(
                    table ?? l10n.checkoutOrderTitle(order.displayNumber),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.md.heavy
                        .lineHeight(1.3)
                        .copyWith(color: c.ink),
                  ),
                ),
                _orderLine(
                  l10n,
                  ref,
                  tokens.text.xs.body.copyWith(color: c.inkSubtle),
                ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          if (tag != null)
            _SplitTag(label: tag)
          else
            PosButton(
              label: l10n.checkoutSplitBill,
              size: PosButtonSize.sm,
              variant: PosButtonVariant.tonal,
              padding: 16,
              // A payment fixes how the bill is paid.
              onPressed: order.holdsPayment ? null : scope.openSplit,
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Icon(LucideIcons.split, size: 16),
                  const SizedBox(width: 8),
                  Text(l10n.checkoutSplitBill),
                ],
              ),
            ),
        ],
      ),
    );
  }

  /// "Takeaway" or "4 guests", then the member: "Takeaway, Farah Z. (Gold)",
  /// on two lines if it must.
  Widget _orderLine(AppLocalizations l10n, WidgetRef ref, TextStyle style) {
    final line = order.tableId == null
        ? l10n.checkoutTakeaway
        : l10n.checkoutGuests(order.guests ?? 0);
    final member = TicketMember.of(order.member);
    if (member == null || !ref.watch(membersOnProvider)) {
      return Text(line, style: style);
    }
    final known = profileOf(member, ref.watch(knownMembersProvider));
    if (known == null) {
      final words = member is SavedNumber
          ? l10n.memberNumberSaved
          : l10n.memberLinked;
      return Text(l10n.memberCheckout(line, words), style: style);
    }
    return NameInText(
      name: l10n.memberName(known),
      text: (name) =>
          l10n.memberCheckout(line, l10n.memberTitle(name, known.tier)),
      style: style,
    );
  }
}

/// What the bill is split into, in Split bill's place (e07): 32 tall, not a
/// button.
class _SplitTag extends StatelessWidget {
  const new({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      height: 32,
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(
        color: CheckoutColors.track,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(LucideIcons.split, size: 16, color: tokens.colors.inkSubtle),
          const SizedBox(width: 6),
          Text(
            label,
            maxLines: 1,
            style: tokens.text.xs.bold.copyWith(color: CheckoutColors.ink2),
          ),
        ],
      ),
    );
  }
}

/// The order's note (e21): 14 bold amber on a faint amber fill, 40 tall at
/// least.
class _Note extends StatelessWidget {
  const new({required this.note});

  final String note;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Container(
      constraints: const BoxConstraints(minHeight: 40),
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      decoration: const BoxDecoration(
        color: Color(0xFFFFFCF2),
        border: Border(bottom: BorderSide(color: CheckoutColors.hairline)),
      ),
      child: Row(
        children: [
          Icon(LucideIcons.pencil, size: 16, color: c.attentionInk),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              note,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: tokens.text.xs.bold.body.copyWith(color: c.attentionInk),
            ),
          ),
        ],
      ),
    );
  }
}

/// `.k-co3-tot`: Subtotal, each discount in green, the charges, then the
/// Total over a rule; while a payment is held, Paid so far and Left to pay.
/// With a [check] all of it is that check's, its discounts in one row.
class _Totals extends StatelessWidget {
  const new({required this.order, required this.catalog, this.check});

  final OrderDocument order;
  final Catalog catalog;
  final _PayingCheck? check;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final check = this.check;
    final bill = check?.bill ?? order.bill;
    final held = check == null
        ? order.holdsPayment
        : check.view.payments.isNotEmpty;
    final charges = catalog.charges;
    final serviceRate = formatPercent(charges.serviceChargeRate);
    // A table's takeaway lines carry no service charge (e21).
    final dineInOnly =
        order.type == OrderType.dineIn &&
        order.lines.any(
          (line) =>
              line.takeaway &&
              line.status != LineStatus.voided &&
              (check == null ||
                  check.part.lines.any((share) => share.lineId == line.id)),
        );
    final text = tokens.text.sm.body;

    Widget row(String label, String amount, {Color? color, bool bold = false}) {
      final style = (bold ? text.bold : text).copyWith(color: color ?? c.ink);
      return ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 24),
        child: Row(
          children: [
            Expanded(
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: style,
              ),
            ),
            const SizedBox(width: 8),
            Text(amount, style: style.bold.tabular),
          ],
        ),
      );
    }

    final rows = <Widget>[
      row(l10n.orderSubtotal, formatRinggit(bill.gross)),
      if (check == null)
        for (final discount in order.discounts)
          row(
            discount.name,
            '−${formatRinggit(discount.taken)}',
            color: c.positive,
          )
      else if (bill.discount.isPositive)
        row(
          l10n.splitDiscountsShare,
          '−${formatRinggit(bill.discount)}',
          color: c.positive,
        ),
      if (bill.serviceCharge != Money.zero)
        row(
          dineInOnly
              ? l10n.tableTicketServiceChargeDineIn(serviceRate)
              : l10n.orderServiceCharge(serviceRate),
          formatRinggit(bill.serviceCharge),
        ),
      if (bill.tax != Money.zero || charges.taxOnTakeaway)
        row(
          l10n.orderTax(formatPercent(charges.taxRate)),
          formatRinggit(bill.tax),
        ),
    ];

    return Container(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      decoration: const BoxDecoration(
        color: CheckoutColors.totals,
        border: Border(top: BorderSide(color: CheckoutColors.hairline)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (index, each) in rows.indexed) ...[
            if (index > 0) const SizedBox(height: 4),
            each,
          ],
          const SizedBox(height: 8),
          // `.k60-ttl`: margin-top 4 (with the gap 4 above), padding-top 8,
          // a #DCE2EE rule.
          Container(
            padding: const EdgeInsets.only(top: 8),
            decoration: const BoxDecoration(
              border: Border(top: BorderSide(color: CheckoutColors.totalRule)),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    check == null
                        ? l10n.checkoutTotal
                        : l10n.splitCheckTotal(check.view.number),
                    style: tokens.text.md.heavy.body.copyWith(color: c.ink),
                  ),
                ),
                Text(
                  formatRinggit(bill.total),
                  style: tokens.text.lg.heavy.tabular
                      .lineHeight(1.2)
                      .copyWith(color: c.ink),
                ),
              ],
            ),
          ),
          if (held) ...[
            const SizedBox(height: 4),
            row(
              l10n.checkoutPaidSoFar,
              formatRinggit(
                check == null
                    ? order.settledNet
                    : order.partPaid(check.part.id),
              ),
              color: c.positive,
            ),
            const SizedBox(height: 4),
            row(
              l10n.checkoutLeftToPay,
              formatRinggit(check?.view.left ?? PaymentDraft.leftOf(order)),
              bold: true,
            ),
          ],
        ],
      ),
    );
  }
}

/// `.k-co3-foot`: Discounts & vouchers (with the count of discounts ready
/// to apply) and Tax invoice; padded 12 16 over a hairline.
class _Footer extends ConsumerWidget {
  const new({required this.order, required this.catalog});

  final OrderDocument order;
  final Catalog catalog;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final scope = CheckoutScope.of(context);
    final label = tokens.text.sm.bold.copyWith(color: c.ink);
    // For the whole order, also in a split (call 3); hidden where the outlet
    // issues none: Discounts takes the row.
    final entry = watchTaxInvoiceEntry(ref, order);
    final asked = watchTaxInvoiceView(ref, order)?.asked ?? false;

    return Container(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      decoration: const BoxDecoration(
        border: Border(top: BorderSide(color: CheckoutColors.hairline)),
      ),
      child: Row(
        children: [
          Expanded(
            child: PosButton(
              label: l10n.checkoutDiscounts,
              size: PosButtonSize.sm,
              variant: PosButtonVariant.tonal,
              padding: 12,
              expand: true,
              onPressed: () => showDiscountsSheet(context, ref, order.id),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  const Icon(LucideIcons.tag, size: 16),
                  const SizedBox(width: 8),
                  Flexible(
                    child: Text(
                      l10n.checkoutDiscounts,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: label,
                    ),
                  ),
                ],
              ),
            ),
          ),
          if (entry != TaxInvoiceEntry.hidden) ...[
            const SizedBox(width: 8),
            PosButton(
              // Once asked for, the icon is a tick and the screen reader
              // says so; the words stay, so nothing moves (call 16).
              label: asked ? l10n.taxInvoiceRequested : l10n.checkoutTaxInvoice,
              size: PosButtonSize.sm,
              variant: PosButtonVariant.tonal,
              padding: 12,
              onPressed: () =>
                  showTaxInvoice(context, ref, order, toast: scope.toast),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    asked ? LucideIcons.circleCheck : LucideIcons.receiptText,
                    size: 16,
                  ),
                  const SizedBox(width: 8),
                  Text(l10n.checkoutTaxInvoice, style: label),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

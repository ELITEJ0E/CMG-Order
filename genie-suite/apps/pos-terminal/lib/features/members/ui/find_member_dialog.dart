import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/approval_card.dart';
import 'package:pos_terminal/core/widgets/keypad_card.dart';
import 'package:pos_terminal/core/widgets/pin_pad.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_finder.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/members/domain/my_phone.dart';
import 'package:pos_terminal/features/members/ui/member_parts.dart';
import 'package:pos_terminal/features/members/ui/member_sign_up.dart';
import 'package:pos_terminal/features/members/ui/member_words.dart';

/// Find member (d01, d02): the number on a keypad, what is known of it on
/// the left, then the member linked; or, as a second step in the same card,
/// the number signed up or saved ([MemberSignUp]). [member] is the order's
/// now, which the dialog can remove. It pops a [MemberOutcome]; its × and
/// Cancel pop null and drop any call.
class FindMemberDialog extends ConsumerStatefulWidget {
  const new({required this.member, super.key});

  final TicketMember? member;

  static const width = 760.0;

  /// The same in every state and step.
  static const height = 477.0;

  /// The main button's least width.
  static const mainMinWidth = 248.0;

  @override
  ConsumerState<FindMemberDialog> createState() => _FindMemberDialogState();
}

class _FindMemberDialogState extends ConsumerState<FindMemberDialog> {
  final _form = MemberForm();

  late final MemberFinderProvider _finder = memberFinderProvider(
    onOrder: widget.member != null,
  );

  @override
  void dispose() {
    _form.dispose();
    super.dispose();
  }

  Future<void> _end(Future<MemberOutcome?> outcome) async {
    final ended = await outcome;
    if (ended != null && mounted) Navigator.of(context).pop(ended);
  }

  @override
  Widget build(BuildContext context) {
    // Another number is another customer.
    ref.listen(_finder.select((s) => s.digits), (_, _) => _form.clear());
    final finder = ref.watch(_finder);
    final finding = finder.step == MemberStep.find;
    return PopScope(
      // Android's back is the step's own Back.
      canPop: finding,
      onPopInvokedWithResult: (popped, _) {
        if (!popped) ref.read(_finder.notifier).back();
      },
      child: KeyboardLift(
        margin: EdgeInsets.zero,
        child: ApprovalCard(
          width: FindMemberDialog.width,
          child: SizedBox(
            height: FindMemberDialog.height,
            child: finding
                ? _find(context, finder)
                : MemberSignUp(
                    form: _form,
                    finder: finder,
                    onEmailChanged: ref.read(_finder.notifier).emailChanged,
                    onBack: ref.read(_finder.notifier).back,
                    onSubmit: (details) => unawaited(
                      _end(ref.read(_finder.notifier).submit(details)),
                    ),
                  ),
          ),
        ),
      ),
    );
  }

  Widget _find(BuildContext context, MemberFinderState finder) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final notifier = ref.read(_finder.notifier);
    final found = finder.found;
    void search() => unawaited(_end(notifier.search()));

    final (String label, VoidCallback? onMain) = switch (finder.status) {
      _ when finder.busy => (l10n.memberFinding, null),
      MemberStatus.found when found != null => (
        l10n.memberLink,
        () => Navigator.of(context).pop(MemberPicked(found)),
      ),
      MemberStatus.notFound => (l10n.memberCreate, notifier.openStep),
      MemberStatus.unavailable => (l10n.memberSaveNumber, notifier.openStep),
      _ => (l10n.memberFind, search),
    };

    return FindMemberLayout(
      title: l10n.memberFind,
      subtitle: l10n.memberFindSubtitle,
      left: _StatusSlot(finder: finder, member: widget.member),
      right: [
        MemberNumberBox(
          digits: finder.digits,
          error:
              finder.status == MemberStatus.tooShort ||
              finder.status == MemberStatus.notMobile,
        ),
        SizedBox(height: tokens.space.x4),
        PinKeypad(
          keyHeight: 52,
          enabled: !finder.busy,
          onDigit: notifier.key,
          onDelete: notifier.backspace,
          onClear: notifier.clear,
        ),
      ],
      footerHint: widget.member == null
          ? null
          : _RemoveMember(
              onPressed: () => Navigator.of(context).pop(const MemberDropped()),
            ),
      secondary: finder.status == MemberStatus.unavailable && !finder.busy
          ? (l10n.memberTryAgain, search)
          : (l10n.actionCancel, () => Navigator.of(context).pop()),
      mainLabel: label,
      onMain: onMain,
    );
  }
}

/// The card's frame for both steps: title and [left] on white, the mobile
/// number's [right] on the tint with the ×, and the footer.
class FindMemberLayout extends StatelessWidget {
  const new({
    required this.title,
    required this.subtitle,
    required this.left,
    required this.right,
    required this.secondary,
    required this.mainLabel,
    required this.onMain,
    super.key,
    this.footerHint,
  });

  final String title;
  final String subtitle;
  final Widget left;
  final List<Widget> right;
  final Widget? footerHint;

  /// The tonal button beside the main one.
  final (String, VoidCallback?) secondary;
  final String mainLabel;
  final VoidCallback? onMain;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final (secondaryLabel, onSecondary) = secondary;
    TextStyle lined(TextStyle style, double height) => style.copyWith(
      height: height,
      leadingDistribution: TextLeadingDistribution.even,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: SingleChildScrollView(
                  padding: EdgeInsets.all(tokens.space.x6),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Semantics(
                        header: true,
                        child: Text(
                          title,
                          style: lined(
                            tokens.text.lg.heavy.copyWith(color: c.ink),
                            1.15,
                          ),
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        subtitle,
                        style: lined(
                          tokens.text.sm.copyWith(color: c.inkMuted),
                          1.45,
                        ),
                      ),
                      const SizedBox(height: 24),
                      left,
                    ],
                  ),
                ),
              ),
              // As [KeypadCard]'s right panel: the label row is pulled up
              // and right by 8.
              Container(
                width: KeypadCard.panelWidth,
                decoration: const BoxDecoration(
                  color: ApprovalColors.panel,
                  border: Border(
                    left: BorderSide(color: ApprovalColors.panelEdge),
                  ),
                ),
                child: SingleChildScrollView(
                  padding: EdgeInsets.fromLTRB(
                    tokens.space.x6,
                    tokens.space.x6 - 8,
                    tokens.space.x6,
                    tokens.space.x6 - PosButton.keycapTravel,
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      SizedBox(
                        height: tokens.sizes.buttonSm,
                        child: Row(
                          children: [
                            Expanded(
                              child: Text(
                                l10n.memberMobile,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: lined(
                                  tokens.text.xs.bold.copyWith(
                                    color: c.inkMuted,
                                  ),
                                  1.45,
                                ),
                              ),
                            ),
                            Transform.translate(
                              offset: const Offset(8, 0),
                              child: DialogCloseButton(
                                // On the second step too, where Android's
                                // back only leaves the step.
                                onPressed: () => Navigator.of(context).pop(),
                              ),
                            ),
                          ],
                        ),
                      ),
                      SizedBox(height: tokens.space.x4),
                      ...right,
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
        ApprovalFooter(
          hint: footerHint,
          actions: [
            PosButton(
              label: secondaryLabel,
              variant: PosButtonVariant.tonal,
              padding: tokens.space.x6,
              onPressed: onSecondary,
            ),
            ConstrainedBox(
              constraints: const BoxConstraints(
                minWidth: FindMemberDialog.mainMinWidth,
              ),
              child: PosButton(
                label: mainLabel,
                variant: PosButtonVariant.primary,
                keycap: true,
                padding: tokens.space.x6,
                onPressed: onMain,
              ),
            ),
          ],
        ),
      ],
    );
  }
}

/// The mobile number as typed, "+60" and then [MyPhone]'s groups. A tap goes
/// back to the keypad when [onTap] is given.
class MemberNumberBox extends StatelessWidget {
  const new({required this.digits, super.key, this.error = false, this.onTap});

  final String digits;
  final bool error;
  final VoidCallback? onTap;

  /// An example number, behind an empty box.
  static const _example = '123456789';

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final empty = digits.isEmpty;
    return Semantics(
      label: context.l10n.memberMobile,
      value: empty ? null : '+60 ${MyPhone.format(digits)}',
      button: onTap != null,
      liveRegion: onTap == null,
      child: ExcludeSemantics(
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: onTap,
          child: Container(
            height: 52,
            padding: const EdgeInsets.symmetric(horizontal: 16.5),
            decoration: BoxDecoration(
              color: c.surface,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(
                color: error ? c.danger : ApprovalColors.choiceLine,
                width: 1.5,
              ),
            ),
            child: Row(
              children: [
                Text(
                  '+60',
                  style: tokens.text.md.heavy.tabular.copyWith(
                    color: c.inkMuted,
                    height: 1,
                  ),
                ),
                const SizedBox(width: 12),
                const SizedBox(
                  width: 1,
                  height: 28,
                  child: ColoredBox(color: ApprovalColors.panelEdge),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    MyPhone.format(empty ? _example : digits),
                    maxLines: 1,
                    style:
                        (empty
                                ? tokens.text.lg.bold.copyWith(
                                    color: MoneyValue.placeholder,
                                  )
                                : tokens.text.lg.heavy.tabular.copyWith(
                                    color: c.ink,
                                  ))
                            .copyWith(
                              letterSpacing: .56,
                              height: 1,
                              leadingDistribution: TextLeadingDistribution.even,
                            ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// What is known of the number: nothing, a fault in it, the member, or why
/// not. It keeps its 72 when empty.
class _StatusSlot extends ConsumerWidget {
  const new({required this.finder, required this.member});

  final MemberFinderState finder;
  final TicketMember? member;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final points = ref.watch(pointsShownProvider);
    final Widget? slot;
    switch (finder.status) {
      case MemberStatus.none:
        slot = null;
      case MemberStatus.tooShort:
        slot = MemberNotice.error(l10n.memberTooShort);
      case MemberStatus.notMobile:
        slot = MemberNotice.error(l10n.memberNotMobile);
      case MemberStatus.tooMany:
        slot = MemberNotice.error(l10n.memberTooMany);
      case MemberStatus.notFound:
        slot = MemberNotice(l10n.memberNotFound, l10n.memberNotFoundHint);
      case MemberStatus.unavailable:
        slot = MemberNotice(l10n.memberUnavailable, l10n.memberUnavailableHint);
      case MemberStatus.found:
        final found = finder.found!;
        slot = _MemberCard(
          initials: memberInitials(found),
          name: l10n.memberName(found),
          line: l10n.memberFoundLine(found, finder.digits, points: points),
          tier: found.tier,
        );
      case MemberStatus.onOrder:
        final profile = profileOf(member, ref.watch(knownMembersProvider));
        slot = member is SavedNumber
            ? _MemberCard(
                initials: null,
                name: l10n.memberNumberSaved,
                line: l10n.memberAddedOncePaid,
              )
            : _MemberCard(
                initials: memberInitials(profile),
                name: profile == null
                    ? l10n.memberUnnamed
                    : l10n.memberName(profile),
                line: profile != null && points
                    ? l10n.memberNumberPoints(
                        l10n.memberOnOrder,
                        l10n.memberPointsOf(profile),
                      )
                    : l10n.memberOnOrder,
                tier: profile?.tier,
              );
    }
    return Semantics(
      liveRegion: true,
      container: true,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: MemberNotice.minHeight),
        child: slot,
      ),
    );
  }
}

/// A line or two on the number, with an icon: amber, or red as
/// [MemberNotice.error].
class MemberNotice extends StatelessWidget {
  const new(this.text, String this.hint, {super.key}) : error = false;
  const new error(this.text, {super.key}) : hint = null, error = true;

  final String text;
  final String? hint;
  final bool error;

  static const minHeight = 72.0;

  static const _error = Color(0xFFFEF2F2);
  static const _amber = Color(0xFFFEF3C7);
  static const _radius = 12.0;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final ink = error ? c.danger : c.attentionInk;
    return Container(
      constraints: const BoxConstraints(minHeight: minHeight),
      // 16 and the edge the member's card draws.
      padding: const EdgeInsets.symmetric(horizontal: 17, vertical: 8),
      decoration: BoxDecoration(
        color: error ? _error : _amber,
        borderRadius: BorderRadius.circular(_radius),
      ),
      child: Row(
        children: [
          Icon(
            error ? LucideIcons.circleAlert : LucideIcons.info,
            size: 20,
            color: ink,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: _Lines(text, hint, ink: ink, hintInk: ink),
          ),
        ],
      ),
    );
  }
}

class _Lines extends StatelessWidget {
  const new(this.text, this.hint, {required this.ink, required this.hintInk});

  final String text;
  final String? hint;
  final Color ink;
  final Color hintInk;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          text,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
          style: tokens.text.sm.bold.lineHeight(1.25).copyWith(color: ink),
        ),
        if (hint case final hint?) ...[
          const SizedBox(height: 2),
          Text(
            hint,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: tokens.text.xs
                .lineHeight(1.35)
                .copyWith(color: hintInk, fontWeight: FontWeight.w600),
          ),
        ],
      ],
    );
  }
}

/// The member found, or the order's.
class _MemberCard extends StatelessWidget {
  const new({
    required this.initials,
    required this.name,
    required this.line,
    this.tier,
  });

  final String? initials;
  final String name;
  final String line;
  final String? tier;

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    return Container(
      constraints: const BoxConstraints(minHeight: MemberNotice.minHeight),
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: ApprovalColors.choiceLine),
      ),
      child: Row(
        children: [
          MemberAvatar(initials: initials),
          const SizedBox(width: 12),
          Expanded(
            child: _Lines(name, line, ink: c.ink, hintInk: c.inkMuted),
          ),
          if (tier case final tier?) ...[
            const SizedBox(width: 12),
            ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 110),
              child: TierTag(tier: tier),
            ),
          ],
        ],
      ),
    );
  }
}

class _RemoveMember extends StatelessWidget {
  const new({required this.onPressed});

  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Semantics(
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onPressed,
        child: SizedBox(
          height: tokens.sizes.buttonMd,
          child: Align(
            alignment: AlignmentDirectional.centerStart,
            widthFactor: 1,
            child: Text(
              context.l10n.memberRemove,
              style: tokens.text.sm.bold.copyWith(color: tokens.colors.danger),
            ),
          ),
        ),
      ),
    );
  }
}

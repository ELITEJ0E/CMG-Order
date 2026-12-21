import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/approval_card.dart';
import 'package:pos_terminal/core/widgets/money_keypad.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';

/// The keypad card (the prototype's `card45`, 760 wide): what is being
/// entered on the left, an amount and its money keypad on the right, and a
/// footer with Cancel and the commit button. Add float, Cash pickup and
/// Count & close draw on it.
///
/// Left (white, padding 24, a column 16 apart): [title] (28/800 on 1.15)
/// and [subtitle] (16/600) 4 under it, 8 more under the pair; then
/// [children]; then [foot] pinned to the bottom (16/600 on 20, crimson 700
/// when [footError]). Right (`#F6F8FC`, a 1px line on its left, padding
/// 24): [valueLabel] and the close ×, the amount ([value], "RM 0.00" in
/// grey while null) and the keypad, whose keys go to [onKey] and
/// [onBackspace]. The card is as tall as the taller side.
///
/// The footer's [hint] is only for a fact the screen does not show ("More
/// than the RM 1,487.45 in the drawer"). [onCommit] null disables the
/// commit button; Cancel and the × pop the dialog with no result.
class KeypadCard extends StatelessWidget {
  const new({
    required this.title,
    required this.valueLabel,
    required this.value,
    required this.onKey,
    required this.onBackspace,
    required this.commitLabel,
    required this.onCommit,
    super.key,
    this.subtitle,
    this.children = const [],
    this.foot,
    this.footError = false,
    this.hint,
  });

  final String title;
  final String? subtitle;
  final List<Widget> children;
  final String? foot;
  final bool footError;

  final String valueLabel;
  final Money? value;
  final ValueChanged<String> onKey;
  final VoidCallback onBackspace;

  final String? hint;
  final String commitLabel;
  final VoidCallback? onCommit;

  /// The right panel's width (`grid-template-columns: 1fr 360px`).
  static const panelWidth = 360.0;

  /// The commit button's least width: the screenshots' "Close drawer" fill
  /// is 243 wide, and `PosButton` draws its fill 1.5 in from each side.
  static const commitMinWidth = 246.0;

  /// Between Cancel and the commit button, measured on the screenshots
  /// (17 between their fills).
  static const footerGap = 14.0;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;

    TextStyle lined(TextStyle style, double height) => style.copyWith(
      height: height,
      leadingDistribution: TextLeadingDistribution.even,
    );

    final head = Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Semantics(
            header: true,
            child: Text(
              title,
              style: lined(tokens.text.lg.copyWith(color: c.ink), 1.15),
            ),
          ),
          if (subtitle != null) ...[
            const SizedBox(height: 4),
            Text(
              subtitle!,
              style: lined(tokens.text.sm.copyWith(color: c.inkMuted), 1.45),
            ),
          ],
        ],
      ),
    );

    final left = Padding(
      padding: EdgeInsets.all(tokens.space.x6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          head,
          for (final child in children) ...[
            SizedBox(height: tokens.space.x4),
            child,
          ],
          if (foot != null) ...[
            const Spacer(),
            SizedBox(height: tokens.space.x4),
            ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 20),
              child: Text(
                foot!,
                style: lined(
                  footError
                      ? tokens.text.sm.bold.copyWith(color: c.dangerInk)
                      : tokens.text.sm.copyWith(color: c.inkMuted),
                  20 / 16,
                ),
              ),
            ),
          ],
        ],
      ),
    );

    // The label row is 40 tall, pulled up and right by 8 (`margin: -8 -8 0
    // 0`), so the panel's top padding is 16. The keypad's last lip is laid
    // out, so it takes 4 of the bottom 24.
    final right = Container(
      width: panelWidth,
      padding: EdgeInsets.fromLTRB(
        tokens.space.x6,
        tokens.space.x6 - 8,
        tokens.space.x6,
        tokens.space.x6 - PosButton.keycapTravel,
      ),
      decoration: const BoxDecoration(
        color: ApprovalColors.panel,
        border: Border(left: BorderSide(color: ApprovalColors.panelEdge)),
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
                    valueLabel,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: lined(
                      tokens.text.xs.bold.copyWith(color: c.inkMuted),
                      1.45,
                    ),
                  ),
                ),
                Transform.translate(
                  offset: const Offset(8, 0),
                  child: const DialogCloseButton(),
                ),
              ],
            ),
          ),
          SizedBox(height: tokens.space.x4),
          MoneyValue(label: valueLabel, value: value),
          SizedBox(height: tokens.space.x4),
          MoneyKeypad(onKey: onKey, onBackspace: onBackspace),
        ],
      ),
    );

    final footer = ApprovalFooter(
      gap: footerGap,
      hint: hint == null ? null : Text(hint!, maxLines: 1),
      actions: [
        PosButton(
          label: l10n.actionCancel,
          variant: PosButtonVariant.tonal,
          padding: tokens.space.x6,
          onPressed: () => Navigator.of(context).pop(),
        ),
        ConstrainedBox(
          constraints: const BoxConstraints(minWidth: commitMinWidth),
          child: PosButton(
            label: commitLabel,
            variant: PosButtonVariant.primary,
            keycap: true,
            padding: tokens.space.x6,
            onPressed: onCommit,
          ),
        ),
      ],
    );

    return ApprovalCard(
      width: PosDialogWidth.keypad.width,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Flexible(
            child: SingleChildScrollView(
              child: IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Expanded(child: left),
                    right,
                  ],
                ),
              ),
            ),
          ),
          footer,
        ],
      ),
    );
  }
}

/// The amount being typed (`.k55-ph.k45-val`): 52 tall, radius 12, a 1.5px
/// accent border, the amount 28/800 on 1 with tabular figures; "RM 0.00"
/// in `#A3AEC2` 700 while nothing is typed.
class MoneyValue extends StatelessWidget {
  const new({required this.label, required this.value, super.key});

  /// What the amount is, for screen readers ("Amount", "Counted cash").
  final String label;
  final Money? value;

  static const placeholder = Color(0xFFA3AEC2);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final value = this.value;
    final text = formatRinggit(value ?? Money.zero);
    return Semantics(
      label: label,
      value: value == null ? null : text,
      liveRegion: true,
      child: ExcludeSemantics(
        child: Container(
          height: 52,
          padding: EdgeInsets.symmetric(horizontal: tokens.space.x4),
          alignment: AlignmentDirectional.centerStart,
          decoration: BoxDecoration(
            color: c.surface,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: c.accent, width: 1.5),
          ),
          child: Text(
            text,
            maxLines: 1,
            style:
                (value == null
                        ? tokens.text.lg.bold.copyWith(color: placeholder)
                        : tokens.text.lg.heavy.tabular.copyWith(color: c.ink))
                    .copyWith(
                      // Chrome spaces the tabular digits wider (3 px over
                      // "RM 800.00").
                      letterSpacing: value == null ? null : 0.33,
                      height: 1,
                      leadingDistribution: TextLeadingDistribution.even,
                    ),
          ),
        ),
      ),
    );
  }
}

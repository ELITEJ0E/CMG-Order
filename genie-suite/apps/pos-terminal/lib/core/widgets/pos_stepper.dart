import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// How a [PosStepper] is drawn.
enum PosStepperStyle {
  /// `k50-qs`: as wide as its count.
  quantity,

  /// `.k30-step`, a field of the floor editor's panel: 51 tall, as wide as
  /// the room it is given, the count midway between the buttons.
  panel,

  /// Guests in Checkout's split bill (e07): 51 tall and 135 wide, the
  /// quantity's colours.
  guests,
}

/// The one quantity stepper (`k50-qs`): minus, the count, and plus in
/// indigo, 40 tall in a bordered box. The ticket's lines, the item sheet's
/// Quantity and its options that take a count all use it.
///
/// Minus is disabled at [min], plus at [max] or when [canIncrease] is
/// false (an option group with no room left). The item sheet's Quantity is
/// [large]: 51 tall with 40px buttons and a 44 wide count (c03).
class PosStepper extends StatelessWidget {
  const new({
    required this.value,
    required this.onChanged,
    super.key,
    this.min = 1,
    this.max = 999,
    this.canIncrease = true,
    this.label,
    this.large = false,
    this.style = PosStepperStyle.quantity,
  });

  final int value;
  final ValueChanged<int> onChanged;
  final int min;
  final int max;
  final bool canIncrease;

  /// What is counted, for screen readers ("Classic Beef Burger").
  final String? label;
  final bool large;
  final PosStepperStyle style;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final canDecrease = value > min;
    final canAdd = canIncrease && value < max;
    final panel = style == PosStepperStyle.panel;
    final guests = style == PosStepperStyle.guests;
    final button = large || panel || guests ? 40.0 : 32.0;
    final count = Text(
      '$value',
      textAlign: TextAlign.center,
      style: (panel ? tokens.text.md.heavy : tokens.text.md.bold).tabular
          .copyWith(color: c.ink),
    );
    return Container(
      width: guests ? 135 : null,
      height: panel || guests || large ? 51 : 40,
      padding: EdgeInsets.all(panel || guests || large ? 4 : 2.5),
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(switch (style) {
          PosStepperStyle.quantity => tokens.radii.small,
          PosStepperStyle.panel => tokens.radii.card,
          PosStepperStyle.guests => 14,
        }),
        border: Border.all(color: c.lineStrong, width: 1.5),
      ),
      child: Row(
        mainAxisSize: panel || guests ? MainAxisSize.max : MainAxisSize.min,
        children: [
          _StepButton(
            size: button,
            icon: LucideIcons.minus,
            semanticLabel: l10n.stepperLess(label ?? ''),
            background: panel ? const Color(0xFFF1F4FA) : c.surfaceTonal,
            foreground: c.ink,
            disabledOpacity: panel ? .4 : .45,
            onTap: canDecrease ? () => onChanged(value - 1) : null,
          ),
          if (panel || guests)
            Expanded(child: count)
          else
            ConstrainedBox(
              constraints: BoxConstraints(minWidth: large ? 44 : button),
              child: Padding(
                padding: EdgeInsets.symmetric(
                  horizontal: large ? tokens.space.x3 : tokens.space.x1,
                ),
                child: count,
              ),
            ),
          _StepButton(
            size: button,
            icon: LucideIcons.plus,
            semanticLabel: l10n.stepperMore(label ?? ''),
            background: c.accent,
            foreground: c.surface,
            disabledOpacity: panel ? .4 : .45,
            onTap: canAdd ? () => onChanged(value + 1) : null,
          ),
        ],
      ),
    );
  }
}

class _StepButton extends StatelessWidget {
  const new({
    required this.size,
    required this.icon,
    required this.semanticLabel,
    required this.background,
    required this.foreground,
    required this.disabledOpacity,
    required this.onTap,
  });

  final double size;
  final IconData icon;
  final String semanticLabel;
  final Color background;
  final Color foreground;
  final double disabledOpacity;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final enabled = onTap != null;
    return Semantics(
      button: true,
      enabled: enabled,
      label: semanticLabel,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Opacity(
          opacity: enabled ? 1 : disabledOpacity,
          child: Container(
            width: size,
            height: size,
            decoration: BoxDecoration(
              color: background,
              borderRadius: BorderRadius.circular(tokens.radii.chip),
            ),
            child: Icon(icon, size: size > 32 ? 20 : 18, color: foreground),
          ),
        ),
      ),
    );
  }
}

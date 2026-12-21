import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';

/// Checkout's colours that are not the theme's roles (`#app.v4`, layers
/// 60, 64 and 80).
abstract final class CheckoutColors {
  /// The panels' 1px edge, `rgba(15,23,42,.12)`.
  static const panelEdge = Color(0x1F0F172A);

  /// Hairlines inside the bill (`#EAEEF5`) and above its total (`#DCE2EE`).
  static const hairline = Color(0xFFEAEEF5);
  static const totalRule = Color(0xFFDCE2EE);

  /// The totals' tint.
  static const totals = Color(0xFFFAFBFD);

  /// The tab track and the segmented controls' track.
  static const track = Color(0xFFEEF1F6);

  /// The grey pill (`.k50-optp`): Optional.
  static const optional = Color(0xFFE8EDF5);

  /// The slip tray, and its tiles' border.
  static const tray = Color(0xFFF6F8FC);
  static const tileEdge = Color(0xFFD5DDEA);

  /// `--ink2`: the tabs' and the quantities' ink.
  static const ink2 = Color(0xFF334155);

  /// The edge of a split part's card and chip.
  static const partEdge = Color(0xFFE2E6F0);

  /// The fields' border (`.k-off-inp`).
  static const fieldEdge = Color(0xFFCBD3E2);

  /// The band over the items no check has (e28), and its count's ink.
  static const band = Color(0xFFF6F7FB);
  static const bandInk = Color(0xFF5B6476);

  /// A ticked item's row.
  static const ticked = Color(0xFFF4F5FF);

  /// The thin edge of the white buttons that move items.
  static const moveEdge = Color(0xFFD5DCE8);
}

/// A white card of Checkout: the bill or the console.
class CheckoutPanel extends StatelessWidget {
  const new({required this.child, required this.shadow, super.key});

  final Widget child;
  final BoxShadow shadow;

  /// `0 4px 16px -8px rgba(15,23,42,.10)` under the bill.
  static const billShadow = BoxShadow(
    color: Color(0x1A0F172A),
    offset: Offset(0, 4),
    blurRadius: 16,
    spreadRadius: -8,
  );

  /// `0 6px 20px -10px rgba(15,23,42,.12)` under the console.
  static const consoleShadow = BoxShadow(
    color: Color(0x1F0F172A),
    offset: Offset(0, 6),
    blurRadius: 20,
    spreadRadius: -10,
  );

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.colors.surface,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: CheckoutColors.panelEdge),
        boxShadow: [shadow],
      ),
      // CSS's border box: the content starts inside the 1px edge.
      child: Padding(
        padding: const EdgeInsets.all(1),
        child: ClipRRect(borderRadius: BorderRadius.circular(17), child: child),
      ),
    );
  }
}

/// A tab of the console, on a [CheckoutColors.track]: 48 tall, slate with
/// white text while [on]. Dimmed it still takes a tap, which says why.
class ConsoleTab extends StatelessWidget {
  const new({
    required this.label,
    required this.on,
    required this.dimmed,
    required this.onTap,
    super.key,
    this.icon,
    this.padding = 8,
  });

  final String label;
  final bool on;
  final bool dimmed;
  final VoidCallback onTap;
  final IconData? icon;

  /// At each end; in a row of its own width it is what the words need.
  final double padding;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final ink = on ? c.surface : CheckoutColors.ink2;
    return Semantics(
      button: true,
      selected: on,
      enabled: !dimmed,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Opacity(
          opacity: dimmed ? 0.45 : 1,
          child: Container(
            height: tokens.sizes.buttonMd,
            padding: EdgeInsets.symmetric(horizontal: padding),
            decoration: BoxDecoration(
              color: on ? c.navy : null,
              borderRadius: BorderRadius.circular(10),
              boxShadow: on
                  ? const [
                      BoxShadow(
                        color: Color(0x660F172A),
                        offset: Offset(0, 4),
                        blurRadius: 12,
                        spreadRadius: -6,
                      ),
                    ]
                  : null,
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                if (icon != null) ...[
                  Icon(icon, size: 18, color: ink),
                  const SizedBox(width: 8),
                ],
                Flexible(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.sm.bold.copyWith(color: ink),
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

/// A white button with a thin edge, 40 tall, its words 18 (e28): Move here
/// and Share between checks. [semanticLabel] when [label] needs more to be
/// told from its neighbours.
class MoveButton extends StatelessWidget {
  const new({
    required this.label,
    required this.onPressed,
    super.key,
    this.semanticLabel,
    this.expand = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final String? semanticLabel;
  final bool expand;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return PosButton(
      label: semanticLabel ?? label,
      size: PosButtonSize.sm,
      colors: PosButtonColors(
        background: c.surface,
        foreground: c.ink,
        pressed: const Color(0xFFEEF1F8),
        border: CheckoutColors.moveEdge,
        borderWidth: 1,
      ),
      padding: 16,
      expand: expand,
      onPressed: onPressed,
      child: Text(
        label,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: tokens.text.md.bold.copyWith(color: c.ink),
      ),
    );
  }
}

/// The round badge of a split part: its number, or a check once paid.
class PartCircle extends StatelessWidget {
  const new({
    required this.size,
    required this.color,
    required this.child,
    super.key,
  });

  final double size;
  final Color color;
  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    alignment: Alignment.center,
    decoration: BoxDecoration(color: color, shape: BoxShape.circle),
    child: DefaultTextStyle.merge(
      style: PosTokens.of(context).text.xs.bold.body,
      child: child,
    ),
  );
}

/// A small rounded pill beside a heading (`.k-oh-tag`): Optional (grey),
/// Required (amber), Selected (emerald), Locked.
class CheckoutPill extends StatelessWidget {
  const new({
    required this.label,
    super.key,
    this.background = CheckoutColors.optional,
    this.foreground = CheckoutColors.ink2,
  });

  factory required(BuildContext context, String label) {
    final c = PosTokens.of(context).colors;
    return CheckoutPill(
      label: label,
      background: const Color(0xFFFEF3C7),
      foreground: c.attentionInk,
    );
  }

  factory done(BuildContext context, String label) {
    final c = PosTokens.of(context).colors;
    return CheckoutPill(
      label: label,
      background: c.positiveSoft,
      foreground: c.positive,
    );
  }

  final String label;
  final Color background;
  final Color foreground;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        label,
        style: tokens.text.xs.bold.body.copyWith(color: foreground),
      ),
    );
  }
}

/// The commit at the console's foot: a large indigo keycap across the
/// width. Disabled it still takes a tap, which [onBlocked] answers with
/// why (a toast).
class CommitButton extends StatelessWidget {
  const new({
    required this.label,
    required this.onPressed,
    required this.onBlocked,
    super.key,
  });

  final String label;

  /// Null while it cannot be sent.
  final VoidCallback? onPressed;
  final VoidCallback onBlocked;

  @override
  Widget build(BuildContext context) {
    final button = PosButton(
      label: label,
      onPressed: onPressed,
      size: PosButtonSize.lg,
      variant: PosButtonVariant.primary,
      keycap: true,
      expand: true,
    );
    if (onPressed != null) return button;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onBlocked,
      child: button,
    );
  }
}

/// A slip's field (`.k-off-inp`): its label above (xs 700), the input 48
/// tall with 16 at each end, 16 bold text, the placeholder in the muted
/// ink.
class SlipField extends StatelessWidget {
  const new({
    required this.label,
    required this.hint,
    required this.controller,
    required this.onChanged,
    required this.maxLength,
    super.key,
    this.keyboardType,
    this.digitsOnly = false,
  });

  final String label;
  final String hint;
  final TextEditingController controller;
  final ValueChanged<String> onChanged;
  final int maxLength;
  final TextInputType? keyboardType;
  final bool digitsOnly;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final text = tokens.text.sm.bold.lineHeight(1.25);
    // `.k-off-inp`: radius 10, a 1.5 border.
    OutlineInputBorder border(Color color) => OutlineInputBorder(
      borderRadius: BorderRadius.circular(10),
      borderSide: BorderSide(color: color, width: 1.5),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(label, style: tokens.text.xs.bold.body.copyWith(color: c.ink)),
        SizedBox(height: tokens.space.x2),
        Material(
          type: MaterialType.transparency,
          child: TextField(
            controller: controller,
            onChanged: onChanged,
            keyboardType: keyboardType,
            // The keyboard's ✓ closes it, so the Record button shows.
            textInputAction: TextInputAction.done,
            onSubmitted: (_) => FocusManager.instance.primaryFocus?.unfocus(),
            inputFormatters: [
              LengthLimitingTextInputFormatter(maxLength),
              if (digitsOnly) FilteringTextInputFormatter.digitsOnly,
            ],
            style: text.copyWith(color: c.ink),
            cursorColor: c.accent,
            decoration: InputDecoration(
              isDense: true,
              filled: true,
              fillColor: c.surface,
              hintText: hint,
              hintStyle: text.copyWith(
                color: c.inkSubtle,
                fontWeight: FontWeight.w600,
              ),
              // 48 = 14 + a 20 line + 14: the outline draws inside the
              // padding, not around it. 14 across puts the text where
              // CSS's 1.5 border and 16 padding do (e18).
              contentPadding: const EdgeInsets.all(14),
              enabledBorder: border(CheckoutColors.fieldEdge),
              focusedBorder: border(c.accent),
              border: border(CheckoutColors.fieldEdge),
            ),
          ),
        ),
      ],
    );
  }
}

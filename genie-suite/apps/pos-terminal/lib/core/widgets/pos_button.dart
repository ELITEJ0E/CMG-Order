import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// Button heights: 40 / 48 / 56.
enum PosButtonSize { sm, md, lg }

/// The prototype's button kinds (`.k-btn`, `.pri`, `.tonal`, `.danger`).
enum PosButtonVariant { primary, secondary, tonal, danger }

/// A button's colours. Variants give theirs; a caller with a one-off (the
/// training banner's button) passes its own.
@immutable
class PosButtonColors {
  const new({
    required this.background,
    required this.foreground,
    required this.pressed,
    this.border,
    this.borderWidth = 1.5,
    this.lip,
  });

  factory of(PosButtonVariant variant, PosPalette c) => switch (variant) {
    PosButtonVariant.primary => PosButtonColors(
      background: c.accent,
      foreground: c.surface,
      pressed: c.accentPressed,
      lip: c.accentLip,
    ),
    PosButtonVariant.secondary => PosButtonColors(
      background: c.surface,
      foreground: c.ink,
      pressed: const Color(0xFFEEF1F8),
      border: c.lineStrong,
      lip: const Color(0xFFB6C0D4),
    ),
    PosButtonVariant.tonal => PosButtonColors(
      background: c.surfaceTonal,
      foreground: c.ink,
      pressed: const Color(0xFFE1E6F0),
      border: const Color(0x00000000),
    ),
    PosButtonVariant.danger => PosButtonColors(
      background: const Color(0xFFFFF5F7),
      foreground: c.dangerInk,
      pressed: c.dangerSoft,
      border: const Color(0xFFF2B8C6),
    ),
  };

  final Color background;
  final Color foreground;

  /// The background while held down.
  final Color pressed;
  final Color? border;
  final double borderWidth;

  /// The raised bottom edge of a keycap; none means a flat button.
  final Color? lip;
}

/// The POS's button.
///
/// A [keycap] button (a commit button, a keypad key) has a raised bottom
/// edge: pressing it sinks it by the edge's height in 45ms, and it springs
/// back in 160ms. A flat button shrinks a little and darkens.
class PosButton extends StatefulWidget {
  const new({
    required this.label,
    required this.onPressed,
    super.key,
    this.icon,
    this.size = PosButtonSize.md,
    this.variant = PosButtonVariant.secondary,
    this.colors,
    this.keycap = false,
    this.expand = false,
    this.pill = false,
    this.child,
    this.height,
    this.padding,
    this.iconSize,
    this.lipDepth,
    this.disabledOpacity = .45,
  });

  /// The button's text; also its screen reader label when [child] is set.
  final String label;

  /// Null disables the button.
  final VoidCallback? onPressed;
  final IconData? icon;
  final PosButtonSize size;
  final PosButtonVariant variant;

  /// Overrides [variant]'s colours.
  final PosButtonColors? colors;
  final bool keycap;

  /// Fills the width it is given.
  final bool expand;

  /// Fully rounded ends (a toast's action).
  final bool pill;

  /// Drawn instead of [icon] and [label] (a keypad's digit, its delete key).
  final Widget? child;

  /// Overrides [size]'s height (a keypad's 52px keys).
  final double? height;

  /// Overrides [size]'s padding at each end (the approval card's footer
  /// buttons: 24 at 48 tall).
  final double? padding;

  /// [icon]'s size; the theme's 20 unless given.
  final double? iconSize;

  /// A keycap's lip depth where it is not [keycapTravel] (a keypad's digit
  /// keys: 3).
  final double? lipDepth;

  /// How faded it is while disabled (the floor editor's bar: .4).
  final double disabledOpacity;

  /// How far a keycap's lip hangs below its face, which the button lays
  /// out under it (CSS draws it as a shadow, outside the box).
  static const keycapTravel = 4.0;

  @override
  State<PosButton> createState() => _PosButtonState();
}

class _PosButtonState extends State<PosButton> {
  static const _commitGlow = BoxShadow(
    color: Color(0x703A31D8),
    offset: Offset(0, 10),
    blurRadius: 20,
    spreadRadius: -8,
  );

  bool _pressed = false;

  bool get _enabled => widget.onPressed != null;

  void _setPressed(bool value) {
    if (_pressed != value) setState(() => _pressed = value);
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final colors =
        widget.colors ?? PosButtonColors.of(widget.variant, tokens.colors);
    final pressed = _pressed && _enabled;
    final lip = widget.keycap ? colors.lip : null;
    final travel = lip == null
        ? 0.0
        : widget.lipDepth ?? PosButton.keycapTravel;

    final (sizeHeight, padding, radius, text) = switch (widget.size) {
      PosButtonSize.sm => (
        tokens.sizes.buttonSm,
        // The prototype's `.k-btn.sm { padding: 0 14px }`, off the 4px grid;
        // one with a border is 12 inside it (f14's Mark sold out: 124).
        widget.variant == PosButtonVariant.primary || widget.colors != null
            ? 14.0
            : 12.0,
        tokens.radii.small,
        tokens.text.sm.bold,
      ),
      PosButtonSize.md => (
        tokens.sizes.buttonMd,
        tokens.space.x4,
        tokens.radii.card,
        tokens.text.md.bold,
      ),
      PosButtonSize.lg => (
        tokens.sizes.buttonLg,
        tokens.space.x6,
        14.0,
        tokens.text.md.heavy,
      ),
    };
    final height = widget.height ?? sizeHeight;
    // A small primary button keeps the 700 of the others (b05's "Move T3 to
    // T5"); the bigger ones are 800.
    final heavy =
        widget.variant == PosButtonVariant.primary &&
        widget.size != PosButtonSize.sm;
    final style = heavy
        ? text.heavy.copyWith(color: colors.foreground)
        : text.copyWith(color: colors.foreground);

    final content = widget.child != null
        ? DefaultTextStyle.merge(
            style: style,
            child: IconTheme.merge(
              data: IconThemeData(
                color: colors.foreground,
                size: tokens.sizes.icon,
              ),
              child: widget.child!,
            ),
          )
        : Row(
            mainAxisSize: widget.expand ? MainAxisSize.max : MainAxisSize.min,
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              if (widget.icon != null) ...[
                Icon(
                  widget.icon,
                  size: widget.iconSize ?? tokens.sizes.icon,
                  color: colors.foreground,
                ),
                SizedBox(width: tokens.space.x2),
              ],
              Flexible(
                child: Text(
                  widget.label,
                  style: style,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ],
          );

    final duration = pressed ? tokens.motion.press : tokens.motion.release;
    final spring = pressed
        ? tokens.motion.pressCurve
        : tokens.motion.releaseCurve;
    // The release curve overshoots 1: only the face's travel may follow it.
    // Shadows, colours and sizes stay inside their two ends, or a blur radius
    // goes negative.
    final face = AnimatedContainer(
      duration: duration,
      curve: _Within(spring),
      height: height,
      padding: EdgeInsets.symmetric(horizontal: widget.padding ?? padding),
      decoration: BoxDecoration(
        color: pressed ? colors.pressed : colors.background,
        borderRadius: BorderRadius.circular(widget.pill ? height / 2 : radius),
        border: colors.border == null
            ? null
            : Border.all(color: colors.border!, width: colors.borderWidth),
        boxShadow: [
          // `.k-commit-cta`'s indigo glow under a primary keycap, painted
          // first so the lip sits over it (CSS lists the lip first, on
          // top); pressed down, it goes.
          if (lip != null &&
              widget.variant == PosButtonVariant.primary &&
              !pressed)
            _commitGlow,
          if (lip != null)
            BoxShadow(color: lip, offset: Offset(0, pressed ? 0 : travel)),
        ],
      ),
      alignment: Alignment.center,
      child: content,
    );
    final button = TweenAnimationBuilder<double>(
      tween: Tween(end: pressed ? 1 : 0),
      duration: duration,
      curve: spring,
      child: face,
      builder: (context, t, child) => Transform(
        alignment: Alignment.center,
        transform: lip != null
            ? Matrix4.translationValues(0, travel * t, 0)
            : Matrix4.diagonal3Values(1 - 0.015 * t, 1 - 0.015 * t, 1),
        child: child,
      ),
    );

    return Semantics(
      button: true,
      enabled: _enabled,
      label: widget.child != null ? widget.label : null,
      excludeSemantics: widget.child != null,
      child: Opacity(
        opacity: _enabled ? 1 : widget.disabledOpacity,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTapDown: _enabled ? (_) => _setPressed(true) : null,
          onTapUp: _enabled ? (_) => _setPressed(false) : null,
          onTapCancel: _enabled ? () => _setPressed(false) : null,
          onTap: widget.onPressed,
          child: Padding(
            // Room for the lip under a keycap, so it never overlaps a
            // neighbour.
            padding: EdgeInsets.only(bottom: travel),
            child: button,
          ),
        ),
      ),
    );
  }
}

/// [curve] held between 0 and 1: its timing, without its overshoot.
class _Within extends Curve {
  const new(this.curve);

  final Curve curve;

  @override
  double transformInternal(double t) => curve.transform(t).clamp(0.0, 1.0);
}

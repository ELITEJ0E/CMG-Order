import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';

/// A PIN's six dots (`.k-lk-dots`): [filled] of them in the accent, all
/// in crimson outline after a wrong PIN ([error]).
class PinDots extends StatelessWidget {
  const new({
    required this.filled,
    super.key,
    this.length = 6,
    this.error = false,
    this.size = 14,
    this.gap = 12,
    this.color,
  });

  final int filled;
  final int length;
  final bool error;

  /// 14 on the lock screen and the approval pad; 10 in a change-PIN step.
  final double size;
  final double gap;

  /// The filled dots' colour (the accent unless given).
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    final on = color ?? c.accent;
    return Semantics(
      label: context.l10n.pinDotsLabel(filled, length),
      child: ExcludeSemantics(
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            for (var i = 0; i < length; i++) ...[
              if (i > 0) SizedBox(width: gap),
              Container(
                width: size,
                height: size,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: i < filled ? on : null,
                  border: Border.all(
                    color: error
                        ? c.dangerInk
                        : i < filled
                        ? on
                        : const Color(0xFFB5C0D6),
                    width: 2,
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// The PIN keypad (`.k-lk-pad`): 1–9, then Clear, 0 and delete. Digits are
/// keycaps; Clear and delete are flat.
class PinKeypad extends StatelessWidget {
  const new({
    required this.onDigit,
    required this.onDelete,
    required this.onClear,
    super.key,
    this.enabled = true,
    this.keyHeight = 56,
    this.keyWidth,
  });

  final ValueChanged<String> onDigit;
  final VoidCallback onDelete;
  final VoidCallback onClear;

  /// A locked or busy pad shows at 40% and takes no input.
  final bool enabled;

  /// 56 on the lock screen, 52 in dialogs.
  final double keyHeight;

  /// 104 on the lock screen; null fills the width given.
  final double? keyWidth;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    Widget digit(String d) => KeypadDigitKey(
      label: d,
      height: keyHeight,
      onPressed: () => onDigit(d),
    );
    return KeypadGrid(
      enabled: enabled,
      keyWidth: keyWidth,
      rows: [
        for (final r in const [
          ['1', '2', '3'],
          ['4', '5', '6'],
          ['7', '8', '9'],
        ])
          [for (final d in r) digit(d)],
        [
          KeypadFlatKey(
            label: l10n.pinClear,
            height: keyHeight,
            small: true,
            onPressed: onClear,
          ),
          digit('0'),
          KeypadFlatKey(
            label: l10n.pinDelete,
            height: keyHeight,
            icon: LucideIcons.delete,
            onPressed: onDelete,
          ),
        ],
      ],
    );
  }
}

/// A keypad's digit key (`.k-lk-key`, `.k62-key`): a white keycap with a
/// 1px `#D5DDEA` edge and a `#C4CEE0` lip, the digit 28/800. The PIN pad's
/// and the money keypad's ("00" too).
class KeypadDigitKey extends StatelessWidget {
  const new({
    required this.label,
    required this.onPressed,
    super.key,
    this.height = 56,
  });

  final String label;
  final VoidCallback onPressed;

  /// The prototype's `0 3px 0` lip.
  static const lipDepth = 3.0;

  /// 56 on the lock screen, 52 in dialogs.
  final double height;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return PosButton(
      label: label,
      keycap: true,
      lipDepth: lipDepth,
      height: height,
      expand: true,
      colors: const PosButtonColors(
        background: Color(0xFFFFFFFF),
        foreground: Color(0xFF0F172A),
        pressed: Color(0xFFEEF1F8),
        border: Color(0xFFD5DDEA),
        lip: Color(0xFFC4CEE0),
      ),
      onPressed: onPressed,
      // The page's line height 1.45, spread evenly, centres the digit as
      // the prototype's keys do.
      child: Text(
        label,
        style: tokens.text.lg.heavy.copyWith(
          height: 1.45,
          leadingDistribution: TextLeadingDistribution.even,
        ),
      ),
    );
  }
}

/// A keypad's flat key (Clear, delete): no fill, muted ink, a [label]
/// (16/700 when [small]) or an [icon] of 24 with [label] for screen readers.
class KeypadFlatKey extends StatelessWidget {
  const new({
    required this.label,
    required this.onPressed,
    super.key,
    this.height = 56,
    this.icon,
    this.small = false,
  });

  final String label;
  final VoidCallback onPressed;
  final double height;
  final IconData? icon;
  final bool small;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return PosButton(
      label: label,
      colors: PosButtonColors(
        background: const Color(0x00000000),
        foreground: tokens.colors.inkMuted,
        pressed: tokens.colors.surfaceTonal,
      ),
      height: height,
      expand: true,
      size: small ? PosButtonSize.sm : PosButtonSize.md,
      // A word on a dialog's 99-wide key ("Kosongkan") needs the room.
      padding: small ? 4 : null,
      onPressed: onPressed,
      child: icon == null ? null : Icon(icon, size: 24),
    );
  }
}

/// A keypad's keys in rows ([rows], three keys each), 8 apart: a keycap's
/// lip is laid out under it and hangs into the gap below its row. Keys line
/// up by their tops, so a flat key centres on a keycap's face, not on the
/// face and its lip. A disabled pad ([enabled] false) shows at 40% and
/// takes no input.
class KeypadGrid extends StatelessWidget {
  const new({
    required this.rows,
    super.key,
    this.enabled = true,
    this.keyWidth,
  });

  final List<List<Widget>> rows;
  final bool enabled;

  /// Each key's width; null fills the width given.
  final double? keyWidth;

  static const gap = 8.0;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);

    Widget row(List<Widget> keys) => Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final (i, key) in keys.indexed) ...[
          if (i > 0) const SizedBox(width: gap),
          if (keyWidth != null)
            SizedBox(width: keyWidth, child: key)
          else
            Expanded(child: key),
        ],
      ],
    );

    final pad = Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (final (i, keys) in rows.indexed) ...[
          if (i > 0) const SizedBox(height: gap - KeypadDigitKey.lipDepth),
          row(keys),
        ],
        const SizedBox(
          height: PosButton.keycapTravel - KeypadDigitKey.lipDepth,
        ),
      ],
    );

    return IgnorePointer(
      ignoring: !enabled,
      child: AnimatedOpacity(
        duration: tokens.motion.release,
        opacity: enabled ? 1 : 0.4,
        child: keyWidth == null
            ? pad
            : SizedBox(width: keyWidth! * 3 + gap * 2, child: pad),
      ),
    );
  }
}

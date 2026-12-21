import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pin_pad.dart';

/// The money keypad (`.k62-pad`): 1–9, then "00", 0 and ⌫, keys 52 tall,
/// 8 apart. The digits and "00" are keycaps (the prototype's screenshots
/// draw "00" as one); ⌫ is flat. [onKey] gets "0"–"9" or "00", the keys a
/// `MoneyEntry` takes.
class MoneyKeypad extends StatelessWidget {
  const new({
    required this.onKey,
    required this.onBackspace,
    super.key,
    this.enabled = true,
  });

  final ValueChanged<String> onKey;
  final VoidCallback onBackspace;
  final bool enabled;

  static const keyHeight = 52.0;

  @override
  Widget build(BuildContext context) {
    Widget digit(String d) =>
        KeypadDigitKey(label: d, height: keyHeight, onPressed: () => onKey(d));
    return KeypadGrid(
      enabled: enabled,
      rows: [
        for (final r in const [
          ['1', '2', '3'],
          ['4', '5', '6'],
          ['7', '8', '9'],
        ])
          [for (final d in r) digit(d)],
        [
          digit('00'),
          digit('0'),
          KeypadFlatKey(
            label: context.l10n.pinDelete,
            height: keyHeight,
            icon: LucideIcons.delete,
            onPressed: onBackspace,
          ),
        ],
      ],
    );
  }
}

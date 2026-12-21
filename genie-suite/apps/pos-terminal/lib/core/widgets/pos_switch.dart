import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// The prototype's switch (`.k-tg`): 48×28, radius 14, `#CBD3E3` off and
/// the accent on, a 20 white knob 4 in (24 from the left when on). Null
/// [onChanged] disables it; it is drawn the same, as Counter & modes'
/// switches that wait for their slice are.
class PosSwitch extends StatelessWidget {
  const new({
    required this.value,
    required this.onChanged,
    required this.label,
    super.key,
  });

  final bool value;
  final ValueChanged<bool>? onChanged;

  /// What it switches, for screen readers.
  final String label;

  static const _off = Color(0xFFCBD3E3);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final onChanged = this.onChanged;
    return Semantics(
      toggled: value,
      enabled: onChanged != null,
      label: label,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onChanged == null ? null : () => onChanged(!value),
        child: AnimatedContainer(
          duration: tokens.motion.enter,
          width: 48,
          height: 28,
          padding: const EdgeInsets.all(4),
          alignment: value ? Alignment.centerRight : Alignment.centerLeft,
          decoration: BoxDecoration(
            color: value ? tokens.colors.accent : _off,
            borderRadius: BorderRadius.circular(14),
          ),
          child: Container(
            width: 20,
            height: 20,
            decoration: BoxDecoration(
              color: tokens.colors.surface,
              shape: BoxShape.circle,
            ),
          ),
        ),
      ),
    );
  }
}

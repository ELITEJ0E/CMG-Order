import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// One half of a [PosSegmented].
@immutable
class PosSegment<T> {
  const new({
    required this.value,
    required this.label,
    this.icon,
    this.accented = false,
  });

  final T value;
  final String label;
  final IconData? icon;

  /// Indigo rather than ink while it is on (`.on.togo`: the serving
  /// option's Takeaway).
  final bool accented;
}

/// A mode switch (`.k-seg2`, `.k08-sv`): a track padded 4, its options of
/// one width 4 apart and 40 tall; the one on is white with a soft shadow.
/// For a mode that always has one of a few values; choices among many are
/// tiles.
class PosSegmented<T> extends StatelessWidget {
  const new({
    required this.segments,
    required this.value,
    required this.onChanged,
    super.key,
  });

  final List<PosSegment<T>> segments;
  final T value;

  /// Called with a tapped option's value, the one on included. Null turns
  /// the switch off: faded, its value still shown.
  final ValueChanged<T>? onChanged;

  static const _track = Color(0xFFEEF1F6);

  @override
  Widget build(BuildContext context) => Opacity(
    opacity: onChanged == null ? 0.5 : 1,
    child: Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: _track,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        children: [
          for (final (index, segment) in segments.indexed) ...[
            if (index > 0) const SizedBox(width: 4),
            Expanded(child: _option(context, segment)),
          ],
        ],
      ),
    ),
  );

  Widget _option(BuildContext context, PosSegment<T> segment) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final on = segment.value == value;
    final accented = on && segment.accented;
    return Semantics(
      button: true,
      selected: on,
      enabled: onChanged != null,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: switch (onChanged) {
          final onChanged? => () => onChanged(segment.value),
          null => null,
        },
        child: Container(
          height: tokens.sizes.buttonSm,
          decoration: BoxDecoration(
            color: on ? c.surface : null,
            borderRadius: BorderRadius.circular(8),
            boxShadow: on
                ? const [
                    BoxShadow(
                      color: Color(0x240F172A),
                      offset: Offset(0, 1),
                      blurRadius: 4,
                    ),
                  ]
                : null,
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              if (segment.icon case final icon?) ...[
                Icon(
                  icon,
                  size: 16,
                  color: accented
                      ? c.accent
                      : on
                      ? c.ink
                      : c.inkMuted,
                ),
                const SizedBox(width: 8),
              ],
              Text(
                segment.label,
                style: tokens.text.sm.bold.copyWith(
                  color: accented
                      ? c.accentInk
                      : on
                      ? c.ink
                      : c.inkMuted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// A tick box, 20 square: indigo with a white tick, or an empty outline. The
/// row it sits in takes the tap and says what it is to a screen reader.
class PosTick extends StatelessWidget {
  const new({required this.ticked, super.key});

  final bool ticked;

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    return Container(
      width: 20,
      height: 20,
      decoration: BoxDecoration(
        color: ticked ? c.accent : c.surface,
        borderRadius: BorderRadius.circular(6),
        border: ticked ? null : Border.all(color: c.lineStrong, width: 1.5),
      ),
      child: ticked
          ? Icon(LucideIcons.check, size: 14, color: c.surface)
          : null,
    );
  }
}

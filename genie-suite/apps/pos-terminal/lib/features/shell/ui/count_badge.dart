import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// A count in a pill of [color], as on the Orders tab (red) and the Orders
/// hub's Queue button (grey, its figures in [ink]).
class CountBadge extends StatelessWidget {
  const new({
    super.key,
    required this.count,
    required this.size,
    required this.color,
    this.ink,
  });

  final int count;
  final double size;
  final Color color;

  /// The figures' colour; white unless given.
  final Color? ink;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      constraints: BoxConstraints(minWidth: size),
      height: size,
      padding: EdgeInsets.symmetric(horizontal: tokens.space.x1),
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: color,
        borderRadius: BorderRadius.circular(size / 2),
      ),
      child: Text(
        '$count',
        style: tokens.text.xs.bold.tabular.copyWith(
          color: ink ?? tokens.colors.surface,
          height: 1,
        ),
      ),
    );
  }
}

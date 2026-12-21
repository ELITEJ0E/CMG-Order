import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_colors.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// The Paid card's tag on a practice order (slice T16b call 9; HTML 7588):
/// "Training mode (nothing charged)", 24 high, padding 0 8, radius 6, fill
/// `#FFDF68`, 14/700/20.3 ink.
class TrainingTag extends StatelessWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      height: 24,
      padding: const EdgeInsets.symmetric(horizontal: 8),
      decoration: BoxDecoration(
        color: PosColors.trainingTag,
        borderRadius: BorderRadius.circular(6),
      ),
      // As wide as its words: centred up and down only.
      child: Center(
        widthFactor: 1,
        child: Text(
          context.l10n.trainingPaidTag,
          maxLines: 1,
          style: tokens.text.xs.bold
              .lineHeight(20.3 / 14)
              .copyWith(color: tokens.colors.ink),
        ),
      ),
    );
  }
}

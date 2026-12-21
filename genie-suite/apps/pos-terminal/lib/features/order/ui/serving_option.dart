import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_segmented.dart';

/// "Serving option" for one line at a table (`.k08-sv`): dine-in or
/// takeaway, the label 8 above the switch. In the item options sheet (b32)
/// and a sent line's dialog (b31).
class ServingOption extends StatelessWidget {
  const new({required this.takeaway, required this.onChanged, super.key});

  final bool takeaway;

  /// Null while it can't be changed (the order holds a payment).
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          l10n.itemServingOption,
          style: tokens.text.sm.bold.body.copyWith(color: tokens.colors.ink),
        ),
        SizedBox(height: tokens.space.x2),
        PosSegmented(
          segments: [
            PosSegment(
              value: false,
              label: l10n.orderDineIn,
              icon: LucideIcons.utensils,
            ),
            PosSegment(
              value: true,
              label: l10n.orderTakeaway,
              icon: LucideIcons.shoppingBag,
              accented: true,
            ),
          ],
          value: takeaway,
          onChanged: onChanged,
        ),
      ],
    );
  }
}

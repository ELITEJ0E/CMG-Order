import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';

/// The head of a split being set up (e07): Equally, By item and By amount
/// as the tender tabs look, and "Back to full bill" at the right. With
/// [oneItem] on the bill By item is dimmed; its tap still goes to [onMode],
/// which says why.
class SplitHeader extends StatelessWidget {
  const new({
    required this.mode,
    required this.oneItem,
    required this.onMode,
    required this.onFullBill,
    super.key,
  });

  final SplitMode mode;
  final bool oneItem;
  final ValueChanged<SplitMode> onMode;
  final VoidCallback onFullBill;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final tabs = [
      (SplitMode.equal, l10n.splitEqually),
      (SplitMode.item, l10n.splitByItem),
      (SplitMode.amount, l10n.splitByAmount),
    ];
    return Row(
      children: [
        Container(
          padding: const EdgeInsets.all(4),
          decoration: BoxDecoration(
            color: CheckoutColors.track,
            borderRadius: BorderRadius.circular(14),
          ),
          child: Semantics(
            container: true,
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                for (final (index, (tab, label)) in tabs.indexed) ...[
                  if (index > 0) const SizedBox(width: 8),
                  ConsoleTab(
                    label: label,
                    on: tab == mode,
                    dimmed: oneItem && tab == SplitMode.item,
                    padding: 16,
                    onTap: () => onMode(tab),
                  ),
                ],
              ],
            ),
          ),
        ),
        const Spacer(),
        PosButton(
          label: l10n.splitFullBill,
          size: PosButtonSize.sm,
          variant: PosButtonVariant.tonal,
          padding: 8,
          onPressed: onFullBill,
          // The prototype's label sits 10 from the left and 18 from the
          // right.
          child: Padding(
            padding: const EdgeInsets.only(right: 8),
            child: Text(
              l10n.splitFullBill,
              style: tokens.text.sm.bold.copyWith(color: tokens.colors.ink),
            ),
          ),
        ),
      ],
    );
  }
}

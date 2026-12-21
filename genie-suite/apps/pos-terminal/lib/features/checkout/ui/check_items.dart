import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_tick.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/checkout/domain/check_draft.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/ui/bill_row.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';

/// [order]'s items on no check yet (e28), in the bill's place while a split
/// by item is set up: a row for each unit, ticked by a tap ([onPick]), and
/// Share between checks ([onShare]) for the ticked ones.
class CheckItems extends StatelessWidget {
  const new({
    required this.order,
    required this.setup,
    required this.onPick,
    required this.onShare,
    super.key,
  });

  final OrderDocument order;
  final SplitSetup setup;
  final ValueChanged<UnitId> onPick;
  final VoidCallback onShare;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final free = setup.checks.free(order);
    final lines = {for (final line in order.lines) line.id: line};
    final picked = setup.picked.length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Band(count: free.length),
        Expanded(
          child: free.isEmpty
              ? const _AllOnChecks()
              : ScrollFade(
                  child: ListView.builder(
                    padding: EdgeInsets.zero,
                    itemCount: free.length,
                    itemBuilder: (context, index) {
                      final unit = free[index];
                      return _Item(
                        key: ValueKey(unit),
                        line: lines[unit.lineId]!,
                        ticked: setup.picked.contains(unit),
                        onTap: () => onPick(unit),
                      );
                    },
                  ),
                ),
        ),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
          decoration: const BoxDecoration(
            border: Border(top: BorderSide(color: CheckoutColors.hairline)),
          ),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  picked == 0
                      ? l10n.splitNoneSelected
                      : l10n.splitSelected(picked),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: picked == 0
                      ? tokens.text.sm.body.copyWith(color: c.inkSubtle)
                      : tokens.text.sm.bold.body.copyWith(color: c.accentInk),
                ),
              ),
              const SizedBox(width: 8),
              MoveButton(
                label: l10n.splitShare,
                onPressed: picked == 0 ? null : onShare,
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// "Not on a check" and how many items that is.
class _Band extends StatelessWidget {
  const new({required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final text = PosTokens.of(context).text.xs.bold.body;
    return Container(
      // 38 with its line, as e27 and e28.
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 9),
      decoration: const BoxDecoration(
        color: CheckoutColors.band,
        border: Border(bottom: BorderSide(color: CheckoutColors.hairline)),
      ),
      child: Row(
        children: [
          Expanded(
            child: Text(
              l10n.splitNotOnCheck,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: text.copyWith(color: CheckoutColors.ink2),
            ),
          ),
          const SizedBox(width: 8),
          Semantics(
            liveRegion: true,
            child: Text(
              l10n.splitItems(count),
              style: text.copyWith(color: CheckoutColors.bandInk),
            ),
          ),
        ],
      ),
    );
  }
}

/// One unit of [line]: its checkbox, what it is and its price.
class _Item extends StatelessWidget {
  const new({
    required this.line,
    required this.ticked,
    required this.onTap,
    super.key,
  });

  final OrderLine line;
  final bool ticked;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final free = line.unitPrice == Money.zero;
    return MergeSemantics(
      child: Semantics(
        checked: ticked,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: onTap,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            decoration: BoxDecoration(
              color: ticked ? CheckoutColors.ticked : null,
              border: Border(bottom: BorderSide(color: c.lineSoft)),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                PosTick(ticked: ticked),
                const SizedBox(width: 12),
                Expanded(child: LineDetails(line: line, units: 1, note: false)),
                const SizedBox(width: 12),
                SizedBox(
                  width: 68,
                  child: Text(
                    free
                        ? context.l10n.splitFree
                        : formatAmount(line.unitPrice),
                    textAlign: TextAlign.right,
                    maxLines: 1,
                    style: tokens.text.sm.bold.body.tabular.copyWith(
                      color: free ? c.positive : c.ink,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// In the items' place once every one is on a check.
class _AllOnChecks extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          PartCircle(
            size: 48,
            color: tokens.colors.positiveSoft,
            child: Icon(
              LucideIcons.check,
              size: 24,
              color: tokens.colors.positive,
            ),
          ),
          const SizedBox(height: 8),
          Text(
            context.l10n.splitAllOnChecks,
            textAlign: TextAlign.center,
            style: tokens.text.sm.bold.body.copyWith(color: tokens.colors.ink),
          ),
        ],
      ),
    );
  }
}

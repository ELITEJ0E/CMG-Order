import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';
import 'package:pos_terminal/features/order/ui/ticket_line.dart';

/// A check's part of a line: how much of it as its `quantity` reads ("2×",
/// "1/2"), the `units` its options are charged for, and its `amount`.
typedef LinePart = ({String quantity, int units, Money amount});

/// `.k60-ln`: "2×", the name with its options and note, and the price;
/// padded 12 16, 12 apart, over a hairline unless not [ruled] (the last of a
/// check's, e29). No editing here. On a check's bill [share] is the check's
/// part of the line.
class BillRow extends StatelessWidget {
  const new({required this.line, super.key, this.share, this.ruled = true});

  final OrderLine line;
  final LinePart? share;
  final bool ruled;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final strong = tokens.text.sm.bold.body;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      decoration: BoxDecoration(
        border: ruled ? Border(bottom: BorderSide(color: c.lineSoft)) : null,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ConstrainedBox(
            constraints: const BoxConstraints(minWidth: 28),
            child: Text(
              share?.quantity ?? '${line.quantity}×',
              maxLines: 1,
              style: strong.copyWith(color: CheckoutColors.ink2),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: LineDetails(line: line, units: share?.units),
          ),
          const SizedBox(width: 12),
          SizedBox(
            width: 68,
            child: Text(
              formatAmount(share?.amount ?? line.unitPrice * line.quantity),
              textAlign: TextAlign.right,
              maxLines: 1,
              style: strong.tabular.copyWith(color: c.ink),
            ),
          ),
        ],
      ),
    );
  }
}

/// What [line] is: the name with its options and, unless left out, its
/// [note] (e27 and e28 leave it out of the items to split) and a Takeaway
/// [tag] on a table's line to go (e21). An option's charge is for [units] of
/// it, all unless given. An option too long for its line is cut with "…"
/// unless it [wraps].
class LineDetails extends StatelessWidget {
  const new({
    required this.line,
    super.key,
    this.units,
    this.note = true,
    this.tag = true,
    this.wraps = false,
  });

  final OrderLine line;
  final int? units;
  final bool note;
  final bool tag;
  final bool wraps;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    // `.k-mod`: 14 semibold on 18, the muted ink.
    final detail = tokens.text.xs.copyWith(
      color: c.inkSubtle,
      fontWeight: FontWeight.w600,
      height: 18 / 14,
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(line.name, style: tokens.text.sm.bold.body.copyWith(color: c.ink)),
        if (line.options.isNotEmpty) const SizedBox(height: 4),
        for (final (index, option) in line.options.indexed)
          Padding(
            padding: EdgeInsets.only(top: index == 0 ? 0 : 2),
            child: Text(
              soldOptionText(line, option, units: units),
              maxLines: wraps ? null : 1,
              overflow: wraps ? null : TextOverflow.ellipsis,
              style: detail,
            ),
          ),
        if (note && line.note.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Icon(
                    LucideIcons.pencil,
                    size: 16,
                    color: c.attentionInk,
                  ),
                ),
                const SizedBox(width: 4),
                Expanded(
                  child: Text(
                    line.note,
                    style: tokens.text.xs.bold.body.copyWith(
                      color: c.attentionInk,
                    ),
                  ),
                ),
              ],
            ),
          ),
        if (tag && line.takeaway)
          // The tag sits on a line of text: 2 more under it.
          const Padding(
            padding: EdgeInsets.only(top: 4, bottom: 2),
            child: TakeawayTag(iconSize: 16),
          ),
      ],
    );
  }
}

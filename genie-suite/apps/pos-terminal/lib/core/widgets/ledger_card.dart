import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// The ledger's own colours (`.k-ledger-card`, `.k-lrow`), between the
/// theme's roles.
abstract final class LedgerColors {
  /// An even row's tint (`#F8FAFD`).
  static const evenRow = Color(0xFFF8FAFD);

  /// The total row's fill (`#F2F4FA`) and the 1.5px rule above it
  /// (`#D5DCEB`).
  static const totalFill = Color(0xFFF2F4FA);
  static const totalRule = Color(0xFFD5DCEB);
}

/// A white card of ledger rows (`.k-ledger-card`): a 1px `#DCE2EE` edge,
/// radius 14, the rows clipped to it; each row but the last has a 1px line
/// under it, and even rows are tinted unless not [striped]. Cash & Setup's
/// sections and an order's detail draw their figures in it.
class LedgerCard extends StatelessWidget {
  const new({
    required this.rows,
    super.key,
    this.total,
    this.rowMinHeight = 52,
    this.striped = true,
  });

  final List<Widget> rows;

  /// Even rows tinted (`.k-ledger-card`); Counter & modes and Clock out
  /// staff draw every row white.
  final bool striped;

  /// Each row's least height, its line included: 52 (`.k-lrow`), 44 in the
  /// summary report, 40 in an order's detail.
  final double rowMinHeight;

  /// The total row (`.k-lrow.total`) after the rows.
  final Widget? total;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final total = this.total;
    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: c.line),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, row) in rows.indexed)
            // The line is inside the row's 52 (a Container insets its
            // child by the border, as CSS's border-box does).
            Container(
              constraints: BoxConstraints(minHeight: rowMinHeight),
              decoration: BoxDecoration(
                color: striped && i.isOdd ? LedgerColors.evenRow : null,
                border: i < rows.length - 1 || total != null
                    ? Border(bottom: BorderSide(color: c.lineSoft))
                    : null,
              ),
              child: row,
            ),
          if (total != null)
            Container(
              decoration: const BoxDecoration(
                color: LedgerColors.totalFill,
                border: Border(
                  top: BorderSide(color: LedgerColors.totalRule, width: 1.5),
                ),
              ),
              child: total,
            ),
        ],
      ),
    );
  }
}

/// A ledger row (`.k-lrow`, in a [LedgerCard], which gives it its min
/// height 52 with the line): padding 12 16 ([vertical] 8 in the summary
/// report's 44 rows), the [label] 16/600 ink2 and the [amount] pushed
/// right, 18/800.
class LedgerRow extends StatelessWidget {
  const new({
    required this.label,
    required this.amount,
    super.key,
    this.amountColor,
    this.vertical = 12,
  });

  final String label;
  final String amount;

  /// The amount's ink; the theme's ink when null.
  final Color? amountColor;

  /// The padding above and below.
  final double vertical;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: 16, vertical: vertical),
      // The label and the amount share a baseline, as the prototype's row.
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.baseline,
        textBaseline: TextBaseline.alphabetic,
        children: [
          Expanded(
            child: Text(
              label,
              style: tokens.text.sm.body.copyWith(color: c.inkMuted),
            ),
          ),
          SizedBox(width: tokens.space.x4),
          Text(
            amount,
            maxLines: 1,
            softWrap: false,
            style: tokens.text.md.heavy.body.tabular.copyWith(
              color: amountColor ?? c.ink,
            ),
          ),
        ],
      ),
    );
  }
}

/// The ledger's total row (`.k-lrow.total`): padding 16 ([padding] for
/// another), the [label] 18/800 and the [amount] 28/800, in ink.
class LedgerTotalRow extends StatelessWidget {
  const new({
    required this.label,
    required this.amount,
    super.key,
    // 16 in the prototype, around a 40.5 line box where Flutter's is 41:
    // 15.5 under it keeps the row 72.5 under its 1.5 rule, so the card
    // ends on a pixel.
    this.padding = const EdgeInsets.fromLTRB(16, 16, 16, 15.5),
  });

  final String label;
  final String amount;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Padding(
      padding: padding,
      child: Row(
        children: [
          Expanded(
            child: Text(
              label,
              style: tokens.text.md.heavy.body.copyWith(color: c.ink),
            ),
          ),
          SizedBox(width: tokens.space.x4),
          Text(
            amount,
            maxLines: 1,
            softWrap: false,
            style: tokens.text.lg.heavy.body.tabular.copyWith(color: c.ink),
          ),
        ],
      ),
    );
  }
}

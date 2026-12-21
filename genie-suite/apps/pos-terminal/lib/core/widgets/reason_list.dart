import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// A reason to pick: a cancel's, a void's, a discount's.
@immutable
class ReasonChoice {
  const new({required this.id, required this.label});

  final String id;
  final String label;
}

/// The list's border and the line between its rows (`.k08-rad`: #D5DDEA,
/// and `border-top: 1px solid #E4E9F2`).
const _choiceLine = Color(0xFFD5DDEA);
const _rowLine = Color(0xFFE4E9F2);

/// Reasons as a radio list (`.k08-rad`), as the manager approval and the
/// cancel dialog show them: rows at least 48 tall, a 20px radio; over four
/// reasons, in two columns. None is picked until [selectedId] is set.
class ReasonList extends StatelessWidget {
  const new({
    super.key,
    required this.reasons,
    required this.selectedId,
    required this.onPick,
    this.inset = 12,
    this.smallInColumns = true,
  });

  final List<ReasonChoice> reasons;
  final String? selectedId;
  final ValueChanged<String> onPick;

  /// In two columns the labels are 14/700 (the approval and the cancel
  /// dialog); false keeps them 16/700 (a refund's reason step, f05).
  final bool smallInColumns;

  /// The rows' padding at each end: 12 on the approval card (`.k62-left`),
  /// 14 elsewhere (`.k08-rad`).
  final double inset;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final columns = reasons.length > 4 ? 2 : 1;
    final rows = <List<ReasonChoice>>[
      for (var i = 0; i < reasons.length; i += columns)
        reasons.sublist(i, (i + columns).clamp(0, reasons.length)),
    ];
    return Container(
      decoration: BoxDecoration(
        color: tokens.colors.surface,
        borderRadius: BorderRadius.circular(tokens.radii.card),
        border: Border.all(color: _choiceLine, width: 1.5),
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(tokens.radii.card - 1.5),
        child: Column(
          children: [
            for (final (i, row) in rows.indexed) ...[
              if (i > 0) Container(height: 1, color: _rowLine),
              IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final (j, reason) in row.indexed) ...[
                      if (j > 0) Container(width: 1, color: _rowLine),
                      Expanded(
                        child: _ReasonRow(
                          reason: reason,
                          inset: inset,
                          // 48 a row, the line between them included.
                          // The 1.5 border puts the rows on half pixels: the
                          // first takes the half, so each line falls on a
                          // whole pixel and the foot on a half, as the
                          // browser draws them (e18).
                          height: _rowHeight(i, rows.length),
                          small: smallInColumns && columns == 2,
                          selected: reason.id == selectedId,
                          onTap: () => onPick(reason.id),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

double _rowHeight(int i, int count) => switch (i) {
  0 => count == 1 ? 48 : 48.5,
  _ => 47,
};

class _ReasonRow extends StatelessWidget {
  const new({
    required this.reason,
    required this.inset,
    required this.height,
    required this.small,
    required this.selected,
    required this.onTap,
  });

  final ReasonChoice reason;
  final double inset;
  final double height;
  final bool small;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      inMutuallyExclusiveGroup: true,
      checked: selected,
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          constraints: BoxConstraints(minHeight: height),
          padding: EdgeInsets.symmetric(horizontal: inset, vertical: 8),
          color: selected ? c.accentSoft : null,
          child: Row(
            children: [
              Container(
                width: 20,
                height: 20,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  border: Border.all(
                    color: selected ? c.accent : const Color(0xFF9CA8C2),
                    width: 2,
                  ),
                ),
                child: selected
                    ? Container(
                        width: 10,
                        height: 10,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: c.accent,
                        ),
                      )
                    : null,
              ),
              SizedBox(width: tokens.space.x3),
              Expanded(
                child: Text(
                  reason.label,
                  style: (small ? tokens.text.xs : tokens.text.sm).bold
                      .copyWith(color: selected ? c.accentInk : c.ink),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

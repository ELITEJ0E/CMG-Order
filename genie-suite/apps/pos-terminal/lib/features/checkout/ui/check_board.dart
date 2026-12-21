import 'dart:math';

import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/checkout/domain/check_draft.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/ui/bill_row.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';

/// [order]'s checks while the bill is split by item (e27, e28): a column
/// each with its items and what it would pay, and Continue to pay. More
/// columns than fit scroll sideways. Checks count from 0 in the callbacks.
class CheckBoard extends StatefulWidget {
  const new({
    required this.order,
    required this.charges,
    required this.setup,
    required this.onMove,
    required this.onTakeOff,
    required this.onAdd,
    required this.onRemove,
    required this.onContinue,
    required this.onBlocked,
    super.key,
  });

  final OrderDocument order;
  final Charges charges;
  final SplitSetup setup;

  /// The ticked items go on this check.
  final ValueChanged<int> onMove;
  final void Function(UnitId unit, int check) onTakeOff;
  final VoidCallback onAdd;

  /// Drops an empty check past the second.
  final ValueChanged<int> onRemove;

  /// Null while the split is on its way.
  final VoidCallback? onContinue;

  /// A tap on the commit while the checks can't be sent, with why.
  final ValueChanged<CheckBlock> onBlocked;

  static const double _gap = 12;

  /// The narrowest a column gets, wide enough for the menu's longest word
  /// beside its quantity, amount and ×; more checks than fit scroll.
  static const double _minColumn = 232;

  @override
  State<CheckBoard> createState() => _CheckBoardState();
}

class _CheckBoardState extends State<CheckBoard> {
  final ScrollController _columns = ScrollController();

  @override
  void dispose() {
    _columns.dispose();
    super.dispose();
  }

  /// A check just added stands last, out of view once the columns scroll.
  @override
  void didUpdateWidget(CheckBoard oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.setup.checks.count <= oldWidget.setup.checks.count) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!_columns.hasClients) return;
      _columns.animateTo(
        _columns.position.maxScrollExtent,
        duration: const Duration(milliseconds: 200),
        curve: Curves.easeOut,
      );
    });
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final order = widget.order;
    final checks = widget.setup.checks;
    final block = checks.whyNot(order, widget.charges);
    final columns = [
      for (final (check, preview)
          in checks.preview(order, widget.charges).indexed)
        _CheckColumn(
          number: check + 1,
          preview: preview,
          picked: widget.setup.picked.length,
          onMove: () => widget.onMove(check),
          onTakeOff: (unit) => widget.onTakeOff(unit, check),
          onRemove: check >= CheckDraft.minChecks && preview.units == 0
              ? () => widget.onRemove(check)
              : null,
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Bar(
          total: order.bill.total,
          onAdd: checks.count < CheckDraft.maxChecks ? widget.onAdd : null,
        ),
        const SizedBox(height: 12),
        Expanded(
          child: LayoutBuilder(
            builder: (context, constraints) {
              final gaps = CheckBoard._gap * (columns.length - 1);
              final width = max(
                CheckBoard._minColumn,
                (constraints.maxWidth - gaps) / columns.length,
              );
              return SideFade(
                extent: 32,
                child: SingleChildScrollView(
                  controller: _columns,
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final (index, column) in columns.indexed) ...[
                        if (index > 0) const SizedBox(width: CheckBoard._gap),
                        SizedBox(width: width, child: column),
                      ],
                    ],
                  ),
                ),
              );
            },
          ),
        ),
        const SizedBox(height: 12),
        CommitButton(
          label: block == null
              ? l10n.splitContinueChecks(checks.filled.length)
              : l10n.splitContinue,
          onPressed: block == null ? widget.onContinue : null,
          onBlocked: block == null ? () {} : () => widget.onBlocked(block),
        ),
      ],
    );
  }
}

/// How to do it, the whole bill's amount and Add check, gone ([onAdd] null)
/// at the most checks.
class _Bar extends StatelessWidget {
  const new({required this.total, required this.onAdd});

  final Money total;
  final VoidCallback? onAdd;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final text = tokens.text.sm.body;
    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 40),
      child: Row(
        children: [
          Expanded(
            child: Text(
              l10n.splitHint,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: text.copyWith(color: c.inkSubtle),
            ),
          ),
          const SizedBox(width: 12),
          Text(
            l10n.splitBillAmount,
            style: text.copyWith(color: CheckoutColors.ink2),
          ),
          const SizedBox(width: 8),
          Text(
            formatRinggit(total),
            style: text.heavy.tabular.copyWith(color: c.ink),
          ),
          if (onAdd case final onAdd?) ...[
            const SizedBox(width: 8),
            PosButton(
              label: l10n.splitAddCheck,
              size: PosButtonSize.sm,
              variant: PosButtonVariant.tonal,
              icon: LucideIcons.plus,
              iconSize: 16,
              padding: 16,
              onPressed: onAdd,
            ),
          ],
        ],
      ),
    );
  }
}

/// A check: its number and amount over its items. One that can go, with
/// nothing on it, has its × in place of the amount.
class _CheckColumn extends StatelessWidget {
  const new({
    required this.number,
    required this.preview,
    required this.picked,
    required this.onMove,
    required this.onTakeOff,
    required this.onRemove,
  });

  final int number;
  final CheckPreview preview;

  /// How many items are ticked on the bill.
  final int picked;
  final VoidCallback onMove;
  final ValueChanged<UnitId> onTakeOff;
  final VoidCallback? onRemove;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final title = tokens.text.md.heavy.body;
    final empty = preview.units == 0;

    return Semantics(
      container: true,
      explicitChildNodes: true,
      child: Container(
        decoration: BoxDecoration(
          color: c.surface,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: CheckoutColors.totalRule),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _WithCross(
              label: l10n.splitRemoveCheck(number),
              onTap: onRemove,
              circled: true,
              child: Padding(
                padding: EdgeInsets.fromLTRB(12, 12, 12, empty ? 12 : 4),
                child: Row(
                  children: [
                    Expanded(
                      child: Semantics(
                        header: true,
                        child: Text(
                          l10n.splitCheck(number),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: title.copyWith(color: c.ink),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    if (onRemove != null)
                      const SizedBox(width: _WithCross.circledWidth - 12)
                    else
                      Text(
                        formatRinggit(preview.amount),
                        style: title.tabular.copyWith(
                          color: preview.amount == Money.zero
                              ? c.inkSubtle
                              : c.ink,
                        ),
                      ),
                  ],
                ),
              ),
            ),
            if (!empty)
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
                child: Text(
                  _meta(l10n),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
                ),
              ),
            if (picked > 0)
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
                child: MoveButton(
                  label: l10n.splitMoveHere(picked),
                  semanticLabel: l10n.splitMoveHereLabel(
                    picked,
                    l10n.splitCheck(number),
                  ),
                  expand: true,
                  onPressed: onMove,
                ),
              ),
            Expanded(
              child: empty
                  ? const _NoItems()
                  : ScrollFade(
                      child: ListView(
                        padding: EdgeInsets.zero,
                        children: [
                          for (final row in _rowsOf(preview.rows))
                            _CheckRow(
                              row: row,
                              number: number,
                              onTakeOff: () => onTakeOff(row.takesOff),
                            ),
                        ],
                      ),
                    ),
            ),
          ],
        ),
      ),
    );
  }

  /// How many items, and what the amount has in it beside their prices.
  String _meta(AppLocalizations l10n) {
    final items = l10n.splitItems(preview.units);
    return switch ((preview.serviceCharge.isPositive, preview.tax.isPositive)) {
      (true, true) => l10n.splitCheckMeta(items),
      (true, false) => l10n.splitCheckMetaCharge(items),
      (false, true) => l10n.splitCheckMetaSst(items),
      (false, false) => items,
    };
  }
}

/// A row of a check: the `units` of a line that are whole on it as one, a
/// shared unit on its own. Its × takes `takesOff` off.
typedef _Row = ({
  OrderLine line,
  int units,
  int sharers,
  Money gross,
  UnitId takesOff,
});

List<_Row> _rowsOf(List<CheckRow> rows) {
  final joined = <Object, _Row>{};
  for (final row in rows) {
    final unit = (lineId: row.line.id, unit: row.unit);
    final key = row.sharers == 1 ? row.line.id : unit;
    final before = joined[key];
    joined[key] = (
      line: row.line,
      units: (before?.units ?? 0) + 1,
      sharers: row.sharers,
      gross: (before?.gross ?? Money.zero) + row.gross,
      takesOff: unit,
    );
  }
  return [...joined.values];
}

/// "2×" or "1/2", what it is, its amount and the ×; over a hairline.
class _CheckRow extends StatelessWidget {
  const new({required this.row, required this.number, required this.onTakeOff});

  final _Row row;
  final int number;
  final VoidCallback onTakeOff;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final strong = tokens.text.sm.bold.body;
    return DecoratedBox(
      decoration: BoxDecoration(
        border: Border(top: BorderSide(color: c.lineSoft)),
      ),
      child: _WithCross(
        label: context.l10n.splitTakeOff(row.line.name, number),
        onTap: onTakeOff,
        child: MergeSemantics(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 13, 40, 12),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                ConstrainedBox(
                  constraints: const BoxConstraints(minWidth: 24),
                  child: Text(
                    row.sharers == 1 ? '${row.units}×' : '1/${row.sharers}',
                    style: strong.copyWith(color: c.accentInk),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: LineDetails(
                    line: row.line,
                    units: row.units,
                    note: false,
                    tag: false,
                    wraps: true,
                  ),
                ),
                const SizedBox(width: 8),
                Text(
                  formatAmount(row.gross),
                  style: strong.tabular.copyWith(color: c.ink),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// [child] with an × at its right, 16 in a 20 box 12 from the edge, its tap
/// 44 wide and as tall as [child]; [circled], 20 in a grey circle of 40, 4
/// from the edge, its tap 48 wide. None without [onTap].
class _WithCross extends StatelessWidget {
  const new({
    required this.label,
    required this.onTap,
    required this.child,
    this.circled = false,
  });

  static const double circledWidth = 48;

  final String label;
  final VoidCallback? onTap;
  final Widget child;
  final bool circled;

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    return Stack(
      children: [
        child,
        if (onTap != null)
          Positioned(
            right: 0,
            top: 0,
            bottom: 0,
            width: circled ? circledWidth : 44,
            child: Semantics(
              // Its own node: the row is not the button.
              container: true,
              button: true,
              label: label,
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: onTap,
                child: circled
                    ? Center(
                        child: PartCircle(
                          size: 40,
                          color: c.surfaceTonal,
                          child: const Icon(
                            LucideIcons.x,
                            size: 20,
                            color: CheckoutColors.ink2,
                          ),
                        ),
                      )
                    : Icon(LucideIcons.x, size: 16, color: c.inkSubtle),
              ),
            ),
          ),
      ],
    );
  }
}

/// A check with nothing on it: a quarter of the way down, as e28.
class _NoItems extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Padding(
      padding: const EdgeInsets.only(top: 16),
      child: Column(
        children: [
          const Spacer(),
          PartCircle(
            size: 48,
            color: c.surfaceTonal,
            child: Icon(LucideIcons.receiptText, size: 24, color: c.inkSubtle),
          ),
          const SizedBox(height: 8),
          Text(
            context.l10n.splitNoItems,
            textAlign: TextAlign.center,
            style: tokens.text.md.bold.body.copyWith(color: c.ink),
          ),
          const Spacer(flex: 3),
        ],
      ),
    );
  }
}

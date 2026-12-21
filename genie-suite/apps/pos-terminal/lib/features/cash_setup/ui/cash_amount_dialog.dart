import 'package:collection/collection.dart';
import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/keypad_card.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/cash_setup/domain/money_entry.dart';
import 'package:pos_terminal/features/staff/ui/reason_picker.dart';

/// Which cash the dialog moves.
enum CashMove {
  /// Add float: cash into the drawer (opens it when none is open).
  addFloat,

  /// Cash pickup: cash out of the drawer, to the safe.
  pickup,
}

/// What the dialog answers: the amount and the reason picked.
@immutable
class CashDraft {
  const new({required this.amount, required this.reason});

  final Money amount;
  final ReasonChoice reason;
}

/// Add float / Cash pickup (f07): the keypad card with the reasons on the
/// left and the amount on the right. Pops a [CashDraft] on commit, null on
/// Cancel or the ×; the approval comes after it (call 5).
///
/// A pickup can't take more than the drawer holds: then the foot goes, the
/// footer says "More than the RM 1,487.45 in the drawer" and the commit is
/// off. RM 0.00 can be typed but not committed.
class CashAmountDialog extends StatefulWidget {
  const new({
    required this.move,
    required this.drawer,
    required this.reasons,
    super.key,
  });

  final CashMove move;
  final CounterDrawer drawer;
  final List<ReasonChoice> reasons;

  @override
  State<CashAmountDialog> createState() => _CashAmountDialogState();
}

class _CashAmountDialogState extends State<CashAmountDialog> {
  MoneyEntry _entry = const MoneyEntry.empty();
  String? _reasonId;

  void _key(String key) => setState(() => _entry = _entry.key(key));

  void _backspace() => setState(() => _entry = _entry.backspace());

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final drawer = widget.drawer;
    final pickup = widget.move == CashMove.pickup;
    // With no drawer open, the float starts one: nothing is in it yet.
    final inDrawer = drawer.isOpen ? drawer.figures.expected : Money.zero;
    final amount = _entry.amount;
    final reason = widget.reasons.firstWhereOrNull((r) => r.id == _reasonId);

    final tooMuch = pickup && amount != null && !drawer.figures.covers(amount);
    final after = amount == null || tooMuch
        ? null
        : pickup
        ? inDrawer - amount
        : inDrawer + amount;
    final ready = amount != null && amount.isPositive && reason != null;

    return KeypadCard(
      title: pickup ? l10n.drawerCashPickup : l10n.drawerAddFloat,
      subtitle: drawer.isOpen
          ? l10n.drawerDialogInDrawer(
              drawer.counterName,
              formatRinggit(inDrawer),
            )
          : l10n.drawerDialogNoDrawer(drawer.counterName),
      foot: after == null ? null : l10n.drawerLeaves(formatRinggit(after)),
      valueLabel: l10n.drawerAmount,
      value: amount,
      onKey: _key,
      onBackspace: _backspace,
      hint: tooMuch
          ? l10n.drawerPickupTooMuch(formatRinggit(drawer.figures.expected))
          : null,
      commitLabel: switch ((pickup, amount)) {
        (true, null) => l10n.drawerRecordPickup,
        (true, final amount?) => l10n.drawerRecordPickupAmount(
          formatRinggit(amount),
        ),
        (false, null) => l10n.drawerAddFloat,
        (false, final amount?) => l10n.drawerAddFloatAmount(
          formatRinggit(amount),
        ),
      },
      onCommit: ready && !tooMuch
          ? () =>
                Navigator.of(context)
                    .pop(CashDraft(amount: amount, reason: reason))
          : null,
      children: [
        ReasonPicker(
          reasons: widget.reasons,
          selectedId: _reasonId,
          onPick: (id) => setState(() => _reasonId = id),
        ),
      ],
    );
  }
}

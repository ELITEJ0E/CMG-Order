import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/move_merge.dart';
import 'package:pos_terminal/features/tables/domain/move_merge_session.dart';

/// Move and Merge's display text (slice T9 call 20): the domain has none.
extension MoveMergeWords on AppLocalizations {
  /// The mode bar's title, and its Confirm until both tables are picked.
  String moveMergeTitle(MoveMergeMode mode) => switch (mode) {
    MoveMergeMode.move => tablesMoveTable,
    MoveMergeMode.merge => tablesMergeTitle,
  };

  /// The line under the title: what to tap next, or what Confirm will do.
  String moveMergeStep(MoveMerge picks, FloorView? floor) {
    final from = moveMergeTable(floor, picks.from?.id);
    final to = moveMergeTable(floor, picks.to?.id);
    return switch ((picks.mode, picks.step)) {
      (MoveMergeMode.move, MoveMergeStep.pickFirst) => tablesMoveStepFirst,
      (MoveMergeMode.move, MoveMergeStep.pickSecond) => switch (floor
          ?.table(picks.from!.id)
          ?.guests) {
        // Every table seats two.
        final guests? when guests > 2 => tablesMoveStepSecondSeats(guests),
        _ => tablesMoveStepSecond,
      },
      (MoveMergeMode.move, MoveMergeStep.ready) => tablesMoveReady(from, to),
      (MoveMergeMode.merge, MoveMergeStep.pickFirst) => tablesMergeStepFirst,
      (MoveMergeMode.merge, MoveMergeStep.pickSecond) => tablesMergeStepSecond(
        from,
      ),
      (MoveMergeMode.merge, MoveMergeStep.ready) => tablesMergeReady(from, to),
    };
  }

  /// Confirm's label.
  String moveMergeConfirm(MoveMerge picks, FloorView? floor) {
    if (!picks.ready) return moveMergeTitle(picks.mode);
    final from = moveMergeTable(floor, picks.from?.id);
    final to = moveMergeTable(floor, picks.to?.id);
    return switch (picks.mode) {
      MoveMergeMode.move => tablesMoveConfirm(from, to),
      MoveMergeMode.merge => tablesMergeConfirm(from, to),
    };
  }

  /// The toast for [outcome].
  String moveMergeOutcome(MoveMergeOutcome outcome) => switch (outcome) {
    MoveMergeDone(mode: MoveMergeMode.move, :final from, :final to) =>
      tablesMoveDone(from, to),
    MoveMergeDone(mode: MoveMergeMode.merge, :final from, :final to) =>
      tablesMergeDone(from, to),
    MoveMergeRefused(:final code, :final from, :final to)
        when code == RejectionCode.oneBillDiscountPerOrder.value =>
      tablesMergeDiscounts(from, to),
    MoveMergeRefused(:final code, :final from, :final to)
        when code == RejectionCode.discountAppliedTwice.value =>
      tablesMergeSameDiscount(from, to),
    MoveMergeRefused(:final code, :final from, :final to)
        when code == RejectionCode.taxInvoiceExists.value =>
      taxInvoiceMergeRefused(from, to),
    MoveMergeRefused(:final code)
        when code == RejectionCode.trainingMode.value =>
      trainingEndFirst,
    MoveMergeRefused() || MoveMergeChanged() => tablesMoveMergeChanged,
  };

  /// Table [id]'s name alone ("T3"); "Table" for one taken off the floor
  /// since it was picked.
  String moveMergeTable(FloorView? floor, String? id) =>
      (id == null ? null : floor?.table(id)?.name) ?? tableTicketTitleUnnamed;
}

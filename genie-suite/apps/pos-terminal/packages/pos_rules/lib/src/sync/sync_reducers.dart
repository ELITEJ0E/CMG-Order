import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/sync/business_day_reducer.dart';
import 'package:pos_rules/src/sync/clock_reducer.dart';
import 'package:pos_rules/src/sync/commands.dart';
import 'package:pos_rules/src/sync/context.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';
import 'package:pos_rules/src/sync/drawer_reducer.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/order_reducer.dart';
import 'package:pos_rules/src/sync/records.dart';
import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/sync/training_reducer.dart';

/// One entry for the engine: a command, as its envelope, applied to the
/// record it names (the backend's `CommandProcessor` and the shared cases'
/// runner pick the reducer the same way).
abstract final class SyncReducers {
  /// [state] is the record the command changes ([recordsOf] or
  /// [recordsAlsoChanged] names it), as the store has it; null when there is
  /// none. A cash `PaymentTaken` on a drawer session (the second record it
  /// changes) puts its cash in the drawer (`DrawerReducer.cashTaken`); an
  /// `OrderRefunded` or `PaymentRefunded` on one takes its cash out
  /// (`DrawerReducer.cashRefunded`).
  ///
  /// Answers the record's new document, or throws, having changed nothing:
  /// - [CommandRejected] when the command is refused, with the server's code:
  ///   a malformed payload, an unknown type, a check of the reducer's, or a
  ///   rule it breaks ([CommandRejected.violation]);
  /// - [UnsupportedCommand] for a type this app does not apply yet;
  /// - [ArgumentError] when [state] is another record's document than the
  ///   command changes, or for an `OrdersMerged`, which changes two orders
  ///   at once ([applyMerge]);
  /// - [StateError] when [context] lacks what the reducer needs (the outlet's
  ///   settings for an order).
  ///
  /// [stored]: the envelope is from this device's outbox, folded again, its
  /// personal data perhaps taken out once answered ([SyncCommand.parse]).
  static RecordDocument apply(
    RecordDocument? state,
    CommandEnvelope envelope,
    ReducerContext context, {
    bool stored = false,
  }) {
    try {
      return switch (SyncCommand.parse(envelope, stored: stored)) {
        OrdersMerged() => throw ArgumentError.value(
          envelope.type,
          'envelope',
          'changes two orders: apply it with applyMerge',
        ),
        final PaymentTaken command when state is DrawerSessionDocument =>
          DrawerReducer.cashTaken(state, envelope, command),
        final RefundCommand command when state is DrawerSessionDocument =>
          DrawerReducer.cashRefunded(state, envelope, command),
        final OrderCommand command => OrderReducer.apply(
          _as<OrderDocument>(state),
          envelope,
          command,
          context,
        ),
        final BusinessDayOpened command => BusinessDayReducer.open(
          _as<BusinessDayDocument>(state),
          envelope,
          command,
          context,
        ),
        final DrawerCommand command => DrawerReducer.apply(
          _as<DrawerSessionDocument>(state),
          envelope,
          command,
          context,
        ),
        final ClockCommand command => ClockReducer.apply(
          _as<ClockEntryDocument>(state),
          envelope,
          command,
          context,
        ),
        final TrainingCommand command => TrainingReducer.apply(
          _as<TrainingSessionDocument>(state),
          envelope,
          command,
          context,
        ),
      };
    } on RuleViolation catch (violation) {
      throw CommandRejected.violation(violation);
    }
  }

  /// An `OrdersMerged` applied to both orders it names ([recordsOf]): [into]
  /// the target (`order_id`) and [from] the source (`source_order_id`), each
  /// as the store has it, null when there is none. Answers the target, then
  /// the source, after the merge (`OrderReducer.merge`), or throws as [apply]
  /// does, having changed neither; an [ArgumentError] for an envelope that
  /// is not an `OrdersMerged`.
  static (OrderDocument, OrderDocument) applyMerge(
    OrderDocument? into,
    OrderDocument? from,
    CommandEnvelope envelope,
    ReducerContext context, {
    bool stored = false,
  }) {
    try {
      return switch (SyncCommand.parse(envelope, stored: stored)) {
        final OrdersMerged command => OrderReducer.merge(
          into,
          from,
          envelope,
          command,
          context,
        ),
        _ => throw ArgumentError.value(
          envelope.type,
          'envelope',
          'is not an OrdersMerged',
        ),
      };
    } on RuleViolation catch (violation) {
      throw CommandRejected.violation(violation);
    }
  }

  static T? _as<T extends RecordDocument>(RecordDocument? state) =>
      state == null || state is T
      ? state as T?
      : throw ArgumentError.value(
          state.recordType.value,
          'state',
          'is not a $T',
        );
}

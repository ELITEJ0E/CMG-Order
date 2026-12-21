import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';
import 'package:pos_terminal/features/sync/domain/order_numbers.dart';
import 'package:pos_terminal/features/sync/domain/sync_outbox.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'order_book.g.dart';

/// The orders the screens work on, and the one way to change them: the
/// outlet's, or in training this session's practice orders (T16). Which of
/// the two is [orderBookProvider]'s to say, and no screen's.
///
/// An action takes the book once and keeps it to its end. If the mode
/// changes half-way, the book's door refuses it (`training_mode`): both
/// doors read the open session in the transaction that writes. It never goes
/// through the other.
sealed class OrderBook {
  /// The session the orders are practice of; null for the outlet's.
  String? get trainingSessionId;

  /// The open and held orders, oldest first.
  Future<List<OrderDocument>> openOrders();

  /// The order, of any status; null when the book has none. A
  /// [FormatException] when it is one this app cannot read.
  Future<OrderDocument?> read(String id);

  /// The order as it changes; null also for one this app cannot read.
  Stream<OrderDocument?> watchOrder(String id);

  /// The number this counter's next order on [businessDate] takes, not
  /// reserved.
  Future<int> nextNumber(String businessDate);

  /// [number] as the book's orders show it.
  String displayNumber(String prefix, int counterNumber, int number);

  /// What the reducers read for one of its orders; null while not paired.
  Future<ReducerContext?> context();

  /// Applies [commands] by [staffId] (with a manager's [approval], for a
  /// gated action), all or none, and answers each one's order as it now
  /// stands. Throws the [CommandRejected] of a command refused, and
  /// `training_mode` once the till's mode is no longer the book's.
  Future<List<OrderDocument>> submit(
    List<OrderCommand> commands, {
    required String staffId,
    CommandApproval? approval,
  });
}

/// The outlet's real orders: every command goes to the server.
final class OutletOrders extends OrderBook {
  new({required this._database, required this._records, required this._outbox});

  final AppDatabase _database;
  final RecordStore _records;
  final SyncOutbox _outbox;

  @override
  String? get trainingSessionId => null;

  @override
  Future<List<OrderDocument>> openOrders() => _records.openOrders();

  @override
  Future<OrderDocument?> read(String id) async =>
      await _records.read(RecordRef(RecordType.order, id)) as OrderDocument?;

  @override
  Stream<OrderDocument?> watchOrder(String id) => _records.watchOrder(id);

  @override
  Future<int> nextNumber(String businessDate) =>
      nextOrderNumber(_database, businessDate);

  @override
  String displayNumber(String prefix, int counterNumber, int number) =>
      OrderReducer.displayNumber(prefix, counterNumber, number);

  @override
  Future<ReducerContext?> context() => loadReducerContext(_database);

  @override
  Future<List<OrderDocument>> submit(
    List<OrderCommand> commands, {
    required String staffId,
    CommandApproval? approval,
  }) async => (await _outbox.submit(
    commands,
    staffId: staffId,
    approval: approval,
  )).cast();

  /// Takes order [id] into the store as the server has it ([document], read
  /// a moment ago), for a command on an order this tablet does not hold.
  /// Answers it as stored. The outlet's alone: the server has no practice
  /// order.
  Future<OrderDocument?> hold(String id, Json document) async {
    final context = await this.context();
    if (context == null) throw StateError('The tablet is not paired.');
    await _records.applyServer(RecordType.order, id, document, context);
    return await read(id);
  }
}

/// The practice orders of one training session: nothing leaves the tablet.
final class PracticeOrderBook extends OrderBook {
  new(this._practice, this._database, this.trainingSessionId);

  final PracticeStore _practice;
  final AppDatabase _database;

  @override
  final String trainingSessionId;

  @override
  Future<List<OrderDocument>> openOrders() =>
      _practice.openOrders(trainingSessionId);

  @override
  Future<OrderDocument?> read(String id) => _practice.read(id);

  @override
  Stream<OrderDocument?> watchOrder(String id) => _practice.watchOrder(id);

  @override
  Future<int> nextNumber(String businessDate) =>
      _practice.nextNumber(businessDate);

  @override
  String displayNumber(String prefix, int counterNumber, int number) =>
      OrderReducer.practiceNumber(prefix, counterNumber, number);

  @override
  Future<ReducerContext?> context() => loadPracticeContext(_database);

  @override
  Future<List<OrderDocument>> submit(
    List<OrderCommand> commands, {
    required String staffId,
    CommandApproval? approval,
  }) => _practice.submit(
    trainingSessionId,
    commands,
    staffId: staffId,
    approval: approval,
  );
}

/// The outlet's real orders, in training or not. For [orderBook] alone (and
/// a test of a screen the mode changed under).
@Riverpod(keepAlive: true)
OutletOrders outletOrders(Ref ref) => OutletOrders(
  database: ref.watch(appDatabaseProvider),
  records: ref.watch(recordStoreProvider),
  outbox: ref.watch(syncOutboxProvider),
);

/// The orders the till works on now, by its open training session in the
/// store and nothing else. Null until that has been read, and then nothing
/// sells: taking the outlet's meanwhile could ring practice as a sale.
///
/// A new book only when the session is another one, so that a sync which
/// brings the session again leaves the ticket alone.
@Riverpod(keepAlive: true)
OrderBook? orderBook(Ref ref) {
  final read = ref.watch(
    trainingSessionIdProvider.select(
      (session) => session.isLoading || session.hasError || !session.hasValue
          ? null
          : (id: session.value),
    ),
  );
  return switch (read) {
    null => null,
    (id: null) => ref.watch(outletOrdersProvider),
    (:final String id) => PracticeOrderBook(
      ref.watch(practiceStoreProvider),
      ref.watch(appDatabaseProvider),
      id,
    ),
  };
}

// Each of these chooses between one provider per book. A single stream
// rebuilt on a switch would keep its last value until the next, and so show
// the other mode's orders for a moment.

/// The book's open and held orders, as the screens show them.
@Riverpod(keepAlive: true)
AsyncValue<List<OrderDocument>> openOrders(Ref ref) =>
    switch (ref.watch(orderBookProvider)) {
      null => const AsyncLoading(),
      OutletOrders() => ref.watch(outletOpenOrdersProvider),
      PracticeOrderBook(:final trainingSessionId) => ref.watch(
        practiceOpenOrdersProvider(trainingSessionId),
      ),
    };

/// The book's orders with a round the kitchen has not handed over (T15a's
/// Queue): the outlet's are from any till.
@Riverpod(keepAlive: true)
AsyncValue<List<OrderDocument>> kitchenOrders(Ref ref) =>
    switch (ref.watch(orderBookProvider)) {
      null => const AsyncLoading(),
      OutletOrders() => ref.watch(outletKitchenOrdersProvider),
      PracticeOrderBook(:final trainingSessionId) => ref.watch(
        practiceKitchenOrdersProvider(trainingSessionId),
      ),
    };

/// Order [orderId] of the book, as it changes (any status): Checkout's.
@riverpod
AsyncValue<OrderDocument?> bookOrder(Ref ref, String orderId) => switch (ref
    .watch(orderBookProvider)) {
  null => const AsyncLoading(),
  final book => ref.watch(_orderOfProvider(orderId, book.trainingSessionId)),
};

/// Order [orderId] of the outlet's, or of [session]'s book: a provider of
/// its own for each, as above.
@riverpod
Stream<OrderDocument?> _orderOf(Ref ref, String orderId, String? session) =>
    session == null
    ? ref.watch(recordStoreProvider).watchOrder(orderId)
    : ref.watch(practiceStoreProvider).watchOrder(orderId);

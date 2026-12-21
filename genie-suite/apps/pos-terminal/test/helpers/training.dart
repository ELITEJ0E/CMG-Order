import 'package:drift/drift.dart' show OrderingTerm;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/checkout/domain/receipt_token.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';

import 'catalog_fixtures.dart';
import 'till.dart';

/// The session [storeTraining] opens.
const trainingSession = '0193b000-0000-7000-8000-000000007100';

/// Puts this till in training: an open session of its own, as the feed
/// brings it.
Future<void> storeTraining(AppDatabase db) => _store(db, endedAt: null);

/// Ends [storeTraining]'s session.
Future<void> storeTrainingEnded(AppDatabase db) =>
    _store(db, endedAt: Time.format(DateTime(2026, 12, 10, 14, 30)));

Future<void> _store(AppDatabase db, {required String? endedAt}) async {
  final context = (await loadReducerContext(db))!;
  final terminal = context.terminal;
  final at = Time.format(DateTime(2026, 12, 10, 14));
  await RecordStore(db, OutboxStore(db)).applyServer(
    RecordType.trainingSession,
    trainingSession,
    {
      'id': trainingSession,
      'outlet_id': terminal.outletId,
      'counter_id': terminal.counterId,
      'device_id': terminal.deviceId,
      'started_at': at,
      'started_by': cashierId,
      'approved_by': null,
      'ended_at': endedAt,
      'ended_by': endedAt == null ? null : cashierId,
      'flags': const <Object?>[],
      'changed_at': endedAt ?? at,
      'revision': endedAt == null ? 1 : 2,
    },
    context,
  );
}

/// Puts the running app in training, and waits for its screens to follow.
Future<void> startTraining(
  WidgetTester tester,
  ProviderContainer container,
) async {
  // As this till's Start does: no notice that training came back.
  container
      .read(trainingModeProvider.notifier)
      .startedHereForTest(trainingSession);
  await storeTraining(container.read(appDatabaseProvider));
  await tester.pumpAndSettle();
}

/// A screen that still has the outlet's orders while the till is in
/// training, as for the moment its mode changes under it: what it sends must
/// be refused by the store.
final Override keepsOutletOrders = orderBookProvider.overrideWith(
  (ref) => ref.watch(outletOrdersProvider),
);

/// Everything stored for the outlet's orders, to compare byte for byte.
Future<List<StoredOrder>> outletRows(AppDatabase db) => (db.select(
  db.storedOrders,
)..orderBy([(o) => OrderingTerm.asc(o.id)])).get();

/// Everything stored for practice orders.
Future<List<PracticeOrder>> practiceRows(AppDatabase db) => (db.select(
  db.practiceOrders,
)..orderBy([(o) => OrderingTerm.asc(o.id)])).get();

/// A [CommandRejected] with [code].
Matcher refused(RejectionCode code) =>
    throwsA(isA<CommandRejected>().having((r) => r.reason, 'reason', code));

/// Training started and ended through the outbox, as the till does it.
extension TillTraining on Till {
  Future<String> startTraining() async {
    final id = newId();
    await outbox.submit([
      TrainingStarted(trainingSessionId: id),
    ], staffId: managerId);
    return id;
  }

  /// Opens a practice order at table [tableName] with one burger and sends
  /// it to the kitchen, through the practice store; answers its ID.
  Future<String> practiseTable(String tableName) async {
    final catalog = (await this.catalog())!;
    final item = catalog.items.firstWhere((item) => item.code == 'BUR-001');
    final line = NewLine(
      lineId: newId(),
      itemId: item.id,
      itemCode: item.code,
      categoryId: item.categoryId,
      name: item.name,
      itemPrice: Money.sen(item.price),
      quantity: 1,
    );
    final at = await table(tableName);
    final session = (await openTrainingSession(
      db,
      server.deviceId,
    ).getSingle()).id;
    final orderId = newId();
    await practice.submit(session, [
      OrderOpened(
        orderId: orderId,
        orderType: OrderType.dineIn,
        number: await practice.nextNumber('2026-12-10'),
        businessDate: '2026-12-10',
        tableId: at.id,
        guests: at.seats,
        trainingSessionId: session,
      ),
      LinesAdded(
        orderId: orderId,
        lines: [line],
        bill: billAfter(catalog, OrderType.dineIn, [
          line.toOrderLine(),
        ], const []),
      ),
      RoundSent(orderId: orderId, roundId: newId(), lineIds: [line.lineId]),
    ], staffId: cashierId);
    return orderId;
  }

  Future<void> endTraining(String id) =>
      outbox.submit([TrainingEnded(trainingSessionId: id)], staffId: cashierId);

  /// A practice takeaway order of [quantity] Nasi Lemak in the open
  /// session, through the practice store: paid in cash and completed unless
  /// [paid] is false (then still open). Answers its ID.
  Future<String> practiseSale({int quantity = 1, bool paid = true}) async {
    const date = '2026-12-10';
    final session = (await openTrainingSession(
      db,
      server.deviceId,
    ).getSingle()).id;
    final orderId = newId();
    await practice.submit(session, [
      OrderOpened(
        orderId: orderId,
        orderType: OrderType.takeaway,
        number: await practice.nextNumber(date),
        businessDate: date,
        trainingSessionId: session,
      ),
      linesFor(orderId, nasiLemakId, quantity: quantity),
    ], staffId: cashierId);
    if (!paid) return orderId;
    final order = (await practice.read(orderId))!;
    await practice.submit(session, [
      Till.payment(orderId, Tender.cash, order.bill.total, date),
      RoundSent(
        orderId: orderId,
        roundId: newId(),
        lineIds: [for (final line in order.lines) line.id],
      ),
      OrderCompleted(
        orderId: orderId,
        bill: order.bill,
        receiptToken: newReceiptToken(),
        businessDate: date,
      ),
    ], staffId: cashierId);
    return orderId;
  }
}

import 'dart:convert';

import 'package:drift/drift.dart' show OrderingTerm;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart' show pumpEventQueue;
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/receipt_token.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/pairing/domain/pairing_code.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/data/sync_state_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/sync/domain/order_numbers.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';
import 'package:pos_terminal/features/sync/domain/sync_outbox.dart';
import 'package:terminal_api/terminal_api.dart' show CatalogTableResource;

import 'api_container.dart';
import 'catalog_fixtures.dart';
import 'fake_sync_server.dart';
import 'fakes.dart';

/// A tablet against a [FakeSyncServer]: the real store (in memory), the
/// real engine, outbox and repositories, a connection the test sets, and a
/// clock it moves.
///
/// A submit does not nudge the engine unless `nudges`: the test says when
/// sync runs, so it can look between a push and the next.
class Till {
  new({
    FakeSyncServer? server,
    DateTime? start,
    bool nudges = false,
    List<Override> overrides = const [],
  }) : server = server ?? FakeSyncServer(),
       now = start ?? DateTime(2026, 12, 10, 14, 31) {
    api = ApiHarness(
      respond: (options) => this.server.respond(options),
      clock: () => now,
      overrides: [
        connectionMonitorProvider.overrideWith(_newMonitor),
        if (!nudges)
          syncOutboxProvider.overrideWith(
            (ref) => SyncOutbox(
              database: ref.watch(appDatabaseProvider),
              outbox: ref.watch(outboxStoreProvider),
              records: ref.watch(recordStoreProvider),
              state: ref.watch(syncStateStoreProvider),
              nudge: () {},
              now: () => now,
            ),
          ),
        ...overrides,
      ],
    );
  }

  final FakeSyncServer server;
  DateTime now;

  /// The connection every app on this till sees: the first one's and each
  /// [ApiHarness.restart]'s monitor (a notifier serves one container).
  ConnectionStatus _connection = ConnectionOnline(lastSeen: _start);
  final _monitors = <FakeConnectionMonitor>[];

  FakeConnectionMonitor _newMonitor() {
    final monitor = FakeConnectionMonitor(_connection);
    _monitors.add(monitor);
    return monitor;
  }

  void _connect(ConnectionStatus connection) {
    _connection = connection;
    for (final monitor in _monitors) {
      monitor.set(connection);
    }
  }

  late final ApiHarness api;

  static final _start = DateTime(2026, 12, 10, 14, 31);

  ProviderContainer get container => api.container;
  AppDatabase get db => api.database;
  SyncEngine get engine => container.read(syncEngineProvider.notifier);
  SyncStatus get status => container.read(syncEngineProvider);
  SyncOutbox get outbox => container.read(syncOutboxProvider);
  OrderBook get book => container.read(orderBookProvider)!;
  PracticeStore get practice => container.read(practiceStoreProvider);
  OutboxStore get outboxStore => container.read(outboxStoreProvider);
  RecordStore get records => container.read(recordStoreProvider);
  SyncStateStore get syncState => container.read(syncStateStoreProvider);
  CatalogRepository get catalogs => container.read(catalogRepositoryProvider);

  /// Pairs with the server's code and runs the first sync (the snapshot,
  /// the catalogue, the staff).
  Future<void> pairAndSync() async {
    await pair();
    await sync();
  }

  /// Pairs, and waits for the session to have the device (so the engine's
  /// first build is a paired one).
  Future<void> pair() async {
    await container
        .read(deviceRepositoryProvider)
        .pair(PairingCode.tryParse('ABCD2345')!);
    // Listened to, as the app's screens do, so it stays.
    container
      ..listen(deviceSessionProvider, (_, _) {})
      ..listen(orderBookProvider, (_, _) {});
    for (var i = 0; i < 100; i++) {
      if (container.read(deviceSessionProvider).value != null &&
          container.read(orderBookProvider) != null) {
        return;
      }
      await pumpEventQueue();
    }
    throw StateError('The session never saw the device.');
  }

  /// One sync run, as Sync now starts it.
  Future<void> sync() => engine.syncNow();

  void goOffline() => _connect(ConnectionOffline(since: now));
  void goOnline() => _connect(ConnectionOnline(lastSeen: now));

  /// Opens a takeaway order of [quantity] Nasi Lemak and gives its ID.
  Future<String> openOrder({int quantity = 1, String date = '2026-12-10'}) =>
      _sell(nasiLemakId, quantity: quantity, date: date);

  Future<String> _sell(
    String itemId, {
    required int quantity,
    required String date,
  }) async {
    final orderId = newId();
    await outbox.submit([
      OrderOpened(
        orderId: orderId,
        orderType: OrderType.takeaway,
        number: await nextOrderNumber(db, date),
        businessDate: date,
      ),
      linesFor(orderId, itemId, quantity: quantity),
    ], staffId: cashierId);
    return orderId;
  }

  /// Opens a takeaway order of [quantity] Nasi Lemak and pays it as the
  /// ticket does: a payment of each of [tenders] (each but the last an
  /// equal share of the bill, the last the rest; cash rounded to 5 sen, as
  /// the test catalogue's outlet rounds), the round sent, the order
  /// completed. Gives its ID.
  Future<String> payOrder({
    int quantity = 1,
    List<Tender> tenders = const [Tender.cash],
    String date = '2026-12-10',
  }) async {
    final orderId = await openOrder(quantity: quantity, date: date);
    final order =
        (await records.read(RecordRef(RecordType.order, orderId)))!
            as OrderDocument;
    final total = order.bill.total;
    final share = Money.sen(total.sen ~/ tenders.length);
    await outbox.submit([
      for (final (index, tender) in tenders.indexed)
        payment(
          orderId,
          tender,
          index == tenders.length - 1
              ? total - share * (tenders.length - 1)
              : share,
          date,
        ),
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

  static PaymentTaken payment(
    String orderId,
    Tender tender,
    Money amount,
    String date,
  ) {
    final rounding = tender.isCash
        ? CashRounding.toFiveSen(amount).adjustment
        : Money.zero;
    return PaymentTaken(
      orderId: orderId,
      paymentId: newId(),
      tender: tender,
      amount: amount,
      rounding: rounding,
      received: tender.isCash ? amount + rounding : null,
      offline: false,
      reason: null,
      provider: null,
      providerName: null,
      approvalCode: null,
      traceNumber: null,
      reference: null,
      businessDate: date,
    );
  }

  /// A `LinesAdded` of [quantity] of [itemId] (no options), billed.
  LinesAdded linesFor(String orderId, String itemId, {int quantity = 1}) {
    final catalog = testCatalog();
    final item = catalog.item(itemId)!;
    final line = NewLine(
      lineId: newId(),
      itemId: item.id,
      itemCode: item.code,
      categoryId: item.categoryId,
      name: item.name,
      itemPrice: Money.sen(item.price),
      quantity: quantity,
    );
    final bill = BillCalculator(catalog.charges)
        .calculate(OrderType.takeaway, [line.toOrderLine().toLine()]);
    return LinesAdded(
      orderId: orderId,
      lines: [line],
      bill: BillTotals.of(bill),
    );
  }

  /// The table [name] of the stored catalogue (the server's floor).
  Future<CatalogTableResource> table(String name) async => (await catalog())!
      .areas
      .expand((area) => area.tables)
      .firstWhere((table) => table.name == name);

  /// Opens a dine-in order at table [tableName] of the stored catalogue
  /// (its seats the guests) with one of each item of [codes], as a table's
  /// first item does, and gives its ID.
  Future<String> seatTable(
    String tableName, {
    List<String> codes = const ['BUR-001'],
    String date = '2026-12-10',
  }) async {
    final catalog = (await this.catalog())!;
    final table = await this.table(tableName);
    final orderId = newId();
    final lines = [
      for (final code in codes)
        () {
          final item = catalog.items.firstWhere((item) => item.code == code);
          return NewLine(
            lineId: newId(),
            itemId: item.id,
            itemCode: item.code,
            categoryId: item.categoryId,
            name: item.name,
            itemPrice: Money.sen(item.price),
            quantity: 1,
          );
        }(),
    ];
    await outbox.submit([
      OrderOpened(
        orderId: orderId,
        orderType: OrderType.dineIn,
        number: await nextOrderNumber(db, date),
        businessDate: date,
        tableId: table.id,
        guests: table.seats,
      ),
      LinesAdded(
        orderId: orderId,
        lines: lines,
        bill: billAfter(catalog, OrderType.dineIn, [
          for (final line in lines) line.toOrderLine(),
        ], const []),
      ),
    ], staffId: cashierId);
    return orderId;
  }

  /// Sends every unsent line of order [orderId] to the kitchen as a round.
  Future<void> sendRound(String orderId) async {
    final order =
        (await records.read(RecordRef(RecordType.order, orderId)))!
            as OrderDocument;
    await outbox.submit([
      RoundSent(
        orderId: orderId,
        roundId: newId(),
        lineIds: [
          for (final line in order.lines)
            if (line.status == LineStatus.unsent) line.id,
        ],
      ),
    ], staffId: cashierId);
  }

  /// The stored order row, or null.
  Future<StoredOrder?> order(String id) => (db.select(
    db.storedOrders,
  )..where((o) => o.id.equals(id))).getSingleOrNull();

  /// The stored order's document, decoded.
  Future<Map<String, Object?>?> orderDocument(String id) async {
    final row = await order(id);
    return row == null
        ? null
        : jsonDecode(row.document) as Map<String, Object?>;
  }

  Future<List<OutboxCommand>> outboxRows() => (db.select(
    db.outbox,
  )..orderBy([(o) => OrderingTerm(expression: o.sequence)])).get();

  Future<List<OutboxCommand>> pending() => outboxStore.pending(limit: 1000);

  Future<SyncStateRow?> state() => db.select(db.syncState).getSingleOrNull();

  Future<Catalog?> catalog() async {
    final row = await catalogs.stored();
    return row == null ? null : Catalog.tryFromRow(row);
  }
}

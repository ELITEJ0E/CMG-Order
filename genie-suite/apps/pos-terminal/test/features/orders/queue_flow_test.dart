import 'dart:io';

import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';
import 'package:pos_terminal/features/orders/domain/queue_actions.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/tables/domain/table_actions.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/queue_orders.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/till.dart';
import '../../helpers/training.dart';

/// The Queue over the real store, outbox and sync (slice T15a): this till,
/// and another whose commands reach the server straight.
void main() {
  late Till till;

  QueueActions actions() => till.container.read(queueActionsProvider.notifier);

  Future<KitchenQueue> queue() async {
    await pumpEventQueue();
    // Not returned straight: in an async function `read` would be inferred
    // at `FutureOr`, which Riverpod can't listen at.
    final board = till.container.read(kitchenQueueProvider);
    return board!;
  }

  RoundStatus onServer(String orderId, [int round = 0]) =>
      OrderDocument.fromJson(till.server.records[(RecordType.order, orderId)])
          .rounds[round]
          .status;

  /// Syncs, and checks the server took every command as this till did.
  Future<void> agrees(String orderId) async {
    await till.sync();
    expect(await till.pending(), isEmpty);
    expect(
      await till.orderDocument(orderId),
      till.server.records[(RecordType.order, orderId)],
    );
  }

  /// Voids the open order [id] as a manager on another till.
  void voidElsewhere(String id) => till.server.applyFromOtherDevice([
    OrderVoided(
      orderId: id,
      reason: 'Customer left',
      businessDate: '2026-12-10',
    ),
  ], approval: const CommandApproval(managerId, Permission.voidUnpaidOrder));

  setUp(() async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    till.container
      ..listen(queueActionsProvider, (_, _) {})
      ..listen(kitchenQueueProvider, (_, _) {});
    await till.pairAndSync();
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
  });

  tearDown(() => till.container.dispose());

  /// A table's order of one burger, sent to the kitchen.
  Future<String> sentTable([String table = 'T7']) async {
    final id = await till.seatTable(table);
    await till.sendRound(id);
    return id;
  }

  test('a table order: Start, Ready, Collected and Undo, each on the '
      'server', () async {
    final id = await sentTable();
    expect((await queue()).newCards.single.tableName, 'T7');

    await actions().move(
      (await queue()).newCards.single,
      RoundStatus.preparing,
    );
    await agrees(id);
    expect(onServer(id), RoundStatus.preparing);

    await actions().move((await queue()).preparing.single, RoundStatus.ready);
    await agrees(id);
    expect(onServer(id), RoundStatus.ready);

    final ready = (await queue()).ready.single;
    await actions().move(ready, RoundStatus.collected);
    await agrees(id);
    expect(onServer(id), RoundStatus.collected);
    expect((await queue()).count, 0);

    till.now = till.now.add(const Duration(minutes: 2));
    await actions().undoCollected(ready);
    await agrees(id);
    expect(onServer(id), RoundStatus.ready);
    // Back at the end of Ready, its wait starting again.
    expect((await queue()).ready.single.minutes(till.now), 0);
  });

  test('a table sends two rounds: Ready on one serves its items on the '
      'ticket', () async {
    final id = await sentTable();
    final catalog = (await till.catalog())!;
    final item = itemByCode(catalog, 'SID-001');
    final line = NewLine(
      lineId: newId(),
      itemId: item.id,
      itemCode: item.code,
      categoryId: item.categoryId,
      name: item.name,
      itemPrice: Money.sen(item.price),
      quantity: 1,
    );
    final order =
        (await till.records.read(RecordRef(RecordType.order, id)))!
            as OrderDocument;
    await till.outbox.submit([
      LinesAdded(
        orderId: id,
        lines: [line],
        bill: billAfter(catalog, order.type, [
          ...order.lines,
          line.toOrderLine(),
        ], const []),
      ),
    ], staffId: cashierId);
    till.now = till.now.add(const Duration(minutes: 1));
    await till.sendRound(id);

    final cards = (await queue()).newCards;
    expect([for (final card in cards) card.roundNumber], [1, 2]);
    await actions().move(cards.first, RoundStatus.ready);

    final ticket = ticketControllerProvider(TableTicket(tableIdOf('T7')));
    till.container.listen(ticket, (_, _) {});
    late OrderTicket shown;
    for (var i = 0; i < 50; i++) {
      await pumpEventQueue();
      if (till.container.read(ticket) case final OrderTicket state) {
        shown = state;
        break;
      }
    }
    expect(
      {for (final sent in shown.sentRounds) sent.round.id: sent.served},
      {cards[0].roundId: true, cards[1].roundId: false},
    );
    await agrees(id);
  });

  test('two tills press Ready: accepted, nothing changes twice', () async {
    final id = await sentTable();
    await till.sync();
    final card = (await queue()).newCards.single;
    till.server.applyFromOtherDevice([
      RoundStatusSet(
        orderId: id,
        roundId: card.roundId,
        status: RoundStatus.ready,
      ),
    ]);

    await actions().move(card, RoundStatus.ready);
    await agrees(id);
    expect(onServer(id), RoundStatus.ready);
    expect((await queue()).ready, hasLength(1));
  });

  test('a late Start from this till never takes back a Collected', () async {
    final id = await sentTable();
    await till.sync();
    final card = (await queue()).newCards.single;
    till.goOffline();
    await actions().move(card, RoundStatus.preparing);
    till.server.applyFromOtherDevice([
      RoundStatusSet(
        orderId: id,
        roundId: card.roundId,
        status: RoundStatus.collected,
      ),
    ]);
    till.goOnline();
    await agrees(id);
    expect(onServer(id), RoundStatus.collected);
    expect((await queue()).count, 0);
  });

  test("offline, another till's order moves here and is sent later", () async {
    final id = await sentTable();
    await till.sync();
    till.goOffline();
    await actions().move(
      (await queue()).newCards.single,
      RoundStatus.preparing,
    );
    expect((await queue()).preparing, hasLength(1));
    expect(onServer(id), RoundStatus.newRound);
    expect(await till.pending(), hasLength(1));

    till.goOnline();
    await agrees(id);
    expect(onServer(id), RoundStatus.preparing);
  });

  group('an order voided on another till', () {
    test('leaves the board; a press on its card is refused', () async {
      final id = await sentTable();
      await till.sync();
      final card = (await queue()).newCards.single;
      voidElsewhere(id);
      await till.sync();
      expect((await queue()).count, 0);

      await expectLater(
        actions().move(card, RoundStatus.preparing),
        throwsA(
          isA<CommandRejected>().having(
            (refused) => refused.reason,
            'reason',
            RejectionCode.orderClosed,
          ),
        ),
      );
    });

    test('before this till knows: the server refuses the move, and the '
        'board follows the server', () async {
      final id = await sentTable();
      await till.sync();
      voidElsewhere(id);
      await actions().move(
        (await queue()).newCards.single,
        RoundStatus.preparing,
      );
      await agrees(id);
      expect((await queue()).count, 0);
    });
  });

  test("a moved order's card follows it; a merged order's goes to the "
      'target, at its status', () async {
    final moved = await sentTable('T3');
    final other = await sentTable();
    await actions().move(
      (await queue()).newCards.firstWhere((card) => card.orderId == moved),
      RoundStatus.preparing,
    );
    final tables = till.container.read(tableActionsProvider.notifier);
    await tables.move(orderId: moved, tableId: tableIdOf('T4'));
    expect((await queue()).preparing.single.tableName, 'T4');

    await tables.merge(sourceOrderId: moved, targetOrderId: other);
    final board = await queue();
    expect(board.count, 2);
    expect(board.preparing.single.orderId, other);
    expect(board.preparing.single.tableName, 'T7');
    expect(board.newCards.single.tableName, 'T7');
  });

  test('a paid takeaway is a card until it is collected', () async {
    till.container.dispose();
    till = Till();
    till.container
      ..listen(queueActionsProvider, (_, _) {})
      ..listen(kitchenQueueProvider, (_, _) {});
    await till.pairAndSync();
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);

    final id = await till.payOrder();
    final card = (await queue()).newCards.single;
    expect((card.orderId, card.isDineIn), (id, false));
    await actions().move(card, RoundStatus.ready);
    await actions().move((await queue()).ready.single, RoundStatus.collected);
    await agrees(id);
    expect((await queue()).count, 0);
  });

  test("in training the board is the practice orders', and the real one is "
      'back after it', () async {
    final real = await sentTable();
    await till.sync();
    expect((await queue()).newCards.single.orderId, real);

    final session = await till.startTraining();
    expect((await queue()).count, 0);

    final practice = await till.practiseTable('T3');
    final card = (await queue()).newCards.single;
    expect((card.orderId, card.tableName), (practice, 'T3'));
    await actions().move(card, RoundStatus.ready);
    expect((await queue()).ready.single.orderId, practice);

    await till.endTraining(session);
    final [back] = (await queue()).newCards;
    expect((back.orderId, back.tableName), (real, 'T7'));
    await agrees(real);
    expect(till.server.orders.keys, [real]);
  });

  group('the store', () {
    test(
      'gives the orders with a round not collected, and only those',
      () async {
        final db = AppDatabase(NativeDatabase.memory());
        addTearDown(db.close);
        await seedStore(
          db,
          device: testDevice(),
          staff: testStaff,
          catalog: hungryHouseCatalog(),
        );
        await storeServerOrders(db, [
          queueOrderJson(1, rounds: [(RoundStatus.newRound, 1)]),
          queueOrderJson(2, rounds: [(RoundStatus.collected, 1)]),
          queueOrderJson(
            3,
            table: 'T7',
            rounds: [(RoundStatus.collected, 9), (RoundStatus.ready, 1)],
          ),
          queueOrderJson(4, table: 'T3', rounds: [], lines: []),
          queueOrderJson(
            5,
            rounds: [(RoundStatus.newRound, 1)],
            status: OrderStatus.voided,
          ),
          queueOrderJson(
            6,
            rounds: [(RoundStatus.preparing, 1)],
            status: OrderStatus.refunded,
          ),
        ]);
        final orders = await RecordStore(
          db,
          OutboxStore(db),
        ).watchKitchenOrders().first;
        expect({for (final order in orders) order.number}, {1, 3, 6});
      },
    );

    test('keeps every card at its column over a restart', () async {
      final folder = Directory.systemTemp.createTempSync('queue');
      addTearDown(() => folder.deleteSync(recursive: true));
      final file = File('${folder.path}/pos.sqlite');
      var db = AppDatabase(NativeDatabase(file));
      await seedStore(
        db,
        device: testDevice(),
        staff: testStaff,
        catalog: hungryHouseCatalog(),
      );
      await storeServerOrders(db, f03Orders());
      await db.close();

      db = AppDatabase(NativeDatabase(file));
      addTearDown(db.close);
      final board = KitchenQueue.of(
        hungryHouseCatalog(),
        await RecordStore(db, OutboxStore(db)).watchKitchenOrders().first,
        from: DateTime(2026, 12, 10),
      );
      expect(
        [
          for (final cards in [board.newCards, board.preparing, board.ready])
            [for (final card in cards) card.number],
        ],
        [
          ['T1-0419'],
          ['T1-0418', 'T1-0420'],
          ['T1-0417'],
        ],
      );
    });
  });
}

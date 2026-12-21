import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/table_actions.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/till.dart';

/// Move and merge (slice T9 call 15) on a till against the fake server,
/// with Hungry House's menu and floor.
void main() {
  final catalog = hungryHouseCatalog();
  const seniorCitizen = '01a2789f-b08c-766e-ac3e-d71226c80b6a';
  const mallTenant = '01a2789f-b08e-7a08-a811-7a1387f651df';

  late Till till;

  TableActions actions() => till.container.read(tableActionsProvider.notifier);

  Future<OrderDocument> order(String id) async =>
      (await till.records.read(RecordRef(RecordType.order, id)))!
          as OrderDocument;

  Future<FloorTableView> floorTable(String name) async {
    await pumpEventQueue();
    return till.container.read(floorViewProvider)!.table(tableIdOf(name))!;
  }

  /// Syncs, and checks the server took every command as the tablet applied
  /// it: no flags, the same documents on both.
  Future<void> agrees(List<String> orderIds) async {
    await till.sync();
    expect(await till.pending(), isEmpty);
    for (final id in orderIds) {
      final local = await till.orderDocument(id);
      expect(local, till.server.records[(RecordType.order, id)]);
      expect(local!['flags'], isEmpty);
    }
  }

  /// Another device adds one [code] to order [orderId] on the server.
  void addedElsewhere(String orderId, String code) {
    final stored = RecordDocument.fromJson(
      RecordType.order,
      till.server.records[(RecordType.order, orderId)],
    ) as OrderDocument;
    final item = itemByCode(catalog, code);
    final line = NewLine(
      lineId: newId(),
      itemId: item.id,
      itemCode: item.code,
      categoryId: item.categoryId,
      name: item.name,
      itemPrice: Money.sen(item.price),
      quantity: 1,
    );
    till.server.applyFromOtherDevice([
      LinesAdded(
        orderId: orderId,
        lines: [line],
        bill: billAfter(catalog, stored.type, [
          ...stored.lines,
          line.toOrderLine(),
        ], stored.discounts),
      ),
    ]);
  }

  setUp(() async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    till.container
      ..listen(tableActionsProvider, (_, _) {})
      ..listen(floorViewProvider, (_, _) {});
    await till.pairAndSync();
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
  });

  tearDown(() => till.container.dispose());

  test("move takes the order to the free table; the old one's free", () async {
    final id = await till.seatTable('T3');
    await till.sendRound(id);

    final moved = await actions().move(orderId: id, tableId: tableIdOf('T4'));

    expect(moved.id, id);
    expect(moved.tableId, tableIdOf('T4'));
    expect((await order(id)).tableId, tableIdOf('T4'));
    expect((await floorTable('T3')).state, TableState.free);
    expect((await floorTable('T4')).order!.id, id);
    await agrees([id]);
  });

  test("merge takes the source's lines, rounds and guests onto the target's "
      'bill; the source is merged', () async {
    till.now = DateTime.utc(2026, 12, 10, 6, 40);
    final source = await till.seatTable('T1', codes: ['BUR-001']);
    await till.sendRound(source);
    till.now = DateTime.utc(2026, 12, 10, 6, 50);
    final target = await till.seatTable('T3', codes: ['BUR-002']);
    await till.sendRound(target);
    await till.sync();
    final before = await order(target);
    final from = await order(source);

    final merged = await actions().merge(
      sourceOrderId: source,
      targetOrderId: target,
    );

    expect(merged.id, target);
    expect([for (final l in merged.lines) l.itemCode], ['BUR-002', 'BUR-001']);
    expect(
      [for (final r in merged.rounds) r.id],
      [from.rounds.single.id, before.rounds.single.id],
    );
    expect(merged.guests, seatsOf('T1') + seatsOf('T3'));
    expect(merged.seatedAt, from.seatedAt);
    expect(merged.tableId, tableIdOf('T3'));
    expect(merged.bill.total > before.bill.total, isTrue);
    final gone = await order(source);
    expect(gone.status, OrderStatus.merged);
    expect(gone.mergedInto, target);
    expect((await floorTable('T1')).state, TableState.free);
    expect((await floorTable('T3')).order!.id, target);
    await agrees([target, source]);
  });

  test('a merge of two orders with a bill discount each is refused, both '
      'as they were', () async {
    final source = await till.seatTable('T1');
    final target = await till.seatTable('T3');
    TicketController ticket(String table) => till.container.read(
      ticketControllerProvider(TableTicket(tableIdOf(table))).notifier,
    );
    await ticket('T1').applyDiscount(source, seniorCitizen);
    await ticket('T3').applyDiscount(target, mallTenant);
    final before = [
      await till.orderDocument(source),
      await till.orderDocument(target),
    ];

    await expectLater(
      actions().merge(sourceOrderId: source, targetOrderId: target),
      throwsA(
        isA<CommandRejected>().having(
          (r) => r.code,
          'code',
          RejectionCode.oneBillDiscountPerOrder.value,
        ),
      ),
    );

    expect([
      await till.orderDocument(source),
      await till.orderDocument(target),
    ], before);
    await agrees([source, target]);
  });

  test('a merge the server refuses on sync folds both orders back to the '
      "server's", () async {
    final source = await till.seatTable('T1');
    final target = await till.seatTable('T3');
    await till.sync();
    till.server.applyFromOtherDevice([
      OrderCancelled(
        orderId: source,
        reason: 'Customer changed mind',
        businessDate: '2026-12-10',
      ),
    ]);

    await actions().merge(sourceOrderId: source, targetOrderId: target);
    expect((await order(source)).status, OrderStatus.merged);
    await till.sync();

    expect(await till.pending(), isEmpty);
    final kept = await order(target);
    expect([for (final l in kept.lines) l.itemCode], ['BUR-001']);
    expect(kept.guests, seatsOf('T3'));
    expect((await order(source)).status, OrderStatus.cancelled);
    expect(
      await till.orderDocument(source),
      till.server.records[(RecordType.order, source)],
    );
  });

  test('a pending merge is folded again when the feed brings a change to the '
      'source', () async {
    final source = await till.seatTable('T1');
    final target = await till.seatTable('T3', codes: ['BUR-002']);
    await till.sync();

    await actions().merge(sourceOrderId: source, targetOrderId: target);
    addedElsewhere(source, 'SID-001');
    // Blocked, so the merge stays pending through the feed.
    till.server.refuseNextBatch = 'invalid_batch';
    await till.sync();

    expect(await till.pending(), hasLength(1));
    final refolded = await order(target);
    expect(
      [for (final l in refolded.lines) l.itemCode],
      ['BUR-002', 'BUR-001', 'SID-001'],
    );
    expect((await order(source)).status, OrderStatus.merged);

    // Sent, the merge is taken with the other device's line, its bill (the
    // tablet's, without that line) flagged as differing.
    await till.engine.unblock();
    expect(await till.pending(), isEmpty);
    for (final id in [target, source]) {
      expect(
        await till.orderDocument(id),
        till.server.records[(RecordType.order, id)],
      );
    }
    final merged = await order(target);
    expect(
      [for (final l in merged.lines) l.itemCode],
      ['BUR-002', 'BUR-001', 'SID-001'],
    );
    expect([for (final f in merged.flags) f.code], ['bill_differs']);
  });
}

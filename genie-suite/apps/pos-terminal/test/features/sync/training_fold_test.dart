import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';
import '../../helpers/training.dart';

/// Real work not yet sent, folded while the till is in training (T16a call
/// 9): every command in the outbox was made outside training, so the mode of
/// now must not drop it from what the screens show. A payment lost here
/// would be charged again after training.
void main() {
  late Till till;

  setUp(() async {
    till = Till();
    await till.pairAndSync();
  });

  Future<Map<String, Object?>?> shown(RecordRef ref) async =>
      (await till.records.read(ref))?.toJson();

  /// The feed brings [ref] again as the server has it, then the record is
  /// folded again as after a refusal.
  Future<void> syncs(RecordRef ref) async {
    final before = await shown(ref);
    expect(before, isNotNull);
    final context = (await loadReducerContext(till.db))!;
    expect(context.terminal.inTraining, isTrue);

    if (till.server.records[(ref.type, ref.id)] case final document?) {
      await till.records.applyServer(ref.type, ref.id, document, context);
      expect(await shown(ref), before, reason: 'a feed page');
    }
    await till.records.refold(ref, context);
    expect(await shown(ref), before, reason: 'a refold');
  }

  test('a payment taken offline stays on its order', () async {
    final id = await till.openOrder();
    await till.sync();
    till.goOffline();
    final ref = RecordRef(RecordType.order, id);
    final order = (await till.records.read(ref))! as OrderDocument;
    await till.outbox.submit([
      Till.payment(id, Tender.card, order.bill.total, '2026-12-10'),
    ], staffId: cashierId);

    await till.startTraining();
    await syncs(ref);
    expect(
      ((await till.records.read(ref))! as OrderDocument).payments,
      hasLength(1),
    );
  });

  test('an order the server has never seen stays', () async {
    till.goOffline();
    final id = await till.payOrder();
    await till.startTraining();
    await syncs(RecordRef(RecordType.order, id));
  });

  test('two tables merged offline stay merged', () async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    await till.pairAndSync();
    final into = await till.seatTable('T3');
    final from = await till.seatTable('T5');
    await till.sync();
    till.goOffline();
    final (target, source) = (
      (await till.records.read(RecordRef(RecordType.order, into)))!
          as OrderDocument,
      (await till.records.read(RecordRef(RecordType.order, from)))!
          as OrderDocument,
    );
    await till.outbox.submit([
      OrdersMerged(
        orderId: into,
        sourceOrderId: from,
        bill: billAfter((await till.catalog())!, OrderType.dineIn, [
          ...target.lines,
          ...source.lines,
        ], const []),
      ),
    ], staffId: cashierId);

    await till.startTraining();
    await syncs(RecordRef(RecordType.order, into));
    await syncs(RecordRef(RecordType.order, from));
  });

  test("a drawer's float stays, and the drawer it opened", () async {
    final id = newId();
    final ref = RecordRef(RecordType.drawerSession, id);
    const float = CommandApproval(managerId, Permission.addFloat);
    await till.outbox.submit(
      [
        DrawerOpened(
          drawerSessionId: id,
          businessDate: '2026-12-10',
          openingFloat: const Money.sen(20000),
        ),
      ],
      staffId: cashierId,
      approval: float,
    );
    await till.sync();
    till.goOffline();
    await till.outbox.submit(
      [
        FloatAdded(
          drawerSessionId: id,
          amount: const Money.sen(5000),
          reason: 'Small change',
        ),
      ],
      staffId: cashierId,
      approval: float,
    );
    await till.payOrder();

    await till.startTraining();
    await syncs(ref);
  });

  test('the session itself folds again, and stays open', () async {
    till.goOffline();
    final session = await till.startTraining();
    await syncs(RecordRef(RecordType.trainingSession, session));
    expect((await loadReducerContext(till.db))!.terminal.inTraining, isTrue);
  });
}

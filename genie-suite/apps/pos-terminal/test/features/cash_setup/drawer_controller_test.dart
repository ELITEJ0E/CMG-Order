import 'package:drift/drift.dart' show Value;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/database/outbox_refs.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer_history.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/till.dart';

const _manager = Approval(approverId: managerId);

void main() {
  late Till till;

  DrawerActions actions() =>
      till.container.read(drawerActionsProvider.notifier);

  Future<void> signIn(String id) async {
    final member = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == id);
    till.container.read(signedInStaffProvider.notifier).signIn(member);
  }

  Future<DrawerSessionDocument?> local(String id) async =>
      await till.records.read(RecordRef(RecordType.drawerSession, id))
          as DrawerSessionDocument?;

  DrawerSessionDocument server(String id) => RecordDocument.fromJson(
    RecordType.drawerSession,
    till.server.records[(RecordType.drawerSession, id)],
  ) as DrawerSessionDocument;

  List<String> codes(List<Flag> flags) => [for (final f in flags) f.code];

  setUp(() async {
    till = Till();
    till.container.listen(businessDayProvider, (_, _) {});
    await till.pairAndSync();
    await signIn(cashierId);
    await pumpEventQueue();
    expect(
      till.container.read(businessDayProvider),
      BusinessDayOpen(DateTime(2026, 12, 10)),
    );
  });

  test('Add float with no drawer opens one; again it adds a float; then a '
      'pickup, a no sale and a matching count, each approved', () async {
    final opened = await actions().addFloat(
      const Money.sen(20000),
      reason: 'Opening float',
      approval: _manager,
    );
    expect(opened.isOpen, isTrue);
    expect(opened.openingFloat, const Money.sen(20000));
    expect(opened.businessDate, '2026-12-10');
    expect(opened.openedBy, cashierId);

    final topped = await actions().addFloat(
      const Money.sen(5000),
      reason: 'Top up change',
      approval: _manager,
    );
    expect(topped.id, opened.id);
    expect(topped.floatsAdded, const Money.sen(5000));

    await actions().pickUp(
      const Money.sen(10000),
      reason: 'Scheduled pickup',
      approval: _manager,
    );
    await actions().openWithoutSale(reason: 'Change money', approval: _manager);
    final counted = await actions().count(
      const Money.sen(15000),
      reason: null,
      approval: _manager,
    );
    expect(counted.status, DrawerStatus.counted);
    expect(counted.variance, Money.zero);
    expect(
      [for (final m in counted.movements) m.kind],
      [
        MovementKind.openingFloat,
        MovementKind.floatAdded,
        MovementKind.cashPickup,
        MovementKind.noSale,
        MovementKind.count,
      ],
    );
    expect([
      for (final m in counted.movements) m.approvedBy,
    ], List.filled(5, managerId));
    expect(codes(counted.flags), isEmpty);

    final rows = await till.outboxRows();
    expect(
      [for (final row in rows) row.type],
      [
        'DrawerOpened',
        'FloatAdded',
        'CashPickedUp',
        'DrawerOpenedWithoutSale',
        'DrawerCounted',
      ],
    );
    final ref = RecordRef(RecordType.drawerSession, opened.id);
    for (final row in rows) {
      expect(OutboxRefs.decode(row.records), [ref]);
    }

    await till.sync();
    expect(await till.pending(), isEmpty);
    final onServer = server(opened.id);
    expect(onServer.status, DrawerStatus.counted);
    expect(onServer.counted, const Money.sen(15000));
    expect(onServer.movements, hasLength(5));
    expect(codes(onServer.flags), isEmpty, reason: 'no approval_missing');
    expect((await local(opened.id))!.revision, onServer.revision);
  });

  test('a count with a difference carries its reason and variance', () async {
    final opened = await actions().addFloat(
      const Money.sen(20000),
      reason: 'Opening float',
      approval: _manager,
    );
    final counted = await actions().count(
      const Money.sen(18000),
      reason: 'Change given wrongly',
      approval: _manager,
    );
    expect(counted.variance, const Money.sen(-2000));
    expect(counted.varianceReason, 'Change given wrongly');
    expect(codes(counted.flags), isEmpty);

    await till.sync();
    expect(server(opened.id).variance, const Money.sen(-2000));
    expect(codes(server(opened.id).flags), isEmpty);

    // A new Add float opens a second session for the day.
    final second = await actions().addFloat(
      const Money.sen(10000),
      reason: 'Opening float',
      approval: _manager,
    );
    expect(second.id, isNot(opened.id));
  });

  test('pickup, no sale and count need an open drawer', () async {
    await expectLater(
      actions().pickUp(Money.zero, reason: 'x', approval: _manager),
      throwsStateError,
    );
    await expectLater(
      actions().openWithoutSale(reason: 'x', approval: _manager),
      throwsStateError,
    );
    await expectLater(
      actions().count(Money.zero, reason: null, approval: _manager),
      throwsStateError,
    );
    expect(await till.outboxRows(), isEmpty);
  });

  test('Current drawer and Drawer history follow the store', () async {
    final sub = till.container.listen(currentDrawerProvider, (_, _) {});
    till.container.listen(drawerHistoryRowsProvider, (_, _) {});
    await pumpEventQueue();
    final empty = sub.read()!;
    expect(empty.session, isNull);
    expect(empty.counterName, 'Counter 1');
    expect(empty.businessDate, '2026-12-10');

    await actions().addFloat(
      const Money.sen(20000),
      reason: 'Opening float',
      approval: _manager,
    );
    await actions().pickUp(
      const Money.sen(5000),
      reason: 'Scheduled pickup',
      approval: _manager,
    );
    await pumpEventQueue();
    final drawer = sub.read()!;
    expect(drawer.isOpen, isTrue);
    expect(drawer.figures.expected, const Money.sen(15000));
    expect(drawer.openedByName, isNotNull);
    expect(
      [
        for (final row in till.container.read(drawerHistoryRowsProvider))
          row.kind,
      ],
      [MovementKind.cashPickup, MovementKind.openingFloat],
    );
  });

  group('a cash payment', () {
    Future<(String, PaymentTaken, Money)> payCash() async {
      final orderId = await till.openOrder();
      final order =
          (await till.records.read(RecordRef(RecordType.order, orderId)))!
              as OrderDocument;
      final total = order.bill.total;
      final rounded = CashRounding.toFiveSen(total);
      final payment = PaymentTaken(
        orderId: orderId,
        paymentId: newId(),
        tender: Tender.cash,
        amount: total,
        rounding: rounded.adjustment,
        received: const Money.sen(5000),
        offline: false,
        reason: null,
        provider: null,
        providerName: null,
        approvalCode: null,
        traceNumber: null,
        reference: null,
        businessDate: '2026-12-10',
      );
      return (orderId, payment, rounded.amount);
    }

    test('with a drawer open: one command, two records, no flag; the '
        'server agrees', () async {
      final drawer = await actions().addFloat(
        const Money.sen(20000),
        reason: 'Opening float',
        approval: _manager,
      );
      final (orderId, payment, cash) = await payCash();
      final answers = await till.outbox.submit([payment], staffId: cashierId);

      // One answer per command: the order.
      final order = answers.single as OrderDocument;
      expect(order.payments.single.drawerSessionId, drawer.id);
      expect(codes(order.flags), isNot(contains('cash_without_drawer')));
      expect((await local(drawer.id))!.cashSales, cash);

      final row = (await till.outboxRows()).last;
      expect(OutboxRefs.decode(row.records), [
        RecordRef(RecordType.order, orderId),
        RecordRef(RecordType.drawerSession, drawer.id),
      ]);

      await till.sync();
      expect(await till.pending(), isEmpty);
      expect(server(drawer.id).cashSales, cash);
      final onServer = RecordDocument.fromJson(
        RecordType.order,
        till.server.orders[orderId],
      ) as OrderDocument;
      expect(onServer.payments.single.drawerSessionId, drawer.id);
      expect(codes(onServer.flags), isNot(contains('cash_without_drawer')));
      expect((await local(drawer.id))!.cashSales, cash);
    });

    test('refused by the server, it comes off the drawer and the order '
        'again', () async {
      final drawer = await actions().addFloat(
        const Money.sen(20000),
        reason: 'Opening float',
        approval: _manager,
      );
      final (orderId, payment, _) = await payCash();
      // The manager who takes it is gone from the server's staff (made
      // inactive in the Back Office meanwhile): staff_not_found.
      till.server.staff = [
        for (final member in till.server.staff)
          if (member['id'] != managerId) member,
      ];
      await till.outbox.submit([payment], staffId: managerId);
      expect((await local(drawer.id))!.cashSales.isPositive, isTrue);

      await till.sync();
      final refused = (await till.outboxRows()).last;
      expect(refused.status, OutboxStatus.rejected);
      expect(refused.code, 'staff_not_found');
      expect((await local(drawer.id))!.cashSales, Money.zero);
      final order =
          (await till.records.read(RecordRef(RecordType.order, orderId)))!
              as OrderDocument;
      expect(order.payments, isEmpty);
    });

    test('with no drawer open: taken and flagged, as T6', () async {
      final (_, payment, _) = await payCash();
      final order =
          (await till.outbox.submit([payment], staffId: cashierId)).single
              as OrderDocument;
      expect(order.payments.single.drawerSessionId, isNull);
      expect(codes(order.flags), contains('cash_without_drawer'));
      expect(OutboxRefs.decode((await till.outboxRows()).last.records), [
        RecordRef(RecordType.order, order.id),
      ]);
    });
  });

  test('an outbox row from before schema 4 (no records) still names its '
      'order', () async {
    final orderId = await till.openOrder();
    await till.db
        .update(till.db.outbox)
        .write(const OutboxCompanion(records: Value(null)));
    final rows = await till.outboxRows();
    expect(rows.every((row) => row.records == null), isTrue);
    expect(OutboxStore.ordersOf(rows), {orderId});
    expect(
      await till.outboxStore.pendingRecords(),
      contains(RecordRef(RecordType.order, orderId)),
    );
    await till.sync();
    expect(await till.pending(), isEmpty);
  });
}

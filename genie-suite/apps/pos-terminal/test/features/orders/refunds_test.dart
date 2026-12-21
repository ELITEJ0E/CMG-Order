import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/outbox_refs.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/checkout/domain/receipt_token.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';

const _manager = Approval(approverId: managerId);
const _reason = ReasonChoice(id: 'r1', label: 'Customer cancelled');

void main() {
  late Till till;

  RefundActions refunds() =>
      till.container.read(refundActionsProvider.notifier);

  Future<OrderDocument> local(String id) async =>
      (await till.records.read(RecordRef(RecordType.order, id)))!
          as OrderDocument;

  OrderDocument onServer(String id) =>
      RecordDocument.fromJson(RecordType.order, till.server.orders[id])
          as OrderDocument;

  DrawerSessionDocument drawerOnServer(String id) => RecordDocument.fromJson(
    RecordType.drawerSession,
    till.server.records[(RecordType.drawerSession, id)],
  ) as DrawerSessionDocument;

  Future<DrawerSessionDocument> localDrawer(String id) async =>
      (await till.records.read(RecordRef(RecordType.drawerSession, id)))!
          as DrawerSessionDocument;

  Future<DrawerSessionDocument> openDrawer() => till.container
      .read(drawerActionsProvider.notifier)
      .addFloat(
        const Money.sen(20000),
        reason: 'Opening float',
        approval: _manager,
      );

  Future<OrderDocument> refund(String orderId) async =>
      await refunds().refundWhole(
        order: await local(orderId),
        serverJson: null,
        reason: _reason,
        approval: _manager,
      );

  List<String> codes(List<Flag> flags) => [for (final f in flags) f.code];

  /// The flags a refund raised.
  List<String> refundFlags(OrderDocument order) => [
    for (final flag in order.flags)
      if (flag.detail['refund_id'] == order.refunds.last.id) flag.code,
  ];

  setUp(() async {
    till = Till();
    till.container.listen(businessDayProvider, (_, _) {});
    await till.pairAndSync();
    final member = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(member);
    await pumpEventQueue();
    expect(
      till.container.read(businessDayProvider),
      BusinessDayOpen(DateTime(2026, 12, 10)),
    );
  });

  test('a cash sale with the drawer open: one command, two records, the '
      "cash out of this counter's drawer; the server agrees", () async {
    final drawer = await openDrawer();
    final orderId = await till.payOrder();
    await till.sync();
    final paid = await local(orderId);

    final refunded = await refund(orderId);
    expect(refunded.status, OrderStatus.refunded);
    final made = refunded.refunds.single;
    expect(made.drawerSessionId, drawer.id);
    expect(made.reason, 'Customer cancelled');
    expect(made.paidBack, paid.collected);
    expect(made.parts.single.tender, Tender.cash);
    expect((await localDrawer(drawer.id)).cashRefunds, paid.collected);

    final row = (await till.outboxRows()).last;
    expect(row.type, 'OrderRefunded');
    expect(OutboxRefs.decode(row.records), [
      RecordRef(RecordType.order, orderId),
      RecordRef(RecordType.drawerSession, drawer.id),
    ]);

    await till.sync();
    expect(await till.pending(), isEmpty);
    final server = onServer(orderId);
    expect(server.status, OrderStatus.refunded);
    expect(server.refunds.single.id, made.id);
    expect(refundFlags(server), isEmpty);
    expect(drawerOnServer(drawer.id).cashRefunds, paid.collected);
    expect((await local(orderId)).status, OrderStatus.refunded);
  });

  test('a card sale: one record, no drawer, nothing rounded', () async {
    await openDrawer();
    final orderId = await till.payOrder(tenders: [Tender.card]);
    final paid = await local(orderId);

    final refunded = await refund(orderId);
    final made = refunded.refunds.single;
    expect(made.drawerSessionId, isNull);
    expect(made.parts.single.tender, Tender.card);
    expect(made.parts.single.amount, paid.bill.total);
    expect(made.parts.single.rounding, Money.zero);
    final row = (await till.outboxRows()).last;
    expect(OutboxRefs.decode(row.records), [
      RecordRef(RecordType.order, orderId),
    ]);

    await till.sync();
    expect(await till.pending(), isEmpty);
    expect(onServer(orderId).status, OrderStatus.refunded);
    expect(refundFlags(onServer(orderId)), isEmpty);
  });

  test('a mixed sale: each payment gets its own back, cash first; only the '
      'cash comes out of the drawer', () async {
    final drawer = await openDrawer();
    final orderId = await till.payOrder(
      quantity: 3,
      tenders: [Tender.card, Tender.cash],
    );
    final paid = await local(orderId);
    final card = paid.payments.firstWhere((p) => !p.tender.isCash);
    final cash = paid.payments.firstWhere((p) => p.tender.isCash);

    final made = (await refund(orderId)).refunds.single;
    expect(
      [for (final part in made.parts) (part.paymentId, part.amount)],
      [(cash.id, cash.amount), (card.id, card.amount)],
    );
    expect(made.parts.first.rounding, cash.rounding);
    expect(made.drawerSessionId, drawer.id);
    expect((await localDrawer(drawer.id)).cashRefunds, cash.collected);

    await till.sync();
    expect(await till.pending(), isEmpty);
    expect(refundFlags(onServer(orderId)), isEmpty);
    expect(drawerOnServer(drawer.id).cashRefunds, cash.collected);
  });

  test('no drawer open: the cash refund is made and flagged '
      'cash_without_drawer on the server', () async {
    final orderId = await till.payOrder();
    final refunded = await refund(orderId);
    expect(refunded.refunds.single.drawerSessionId, isNull);
    expect(refundFlags(refunded), [FlagCode.cashWithoutDrawer.value]);

    await till.sync();
    expect(await till.pending(), isEmpty);
    expect(onServer(orderId).status, OrderStatus.refunded);
    expect(refundFlags(onServer(orderId)), [FlagCode.cashWithoutDrawer.value]);
  });

  group('an order only the server holds', () {
    /// A card sale of [quantity] Nasi Lemak made on another till, which
    /// this tablet has not pulled.
    String otherSale({int quantity = 1}) {
      final orderId = newId();
      final lines = till.linesFor(orderId, nasiLemakId, quantity: quantity);
      final total = lines.bill.total;
      till.server.applyFromOtherDevice([
        OrderOpened(
          orderId: orderId,
          orderType: OrderType.takeaway,
          number: 7,
          businessDate: '2026-12-10',
        ),
        lines,
        PaymentTaken(
          orderId: orderId,
          paymentId: newId(),
          tender: Tender.card,
          amount: total,
          rounding: Money.zero,
          received: null,
          offline: false,
          reason: null,
          provider: null,
          providerName: null,
          approvalCode: null,
          traceNumber: null,
          reference: null,
          businessDate: '2026-12-10',
        ),
        RoundSent(
          orderId: orderId,
          roundId: newId(),
          lineIds: [for (final line in lines.lines) line.lineId],
        ),
        OrderCompleted(
          orderId: orderId,
          bill: lines.bill,
          receiptToken: newReceiptToken(),
          businessDate: '2026-12-10',
        ),
      ]);
      return orderId;
    }

    test("goes into the store as the server's, then the refund; synced, the "
        'server agrees', () async {
      final orderId = otherSale();
      expect(
        await till.records.read(RecordRef(RecordType.order, orderId)),
        isNull,
      );
      final detail = await till.container
          .read(orderHistoryRepositoryProvider)
          .detail(orderId);

      final refunded = await refunds().refundWhole(
        order: detail.document,
        serverJson: detail.json,
        reason: _reason,
        approval: _manager,
      );
      expect(refunded.status, OrderStatus.refunded);
      expect((await local(orderId)).status, OrderStatus.refunded);

      await till.sync();
      expect(await till.pending(), isEmpty);
      expect(onServer(orderId).status, OrderStatus.refunded);
      expect(onServer(orderId).refunds.single.id, refunded.refunds.single.id);
      expect(refundFlags(onServer(orderId)), isEmpty);
    });

    test('refunded meanwhile from another till: refused refund_exceeds_paid '
        "on sync, and the order refolds to the server's", () async {
      final orderId = await till.payOrder(tenders: [Tender.card]);
      await till.sync();
      final order = await local(orderId);

      final plan = await refunds().plan(order);
      final theirs = plan!.command(
        orderId: orderId,
        reason: 'Wrong order',
        businessDate: '2026-12-10',
      );
      till.server.applyFromOtherDevice(
        [theirs],
        staffId: managerId,
        approval: const CommandApproval(managerId, Permission.refund),
      );

      final ours = await refund(orderId);
      expect(ours.refunds.single.id, isNot(theirs.refundId));

      await till.sync();
      final refused = (await till.outboxRows()).last;
      expect(refused.status, OutboxStatus.rejected);
      expect(refused.code, RejectionCode.refundExceedsPaid.value);
      final now = await local(orderId);
      expect(now.status, OrderStatus.refunded);
      expect([for (final r in now.refunds) r.id], [theirs.refundId]);
    });
  });

  test('a partly refunded order (by the server): the whole refund takes '
      'what is left, and the server finds nothing to flag', () async {
    await openDrawer();
    final orderId = await till.payOrder(quantity: 2);
    await till.sync();
    final order = await local(orderId);
    final line = order.lines.single;

    // One of the two refunded on another till, in cash.
    final charges = (await till.catalog())!.charges;
    final bill = RefundCalculator.saleOf(order, charges, {line.id: 1});
    final cash = order.payments.single;
    till.server.applyFromOtherDevice(
      [
        OrderRefunded(
          orderId: orderId,
          refundId: newId(),
          lines: [RefundedLine(line.id, 1)],
          bill: bill,
          parts: [
            RefundPart(
              paymentId: cash.id,
              tender: Tender.cash,
              amount: bill.total,
              rounding: CashRounding.toFiveSen(bill.total).adjustment,
            ),
          ],
          reason: 'Wrong order',
          businessDate: '2026-12-10',
        ),
      ],
      staffId: managerId,
      approval: const CommandApproval(managerId, Permission.refund),
    );
    await till.sync();
    final part = await local(orderId);
    expect(part.status, OrderStatus.partiallyRefunded);

    final plan = (await refunds().plan(part))!;
    expect(
      [for (final l in plan.lines) (l.lineId, l.quantity)],
      [(line.id, 1)],
    );
    expect(plan.bill.total, order.bill.total - bill.total);
    expect(plan.parts.single.paymentId, cash.id);
    expect(plan.parts.single.amount, part.leftToRefund(cash));

    final refunded = await refund(orderId);
    expect(refunded.status, OrderStatus.refunded);
    expect(refunded.refunds.last.paidBack, plan.paidBack);
    await till.sync();
    expect(await till.pending(), isEmpty);
    final server = onServer(orderId);
    expect(server.status, OrderStatus.refunded);
    expect(refundFlags(server), isEmpty);
    expect(codes(server.flags), isNot(contains('refund_differs')));
  });

  group('the business day (call 9)', () {
    Future<void> signIn(Till t) async {
      final member = (await t.db.select(t.db.staffMembers).get()).firstWhere(
        (s) => s.id == cashierId,
      );
      t.container.read(signedInStaffProvider.notifier).signIn(member);
      await pumpEventQueue();
    }

    Future<void> settledAs(Till t, bool Function(BusinessDayState) done) async {
      for (var i = 0; i < 100; i++) {
        if (done(t.container.read(businessDayProvider))) return;
        await pumpEventQueue();
      }
      throw StateError('The business day never settled.');
    }

    test('a day still open from before today: the refund is filed under '
        "that day's date, not today's", () async {
      final late = Till(start: DateTime(2026, 12, 11, 9));
      late.container.listen(businessDayProvider, (_, _) {});
      await late.pairAndSync();
      await signIn(late);
      await settledAs(late, (s) => s is PreviousDayOpen);
      expect(
        late.container.read(businessDayProvider),
        PreviousDayOpen(DateTime(2026, 12, 10)),
      );

      final orderId = await late.payOrder();
      final order =
          (await late.records.read(RecordRef(RecordType.order, orderId)))!
              as OrderDocument;
      final refunded = await late.container
          .read(refundActionsProvider.notifier)
          .refundWhole(
            order: order,
            serverJson: null,
            reason: _reason,
            approval: _manager,
          );
      expect(refunded.refunds.single.businessDate, '2026-12-10');
    });

    test('the day closed: StateError, and nothing is recorded', () async {
      final orderId = await till.payOrder();
      await till.sync();
      till.server.edit(
        RecordType.businessDay,
        businessDayId(syncOutletId, '2026-12-10'),
        (day) => {...day, 'status': 'closed'},
      );
      await till.sync();
      await settledAs(till, (s) => s is BusinessDayClosed);

      await expectLater(refund(orderId), throwsStateError);
      expect((await local(orderId)).refunds, isEmpty);
      expect(await till.pending(), isEmpty);
    });
  });
}

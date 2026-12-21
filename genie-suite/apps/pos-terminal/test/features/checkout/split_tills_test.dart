import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/receipt_token.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/till.dart';

const _takeaway = TakeawayTicket();
const _card = RecordedDraft(tender: Tender.card, approvalCode: 'A10422');
const _manager = Approval(approverId: managerId);

/// One split bill on two tills (slice T10e): this one, A, and B, whose
/// commands reach the server straight. Whatever each did offline, after a
/// sync A has the server's order.
void main() {
  final catalog = hungryHouseCatalog();
  final t3 = TableTicket(tableIdOf('T3'));

  late Till till;

  TicketController ticket([TicketSource source = _takeaway]) =>
      till.container.read(ticketControllerProvider(source).notifier);

  Future<T> settled<T extends Ticket>(
    TicketSource source, [
    ProviderContainer? container,
  ]) async {
    for (var i = 0; i < 200; i++) {
      final state = (container ?? till.container).read(
        ticketControllerProvider(source),
      );
      if (state is T) return state;
      await pumpEventQueue();
    }
    throw StateError('The ticket never settled on $T.');
  }

  Future<OrderDocument> stored(String id) async =>
      (await till.records.read(RecordRef(RecordType.order, id)))!
          as OrderDocument;

  OrderDocument onServer(String id) =>
      OrderDocument.fromJson(till.server.records[(RecordType.order, id)]);

  Set<String> flagsOf(OrderDocument order) => {
    for (final flag in order.flags) flag.code,
  };

  /// Syncs, and expects A to have the server's order, flagged [flags].
  Future<OrderDocument> agreed(
    String id, {
    Set<String> flags = const {},
  }) async {
    await till.sync();
    expect(await till.pending(), isEmpty);
    final order = await stored(id);
    expect(order.toJson(), till.server.records[(RecordType.order, id)]);
    expect(flagsOf(order), flags);
    return order;
  }

  /// An order of three dishes (RM 107.27 to take away), split between
  /// [guests] and on the server.
  Future<(String, OrderDocument)> split(
    int guests, {
    TicketSource source = _takeaway,
  }) async {
    for (final code in ['BUR-003', 'PIT-002', 'STK-002']) {
      final item = itemByCode(catalog, code);
      await ticket(source).addLine(
        item,
        ItemOptionsDraft.forNew(catalog, item, atTable: source is TableTicket),
      );
    }
    final order = (await settled<OrderTicket>(source)).order;
    await ticket(source).setSplit(order.id, SplitMode.equal, [
      for (final amount in SplitCalculator.equally(order.bill.total, guests))
        SplitPart(id: newId(), amount: amount, lines: const [], bill: null),
    ]);
    return (order.id, await agreed(order.id));
  }

  /// A pays guest [number] as [order], what its screen shows, has it.
  Future<OrderDocument> payA(
    OrderDocument order,
    int number, {
    PaymentDraft draft = _card,
    TicketSource source = _takeaway,
  }) {
    final part = SplitView.of(order)!.parts[number - 1];
    return ticket(source).payPart(
      order.id,
      draft,
      splitId: order.split!.id,
      partId: part.partId,
      amount: part.left,
    );
  }

  /// B takes a card payment of guest [number] of [order].
  void payB(OrderDocument order, int number) {
    final part = order.split!.parts[number - 1];
    till.server.applyFromOtherDevice([
      _card.toCommand(
        order,
        paymentId: newId(),
        cashRounding: true,
        businessDate: order.businessDate,
        amount: part.amount,
        partId: part.id,
      ),
    ]);
  }

  void completeB(String id) => till.server.applyFromOtherDevice([
    OrderCompleted(
      orderId: id,
      bill: onServer(id).bill,
      receiptToken: newReceiptToken(),
      businessDate: '2026-12-10',
    ),
  ]);

  Future<OrderDocument> refundA(String orderId, String paymentId) => till
      .container
      .read(refundActionsProvider.notifier)
      .refundPayment(
        orderId: orderId,
        paymentId: paymentId,
        reason: const ReasonChoice(id: 'r1', label: 'Customer cancelled'),
        approval: _manager,
      );

  void refundB(String orderId, Payment payment) =>
      till.server.applyFromOtherDevice(
        [
          PaymentRefunded(
            orderId: orderId,
            refundId: newId(),
            part: RefundPart(
              paymentId: payment.id,
              tender: payment.tender,
              amount: payment.amount,
              rounding: Money.zero,
            ),
            reason: 'Payment issue',
            businessDate: '2026-12-10',
          ),
        ],
        staffId: managerId,
        approval: const CommandApproval(managerId, Permission.refund),
      );

  Matcher refusedWith(RejectionCode code) =>
      throwsA(isA<CommandRejected>().having((e) => e.code, 'code', code.value));

  Future<StaffMember> cashier() async =>
      (await till.db.select(till.db.staffMembers).get()).firstWhere(
        (member) => member.id == cashierId,
      );

  setUp(() async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    till.container
      ..listen(ticketControllerProvider(_takeaway), (_, _) {})
      ..listen(ticketControllerProvider(t3), (_, _) {})
      ..listen(floorViewProvider, (_, _) {})
      ..listen(businessDayProvider, (_, _) {});
    await till.pairAndSync();
    till.container.read(signedInStaffProvider.notifier).signIn(await cashier());
    await settled<DraftTicket>(_takeaway);
    await settled<DraftTicket>(t3);
  });

  for (final (where, source) in [('a takeaway', _takeaway), ('a table', t3)]) {
    test('$where: A pays guest 1 and B guest 2; A has guest 3 next, whose '
        'payment completes it', () async {
      final (id, order) = await split(3, source: source);
      await payA(order, 1, source: source);
      payB(order, 2);
      final both = await agreed(id);
      expect(SplitView.of(both)!.next()!.number, 3);
      expect(both.status, OrderStatus.open);

      await payA(both, 3, source: source);
      final done = await agreed(id);
      expect(done.status, OrderStatus.completed);
      expect(done.payments, hasLength(3));
    });
  }

  test('B pays guest 1 while A is on guest 1: nothing is sent, and A is on '
      'guest 2', () async {
    final (id, shown) = await split(3);
    payB(shown, 1);
    await till.sync();
    final sent = (await till.outboxRows()).length;
    await expectLater(payA(shown, 1), throwsA(isA<PartChanged>()));
    expect((await till.outboxRows()).length, sent);
    final next = CheckoutStage.of(await agreed(id), const CheckoutState());
    expect((next as PayPart).target.number, 2);
    expect(next.target.amount, shown.split!.parts[1].amount);
  });

  group('both offline on the last two parts', () {
    late String id;
    late OrderDocument settledOrder;

    setUp(() async {
      final (order, shown) = await split(3);
      id = order;
      await payA(shown, 1);
      await till.sync();
      till.goOffline();
      final here = await stored(id);
      await payA(here, 2);
      payB(here, 3);
      // Neither saw it paid in full.
      expect((await stored(id)).status, OrderStatus.open);
      expect(onServer(id).status, OrderStatus.open);
      till.goOnline();
      settledOrder = await agreed(id);
    });

    test('it stays open and paid in full; Complete order finishes it '
        'once', () async {
      expect(settledOrder.status, OrderStatus.open);
      expect(
        CheckoutStage.of(settledOrder, const CheckoutState()),
        isA<Settled>(),
      );
      await ticket().completeOrder(id);
      final done = await agreed(id);
      expect(done.status, OrderStatus.completed);
      await expectLater(
        ticket().completeOrder(id),
        refusedWith(RejectionCode.orderNotOpen),
      );
      expect(await till.pending(), isEmpty);
    });

    test('completed on both: the server refuses the second, and the first '
        'one’s receipt stands', () async {
      till.goOffline();
      await ticket().completeOrder(id);
      final mine = (await stored(id)).receiptToken;
      completeB(id);
      final theirs = onServer(id).receiptToken;
      expect(mine, isNot(theirs));
      till.goOnline();
      await till.sync();
      expect([
        for (final sent in till.server.batches.last) sent['type'],
      ], contains('OrderCompleted'));
      final done = await agreed(id);
      expect(done.status, OrderStatus.completed);
      expect(done.receiptToken, theirs);
      expect(done.receipts, isEmpty);
    });
  });

  test('both offline on the same part: both stand, flagged, and nothing is '
      'due twice; paying one back clears what is over', () async {
    final (id, shown) = await split(3);
    till.goOffline();
    await payA(shown, 1);
    payB(shown, 1);
    till.goOnline();
    final order = await agreed(id, flags: {'split_part_overpaid'});
    final view = SplitView.of(order)!;
    expect(view.parts.first.payments, hasLength(2));
    expect(view.parts.first.left, Money.zero);
    expect(view.next()!.number, 2);
    // Guest 1 paid twice: less is left of the bill than guests 2 and 3 owe.
    final total = order.bill.total;
    final part = shown.split!.parts.first.amount;
    expect(view.left, total - part - part);

    await refundA(id, order.payments.last.id);
    final back = await agreed(id, flags: {'split_part_overpaid'});
    final again = SplitView.of(back)!;
    expect(again.parts.first.paid, isTrue);
    expect(again.left, total - part);
  });

  test('both offline on the last part: overpaid is flagged, nothing is '
      'left to pay', () async {
    final (id, shown) = await split(2);
    await payA(shown, 1);
    await till.sync();
    final here = await stored(id);
    till.goOffline();
    await payA(here, 2);
    payB(here, 2);
    till.goOnline();
    final order = await agreed(id, flags: {'split_part_overpaid', 'overpaid'});
    expect(order.status, OrderStatus.completed);
    expect(SplitView.of(order)!.left, Money.zero);
    expect(order.payments, hasLength(3));
  });

  test('B pays guest 1 back first: A’s refund is refused and guest 1 is '
      'due', () async {
    final (id, shown) = await split(2);
    final payment = (await payA(shown, 1)).payments.single;
    await agreed(id);
    refundB(id, payment);
    await agreed(id);
    await expectLater(
      refundA(id, payment.id),
      refusedWith(RejectionCode.refundExceedsPaid),
    );
    final order = await agreed(id);
    expect(order.refunds, hasLength(1));
    expect(SplitView.of(order)!.next()!.number, 1);
  });

  test('both pay guest 1 back offline: one refund stands', () async {
    final (id, shown) = await split(2);
    final payment = (await payA(shown, 1)).payments.single;
    await agreed(id);
    till.goOffline();
    await refundA(id, payment.id);
    refundB(id, payment);
    till.goOnline();
    final order = await agreed(id);
    expect(order.refunds, hasLength(1));
    expect(SplitView.of(order)!.next()!.number, 1);
  });

  test('a completed order’s payment is not paid back from Checkout', () async {
    final (id, shown) = await split(2);
    await payA(shown, 1);
    final done = await payA(await stored(id), 2);
    expect(done.status, OrderStatus.completed);
    await expectLater(
      refundA(id, done.payments.first.id),
      refusedWith(RejectionCode.orderNotOpen),
    );
    expect((await agreed(id)).refunds, isEmpty);
  });

  test('B discounts the bill before any payment: its split goes, and A’s '
      'part is not taken', () async {
    final (id, shown) = await split(2);
    final discount = catalog.resource.discounts.firstWhere(
      (discount) => discount.code == 'SENIOR-10',
    );
    final terms = catalog.reducerDiscount(discount.id)!.terms;
    till.server.applyFromOtherDevice([
      DiscountApplied(
        orderId: id,
        discountId: discount.id,
        code: discount.code,
        name: discount.name,
        terms: terms,
        lineId: null,
        bill: billAfter(catalog, shown.type, shown.lines, [
          OrderDiscount(
            discountId: discount.id,
            code: discount.code,
            name: discount.name,
            terms: terms,
            lineId: null,
            taken: Money.zero,
          ),
        ]),
      ),
    ]);
    final order = await agreed(id);
    expect(order.split, isNull);
    expect(order.discounts, hasLength(1));
    await expectLater(payA(shown, 1), throwsA(isA<PartChanged>()));
    expect(CheckoutStage.of(order, const CheckoutState()), isA<WholeBill>());
  });

  for (final (where, source) in [('a takeaway', _takeaway), ('a table', t3)]) {
    test('$where after the app starts again: the ticket is back, its next '
        'unpaid part is due, and it is paid', () async {
      final (id, shown) = await split(3, source: source);
      await payA(shown, 1, source: source);

      final again = till.api.restart()
        ..listen(ticketControllerProvider(source), (_, _) {})
        ..listen(checkoutControllerProvider(id), (_, _) {})
        ..listen(businessDayProvider, (_, _) {})
        ..read(signedInStaffProvider.notifier).signIn(await cashier());
      final order = (await settled<OrderTicket>(source, again)).order;
      for (
        var i = 0;
        i < 200 && again.read(businessDayProvider) is! BusinessDayOpen;
        i++
      ) {
        await pumpEventQueue();
      }
      expect(order.id, id);
      final next = CheckoutStage.of(
        order,
        again.read(checkoutControllerProvider(id)),
      );
      final target = (next as PayPart).target;
      expect(target.number, 2);
      final paid = await again
          .read(ticketControllerProvider(source).notifier)
          .payPart(
            id,
            _card,
            splitId: order.split!.id,
            partId: target.partId,
            amount: target.amount,
          );
      expect(SplitView.of(paid)!.next()!.number, 3);
      await agreed(id);
    });
  }

  test('two parts in cash are in the open drawer, which expects what was '
      'collected; a refund takes it out', () async {
    final actions = till.container.read(drawerActionsProvider.notifier);
    final drawer = await actions.addFloat(
      const Money.sen(20000),
      reason: 'Opening float',
      approval: _manager,
    );
    Future<DrawerSessionDocument> here() async =>
        (await till.records.read(
              RecordRef(RecordType.drawerSession, drawer.id),
            ))!
            as DrawerSessionDocument;

    // RM 53.63 and RM 53.64: RM 53.65 each in cash.
    final (id, shown) = await split(2);
    const cash = CashDraft(received: Money.sen(6000));
    await payA(shown, 1, draft: cash);
    final done = await payA(await stored(id), 2, draft: cash);
    expect(
      [for (final p in done.payments) p.drawerSessionId],
      [drawer.id, drawer.id],
    );
    expect((await here()).cashSales, const Money.sen(10730));
    expect((await here()).expected, const Money.sen(30730));
    await agreed(id);
    expect(
      (await here()).toJson(),
      till.server.records[(RecordType.drawerSession, drawer.id)],
    );

    final (second, third) = await split(2);
    final paid = await payA(third, 1, draft: cash);
    expect((await here()).expected, const Money.sen(36095));
    await refundA(second, paid.payments.single.id);
    expect((await here()).expected, const Money.sen(30730));
    await agreed(second);
    expect(
      (await here()).toJson(),
      till.server.records[(RecordType.drawerSession, drawer.id)],
    );
  });
}

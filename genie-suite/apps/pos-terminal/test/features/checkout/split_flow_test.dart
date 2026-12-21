import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/checkout/domain/cash_entry.dart';
import 'package:pos_terminal/features/checkout/domain/check_draft.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/receipts.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/till.dart';

const _takeaway = TakeawayTicket();
const _card = RecordedDraft(tender: Tender.card, approvalCode: 'A10422');

/// Split bills on a till against the fake server, with Hungry House's menu
/// (slice T10b): what the ticket and Checkout send, and that the server
/// makes the same order of it.
void main() {
  final catalog = hungryHouseCatalog();
  final t3 = TableTicket(tableIdOf('T3'));

  late Till till;
  late List<TicketEvent> events;

  TicketController ticket([TicketSource source = _takeaway]) =>
      till.container.read(ticketControllerProvider(source).notifier);

  Future<T> settled<T extends Ticket>([TicketSource source = _takeaway]) async {
    // What was just done reaches the ticket through the store's streams.
    await pumpEventQueue();
    for (var i = 0; i < 200; i++) {
      final state = till.container.read(ticketControllerProvider(source));
      if (state is T) return state;
      await pumpEventQueue();
    }
    throw StateError('The ticket never settled on $T.');
  }

  Future<OrderDocument> stored(String id) async =>
      (await till.records.read(RecordRef(RecordType.order, id)))!
          as OrderDocument;

  Future<int> sentCount() async => (await till.outboxRows()).length;

  Future<List<Map<String, Object?>>> sent(int from) async => [
    for (final row in (await till.outboxRows()).skip(from))
      jsonDecode(row.envelope) as Map<String, Object?>,
  ];

  Future<List<String>> types(int from) async => [
    for (final envelope in await sent(from)) envelope['type']! as String,
  ];

  /// Syncs, and expects the server to have made the order the tablet did,
  /// flagging only cash taken without a drawer.
  Future<OrderDocument> agreed(String id) async {
    final here = (await stored(id)).toJson();
    await till.sync();
    expect(await till.pending(), isEmpty);
    final there = till.server.records[(RecordType.order, id)];
    expect(there, here);
    final order = await stored(id);
    expect(order.toJson(), there);
    expect(
      {for (final flag in order.flags) flag.code},
      order.payments.any((payment) => payment.tender.isCash)
          ? {'cash_without_drawer'}
          : isEmpty,
    );
    return order;
  }

  /// One of each of [codes] on [source]'s ticket; answers the order's ID.
  Future<String> sell(
    List<String> codes, {
    TicketSource source = _takeaway,
  }) async {
    for (final code in codes) {
      final item = itemByCode(catalog, code);
      await ticket(source).addLine(
        item,
        ItemOptionsDraft.forNew(catalog, item, atTable: source is TableTicket),
      );
    }
    return (await settled<OrderTicket>(source)).order.id;
  }

  /// RM 107.27 to take away.
  Future<String> sell10727() async {
    final id = await sell(['BUR-003', 'PIT-002', 'STK-002']);
    expect((await stored(id)).bill.total, const Money.sen(10727));
    return id;
  }

  List<SplitPart> equally(OrderDocument order, int guests) => [
    for (final amount in SplitCalculator.equally(order.bill.total, guests))
      SplitPart(id: newId(), amount: amount, lines: const [], bill: null),
  ];

  Future<OrderDocument> splitEqually(
    String id,
    int guests, [
    TicketSource source = _takeaway,
  ]) async =>
      await ticket(source)
          .setSplit(id, SplitMode.equal, equally(await stored(id), guests));

  /// Pays the next part as [draft], or [number]'s.
  Future<OrderDocument> payNext(
    String id,
    PaymentDraft draft, {
    int? number,
    TicketSource source = _takeaway,
  }) async {
    final view = SplitView.of(await stored(id))!;
    final part = number == null ? view.next()! : view.parts[number - 1];
    return await ticket(source).payPart(
      id,
      draft,
      splitId: view.split.id,
      partId: part.partId,
      amount: part.left,
    );
  }

  Future<OrderDocument> payAmount(
    String id,
    Money amount,
    PaymentDraft draft,
  ) async => await ticket().payPart(
    id,
    draft,
    splitId: (await stored(id)).split!.id,
    partId: null,
    amount: amount,
  );

  /// A card payment another till takes of part [number] of [order].
  void paidElsewhere(OrderDocument order, int number) {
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

  Future<OrderDocument> refund(String orderId, Payment payment) => till
      .container
      .read(refundActionsProvider.notifier)
      .refundPayment(
        orderId: orderId,
        paymentId: payment.id,
        reason: const ReasonChoice(id: 'r1', label: 'Customer cancelled'),
        approval: const Approval(approverId: managerId),
      );

  Matcher refusedWith(String code) =>
      throwsA(isA<CommandRejected>().having((e) => e.code, 'code', code));

  setUp(() async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    events = [];
    till.container
      ..listen(ticketControllerProvider(_takeaway), (_, _) {})
      ..listen(ticketControllerProvider(t3), (_, _) {})
      ..listen(floorViewProvider, (_, _) {})
      ..listen(businessDayProvider, (_, _) {})
      ..listen(ticketEventsProvider, (_, event) {
        if (event != null) events.add(event);
      });
    await till.pairAndSync();
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((member) => member.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
    await settled<DraftTicket>();
  });

  tearDown(() => till.container.dispose());

  group('equally', () {
    test(
      'two guests, cash then card: the second payment completes the order',
      () async {
        final id = await sell10727();
        var before = await sentCount();
        final split = await splitEqually(id, 2);
        expect(await types(before), ['SplitSet']);
        expect(
          [for (final part in split.split!.parts) part.amount.sen],
          [5363, 5364],
        );
        final shown = await settled<OrderTicket>();
        expect(shown.order.split!.id, split.split!.id);
        await agreed(id);

        before = await sentCount();
        var order = await payNext(
          id,
          const CashDraft(received: Money.sen(6000)),
        );
        expect(await types(before), ['PaymentTaken']);
        final cash = order.payments.single;
        expect(cash.amount, const Money.sen(5363));
        expect(cash.rounding, const Money.sen(2));
        expect(cash.partId, order.split!.parts.first.id);
        expect(cash.receiptToken, matches(RegExp(r'^[0-9a-f]{32}$')));
        expect(order.status, OrderStatus.open);
        final held = await settled<OrderTicket>();
        expect(held.holdsPayment, isTrue);
        expect(held.leftToPay, const Money.sen(5364));
        await agreed(id);

        before = await sentCount();
        order = await payNext(id, _card);
        expect(await types(before), [
          'PaymentTaken',
          'RoundSent',
          'OrderCompleted',
        ]);
        expect(order.status, OrderStatus.completed);
        expect(order.payments.last.partId, order.split!.parts.last.id);
        expect({
          order.receiptToken,
          for (final payment in order.payments) payment.receiptToken,
        }, hasLength(3));
        await agreed(id);
        expect((await settled<DraftTicket>()).displayNumber, 'T1-0002');
        expect(events.whereType<OrderGone>(), isEmpty);
      },
    );

    test('at a table, which is free only after the last part', () async {
      TableState state() =>
          till.container.read(floorViewProvider)!.table(t3.tableId)!.state;
      Future<TableState> stateOnce(TableState wanted) async {
        for (var i = 0; i < 200 && state() != wanted; i++) {
          await pumpEventQueue();
        }
        return state();
      }

      await settled<DraftTicket>(t3);
      final id = await sell(['BUR-001', 'DES-001'], source: t3);
      await ticket(t3).send();
      await sell(['SID-003'], source: t3);
      await splitEqually(id, 3, t3);

      for (var guest = 1; guest <= 2; guest++) {
        final before = await sentCount();
        await payNext(id, _card, source: t3);
        expect(await types(before), ['PaymentTaken']);
        expect((await settled<OrderTicket>(t3)).order.id, id);
        expect(await stateOnce(TableState.free), isNot(TableState.free));
      }
      final before = await sentCount();
      final paid = await payNext(id, _card, source: t3);
      expect(await types(before), [
        'PaymentTaken',
        'RoundSent',
        'OrderCompleted',
      ]);
      expect(paid.status, OrderStatus.completed);
      await agreed(id);
      await settled<DraftTicket>(t3);
      expect(await stateOnce(TableState.free), TableState.free);
    });

    test('the rest as one names no part and completes the order', () async {
      final id = await sell10727();
      await splitEqually(id, 3);
      await payNext(id, _card);
      final order = await payAmount(id, const Money.sen(7152), _card);
      expect(order.status, OrderStatus.completed);
      expect(order.payments.last.partId, isNull);
      await agreed(id);
    });
  });

  test('by item with a shared line', () async {
    final id = await sell10727();
    final order = await stored(id);
    UnitId unit(int line) => (lineId: order.lines[line].id, unit: 0);
    final checks = const CheckDraft()
        .assign([unit(0)], 0)
        .share([unit(1)], {0, 1})
        .assign([unit(2)], 1);
    final split = await ticket().setSplit(
      id,
      SplitMode.item,
      checks.toParts(order, catalog.charges, newId),
    );
    final [first, second] = split.split!.parts;
    expect(first.lines, hasLength(2));
    expect(first.bill!.total, first.amount);
    expect(first.amount + second.amount, const Money.sen(10727));
    // No split_differs: the server works out the same checks.
    await agreed(id);

    // The second check first.
    await payNext(id, _card, number: 2);
    final paid = await payNext(id, _card);
    expect(paid.status, OrderStatus.completed);
    expect([for (final p in paid.payments) p.partId], [second.id, first.id]);
    await agreed(id);
  });

  test('by amount: RM 50.00, then the rest', () async {
    final id = await sell10727();
    await ticket().setSplit(id, SplitMode.amount, const []);
    var order = await payAmount(
      id,
      const Money.sen(5000),
      const CashDraft(received: Money.sen(5000)),
    );
    expect(order.status, OrderStatus.open);
    expect(order.payments.single.partId, isNull);
    expect(order.payments.single.receiptToken, isNotNull);
    await agreed(id);

    order = await payAmount(id, const Money.sen(5727), _card);
    expect(order.status, OrderStatus.completed);
    await agreed(id);
  });

  group('changing the split', () {
    test(
      'a second split takes the place of the first; clearSplit drops it',
      () async {
        final id = await sell10727();
        final first = await splitEqually(id, 2);
        final second = await splitEqually(id, 3);
        expect(second.split!.id, isNot(first.split!.id));
        expect(second.split!.parts, hasLength(3));
        await agreed(id);

        await expectLater(
          ticket().clearSplit(id, first.split!.id),
          refusedWith('split_not_found'),
        );
        final cleared = await ticket().clearSplit(id, second.split!.id);
        expect(cleared.split, isNull);
        expect((await settled<OrderTicket>()).order.split, isNull);
        await agreed(id);
      },
    );

    test('a discount drops it', () async {
      final id = await sell10727();
      await splitEqually(id, 2);
      final discount = catalog.resource.discounts.firstWhere(
        (discount) => discount.code == 'SENIOR-10',
      );
      final order = await ticket().applyDiscount(id, discount.id);
      expect(order.discounts, isNotEmpty);
      expect(order.split, isNull);
      await agreed(id);
    });

    test('refused once a payment is held', () async {
      final id = await sell10727();
      final split = await splitEqually(id, 2);
      await payNext(id, _card);
      await expectLater(splitEqually(id, 3), refusedWith('order_has_payment'));
      await expectLater(
        ticket().clearSplit(id, split.split!.id),
        refusedWith('order_has_payment'),
      );
    });
  });

  group('PartChanged, and nothing sent', () {
    late String id;
    late OrderDocument split;

    setUp(() async {
      id = await sell10727();
      split = await splitEqually(id, 2);
      await till.sync();
    });

    Future<void> expectChanged(Future<OrderDocument> Function() pay) async {
      final before = await sentCount();
      await expectLater(pay(), throwsA(isA<PartChanged>()));
      expect(await sentCount(), before);
    }

    test('when another till paid the part', () async {
      paidElsewhere(split, 1);
      await till.sync();
      await expectChanged(
        () => ticket().payPart(
          id,
          _card,
          splitId: split.split!.id,
          partId: split.split!.parts.first.id,
          amount: split.split!.parts.first.amount,
        ),
      );
    });

    test('when the split is another one, or gone', () async {
      final second = await splitEqually(id, 2);
      await expectChanged(
        () => ticket().payPart(
          id,
          _card,
          splitId: split.split!.id,
          partId: split.split!.parts.first.id,
          amount: split.split!.parts.first.amount,
        ),
      );
      await ticket().clearSplit(id, second.split!.id);
      await expectChanged(
        () => ticket().payPart(
          id,
          _card,
          splitId: second.split!.id,
          partId: second.split!.parts.first.id,
          amount: second.split!.parts.first.amount,
        ),
      );
    });

    test('when the rest is no longer all that is left', () async {
      paidElsewhere(split, 1);
      await till.sync();
      await expectChanged(() => payAmount(id, const Money.sen(10727), _card));
      await expectChanged(() => payAmount(id, const Money.sen(1000), _card));
    });

    test('when an amount is over what is left, or nothing', () async {
      await ticket().setSplit(id, SplitMode.amount, const []);
      await payAmount(id, const Money.sen(10000), _card);
      await expectChanged(() => payAmount(id, const Money.sen(1000), _card));
      await expectChanged(() => payAmount(id, Money.zero, _card));
    });

    test('completing an order with something left', () async {
      await payNext(id, _card);
      await expectChanged(() => ticket().completeOrder(id));
    });
  });

  test(
    'two tills each take a part, neither the last: completeOrder closes it',
    () async {
      final id = await sell10727();
      final split = await splitEqually(id, 2);
      await till.sync();

      till.goOffline();
      paidElsewhere(split, 1);
      var before = await sentCount();
      await payNext(id, _card, number: 2);
      expect(await types(before), ['PaymentTaken']);
      till.goOnline();
      await till.sync();

      final open = await stored(id);
      expect(open.status, OrderStatus.open);
      expect(open.payments, hasLength(2));
      expect(CheckoutStage.of(open, const CheckoutState()), isA<Settled>());

      before = await sentCount();
      final done = await ticket().completeOrder(id);
      expect(await types(before), ['RoundSent', 'OrderCompleted']);
      expect(done.status, OrderStatus.completed);
      expect(await settled<DraftTicket>(), isNotNull);
      await agreed(id);
    },
  );

  group('refunding a part', () {
    test('a cash part goes back rounded, is unpaid again, and is then paid by '
        'card', () async {
      final id = await sell10727();
      await splitEqually(id, 3);
      // RM 35.77, rounded down.
      var order = await payNext(
        id,
        const CashDraft(received: Money.sen(4000)),
        number: 3,
      );
      expect(order.payments.single.rounding, const Money.sen(-2));
      await payNext(id, _card);

      final before = await sentCount();
      order = await refund(id, order.payments.single);
      final [envelope] = await sent(before);
      expect(envelope['type'], 'PaymentRefunded');
      expect(envelope['approval'], {
        'staff_id': managerId,
        'permission': 'refund',
      });
      final part = order.refunds.single.parts.single;
      expect(part.tender, Tender.cash);
      expect(part.amount, const Money.sen(3577));
      expect(part.rounding, const Money.sen(-2));
      expect(order.status, OrderStatus.open);
      expect(
        [for (final p in SplitView.of(order)!.parts) p.paid],
        [true, false, false],
      );
      expect((await settled<OrderTicket>()).leftToPay, const Money.sen(7152));
      await agreed(id);

      await payNext(id, _card);
      final paid = await payNext(id, _card);
      expect(paid.status, OrderStatus.completed);
      await agreed(id);
    });

    test('refunding the only payment lets the split change again', () async {
      final id = await sell10727();
      await splitEqually(id, 2);
      final paid = await payNext(id, _card);
      await refund(id, paid.payments.single);
      final order = await splitEqually(id, 4);
      expect(order.split!.parts, hasLength(4));
      await agreed(id);
    });

    test('refused when the payment is unknown or has nothing left', () async {
      final id = await sell10727();
      await splitEqually(id, 2);
      final payment = (await payNext(id, _card)).payments.single;
      await refund(id, payment);
      final before = await sentCount();
      await expectLater(
        refund(id, payment),
        refusedWith('refund_exceeds_paid'),
      );
      await expectLater(
        till.container
            .read(refundActionsProvider.notifier)
            .refundPayment(
              orderId: id,
              paymentId: newId(),
              reason: const ReasonChoice(id: 'r1', label: 'Other'),
              approval: const Approval(approverId: managerId),
            ),
        refusedWith('payment_not_found'),
      );
      expect(await sentCount(), before);
    });
  });

  test("a part's receipt names its payment", () async {
    final id = await sell10727();
    await splitEqually(id, 2);
    final payment = (await payNext(id, _card)).payments.single;
    final before = await sentCount();
    await requestReceipt(
      till.book,
      orderId: id,
      kind: ReceiptKind.qr,
      staffId: cashierId,
      paymentId: payment.id,
    );
    final [envelope] = await sent(before);
    expect((envelope['payload']! as Map)['payment_id'], payment.id);
    final order = await agreed(id);
    expect(order.receipts.single.paymentId, payment.id);
  });

  group('Checkout', () {
    late String id;
    late CheckoutControllerProvider checkout;

    CheckoutController controller() => till.container.read(checkout.notifier);
    CheckoutState state() => till.container.read(checkout);
    Future<CheckoutStage> stage() async =>
        CheckoutStage.of(await stored(id), state());
    Future<int?> continueToPay() async =>
        await controller().continueToPay(await stored(id), catalog.charges);

    /// What the page passes the commit: what the stage takes now, in cash.
    Future<OrderDocument?> commit() async => await controller().commit(
      CashDue.of(
        ((await stage()) as PayPart).target.amount,
        cashRounding: true,
      ),
    );

    setUp(() async {
      id = await sell10727();
      checkout = checkoutControllerProvider(id);
      till.container.listen(checkout, (_, _) {});
    });

    test('equally from Split bill to the last guest', () async {
      controller()
        ..openSplit()
        ..setGuests(9);
      expect(state().setup!.guests, 6);
      controller().setGuests(2);
      expect(await stage(), isA<SetUp>());
      expect(await continueToPay(), 2);
      expect(state().setup, isNull);
      expect(((await stage()) as PayPart).target.number, 1);

      controller()
        ..selectTab(CheckoutTab.card)
        ..setApprovalCode('A1');
      var order = await commit();
      expect(order!.status, OrderStatus.open);
      // The next guest starts with nothing typed, on the same tab.
      expect(state().tab, CheckoutTab.card);
      expect(state().slip.approvalCode, isEmpty);
      expect(state().paying, isFalse);
      expect(((await stage()) as PayPart).target.number, 2);

      controller().nextPart();
      expect(state().tab, CheckoutTab.cash);
      controller().chip(const Money.sen(6000));
      order = await commit();
      expect(order!.status, OrderStatus.completed);
      expect(order.payments.last.rounding, const Money.sen(1));
      await agreed(id);
    });

    test(
      'Continue with the same parts sends nothing; changed, a new split',
      () async {
        controller().openSplit();
        await continueToPay();
        final first = (await stored(id)).split!.id;

        var before = await sentCount();
        controller().changeSplit(await stored(id));
        expect(state().setup!.guests, 2);
        expect(await continueToPay(), 2);
        expect(await sentCount(), before);
        expect((await stored(id)).split!.id, first);

        before = await sentCount();
        controller()
          ..changeSplit(await stored(id))
          ..setGuests(3);
        expect(await continueToPay(), 3);
        expect(await types(before), ['SplitSet']);
        expect((await stored(id)).split!.id, isNot(first));
        await agreed(id);
      },
    );

    test('Back to full bill clears a stored split, and only that', () async {
      controller().openSplit();
      final before = await sentCount();
      await controller().leaveSplit(await stored(id));
      expect(state().setup, isNull);
      expect(await sentCount(), before);

      controller().openSplit();
      await continueToPay();
      controller().changeSplit(await stored(id));
      await controller().leaveSplit(await stored(id));
      expect(await types(before), ['SplitSet', 'SplitCleared']);
      expect(await stage(), isA<WholeBill>());
      await agreed(id);
    });

    test(
      'by amount: typed sen first, at most what is left, then the next',
      () async {
        controller()
          ..openSplit()
          ..pickMode(SplitMode.amount);
        expect(await continueToPay(), isNull);
        const left = Money.sen(10727);
        for (final key in ['5', '0', '00']) {
          expect(controller().amountKey(key, left: left), isNull);
        }
        // Above what is left: not taken, and the answer is what it made.
        expect(controller().amountKey('0', left: left), const Money.sen(50000));
        expect(state().setup!.typed.amount, const Money.sen(5000));
        expect(await continueToPay(), 0);
        expect(((await stage()) as PayPart).target.amount.sen, 5000);

        controller()
          ..selectTab(CheckoutTab.duitNow)
          ..setReference('DN1');
        await commit();
        final next = (await stage()) as EnterAmount;
        expect((next.number, next.left.sen), (2, 5727));
        // Nothing typed, with no set-up open.
        expect(state().setup, isNull);
        final before = await sentCount();
        for (final key in ['5', '7', '2', '7']) {
          controller().amountKey(key, left: next.left);
        }
        controller().amountBackspace();
        expect(state().setup!.typed.amount, const Money.sen(572));
        controller().amountKey('7', left: next.left);
        expect(await stage(), isA<EnterAmount>());
        expect(await continueToPay(), 0);
        // The split is set once; the amounts are its payments.
        expect(await sentCount(), before);

        controller().setReference('DN2');
        final paid = await commit();
        expect(paid!.status, OrderStatus.completed);
        await agreed(id);
      },
    );

    test('by item: ticked, shared, moved and taken off', () async {
      final order = await stored(id);
      final [first, second, third] = const CheckDraft().free(order);
      controller()
        ..openSplit()
        ..pickMode(SplitMode.item)
        ..pickUnit(first)
        ..pickUnit(third)
        ..pickUnit(third);
      expect(state().setup!.picked, {first});
      controller()
        ..assignPicked(0)
        ..pickUnit(second)
        ..sharePicked({0, 1});
      expect(state().setup!.picked, isEmpty);
      expect(await continueToPay(), isNull);

      controller()
        ..addCheck()
        ..pickUnit(third)
        ..assignPicked(2)
        ..takeOff(second, 1)
        ..removeCheck(1);
      // The second check stays, empty.
      expect(state().setup!.checks.count, 3);
      expect(await continueToPay(), 2);
      final split = (await stored(id)).split!;
      expect([for (final p in split.parts) p.lines.length], [2, 1]);
      await agreed(id);

      // Changing it rebuilds the checks, and the same ones send nothing.
      final before = await sentCount();
      controller().changeSplit(await stored(id));
      expect(state().setup!.mode, SplitMode.item);
      expect(await continueToPay(), 2);
      expect(await sentCount(), before);

      // Check 2 picked: it starts fresh, on Cash.
      controller()
        ..selectTab(CheckoutTab.card)
        ..setApprovalCode('A1')
        ..pickCheck(split.parts.last.id);
      expect(state().tab, CheckoutTab.cash);
      controller().selectTab(CheckoutTab.card);
      expect(state().slip.approvalCode, isEmpty);
      controller().setApprovalCode('A2');
      await commit();
      expect((await stored(id)).payments.single.partId, split.parts.last.id);
    });

    test(
      'switching ways keeps what each had; a line gone leaves its check',
      () async {
        final order = await stored(id);
        final [first, second, third] = const CheckDraft().free(order);
        controller()
          ..openSplit()
          ..setGuests(5)
          ..pickMode(SplitMode.item)
          ..pickUnit(first)
          ..assignPicked(0)
          ..pickUnit(second)
          ..pickMode(SplitMode.amount)
          ..amountKey('5', left: const Money.sen(10727))
          ..pickMode(SplitMode.equal);
        final setup = state().setup!;
        expect(setup.guests, 5);
        expect(setup.typed.amount, const Money.sen(5));
        expect(setup.picked, {second});
        expect(setup.checks.on.keys, [first]);

        await ticket().removeLine(first.lineId);
        await ticket().removeLine(second.lineId);
        controller().pruneSetup(await stored(id));
        expect(state().setup!.checks.on, isEmpty);
        expect(state().setup!.picked, isEmpty);
        expect(const CheckDraft().free(await stored(id)), [third]);
      },
    );

    test('pay rest as one, and back to the guests', () async {
      controller()
        ..openSplit()
        ..setGuests(3);
      await continueToPay();
      controller()
        ..selectTab(CheckoutTab.card)
        ..setApprovalCode('A1');
      await commit();

      controller().payRest(on: true);
      expect(((await stage()) as PayPart).target.number, isNull);
      controller().payRest(on: false);
      expect(((await stage()) as PayPart).target.number, 2);
      controller()
        ..payRest(on: true)
        ..setApprovalCode('A2');
      final paid = await commit();
      expect(paid!.status, OrderStatus.completed);
      expect(paid.payments.last.amount, const Money.sen(7152));
      await agreed(id);
    });

    test(
      'a part another till paid since it was shown is not paid again',
      () async {
        controller().openSplit();
        await continueToPay();
        await till.sync();
        final order = await stored(id);
        // As on the page, which watches the order.
        till.container.listen(bookOrderProvider(id), (_, _) {});
        for (var i = 0; i < 20; i++) {
          await pumpEventQueue();
        }
        controller()
          ..selectTab(CheckoutTab.card)
          ..setApprovalCode('A1');
        // Due as shown, then the other till's payment arrives.
        final due = CashDue.of(
          order.split!.parts.first.amount,
          cashRounding: true,
        );
        paidElsewhere(order, 1);
        await till.sync();
        await expectLater(
          controller().commit(due),
          throwsA(isA<PartChanged>()),
        );
        expect(state().paying, isFalse);
        expect(state().slip.approvalCode, 'A1');
        expect((await stored(id)).payments, hasLength(1));
      },
    );

    test('a settled order completes; one send at a time', () async {
      controller().openSplit();
      await continueToPay();
      await till.sync();
      final order = await stored(id);
      till.goOffline();
      paidElsewhere(order, 1);
      controller()
        ..pickCheck(order.split!.parts.last.id)
        ..selectTab(CheckoutTab.card)
        ..setApprovalCode('A1');
      await commit();
      till.goOnline();
      await till.sync();
      expect(await stage(), isA<Settled>());

      final first = controller().complete();
      expect(state().paying, isTrue);
      expect(await controller().complete(), isNull);
      expect(await continueToPay(), isNull);
      expect((await first)!.status, OrderStatus.completed);
      await agreed(id);
    });

    test('a split refused keeps the set-up', () async {
      final order = await stored(id);
      controller().openSplit();
      await ticket().hold();
      await expectLater(
        controller().continueToPay(order, catalog.charges),
        refusedWith('order_not_open'),
      );
      expect(state().setup, isNotNull);
      expect(state().paying, isFalse);
    });
  });
}

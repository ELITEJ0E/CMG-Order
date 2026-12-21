import 'dart:convert';

import 'package:drift/drift.dart' show Value;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/checkout/domain/cash_entry.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/receipts.dart';
import 'package:pos_terminal/features/checkout/domain/tender_options.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';

const _takeaway = TakeawayTicket();

const _visa = TenderOption(code: 'visa', label: 'Visa');

/// Paying, discounting and the receipt on a till against the fake server,
/// with Hungry House's menu: the batches the ticket sends, what the server
/// makes of them, and what the till keeps.
void main() {
  final catalog = hungryHouseCatalog();

  late Till till;
  late List<TicketEvent> events;

  TicketController ticket() =>
      till.container.read(ticketControllerProvider(_takeaway).notifier);
  Ticket shown() => till.container.read(ticketControllerProvider(_takeaway));

  Future<T> settled<T extends Ticket>([bool Function(T)? done]) async {
    for (var i = 0; i < 200; i++) {
      final state = shown();
      if (state is T && (done == null || done(state))) return state;
      await pumpEventQueue();
    }
    throw StateError('The ticket never settled on $T: ${shown()}.');
  }

  /// The envelopes sent from this till, in order, from the [from]th.
  Future<List<Map<String, Object?>>> sent({int from = 0}) async => [
    for (final row in (await till.outboxRows()).skip(from))
      jsonDecode(row.envelope) as Map<String, Object?>,
  ];

  Future<List<String>> types({int from = 0}) async => [
    for (final envelope in await sent(from: from)) envelope['type']! as String,
  ];

  Future<int> sentCount() async => (await till.outboxRows()).length;

  Future<OrderDocument> stored(String id) async =>
      (await till.records.read(RecordRef(RecordType.order, id)))!
          as OrderDocument;

  OrderDocument serverOrder(String id) => RecordDocument.fromJson(
    RecordType.order,
    till.server.records[(RecordType.order, id)],
  ) as OrderDocument;

  String discountId(String code) =>
      catalog.resource.discounts.firstWhere((d) => d.code == code).id;

  Future<void> signIn(String id) async {
    final member = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == id);
    till.container.read(signedInStaffProvider.notifier).signIn(member);
  }

  Future<void> start(Till t) async {
    till = t;
    events = [];
    till.container
      ..listen(ticketControllerProvider(_takeaway), (_, _) {})
      ..listen(ticketEventsProvider, (_, event) {
        if (event != null) events.add(event);
      });
    await till.pairAndSync();
    await signIn(cashierId);
    await settled<DraftTicket>();
  }

  /// Opens an order with the item [code] (its default options) and answers
  /// the order's ID.
  Future<String> sell(String code, {int quantity = 1}) async {
    final item = itemByCode(catalog, code);
    await ticket().addLine(
      item,
      ItemOptionsDraft.forNew(catalog, item).withQuantity(quantity),
    );
    return (await settled<OrderTicket>()).order.id;
  }

  setUp(() async {
    await start(
      Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson()),
    );
  });

  group('pay', () {
    test('cash sends PaymentTaken, RoundSent and OrderCompleted in one batch '
        'and moves the ticket on with no "order gone"', () async {
      final orderId = await sell('BUR-001');
      final before = await sentCount();

      final paid = await ticket().pay(
        orderId,
        const CashDraft(received: Money.sen(2000)),
      );

      final batch = await sent(from: before);
      expect(
        [for (final e in batch) e['type']],
        ['PaymentTaken', 'RoundSent', 'OrderCompleted'],
      );
      final sequences = [for (final e in batch) e['sequence']! as int];
      expect(sequences, [sequences[0], sequences[0] + 1, sequences[0] + 2]);

      expect(paid.status, OrderStatus.completed);
      expect(paid.receiptToken, matches(RegExp(r'^[0-9a-f]{32}$')));
      expect(paid.rounds.single.status, RoundStatus.newRound);
      expect(paid.lines.single.status, isNot(LineStatus.unsent));
      final local = await stored(orderId);
      expect(local.status, OrderStatus.completed);
      expect(local.receiptToken, paid.receiptToken);

      final next = await settled<DraftTicket>();
      expect(next.displayNumber, 'T1-0002');
      await pumpEventQueue();
      expect(events.whereType<OrderGone>(), isEmpty);
    });

    test('cash rounds to 5 sen: RM 18.23 is 1823 with rounding +2', () async {
      final orderId = await sell('BUR-001');
      final paid = await ticket().pay(
        orderId,
        const CashDraft(received: Money.sen(2000)),
      );
      final payment = paid.payments.single;
      expect(paid.bill.total, const Money.sen(1823));
      expect(payment.amount, const Money.sen(1823));
      expect(payment.rounding, const Money.sen(2));
      expect(payment.received, const Money.sen(2000));
      expect(
        CashDue.of(paid.bill.total, cashRounding: true).due,
        const Money.sen(1825),
      );
    });

    test('cash with rounding off is exact', () async {
      final server = FakeSyncServer()
        ..catalog = (hungryHouseCatalogJson()
          ..update(
            'settings',
            (settings) => {
              ...settings! as Map<String, Object?>,
              'cash_rounding': false,
            },
          ));
      await start(Till(server: server));
      final orderId = await sell('BUR-001');
      final paid = await ticket().pay(
        orderId,
        const CashDraft(received: Money.sen(1823)),
      );
      expect(paid.payments.single.amount, const Money.sen(1823));
      expect(paid.payments.single.rounding, Money.zero);
    });

    test('a card recorded from its slip', () async {
      final orderId = await sell('BUR-001');
      final paid = await ticket().pay(
        orderId,
        const RecordedDraft(
          tender: Tender.card,
          provider: _visa,
          approvalCode: 'A10422',
          traceNumber: '000318',
        ),
      );
      final payment = paid.payments.single;
      expect(payment.tender, Tender.card);
      expect(payment.amount, const Money.sen(1823));
      expect(payment.rounding, Money.zero);
      expect(payment.received, isNull);
      expect(payment.offline, isFalse);
      expect(payment.reason, isNull);
      expect(payment.provider, 'visa');
      expect(payment.providerName, 'Visa');
      expect(payment.approvalCode, 'A10422');
      expect(payment.traceNumber, '000318');
      expect(payment.reference, isNull);
    });

    test('a payment waiting in the outbox from before B4b reads its missing '
        'name as null', () async {
      final orderId = await sell('BUR-001');
      await ticket().pay(
        orderId,
        const RecordedDraft(
          tender: Tender.card,
          provider: _visa,
          approvalCode: 'A10422',
        ),
      );
      // The row as an app before B4b wrote it: no provider_name.
      final row = (await till.outboxRows()).singleWhere(
        (row) => row.type == 'PaymentTaken',
      );
      final envelope = jsonDecode(row.envelope) as Map<String, Object?>;
      (envelope['payload']! as Map<String, Object?>).remove('provider_name');
      await (till.db.update(till.db.outbox)
            ..where((t) => t.commandId.equals(row.commandId)))
          .write(OutboxCompanion(envelope: Value(jsonEncode(envelope))));

      await till.records.refold(
        RecordRef(RecordType.order, orderId),
        (await loadReducerContext(till.db))!,
      );
      final payment = (await stored(orderId)).payments.single;
      expect(payment.provider, 'visa');
      expect(payment.providerName, isNull);
    });

    test('DuitNow QR recorded with its reference', () async {
      final orderId = await sell('BUR-001');
      final paid = await ticket().pay(
        orderId,
        const RecordedDraft(tender: Tender.duitNow, reference: 'DN0001'),
      );
      expect(paid.payments.single.tender, Tender.duitNow);
      expect(paid.payments.single.reference, 'DN0001');
      expect(paid.payments.single.provider, isNull);
      expect(paid.payments.single.providerName, isNull);
    });

    test('an offline card carries its reason', () async {
      final orderId = await sell('BUR-001');
      final paid = await ticket().pay(
        orderId,
        const OfflineDraft(
          kind: OfflineKind.card,
          reason: 'Card terminal offline',
          provider: _visa,
        ),
      );
      final payment = paid.payments.single;
      expect(payment.tender, Tender.card);
      expect(payment.offline, isTrue);
      expect(payment.reason, 'Card terminal offline');
      expect(payment.provider, 'visa');
      expect(payment.providerName, 'Visa');
      expect(payment.approvalCode, isNull);
    });

    test('an offline e-wallet with nothing but the reason', () async {
      final orderId = await sell('BUR-001');
      final paid = await ticket().pay(
        orderId,
        const OfflineDraft(kind: OfflineKind.eWallet, reason: 'Network outage'),
      );
      final payment = paid.payments.single;
      expect(payment.tender, Tender.eWallet);
      expect(payment.offline, isTrue);
      expect(payment.provider, isNull);
      expect(payment.reference, isNull);
    });

    test('an order already holding a payment pays only what is left, and '
        'keeps both', () async {
      final orderId = await sell('BUR-001');
      await till.sync();
      till.server.applyFromOtherDevice([
        PaymentTaken(
          orderId: orderId,
          paymentId: newId(),
          tender: Tender.card,
          amount: const Money.sen(1000),
          rounding: Money.zero,
          received: null,
          offline: false,
          reason: null,
          provider: 'visa',
          providerName: 'Visa',
          approvalCode: 'A1',
          traceNumber: null,
          reference: null,
          businessDate: '2026-12-10',
        ),
      ]);
      await till.sync();
      final held = await stored(orderId);
      expect(held.holdsPayment, isTrue);
      expect(PaymentDraft.leftOf(held), const Money.sen(823));

      final paid = await ticket().pay(
        orderId,
        const RecordedDraft(tender: Tender.duitNow, reference: 'DN2'),
      );
      expect(paid.payments, hasLength(2));
      expect(paid.payments.last.amount, const Money.sen(823));
      expect(paid.status, OrderStatus.completed);
    });

    test('the server takes the batch, flagging only the cash without a '
        'drawer', () async {
      final cashOrder = await sell('BUR-001');
      await ticket().pay(cashOrder, const CashDraft(received: Money.sen(2000)));
      await settled<DraftTicket>();
      final cardOrder = await sell('BUR-001');
      await ticket().pay(
        cardOrder,
        const RecordedDraft(tender: Tender.card, approvalCode: 'A2'),
      );
      await till.sync();

      expect(await till.pending(), isEmpty);
      final cash = serverOrder(cashOrder);
      expect(cash.status, OrderStatus.completed);
      expect([for (final f in cash.flags) f.code], ['cash_without_drawer']);
      expect(serverOrder(cardOrder).flags, isEmpty);
      expect(
        [for (final f in (await stored(cashOrder)).flags) f.code],
        ['cash_without_drawer'],
      );
    });

    test(
      'the checkout controller commits the open tab only when it can',
      () async {
        final orderId = await sell('BUR-001');
        final checkout = checkoutControllerProvider(orderId);
        till.container.listen(checkout, (_, _) {});
        final controller = till.container.read(checkout.notifier);
        final due = CashDue.of(const Money.sen(1823), cashRounding: true);

        expect(await controller.commit(due), isNull);
        controller
          ..key('1')
          ..key('0');
        expect(
          till.container.read(checkout).whyNot(due),
          CommitBlock.cashShort,
        );
        expect(await controller.commit(due), isNull);

        controller.chip(const Money.sen(2000));
        final paid = await controller.commit(due);
        expect(paid!.payments.single.received, const Money.sen(2000));
        expect(till.container.read(checkout).paying, isFalse);
      },
    );
  });

  group('discounts', () {
    test('a bill discount, then another in its place in one batch', () async {
      final orderId = await sell('BUR-001', quantity: 2);
      var before = await sentCount();
      await ticket().applyDiscount(orderId, discountId('SENIOR-10'));
      expect(await types(from: before), ['DiscountApplied']);
      var order = await stored(orderId);
      expect(order.discounts.single.code, 'SENIOR-10');
      expect(order.bill.discount, const Money.sen(344));

      before = await sentCount();
      await ticket().applyDiscount(orderId, discountId('MALL-TENANT-15'));
      final batch = await sent(from: before);
      expect(
        [for (final e in batch) e['type']],
        ['DiscountRemoved', 'DiscountApplied'],
      );
      order = await stored(orderId);
      expect(order.discounts.single.code, 'MALL-TENANT-15');

      await ticket().removeDiscount(orderId, discountId('MALL-TENANT-15'));
      expect((await stored(orderId)).discounts, isEmpty);
      await till.sync();
      expect(await till.pending(), isEmpty);
    });

    test('an item discount is pinned to the first free line of its '
        'category', () async {
      final orderId = await sell('COM-002');
      final comboLine = (await stored(orderId)).lines.single.id;
      await ticket().applyDiscount(orderId, discountId('STUDENT-COMBO-5'));
      final order = await stored(orderId);
      expect(order.discounts.single.lineId, comboLine);
      expect(order.lines.single.discountId, discountId('STUDENT-COMBO-5'));
    });

    test('a manager discount carries the approval in its envelope', () async {
      final orderId = await sell('BUR-001');
      final before = await sentCount();
      await ticket().applyDiscount(
        orderId,
        discountId('SERVICE-RECOVERY-5'),
        approval: const CommandApproval(
          managerId,
          Permission.applyManagerDiscount,
        ),
      );
      final [envelope] = await sent(from: before);
      expect(envelope['approval'], {
        'staff_id': managerId,
        'permission': 'apply_manager_discount',
      });
      await till.sync();
      expect(await till.pending(), isEmpty);
      expect(serverOrder(orderId).discounts.single.code, 'SERVICE-RECOVERY-5');
    });

    test('a manager signed in needs no approval', () async {
      await signIn(managerId);
      final orderId = await sell('BUR-001');
      final before = await sentCount();
      await ticket().applyDiscount(orderId, discountId('SERVICE-RECOVERY-5'));
      final [envelope] = await sent(from: before);
      expect(envelope['approval'], isNull);
      await till.sync();
      expect(await till.pending(), isEmpty);
      expect(serverOrder(orderId).discounts, hasLength(1));
    });

    test('a line added after a discount carries the discounted bill', () async {
      final orderId = await sell('BUR-001');
      await ticket().applyDiscount(orderId, discountId('SENIOR-10'));
      final item = itemByCode(catalog, 'SID-001');
      await ticket().addLine(item, ItemOptionsDraft.forNew(catalog, item));
      await till.sync();
      expect(await till.pending(), isEmpty);
      final server = serverOrder(orderId);
      expect(server.lines, hasLength(2));
      expect([
        for (final f in server.flags) f.code,
      ], isNot(contains('bill_differs')));
      expect(server.bill, (await stored(orderId)).bill);
    });
  });

  group('receipts', () {
    Future<String> paidOrder() async {
      final orderId = await sell('BUR-001');
      await ticket().pay(
        orderId,
        const RecordedDraft(tender: Tender.card, approvalCode: 'A3'),
      );
      return orderId;
    }

    test('print and QR record their kind', () async {
      final orderId = await paidOrder();
      final before = await sentCount();
      await requestReceipt(
        till.book,
        orderId: orderId,
        kind: ReceiptKind.print,
        staffId: cashierId,
      );
      await requestReceipt(
        till.book,
        orderId: orderId,
        kind: ReceiptKind.qr,
        staffId: cashierId,
      );
      final batch = await sent(from: before);
      expect(
        [for (final e in batch) (e['payload']! as Map)['kind']],
        ['print', 'qr'],
      );
      await till.sync();
      expect(await till.pending(), isEmpty);
      expect(
        [for (final r in serverOrder(orderId).receipts) r.kind],
        [ReceiptKind.print, ReceiptKind.qr],
      );
    });

    test('an email receipt keeps the address only until it is answered, '
        'and still refolds', () async {
      final orderId = await paidOrder();
      final before = await sentCount();
      await requestReceipt(
        till.book,
        orderId: orderId,
        kind: ReceiptKind.email,
        staffId: cashierId,
        email: 'farah.z@example.com',
      );
      var [envelope] = await sent(from: before);
      expect((envelope['payload']! as Map)['email'], 'farah.z@example.com');

      // The server's answer (before the pull that clears the row): the
      // stored command loses the address.
      await till.outboxStore.accept(
        envelope['command_id']! as String,
        till.now,
      );
      [envelope] = await sent(from: before);
      expect((envelope['payload']! as Map)['email'], isNull);
      expect(jsonEncode(envelope), isNot(contains('farah')));

      // A refold reads the accepted, redacted command again.
      final ref = RecordRef(RecordType.order, orderId);
      await till.records.refold(ref, (await loadReducerContext(till.db))!);
      final order = await stored(orderId);
      expect(order.receipts.single.kind, ReceiptKind.email);
    });
  });
}

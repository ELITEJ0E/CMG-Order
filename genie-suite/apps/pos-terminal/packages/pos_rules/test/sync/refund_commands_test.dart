import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import 'support/sync_cases.dart';

/// What refunds.json and drawer.json do not reach: the drawer a refund
/// changes besides its order ([recordsAlsoChanged]), [SyncReducers.apply]
/// routing a refund by the record it is applied to, and the payload checks
/// no case makes.
void main() {
  const drawerId = '0193a000-0000-7000-8000-000000000031';
  final refunds = readCases('refunds');
  SyncCase named(String start) =>
      refunds.firstWhere((syncCase) => syncCase.name.startsWith(start));

  final cashSale = named('a whole refund of a cash sale');
  final cardSale = named('a whole refund of a card sale');
  final mixedSale = named('a whole refund of a mixed sale');
  final noDrawer = named('cash paid back with no drawer open');
  final latePayment = named('a cash payment on a cancelled order');

  CommandEnvelope refundOf(SyncCase syncCase) =>
      CommandEnvelope.fromJson(syncCase.commands.last);
  OrderDocument applied(SyncCase syncCase) =>
      run(syncCase, syncCase.commands)! as OrderDocument;

  group('recordsAlsoChanged', () {
    test('a cash refund names the drawer it came out of', () {
      final order = applied(cashSale);
      expect(order.refunds.single.drawerSessionId, drawerId);
      expect(recordsAlsoChanged(refundOf(cashSale), order), [
        const RecordRef(RecordType.drawerSession, drawerId),
      ]);
    });

    test('a card refund names none', () {
      final order = applied(cardSale);
      expect(order.refunds.single.drawerSessionId, isNull);
      expect(recordsAlsoChanged(refundOf(cardSale), order), isEmpty);
    });

    test('a mixed refund names the drawer its cash came out of', () {
      expect(recordsAlsoChanged(refundOf(mixedSale), applied(mixedSale)), [
        const RecordRef(RecordType.drawerSession, drawerId),
      ]);
    });

    test('a cash refund with no drawer open names none', () {
      final order = applied(noDrawer);
      expect(
        order.flags.map((flag) => flag.code),
        contains(FlagCode.cashWithoutDrawer.value),
      );
      expect(recordsAlsoChanged(refundOf(noDrawer), order), isEmpty);
    });

    test('a payment paid back in cash names its drawer', () {
      expect(recordsAlsoChanged(refundOf(latePayment), applied(latePayment)), [
        const RecordRef(RecordType.drawerSession, drawerId),
      ]);
    });
  });

  test('SyncReducers.apply routes a refund by its record', () {
    final drawerCase = readCases('drawer').firstWhere(
      (syncCase) => syncCase.name.startsWith('a cash refund comes out'),
    );
    final drawer = RecordDocument.fromJson(
      RecordType.drawerSession,
      drawerCase.state,
    ) as DrawerSessionDocument;
    final envelope = refundOf(cashSale);
    final command = SyncCommand.parse(envelope) as OrderRefunded;

    final changed = SyncReducers.apply(
      drawer,
      envelope,
      contextOf(cashSale.context),
    ) as DrawerSessionDocument;
    expect(changed.cashRefunds, drawer.cashRefunds + command.cash);
    expect(changed.revision, drawer.revision + 1);
    expect(changed.expected, drawer.expected - command.cash);

    final card = SyncCommand.parse(refundOf(cardSale)) as OrderRefunded;
    expect(card.cash, Money.zero);
    expect(
      SyncReducers.apply(
        drawer,
        refundOf(cardSale),
        contextOf(cardSale.context),
      ),
      same(drawer),
      reason: 'a refund with no cash leaves the drawer as it is',
    );

    expect(
      SyncReducers.apply(
        RecordDocument.fromJson(RecordType.order, cashSale.state),
        envelope,
        contextOf(cashSale.context),
      ),
      isA<OrderDocument>(),
      reason: 'on an order, the order reducer applies it',
    );
  });

  test('an order written before B8 reads with no refunds or void reason', () {
    final before = {...cashSale.state!}
      ..remove('refunds')
      ..remove('void_reason');
    final order =
        RecordDocument.fromJson(RecordType.order, before) as OrderDocument;
    expect(order.refunds, isEmpty);
    expect(order.voidReason, isNull);
  });

  group('payload checks', () {
    Map<String, Object?> payloadOf(SyncCase syncCase) =>
        refundOf(syncCase).payload;

    Map<String, String> problemsOf(void Function() read) {
      try {
        read();
      } on CommandRejected catch (rejected) {
        expect(rejected.code, RejectionCode.invalidCommand.value);
        return rejected.problems;
      }
      fail('read without a problem');
    }

    test('each payment is named once', () {
      final payload = payloadOf(mixedSale);
      final parts = (payload['payments']! as List<Object?>).cast<Json>();
      final twice = {
        ...payload,
        'payments': [
          parts[0],
          {...parts[1], 'payment_id': parts[0]['payment_id']},
        ],
      };
      expect(problemsOf(() => OrderRefunded.fromPayload(twice)).keys, [
        'payload.payments.1.payment_id',
      ]);
    });

    test('a payment paid back by card is not rounded', () {
      final payload = {
        ...payloadOf(latePayment),
        'tender': 'card',
        'rounding': 1,
      };
      expect(problemsOf(() => PaymentRefunded.fromPayload(payload)).keys, [
        'payload.rounding',
      ]);
    });

    test('a void reads and writes back its payload', () {
      const payload = {
        'order_id': '0193b000-0000-7000-8000-00000000a001',
        'reason': 'Kitchen error',
        'business_date': '2026-12-10',
      };
      expect(OrderVoided.fromPayload(payload).toPayload(), payload);
    });

    test('a refund writes back the payload it read', () {
      for (final syncCase in [cashSale, mixedSale, latePayment]) {
        final envelope = refundOf(syncCase);
        expect(
          SyncCommand.parse(envelope).toPayload(),
          envelope.payload,
          reason: syncCase.name,
        );
      }
    });
  });
}

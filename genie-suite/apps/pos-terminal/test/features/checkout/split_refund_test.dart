// A paid part's details and its refund, the rest as one, and a copy for each
// payer (slice T10e), as the cashier does them. T5's demo takeaway
// (RM 107.27) and T3 (RM 191.34), at testNow.
import 'dart:async';
import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show TextField;
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/ui/amount_setup.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_bill.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_console.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/equal_setup.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/part_details.dart';
import 'package:pos_terminal/features/checkout/ui/part_paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/part_strip.dart';
import 'package:pos_terminal/features/checkout/ui/record_stage.dart';
import 'package:pos_terminal/features/checkout/ui/tender_tabs.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/split_orders.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/training.dart';

/// T3's bill between 3 guests.
const _thirds = [6378, 6378, 6378];

const _gone = 'That payment was already refunded.';
const _changed = 'That part changed. Check the amount and try again.';

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Finder _in<T>(String text) =>
    find.descendant(of: find.byType(T), matching: find.text(text));

Future<void> _keys(WidgetTester tester, String digits) async {
  for (final digit in digits.split('')) {
    await _tap(tester, _in<CashKeypad>(digit));
  }
}

Finder _paidChip(String name, String amount) => find.descendant(
  of: find.byType(PartStrip),
  matching: find.bySemanticsLabel('$name paid, $amount'),
);

/// The demo takeaway in Checkout, split between [guests]; answers the
/// container and the order's ID.
Future<(ProviderContainer, String)> _takeaway(
  WidgetTester tester, {
  required int guests,
}) async {
  final catalog = hungryHouseCatalog();
  final container = await pumpOrderScreen(tester, catalog: catalog);
  await fillDemoTicket(tester, container, catalog);
  final orderId = (container.read(
    ticketControllerProvider(const TakeawayTicket()),
  ) as OrderTicket).order.id;
  await _tap(tester, find.text('Pay RM 107.27'));
  await _tap(tester, find.text('Split bill'));
  for (var i = 2; i < guests; i++) {
    await _tap(tester, find.bySemanticsLabel('One more Guests'));
  }
  await tester.tap(find.textContaining('Continue to pay'));
  await pumpUntil(tester, () => find.byType(TenderTabs).evaluate().isNotEmpty);
  return (container, orderId);
}

/// T3 in Checkout, its bill split as [split] with [payments] taken.
Future<ProviderContainer> _table(
  WidgetTester tester, {
  required Json split,
  List<Json> payments = const [],
  Catalog? catalog,
  AppLanguage language = AppLanguage.en,
}) async {
  final shown = catalog ?? floorCatalog();
  return await pumpTableCheckout(
    tester,
    t3SplitJson(shown, split: split, payments: payments),
    catalog: shown,
    language: language,
  );
}

Json _split(List<int> amounts, String mode) => {
  ...equalSplit(amounts),
  'mode': mode,
};

Future<void> _untilPaid(WidgetTester tester) =>
    pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);

Future<void> _untilPartPaid(WidgetTester tester) =>
    pumpUntil(tester, () => find.byType(PartPaidCard).evaluate().isNotEmpty);

Future<void> _exactCash(WidgetTester tester) async {
  await _tap(tester, _in<CashStage>('Exact'));
  await tester.tap(find.text('Confirm cash payment'));
}

/// The Card tab, its approval code typed.
Future<void> _cardTyped(WidgetTester tester) async {
  await _tap(tester, _in<TenderTabs>('Card'));
  await tester.enterText(_approvalCode, 'A10422');
  await tester.pumpAndSettle();
}

Finder get _approvalCode => find
    .descendant(of: find.byType(RecordStage), matching: find.byType(TextField))
    .first;

String _typedCode(WidgetTester tester) =>
    tester.widget<TextField>(_approvalCode).controller!.text;

/// Refund payment in the open details, up to the manager's approval with a
/// reason picked and the PIN typed.
Future<void> _toApprove(WidgetTester tester) async {
  await _tap(tester, _in<PartDetails>('Refund payment'));
  expect(find.byType(PartDetails), findsNothing);
  await pumpUntil(
    tester,
    () => find.byType(ManagerApprovalDialog).evaluate().isNotEmpty,
  );
  await _tap(tester, _in<ManagerApprovalDialog>('Customer cancelled'));
  await enterPin(tester, faizalPin, within: find.byType(ManagerApprovalDialog));
}

/// [_toApprove], and approves it.
Future<void> _refund(WidgetTester tester, {required String says}) async {
  await _toApprove(tester);
  await tester.tap(find.text('Approve refund'));
  await pumpUntil(tester, () => find.text(says).evaluate().isNotEmpty);
  expect(find.text(says), findsOne);
}

/// The [type] commands waiting in the outbox, oldest first.
Future<List<Json>> _sent(
  WidgetTester tester,
  ProviderContainer container,
  String type,
) async => [
  for (final row in await pumpUntilDone(
    tester,
    container.read(outboxStoreProvider).pending(),
  ))
    if (row.type == type) jsonDecode(row.envelope) as Json,
];

Json _payload(Json envelope) => envelope['payload']! as Json;

Future<OrderDocument> _stored(
  WidgetTester tester,
  ProviderContainer container,
  String id,
) async =>
    (await pumpUntilDone(
          tester,
          container
              .read(recordStoreProvider)
              .read(RecordRef(RecordType.order, id)),
        ))!
        as OrderDocument;

/// Another till's change to the order reaches this one.
Future<void> _arrives(
  WidgetTester tester,
  ProviderContainer container,
  Json order,
) async => await pumpUntilDone(
  tester,
  container.read(recordStoreProvider).saveLocal(OrderDocument.fromJson(order)),
);

/// [_arrives] just as the cashier taps [tap]: the page has not drawn it yet.
Future<void> _arrivesUnder(
  WidgetTester tester,
  ProviderContainer container,
  Json order, {
  required Finder tap,
}) async {
  unawaited(
    container
        .read(recordStoreProvider)
        .saveLocal(OrderDocument.fromJson(order)),
  );
  await tester.tap(tap);
  await pumpUntilDone(tester, Future<void>.delayed(Duration.zero));
  for (var i = 0; i < 60; i++) {
    await tester.pump(const Duration(milliseconds: 10));
  }
}

/// T3's order split in 3, [paid] of its guests paid by card and [refunded]
/// of those paid back, in [status]: as another till has it.
Json _t3(int paid, {Set<int> refunded = const {}, String status = 'open'}) => {
  ...t3SplitJson(
    floorCatalog(),
    split: equalSplit(_thirds),
    payments: [for (var n = 1; n <= paid; n++) partPayment(n, 6378, part: n)],
  ),
  'refunds': [for (final n in refunded) partRefund(n, 6378)],
  'status': status,
};

void main() {
  group('a paid part’s details', () {
    testWidgets('a card payment: how, how much, and a tap outside closes it', (
      tester,
    ) async {
      await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [partPayment(1, 6378, part: 1)],
      );
      final chip = _paidChip('Guest 1', 'RM 63.78');
      await _tap(tester, chip);
      final details = find.byType(PartDetails);
      expect(_in<PartDetails>('Guest 1 paid'), findsOne);
      expect(_in<PartDetails>('Method'), findsOne);
      expect(_in<PartDetails>('Card'), findsOne);
      expect(_in<PartDetails>('RM 63.78'), findsOne);
      for (final cash in ['Rounding', 'Received', 'Change']) {
        expect(_in<PartDetails>(cash), findsNothing);
      }

      // Under the chip, from its left edge, inside the console.
      final box = tester.getRect(details);
      final under = tester.getRect(chip);
      final console = tester.getRect(find.byType(CheckoutConsole));
      expect(box.width, 296);
      expect(box.top, under.bottom + 8);
      expect(box.left, under.left);
      expect(box.left, greaterThanOrEqualTo(console.left + 16));

      await tester.tapAt(console.bottomRight - const Offset(40, 200));
      await tester.pumpAndSettle();
      expect(details, findsNothing);
      expect(find.byType(CheckoutPage), findsOne);
    });

    testWidgets('a cash payment adds its rounding, received and change; the '
        'last chip’s details stay inside the console', (tester) async {
      await _table(
        tester,
        split: equalSplit([3189, 3189, 3189, 3189, 3189, 3189]),
        payments: [
          for (var n = 1; n <= 4; n++) partPayment(n, 3189, part: n),
          partCash(5, 3189, rounding: 1, received: 5000, part: 5),
        ],
      );
      await _tap(tester, _paidChip('Guest 5', 'RM 31.89'));
      for (final text in [
        'Cash',
        'RM 31.90',
        'Rounding',
        '+0.01',
        'RM 50.00',
        'Change',
        'RM 18.10',
      ]) {
        expect(_in<PartDetails>(text), findsOne, reason: text);
      }
      final details = tester.getRect(find.byType(PartDetails));
      expect(
        details.right,
        lessThanOrEqualTo(
          tester.getRect(find.byType(CheckoutConsole)).right - 16,
        ),
      );
      // The prototype's, with five rows.
      expect(details.size, const Size(296, 306));
    });

    testWidgets('a part two tills paid lists both, each with its refund', (
      tester,
    ) async {
      final container = await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [
          partPayment(1, 6378, part: 1),
          partCash(2, 6378, rounding: 2, received: 6380, part: 1),
        ],
      );
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      expect(_in<PartDetails>('Payment 1'), findsOne);
      expect(_in<PartDetails>('Payment 2'), findsOne);
      expect(_in<PartDetails>('Refund payment'), findsNWidgets(2));

      await tester.tap(_in<PartDetails>('Refund payment').last);
      await pumpUntil(
        tester,
        () => find.byType(ManagerApprovalDialog).evaluate().isNotEmpty,
      );
      expect(find.text('Refund payment 2, Cash RM 63.80'), findsOne);
      await _tap(tester, _in<ManagerApprovalDialog>('Customer cancelled'));
      await enterPin(
        tester,
        faizalPin,
        within: find.byType(ManagerApprovalDialog),
      );
      await tester.tap(find.text('Approve refund'));
      const said = 'Payment refunded, RM 127.56 left to pay';
      await pumpUntil(tester, () => find.text(said).evaluate().isNotEmpty);
      // The card still pays guest 1.
      expect(_paidChip('Guest 1', 'RM 63.78'), findsOne);
      final [refund] = await _sent(tester, container, 'PaymentRefunded');
      expect(_payload(refund)['payment_id'], partPayment(2, 0)['id']);
    });

    testWidgets('it reads to a screen reader', (tester) async {
      final semantics = tester.ensureSemantics();
      await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [partPayment(1, 6378, part: 1)],
      );
      final chip = _paidChip('Guest 1', 'RM 63.78');
      expect(
        tester.getSemantics(chip),
        isSemantics(isButton: true, hasTapAction: true),
      );
      await _tap(tester, chip);
      expect(
        tester.getSemantics(find.bySemanticsLabel('Guest 1 paid')),
        isSemantics(label: 'Guest 1 paid', namesRoute: true),
      );
      expect(find.bySemanticsLabel('Method\nCard'), findsOne);
      semantics.dispose();
    });

    for (final language in AppLanguage.values) {
      testWidgets('the details and the rest as one fit in ${language.name}', (
        tester,
      ) async {
        await _table(
          tester,
          split: equalSplit(_thirds),
          payments: [partCash(1, 6378, rounding: 2, received: 10000, part: 1)],
          language: language,
        );
        await _tap(
          tester,
          find
              .descendant(
                of: find.byType(PartStrip),
                matching: find.text('RM 63.78'),
              )
              .first,
        );
        expect(find.byType(PartDetails), findsOne);
        await tester.tapAt(const Offset(900, 600));
        await tester.pumpAndSettle();
        await _tap(
          tester,
          find.descendant(
            of: find.byType(PartStrip),
            matching: find.byType(PosButton),
          ),
        );
        expect(_in<PartStrip>('RM 127.56'), findsOne);
        expect(tester.takeException(), isNull);
      });
    }
  });

  group('Refund payment', () {
    testWidgets('a takeaway’s only payment, in cash: the reasons, the PIN, '
        'guest 1 again, and everything can change', (tester) async {
      final (container, orderId) = await _takeaway(tester, guests: 2);
      await _exactCash(tester);
      await _untilPartPaid(tester);
      await _tap(tester, find.text('Continue to Guest 2'));
      expect(find.text('Change split'), findsNothing);

      await _tap(tester, _paidChip('Guest 1', 'RM 53.63'));
      await _tap(tester, _in<PartDetails>('Refund payment'));
      expect(find.text('Refund payment 1, Cash RM 53.65'), findsOne);
      // The catalogue's refund reasons, not the voids'.
      expect(_in<ManagerApprovalDialog>('Customer cancelled'), findsOne);
      await _tap(tester, _in<ManagerApprovalDialog>('Customer cancelled'));
      await enterPin(
        tester,
        faizalPin,
        within: find.byType(ManagerApprovalDialog),
      );
      await tester.tap(find.text('Approve refund'));
      const said = 'Payment refunded, RM 107.27 left to pay';
      await pumpUntil(tester, () => find.text(said).evaluate().isNotEmpty);
      expect(find.text(said), findsOne);

      final [payment] = await _sent(tester, container, 'PaymentTaken');
      final [refund] = await _sent(tester, container, 'PaymentRefunded');
      expect(refund['approval'], {
        'staff_id': faizal.id,
        'permission': 'refund',
      });
      expect(_payload(refund)['reason'], 'Customer cancelled');
      expect(
        _payload(refund),
        allOf(
          containsPair('payment_id', _payload(payment)['payment_id']),
          containsPair('tender', 'cash'),
          containsPair('amount', 5363),
          containsPair('rounding', 2),
        ),
      );

      expect(find.text('Guest 1, cash due (rounded)'), findsOne);
      expect(find.textContaining('paid, RM'), findsNothing);
      await _tap(tester, find.text('Change split'));
      expect(find.byType(EqualSetup), findsOne);
      await tester.tap(find.text('Back to full bill'));
      await pumpUntil(
        tester,
        () => find.text('Split bill').evaluate().isNotEmpty,
      );

      // And the ticket's lines change again.
      await _tap(tester, find.bySemanticsLabel('Back to the order'));
      await onTicket(
        tester,
        container,
        (ticket) =>
            ticket.quickAdd(itemByCode(hungryHouseCatalog(), 'DES-003')),
      );
      final order = await _stored(tester, container, orderId);
      expect(order.lines.fold(0, (sum, line) => sum + line.quantity), 6);
    });

    testWidgets('at a table: guest 1 is unpaid and first again, guest 2 '
        'stays paid', (tester) async {
      final container = await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [
          partPayment(1, 6378, part: 1),
          partPayment(2, 6378, part: 2),
        ],
      );
      expect(find.text('Guest 3, cash due (rounded)'), findsOne);
      // Typed for guest 3: not kept for guest 1.
      await _cardTyped(tester);
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _refund(tester, says: 'Payment refunded, RM 127.56 left to pay');
      expect(find.bySemanticsLabel('Guest 1, paying now, RM 63.78'), findsOne);
      expect(_in<RecordStage>('Guest 1'), findsOne);
      expect(_typedCode(tester), isEmpty);
      expect(_paidChip('Guest 2', 'RM 63.78'), findsOne);
      expect(find.text('Change split'), findsNothing);
      expect(find.text('Pay rest as one'), findsOne);
      expect(await _sent(tester, container, 'PaymentRefunded'), hasLength(1));
    });

    testWidgets('a cancelled approval changes nothing', (tester) async {
      final container = await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [partPayment(1, 6378, part: 1)],
      );
      await _tap(tester, _in<CashStage>('RM 70'));
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _tap(tester, _in<PartDetails>('Refund payment'));
      await _tap(tester, _in<ManagerApprovalDialog>('Cancel'));
      expect(find.byType(ManagerApprovalDialog), findsNothing);
      expect(_paidChip('Guest 1', 'RM 63.78'), findsOne);
      // Guest 2's cash is as typed.
      expect(_in<CashDisplay>('RM 70.00'), findsOne);
      expect(await _sent(tester, container, 'PaymentRefunded'), isEmpty);
    });

    testWidgets('with no refund reasons set up it says so', (tester) async {
      final bare = hungryHouseCatalog(
        change: (json) {
          prototypeT9(json);
          (json['reasons']! as List<Object?>).removeWhere(
            (reason) => (reason! as Json)['kind'] == 'refund',
          );
        },
      );
      await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [partPayment(1, 6378, part: 1)],
        catalog: bare,
      );
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _tap(tester, _in<PartDetails>('Refund payment'));
      expect(find.byType(ManagerApprovalDialog), findsNothing);
      expect(find.text('No reasons set up in Back Office.'), findsOne);
    });

    testWidgets('a check of an order paid in full and still open: checks 2 '
        'and 3 stay paid', (tester) async {
      await _table(
        tester,
        split: _split(_thirds, 'item'),
        payments: [for (var n = 1; n <= 3; n++) partPayment(n, 6378, part: n)],
      );
      expect(find.text('Everything is paid'), findsOne);
      await _tap(tester, _paidChip('Check 1', 'RM 63.78'));
      await _refund(tester, says: 'Payment refunded, RM 63.78 left to pay');
      expect(find.text('Everything is paid'), findsNothing);
      expect(find.text('Check 1, cash due (rounded)'), findsOne);
      expect(_paidChip('Check 2', 'RM 63.78'), findsOne);
      expect(_paidChip('Check 3', 'RM 63.78'), findsOne);
      expect(find.text('Pay rest as one'), findsNothing);
      await _exactCash(tester);
      await _untilPaid(tester);
    });

    testWidgets('the check picked to pay is kept, with what was typed', (
      tester,
    ) async {
      await _table(
        tester,
        split: _split(_thirds, 'item'),
        payments: [partPayment(1, 6378, part: 1)],
      );
      await _tap(tester, find.bySemanticsLabel('Pay Check 3 now, RM 63.78'));
      await _tap(tester, _in<CashStage>('RM 70'));
      await _tap(tester, _paidChip('Check 1', 'RM 63.78'));
      await _refund(tester, says: 'Payment refunded, RM 191.34 left to pay');
      expect(find.text('Check 3, cash due (rounded)'), findsOne);
      expect(_in<CashDisplay>('RM 70.00'), findsOne);
      expect(find.bySemanticsLabel('Pay Check 1 now, RM 63.78'), findsOne);
    });

    testWidgets('by amount the payments after it renumber', (tester) async {
      await _table(
        tester,
        split: _split([], 'amount'),
        payments: [
          partPayment(1, 1000),
          partPayment(2, 2000),
          partPayment(3, 3000),
        ],
      );
      expect(_in<AmountSetup>('Payment 4'), findsOne);
      await _tap(tester, _paidChip('Payment 1', 'RM 10.00'));
      await _refund(tester, says: 'Payment refunded, RM 141.34 left to pay');
      expect(_paidChip('Payment 1', 'RM 20.00'), findsOne);
      expect(_paidChip('Payment 2', 'RM 30.00'), findsOne);
      expect(_in<AmountSetup>('Payment 3'), findsOne);

      // With the next amount chosen it stays that payer's turn.
      for (final digit in ['5', '0', '00']) {
        await _tap(tester, _in<CashKeypad>(digit));
      }
      await _tap(tester, find.textContaining('Continue to pay'));
      await _cardTyped(tester);
      await _tap(tester, _paidChip('Payment 1', 'RM 20.00'));
      await _refund(tester, says: 'Payment refunded, RM 161.34 left to pay');
      expect(
        find.bySemanticsLabel('Payment 2, paying now, RM 50.00'),
        findsOne,
      );
      expect(_typedCode(tester), 'A10422');
    });
  });

  group('Pay rest as one', () {
    testWidgets('after guest 1 of 3: all that is left, and it completes', (
      tester,
    ) async {
      final (container, _) = await _takeaway(tester, guests: 3);
      expect(find.text('Pay rest as one'), findsNothing);
      await _exactCash(tester);
      await _untilPartPaid(tester);
      await _tap(tester, find.text('Continue to Guest 2'));
      await _tap(tester, _in<CashStage>('RM 50'));

      await _tap(tester, find.text('Pay rest as one'));
      expect(find.text('The rest, cash due (rounded)'), findsOne);
      expect(find.bySemanticsLabel('The rest, paying now, RM 71.52'), findsOne);
      expect(find.bySemanticsLabel(RegExp('^Guest [23]')), findsNothing);
      expect(_in<CashDisplay>('RM 50.00'), findsNothing);

      await _tap(tester, find.text('Back to guests'));
      expect(find.text('Guest 2, cash due (rounded)'), findsOne);
      expect(find.bySemanticsLabel('Guest 3, RM 35.77'), findsOne);

      await _tap(tester, find.text('Pay rest as one'));
      await _cardTyped(tester);
      expect(_in<RecordStage>('The rest'), findsOne);
      expect(await _sent(tester, container, 'PaymentTaken'), hasLength(1));
      await tester.tap(find.text('Record card payment (RM 71.52)'));
      await _untilPaid(tester);
      expect(_in<PaidCard>('Guest 1'), findsOne);
      expect(_in<PaidCard>('Payment 2'), findsOne);
      final [_, rest] = await _sent(tester, container, 'PaymentTaken');
      expect(_payload(rest)['amount'], 7152);
      expect(_payload(rest)['part_id'], isNull);
      expect(await _sent(tester, container, 'OrderCompleted'), hasLength(1));
    });

    for (final (name, split, payments) in [
      ('by item', _split(_thirds, 'item'), [partPayment(1, 6378, part: 1)]),
      ('by amount', _split([], 'amount'), [partPayment(1, 6378)]),
      (
        'with one guest left',
        equalSplit(_thirds),
        [partPayment(1, 6378, part: 1), partPayment(2, 6378, part: 2)],
      ),
      ('with no guest paid', equalSplit(_thirds), <Json>[]),
    ]) {
      testWidgets('is not offered $name', (tester) async {
        await _table(tester, split: split, payments: payments);
        expect(find.text('Pay rest as one'), findsNothing);
      });
    }

    testWidgets('a guest paid back meanwhile ends it', (tester) async {
      await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [partPayment(1, 6378, part: 1)],
      );
      await _tap(tester, find.text('Pay rest as one'));
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _refund(tester, says: 'Payment refunded, RM 191.34 left to pay');
      expect(find.text('Guest 1, cash due (rounded)'), findsOne);
      expect(find.text('Change split'), findsOne);
      // The next payment leaves one guest at a time.
      await _exactCash(tester);
      await _untilPartPaid(tester);
      await _tap(tester, find.text('Continue to Guest 2'));
      expect(find.text('Guest 2, cash due (rounded)'), findsOne);
    });

    testWidgets('another till leaves one guest: it is that guest’s turn', (
      tester,
    ) async {
      final container = await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [partPayment(1, 6378, part: 1)],
      );
      await _tap(tester, find.text('Pay rest as one'));
      await _cardTyped(tester);
      await _arrives(tester, container, _t3(2));
      expect(_in<RecordStage>('Guest 3'), findsOne);
      expect(_typedCode(tester), isEmpty);
      expect(find.text('Back to guests'), findsNothing);
      // It stays so when there are two again.
      await _arrives(tester, container, _t3(2, refunded: {2}));
      expect(_in<RecordStage>('Guest 2'), findsOne);
      expect(find.text('Pay rest as one'), findsOne);
    });
  });

  group('Copy per payer', () {
    testWidgets('a print for each payer, and the card stays through Email', (
      tester,
    ) async {
      final (container, _) = await _takeaway(tester, guests: 2);
      await _exactCash(tester);
      await _untilPartPaid(tester);
      await _tap(tester, find.text('Continue to Guest 2'));
      await _exactCash(tester);
      await _untilPaid(tester);

      // Two taps at once print once.
      await tester.tap(find.text('Copy per payer'));
      await tester.tap(find.text('Copy per payer'));
      const said = 'Printed a receipt copy for each payer (2)';
      await pumpUntil(tester, () => find.text(said).evaluate().isNotEmpty);
      expect(find.text(said), findsOne);
      expect(find.byType(PaidCard), findsOne);
      expect(_in<PaidCard>('Printed'), findsOne);
      expect(find.text('Copy per payer'), findsNothing);
      final payments = await _sent(tester, container, 'PaymentTaken');
      var receipts = await _sent(tester, container, 'ReceiptRequested');
      expect(
        [for (final r in receipts) _payload(r)['payment_id']],
        [for (final p in payments) _payload(p)['payment_id']],
      );
      expect({for (final r in receipts) _payload(r)['kind']}, {'print'});

      await _tap(tester, _in<PaidCard>('Email'));
      await _tap(tester, find.text('Cancel'));
      expect(_in<PaidCard>('Printed'), findsOne);

      // Print still finishes, the order's own receipt.
      await tester.tap(_in<PaidCard>('Print'));
      await pumpUntil(
        tester,
        () => find.byType(CheckoutPage).evaluate().isEmpty,
      );
      receipts = await _sent(tester, container, 'ReceiptRequested');
      expect(receipts, hasLength(3));
      expect(_payload(receipts.last)['payment_id'], isNull);
    });

    testWidgets('a payment paid back gets none', (tester) async {
      final container = await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [
          partPayment(1, 6378, part: 1),
          partPayment(2, 6378, part: 2),
        ],
      );
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _refund(tester, says: 'Payment refunded, RM 127.56 left to pay');
      await _tap(tester, find.text('Pay rest as one'));
      await _exactCash(tester);
      await _untilPaid(tester);
      await _tap(tester, find.text('Copy per payer'));
      await pumpUntil(
        tester,
        () => _in<PaidCard>('Printed').evaluate().isNotEmpty,
      );
      final receipts = await _sent(tester, container, 'ReceiptRequested');
      final [last] = await _sent(tester, container, 'PaymentTaken');
      expect(
        [for (final r in receipts) _payload(r)['payment_id']],
        [partPayment(2, 0)['id'], _payload(last)['payment_id']],
      );
    });

    testWidgets('one payment alone has no copies', (tester) async {
      final (_, _) = await _takeaway(tester, guests: 2);
      await _tap(tester, find.text('Change split'));
      await tester.tap(find.text('Back to full bill'));
      await pumpUntil(
        tester,
        () => find.text('Split bill').evaluate().isNotEmpty,
      );
      await _exactCash(tester);
      await _untilPaid(tester);
      expect(find.text('Copy per payer'), findsNothing);
    });

    testWidgets('a bill paid 10 times over still fits its card', (
      tester,
    ) async {
      await _table(
        tester,
        split: _split([], 'amount'),
        payments: [
          for (var n = 1; n <= 9; n++) partPayment(n, 1000),
          {...partPayment(0, 10134)},
        ],
      );
      await tester.tap(find.text('Complete order'));
      await _untilPaid(tester);
      expect(find.text('Copy per payer'), findsOne);
      expect(tester.takeException(), isNull);
      expect(
        tester.getRect(find.text('No receipt')).bottom,
        lessThan(testScreen.height),
      );
    });
  });

  group('another till meanwhile', () {
    Future<ProviderContainer> guest1Paid(WidgetTester tester) => _table(
      tester,
      split: equalSplit(_thirds),
      payments: [partPayment(1, 6378, part: 1)],
    );

    testWidgets('pays guest 1 back: the details close, guest 1 is due', (
      tester,
    ) async {
      final container = await guest1Paid(tester);
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _arrives(tester, container, _t3(1, refunded: {1}));
      expect(find.byType(PartDetails), findsNothing);
      expect(find.byType(CheckoutPage), findsOne);
      expect(find.text('Guest 1, cash due (rounded)'), findsOne);
    });

    testWidgets('pays guest 1 too: the open details list both', (tester) async {
      final container = await guest1Paid(tester);
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _arrives(tester, container, {
        ..._t3(1),
        'payments': [
          partPayment(1, 6378, part: 1),
          partPayment(2, 6378, part: 1),
        ],
      });
      expect(_in<PartDetails>('Payment 2'), findsOne);
      expect(_in<PartDetails>('Refund payment'), findsNWidgets(2));
    });

    for (final (what, order) in [
      ('completes the order', () => _t3(3, status: 'completed')),
      (
        'pays it back and voids it',
        () => _t3(1, refunded: {1}, status: 'voided'),
      ),
    ]) {
      testWidgets('$what under the details: Checkout is left', (tester) async {
        final container = await guest1Paid(tester);
        await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
        await _arrives(tester, container, order());
        expect(find.byType(PartDetails), findsNothing);
        expect(find.byType(CheckoutPage), findsNothing);
        expect(tester.takeException(), isNull);
      });

      testWidgets('$what under the approval: Checkout is left, nothing paid '
          'back', (tester) async {
        final container = await guest1Paid(tester);
        await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
        await _toApprove(tester);
        await _arrives(tester, container, order());
        expect(find.byType(ManagerApprovalDialog), findsNothing);
        expect(find.byType(CheckoutPage), findsNothing);
        expect(tester.takeException(), isNull);
        expect(await _sent(tester, container, 'PaymentRefunded'), isEmpty);
      });

      testWidgets('$what as the refund is approved: nothing paid back', (
        tester,
      ) async {
        final container = await guest1Paid(tester);
        await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
        await _toApprove(tester);
        await _arrivesUnder(
          tester,
          container,
          order(),
          tap: find.text('Approve refund'),
        );
        await tester.pumpAndSettle();
        expect(find.byType(CheckoutPage), findsNothing);
        expect(find.textContaining('Payment refunded'), findsNothing);
        expect(tester.takeException(), isNull);
        expect(await _sent(tester, container, 'PaymentRefunded'), isEmpty);
      });
    }

    testWidgets('a takeaway cancelled under the approval goes back to the '
        'ticket', (tester) async {
      final (container, orderId) = await _takeaway(tester, guests: 2);
      await _exactCash(tester);
      await _untilPartPaid(tester);
      await _tap(tester, find.text('Continue to Guest 2'));
      await _tap(tester, _paidChip('Guest 1', 'RM 53.63'));
      await _toApprove(tester);
      final order = await _stored(tester, container, orderId);
      await _arrives(tester, container, {
        ...order.toJson(),
        'status': 'cancelled',
      });
      expect(find.byType(ManagerApprovalDialog), findsNothing);
      expect(find.byType(CheckoutPage), findsNothing);
      expect(await _sent(tester, container, 'PaymentRefunded'), isEmpty);
    });

    testWidgets('pays it back under the approval: said plainly, and guest 1 '
        'is due', (tester) async {
      final container = await guest1Paid(tester);
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _toApprove(tester);
      await _arrives(tester, container, _t3(1, refunded: {1}));
      expect(find.byType(ManagerApprovalDialog), findsOne);
      await tester.tap(find.text('Approve refund'));
      await pumpUntil(tester, () => find.text(_gone).evaluate().isNotEmpty);
      expect(find.text(_gone), findsOne);
      expect(find.text('Guest 1, cash due (rounded)'), findsOne);
      expect(await _sent(tester, container, 'PaymentRefunded'), isEmpty);
      // And the till goes on.
      await _exactCash(tester);
      await _untilPartPaid(tester);
    });

    testWidgets('a payment the order no longer has is said the same', (
      tester,
    ) async {
      final container = await guest1Paid(tester);
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _toApprove(tester);
      await _arrives(tester, container, _t3(0));
      await tester.tap(find.text('Approve refund'));
      await pumpUntil(tester, () => find.text(_gone).evaluate().isNotEmpty);
      expect(find.text(_gone), findsOne);
      expect(find.text('Guest 1, cash due (rounded)'), findsOne);
    });

    testWidgets('pays guest 2 while guest 2’s card is typed: guest 3 starts '
        'with nothing typed', (tester) async {
      final container = await guest1Paid(tester);
      await _cardTyped(tester);
      await _arrives(tester, container, _t3(2));
      expect(_in<RecordStage>('Guest 3'), findsOne);
      expect(_typedCode(tester), isEmpty);
    });

    testWidgets('pays guest 2 as it is sent here: said, and guest 3 starts '
        'with nothing typed', (tester) async {
      final container = await guest1Paid(tester);
      await _cardTyped(tester);
      await _arrivesUnder(
        tester,
        container,
        _t3(2),
        tap: find.textContaining('Record card payment'),
      );
      expect(find.text(_changed), findsOne);
      await tester.pumpAndSettle();
      expect(_in<RecordStage>('Guest 3'), findsOne);
      expect(_typedCode(tester), isEmpty);
      expect(await _sent(tester, container, 'PaymentTaken'), isEmpty);
    });

    testWidgets('pays first while a split is set up here: it does not come '
        'back when that is refunded', (tester) async {
      final catalog = floorCatalog();
      final container = await pumpTableCheckout(
        tester,
        t3SplitJson(catalog),
        catalog: catalog,
      );
      await _tap(tester, find.text('Split bill'));
      await _tap(tester, find.bySemanticsLabel('One more Guests'));
      expect(find.byType(EqualSetup), findsOne);

      await _arrives(tester, container, _t3(1));
      expect(find.text('Guest 2, cash due (rounded)'), findsOne);
      await _arrives(tester, container, _t3(1, refunded: {1}));
      expect(find.byType(EqualSetup), findsNothing);
      expect(find.text('Guest 1, cash due (rounded)'), findsOne);
    });

    testWidgets('pays first while an amount is typed here: the next payment '
        'starts at nothing', (tester) async {
      final catalog = floorCatalog();
      final container = await pumpTableCheckout(
        tester,
        t3SplitJson(catalog),
        catalog: catalog,
      );
      await _tap(tester, find.text('Split bill'));
      await _tap(tester, find.text('By amount'));
      await _keys(tester, '3000');
      expect(_in<AmountSetup>('RM 30.00'), findsOne);

      final paid = t3SplitJson(
        catalog,
        split: _split([], 'amount'),
        payments: [partPayment(1, 5000)],
      );
      await _arrives(tester, container, paid);
      expect(_in<AmountSetup>('Payment 2'), findsOne);
      expect(_in<AmountSetup>('RM 0.00'), findsOne);
      await _arrives(tester, container, {
        ...paid,
        'refunds': [partRefund(1, 5000)],
      });
      expect(_in<AmountSetup>('Payment 1'), findsOne);
      expect(_in<AmountSetup>('RM 0.00'), findsOne);
    });

    testWidgets('pays first once an amount is chosen here: it is still the '
        'one to pay', (tester) async {
      final catalog = floorCatalog();
      final container = await pumpTableCheckout(
        tester,
        t3SplitJson(catalog),
        catalog: catalog,
      );
      await _tap(tester, find.text('Split bill'));
      await _tap(tester, find.text('By amount'));
      await _keys(tester, '3000');
      await tester.tap(find.text('Continue to pay (RM 30.00)'));
      await pumpUntil(
        tester,
        () => find.byType(TenderTabs).evaluate().isNotEmpty,
      );
      expect(find.text('Payment 1, cash due (rounded)'), findsOne);

      final split = await _stored(tester, container, t3OrderId);
      await _arrives(tester, container, {
        ...split.toJson(),
        'payments': [partPayment(1, 5000)],
      });
      expect(find.text('Payment 2, cash due (rounded)'), findsOne);
      expect(_in<CashDisplay>('RM 30.00'), findsOne);
    });

    testWidgets('splits the bill while its cash is typed: guest 1 starts with '
        'nothing typed', (tester) async {
      final catalog = floorCatalog();
      final container = await pumpTableCheckout(
        tester,
        t3SplitJson(catalog),
        catalog: catalog,
      );
      await _tap(tester, _in<CashStage>('RM 200'));
      await _arrives(tester, container, _t3(0));
      expect(find.text('Guest 1, cash due (rounded)'), findsOne);
      expect(_in<CashDisplay>('RM 200.00'), findsNothing);
    });
  });

  group('Complete order refused', () {
    testWidgets('another till paid a guest back: said, and the guest is due', (
      tester,
    ) async {
      final container = await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [for (var n = 1; n <= 3; n++) partPayment(n, 6378, part: n)],
      );
      await _arrivesUnder(
        tester,
        container,
        _t3(3, refunded: {2}),
        tap: find.text('Complete order'),
      );
      expect(find.text(_changed), findsOne);
      await tester.pumpAndSettle();
      expect(find.text('Guest 2, cash due (rounded)'), findsOne);
      expect(await _sent(tester, container, 'OrderCompleted'), isEmpty);
      await _exactCash(tester);
      await _untilPaid(tester);
    });

    testWidgets('another till completed it: the page leaves, with no second '
        'receipt', (tester) async {
      final container = await _table(
        tester,
        split: equalSplit(_thirds),
        payments: [for (var n = 1; n <= 3; n++) partPayment(n, 6378, part: n)],
      );
      await _arrivesUnder(
        tester,
        container,
        _t3(3, status: 'completed'),
        tap: find.text('Complete order'),
      );
      await tester.pumpAndSettle();
      expect(find.byType(CheckoutPage), findsNothing);
      expect(find.byType(PaidCard), findsNothing);
      expect(await _sent(tester, container, 'OrderCompleted'), isEmpty);
      expect(await _sent(tester, container, 'ReceiptRequested'), isEmpty);
    });
  });

  testWidgets('a check stored without its own bill has the whole order in the '
      'panel', (tester) async {
    await _table(tester, split: _split(_thirds, 'item'));
    expect(find.text('Check 1, cash due (rounded)'), findsOne);
    expect(_in<CheckoutBill>('RM 191.34'), findsOne);
    expect(_in<CheckoutBill>('Split, 3 checks'), findsOne);
    final order = OrderDocument.fromJson(t3SplitJson(floorCatalog()));
    for (final line in order.lines) {
      expect(_in<CheckoutBill>(line.name), findsWidgets);
    }
    await _exactCash(tester);
    await _untilPartPaid(tester);
  });

  group('in training, a real order', () {
    Future<ProviderContainer> training(WidgetTester tester, Json order) async {
      final catalog = floorCatalog();
      final db = await floorDatabase(catalog, b01: false);
      await storeServerOrders(db, [order]);
      await storeTraining(db);
      final container = await pumpStore(
        tester,
        db,
        catalog: catalog,
        overrides: [keepsOutletOrders],
      );
      await openTable(tester, container, 'T3');
      await _tap(tester, find.textContaining(RegExp('^Pay (bill|RM)')));
      expect(find.byType(CheckoutPage), findsOne);
      return container;
    }

    Future<void> refused(
      WidgetTester tester,
      ProviderContainer container,
      Finder action,
    ) async {
      await tester.tap(action);
      await pumpUntil(
        tester,
        () => find.text('End training first.').evaluate().isNotEmpty,
      );
      expect(find.text('End training first.'), findsOne);
      final sent = await pumpUntilDone(
        tester,
        container.read(outboxStoreProvider).pending(),
      );
      expect(sent, isEmpty);
      expect(find.byType(CheckoutPage), findsOne);
    }

    testWidgets('its whole bill, split or not, is not paid', (tester) async {
      final container = await training(tester, t3SplitJson(floorCatalog()));
      await _tap(tester, _in<CashStage>('Exact'));
      await refused(tester, container, find.text('Confirm cash payment'));

      await tester.pumpAndSettle(const Duration(seconds: 4));
      await _tap(tester, find.text('Split bill'));
      await refused(tester, container, find.textContaining('Continue to pay'));
      expect(find.byType(EqualSetup), findsOne);

      await tester.pumpAndSettle(const Duration(seconds: 4));
      await _tap(tester, find.text('By amount'));
      await refused(tester, container, find.text('Pay remaining'));
    });

    testWidgets('its split is neither changed, dropped nor paid', (
      tester,
    ) async {
      final container = await training(tester, _t3(0));
      await _tap(tester, _in<CashStage>('Exact'));
      await refused(tester, container, find.text('Confirm cash payment'));
      await tester.pumpAndSettle(const Duration(seconds: 4));
      await _tap(tester, find.text('Change split'));
      await _tap(tester, find.bySemanticsLabel('One more Guests'));
      await refused(tester, container, find.textContaining('Continue to pay'));
      await tester.pumpAndSettle(const Duration(seconds: 4));
      await refused(tester, container, find.text('Back to full bill'));
    });

    testWidgets('its paid part is not refunded, nor the rest paid', (
      tester,
    ) async {
      final container = await training(tester, _t3(1));
      await _tap(tester, _paidChip('Guest 1', 'RM 63.78'));
      await _toApprove(tester);
      await refused(tester, container, find.text('Approve refund'));
      expect(_paidChip('Guest 1', 'RM 63.78'), findsOne);
      await tester.pumpAndSettle(const Duration(seconds: 4));
      await _tap(tester, find.text('Pay rest as one'));
      await _tap(tester, _in<CashStage>('Exact'));
      await refused(tester, container, find.text('Confirm cash payment'));
    });

    testWidgets('paid in full, it is not completed', (tester) async {
      final container = await training(tester, _t3(3));
      await refused(tester, container, find.text('Complete order'));
    });
  });
}

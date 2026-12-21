// Splitting a bill as the cashier does it (slice T10c): Equally and By
// amount, the strip of parts, each part's payment and its card. T5's demo
// takeaway (RM 107.27) and T3 (RM 191.34), at testNow.
import 'dart:async';
import 'dart:convert';

import 'package:flutter/rendering.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show TextField;
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/ui/amount_setup.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/check_board.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/equal_setup.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/paid_parts.dart';
import 'package:pos_terminal/features/checkout/ui/part_paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/part_strip.dart';
import 'package:pos_terminal/features/checkout/ui/record_stage.dart';
import 'package:pos_terminal/features/checkout/ui/tender_tabs.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fakes.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/split_orders.dart';
import '../../helpers/training.dart';
import 'support/orders.dart';

const _dropped =
    'The order changed, so the split was removed. Split again if needed.';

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

/// T3 in Checkout, split by amount with no payment yet, its bill [total]:
/// another till's change to it, so that only Checkout draws so large a one.
Future<void> _largeBill(
  WidgetTester tester,
  int total, {
  AppLanguage language = AppLanguage.en,
}) async {
  final catalog = floorCatalog();
  final order = t3SplitJson(
    catalog,
    split: {...equalSplit([]), 'mode': 'amount'},
  );
  final container = await pumpTableCheckout(
    tester,
    order,
    catalog: catalog,
    language: language,
  );
  await pumpUntilDone(
    tester,
    container
        .read(recordStoreProvider)
        .saveLocal(
          OrderDocument.fromJson({
            ...order,
            'bill': {...order['bill']! as Json, 'total': total},
          }),
        ),
  );
}

/// Whether part of [text] is not drawn: lines past its last, or a line too
/// long for its box.
bool _cut(WidgetTester tester, Finder text) {
  final drawn = tester.renderObject<RenderParagraph>(
    find.descendant(of: text, matching: find.byType(RichText)),
  );
  return drawn.didExceedMaxLines ||
      drawn.size.width + .01 < drawn.getMinIntrinsicWidth(double.infinity);
}

Future<void> _more(WidgetTester tester) =>
    _tap(tester, find.bySemanticsLabel('One more Guests'));

/// The demo takeaway in Checkout, a practice order when [training];
/// answers the container and the order's ID.
Future<(ProviderContainer, String)> _takeaway(
  WidgetTester tester, {
  ConnectionStatus? connection,
  bool training = false,
}) async {
  final catalog = hungryHouseCatalog();
  final container = await pumpOrderScreen(
    tester,
    catalog: catalog,
    connection: connection,
  );
  if (training) await startTraining(tester, container);
  await fillDemoTicket(tester, container, catalog);
  final orderId = (container.read(
    ticketControllerProvider(const TakeawayTicket()),
  ) as OrderTicket).order.id;
  await _tap(tester, find.text('Pay RM 107.27'));
  expect(find.byType(CheckoutPage), findsOne);
  return (container, orderId);
}

/// T3 in Checkout, with [split] and [payments] stored.
Future<ProviderContainer> _table(
  WidgetTester tester, {
  Json? split,
  List<Json> payments = const [],
}) async {
  final catalog = floorCatalog();
  return await pumpTableCheckout(
    tester,
    t3SplitJson(catalog, split: split, payments: payments),
    catalog: catalog,
  );
}

/// Continue to pay, from a set-up.
Future<void> _continue(WidgetTester tester) async {
  await tester.tap(find.textContaining('Continue to pay'));
  await pumpUntil(tester, () => find.byType(TenderTabs).evaluate().isNotEmpty);
}

/// Split bill, [guests] ways, up to the first guest's payment.
Future<void> _splitEqually(WidgetTester tester, {int guests = 2}) async {
  await _tap(tester, find.text('Split bill'));
  for (var i = 2; i < guests; i++) {
    await _more(tester);
  }
  await _continue(tester);
}

Future<void> _untilPartPaid(WidgetTester tester) =>
    pumpUntil(tester, () => find.byType(PartPaidCard).evaluate().isNotEmpty);

Future<void> _untilPaid(WidgetTester tester) =>
    pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);

/// The exact cash for the part shown.
Future<void> _exactCash(WidgetTester tester) async {
  await _tap(tester, _in<CashStage>('Exact'));
  await tester.tap(find.text('Confirm cash payment'));
}

Future<void> _card(WidgetTester tester) async {
  await _tap(tester, _in<TenderTabs>('Card'));
  await _slip(tester);
  await tester.tap(find.textContaining('Record card payment'));
}

/// Types what the tab's slip asks for first (an approval code, a
/// reference).
Future<void> _slip(WidgetTester tester) async {
  await tester.enterText(
    find
        .descendant(
          of: find.byType(RecordStage),
          matching: find.byType(TextField),
        )
        .first,
    'A10422',
  );
  await tester.pumpAndSettle();
}

/// The payloads of the [type] commands waiting in the outbox, oldest first.
Future<List<Json>> _sent(ProviderContainer container, String type) async => [
  for (final row in await container.read(outboxStoreProvider).pending())
    if (row.type == type)
      (jsonDecode(row.envelope) as Json)['payload']! as Json,
];

Future<OrderDocument> _stored(ProviderContainer container, String id) async =>
    (await container
            .read(recordStoreProvider)
            .read(RecordRef(RecordType.order, id)))!
        as OrderDocument;

/// Another till's [order] reaches the store just as the cashier taps
/// [commit]: the page has not drawn it yet.
Future<void> _changedUnder(
  WidgetTester tester,
  ProviderContainer container,
  OrderDocument order, {
  required Finder commit,
}) async {
  unawaited(container.read(recordStoreProvider).saveLocal(order));
  await tester.tap(commit);
  await pumpUntilDone(tester, Future<void>.delayed(Duration.zero));
  await tester.pumpAndSettle(
    const Duration(milliseconds: 50),
    EnginePhase.sendSemanticsUpdate,
    const Duration(seconds: 1),
  );
}

void main() {
  group('Equally', () {
    testWidgets('2 guests to start, up to 6, kept over By amount; Back to '
        'full bill records nothing', (tester) async {
      final (container, _) = await _takeaway(tester);
      await _tap(tester, find.text('Split bill'));
      expect(find.byType(EqualSetup), findsOne);
      expect(find.text('Split, 2 guests'), findsOne);
      expect(find.text('RM 53.63'), findsOne);
      expect(find.text('RM 53.64'), findsOne);

      // 2 is the fewest.
      await _tap(tester, find.bySemanticsLabel('One fewer Guests'));
      expect(find.text('Split, 2 guests'), findsOne);
      for (var i = 0; i < 5; i++) {
        await _more(tester);
      }
      expect(find.text('Split, 6 guests'), findsOne);
      expect(find.text('Guest 6'), findsOne);
      expect(find.text('Guest 7'), findsNothing);

      await _tap(tester, find.text('By amount'));
      expect(find.byType(AmountSetup), findsOne);
      expect(find.text('Split by amount'), findsOne);
      await _tap(tester, find.text('Equally'));
      expect(find.text('Continue to pay (6 guests)'), findsOne);

      await _tap(tester, find.text('Back to full bill'));
      expect(find.byType(TenderTabs), findsOne);
      expect(find.text('Split bill'), findsOne);
      expect(await _sent(container, 'SplitSet'), isEmpty);
      expect(await _sent(container, 'SplitCleared'), isEmpty);
    });

    testWidgets('guest 1 in cash, guest 2 by card, and the Paid card', (
      tester,
    ) async {
      final (container, _) = await _takeaway(tester);
      await _splitEqually(tester);
      final [split] = await _sent(container, 'SplitSet');
      expect(split['mode'], 'equal');
      expect(
        [
          for (final part in split['parts']! as List<Object?>)
            (part! as Json)['amount'],
        ],
        [5363, 5364],
      );

      expect(find.text('Guest 1, cash due (rounded)'), findsOne);
      expect(_in<CashDisplay>('RM 53.65'), findsOne);
      await _keys(tester, '60');
      await tester.tap(find.text('Confirm cash payment'));
      await _untilPartPaid(tester);
      expect(_in<PartPaidCard>('Guest 1 paid'), findsOne);
      expect(_in<PartPaidCard>('RM 53.65'), findsOne);
      expect(_in<PartPaidCard>('RM 6.35'), findsOne);
      expect(_in<PartPaidCard>('RM 60.00'), findsOne);
      expect(_in<PartPaidCard>('RM 53.64'), findsOne);
      // A part's card has no Tax invoice button (T17).
      expect(_in<PartPaidCard>('Tax invoice'), findsNothing);

      // A payer may have the receipt twice.
      await _tap(tester, find.text('Print'));
      await _tap(tester, find.text('Printed'));
      expect(find.byType(PartPaidCard), findsOne);
      final [payment] = await _sent(container, 'PaymentTaken');
      final receipts = await _sent(container, 'ReceiptRequested');
      expect(receipts, hasLength(2));
      for (final receipt in receipts) {
        expect(receipt['kind'], 'print');
        expect(receipt['payment_id'], payment['payment_id']);
      }

      await _tap(tester, find.text('Continue to Guest 2'));
      expect(find.byType(PartPaidCard), findsNothing);
      expect(find.text('Guest 2, cash due (rounded)'), findsOne);
      expect(_in<CashDisplay>('Received'), findsOne);
      // Nothing of guest 1's is left: neither received nor any change.
      expect(_in<CashDisplay>('RM 60.00'), findsNothing);
      expect(_in<CashDisplay>('RM 0.00'), findsExactly(2));
      expect(find.text('Paid so far'), findsOne);

      await _card(tester);
      await _untilPaid(tester);
      expect(_in<PaidCard>('Guest 1'), findsOne);
      expect(_in<PaidCard>('Guest 2'), findsOne);
      await tester.tap(find.text('No receipt'));
      await pumpUntil(
        tester,
        () => find.byType(CheckoutPage).evaluate().isEmpty,
      );
      expect(find.text('No receipt. Order T1-0422 is ready'), findsOne);
      expect(find.byType(TicketPanel), findsOne);
    });

    testWidgets('in training each part’s card and the Paid card carry the '
        'tag, with Email, QR e-receipt and Tax invoice off', (tester) async {
      final (container, orderId) = await _takeaway(tester, training: true);
      await _splitEqually(tester);
      PaidReceiptButton receipt<T>(String label) =>
          tester.widget<PaidReceiptButton>(
            find.descendant(
              of: find.byType(T),
              matching: find.widgetWithText(PaidReceiptButton, label),
            ),
          );
      const tag = 'Training mode (nothing charged)';
      const line =
          'Receipts by email or QR and tax invoices are off in training';

      await _exactCash(tester);
      await _untilPartPaid(tester);
      expect(_in<PartPaidCard>(tag), findsOne);
      expect(_in<PartPaidCard>(line), findsOne);
      expect(receipt<PartPaidCard>('Email').onPressed, isNull);
      expect(receipt<PartPaidCard>('QR e-receipt').onPressed, isNull);
      expect(receipt<PartPaidCard>('Print').onPressed, isNotNull);
      await tester.tap(_in<PartPaidCard>('Email'), warnIfMissed: false);
      await tester.pumpAndSettle();
      expect(find.text('Email receipt'), findsNothing);
      await _tap(tester, find.text('Continue to Guest 2'));

      await _exactCash(tester);
      await _untilPaid(tester);
      expect(_in<PaidCard>(tag), findsOne);
      expect(_in<PaidCard>(line), findsOne);
      expect(receipt<PaidCard>('Email').onPressed, isNull);
      expect(receipt<PaidCard>('QR e-receipt').onPressed, isNull);
      expect(receipt<PaidCard>('Print').onPressed, isNotNull);
      expect(
        tester
            .widget<PosButton>(
              find.descendant(
                of: find.byType(PaidCard),
                matching: find.widgetWithText(PosButton, 'Tax invoice'),
              ),
            )
            .onPressed,
        isNull,
      );
      expect(
        find.descendant(
          of: find.byType(PaidCard),
          matching: find.textContaining('Order TR-T1-0001'),
        ),
        findsOne,
      );
      await tester.tap(find.text('No receipt'));
      await pumpUntil(
        tester,
        () => find.byType(CheckoutPage).evaluate().isEmpty,
      );
      expect(await container.read(outboxStoreProvider).pending(), isEmpty);
      final practice = (await container
          .read(practiceStoreProvider)
          .read(orderId))!;
      expect(practice.status, OrderStatus.completed);
      expect(practice.payments, hasLength(2));
    });

    testWidgets('Email and QR keep the part’s card, each for its payment', (
      tester,
    ) async {
      final (container, _) = await _takeaway(tester);
      await _splitEqually(tester);
      await _exactCash(tester);
      await _untilPartPaid(tester);

      await _tap(tester, find.text('Email'));
      await tester.enterText(find.byType(TextField), 'farah.z@example.com');
      await tester.pump();
      await tester.tap(find.text('Send receipt'));
      await _untilPartPaid(tester);
      expect(_in<PartPaidCard>('Emailed'), findsOne);

      await tester.tap(find.text('QR e-receipt'));
      await pumpUntil(tester, () => find.text('Done').evaluate().isNotEmpty);
      await tester.tap(find.text('Done'));
      await _untilPartPaid(tester);
      expect(_in<PartPaidCard>('QR shown'), findsOne);
      expect(_in<PartPaidCard>('Emailed'), findsOne);

      final [payment] = await _sent(container, 'PaymentTaken');
      final receipts = await _sent(container, 'ReceiptRequested');
      expect([for (final r in receipts) r['kind']], ['email', 'qr']);
      expect(
        {for (final r in receipts) r['payment_id']},
        {payment['payment_id']},
      );
    });

    testWidgets('DuitNow QR, e-wallet and Offline each pay a part', (
      tester,
    ) async {
      final (container, _) = await _takeaway(tester);
      await _splitEqually(tester, guests: 3);

      await _tap(tester, _in<TenderTabs>('DuitNow QR'));
      expect(_in<RecordStage>('Guest 1'), findsOne);
      await _slip(tester);
      await tester.tap(find.textContaining('Record DuitNow'));
      await _untilPartPaid(tester);
      await _tap(tester, find.text('Continue to Guest 2'));

      await _tap(tester, _in<TenderTabs>('E-wallet'));
      expect(_in<RecordStage>('Guest 2'), findsOne);
      await _tap(tester, _in<RecordStage>("Touch 'n Go eWallet"));
      await _slip(tester);
      await tester.tap(find.textContaining('Record e-wallet'));
      await _untilPartPaid(tester);
      await _tap(tester, find.text('Continue to Guest 3'));

      await _tap(tester, _in<TenderTabs>('Offline'));
      expect(_in<RecordStage>('Guest 3'), findsOne);
      await _tap(tester, _in<RecordStage>('Network outage'));
      await tester.tap(find.textContaining('Record offline payment'));
      await _untilPaid(tester);

      final payments = await _sent(container, 'PaymentTaken');
      expect([for (final p in payments) p['amount']], [3575, 3575, 3577]);
      expect({for (final p in payments) p['part_id']}, hasLength(3));
    });

    testWidgets('Change split sends a new split until a payment is taken', (
      tester,
    ) async {
      final (container, _) = await _takeaway(tester);
      await _splitEqually(tester);
      await _tap(tester, find.text('Change split'));
      expect(find.text('Split, 2 guests'), findsOne);
      await _more(tester);
      await _continue(tester);
      final [first, second] = await _sent(container, 'SplitSet');
      expect(second['split_id'], isNot(first['split_id']));
      expect(find.text('Split, 3 guests'), findsOne);

      await _exactCash(tester);
      await _untilPartPaid(tester);
      await _tap(tester, find.text('Continue to Guest 2'));
      expect(find.text('Change split'), findsNothing);
      expect(find.text('Back to full bill'), findsNothing);
    });

    testWidgets('Back to full bill takes a stored split off, with no toast', (
      tester,
    ) async {
      final (container, orderId) = await _takeaway(tester);
      await _splitEqually(tester);
      await _tap(tester, find.text('Change split'));
      await tester.tap(find.text('Back to full bill'));
      await pumpUntil(
        tester,
        () => find.text('Split bill').evaluate().isNotEmpty,
      );
      expect(await _sent(container, 'SplitCleared'), hasLength(1));
      expect((await _stored(container, orderId)).split, isNull);
      expect(find.text(_dropped), findsNothing);
      expect(_in<CashDisplay>('RM 107.25'), findsOne);
    });

    testWidgets('a discount while split drops it, and says so', (tester) async {
      final (container, orderId) = await _takeaway(tester);
      await _splitEqually(tester);
      await _tap(tester, find.textContaining('Discounts &'));
      await tester.tap(
        find.descendant(
          of: find.ancestor(
            of: find.text('Senior Citizen 10%'),
            matching: find.byWidgetPredicate(
              (w) => w.runtimeType.toString() == '_OfferRow',
            ),
          ),
          matching: find.text('Apply'),
        ),
      );
      for (var i = 0; i < 200 && find.text(_dropped).evaluate().isEmpty; i++) {
        await tester.pump(const Duration(milliseconds: 10));
      }
      expect(find.text(_dropped), findsOne);
      await tester.pumpAndSettle();
      expect((await _stored(container, orderId)).split, isNull);
      await _tap(tester, find.text('Done'));
      expect(find.text('Split bill'), findsOne);
      expect(find.byType(PartStrip), findsNothing);
    });

    testWidgets('left part-paid and opened again, it is guest 2’s turn', (
      tester,
    ) async {
      await _takeaway(tester);
      await _splitEqually(tester);
      await _exactCash(tester);
      await _untilPartPaid(tester);
      await _tap(tester, find.text('Continue to Guest 2'));
      await _tap(tester, find.bySemanticsLabel('Back to the order'));
      expect(find.byType(CheckoutPage), findsNothing);
      await _tap(tester, find.textContaining(RegExp('^Pay ')));
      expect(find.text('Guest 2, cash due (rounded)'), findsOne);
      expect(find.text('Split, 2 guests'), findsOne);
    });

    testWidgets('offline, every part dims the network tabs and takes cash', (
      tester,
    ) async {
      await _takeaway(
        tester,
        connection: ConnectionOffline(since: DateTime(2026, 12, 10, 14, 20)),
      );
      await _splitEqually(tester);
      for (final guest in [1, 2]) {
        await tester.tap(_in<TenderTabs>('DuitNow QR'));
        await tester.pump();
        expect(find.text('DuitNow QR needs an internet connection'), findsOne);
        // Until the toast has gone.
        await tester.pumpAndSettle(const Duration(seconds: 1));
        await tester.pump(const Duration(seconds: 3));
        await tester.pumpAndSettle();
        expect(find.text('Guest $guest, cash due (rounded)'), findsOne);
        await _exactCash(tester);
        if (guest == 1) {
          await _untilPartPaid(tester);
          await _tap(tester, find.text('Continue to Guest 2'));
        } else {
          await _untilPaid(tester);
        }
      }
    });

    testWidgets('the connection dropping turns the part to Offline', (
      tester,
    ) async {
      final (container, _) = await _takeaway(tester);
      await _splitEqually(tester);
      await _tap(tester, _in<TenderTabs>('Card'));
      (container.read(
        connectionMonitorProvider.notifier,
      ) as FakeConnectionMonitor).set(ConnectionOffline(since: testNow));
      await tester.pumpAndSettle();
      expect(find.text('Record offline payment (RM 53.63)'), findsOne);
    });
  });

  group('By amount', () {
    testWidgets('a key above what is left says so; one that changes nothing '
        'says nothing', (tester) async {
      await _takeaway(tester);
      await _tap(tester, find.text('Split bill'));
      await _tap(tester, find.text('By amount'));

      // A 0 first leaves RM 0.00: nothing to say.
      await _keys(tester, '0');
      expect(find.textContaining('is more than the'), findsNothing);

      await _tap(tester, find.text('Continue to pay'));
      expect(find.text('Enter an amount first'), findsOne);

      await _keys(tester, '9999');
      expect(_in<AmountSetup>('RM 99.99'), findsOne);
      await _keys(tester, '9');
      expect(find.text('RM 999.99 is more than the RM 107.27 left'), findsOne);
      expect(_in<AmountSetup>('RM 99.99'), findsOne);
      expect(tester.takeException(), isNull);

      // The next key that counts clears the line.
      await _tap(tester, find.bySemanticsLabel('Delete'));
      expect(find.textContaining('is more than the'), findsNothing);
      expect(_in<AmountSetup>('RM 9.99'), findsOne);
      expect(find.text('Continue to pay (RM 9.99)'), findsOne);
    });

    testWidgets('two amounts and the rest, each named by its number', (
      tester,
    ) async {
      final (container, _) = await _takeaway(tester);
      await _tap(tester, find.text('Split bill'));
      await _tap(tester, find.text('By amount'));
      await _keys(tester, '3000');
      await _continue(tester);
      final [split] = await _sent(container, 'SplitSet');
      expect(split['mode'], 'amount');
      expect(split['parts'], isEmpty);
      expect(_in<PartStrip>('The rest'), findsOne);
      expect(_in<PartStrip>('RM 77.27'), findsOne);
      expect(find.text('Payment 1, cash due (rounded)'), findsOne);
      await _exactCash(tester);
      await _untilPartPaid(tester);
      expect(_in<PartPaidCard>('Payment 1 paid'), findsOne);

      await _tap(tester, find.text('Continue to Payment 2'));
      expect(find.byType(AmountSetup), findsOne);
      expect(_in<AmountSetup>('Payment 2'), findsOne);
      expect(_in<AmountSetup>('RM 0.00'), findsOne);
      expect(find.text('Back to full bill'), findsNothing);
      await _keys(tester, '2000');
      await _continue(tester);
      await _card(tester);
      await _untilPartPaid(tester);

      await _tap(tester, find.text('Continue to Payment 3'));
      await tester.tap(find.text('Pay remaining'));
      await pumpUntil(
        tester,
        () => find.byType(TenderTabs).evaluate().isNotEmpty,
      );
      expect(_in<PartStrip>('The rest'), findsNothing);
      expect(_in<CashDisplay>('RM 57.25'), findsOne);
      await _exactCash(tester);
      await _untilPaid(tester);
      for (final number in [1, 2, 3]) {
        expect(_in<PaidCard>('Payment $number'), findsOne);
      }
      final payments = await _sent(container, 'PaymentTaken');
      expect([for (final p in payments) p['amount']], [3000, 2000, 5727]);
      expect(await _sent(container, 'SplitSet'), hasLength(1));
    });

    testWidgets('Pay remaining at once pays the whole bill as Payment 1', (
      tester,
    ) async {
      await _takeaway(tester);
      await _tap(tester, find.text('Split bill'));
      await _tap(tester, find.text('By amount'));
      await tester.tap(find.text('Pay remaining'));
      await pumpUntil(
        tester,
        () => find.byType(TenderTabs).evaluate().isNotEmpty,
      );
      expect(_in<CashDisplay>('RM 107.25'), findsOne);
      await _exactCash(tester);
      await _untilPaid(tester);
    });

    for (final language in AppLanguage.values) {
      testWidgets('an amount above what is left is said beside Pay remaining '
          'in ${language.name}', (tester) async {
        await _largeBill(tester, 1234567, language: language);
        await _keys(tester, '1234567');
        final card = find.byType(AmountSetup);
        final keypad = tester.getRect(find.byType(CashKeypad));
        await _keys(tester, '8');
        final error = find.descendant(
          of: card,
          matching: find.textContaining('RM 123,456.78'),
        );
        expect(error, findsOne);
        expect(_cut(tester, error), isFalse);
        final pay = find.descendant(of: card, matching: find.byType(PosButton));
        final (said, button) = (
          tester.getRect(error),
          tester.getRect(pay.first),
        );
        expect(said.right, button.left - 16);
        expect(said.center.dy, button.center.dy);
        expect(tester.getRect(find.byType(CashKeypad)), keypad);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('more payments than fit: the one being paid is in view', (
      tester,
    ) async {
      await _table(
        tester,
        split: {...equalSplit([]), 'mode': 'amount'},
        payments: [for (var n = 1; n <= 8; n++) partPayment(n, 1000)],
      );
      await _keys(tester, '1000');
      await _continue(tester);
      final strip = tester.getRect(find.byType(PartStrip));
      final now = tester.getRect(
        find.bySemanticsLabel('Payment 9, paying now, RM 10.00'),
      );
      expect(now.left, greaterThanOrEqualTo(strip.left));
      expect(now.right, lessThanOrEqualTo(strip.right));
      expect(
        tester.getRect(find.bySemanticsLabel('Payment 1 paid, RM 10.00')).left,
        lessThan(strip.left),
      );
    });
  });

  group('the strip scrolls no further than it must', () {
    const sixths = [3189, 3189, 3189, 3189, 3189, 3189];
    Rect chip(WidgetTester tester, String label) => tester.getRect(
      find.descendant(
        of: find.byType(PartStrip),
        matching: find.bySemanticsLabel(label),
      ),
    );

    testWidgets('guest 4 of 6 paying, guest 1 is still in sight', (
      tester,
    ) async {
      await _table(
        tester,
        split: equalSplit(sixths),
        payments: [for (var n = 1; n <= 3; n++) partPayment(n, 3189, part: n)],
      );
      expect(
        chip(tester, 'Guest 1 paid, RM 31.89').left,
        tester.getRect(find.byType(PartStrip)).left,
      );
    });

    testWidgets('check 5 stops inside the right edge; check 1 after it comes '
        'back', (tester) async {
      final container = await _table(
        tester,
        split: {...equalSplit(sixths), 'mode': 'item'},
      );
      final checkout = container.read(
        checkoutControllerProvider(t3OrderId).notifier,
      );
      final view = tester.getRect(
        find.descendant(
          of: find.byType(PartStrip),
          matching: find.byType(SingleChildScrollView),
        ),
      );
      checkout.pickCheck(partIdOf(5));
      await tester.pumpAndSettle();
      expect(
        chip(tester, 'Check 5, paying now, RM 31.89').right,
        moreOrLessEquals(view.right - 24),
      );
      // One already in view moves nothing.
      final before = chip(tester, 'Pay Check 4 now, RM 31.89').left;
      checkout.pickCheck(partIdOf(4));
      await tester.pumpAndSettle();
      expect(chip(tester, 'Check 4, paying now, RM 31.89').left, before);

      checkout.pickCheck(partIdOf(1));
      await tester.pumpAndSettle();
      expect(chip(tester, 'Check 1, paying now, RM 31.89').left, view.left);
    });
  });

  group('amounts in the thousands', () {
    /// The figures of the card up, whole and in their tiles, which are level.
    List<double> tiles(WidgetTester tester) {
      final widths = <double>[];
      final boxes = find.byType(PaidTile);
      for (var tile = 0; tile < boxes.evaluate().length; tile++) {
        final box = boxes.at(tile);
        final figure = find
            .descendant(of: box, matching: find.textContaining('RM '))
            .last;
        final (outer, inner) = (tester.getRect(box), tester.getRect(figure));
        expect(_cut(tester, figure), isFalse);
        expect(inner.left, outer.left + 16);
        expect(inner.right, lessThanOrEqualTo(outer.right - 16 + .01));
        expect(outer.height, tester.getRect(boxes.first).height);
        widths.add(inner.width / tester.getSize(figure).width);
      }
      return widths;
    }

    for (final (amount, shown) in [
      (123455, 'RM 1,234.55'),
      (9999995, 'RM 99,999.95'),
    ]) {
      testWidgets('$shown paid in cash shows whole on the part’s card and the '
          'Paid card', (tester) async {
        await _largeBill(tester, amount * 2);
        await _keys(tester, '$amount');
        await _continue(tester);
        // Its change is as long as it is.
        await _keys(tester, '${(amount / 100).ceil() * 2}');
        await tester.tap(find.text('Confirm cash payment'));
        await _untilPartPaid(tester);
        await tester.pumpAndSettle();
        expect(_in<PartPaidCard>(shown), findsWidgets);
        expect(tiles(tester), everyElement(lessThan(1)));

        await _tap(tester, find.text('Continue to Payment 2'));
        await _tap(tester, find.text('Pay remaining'));
        await pumpUntil(
          tester,
          () => find.byType(TenderTabs).evaluate().isNotEmpty,
        );
        await _keys(tester, '${(amount / 100).ceil() * 2}');
        await tester.tap(find.text('Confirm cash payment'));
        await _untilPaid(tester);
        await tester.pumpAndSettle();
        expect(tiles(tester), everyElement(lessThan(1)));
      });
    }
  });

  group('a bill too small to split', () {
    Future<ProviderContainer> table(WidgetTester tester, int total) async {
      final catalog = floorCatalog();
      final order = t3SplitJson(catalog);
      final bill = {...order['bill']! as Json, 'total': total};
      return await pumpTableCheckout(tester, {
        ...order,
        'bill': bill,
        'server_bill': bill,
      }, catalog: catalog);
    }

    for (final (total, said) in [(0, 'RM 0.00'), (1, 'RM 0.01')]) {
      testWidgets('$said stays whole, and says why', (tester) async {
        await table(tester, total);
        await _tap(tester, find.text('Split bill'));
        expect(
          find.text('$said is too small to split between 2 guests'),
          findsOne,
        );
        expect(find.byType(CashStage), findsOne);
      });
    }

    testWidgets('a guest with nothing to pay holds Continue; fewer guests '
        'free it', (tester) async {
      final container = await table(tester, 3);
      await _tap(tester, find.text('Split bill'));
      await _more(tester);
      await _more(tester);
      await _tap(tester, find.text('Continue to pay (4 guests)'));
      expect(
        find.text('RM 0.03 is too small to split between 4 guests'),
        findsOne,
      );
      expect(await _sent(container, 'SplitSet'), isEmpty);
      await _tap(tester, find.bySemanticsLabel('One fewer Guests'));
      await _continue(tester);
      expect(await _sent(container, 'SplitSet'), hasLength(1));
    });

    testWidgets('a split of RM 0.00 by amount still goes back', (tester) async {
      final container = await table(tester, 3);
      await _tap(tester, find.text('Split bill'));
      await _tap(tester, find.text('By amount'));
      final order = await _stored(container, t3OrderId);
      final bill = {...order.toJson()['bill']! as Json, 'total': 0};
      await pumpUntilDone(
        tester,
        container
            .read(recordStoreProvider)
            .saveLocal(
              OrderDocument.fromJson({...order.toJson(), 'bill': bill}),
            ),
      );
      await _tap(tester, find.text('Pay remaining'));
      expect(find.byType(AmountSetup), findsOne);
      await _tap(tester, find.text('Back to full bill'));
      expect(find.byType(CashStage), findsOne);
    });
  });

  testWidgets('By item with one item on the bill says why not', (tester) async {
    final catalog = floorCatalog();
    final order = t3SplitJson(catalog);
    final line = {...(order['lines']! as List<Object?>).last! as Json};
    await pumpTableCheckout(tester, {
      ...order,
      'lines': [line],
    }, catalog: catalog);
    await _tap(tester, find.text('Split bill'));
    await _tap(tester, find.text('By item'));
    expect(
      find.text('Only one item on this bill. Split it equally or by amount'),
      findsOne,
    );
    expect(find.byType(EqualSetup), findsOne);
  });

  testWidgets('By item opens the checks, and another way its own set-up', (
    tester,
  ) async {
    await _takeaway(tester);
    await _tap(tester, find.text('Split bill'));
    await _tap(tester, find.text('By item'));
    expect(find.textContaining('Not available yet'), findsNothing);
    expect(find.byType(CheckBoard), findsOne);
    expect(find.byType(EqualSetup), findsNothing);
    await _tap(tester, find.text('Equally'));
    expect(find.byType(CheckBoard), findsNothing);
    expect(find.byType(EqualSetup), findsOne);
  });

  group('a table', () {
    testWidgets('three guests pay, and it returns to the floor', (
      tester,
    ) async {
      final container = await _table(tester);
      await _splitEqually(tester, guests: 3);
      expect(_in<CashDisplay>('RM 63.80'), findsOne);
      for (final guest in [2, 3]) {
        await _exactCash(tester);
        await _untilPartPaid(tester);
        await _tap(tester, find.text('Continue to Guest $guest'));
      }
      await _card(tester);
      await _untilPaid(tester);
      await tester.tap(find.text('No receipt'));
      await pumpUntil(
        tester,
        () => find.byType(CheckoutPage).evaluate().isEmpty,
      );
      expect(
        (await _stored(container, t3OrderId)).status,
        OrderStatus.completed,
      );
    });

    testWidgets('paid in full and still open, Complete order finishes it', (
      tester,
    ) async {
      final container = await _table(
        tester,
        split: equalSplit([9567, 9567]),
        payments: [
          partPayment(1, 9567, part: 1),
          partPayment(2, 9567, part: 2),
        ],
      );
      expect(find.text('Everything is paid'), findsOne);
      await tester.tap(find.text('Complete order'));
      await _untilPaid(tester);
      expect(_in<PaidCard>('Guest 2'), findsOne);
      expect(await _sent(container, 'PaymentTaken'), isEmpty);
    });

    testWidgets('a check split another till stored is paid by its check', (
      tester,
    ) async {
      await _table(
        tester,
        split: {
          ...equalSplit([9567, 9567]),
          'mode': 'item',
        },
      );
      expect(find.text('Split, 2 checks'), findsOne);
      expect(find.text('Check 1, cash due (rounded)'), findsOne);
      await _tap(tester, find.bySemanticsLabel('Pay Check 2 now, RM 95.67'));
      expect(find.text('Check 2, cash due (rounded)'), findsOne);
    });
  });

  group('refused', () {
    testWidgets('a part that changed under the cashier: said, nothing sent, '
        'and the new amount can be paid', (tester) async {
      final container = await _table(tester, split: equalSplit([9567, 9567]));
      await _tap(tester, _in<CashStage>('Exact'));
      await _changedUnder(
        tester,
        container,
        OrderDocument.fromJson(
          t3SplitJson(floorCatalog(), split: equalSplit([9000, 10134])),
        ),
        commit: find.text('Confirm cash payment'),
      );
      expect(
        find.text('That part changed. Check the amount and try again.'),
        findsOne,
      );
      expect(await _sent(container, 'PaymentTaken'), isEmpty);
      await tester.pumpAndSettle(const Duration(seconds: 1));
      expect(_in<CashDisplay>('RM 90.00'), findsWidgets);
      await _exactCash(tester);
      await _untilPartPaid(tester);
      final [payment] = await _sent(container, 'PaymentTaken');
      expect(payment['amount'], 9000);
    });

    testWidgets('Continue refused says so, and the cashier can go on', (
      tester,
    ) async {
      final container = await _table(tester);
      await _tap(tester, find.text('Split bill'));
      // Another till has begun on it: no split may be set now.
      await _changedUnder(
        tester,
        container,
        OrderDocument.fromJson(
          t3SplitJson(
            floorCatalog(),
            split: equalSplit([9567, 9567]),
            payments: [partPayment(1, 9567, part: 1)],
          ),
        ),
        commit: find.text('Continue to pay (2 guests)'),
      );
      expect(await _sent(container, 'SplitSet'), isEmpty);
      expect(
        find.text("That change wasn't made (order_has_payment)"),
        findsOne,
      );
      // It is guest 2's turn here too, and the commit works.
      await _exactCash(tester);
      await _untilPaid(tester);
    });

    testWidgets('Back to full bill refused keeps the split and says so', (
      tester,
    ) async {
      final container = await _table(tester, split: equalSplit([9567, 9567]));
      await _tap(tester, find.text('Change split'));
      await _changedUnder(
        tester,
        container,
        OrderDocument.fromJson(
          t3SplitJson(
            floorCatalog(),
            split: equalSplit([9567, 9567]),
            payments: [partPayment(1, 9567, part: 1)],
          ),
        ),
        commit: find.text('Back to full bill'),
      );
      expect(await _sent(container, 'SplitCleared'), isEmpty);
      expect((await _stored(container, t3OrderId)).split, isNotNull);
      expect(
        find.text("That change wasn't made (order_has_payment)"),
        findsOne,
      );
      // It is guest 2's turn here too, and the commit works.
      await _exactCash(tester);
      await _untilPaid(tester);
    });
  });

  testWidgets('the strip and the segment read to a screen reader', (
    tester,
  ) async {
    final handle = tester.ensureSemantics();
    await _takeaway(tester);
    await _tap(tester, find.text('Split bill'));
    expect(
      tester.getSemantics(find.bySemanticsLabel('Equally')),
      isSemantics(label: 'Equally', isButton: true, isSelected: true),
    );
    expect(
      tester.getSemantics(find.bySemanticsLabel('By amount')),
      isSemantics(label: 'By amount', isButton: true, isSelected: false),
    );
    await _continue(tester);
    expect(find.bySemanticsLabel('Guest 1, paying now, RM 53.63'), findsOne);
    expect(find.bySemanticsLabel('Guest 2, RM 53.64'), findsOne);
    await _exactCash(tester);
    await _untilPartPaid(tester);
    await _tap(tester, find.text('Continue to Guest 2'));
    expect(find.bySemanticsLabel(RegExp(r'^Guest 1 paid, RM 53\.6')), findsOne);
    expect(find.bySemanticsLabel('Guest 2, paying now, RM 53.64'), findsOne);
    handle.dispose();
  });
}

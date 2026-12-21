// Checkout as the cashier uses it: from the ticket's Pay, on T5's demo
// ticket (RM 107.27) and Hungry House's catalogue, at testNow (Thursday).
import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show TextField;
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/discounts_sheet.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/paid_parts.dart';
import 'package:pos_terminal/features/checkout/ui/receipt_qr_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/record_stage.dart';
import 'package:pos_terminal/features/checkout/ui/tender_tabs.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fakes.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/training.dart';
import 'support/orders.dart';

const _takeaway = TakeawayTicket();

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

/// The LCD's texts, in order.
List<String> _lcd(WidgetTester tester) => [
  for (final text in tester.widgetList<Text>(
    find.descendant(of: find.byType(CashDisplay), matching: find.byType(Text)),
  ))
    text.data ?? '',
];

PosButton _commit(WidgetTester tester) =>
    tester.widget<PosButton>(find.byType(PosButton).last);

/// The demo ticket in Checkout, a practice order when [training]; answers
/// the container and the order's ID.
Future<(ProviderContainer, String)> _checkout(
  WidgetTester tester, {
  ConnectionStatus? connection,
  Catalog? catalog,
  bool training = false,
}) async {
  catalog ??= hungryHouseCatalog();
  final container = await pumpOrderScreen(
    tester,
    catalog: catalog,
    connection: connection,
  );
  if (training) await startTraining(tester, container);
  await fillDemoTicket(tester, container, catalog);
  final orderId = (container.read(
    ticketControllerProvider(_takeaway),
  ) as OrderTicket).order.id;
  await _tap(tester, find.text('Pay RM 107.27'));
  expect(find.byType(CheckoutPage), findsOne);
  return (container, orderId);
}

/// Pays in cash with the RM 120 chip, up to the Paid card.
Future<void> _paid(WidgetTester tester) async {
  await _tap(tester, _in<CashStage>('RM 120'));
  await tester.tap(find.text('Confirm cash payment'));
  await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
}

/// The payload of the one `PaymentTaken` waiting in the outbox.
Future<Map<String, Object?>> _paymentSent(ProviderContainer container) async {
  final rows = await container.read(outboxStoreProvider).pending();
  final envelope = jsonDecode(
    rows.singleWhere((row) => row.type == 'PaymentTaken').envelope,
  ) as Map<String, Object?>;
  return envelope['payload']! as Map<String, Object?>;
}

/// Records a card payment with approval code A10422, up to the Paid card,
/// after [pick] (a tile, or nothing).
Future<void> _recordCard(
  WidgetTester tester, {
  Future<void> Function()? pick,
}) async {
  await _tap(tester, _in<TenderTabs>('Card'));
  await pick?.call();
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
  await tester.tap(find.text('Record card payment (RM 107.27)'));
  await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
}

Future<List<String>> _receiptKinds(ProviderContainer container) async => [
  for (final row in await container.read(outboxStoreProvider).pending())
    if (row.type == 'ReceiptRequested') row.envelope,
];

void main() {
  testWidgets('Pay opens Checkout without the navigation; Back returns to '
      'the ticket', (tester) async {
    await _checkout(tester);
    expect(find.byType(TopBar), findsNothing);
    expect(find.text('Order T1-0421'), findsOne);
    expect(find.text('Takeaway'), findsOne);

    await _tap(tester, find.bySemanticsLabel('Back to the order'));
    expect(find.byType(CheckoutPage), findsNothing);
    expect(find.byType(TopBar), findsOne);
    expect(find.byType(TicketPanel), findsOne);
    expect(find.text('Pay RM 107.27'), findsOne);
  });

  group('cash', () {
    testWidgets('the keypad and the chips drive the LCD', (tester) async {
      await _checkout(tester);
      expect(_lcd(tester), containsAllInOrder(['RM 107.25', 'RM 0.00']));
      expect(find.text('Rounding −0.02'), findsOne);

      await _keys(tester, '50');
      expect(_lcd(tester), contains('Short by'));
      expect(_lcd(tester), contains('RM 57.25'));
      expect(_lcd(tester), contains('RM 50.00'));

      await _tap(tester, find.bySemanticsLabel('Delete'));
      expect(_lcd(tester), contains('RM 5.00'));

      await _tap(tester, _in<CashStage>('RM 110'));
      expect(_lcd(tester), containsAll(['Change', 'RM 2.75', 'RM 110.00']));

      await _tap(tester, _in<CashStage>('Exact'));
      expect(_lcd(tester), containsAll(['RM 0.00', 'RM 107.25']));
    });

    testWidgets('Confirm, disabled, says why', (tester) async {
      await _checkout(tester);
      expect(_commit(tester).onPressed, isNull);
      await tester.tap(find.text('Confirm cash payment'));
      await tester.pump();
      expect(find.text('Enter the cash received first'), findsOne);

      await _keys(tester, '50');
      await tester.tap(find.text('Confirm cash payment'));
      await tester.pump();
      expect(find.text('Cash received must be at least RM 107.25'), findsOne);
    });

    testWidgets('confirming shows the Paid card with the change', (
      tester,
    ) async {
      await _checkout(tester);
      await _paid(tester);
      expect(find.text('Payment completed'), findsOne);
      expect(find.text('Order T1-0421, Takeaway'), findsOne);
      expect(_in<PaidCard>('RM 107.25'), findsOne);
      expect(_in<PaidCard>('RM 12.75'), findsOne);
      expect(_in<PaidCard>('Cash'), findsOne);
      expect(_in<PaidCard>('RM 120.00'), findsOne);
    });
  });

  group('the record tabs', () {
    testWidgets('Card records once the approval code is typed', (tester) async {
      await _checkout(tester);
      await _tap(tester, _in<TenderTabs>('Card'));
      await tester.tap(find.text('Record card payment (RM 107.27)'));
      await tester.pump();
      expect(find.text('Enter the approval code'), findsOne);

      await _tap(tester, _in<RecordStage>('Visa'));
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
      expect(_commit(tester).onPressed, isNotNull);
      await tester.tap(find.text('Record card payment (RM 107.27)'));
      await pumpUntil(
        tester,
        () => find.byType(PaidCard).evaluate().isNotEmpty,
      );
      expect(_in<PaidCard>('Card · Visa'), findsOne);
    });

    testWidgets('the soft keyboard leaves Record card payment in view, and '
        'its done key closes it', (tester) async {
      await _checkout(tester);
      await _tap(tester, _in<TenderTabs>('Card'));
      const keyboard = 400.0;
      tester.view.viewInsets = const FakeViewPadding(bottom: keyboard);
      addTearDown(tester.view.resetViewInsets);
      final field = find
          .descendant(
            of: find.byType(RecordStage),
            matching: find.byType(TextField),
          )
          .first;
      await tester.tap(field);
      await tester.pumpAndSettle();

      final screen = tester.view.physicalSize.height;
      final button = find.text('Record card payment (RM 107.27)');
      expect(
        tester.getBottomLeft(button).dy,
        lessThanOrEqualTo(screen - keyboard),
      );

      await tester.testTextInput.receiveAction(TextInputAction.done);
      await tester.pumpAndSettle();
      expect(tester.testTextInput.isVisible, isFalse);
      expect(
        FocusManager.instance.primaryFocus,
        isNot(tester.widget<TextField>(field).focusNode),
      );
    });

    testWidgets("the tiles are the catalogue's; the payment and the Paid card "
        'carry the name as sold (B4b)', (tester) async {
      final (container, _) = await _checkout(
        tester,
        catalog: hungryHouseCatalog(
          change: (json) {
            final options = (json['tender_options']! as List<Object?>)
                .cast<Map<String, Object?>>();
            options.first['name'] = 'Visa Debit';
          },
        ),
      );
      await _recordCard(
        tester,
        pick: () => _tap(tester, _in<RecordStage>('Visa Debit')),
      );
      final payload = await _paymentSent(container);
      expect(payload['provider'], 'visa');
      expect(payload['provider_name'], 'Visa Debit');
      expect(_in<PaidCard>('Card · Visa Debit'), findsOne);
    });

    testWidgets('an outlet that offers no card types shows no tiles, and the '
        'slip still records', (tester) async {
      final (container, _) = await _checkout(
        tester,
        catalog: hungryHouseCatalog(
          change: (json) => json['tender_options'] = <Object?>[],
        ),
      );
      await _tap(tester, _in<TenderTabs>('Card'));
      expect(find.text('Card type'), findsNothing);
      expect(_in<RecordStage>('Visa'), findsNothing);
      expect(find.text('Approval code'), findsOne);

      await _recordCard(tester);
      final payload = await _paymentSent(container);
      expect(payload['provider'], isNull);
      expect(payload['provider_name'], isNull);
      expect(_in<PaidCard>('Card'), findsOne);
    });

    testWidgets('the Offline commit waits for a reason', (tester) async {
      await _checkout(tester);
      await _tap(tester, _in<TenderTabs>('Offline'));
      expect(find.text('Required'), findsOne);
      await tester.tap(find.text('Record offline payment (RM 107.27)'));
      await tester.pump();
      expect(find.text('Pick a reason'), findsOne);

      await _tap(tester, _in<RecordStage>('Network outage'));
      expect(find.text('Selected'), findsOne);
      expect(_commit(tester).onPressed, isNotNull);
    });

    testWidgets('offline, the network tabs are dimmed and say why', (
      tester,
    ) async {
      await _checkout(
        tester,
        connection: ConnectionOffline(since: DateTime(2026, 12, 10, 14, 20)),
      );
      await tester.tap(_in<TenderTabs>('Card'));
      await tester.pump();
      expect(
        find.text(
          'The card terminal is offline. Use Offline to record the '
          'slip.',
        ),
        findsOne,
      );
      await tester.pumpAndSettle();
      await tester.tap(_in<TenderTabs>('DuitNow QR'));
      await tester.pump();
      expect(find.text('DuitNow QR needs an internet connection'), findsOne);
      expect(find.text('Confirm cash payment'), findsOne);
    });

    testWidgets('a network tab open when the connection drops turns to '
        'Offline', (tester) async {
      final (container, _) = await _checkout(tester);
      await _tap(tester, _in<TenderTabs>('E-wallet'));
      expect(find.text('E-wallet provider'), findsOne);

      (container.read(
        connectionMonitorProvider.notifier,
      ) as FakeConnectionMonitor).set(ConnectionOffline(since: testNow));
      await tester.pumpAndSettle();
      expect(find.text('Reason for offline payment'), findsOne);
      expect(find.text('Record offline payment (RM 107.27)'), findsOne);
    });
  });

  group('the discounts sheet', () {
    testWidgets('Apply, the chip, Remove and the locked rows', (tester) async {
      final (container, orderId) = await _checkout(tester);
      await _tap(tester, find.textContaining('Discounts &'));
      expect(find.byType(DiscountsSheet), findsOne);
      expect(find.text('Only on Tuesdays'), findsOne);
      expect(find.text('Locked'), findsOne);

      Finder row(String name) => find.ancestor(
        of: find.text(name),
        matching: find.byWidgetPredicate(
          (w) => w.runtimeType.toString() == '_OfferRow',
        ),
      );
      await tester.tap(
        find.descendant(
          of: row('Senior Citizen 10%'),
          matching: find.text('Apply'),
        ),
      );
      await pumpUntil(tester, () => find.text('Remove').evaluate().isNotEmpty);
      expect(find.bySemanticsLabel('Remove Senior Citizen 10%'), findsOne);
      expect(find.text('Total savings'), findsOne);
      expect(find.text('−RM 10.12'), findsWidgets);

      await tester.tap(find.bySemanticsLabel('Remove Senior Citizen 10%'));
      await pumpUntil(tester, () => find.text('Remove').evaluate().isEmpty);
      expect(find.text('Total savings'), findsNothing);
      final order =
          (await container
                  .read(recordStoreProvider)
                  .read(RecordRef(RecordType.order, orderId)))!
              as OrderDocument;
      expect(order.discounts, isEmpty);

      await _tap(tester, find.text('Done'));
      expect(find.byType(DiscountsSheet), findsNothing);
    });

    testWidgets('a manager discount asks for approval', (tester) async {
      await _checkout(tester);
      await _tap(tester, find.textContaining('Discounts &'));
      final row = find.ancestor(
        of: find.text('Service Recovery RM 5'),
        matching: find.byWidgetPredicate(
          (w) => w.runtimeType.toString() == '_OfferRow',
        ),
      );
      await _tap(
        tester,
        find.descendant(of: row, matching: find.text('Apply')),
      );
      expect(find.text('Manager approval'), findsOne);
      expect(find.text('Service Recovery RM 5 for Order T1-0421'), findsOne);

      await enterPin(tester, '098098');
      await tester.tap(find.text('Approve discount'));
      await pumpUntil(
        tester,
        () => find
            .bySemanticsLabel('Remove Service Recovery RM 5')
            .evaluate()
            .isNotEmpty,
      );
      expect(find.byType(DiscountsSheet), findsOne);
    });
  });

  group('the Paid card', () {
    for (final (choice, said) in [
      ('Print', 'Receipt printed'),
      ('No receipt', 'No receipt'),
    ]) {
      testWidgets('$choice finishes with its toast naming the next order', (
        tester,
      ) async {
        final (container, _) = await _checkout(tester);
        await _paid(tester);
        await tester.tap(find.text(choice));
        await pumpUntil(
          tester,
          () => find.byType(CheckoutPage).evaluate().isEmpty,
        );
        expect(find.text('$said. Order T1-0422 is ready'), findsOne);
        expect(find.byType(TicketPanel), findsOne);
        expect(
          await _receiptKinds(container),
          hasLength(choice == 'Print' ? 1 : 0),
        );
      });
    }

    testWidgets('a payment refunded since is not on it', (tester) async {
      final (container, orderId) = await _checkout(tester);
      final records = container.read(recordStoreProvider);
      final order =
          (await records.read(RecordRef(RecordType.order, orderId)))!
              as OrderDocument;
      const refunded = '0193b000-0000-7000-8000-00000000d001';
      await pumpUntilDone(
        tester,
        records.saveLocal(
          OrderDocument.fromJson({
            ...order.toJson(),
            'payments': [paymentJson(id: refunded, amount: 3000)],
            'refunds': [
              paymentRefundJson(
                id: '0193b000-0000-7000-8000-00000000e001',
                paymentId: refunded,
                amount: 3000,
              ),
            ],
          }),
        ),
      );
      await _paid(tester);
      expect(_in<PaidCard>('RM 107.25'), findsOne);
      expect(_in<PaidCard>('RM 12.75'), findsOne);
      expect(_in<PaidCard>('Cash'), findsOne);
      expect(_in<PaidCard>('Payment 1'), findsNothing);
      expect(
        find.descendant(
          of: find.byType(PaidCard),
          matching: find.textContaining('Card'),
        ),
        findsNothing,
      );
    });

    testWidgets("Email's Send waits for a valid address", (tester) async {
      final (container, _) = await _checkout(tester);
      await _paid(tester);
      await _tap(tester, find.text('Email'));
      expect(find.text('Email receipt'), findsOne);
      PosButton send() => tester.widget<PosButton>(
        find.widgetWithText(PosButton, 'Send receipt'),
      );
      expect(send().onPressed, isNull);

      await tester.enterText(find.byType(TextField), 'farah.z@');
      await tester.pump();
      expect(send().onPressed, isNull);

      await tester.enterText(find.byType(TextField), 'farah.z@example.com');
      await tester.pump();
      expect(send().onPressed, isNotNull);
      await tester.tap(find.text('Send receipt'));
      await pumpUntil(
        tester,
        () => find.byType(CheckoutPage).evaluate().isEmpty,
      );
      expect(find.text('Receipt emailed. Order T1-0422 is ready'), findsOne);
      final [envelope] = await _receiptKinds(container);
      expect(envelope, contains('farah.z@example.com'));
    });

    testWidgets("Email's Cancel brings the Paid card back", (tester) async {
      await _checkout(tester);
      await _paid(tester);
      await _tap(tester, find.text('Email'));
      await _tap(tester, find.text('Cancel'));
      expect(find.byType(PaidCard), findsOne);
    });

    testWidgets("QR shows the receipt URL's code; Done finishes", (
      tester,
    ) async {
      await _checkout(tester);
      await _paid(tester);
      await _tap(tester, find.text('QR e-receipt'));
      final view = tester.widget<QrCodeView>(find.byType(QrCodeView));
      expect(
        view.data,
        matches(RegExp(r'^https://receipts\.example\.test[0-9a-f]{32}$')),
      );
      await tester.tap(find.text('Done'));
      await pumpUntil(
        tester,
        () => find.byType(CheckoutPage).evaluate().isEmpty,
      );
      expect(
        find.text('E-receipt code scanned. Order T1-0422 is ready'),
        findsOne,
      );
    });

    // A practice receipt must reach no customer (slice T16b): the order's
    // session decides, not the mode, so a card left open can't change.
    for (final training in [false, true]) {
      testWidgets(
        training
            ? 'in training: the tag; Email, QR e-receipt and Tax invoice '
                  'off, with the line; Print and No receipt on'
            : 'outside training: no tag, every button on',
        (tester) async {
          final (container, _) = await _checkout(tester, training: training);
          await _paid(tester);
          PaidReceiptButton receipt(String label) =>
              tester.widget<PaidReceiptButton>(
                find.widgetWithText(PaidReceiptButton, label),
              );
          PosButton button(String label) => tester.widget<PosButton>(
            find.descendant(
              of: find.byType(PaidCard),
              matching: find.widgetWithText(PosButton, label),
            ),
          );
          final off = training ? isNull : isNotNull;
          expect(receipt('Email').onPressed, off);
          expect(receipt('QR e-receipt').onPressed, off);
          expect(button('Tax invoice').onPressed, off);
          expect(receipt('Print').onPressed, isNotNull);
          expect(button('No receipt').onPressed, isNotNull);
          final shown = training ? findsOne : findsNothing;
          expect(_in<PaidCard>('Training mode (nothing charged)'), shown);
          expect(
            _in<PaidCard>(
              'Receipts by email or QR and tax invoices are off in training',
            ),
            shown,
          );
          final number = training ? 'TR-T1-0001' : 'T1-0421';
          expect(_in<PaidCard>('Order $number, Takeaway'), findsOne);
          if (!training) return;

          await tester.tap(_in<PaidCard>('Email'), warnIfMissed: false);
          await tester.tap(_in<PaidCard>('QR e-receipt'), warnIfMissed: false);
          await tester.tap(_in<PaidCard>('Tax invoice'), warnIfMissed: false);
          await tester.pumpAndSettle();
          expect(find.byType(PaidCard), findsOne);
          expect(find.text('Email receipt'), findsNothing);
          expect(find.byType(QrCodeView), findsNothing);
          await tester.tap(find.text('No receipt'));
          await pumpUntil(
            tester,
            () => find.byType(CheckoutPage).evaluate().isEmpty,
          );
          expect(await container.read(outboxStoreProvider).pending(), isEmpty);
        },
      );
    }
  });

  testWidgets('the order cancelled elsewhere while in Checkout pops with '
      "the ticket's toast", (tester) async {
    final (container, orderId) = await _checkout(tester);
    final records = container.read(recordStoreProvider);
    final order =
        (await records.read(RecordRef(RecordType.order, orderId)))!
            as OrderDocument;
    await pumpUntilDone(
      tester,
      records.saveLocal(order.copyWith(status: OrderStatus.cancelled)),
    );
    await pumpUntil(tester, () => find.byType(CheckoutPage).evaluate().isEmpty);
    expect(find.byType(TicketPanel), findsOne);
    expect(find.textContaining('T1-0421'), findsOne);
  });
}

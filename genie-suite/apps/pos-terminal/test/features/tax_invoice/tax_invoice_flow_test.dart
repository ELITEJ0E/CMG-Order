// The tax invoice on screen (slice T17b): the form, the approval and the
// request from Checkout (T17b1); the status sheet and the Paid card's button
// (T17b2a). The order detail's button and its loop (T17b2b); the news toasts
// are in tax_invoice_news_host_test.dart, the merge words in
// move_merge_screen_test.dart.
import 'dart:async';
import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart' show TextField;
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/receipt_qr_dialog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/orders/ui/order_detail_dialog.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/data/tax_invoice_store.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_dialog.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_flow.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_status.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart' show taxInvoiceJson;
import '../../helpers/order_screen.dart';
import '../../helpers/orders_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/tax_invoices.dart';
import '../../helpers/training.dart';
import '../checkout/support/orders.dart';

const _takeaway = TakeawayTicket();

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Finder _inForm(String text) => find.descendant(
  of: find.byType(TaxInvoiceDialog),
  matching: find.text(text),
);

/// The text field under the label [label].
Finder _field(String label) => find.descendant(
  of: find.ancestor(of: _inForm(label), matching: find.byType(Column)).first,
  matching: find.byType(TextField),
);

/// The Checkout footer's Tax invoice button.
Finder get _button => find.descendant(
  of: find.byType(CheckoutPage),
  matching: find.widgetWithText(PosButton, 'Tax invoice'),
);

/// The demo ticket (T1-0421, RM 107.27) in Checkout; answers the container
/// and the order's ID.
Future<(ProviderContainer, String)> _checkout(
  WidgetTester tester, {
  bool training = false,
  AppLanguage language = AppLanguage.en,
  List<Override> overrides = const [],
}) async {
  final catalog = hungryHouseCatalog();
  final container = await pumpOrderScreen(
    tester,
    catalog: catalog,
    language: language,
    overrides: overrides,
  );
  if (training) await startTraining(tester, container);
  await fillDemoTicket(tester, container, catalog);
  final orderId = (container.read(
    ticketControllerProvider(_takeaway),
  ) as OrderTicket).order.id;
  // Pay, in any language.
  await _tap(
    tester,
    find
        .ancestor(
          of: find.textContaining('107.27'),
          matching: find.byType(PosButton),
        )
        .first,
  );
  expect(find.byType(CheckoutPage), findsOne);
  return (container, orderId);
}

/// Types the made-up buyer into the open form and picks Selangor.
Future<void> _fill(WidgetTester tester, {bool state = true}) async {
  for (final (label, text) in [
    ('Company or name', madeUpName),
    ('Registration number', madeUpIdValue),
    ('Tax ID (TIN)', madeUpTin),
    ('SST number (optional)', madeUpSst),
    ('Phone', madeUpPhone),
    ('Email (optional)', madeUpEmail),
    ('Address', madeUpLine1),
    ('Address line 2 (optional)', madeUpLine2),
    ('Postcode', madeUpPostcode),
    ('City', madeUpCity),
  ]) {
    await tester.ensureVisible(_field(label));
    await tester.enterText(_field(label), text);
    await tester.pump();
  }
  if (state) await _chooseState(tester, 'Selangor');
}

Future<void> _chooseState(WidgetTester tester, String name) async {
  final box = _inForm('Choose the state');
  await tester.ensureVisible(box.evaluate().isEmpty ? _inForm('State') : box);
  await tester.pumpAndSettle();
  await _tap(tester, box.evaluate().isEmpty ? _inForm('State') : box);
  await _tap(tester, find.text(name).last);
}

/// The `TaxInvoiceRequested` commands waiting in the outbox, as sent.
Future<List<Map<String, Object?>>> _requests(
  ProviderContainer container,
) async => [
  for (final row in await container.read(outboxStoreProvider).pending())
    if (row.type == TaxInvoiceRequested.typeName)
      (jsonDecode(row.envelope) as Map<String, Object?>)['payload']!
          as Map<String, Object?>,
];

/// Asks for an invoice from Checkout (the form, the approval), then pays in
/// cash: the Paid card is open, the request waiting in the outbox.
Future<(ProviderContainer, String)> _paidAfterAsking(
  WidgetTester tester, {
  bool training = false,
  AppLanguage language = AppLanguage.en,
}) async {
  final (container, orderId) = await _checkout(
    tester,
    training: training,
    language: language,
  );
  if (!training) {
    await _tap(tester, _button);
    await _fill(tester);
    await _tap(tester, _inForm('Issue tax invoice'));
    await enterPin(tester, faizalPin);
    await _tap(tester, find.text('Approve tax invoice'));
    await tester.pump(const Duration(seconds: 10));
    await tester.pumpAndSettle();
  }
  await _tap(tester, find.text('RM 120'));
  await tester.tap(find.text('Confirm cash payment'));
  await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
  await tester.pumpAndSettle();
  return (container, orderId);
}

/// The Paid card's Tax invoice button.
Finder get _paidButton => find.descendant(
  of: find.byType(PaidCard),
  matching: find.byWidgetPredicate(
    (widget) =>
        widget is PosButton &&
        (widget.label == 'Tax invoice' ||
            widget.label == 'Tax invoice requested'),
  ),
);

/// The status sheet.
Finder _inSheet(String text) => find.descendant(
  of: find.byType(TaxInvoiceStatusSheet),
  matching: find.text(text),
);

/// This tablet takes in the server's record of the order's request.
Future<void> _serverSays(
  WidgetTester tester,
  ProviderContainer container,
  String orderId, {
  String status = 'issued',
  String? number = 'INV-2026-00418',
  String? problem,
  List<({String code, String target})> errors = const [],
  bool links = true,
  String kind = 'invoice',
  String? id,
}) async {
  final [request] = await _requests(container);
  final invoiceId = id ?? request['tax_invoice_id']! as String;
  await container
      .read(taxInvoiceStoreProvider)
      .save(
        invoiceId,
        taxInvoiceJson(
          id: invoiceId,
          orderId: orderId,
          status: status,
          kind: kind,
          number: number,
          issuedAt: number == null ? null : '2026-12-10T06:30:00Z',
          problem: problem,
          errors: errors,
          viewUrl: links && number != null
              ? 'https://pos.example.test/i/$invoiceId'
              : null,
          validationUrl: links && status == 'valid'
              ? 'https://myinvois.example.test/v/$invoiceId'
              : null,
        ),
        DateTime.utc(2026, 12, 10, 6, 31),
      );
  await tester.pumpAndSettle();
}

const _stuckWords =
    'Not with LHDN yet. Ask a manager to check it in the Back Office.';

void main() {
  testWidgets('from Checkout before payment: the form, the approval, one '
      'request with the buyer, the toast and the tick; then it can be paid', (
    tester,
  ) async {
    final (container, orderId) = await _checkout(tester);
    final button = tester.widget<PosButton>(_button);
    expect(button.label, 'Tax invoice');

    await _tap(tester, _button);
    expect(_inForm('Full tax invoice'), findsOne);
    expect(_inForm('Order T1-0421 (RM 107.27)'), findsOne);
    expect(_inForm('Sent to MyInvois once a manager approves'), findsOne);
    expect(
      _inForm(
        'Without an email, the customer gets it only by scanning the code.',
      ),
      findsOne,
    );
    await _fill(tester);
    expect(
      _inForm(
        'Without an email, the customer gets it only by scanning the code.',
      ),
      findsNothing,
    );

    await _tap(tester, _inForm('Issue tax invoice'));
    // One overlay at a time: the form closed for the approval.
    expect(find.byType(TaxInvoiceDialog), findsNothing);
    expect(find.byType(ManagerApprovalDialog), findsOne);
    expect(find.text('Full tax invoice for Order T1-0421'), findsOne);
    await enterPin(tester, faizalPin);
    await _tap(tester, find.text('Approve tax invoice'));

    expect(find.byType(ManagerApprovalDialog), findsNothing);
    expect(
      find.text('Tax invoice requested. It is issued once the order is paid.'),
      findsOne,
    );
    final [request] = await _requests(container);
    expect(request['order_id'], orderId);
    final buyer = request['buyer']! as Map<String, Object?>;
    expect(buyer['name'], madeUpName);
    expect(buyer['tin'], madeUpTin);
    expect(buyer['phone'], madeUpPhoneSent);
    expect((buyer['address']! as Map)['state_code'], '10');

    // The tick, and the screen reader says it; the words stay.
    expect(tester.widget<PosButton>(_button).label, 'Tax invoice requested');
    expect(
      find.descendant(
        of: _button,
        matching: find.byIcon(LucideIcons.circleCheck),
      ),
      findsOne,
    );
    expect(
      container.read(taxInvoiceViewProvider(orderId))?.stage,
      TaxInvoiceStage.unpaid,
    );

    // The order can still be paid.
    await _tap(tester, find.text('RM 120'));
    await tester.tap(find.text('Confirm cash payment'));
    await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
  });

  testWidgets('Issue with nothing typed marks every wrong field at once, the '
      'first in use; the optional ones are not marked', (tester) async {
    await _checkout(tester);
    await _tap(tester, _button);
    await _tap(tester, _inForm('Issue tax invoice'));

    expect(find.byType(TaxInvoiceDialog), findsOne);
    for (final words in [
      'Enter the name',
      'Enter the number',
      'One or two letters, then 8 to 12 digits',
      'Enter a full phone number',
      'Enter the address',
      'Enter the 5-digit postcode',
      'Enter the city',
    ]) {
      expect(_inForm(words), findsOne, reason: words);
    }
    // The State's hint and its words.
    expect(_inForm('Choose the state'), findsNWidgets(2));
    expect(_inForm('Too long'), findsNothing);
    expect(_inForm('Enter a full email address'), findsNothing);
    final name = tester.widget<TextField>(_field('Company or name'));
    expect(name.focusNode!.hasFocus, isTrue);
    expect(find.byType(ManagerApprovalDialog), findsNothing);
  });

  testWidgets('the first wrong field is brought into view and takes the '
      'focus; a field is judged when it is left', (tester) async {
    await _checkout(tester);
    await _tap(tester, _button);
    // A wrong TIN, judged once the cashier moves on, not while typing.
    await tester.enterText(_field('Tax ID (TIN)'), '12345');
    await tester.pump();
    expect(_inForm('One or two letters, then 8 to 12 digits'), findsNothing);
    await tester.tap(_field('Phone'));
    await tester.pumpAndSettle();
    expect(_inForm('One or two letters, then 8 to 12 digits'), findsOne);
    expect(_inForm('Enter a full phone number'), findsNothing);
    await _fill(tester);
    await tester.ensureVisible(_field('Tax ID (TIN)'));
    await tester.enterText(_field('Tax ID (TIN)'), '12345');
    await tester.pumpAndSettle();

    // The city emptied: the TIN is first, so it is the one in view.
    await tester.ensureVisible(_field('City'));
    await tester.enterText(_field('City'), '');
    await tester.pumpAndSettle();
    await _tap(tester, _inForm('Issue tax invoice'));
    final tin = tester.widget<TextField>(_field('Tax ID (TIN)'));
    expect(tin.focusNode!.hasFocus, isTrue);
    expect(_field('Tax ID (TIN)').hitTestable(), findsOne);
    expect(_inForm('Enter the city'), findsOne);

    // Fixed: the city alone, at the foot, is brought into view.
    await tester.enterText(_field('Tax ID (TIN)'), 'c2771-8830411');
    await tester.pumpAndSettle();
    final scroll = find.descendant(
      of: find.byType(TaxInvoiceDialog),
      matching: find.byType(Scrollable),
    );
    await tester.drag(scroll.first, const Offset(0, 2000));
    await tester.pumpAndSettle();
    await _tap(tester, _inForm('Issue tax invoice'));
    expect(_field('City').hitTestable(), findsOne);
    expect(
      tester.widget<TextField>(_field('City')).focusNode!.hasFocus,
      isTrue,
    );
  });

  testWidgets('the field in use is whole above the keyboard once it has '
      'opened, whichever it is', (tester) async {
    await _checkout(tester);
    addTearDown(tester.view.resetViewInsets);
    await _tap(tester, _button);
    final scroll = find
        .descendant(
          of: find.byType(TaxInvoiceDialog),
          matching: find.byType(Scrollable),
        )
        .first;
    for (final label in [
      'Company or name',
      'Registration number',
      'Tax ID (TIN)',
      'SST number (optional)',
      'Phone',
      'Email (optional)',
      'Address',
      'Address line 2 (optional)',
      'Postcode',
      'City',
    ]) {
      await tester.ensureVisible(_field(label));
      await tester.pumpAndSettle();
      await tester.tap(_field(label));
      // The keyboard slides up over some frames, as Android's does.
      for (var step = 1; step <= 15; step++) {
        tester.view.viewInsets = FakeViewPadding(
          bottom: 412 * tester.view.devicePixelRatio * step / 15,
        );
        await tester.pump(const Duration(milliseconds: 16));
      }
      await tester.pumpAndSettle();
      final view = tester.getRect(scroll);
      final field = tester.getRect(_field(label));
      expect(field.top, greaterThanOrEqualTo(view.top), reason: label);
      expect(field.bottom, lessThanOrEqualTo(view.bottom), reason: label);

      FocusManager.instance.primaryFocus?.unfocus();
      tester.view.viewInsets = FakeViewPadding.zero;
      await tester.pumpAndSettle();
    }
  });

  testWidgets('MyKad: its label, the number pad, and 12 digits after spaces '
      'and dashes', (tester) async {
    final (container, _) = await _checkout(tester);
    await _tap(tester, _button);
    await _fill(tester);
    await tester.ensureVisible(_inForm('MyKad'));
    await tester.pumpAndSettle();
    await _tap(tester, _inForm('MyKad'));
    expect(_inForm('MyKad number'), findsOne);
    expect(_inForm('Registration number'), findsNothing);
    expect(
      tester.widget<TextField>(_field('MyKad number')).keyboardType,
      TextInputType.number,
    );
    await tester.enterText(_field('MyKad number'), '900101-14-567');
    await _tap(tester, _inForm('Issue tax invoice'));
    expect(_inForm('A MyKad number has 12 digits'), findsOne);
    await tester.enterText(_field('MyKad number'), '900101-14-5678');
    await _tap(tester, _inForm('Issue tax invoice'));
    await enterPin(tester, faizalPin);
    await _tap(tester, find.text('Approve tax invoice'));
    final [request] = await _requests(container);
    final buyer = request['buyer']! as Map<String, Object?>;
    expect(buyer['id_type'], 'NRIC');
    expect(buyer['id_value'], '900101145678');
  });

  testWidgets('Cancel at the approval brings the form back with everything '
      'typed; Cancel there sends nothing', (tester) async {
    final (container, _) = await _checkout(tester);
    await _tap(tester, _button);
    await _fill(tester);
    await _tap(tester, _inForm('Issue tax invoice'));
    await _tap(
      tester,
      find.descendant(
        of: find.byType(ManagerApprovalDialog),
        matching: find.text('Cancel'),
      ),
    );
    expect(find.byType(TaxInvoiceDialog), findsOne);
    for (final value in [madeUpName, madeUpTin, madeUpCity]) {
      expect(find.text(value), findsOne, reason: value);
    }
    expect(_inForm('Selangor'), findsOne);

    await _tap(tester, _inForm('Cancel'));
    expect(find.byType(TaxInvoiceDialog), findsNothing);
    expect(await _requests(container), isEmpty);
    expect(tester.widget<PosButton>(_button).label, 'Tax invoice');
  });

  testWidgets('a double tap on Issue asks one approval and sends one request', (
    tester,
  ) async {
    final (container, _) = await _checkout(tester);
    await _tap(tester, _button);
    await _fill(tester);
    final issue = _inForm('Issue tax invoice');
    await tester.tap(issue);
    await tester.tap(issue, warnIfMissed: false);
    await tester.pumpAndSettle();
    expect(find.byType(ManagerApprovalDialog), findsOne);
    await enterPin(tester, faizalPin);
    await _tap(tester, find.text('Approve tax invoice'));
    expect(await _requests(container), hasLength(1));
    expect(find.byType(TaxInvoiceDialog), findsNothing);
  });

  testWidgets('the order cancelled elsewhere under the approval: Checkout '
      'leaves, and neither the form nor a request follows', (tester) async {
    final (container, orderId) = await _checkout(tester);
    await _tap(tester, _button);
    await _fill(tester);
    await _tap(tester, _inForm('Issue tax invoice'));
    expect(find.byType(ManagerApprovalDialog), findsOne);

    final records = container.read(recordStoreProvider);
    final order =
        (await records.read(RecordRef(RecordType.order, orderId)))!
            as OrderDocument;
    await pumpUntilDone(
      tester,
      records.saveLocal(order.copyWith(status: OrderStatus.cancelled)),
    );
    await pumpUntil(tester, () => find.byType(CheckoutPage).evaluate().isEmpty);
    await tester.pumpAndSettle();
    expect(find.byType(TicketPanel), findsOne);
    expect(find.byType(ManagerApprovalDialog), findsNothing);
    expect(find.byType(TaxInvoiceDialog), findsNothing);
    expect(await _requests(container), isEmpty);
  });

  testWidgets('asked for once: the button no longer opens the form', (
    tester,
  ) async {
    final (container, _) = await _checkout(tester);
    await _tap(tester, _button);
    await _fill(tester);
    await _tap(tester, _inForm('Issue tax invoice'));
    await enterPin(tester, faizalPin);
    await _tap(tester, find.text('Approve tax invoice'));
    await tester.pump(const Duration(seconds: 10));
    await tester.pumpAndSettle();

    await _tap(tester, _button);
    expect(find.byType(TaxInvoiceDialog), findsNothing);
    expect(find.byType(TaxInvoiceStatusSheet), findsOne);
    expect(await _requests(container), hasLength(1));
  });

  testWidgets('where the outlet issues none: no button, Discounts takes the '
      'row', (tester) async {
    await _checkout(
      tester,
      overrides: [taxInvoicesOnProvider.overrideWithValue(false)],
    );
    expect(_button, findsNothing);
    // The bill's column is 407 wide; beside the button Discounts had 232.
    final discounts = find.widgetWithText(PosButton, 'Discounts & vouchers');
    expect(tester.getSize(discounts).width, greaterThan(360));
  });

  testWidgets('a practice order: "End training first.", no form', (
    tester,
  ) async {
    final (container, _) = await _checkout(tester, training: true);
    await _tap(tester, _button);
    expect(find.byType(TaxInvoiceDialog), findsNothing);
    expect(find.text('End training first.'), findsOne);
    expect(await _requests(container), isEmpty);
  });

  for (final language in [AppLanguage.ms, AppLanguage.zh]) {
    testWidgets('in ${language.name}, a 300-letter name and every mark fit', (
      tester,
    ) async {
      await _checkout(tester, language: language);
      await _tap(
        tester,
        find.descendant(
          of: find.byType(CheckoutPage),
          matching: find.byIcon(LucideIcons.receiptText),
        ),
      );
      expect(find.byType(TaxInvoiceDialog), findsOne);
      final fields = find.descendant(
        of: find.byType(TaxInvoiceDialog),
        matching: find.byType(TextField),
      );
      await tester.enterText(fields.first, 'W' * 300);
      await tester.pump();
      // Issue is the dialog's last button.
      await _tap(
        tester,
        find
            .descendant(
              of: find.byType(TaxInvoiceDialog),
              matching: find.byType(PosButton),
            )
            .last,
      );
      expect(tester.takeException(), isNull);
      expect(find.byType(TaxInvoiceDialog), findsOne);
    });
  }

  testWidgets('the Paid card: the button is a tick once asked for; the sheet '
      'waits for the number, then shows it with the two codes', (tester) async {
    final (container, orderId) = await _paidAfterAsking(tester);
    expect(
      tester.widget<PosButton>(_paidButton).label,
      'Tax invoice requested',
    );
    expect(
      find.descendant(
        of: _paidButton,
        matching: find.byIcon(LucideIcons.circleCheck),
      ),
      findsOne,
    );
    expect(find.text('No receipt'), findsOne);

    await _tap(tester, _paidButton);
    expect(find.byType(TaxInvoiceDialog), findsNothing);
    expect(_inSheet('Tax invoice'), findsOne);
    expect(_inSheet('Order T1-0421 (RM 107.27)'), findsOne);
    expect(_inSheet('Requested'), findsOne);
    expect(_inSheet('Ask again'), findsNothing);
    expect(find.byType(QrCodeView), findsNothing);

    // The number arrives while it is open.
    await _serverSays(tester, container, orderId);
    expect(_inSheet('INV-2026-00418'), findsOne);
    expect(_inSheet('Issued'), findsOne);
    expect(_inSheet('LHDN is checking it'), findsOne);
    expect(find.byType(QrCodeView), findsOne);
    expect(_inSheet('Customer scans to open their invoice'), findsOne);

    await _serverSays(tester, container, orderId, status: 'valid');
    expect(_inSheet('Valid'), findsOne);
    expect(find.byType(QrCodeView), findsNWidgets(2));
    expect(_inSheet('Scan to check it with LHDN'), findsOne);

    // Closed with the cross: back on the Paid card, nothing asked again.
    await _tap(tester, find.byIcon(LucideIcons.x));
    expect(find.byType(TaxInvoiceStatusSheet), findsNothing);
    expect(find.byType(PaidCard), findsOne);
    expect(await _requests(container), hasLength(1));
  });

  group('each stage of the sheet', () {
    final stages =
        <
          (
            String,
            Future<void> Function(WidgetTester, ProviderContainer, String),
            List<String>,
          )
        >[
          (
            'stuck',
            (t, c, id) => _serverSays(t, c, id, problem: 'not_submitted'),
            ['INV-2026-00418', 'Issued', _stuckWords],
          ),
          (
            'invalid',
            (t, c, id) => _serverSays(
              t,
              c,
              id,
              status: 'invalid',
              problem: 'CF321',
              errors: [
                (code: 'CF321', target: 'x'),
                (code: 'CF321', target: 'y'),
              ],
            ),
            [
              'INV-2026-00418',
              'LHDN refused it',
              "LHDN's codes: CF321",
              'A manager corrects it in the Back Office',
            ],
          ),
          (
            'declined (consolidated)',
            (t, c, id) => _serverSays(
              t,
              c,
              id,
              status: 'declined',
              number: null,
              problem: 'already_consolidated',
            ),
            ['Not issued', "This sale is already in the month's e-invoice."],
          ),
          (
            'declined (general e-invoice)',
            (t, c, id) => _serverSays(
              t,
              c,
              id,
              status: 'declined',
              number: null,
              problem: 'general_public_invoice_issued',
            ),
            ['Not issued', 'This sale already has a general e-invoice.'],
          ),
          (
            'withdrawn',
            (t, c, id) =>
                _serverSays(t, c, id, status: 'withdrawn', number: null),
            ['Not issued', 'The order was cancelled.'],
          ),
        ];
    for (final (name, answer, words) in stages) {
      testWidgets(name, (tester) async {
        final (container, orderId) = await _paidAfterAsking(tester);
        await answer(tester, container, orderId);
        await _tap(tester, _paidButton);
        for (final word in words) {
          expect(_inSheet(word), findsOne, reason: word);
        }
        expect(_inSheet('Ask again'), findsNothing);
      });
    }
  });

  testWidgets('older rows: a credit note under a valid invoice, one row each', (
    tester,
  ) async {
    final (container, orderId) = await _paidAfterAsking(tester);
    await _serverSays(tester, container, orderId, status: 'valid');
    await _serverSays(
      tester,
      container,
      orderId,
      status: 'valid',
      number: 'CN-2026-00007',
      kind: 'credit_note',
      id: '0193b000-0000-7000-8000-00000000e4ff',
    );
    await _tap(tester, _paidButton);
    expect(_inSheet('Credit note'), findsAtLeastNWidgets(1));
    expect(_inSheet('INV-2026-00418'), findsAtLeastNWidgets(1));
  });

  testWidgets('refused: the reason and Ask again, which opens the form '
      'empty', (tester) async {
    final order = orderOf(status: 'completed');
    await pumpPosApp(
      tester,
      overrides: [
        taxInvoiceInputsProvider(order.id).overrideWithValue(
          TaxInvoiceInputs(
            order: order,
            records: const [],
            refused: (
              code: RejectionCode.orderClosed.value,
              taxInvoiceId: '0193b000-0000-7000-8000-00000000e401',
            ),
            pending: false,
            online: true,
            offered: true,
          ),
        ),
      ],
    );
    final overlay = tester.element(find.byType(Overlay).first);
    unawaited(
      showPosDialog<void>(
        context: overlay,
        builder: (_) => Consumer(
          builder: (context, ref, _) => PosButton(
            label: 'Go',
            onPressed: () => showTaxInvoice(context, ref, order),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await _tap(tester, find.text('Go'));
    expect(_inSheet('Not sent'), findsOne);
    expect(_inSheet('Nothing is left to invoice.'), findsOne);
    await _tap(tester, _inSheet('Ask again'));
    expect(find.byType(TaxInvoiceStatusSheet), findsNothing);
    expect(find.byType(TaxInvoiceDialog), findsOne);
    expect(
      tester.widget<TextField>(_field('Company or name')).controller!.text,
      isEmpty,
    );
  });

  testWidgets('the Paid card, no invoice asked for: the button opens the '
      'form, and the card comes back ticked', (tester) async {
    final (container, _) = await _checkout(tester);
    await _tap(tester, find.text('RM 120'));
    await tester.tap(find.text('Confirm cash payment'));
    await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
    await tester.pumpAndSettle();
    expect(tester.widget<PosButton>(_paidButton).label, 'Tax invoice');
    expect(
      find.text('Above RM 10,000: offer a full tax invoice'),
      findsNothing,
    );

    await _tap(tester, _paidButton);
    expect(find.byType(PaidCard), findsNothing);
    await _fill(tester);
    await _tap(tester, _inForm('Issue tax invoice'));
    await enterPin(tester, faizalPin);
    await _tap(tester, find.text('Approve tax invoice'));
    await tester.pump(const Duration(seconds: 10));
    await tester.pumpAndSettle();
    expect(await _requests(container), hasLength(1));
    expect(find.byType(PaidCard), findsOne);
    expect(
      tester.widget<PosButton>(_paidButton).label,
      'Tax invoice requested',
    );
  });

  testWidgets('the Paid card where the outlet issues none: no button, No '
      'receipt stays', (tester) async {
    final (container, _) = await _checkout(
      tester,
      overrides: [taxInvoicesOnProvider.overrideWithValue(false)],
    );
    expect(container, isNotNull);
    await _tap(tester, find.text('RM 120'));
    await tester.tap(find.text('Confirm cash payment'));
    await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
    await tester.pumpAndSettle();
    expect(_paidButton, findsNothing);
    expect(find.text('No receipt'), findsOne);
  });

  testWidgets('the Paid card of a practice order: the button is off, and the '
      'note says nothing reaches a customer', (tester) async {
    await _paidAfterAsking(tester, training: true);
    expect(tester.widget<PosButton>(_paidButton).onPressed, isNull);
    expect(find.textContaining('Above RM 10,000'), findsNothing);
  });

  group('the RM 10,000 line', () {
    Future<void> card(WidgetTester tester, int total) async {
      await pumpPosApp(tester);
      final order = orderOf(status: 'completed', total: total);
      final overlay = tester.element(find.byType(Overlay).first);
      unawaited(
        showPosDialog<PaidChoice>(
          context: overlay,
          dismissible: false,
          builder: (_) =>
              PaidCard(order: order, copied: false, onCopy: () async => false),
        ),
      );
      await tester.pumpAndSettle();
    }

    testWidgets('above it, the card says to offer one', (tester) async {
      await card(tester, 1000001);
      expect(find.text('Above RM 10,000: offer a full tax invoice'), findsOne);
      expect(tester.widget<PosButton>(_paidButton).label, 'Tax invoice');
    });

    testWidgets('at it, nothing', (tester) async {
      await card(tester, 1000000);
      expect(find.textContaining('Above RM 10,000'), findsNothing);
      expect(_paidButton, findsOne);
    });
  });

  for (final language in [AppLanguage.ms, AppLanguage.zh]) {
    testWidgets('the Paid card and the status sheet in ${language.name}: '
        'a valid invoice with a refund note, no overflow', (tester) async {
      const invoiceId = '0193b000-0000-7000-8000-00000000e401';
      final order = orderOf(status: 'completed', total: 1000001).copyWith(
        taxInvoice: OrderTaxInvoice(
          id: invoiceId,
          requestedAt: DateTime.utc(2026, 12, 10, 6),
          requestedBy: '0193a000-0000-7000-8000-000000000101',
          approvedBy: '0193a000-0000-7000-8000-000000000102',
        ),
      );
      TaxInvoiceDocument record(String id, String number, String kind) =>
          TaxInvoiceDocument.fromJson(
            taxInvoiceJson(
              id: id,
              orderId: order.id,
              status: 'valid',
              kind: kind,
              number: number,
              issuedAt: '2026-12-10T06:30:00Z',
              viewUrl: 'https://pos.example.test/i/$id',
              validationUrl: 'https://myinvois.example.test/v/$id',
            ),
          );
      await pumpPosApp(
        tester,
        language: language,
        overrides: [
          taxInvoiceInputsProvider(order.id).overrideWithValue(
            TaxInvoiceInputs(
              order: order,
              records: [
                record(invoiceId, 'INV-2026-00418', 'invoice'),
                record(
                  '0193b000-0000-7000-8000-00000000e402',
                  'CN-2026-00007',
                  'refund_note',
                ),
              ],
              refused: null,
              pending: false,
              online: true,
              offered: true,
            ),
          ),
        ],
      );
      final overlay = tester.element(find.byType(Overlay).first);
      unawaited(
        showPosDialog<PaidChoice>(
          context: overlay,
          dismissible: false,
          builder: (_) =>
              PaidCard(order: order, copied: false, onCopy: () async => false),
        ),
      );
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(find.byIcon(LucideIcons.circleCheck), findsOne);
      unawaited(
        showPosDialog<bool>(
          context: overlay,
          builder: (_) => TaxInvoiceStatusSheet(order: order),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.byType(QrCodeView), findsNWidgets(2));
      expect(tester.takeException(), isNull);
    });
  }

  group("Order history's detail (T17b2b)", () {
    /// Taps [label] in [number]'s history row.
    Future<void> inRow(WidgetTester tester, String number, String label) async {
      final row = find
          .ancestor(
            of: find.text(number),
            matching: find.byWidgetPredicate((w) => w is GestureDetector),
          )
          .first;
      await tester.tap(
        find.descendant(
          of: row,
          matching: find.widgetWithText(PosButton, label),
        ),
      );
      await tester.pumpAndSettle();
    }

    Finder detailButton([String label = 'Tax invoice']) => find.descendant(
      of: find.byType(OrderDetailDialog),
      matching: find.byWidgetPredicate(
        (w) => w is PosButton && w.label == label,
      ),
    );

    final closedDay = BusinessDayClosed(
      closed: DateTime(2026, 12, 10),
      next: DateTime(2026, 12, 11),
    );

    testWidgets('an order this tablet does not hold, the day closed: the '
        'form, the approval, then the detail again with the request '
        'ticked and the sheet behind the button', (tester) async {
      final container = await pumpOrders(tester, businessDay: closedDay);
      await inRow(tester, 'T1-0418', 'Details');
      expect(find.text('Open the business day to refund.'), findsOne);
      expect(detailButton(), findsOne);
      // After Reprint, in the left of the footer.
      expect(
        tester.getTopLeft(detailButton()).dx,
        greaterThan(tester.getTopRight(detailButton('Reprint')).dx),
      );

      await _tap(tester, detailButton());
      expect(find.byType(OrderDetailDialog), findsNothing);
      expect(find.byType(TaxInvoiceDialog), findsOne);
      await _fill(tester);
      await _tap(tester, _inForm('Issue tax invoice'));
      await enterPin(tester, faizalPin);
      await _tap(tester, find.text('Approve tax invoice'));
      await tester.pump(const Duration(seconds: 10));
      await tester.pumpAndSettle();

      final [request] = await _requests(container);
      expect(request['tax_invoice_id'], isNotNull);

      // The detail is back, its button ticked.
      expect(find.byType(OrderDetailDialog), findsOne);
      expect(find.text('Order T1-0418'), findsOne);
      expect(detailButton('Tax invoice requested'), findsOne);

      await _tap(tester, detailButton('Tax invoice requested'));
      expect(find.byType(TaxInvoiceStatusSheet), findsOne);
      expect(find.byType(TaxInvoiceDialog), findsNothing);
      await _tap(tester, find.byType(DialogCloseButton));
      expect(find.byType(OrderDetailDialog), findsOne);
      expect(await _requests(container), hasLength(1));

      await _tap(tester, find.byType(DialogCloseButton));
      expect(find.byType(OrderDetailDialog), findsNothing);
    });

    testWidgets('the form cancelled: the detail is back, nothing asked', (
      tester,
    ) async {
      final container = await pumpOrders(tester, businessDay: closedDay);
      await inRow(tester, 'T1-0418', 'Details');
      await _tap(tester, detailButton());
      await _tap(tester, _inForm('Cancel'));
      expect(find.byType(OrderDetailDialog), findsOne);
      expect(detailButton(), findsOne);
      expect(await _requests(container), isEmpty);
    });

    testWidgets('not offered: no button, Reprint stays', (tester) async {
      await pumpOrders(
        tester,
        overrides: [taxInvoicesOnProvider.overrideWithValue(false)],
      );
      await inRow(tester, 'T1-0418', 'Details');
      expect(find.byType(OrderDetailDialog), findsOne);
      expect(detailButton(), findsNothing);
      expect(detailButton('Reprint'), findsOne);
    });

    testWidgets('the reason step has no Tax invoice button', (tester) async {
      await pumpOrders(tester);
      await inRow(tester, 'T1-0418', 'Details');
      expect(detailButton(), findsOne);
      await _tap(tester, find.widgetWithText(PosButton, 'Refund RM 51.42'));
      expect(find.text('Cancel'), findsWidgets);
      expect(detailButton(), findsNothing);
      await _tap(tester, find.widgetWithText(PosButton, 'Cancel'));
      expect(detailButton(), findsOne);
    });

    testWidgets('a practice order: no button', (tester) async {
      final json = order0418Json()..['training_session_id'] = 'practice-1';
      await pumpOrders(
        tester,
        repository: FakeOrderHistoryRepository(
          orders: [(row: historyRowOf(json), json: json)],
        ),
      );
      await inRow(tester, 'T1-0418', 'Details');
      expect(find.byType(OrderDetailDialog), findsOne);
      expect(detailButton(), findsNothing);
      expect(detailButton('Reprint'), findsOne);
    });

    for (final (language, tax, reprint) in [
      (AppLanguage.en, 'Tax invoice', 'Reprint'),
      (AppLanguage.ms, null, null),
      (AppLanguage.zh, null, null),
    ]) {
      testWidgets('the footer in ${language.name} with a long refund amount '
          'fits', (tester) async {
        final json = historyOrderJson(
          displayNumber: 'T1-0418',
          lines: const [(name: 'Banquet', quantity: 1, unitPrice: 123456789)],
          bill: (gross: 123456789, serviceCharge: 0, tax: 0, total: 123456789),
          payments: const [(tender: 'card', amount: 123456789, rounding: 0)],
          openedAt: outletTime(14, 24),
          closedAt: outletTime(14, 24, 50),
        );
        await pumpOrders(
          tester,
          language: language,
          repository: FakeOrderHistoryRepository(
            orders: [(row: historyRowOf(json), json: json)],
          ),
        );
        await tester.tap(find.text('T1-0418'));
        await tester.pumpAndSettle();
        expect(find.byType(OrderDetailDialog), findsOne);
        expect(find.textContaining('1,234,567.89'), findsWidgets);
        expect(find.byIcon(LucideIcons.receiptText), findsOne);
        expect(tester.takeException(), isNull);
        if (tax != null) {
          expect(detailButton(tax), findsOne);
          expect(detailButton(reprint!), findsOne);
        }
      });
    }
  });
}

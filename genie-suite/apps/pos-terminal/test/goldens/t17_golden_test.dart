// The tax invoice (slice T17) at 1280×800. `e14_tax_invoice` is the app's
// capture of the prototype's e14 (the form over Checkout, before paying);
// `t17_*` are states the prototype has no capture of. T5's demo ticket
// (T1-0421, RM 107.27) on Hungry House's catalogue.
//
// Remake after an intended change: fvm flutter test --update-goldens
// test/goldens/t17_golden_test.dart
@Tags(['golden'])
library;

import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart' show TextField;
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/tax_invoice_store.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_dialog.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_status.dart';

import '../helpers/catalog_fixtures.dart';
import '../helpers/fake_sync_server.dart' show taxInvoiceJson;
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';
import '../helpers/orders_screen.dart';
import '../helpers/pump_app.dart';
import '../helpers/staff_fixtures.dart';
import '../helpers/tax_invoices.dart';

/// The demo ticket in Checkout with the tax invoice form open.
Future<void> _form(WidgetTester tester) async {
  final catalog = hungryHouseCatalog();
  final container = await pumpOrderScreen(tester, catalog: catalog);
  await fillDemoTicket(tester, container, catalog);
  await tester.tap(find.textContaining('Pay RM'));
  await tester.pumpAndSettle();
  await tester.tap(
    find.descendant(
      of: find.byType(CheckoutPage),
      matching: find.widgetWithText(PosButton, 'Tax invoice'),
    ),
  );
  await tester.pumpAndSettle();
}

Finder _inForm(String text) => find.descendant(
  of: find.byType(TaxInvoiceDialog),
  matching: find.text(text),
);

Finder _field(String label) => find.descendant(
  of: find.ancestor(of: _inForm(label), matching: find.byType(Column)).first,
  matching: find.byType(TextField),
);

/// Asks for an invoice with the made-up buyer, then pays in cash: the Paid
/// card, the request waiting; answers the container and the order's ID.
Future<(ProviderContainer, String)> _paidAfterAsking(
  WidgetTester tester,
) async {
  await _form(tester);
  final container = ProviderScope.containerOf(
    tester.element(find.byType(CheckoutPage)),
  );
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
  final box = _inForm('Choose the state').evaluate().isEmpty
      ? _inForm('State')
      : _inForm('Choose the state');
  await tester.ensureVisible(box);
  await tester.pumpAndSettle();
  await tester.tap(box);
  await tester.pumpAndSettle();
  await tester.tap(find.text('Selangor').last);
  await tester.pumpAndSettle();
  await tester.tap(_inForm('Issue tax invoice'));
  await tester.pumpAndSettle();
  await enterPin(tester, faizalPin);
  await tester.tap(find.text('Approve tax invoice'));
  await tester.pumpAndSettle();
  await tester.pump(const Duration(seconds: 10));
  await tester.pumpAndSettle();
  await tester.tap(find.text('RM 120'));
  await tester.pumpAndSettle();
  await tester.tap(find.text('Confirm cash payment'));
  await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
  await tester.pumpAndSettle();
  final [request] = [
    for (final row in await container.read(outboxStoreProvider).pending())
      if (row.type == TaxInvoiceRequested.typeName)
        (jsonDecode(row.envelope) as Map<String, Object?>)['payload']!
            as Map<String, Object?>,
  ];
  return (container, request['order_id']! as String);
}

Future<void> _openSheet(WidgetTester tester) async {
  // The news toast ("Tax invoice ... issued", T17b2b) has had its say: the
  // sheet is drawn as before.
  ProviderScope.containerOf(tester.element(find.byType(PaidCard)))
      .read(toastsProvider.notifier)
      .dismiss();
  await tester.pumpAndSettle();
  await tester.tap(
    find.descendant(
      of: find.byType(PaidCard),
      matching: find.byIcon(LucideIcons.circleCheck),
    ),
  );
  await tester.pumpAndSettle();
  expect(find.byType(TaxInvoiceStatusSheet), findsOne);
}

Future<void> _serverSays(
  WidgetTester tester,
  ProviderContainer container,
  String orderId,
  String status, {
  String? number,
  String? problem,
}) async {
  final request = (await container.read(outboxStoreProvider).pending())
      .map((row) => jsonDecode(row.envelope) as Map<String, Object?>)
      .map((envelope) => envelope['payload']! as Map<String, Object?>)
      .firstWhere((payload) => payload.containsKey('tax_invoice_id'));
  final id = request['tax_invoice_id']! as String;
  await container
      .read(taxInvoiceStoreProvider)
      .save(
        id,
        taxInvoiceJson(
          id: id,
          orderId: orderId,
          status: status,
          number: number,
          issuedAt: number == null ? null : '2026-12-10T06:30:00Z',
          problem: problem,
          viewUrl: number == null
              ? null
              : 'https://pos.example.test/i/made-up-invoice',
          validationUrl: status == 'valid'
              ? 'https://myinvois.example.test/v/made-up-invoice'
              : null,
        ),
        DateTime.utc(2026, 12, 10, 6, 31),
      );
  await tester.pumpAndSettle();
}

void main() {
  golden('e14 the tax invoice form over Checkout, empty', (tester) async {
    await _form(tester);
    await matchesApp('e14_tax_invoice');
  });

  golden('t17 the form after Issue with nothing typed: every wrong field '
      'marked, the first in use', (tester) async {
    await _form(tester);
    await tester.tap(
      find.descendant(
        of: find.byType(TaxInvoiceDialog),
        matching: find.text('Issue tax invoice'),
      ),
    );
    await tester.pumpAndSettle();
    await matchesApp('t17_form_errors');
  });

  golden('t17 the Paid card once a tax invoice was asked for: the tick', (
    tester,
  ) async {
    await _paidAfterAsking(tester);
    await matchesApp('t17_paid_requested');
  });

  golden('t17 the status sheet, waiting for the number', (tester) async {
    await _paidAfterAsking(tester);
    await _openSheet(tester);
    await matchesApp('t17_status_waiting');
  });

  golden('t17 the status sheet, issued: the customer code, LHDN checking', (
    tester,
  ) async {
    final (container, orderId) = await _paidAfterAsking(tester);
    await _serverSays(
      tester,
      container,
      orderId,
      'issued',
      number: 'INV-2026-00418',
    );
    await _openSheet(tester);
    await matchesApp('t17_status_issued');
  });

  golden('t17 the status sheet, valid: the two codes', (tester) async {
    final (container, orderId) = await _paidAfterAsking(tester);
    await _serverSays(
      tester,
      container,
      orderId,
      'valid',
      number: 'INV-2026-00418',
    );
    await _openSheet(tester);
    await matchesApp('t17_status_valid');
  });

  golden(
    't17 the status sheet, not issued: the sale is in the month e-invoice',
    (tester) async {
      final (container, orderId) = await _paidAfterAsking(tester);
      await _serverSays(
        tester,
        container,
        orderId,
        'declined',
        problem: 'already_consolidated',
      );
      await _openSheet(tester);
      await matchesApp('t17_status_not_issued');
    },
  );

  golden("t17 T1-0418's detail (f13) with the Tax invoice button", (
    tester,
  ) async {
    await pumpOrders(tester);
    final row = find.ancestor(
      of: find.text('T1-0418'),
      matching: find.byWidgetPredicate((w) => w is GestureDetector),
    );
    await tester.tap(
      find.descendant(
        of: row.first,
        matching: find.widgetWithText(PosButton, 'Details'),
      ),
    );
    await tester.pumpAndSettle();
    await matchesApp('t17_order_detail');
  });
}

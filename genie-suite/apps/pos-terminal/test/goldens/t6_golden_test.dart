// Checkout drawn at the prototype's 1280×800, to compare with its screens:
// `e01`, `e09`, `e11`, `e12`, `e15`–`e18`, `e20` and `e32`; `t6_*` are
// ours. T5's demo ticket (RM 107.27) on Hungry House's catalogue, at
// testNow (Thursday 10 December 2026, 2:31 pm).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show TextField;
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/discounts_sheet.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/receipt_qr_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/record_stage.dart';
import 'package:pos_terminal/features/checkout/ui/tender_tabs.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';

import '../helpers/catalog_fixtures.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';

const _takeaway = TakeawayTicket();

/// The demo ticket in Checkout, with the discounts of [codes] applied
/// first.
Future<(ProviderContainer, Catalog, String)> _checkout(
  WidgetTester tester, {
  List<String> codes = const [],
  ConnectionStatus? connection,
  int pendingSync = 0,
}) async {
  final catalog = hungryHouseCatalog();
  final container = await pumpOrderScreen(
    tester,
    catalog: catalog,
    connection: connection,
    pendingSync: pendingSync,
  );
  await fillDemoTicket(tester, container, catalog);
  final orderId = (container.read(
    ticketControllerProvider(_takeaway),
  ) as OrderTicket).order.id;
  for (final code in codes) {
    final id = catalog.resource.discounts.firstWhere((d) => d.code == code).id;
    await onTicket(tester, container, (t) => t.applyDiscount(orderId, id));
  }
  await tester.tap(find.textContaining('Pay RM'));
  await tester.pumpAndSettle();
  expect(find.byType(CheckoutPage), findsOne);
  return (container, catalog, orderId);
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Future<void> _tab(WidgetTester tester, String label) => _tap(
  tester,
  find.descendant(of: find.byType(TenderTabs), matching: find.text(label)),
);

Future<void> _keys(WidgetTester tester, String digits) async {
  for (final digit in digits.split('')) {
    await _tap(
      tester,
      find.descendant(of: find.byType(CashKeypad), matching: find.text(digit)),
    );
  }
}

Future<void> _inStage(WidgetTester tester, String label) => _tap(
  tester,
  find.descendant(of: find.byType(RecordStage), matching: find.text(label)),
);

Future<void> _type(WidgetTester tester, int field, String text) async {
  await tester.enterText(
    find
        .descendant(
          of: find.byType(RecordStage),
          matching: find.byType(TextField),
        )
        .at(field),
    text,
  );
  await tester.pumpAndSettle();
  // Leave the field, as the cashier does before looking: no caret.
  FocusManager.instance.primaryFocus?.unfocus();
  await tester.pumpAndSettle();
}

Future<void> _discounts(WidgetTester tester) async {
  await _tap(tester, find.textContaining('Discounts &'));
  expect(find.byType(DiscountsSheet), findsOne);
}

/// Pays the due in cash with the chip [chip], up to the Paid card.
Future<void> _paidInCash(WidgetTester tester, String chip) async {
  await _tap(
    tester,
    find.descendant(of: find.byType(CashStage), matching: find.text(chip)),
  );
  await tester.tap(find.text('Confirm cash payment'));
  await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
}

void main() {
  golden('e01 checkout, cash', (tester) async {
    await _checkout(tester, codes: ['SENIOR-10']);
    await matchesApp('e01_checkout_cash');
  });

  golden('e20 cash short, with the toast over the console', (tester) async {
    await _checkout(tester);
    await _keys(tester, '50');
    await tester.tap(find.text('Confirm cash payment'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    await matchesApp('e20_cash_short');
  });

  golden('t6 cash, change', (tester) async {
    await _checkout(tester, codes: ['SENIOR-10']);
    await _tap(
      tester,
      find.descendant(
        of: find.byType(CashStage),
        matching: find.text('RM 100'),
      ),
    );
    await matchesApp('t6_cash_change');
  });

  golden('t6 card, recorded', (tester) async {
    await _checkout(tester);
    await _tab(tester, 'Card');
    await _inStage(tester, 'Visa');
    await _type(tester, 0, 'A10422');
    await matchesApp('t6_card_record');
  });

  golden('t6 DuitNow QR, recorded', (tester) async {
    await _checkout(tester);
    await _tab(tester, 'DuitNow QR');
    await _type(tester, 0, 'DN20261210143355');
    await matchesApp('t6_duitnow_record');
  });

  golden('t6 e-wallet, recorded', (tester) async {
    await _checkout(tester);
    await _tab(tester, 'E-wallet');
    await _inStage(tester, 'GrabPay');
    await _type(tester, 0, 'GP-88213004');
    await matchesApp('t6_ewallet_record');
  });

  golden('e12 offline card', (tester) async {
    await _checkout(tester);
    await _tab(tester, 'Offline');
    await matchesApp('e12_offline_card');
  });

  golden('e18 offline card, a reason picked', (tester) async {
    await _checkout(tester);
    await _tab(tester, 'Offline');
    await _inStage(tester, 'Card terminal offline');
    await _inStage(tester, 'Visa');
    await _type(tester, 0, 'A10422');
    await _type(tester, 1, '000318');
    await matchesApp('e18_offline_card_reason_picked');
  });

  golden('e17 offline e-wallet', (tester) async {
    await _checkout(tester);
    await _tab(tester, 'Offline');
    await _inStage(tester, 'Offline e-wallet');
    await matchesApp('e17_offline_e_wallet');
  });

  golden('t6 offline mode', (tester) async {
    await _checkout(
      tester,
      connection: ConnectionOffline(since: DateTime(2026, 12, 10, 14, 28)),
      pendingSync: 3,
    );
    await _tab(tester, 'Offline');
    await matchesApp('t6_offline_mode');
  });

  golden('e09 discounts, no member', (tester) async {
    await _checkout(tester);
    await _discounts(tester);
    await matchesApp('e09_discounts_no_member');
  });

  golden('e32 discounts, applied', (tester) async {
    await _checkout(tester, codes: ['SENIOR-10', 'STUDENT-COMBO-5']);
    await _discounts(tester);
    await matchesApp('e32_discounts_applied');
  });

  // The approval takes the sheet's place (one scrim); e11 is a staff
  // meal's, which needs a member (T11).
  golden('e11 approval for a discount', (tester) async {
    await _checkout(tester);
    await _discounts(tester);
    final row = find.ancestor(
      of: find.text('Service Recovery RM 5'),
      matching: find.byWidgetPredicate(
        (w) => w.runtimeType.toString() == '_OfferRow',
      ),
    );
    await _tap(tester, find.descendant(of: row, matching: find.text('Apply')));
    await matchesApp('e11_approval_discount');
  });

  golden('e15 paid, receipt choice', (tester) async {
    await _checkout(tester);
    await _paidInCash(tester, 'RM 120');
    await matchesApp('e15_paid_receipt_choice');
  });

  // e16's console behind (nothing received) comes from the prototype's
  // panel paying by Card without opening the Card tab, which no flow
  // reaches; a cash payment, as e15's, is the nearest: Balance behind.
  // The reference's address is the member's, filled in for them (T11);
  // here the cashier types it, so Send is ready as there.
  golden('e16 email receipt', (tester) async {
    await _checkout(tester);
    await _paidInCash(tester, 'RM 120');
    await _tap(tester, find.text('Email'));
    await tester.enterText(find.byType(EditableText), 'farah.z@example.com');
    await tester.pump();
    await matchesApp('e16_email_receipt');
  });

  golden('t6 email receipt, no address yet', (tester) async {
    await _checkout(tester);
    await _paidInCash(tester, 'RM 120');
    await _tap(tester, find.text('Email'));
    await matchesApp('t6_email_receipt_empty');
  });

  golden('t6 receipt QR', (tester) async {
    await _checkout(tester);
    await _tap(
      tester,
      find.descendant(
        of: find.byType(CashStage),
        matching: find.text('RM 120'),
      ),
    );
    // The QR dialog takes the Paid card's place over Checkout (RM 120
    // picked). The real flow draws the order's random token; a fixed one
    // keeps the golden steady (the screen test checks the flow's URL).
    unawaited(
      showPosDialog<bool>(
        context: tester.element(find.byType(CashStage)),
        builder: (_) => const ReceiptQrDialog(
          url: 'https://pos.genie.test/r/0f3a9c2e7b6d41a88e5f1c0d9b2a7e64',
        ),
      ),
    );
    await tester.pumpAndSettle();
    await matchesApp('t6_receipt_qr');
  });
}

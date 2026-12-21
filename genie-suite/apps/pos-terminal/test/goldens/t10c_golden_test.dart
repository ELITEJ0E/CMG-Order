// Checkout's split screens drawn at the prototype's 1280×800, to compare
// with its screens: `e07` and `e22`–`e26`; `t10c_*` are ours. The demo
// takeaway (RM 107.27) for e07, T3's order (RM 191.34) for the rest, at
// testNow (Thursday 10 December 2026, 2:31 pm).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show TextField;
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/part_paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/record_stage.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import '../helpers/catalog_fixtures.dart';
import '../helpers/floor_fixtures.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';
import '../helpers/split_orders.dart';

Future<void> _tap(WidgetTester tester, String text) async {
  await tester.tap(find.text(text));
  await tester.pumpAndSettle();
}

Future<void> _more(WidgetTester tester, int times) async {
  for (var i = 0; i < times; i++) {
    await tester.tap(find.bySemanticsLabel('One more Guests'));
    await tester.pumpAndSettle();
  }
}

Future<void> _keys(WidgetTester tester, List<String> keys) async {
  for (final key in keys) {
    await tester.tap(
      find.descendant(of: find.byType(CashKeypad), matching: find.text(key)),
    );
    await tester.pumpAndSettle();
  }
}

/// T3 in Checkout, whole or with [split] and [payments].
Future<void> _t3(
  WidgetTester tester, {
  Json? split,
  List<Json> payments = const [],
}) async {
  final catalog = floorCatalog();
  await pumpTableCheckout(
    tester,
    t3SplitJson(catalog, split: split, payments: payments),
    catalog: catalog,
  );
}

Future<void> _continue(WidgetTester tester) async {
  await tester.tap(find.textContaining('Continue to pay'));
  await pumpUntil(
    tester,
    () => find.text('Change split').evaluate().isNotEmpty,
  );
}

/// Records a card payment of the part, up to its paid card.
Future<void> _byCard(WidgetTester tester) async {
  await _tap(tester, 'Card');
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
  await tester.tap(find.textContaining('Record card payment'));
  await pumpUntil(
    tester,
    () => find.byType(PartPaidCard).evaluate().isNotEmpty,
  );
}

void main() {
  golden('e07 split equally', (tester) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await fillDemoTicket(tester, container, catalog);
    await _tap(tester, 'Pay RM 107.27');
    expect(find.byType(CheckoutPage), findsOne);
    await _tap(tester, 'Split bill');
    await matchesApp('e07_split_equally');
  });

  golden('e24 split between 4 guests', (tester) async {
    await _t3(tester);
    await _tap(tester, 'Split bill');
    await _more(tester, 2);
    await matchesApp('e24_split_4_guests');
  });

  golden('e25 paying guest 1 of 3', (tester) async {
    await _t3(tester);
    await _tap(tester, 'Split bill');
    await _more(tester, 1);
    await _continue(tester);
    await matchesApp('e25_paying_guest_1');
  });

  golden("e23 guest 1's paid card", (tester) async {
    await _t3(tester);
    await _tap(tester, 'Split bill');
    await _continue(tester);
    await _byCard(tester);
    await matchesApp('e23_guest_1_paid_card');
  });

  golden('e22 by amount', (tester) async {
    await _t3(tester);
    await _tap(tester, 'Split bill');
    await _tap(tester, 'By amount');
    await _keys(tester, ['3', '0', '0', '0']);
    await matchesApp('e22_split_amount');
  });

  golden("e26 payment 1's paid card", (tester) async {
    await _t3(tester);
    await _tap(tester, 'Split bill');
    await _tap(tester, 'By amount');
    await _keys(tester, ['5', '0', '00']);
    await _continue(tester);
    await _byCard(tester);
    await matchesApp('e26_amount_1_paid');
  });

  golden('t10c guest 4 of 6 paying', (tester) async {
    await _t3(
      tester,
      split: equalSplit([3189, 3189, 3189, 3189, 3189, 3189]),
      payments: [for (var n = 1; n <= 3; n++) partPayment(n, 3189, part: n)],
    );
    await matchesApp('t10c_six_guests_paying');
  });

  golden('t10c a part paid in cash', (tester) async {
    await _t3(tester);
    await _tap(tester, 'Split bill');
    await _continue(tester);
    await _tap(tester, 'RM 100');
    await tester.tap(find.text('Confirm cash payment'));
    await pumpUntil(
      tester,
      () => find.byType(PartPaidCard).evaluate().isNotEmpty,
    );
    await _tap(tester, 'Print');
    await matchesApp('t10c_part_paid_cash');
  });

  golden('t10c paid by two tills, still open', (tester) async {
    await _t3(
      tester,
      split: equalSplit([9567, 9567]),
      payments: [partPayment(1, 9567, part: 1), partPayment(2, 9567, part: 2)],
    );
    await matchesApp('t10c_settled');
  });
}

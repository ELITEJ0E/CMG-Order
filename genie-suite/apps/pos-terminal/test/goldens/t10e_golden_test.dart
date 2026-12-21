// A paid part's details and refund, the rest as one, and the Paid card with a
// copy for each payer, at 1280×800 (slice T10e). The prototype has no screen
// of these: they are ours, with its sizes. T3's order (RM 191.34), at testNow
// (Thursday 10 December 2026, 2:31 pm).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/part_details.dart';
import 'package:pos_terminal/features/checkout/ui/part_strip.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import '../helpers/floor_fixtures.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';
import '../helpers/pump_app.dart';
import '../helpers/split_orders.dart';
import '../helpers/staff_fixtures.dart';

/// Guest 1 paid RM 63.80 in cash out of RM 100.
Json get _guest1 => partCash(1, 6378, rounding: 2, received: 10000, part: 1);

/// T3 in Checkout, split between guests of [amounts], [payments] taken.
Future<void> _t3(
  WidgetTester tester,
  List<int> amounts,
  List<Json> payments,
) async {
  final catalog = floorCatalog();
  await pumpTableCheckout(
    tester,
    t3SplitJson(catalog, split: equalSplit(amounts), payments: payments),
    catalog: catalog,
  );
}

Future<void> _openGuest1(WidgetTester tester) async {
  await tester.tap(
    find
        .descendant(of: find.byType(PartStrip), matching: find.text('RM 63.78'))
        .first,
  );
  await tester.pumpAndSettle();
  expect(find.byType(PartDetails), findsOne);
}

void main() {
  golden('t10e how guest 1 paid in cash', (tester) async {
    await _t3(tester, [6378, 6378, 6378], [_guest1]);
    await _openGuest1(tester);
    await matchesApp('t10e_part_details_cash');
  });

  golden('t10e approving its refund', (tester) async {
    await _t3(tester, [6378, 6378, 6378], [_guest1]);
    await _openGuest1(tester);
    await tester.tap(find.text('Refund payment'));
    await pumpUntil(
      tester,
      () => find.byType(ManagerApprovalDialog).evaluate().isNotEmpty,
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Customer cancelled'));
    await tester.pumpAndSettle();
    await enterPin(
      tester,
      faizalPin,
      within: find.byType(ManagerApprovalDialog),
    );
    await matchesApp('t10e_refund_approval');
  });

  golden('t10e the rest as one', (tester) async {
    await _t3(tester, [6378, 6378, 6378], [_guest1]);
    await tester.tap(find.text('Pay rest as one'));
    await tester.pumpAndSettle();
    await matchesApp('t10e_rest_as_one');
  });

  golden('t10e paid by two guests', (tester) async {
    await _t3(
      tester,
      [9567, 9567],
      [partPayment(1, 9567, part: 1), partPayment(2, 9567, part: 2)],
    );
    await tester.tap(find.text('Complete order'));
    await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
    await tester.pumpAndSettle();
    await matchesApp('t10e_paid_two_payers');
  });
}

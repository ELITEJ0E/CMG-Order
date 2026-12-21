// Orders, its Order history part, drawn at the prototype's 1280×800, to
// compare with its screens: `f04`, `f11`, `f12`, `f13`, `f05`; `t8_*` are
// ours. The business day is Thu 10 Dec 2026, 2:31 pm; f04's nine orders
// (T1-0418 with f13's figures).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/ui/history_table.dart';

import '../helpers/goldens.dart';
import '../helpers/orders_screen.dart';

/// Picks [option] in the pill reading [pill].
Future<void> _pick(WidgetTester tester, String pill, String option) async {
  await tester.tap(find.text(pill));
  await tester.pumpAndSettle();
  await tester.tap(find.text(option).last);
  await tester.pumpAndSettle();
}

/// Opens [number]'s detail through its row's Details.
Future<void> _details(WidgetTester tester, String number) async {
  final row = find.ancestor(
    of: find.text(number),
    matching: find.byWidgetPredicate((w) => w is GestureDetector),
  );
  await tester.tap(
    find.descendant(
      of: row.first,
      matching: find.widgetWithText(PosButton, 'Details'),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  golden('f04 Order history: nine orders, newest first', (tester) async {
    await pumpOrders(tester);
    await matchesApp('f04_order_history');
  });

  golden('f11 Channel: POS and Status: Paid on', (tester) async {
    await pumpOrders(tester);
    await _pick(tester, 'Channel: All', 'POS');
    await _pick(tester, 'Status: All', 'Paid');
    await matchesApp('f11_history_filters');
  });

  golden('f12 "pasta" with Channel: POS: no orders match', (tester) async {
    await pumpOrders(tester);
    await _pick(tester, 'Channel: All', 'POS');
    await tester.enterText(find.byType(EditableText), 'pasta');
    await tester.pumpAndSettle(const Duration(milliseconds: 400));
    await tester.testTextInput.receiveAction(TextInputAction.done);
    FocusManager.instance.primaryFocus?.unfocus();
    await tester.pumpAndSettle();
    await matchesApp('f12_history_no_results');
  });

  golden("f13 T1-0418's detail, paid by card", (tester) async {
    await pumpOrders(tester);
    await _details(tester, 'T1-0418');
    await matchesApp('f13_order_detail');
  });

  golden("f05 T1-0418's reason step, no reason yet", (tester) async {
    await pumpOrders(tester);
    await _details(tester, 'T1-0418');
    await tester.tap(find.widgetWithText(PosButton, 'Refund RM 51.42'));
    await tester.pumpAndSettle();
    await matchesApp('f05_refund_reason');
  });

  golden("T1-0415's detail, refunded: Reprint alone", (tester) async {
    await pumpOrders(tester);
    await _details(tester, 'T1-0415');
    await matchesApp('t8_detail_refunded');
  });

  golden('a cash takeaway in the reason step: the drawer note', (tester) async {
    await pumpOrders(
      tester,
      repository: FakeOrderHistoryRepository(
        orders: [(row: historyRowOf(cashOrderJson()), json: cashOrderJson())],
      ),
    );
    await _details(tester, 'T1-0412');
    await tester.tap(find.widgetWithText(PosButton, 'Refund RM 18.35'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Customer cancelled'));
    await tester.pumpAndSettle();
    await matchesApp('t8_refund_cash');
  });

  golden("the refund's approval over the history", (tester) async {
    await pumpOrders(tester);
    await _details(tester, 'T1-0418');
    await tester.tap(find.widgetWithText(PosButton, 'Refund RM 51.42'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Customer cancelled'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(PosButton, 'Refund RM 51.42'));
    await tester.pumpAndSettle();
    await matchesApp('t8_refund_approval');
  });

  golden('offline: Order history needs a connection', (tester) async {
    await pumpOrders(
      tester,
      repository: FakeOrderHistoryRepository(failure: const HistoryOffline()),
    );
    await matchesApp('t8_history_offline');
  });

  golden('no orders yet today', (tester) async {
    await pumpOrders(tester, repository: FakeOrderHistoryRepository());
    expect(find.byType(HistoryTable), findsOneWidget);
    await matchesApp('t8_history_empty');
  });
}

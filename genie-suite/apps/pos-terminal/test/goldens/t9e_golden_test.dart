// A sent line, the table's order menu and Checkout for a table, drawn at the
// prototype's 1280×800 to compare with its screens: `b31`, `b35`, `b37`,
// `e21`, `e34` and `e35`; `t9e_*` are ours. Thu 10 Dec 2026, 2:31 pm; T3 as
// the prototype seeds it (`t3OrderJson`).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/widgets/pos_menu.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/tables/ui/sent_line_dialog.dart';

import '../helpers/floor_fixtures.dart';
import '../helpers/floor_screen.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';

/// A Spicy Chicken Combo as the prototype's ticket words it.
const _combo = {'Regular Fries': 1, 'Iced Lemon Tea': 1};

final TableLine _cheesecake = tableLine(t3LineId(11), 'DES-001');

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Finder _inTicket(Finder finder) =>
    find.descendant(of: find.byType(TicketPanel), matching: finder);

/// T3's order T1-0420, with [unsent] new lines, its ticket open.
Future<void> _t3(
  WidgetTester tester, {
  List<TableLine> unsent = const [],
  bool sent = true,
  bool burgerTakeaway = false,
  String note = '',
}) async {
  final catalog = floorCatalog();
  await pumpTable(
    tester,
    'T3',
    catalog: catalog,
    photos: true,
    orders: [
      t3OrderJson(
        catalog,
        unsent: unsent,
        sent: sent,
        burgerTakeaway: burgerTakeaway,
        number: 420,
        note: note,
      ),
    ],
  );
}

Future<void> _wedges(WidgetTester tester) async {
  await _t3(tester);
  await _tap(tester, _inTicket(find.text('Cheesy Potato Wedges')));
  expect(find.byType(SentLineDialog), findsOne);
}

Future<void> _menu(WidgetTester tester) async {
  await _tap(tester, find.bySemanticsLabel('More actions'));
  expect(find.byType(PosMenuCard), findsOne);
}

/// The Cash tab's keypad key or chip labelled [label].
Finder _cash(String label) =>
    find.descendant(of: find.byType(CashStage), matching: find.text(label));

Future<void> _payBill(WidgetTester tester) async {
  await _tap(tester, _inTicket(find.text('Pay bill')));
  expect(find.byType(CheckoutPage), findsOne);
}

void main() {
  golden('b31 a sent line', (tester) async {
    await _wedges(tester);
    await matchesApp('b31_sent_line_dialog');
  });

  golden('t9e a sent line turned to takeaway', (tester) async {
    await _wedges(tester);
    await tester.tap(
      find.descendant(
        of: find.byType(SentLineDialog),
        matching: find.text('Takeaway'),
      ),
    );
    await pumpUntil(
      tester,
      () => find
          .text('Kitchen told to pack 1× Cheesy Potato Wedges')
          .evaluate()
          .isNotEmpty,
    );
    await matchesApp('t9e_sent_line_takeaway');
  });

  golden('b35 voiding a sent line', (tester) async {
    await _wedges(tester);
    await tester.tap(find.text('Void item'));
    await pumpUntil(
      tester,
      () => find.byType(ManagerApprovalDialog).evaluate().isNotEmpty,
    );
    expect(find.byType(SentLineDialog), findsNothing);
    await matchesApp('b35_void_line_approval');
  });

  golden("b37 the table's order menu", (tester) async {
    await _t3(tester, unsent: [_cheesecake]);
    await _menu(tester);
    await matchesApp('b37_table_order_menu');
  });

  golden('t9e the order menu, nothing sent', (tester) async {
    await _t3(
      tester,
      sent: false,
      unsent: [
        tableLine(t3LineId(11), 'COM-002', options: _combo),
        tableLine(t3LineId(12), 'PAS-001'),
      ],
    );
    await _menu(tester);
    await matchesApp('t9e_order_menu_nothing_sent');
  });

  golden('t9e voiding the order', (tester) async {
    await _t3(tester);
    await _menu(tester);
    await tester.tap(find.text('Void order'));
    await pumpUntil(
      tester,
      () => find.byType(ManagerApprovalDialog).evaluate().isNotEmpty,
    );
    await matchesApp('t9e_void_order_approval');
  });

  golden('t9e the bill printed', (tester) async {
    await _t3(tester);
    await tester.tap(_inTicket(find.text('Print bill')));
    await pumpUntil(
      tester,
      () => find.text('Bill printed for Table T3').evaluate().isNotEmpty,
    );
    await matchesApp('t9e_bill_printed');
  });

  golden('e34 Checkout for a table', (tester) async {
    await _t3(tester, unsent: [_cheesecake]);
    await _payBill(tester);
    await matchesApp('e34_table_checkout');
  });

  golden('e35 a table paid in cash', (tester) async {
    await _t3(tester, unsent: [_cheesecake]);
    await _payBill(tester);
    await _tap(tester, _cash('Exact'));
    await tester.tap(find.text('Confirm cash payment'));
    await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
    await matchesApp('e35_table_paid');
  });

  golden('e21 Checkout with a line to go', (tester) async {
    await _t3(
      tester,
      burgerTakeaway: true,
      note: 'Nut allergy, use clean prep tongs',
      unsent: [
        tableLine(
          t3LineId(11),
          'COM-002',
          options: {..._combo, 'Truffle Mayo': 2},
          note: 'Sauce on the side, extra napkins',
        ),
        tableLine(t3LineId(12), 'BUR-001', options: {'Add Cheese Slice': 1}),
      ],
    );
    await _payBill(tester);
    for (final digit in ['1', '0', '0']) {
      await _tap(tester, _cash(digit).last);
    }
    await matchesApp('e21_table_checkout_takeaway_line');
  });
}

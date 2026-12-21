// Splitting a bill by item drawn at the prototype's 1280×800, to compare
// with its screens `e27`–`e31`; `t10d_*` are ours. T3's order (RM 191.34) at
// testNow (Thursday 10 December 2026, 2:31 pm).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/check_board.dart';
import 'package:pos_terminal/features/checkout/ui/check_items.dart';
import 'package:pos_terminal/features/checkout/ui/part_paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/share_checks_dialog.dart';

import '../helpers/floor_fixtures.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';
import '../helpers/split_orders.dart';

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

/// T3 in Checkout, By item open.
Future<void> _byItem(WidgetTester tester) async {
  final catalog = floorCatalog();
  await pumpTableCheckout(tester, t3SplitJson(catalog), catalog: catalog);
  await _tap(tester, find.text('Split bill'));
  await _tap(tester, find.text('By item'));
}

/// Ticks the bill's [rows], from 0.
Future<void> _tick(WidgetTester tester, List<int> rows) async {
  for (final row in rows) {
    await _tap(
      tester,
      find
          .descendant(
            of: find.byType(CheckItems),
            matching: find.byWidgetPredicate(
              (widget) =>
                  widget is Semantics && widget.properties.checked != null,
            ),
          )
          .at(row),
    );
  }
}

/// Ticks the [rows] and moves them to check [check], from 1.
Future<void> _move(WidgetTester tester, List<int> rows, int check) async {
  await _tick(tester, rows);
  await _tap(
    tester,
    find.bySemanticsLabel('Move ${rows.length} here, Check $check'),
  );
}

/// Split with T3's units in turn on two checks, check 1 to pay.
Future<void> _payInTurn(WidgetTester tester) async {
  await _byItem(tester);
  await _move(tester, [0, 2, 4, 6], 1);
  await _move(tester, [0, 1, 2], 2);
  await tester.tap(find.textContaining('Continue to pay'));
  await pumpUntil(
    tester,
    () => find.text('Change split').evaluate().isNotEmpty,
  );
}

Finder _inCash(String text) =>
    find.descendant(of: find.byType(CashStage), matching: find.text(text));

void main() {
  golden('e28 the first item ticked', (tester) async {
    await _byItem(tester);
    await _tick(tester, [0]);
    await matchesApp('e28_split_items');
  });

  golden('e27 discard these checks?', (tester) async {
    await _byItem(tester);
    await _move(tester, [0], 1);
    await _tap(tester, find.text('Back to full bill'));
    await matchesApp('e27_discard_checks');
  });

  golden('e29 paying check 1', (tester) async {
    await _payInTurn(tester);
    await matchesApp('e29_paying_check_1');
  });

  golden('e30 check 1 by cash, short', (tester) async {
    await _payInTurn(tester);
    for (final key in ['5', '0']) {
      await _tap(
        tester,
        find.descendant(of: find.byType(CashKeypad), matching: find.text(key)),
      );
    }
    await matchesApp('e30_check_1_cash_short');
  });

  golden('e31 check 1 paid', (tester) async {
    await _payInTurn(tester);
    // The reference's toast has gone.
    await tester.pumpAndSettle(const Duration(seconds: 3));
    await _tap(tester, _inCash('RM 100'));
    await tester.tap(find.text('Confirm cash payment'));
    await pumpUntil(
      tester,
      () => find.byType(PartPaidCard).evaluate().isNotEmpty,
    );
    await matchesApp('e31_check_1_paid');
  });

  golden('t10d sharing an item between checks', (tester) async {
    await _byItem(tester);
    await _move(tester, [0], 1);
    await _tap(tester, find.text('Add check'));
    await _tick(tester, [2]);
    await _tap(tester, find.text('Share between checks'));
    await matchesApp('t10d_share_dialog');
  });

  golden('t10d four checks, one item shared', (tester) async {
    await _byItem(tester);
    await _tap(tester, find.text('Add check'));
    await _tap(tester, find.text('Add check'));
    // Back to the first check, the fourth past the edge.
    await tester.drag(find.byType(CheckBoard), const Offset(400, 0));
    await tester.pumpAndSettle();
    await _move(tester, [0, 3], 1);
    await _tick(tester, [0]);
    await _tap(tester, find.text('Share between checks'));
    await _tap(
      tester,
      find.descendant(
        of: find.byType(ShareChecksDialog),
        matching: find.text('Share'),
      ),
    );
    await matchesApp('t10d_four_checks');
  });
}

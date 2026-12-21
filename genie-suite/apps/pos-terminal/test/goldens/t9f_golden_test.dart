// Move and merge on the floor, drawn at the prototype's 1280×800, to compare
// with its screens b03–b11; `t9f_*` is ours. Thu 10 Dec 2026, 2:31 pm; b01's
// seven seated tables (the shared floor fixture, `floor_fixtures.dart`).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';

import '../helpers/floor_screen.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';

void main() {
  golden('b03 Move table: pick a seated table', (tester) async {
    await pumpFloor(tester);
    await _start(tester, 'Move table');
    await matchesApp('b03_move_pick_first');
  });

  golden('b04 Move table: T3 picked, pick a free table', (tester) async {
    await pumpFloor(tester);
    await _start(tester, 'Move table', ['T3']);
    await matchesApp('b04_move_pick_second');
  });

  golden('b05 Move table: ready, T3 to T5', (tester) async {
    await pumpFloor(tester);
    await _start(tester, 'Move table', ['T3', 'T5']);
    await matchesApp('b05_move_ready');
  });

  golden('b06 T3 moved to T5', (tester) async {
    await pumpFloor(tester);
    await _start(tester, 'Move table', ['T3', 'T5']);
    await _confirm(tester, 'Move T3 to T5', 'T5, seated, RM 131.52, 56m');
    await matchesApp('b06_move_done');
  });

  golden("b07 Move table from T3's ticket", (tester) async {
    final container = await pumpFloor(tester);
    await openTable(tester, container, 'T3');
    await tester.tap(find.bySemanticsLabel('More actions'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Move table'));
    await tester.pumpAndSettle();
    await matchesApp('b07_move_from_ticket');
  });

  golden('b08 Merge tables: pick the first', (tester) async {
    await pumpFloor(tester);
    await _start(tester, 'Merge');
    await matchesApp('b08_merge_pick_first');
  });

  golden('b09 Merge tables: T3 picked, pick the second', (tester) async {
    await pumpFloor(tester);
    await _start(tester, 'Merge', ['T3']);
    await matchesApp('b09_merge_pick_second');
  });

  golden('b10 Merge tables: ready, T3 and T8', (tester) async {
    await pumpFloor(tester);
    await _start(tester, 'Merge', ['T3', 'T8']);
    await matchesApp('b10_merge_ready');
  });

  golden('b11 T3 merged into T8', (tester) async {
    await pumpFloor(tester);
    await _start(tester, 'Merge', ['T3', 'T8']);
    await _confirm(tester, 'Merge T3 and T8', 'T8, seated, RM 175.37, 56m');
    await matchesApp('b11_merge_done');
  });

  golden('t9f a bill discount on both tables: not merged', (tester) async {
    final container = await pumpFloor(tester);
    await discountBills(tester, container);
    await _start(tester, 'Merge', ['T3', 'T8']);
    await _confirm(tester, 'Merge T3 and T8', 'Merge');
    await matchesApp('t9f_merge_discount_refused');
  });
}

/// Starts [mode] from the floor's header and taps [tables].
Future<void> _start(
  WidgetTester tester,
  String mode, [
  List<String> tables = const [],
]) async {
  await tester.tap(find.widgetWithText(PosButton, mode));
  await tester.pumpAndSettle();
  for (final name in tables) {
    await tester.tap(find.bySemanticsLabel(RegExp('^$name, ')));
    await tester.pumpAndSettle();
  }
}

/// Taps Confirm, labelled [label], and waits until [shown] (a semantics
/// label) is on the floor and the toast has come in.
Future<void> _confirm(WidgetTester tester, String label, String shown) async {
  await tester.tap(find.widgetWithText(PosButton, label));
  await pumpUntil(
    tester,
    () => find.bySemanticsLabel(shown).evaluate().isNotEmpty,
  );
  expect(find.bySemanticsLabel(shown), findsOne);
}

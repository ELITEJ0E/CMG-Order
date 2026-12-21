// The floor plan editor, drawn at the prototype's 1280×800, to compare with
// its screens b12–b15, b25 and b26; `t9g_*` is ours. Thu 10 Dec 2026, 2:31
// pm; seven tables seated, so locked (`floor_editor_screen.dart`).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';

import '../helpers/floor_editor_screen.dart';
import '../helpers/floor_screen.dart';
import '../helpers/goldens.dart';

void main() {
  golden('b12 Edit floor plan', (tester) async {
    await pumpFloorEditor(tester);
    await matchesApp('b12_edit_floor_plan');
  });

  golden('b13 T5 selected', (tester) async {
    await pumpFloorEditor(tester);
    await _tap(tester, tileFinder('T5'));
    await matchesApp('b13_edit_t5_selected');
  });

  golden('b14 a table added with the Circle stamp', (tester) async {
    await pumpFloorEditor(tester);
    await _tap(tester, stampFinder('Circle'));
    expect(find.text('T13 added'), findsOne);
    await matchesApp('b14_edit_table_added');
  });

  golden('b15 the Long T10 turned', (tester) async {
    await pumpFloorEditor(tester);
    await _tap(tester, tileFinder('T10'));
    await _tap(tester, find.bySemanticsLabel('Rotate 90 degrees'));
    await matchesApp('b15_edit_long_turned');
  });

  golden('b25 T5, T10 and T11 picked with a box', (tester) async {
    await pumpFloorEditor(tester);
    final box = await dragTo(
      tester,
      onScreen(tester, const Offset(650, 30)),
      onScreen(tester, const Offset(900, 340)),
    );
    await box.up();
    await tester.pumpAndSettle();
    await matchesApp('b25_edit_three_picked');
  });

  golden('b26 the Hand tool', (tester) async {
    await pumpFloorEditor(tester);
    await _tap(tester, find.text('Hand'));
    await matchesApp('b26_edit_hand_tool');
  });

  golden('t9g the approval', (tester) async {
    await pumpFloor(tester);
    await _tap(tester, find.bySemanticsLabel('Table options'));
    await _tap(tester, find.text('Edit floor plan'));
    expect(find.text('Approve floor plan edit'), findsOne);
    await matchesApp('t9g_edit_approval');
  });

  golden('t9g T5 held in line under T11', (tester) async {
    await pumpFloorEditor(tester);
    await _hold(tester, 'T5', const Offset(0, 336));
    await matchesApp('t9g_drag_aligned');
  });

  golden('t9g T5 held over T4', (tester) async {
    await pumpFloorEditor(tester);
    await _hold(tester, 'T5', const Offset(-168, 0));
    await matchesApp('t9g_drag_overlap');
  });

  golden('t9g the Long stamp held over the floor', (tester) async {
    await pumpFloorEditor(tester);
    await dragTo(
      tester,
      tester.getCenter(stampFinder('Long')),
      onScreen(tester, const Offset(360 + 88, 408 + 52)),
    );
    await tester.pumpAndSettle();
    await matchesApp('t9g_stamp_ghost');
  });

  golden('t9g an occupied table tapped', (tester) async {
    await pumpFloorEditor(tester);
    await _tap(tester, tileFinder('T3'));
    expect(find.text('T3 is occupied. Edit it once it is free'), findsOne);
    await matchesApp('t9g_locked_toast');
  });

  golden('t9g T5 deleted', (tester) async {
    await pumpFloorEditor(tester);
    await _tap(tester, tileFinder('T5'));
    await _tap(tester, find.text('Delete'));
    expect(find.text('T5 deleted'), findsOne);
    await matchesApp('t9g_deleted_toast');
  });
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

/// Drags the table [name] by [by] on the board and keeps hold of it.
Future<void> _hold(WidgetTester tester, String name, Offset by) async {
  final from = tester.getCenter(tileFinder(name));
  await dragTo(tester, from, from + by * editorView(tester).zoom);
  await tester.pumpAndSettle();
}

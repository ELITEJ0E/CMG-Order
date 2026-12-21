import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show Rect, TextField;
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/ui/editor_table_tile.dart';
import 'package:pos_terminal/features/tables/ui/floor_edit_bar.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_page.dart';
import 'package:pos_terminal/features/tables/ui/floor_studio_panel.dart';
import 'package:pos_terminal/features/tables/ui/floor_viewport.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_editor_screen.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

/// The floor plan editor (slice T9g) on b12's Main Hall: T1, T2, T5, T10
/// and T11 free, the rest seated.
void main() {
  String location(ProviderContainer container) =>
      container.read(routerProvider).state.uri.path;

  Finder inPanel(String text) => find.descendant(
    of: find.byType(FloorStudioPanel),
    matching: find.text(text),
  );

  Finder onTile(String name, String text) =>
      find.descendant(of: tileFinder(name), matching: find.text(text));

  Future<void> tap(WidgetTester tester, Finder finder) async {
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }

  DraftTable tableNamed(ProviderContainer container, String name) =>
      draftOf(container).tables.singleWhere((table) => table.name == name);

  /// Drags the table [name] by [by] on the board and lets go.
  Future<void> dragTable(WidgetTester tester, String name, Offset by) async {
    final from = tester.getCenter(tileFinder(name));
    final gesture = await dragTo(
      tester,
      from,
      from + by * editorView(tester).zoom,
    );
    await gesture.up();
    await tester.pumpAndSettle();
  }

  bool undoOn(WidgetTester tester) =>
      tester.widget<FloorEditBar>(find.byType(FloorEditBar)).canUndo;

  group('entering', () {
    Future<void> tapEdit(WidgetTester tester) async {
      await tap(tester, find.bySemanticsLabel('Table options'));
      await tap(tester, find.text('Edit floor plan'));
    }

    testWidgets('a manager approves, then the editor takes the screen', (
      tester,
    ) async {
      final container = await pumpFloor(tester);
      await tapEdit(tester);
      expect(find.text('Table display'), findsNothing);
      await enterPin(tester, faizalPin);
      await tap(tester, find.text('Approve floor plan edit'));
      expect(location(container), '/tables/edit');
      expect(find.byType(TopBar), findsNothing);
      expect(find.text('Main Hall'), findsOne);
      expect(find.text('No table selected'), findsOne);
      expect(undoOn(tester), isFalse);
      // The save will name who approved.
      expect(
        tester.widget<FloorEditorPage>(find.byType(FloorEditorPage)).start,
        editorStart(floorCatalog().areas.first.id),
      );
    });

    testWidgets('opens on the area the floor shows', (tester) async {
      await pumpFloor(tester);
      await tap(tester, find.text('Outdoor'));
      await tapEdit(tester);
      await enterPin(tester, faizalPin);
      await tap(tester, find.text('Approve floor plan edit'));
      expect(tileFinder('O1'), findsOne);
      expect(tileFinder('T1'), findsNothing);
    });

    testWidgets('cancelled, the floor stays', (tester) async {
      final container = await pumpFloor(tester);
      await tapEdit(tester);
      await tap(tester, find.text('Cancel'));
      expect(location(container), '/tables');
      expect(find.text('Manager approval'), findsNothing);
    });

    for (final (name, connection, overrides, said) in [
      (
        'offline',
        ConnectionOffline(since: testNow),
        const <Override>[],
        'Editing the floor plan needs a connection.',
      ),
      (
        'in training',
        null,
        [trainingModeProvider.overrideWithBuild((ref, _) => true)],
        'End training first.',
      ),
    ]) {
      testWidgets('$name it only says why', (tester) async {
        final container = await pumpFloor(
          tester,
          connection: connection,
          overrides: overrides,
        );
        await tapEdit(tester);
        // In the menu, and the toast.
        expect(find.text(said), findsNWidgets(2));
        expect(find.text('Manager approval'), findsNothing);
        expect(location(container), '/tables');
      });
    }

    testWidgets('without an approval (a restored route) it is the floor', (
      tester,
    ) async {
      final container = await pumpFloor(tester);
      container.read(routerProvider).go('/tables/edit');
      await tester.pumpAndSettle();
      expect(location(container), '/tables');
      expect(find.byType(FloorEditorPage), findsNothing);
      expect(tester.takeException(), isNull);
    });
  });

  group('leaving', () {
    for (final (name, leave) in [
      ('Discard', (WidgetTester tester) => tester.tap(find.text('Discard'))),
      (
        "Android's back",
        (WidgetTester tester) => tester.binding.handlePopRoute(),
      ),
    ]) {
      testWidgets('$name drops the draft', (tester) async {
        final container = await pumpFloorEditor(tester);
        final before = tableNamed(container, 'T5').rect;
        await dragTable(tester, 'T5', const Offset(0, 336));
        expect(tableNamed(container, 'T5').rect, isNot(before));
        await leave(tester);
        await tester.pumpAndSettle();
        expect(location(container), '/tables');
        expect(find.byType(TopBar), findsOne);

        openEditor(container, areaId: floorCatalog().areas.first.id);
        await tester.pumpAndSettle();
        expect(tableNamed(container, 'T5').rect, before);
        expect(undoOn(tester), isFalse);
      });
    }
  });

  group('one table', () {
    testWidgets('a tap shows it in the panel, × lets go', (tester) async {
      await pumpFloorEditor(tester);
      await tap(tester, tileFinder('T5'));
      expect(inPanel('Selected table'), findsOne);
      expect(inPanel('T5'), findsNWidgets(2)); // the tag and the field
      expect(inPanel('4'), findsOne);
      await tap(tester, find.bySemanticsLabel('Done with this table'));
      expect(find.text('No table selected'), findsOne);
      await tap(tester, tileFinder('T5'));
      // A tap on the clear floor too.
      await tap(tester, find.byType(FloorViewport));
      expect(find.text('No table selected'), findsOne);
    });

    testWidgets('seats, and Undo', (tester) async {
      await pumpFloorEditor(tester);
      await tap(tester, tileFinder('T5'));
      await tap(tester, find.bySemanticsLabel('One more seat'));
      expect(onTile('T5', '5 seats'), findsOne);
      expect(undoOn(tester), isTrue);
      await tap(tester, find.text('Undo'));
      expect(onTile('T5', '4 seats'), findsOne);
      expect(undoOn(tester), isFalse);
    });

    testWidgets('rename: Enter or leaving the field', (tester) async {
      await pumpFloorEditor(tester);
      await tap(tester, tileFinder('T5'));
      await tester.enterText(find.byType(TextField), 'T55');
      await tester.testTextInput.receiveAction(TextInputAction.done);
      await tester.pumpAndSettle();
      expect(onTile('T55', 'T55'), findsOne);
      expect(inPanel('T55'), findsNWidgets(2));

      await tester.enterText(find.byType(TextField), 'VIP');
      await tester.pump();
      await tap(tester, find.text('Shape'));
      expect(tileFinder('VIP'), findsOne);
    });

    testWidgets('a name typed is kept when another table is tapped', (
      tester,
    ) async {
      final container = await pumpFloorEditor(tester);
      await tap(tester, tileFinder('T5'));
      await tester.enterText(find.byType(TextField), 'VIP');
      await tester.pump();
      await tap(tester, tileFinder('T1'));
      expect(tileFinder('VIP'), findsOne);
      expect(tileFinder('T1'), findsOne);
      expect(draftOf(container).one!.name, 'T1');
      expect(inPanel('T1'), findsNWidgets(2));
    });

    testWidgets('a name it may not have comes back', (tester) async {
      await pumpFloorEditor(tester);
      await tap(tester, tileFinder('T5'));
      for (final (typed, said) in [
        ('t1', 't1 is already a table name'),
        ('T-5', 'A table name is 1 to 4 letters or numbers'),
      ]) {
        await tester.enterText(find.byType(TextField), typed);
        await tester.testTextInput.receiveAction(TextInputAction.done);
        await tester.pumpAndSettle();
        expect(find.text(said), findsOne);
        expect(inPanel('T5'), findsNWidgets(2));
      }
      // Five characters can't be typed.
      await tester.enterText(find.byType(TextField), 'T5555');
      expect(inPanel('T5555'), findsNothing);
      expect(undoOn(tester), isFalse);
    });

    testWidgets('shape and turn', (tester) async {
      final container = await pumpFloorEditor(tester);
      await tap(tester, tileFinder('T5'));
      final turn = find.bySemanticsLabel('Rotate 90 degrees');
      await tap(tester, turn);
      expect(undoOn(tester), isFalse);
      await tap(tester, inPanel('Square'));
      expect(tableNamed(container, 'T5').shape, api.TableShapeValue.square);

      await tap(tester, tileFinder('T10'));
      await tap(tester, turn);
      expect(
        tableNamed(container, 'T10').rect,
        const Rect.fromLTWH(888, 24, 104, 176),
      );
    });

    testWidgets('duplicate, delete and its Undo', (tester) async {
      final container = await pumpFloorEditor(tester);
      await tap(tester, tileFinder('T5'));
      await tap(tester, find.text('Duplicate'));
      expect(find.text('T5 duplicated as T13'), findsOne);
      expect(draftOf(container).one!.name, 'T13');
      // The copy is brought clear of the panel.
      expect(
        tester.getRect(tileFinder('T13')).right,
        lessThan(tester.getRect(find.byType(FloorStudioPanel)).left),
      );

      await tap(tester, tileFinder('T5'));
      await tap(tester, find.text('Delete'));
      expect(find.text('T5 deleted'), findsOne);
      expect(tileFinder('T5'), findsNothing);
      await tap(tester, find.text('Undo').last);
      expect(tileFinder('T5'), findsOne);
      expect(tileFinder('T13'), findsOne);
    });

    testWidgets('an occupied table says so and stays', (tester) async {
      final container = await pumpFloorEditor(tester);
      await tap(tester, tileFinder('T3'));
      expect(find.text('T3 is occupied. Edit it once it is free'), findsOne);
      expect(find.text('No table selected'), findsOne);
      final before = tableNamed(container, 'T3').rect;
      await dragTable(tester, 'T3', const Offset(0, 480));
      expect(tableNamed(container, 'T3').rect, before);
    });

    testWidgets('seated while picked, it is let go and locked', (tester) async {
      final container = await pumpFloorEditor(tester, seated: ['T3']);
      await tap(tester, tileFinder('T5'));
      await storeServerOrders(container.read(appDatabaseProvider), [
        seatedOrderJson('T5', 7),
      ]);
      await tester.pumpAndSettle();
      expect(onTile('T5', 'Occupied'), findsOne);
      expect(find.text('No table selected'), findsOne);
    });
  });

  group('dragging', () {
    testWidgets('a table lands on the grid', (tester) async {
      final container = await pumpFloorEditor(tester);
      final before = tableNamed(container, 'T5').rect;
      await dragTable(tester, 'T5', const Offset(7, 331));
      final after = tableNamed(container, 'T5').rect;
      expect(after, before.shift(const Offset(0, 336)));
      expect(draftOf(container).one!.name, 'T5');
    });

    testWidgets('over another it goes back, with the toast', (tester) async {
      final container = await pumpFloorEditor(tester);
      final before = tableNamed(container, 'T5').rect;
      final centre = tester.getCenter(tileFinder('T5'));
      await dragTable(tester, 'T5', const Offset(-168, 0));
      expect(find.text('T5 would overlap another table'), findsOne);
      expect(tableNamed(container, 'T5').rect, before);
      expect(tester.getCenter(tileFinder('T5')), centre);
      expect(undoOn(tester), isFalse);
    });

    testWidgets('a second finger takes it back and pinches', (tester) async {
      final container = await pumpFloorEditor(tester);
      final before = tableNamed(container, 'T5').rect;
      final zoom = editorView(tester).zoom;
      final from = tester.getCenter(tileFinder('T5'));
      // Over a clear spot, where one finger lifted would leave it.
      final at = from + const Offset(0, 336) * zoom;
      final first = await dragTo(tester, from, at);
      expect(tester.getCenter(tileFinder('T5')).dy, closeTo(at.dy, 12));
      final second = await tester.startGesture(at + const Offset(60, 0));
      for (var i = 0; i < 10; i++) {
        await second.moveBy(const Offset(12, 0));
        await tester.pump(const Duration(milliseconds: 16));
      }
      await second.up();
      await first.up();
      await tester.pumpAndSettle();
      expect(tableNamed(container, 'T5').rect, before);
      expect(undoOn(tester), isFalse);
      expect(editorView(tester).zoom, greaterThan(zoom));
    });
  });

  group('stamps', () {
    testWidgets('a tap adds near the middle and picks it', (tester) async {
      final container = await pumpFloorEditor(tester);
      await tap(tester, stampFinder('Circle'));
      final added = draftOf(container).one!;
      expect((added.name, added.seats), ('T13', 4));
      expect(added.rect.topLeft, const Offset(312, 384));
      expect(find.text('T13 added'), findsOne);
      expect(inPanel('Selected table'), findsOne);
    });

    testWidgets('a drag drops it there', (tester) async {
      final container = await pumpFloorEditor(tester);
      final drag = await dragTo(
        tester,
        tester.getCenter(stampFinder('Long')),
        onScreen(tester, const Offset(360 + 88 + 5, 408 + 52 - 4)),
      );
      expect(find.byType(StampGhost), findsOne);
      await drag.up();
      await tester.pumpAndSettle();
      expect(find.byType(StampGhost), findsNothing);
      expect(
        tableNamed(container, 'T13').rect,
        const Rect.fromLTWH(360, 408, 176, 104),
      );
    });

    testWidgets('onto a table it only says why', (tester) async {
      final container = await pumpFloorEditor(tester);
      final count = draftOf(container).tables.length;
      final drag = await dragTo(
        tester,
        tester.getCenter(stampFinder('Long')),
        tester.getCenter(tileFinder('T5')),
      );
      await drag.up();
      await tester.pumpAndSettle();
      expect(
        find.text("Tables can't overlap. Drop it on a clear spot"),
        findsOne,
      );
      expect(draftOf(container).tables, hasLength(count));
    });

    testWidgets('let go over the panel, nothing', (tester) async {
      final container = await pumpFloorEditor(tester);
      final count = draftOf(container).tables.length;
      final from = tester.getCenter(stampFinder('Square'));
      final drag = await dragTo(tester, from, from + const Offset(40, 300));
      await drag.up();
      await tester.pumpAndSettle();
      expect(draftOf(container).tables, hasLength(count));
      expect(find.byType(StampGhost), findsNothing);
    });
  });

  group('several', () {
    Future<void> boxThree(WidgetTester tester) async {
      final box = await dragTo(
        tester,
        onScreen(tester, const Offset(650, 30)),
        onScreen(tester, const Offset(900, 340)),
      );
      await box.up();
      await tester.pumpAndSettle();
    }

    testWidgets('a box picks them, one drag moves them all', (tester) async {
      final container = await pumpFloorEditor(tester);
      await boxThree(tester);
      expect(inPanel('Selected tables'), findsOne);
      expect(inPanel('3'), findsOne);
      expect(inPanel('T5, T10, T11'), findsOne);

      final before = {
        for (final name in ['T5', 'T10', 'T11'])
          name: tableNamed(container, name).rect,
      };
      await dragTable(tester, 'T11', const Offset(0, 480));
      for (final MapEntry(:key, :value) in before.entries) {
        expect(
          tableNamed(container, key).rect,
          value.shift(const Offset(0, 480)),
          reason: key,
        );
      }
      expect(inPanel('Selected tables'), findsOne);
    });

    testWidgets('duplicate, delete and Undo', (tester) async {
      final container = await pumpFloorEditor(tester);
      final count = draftOf(container).tables.length;
      await boxThree(tester);
      await tap(tester, find.text('Duplicate'));
      expect(find.text('3 tables duplicated'), findsOne);
      expect(draftOf(container).tables, hasLength(count + 3));
      await tap(tester, find.text('Delete'));
      expect(find.text('3 tables deleted'), findsOne);
      expect(draftOf(container).tables, hasLength(count));
      await tap(tester, find.text('Undo').first);
      await tap(tester, find.text('Undo').first);
      expect(draftOf(container).tables, hasLength(count));
      expect(inPanel('T5, T10, T11'), findsOne);
      expect(undoOn(tester), isFalse);
    });
  });

  testWidgets('the Hand tool pans; a tap still picks', (tester) async {
    final container = await pumpFloorEditor(tester);
    await tap(tester, find.text('Hand'));
    expect(find.text('Tap a table to edit it.'), findsOne);
    final before = tableNamed(container, 'T5').rect;
    final at = tester.getCenter(tileFinder('T5'));
    final view = editorView(tester);
    final drag = await dragTo(tester, at, at + const Offset(0, -80));
    expect(editorView(tester).y, lessThan(view.y));
    await drag.up();
    await tester.pumpAndSettle();
    expect(tableNamed(container, 'T5').rect, before);
    expect(find.text('No table selected'), findsOne);
    await tap(tester, tileFinder('T5'));
    expect(inPanel('Selected table'), findsOne);
  });

  testWidgets("the bar's tabs switch area", (tester) async {
    await pumpFloorEditor(tester);
    await tap(tester, find.text('Outdoor'));
    for (final name in ['O1', 'O2', 'O3', 'O4']) {
      expect(tileFinder(name), findsOne);
    }
    expect(tileFinder('T1'), findsNothing);
    expect(
      find.text('${editorView(tester).percent}%'),
      findsOne,
      reason: 'the zoom pill follows the new view',
    );
  });

  testWidgets('a floor whose Fit is the far view opens with names only', (
    tester,
  ) async {
    await pumpFloorEditor(
      tester,
      seated: const [],
      catalog: hungryHouseCatalog(
        change: (json) {
          final areas = json['areas']! as List<Object?>;
          final area = areas.first! as Map<String, Object?>;
          final tables = area['tables']! as List<Object?>;
          (tables.first! as Map<String, Object?>)
            ..['x'] = 24
            ..['y'] = 24;
          (tables.last! as Map<String, Object?>)
            ..['x'] = 1392
            ..['y'] = 960;
        },
      ),
    );
    expect(tester.takeException(), isNull);
    expect(editorView(tester).far, isTrue);
    expect(find.text('2 seats'), findsNothing);
    expect(find.text('${editorView(tester).percent}%'), findsOne);
  });
}

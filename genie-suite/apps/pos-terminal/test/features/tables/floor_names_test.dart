import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/table_display.dart';
import 'package:pos_terminal/features/tables/ui/editor_table_tile.dart';
import 'package:pos_terminal/features/tables/ui/floor_area_switch.dart';
import 'package:pos_terminal/features/tables/ui/floor_tile.dart';
import 'package:pos_terminal/features/tables/ui/floor_viewport.dart';

import '../../helpers/floor_editor_screen.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';

/// What the floor does with words longer than the prototype's: table and
/// area names as Back Office takes them (20 and 50 characters), and Malay
/// and Chinese.
void main() {
  // Every shape, free and seated; 20 characters, the most there are.
  const names = {
    'T1': 'Terrace 12',
    'T2': 'Patio 1',
    'T3': 'Private Room Table 3',
    'T6': 'Terrace 14',
    'T5': 'Riverside Garden 105',
    'T10': 'Wine Cellar Table 10',
    'T11': 'Roof Terrace Left 11',
    'T12': 'Function Hall Top 12',
  };

  /// The text [name] as drawn: where on the screen, and its size there.
  ({Rect rect, double fontSize, bool cut}) drawn(
    WidgetTester tester,
    String name,
  ) {
    final finder = find.text(name);
    final rect = tester.getRect(finder);
    final paragraph = tester.renderObject<RenderBox>(
      find.descendant(of: finder, matching: find.byType(RichText)),
    );
    final text = tester.widget<RichText>(
      find.descendant(of: finder, matching: find.byType(RichText)),
    );
    final painter = TextPainter(
      text: text.text,
      textDirection: TextDirection.ltr,
      maxLines: 1,
    )..layout();
    final full = painter.width;
    painter.dispose();
    return (
      rect: rect,
      fontSize: text.text.style!.fontSize! * rect.width / paragraph.size.width,
      cut: full > paragraph.size.width + .5,
    );
  }

  void expectInside(WidgetTester tester, Type tile, {required double least}) {
    for (final name in names.values) {
      final text = drawn(tester, name);
      final box = tester.getRect(
        find.ancestor(of: find.text(name), matching: find.byType(tile)),
      );
      expect(text.rect.left, greaterThan(box.left + 1), reason: name);
      expect(text.rect.right, lessThan(box.right - 1), reason: name);
      expect(text.fontSize, greaterThanOrEqualTo(least - .01), reason: name);
      if (name.length <= 10) expect(text.cut, isFalse, reason: name);
    }
  }

  group("a table's name", () {
    testWidgets('stays in its tile on the floor, 12 or more', (tester) async {
      await pumpFloor(tester, catalog: renamedFloor(names));
      final zoom = tester
          .widget<FloorViewport>(find.byType(FloorViewport))
          .controller
          .view
          .zoom;
      expectInside(tester, FloorTile, least: 12 * zoom);
      // One that fits is as large as ever.
      expect(drawn(tester, 'T7').fontSize, closeTo(28 * zoom, .01));
    });

    testWidgets('stays in its tile in the far view, 9 or more', (tester) async {
      await pumpFloor(tester, catalog: renamedFloor(names));
      final controller = tester
          .widget<FloorViewport>(find.byType(FloorViewport))
          .controller;
      while (!controller.view.far) {
        controller.step(-1);
        await tester.pumpAndSettle();
      }
      expect(find.text('RM 43.84'), findsNothing);
      expectInside(tester, FloorTile, least: 9);
      expect(drawn(tester, 'T7').fontSize, closeTo(13, .01));
    });

    testWidgets("stays in the editor's tile", (tester) async {
      await pumpFloorEditor(tester, catalog: renamedFloor(names));
      expectInside(
        tester,
        EditorTableTile,
        least: 12 * editorView(tester).zoom,
      );
      final controller = tester
          .widget<FloorViewport>(find.byType(FloorViewport))
          .controller;
      while (!controller.view.far) {
        controller.step(-1);
        await tester.pumpAndSettle();
      }
      expectInside(tester, EditorTableTile, least: 9);
    });
  });

  testWidgets('a very large amount is scaled down into its tile', (
    tester,
  ) async {
    final order = openTableOrderJson(
      id: '0193b000-0000-7000-8000-000000000499',
      tableName: 'T1',
      seatedAt: DateTime(2026, 12, 10, 14),
      lines: [tableLine('0193b000-0000-7000-8000-000000000498', 'BUR-001')],
    );
    await pumpFloorOrders(tester, [
      {
        ...order,
        'bill': {...order['bill']! as Map<String, Object?>, 'total': 123456789},
      },
    ]);
    const amount = 'RM 1,234,567.89';
    final text = drawn(tester, amount);
    final box = tester.getRect(
      find.ancestor(of: find.text(amount), matching: find.byType(FloorTile)),
    );
    expect(text.rect.left, greaterThan(box.left + 4));
    expect(text.rect.right, lessThan(box.right - 4));
    expect(text.rect.height, lessThan(20));
    expect(text.cut, isFalse);
  });

  group("a tile's label", () {
    const t8 = {
      'default': (
        [TableDisplay.amount, TableDisplay.diningTime],
        'T8, seated, RM 43.84, 33m',
      ),
      'guests last': (
        [TableDisplay.diningTime, TableDisplay.guests],
        'T8, seated, 33m, 2 guests of 4 seats',
      ),
      'guests only': ([TableDisplay.guests], 'T8, seated, 2 guests of 4 seats'),
      'amount only': ([TableDisplay.amount], 'T8, seated, RM 43.84'),
    };
    for (final MapEntry(key: what, value: (shown, label)) in t8.entries) {
      testWidgets('says what the tile shows: $what', (tester) async {
        final container = await pumpFloor(tester);
        final display = container.read(tableDisplayProvider.notifier);
        for (final each in TableDisplay.values) {
          final on = container.read(tableDisplayProvider).shows(each);
          if (shown.contains(each) && !on) await display.toggle(each);
        }
        for (final each in TableDisplay.values) {
          final on = container.read(tableDisplayProvider).shows(each);
          if (!shown.contains(each) && on) await display.toggle(each);
        }
        await tester.pumpAndSettle();
        expect(container.read(tableDisplayProvider).shown, shown);
        expect(find.bySemanticsLabel(label), findsOne);
        expect(find.bySemanticsLabel('T1, free, 2 seats'), findsOne);
      });
    }

    testWidgets('a printed bill, in Chinese', (tester) async {
      final container = await pumpFloor(tester, language: AppLanguage.zh);
      expect(find.bySemanticsLabel(RegExp('^T6，已打印账单，RM')), findsOne);
      await container
          .read(tableDisplayProvider.notifier)
          .toggle(TableDisplay.guests);
      await tester.pumpAndSettle();
      expect(
        find.bySemanticsLabel(RegExp(r'^T6，已打印账单，.+，\d+ 位客人，共 2 座$')),
        findsOne,
      );
    });
  });

  for (final language in AppLanguage.values) {
    testWidgets('the floor and its editor lay out in ${language.name}', (
      tester,
    ) async {
      final seats = switch (language) {
        AppLanguage.en => '2 seats',
        AppLanguage.ms => '2 tempat duduk',
        AppLanguage.zh => '2 座',
      };
      void expectOneLine(Type tile) {
        final line = tester.getRect(
          find
              .descendant(of: find.byType(tile), matching: find.text(seats))
              .first,
        );
        final box = tester.getRect(
          find
              .ancestor(of: find.text(seats).first, matching: find.byType(tile))
              .first,
        );
        final zoom = tester
            .widget<FloorViewport>(find.byType(FloorViewport))
            .controller
            .view
            .zoom;
        expect(line.height, lessThanOrEqualTo(20 * zoom + .01));
        expect(line.left, greaterThan(box.left + 1));
        expect(line.right, lessThan(box.right - 1));
      }

      final container = await pumpFloor(tester, language: language);
      expect(tester.takeException(), isNull);
      expectOneLine(FloorTile);
      openEditor(container, areaId: floorCatalog().areas.first.id);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expectOneLine(EditorTableTile);
    });
  }

  group('the area switch', () {
    const long = {
      'Main Hall': 'The Grand Riverside Banquet Hall, on Ground Floor', // 49
      'Outdoor': 'The Covered Terrace beside the Old Garden Gate Wes', // 50
      'Private Room':
          'The Private Dining Rooms on the Second Floor, East', // 50
    };

    for (final language in AppLanguage.values) {
      testWidgets('long names scroll, clear of the zoom pill '
          '(${language.name})', (tester) async {
        final catalog = renamedFloor(long);
        final container = await pumpFloor(
          tester,
          catalog: catalog,
          language: language,
        );
        expect(tester.takeException(), isNull);
        Rect box() => tester.getRect(find.byType(FloorAreaSwitch));
        expect(
          box().left,
          greaterThanOrEqualTo(
            tester.getRect(find.byType(FloorZoomPill)).right + 8,
          ),
        );
        expect(box().center.dx, closeTo(640, .5));

        // Dragged to the last, which then is on.
        final last = find.text(long['Private Room']!);
        expect(tester.getRect(last).right, greaterThan(box().right));
        await tester.drag(find.byType(FloorAreaSwitch), const Offset(-900, 0));
        await tester.pumpAndSettle();
        await tester.tap(last);
        await tester.pumpAndSettle();
        expect(container.read(floorAreaProvider), catalog.areas.last.id);
        expect(tester.getRect(last).right, lessThan(box().right));
      });
    }

    testWidgets('the area shown is in view', (tester) async {
      final catalog = renamedFloor(long);
      final container = await pumpFloor(tester, catalog: catalog);
      container.read(floorAreaProvider.notifier).select(catalog.areas.last.id);
      await tester.pumpAndSettle();
      final last = tester.getRect(find.text(long['Private Room']!));
      final box = tester.getRect(find.byType(FloorAreaSwitch));
      expect(last.left, greaterThanOrEqualTo(box.left));
      expect(last.right, lessThanOrEqualTo(box.right));
    });
  });
}

import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/ui/floor_header.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/pump_app.dart';

/// Tables, the floor board (slice T9c): b01's Main Hall with seven seated
/// tables at 2:31 pm.
void main() {
  String location(ProviderContainer container) =>
      container.read(routerProvider).state.uri.path;

  Finder tile(String name) => find.bySemanticsLabel(RegExp('^$name, '));

  // A point on the floor clear of every table at Fit (b01: the tables start
  // at y 286).
  const floor = Offset(640, 220);

  /// A slow drag from [from] by [by]: held still before lifting, so it
  /// doesn't fling.
  Future<void> drag(WidgetTester tester, Offset from, Offset by) async {
    final gesture = await tester.startGesture(from);
    for (var i = 1; i <= 10; i++) {
      await gesture.moveBy(by / 10);
      await tester.pump(const Duration(milliseconds: 16));
    }
    await tester.pump(const Duration(milliseconds: 200));
    await gesture.up();
    await tester.pumpAndSettle();
  }

  /// Taps the floor once and lets the double-tap window close.
  Future<void> tapFloor(WidgetTester tester, Offset at) async {
    await tester.tapAt(at);
    await tester.pump(const Duration(milliseconds: 400));
    await tester.pumpAndSettle();
  }

  Future<void> goTo(WidgetTester tester, String tab) async {
    await tester.tap(find.text(tab).first);
    await tester.pumpAndSettle();
  }

  group('the floor', () {
    testWidgets("shows the header and Main Hall's tables", (tester) async {
      await pumpFloor(tester);

      final header = find.byType(FloorHeader);
      for (final text in ['Tables', 'Mid Valley Megamall', 'Move table']) {
        expect(
          find.descendant(of: header, matching: find.text(text)),
          findsOneWidget,
        );
      }
      expect(find.bySemanticsLabel('Merge'), findsOneWidget);
      expect(find.bySemanticsLabel('Table options'), findsOneWidget);

      for (var n = 1; n <= 12; n++) {
        expect(tile('T$n'), findsOneWidget);
      }
      for (final name in ['T1', 'T2', 'T5', 'T10', 'T11']) {
        expect(find.bySemanticsLabel(RegExp('^$name, free, ')), findsOne);
      }
      expect(find.bySemanticsLabel('T1, free, 2 seats'), findsOneWidget);
      expect(find.text('4 seats'), findsWidgets);
      expect(find.text('6 seats'), findsWidgets);
      expect(find.text('RM 131.52'), findsOneWidget);
      expect(find.text('56m'), findsOneWidget);
      expect(find.text('1h 26m'), findsOneWidget);
      expect(find.bySemanticsLabel(RegExp('^T6, bill printed, ')), findsOne);
      expect(find.text('Bill'), findsOneWidget);
      expect(find.text('1h+'), findsOneWidget);
      expect(find.bySemanticsLabel(RegExp('^T12, seated, ')), findsOne);
    });

    testWidgets('the area switch counts and switches areas', (tester) async {
      await pumpFloor(tester);
      expect(find.bySemanticsLabel('Main Hall, 7 occupied'), findsOneWidget);
      expect(find.bySemanticsLabel('Outdoor, 0 occupied'), findsOneWidget);
      expect(find.bySemanticsLabel('Private Room, 0 occupied'), findsOne);

      await tester.tap(find.text('Outdoor'));
      await tester.pumpAndSettle();
      for (final name in ['O1', 'O2', 'O3', 'O4']) {
        expect(find.bySemanticsLabel(RegExp('^$name, free, ')), findsOne);
      }
      expect(tile('T1'), findsNothing);
    });

    testWidgets('an area keeps its view across switching and leaving '
        'Tables', (tester) async {
      await pumpFloor(tester);
      final atFit = tester.getRect(tile('T1'));
      await drag(tester, floor, const Offset(-30, 0));
      final panned = tester.getRect(tile('T1'));
      expect(panned.left, atFit.left - 30);

      await tester.tap(find.text('Outdoor'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Main Hall'));
      await tester.pumpAndSettle();
      expect(tester.getRect(tile('T1')), panned);

      await goTo(tester, 'Takeaway');
      await goTo(tester, 'Tables');
      expect(tester.getRect(tile('T1')), panned);

      await tester.tap(find.text('Outdoor'));
      await tester.pumpAndSettle();
      await goTo(tester, 'Takeaway');
      await goTo(tester, 'Tables');
      expect(tile('O1'), findsOneWidget);
    });

    testWidgets('redraws when the store changes', (tester) async {
      final container = await pumpFloor(tester);
      final db = container.read(appDatabaseProvider);
      final catalog = floorCatalog();

      await tester.runAsync(
        () => storeServerOrders(db, [
          openTableOrderJson(
            id: '0193b000-0000-7000-8000-000000000499',
            tableName: 'T1',
            seatedAt: testNow.subtract(const Duration(minutes: 5)),
            number: 499,
            lines: [
              tableLine('0193b000-0000-7000-8000-000000005999', 'BUR-001'),
            ],
            catalog: catalog,
          ),
        ]),
      );
      await tester.pumpAndSettle();
      expect(find.bySemanticsLabel(RegExp('^T1, seated, ')), findsOne);
      expect(find.bySemanticsLabel('Main Hall, 8 occupied'), findsOneWidget);

      final t6 = b01FloorOrderJson(catalog)
          .firstWhere((o) => o['table_id'] == tableIdOf('T6'));
      final paid = DateTime(2026, 12, 10, 14, 30).toUtc().toIso8601String();
      await tester.runAsync(
        () => storeServerOrders(db, [
          {
            ...t6,
            'status': 'completed',
            'closed_at': paid,
            'changed_at': paid,
            'revision': 2,
          },
        ]),
      );
      await tester.pumpAndSettle();
      expect(find.bySemanticsLabel(RegExp('^T6, free, ')), findsOne);
      expect(find.bySemanticsLabel('Main Hall, 7 occupied'), findsOneWidget);
    });

    testWidgets('dining times move with the clock', (tester) async {
      final container = await pumpFloor(
        tester,
        overrides: [diningClockProvider.overrideWith((ref) => ref.watch(_now))],
      );
      expect(find.text('56m'), findsOneWidget);
      expect(find.text('1h+'), findsOneWidget);

      container
          .read(_now.notifier)
          .set(testNow.add(const Duration(minutes: 5)));
      await tester.pumpAndSettle();
      expect(find.text('1h 1m'), findsOneWidget);
      expect(find.text('1h+'), findsNWidgets(2));
    });

    testWidgets('no areas in the catalogue: says so', (tester) async {
      await pumpFloor(
        tester,
        catalog: hungryHouseCatalog(
          change: (json) => json['areas'] = <Object?>[],
        ),
        b01: false,
      );
      expect(find.text('No tables set up yet.'), findsOneWidget);
      expect(
        find.text('A manager can add them in Edit floor plan.'),
        findsOneWidget,
      );
      expect(find.text('100%'), findsOneWidget);
      expect(find.text('Key'), findsOneWidget);
    });
  });

  group('the Key', () {
    testWidgets('shows the counts and the time bands', (tester) async {
      await pumpFloor(tester);
      expect(find.text('5 Free'), findsNothing);
      await tester.tap(find.text('Key'));
      await tester.pumpAndSettle();
      for (final text in ['5 Free', '1 Bill', '<30m', '30–60m']) {
        expect(find.text(text), findsOneWidget);
      }
      expect(find.text('Tile size reflects 2, 4, and 6-top seating'), findsOne);
    });

    testWidgets("a tap on the floor closes it and doesn't open a table", (
      tester,
    ) async {
      final container = await pumpFloor(tester);
      await tester.tap(find.text('Key'));
      await tester.pumpAndSettle();
      await tester.tapAt(tester.getCenter(tile('T1')));
      await tester.pumpAndSettle();
      expect(find.text('5 Free'), findsNothing);
      expect(location(container), '/tables');
    });

    testWidgets('opening ⋯ closes it', (tester) async {
      await pumpFloor(tester);
      await tester.tap(find.text('Key'));
      await tester.pumpAndSettle();
      await tester.tap(find.bySemanticsLabel('Table options'));
      await tester.pumpAndSettle();
      expect(find.text('5 Free'), findsNothing);
      expect(find.text('Table display'), findsOneWidget);
    });
  });

  group("Android's back", () {
    late bool left;

    setUp(() {
      left = false;
    });

    Future<void> back(WidgetTester tester) async {
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
    }

    Future<ProviderContainer> pump(WidgetTester tester) {
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        (call) async {
          if (call.method == 'SystemNavigator.pop') left = true;
          return null;
        },
      );
      return pumpFloor(tester);
    }

    testWidgets('closes the ⋯ menu first, and stays on the floor', (
      tester,
    ) async {
      final container = await pump(tester);
      await tester.tap(find.bySemanticsLabel('Table options'));
      await tester.pumpAndSettle();
      expect(find.text('Table display'), findsOneWidget);
      await back(tester);
      expect(find.text('Table display'), findsNothing);
      expect(left, isFalse);
      expect(location(container), '/tables');
    });

    testWidgets('closes the Key first, and stays on the floor', (tester) async {
      final container = await pump(tester);
      await tester.tap(find.text('Key'));
      await tester.pumpAndSettle();
      expect(find.text('5 Free'), findsOneWidget);
      await back(tester);
      expect(find.text('5 Free'), findsNothing);
      expect(left, isFalse);
      expect(location(container), '/tables');
    });

    testWidgets('on the plain floor leaves the app, as ever', (tester) async {
      await pump(tester);
      await back(tester);
      expect(left, isTrue);
    });
  });

  group('⋯ Table display', () {
    Future<void> openMenu(WidgetTester tester) async {
      await tester.tap(find.bySemanticsLabel('Table options'));
      await tester.pumpAndSettle();
    }

    testWidgets('shows two of the three, kept on the device', (tester) async {
      await pumpFloor(tester);
      await openMenu(tester);
      expect(find.text('Max 2'), findsOneWidget);
      expect(find.text('RM 43.84'), findsOneWidget);

      // Guests on: Amount, the oldest choice, drops.
      await tester.tap(find.text('Guests'));
      await tester.pumpAndSettle();
      expect(find.text('RM 43.84'), findsNothing);
      expect(find.text('33m'), findsOneWidget);
      expect(find.text('2/4'), findsOneWidget);

      // Dining time off leaves Guests; Guests, the last one, stays on.
      await tester.tap(find.text('Dining time'));
      await tester.pumpAndSettle();
      expect(find.text('33m'), findsNothing);
      await tester.tap(find.text('Guests'));
      await tester.pumpAndSettle();
      expect(find.text('2/4'), findsOneWidget);

      // A tap outside closes it; the choice survives leaving Tables.
      await tapFloor(tester, floor);
      expect(find.text('Table display'), findsNothing);
      await goTo(tester, 'Takeaway');
      await goTo(tester, 'Tables');
      expect(find.text('2/4'), findsOneWidget);
      expect(find.text('33m'), findsNothing);
      expect(find.text('RM 43.84'), findsNothing);
    });

    testWidgets('Edit floor plan closes it', (tester) async {
      final container = await pumpFloor(tester);
      await openMenu(tester);
      expect(find.text('Manager'), findsOneWidget);
      expect(
        find.text('Editing the floor plan needs a connection.'),
        findsNothing,
      );
      await tester.tap(find.text('Edit floor plan'));
      await tester.pumpAndSettle();
      expect(find.text('Table display'), findsNothing);
      // A manager approves first (floor_editor_screen_test.dart).
      expect(find.text('Manager approval'), findsOneWidget);
      expect(location(container), '/tables');
    });

    testWidgets('offline: Edit floor plan is off and says why', (tester) async {
      await pumpFloor(tester, connection: ConnectionOffline(since: testNow));
      await openMenu(tester);
      expect(
        find.text('Editing the floor plan needs a connection.'),
        findsOneWidget,
      );
      await tester.tap(find.text('Edit floor plan'), warnIfMissed: false);
      await tester.pumpAndSettle();
      expect(find.text('Table display'), findsOneWidget);
    });
  });

  testWidgets("a square and a long tile's badge is centred on the top of the "
      'padding box, 1.5 inside the edge', (tester) async {
    await pumpFloor(tester);
    for (final (name, label) in const [('T6', 'Bill'), ('T12', '1h+')]) {
      final badge = find
          .ancestor(
            of: find.descendant(of: tile(name), matching: find.text(label)),
            matching: find.byType(Container),
          )
          .first;
      final box = tester.getRect(badge);
      expect(box.height, 26);
      expect(box.center.dy, tester.getRect(tile(name)).top + 1.5);
    }
  });

  group('zoom and pan', () {
    Future<void> press(WidgetTester tester, String label) async {
      await tester.tap(find.bySemanticsLabel(label));
      await tester.pumpAndSettle();
    }

    testWidgets('the pill steps, fits and goes names-only below 60 %', (
      tester,
    ) async {
      await pumpFloor(tester);
      expect(find.text('100%'), findsOneWidget);
      await press(tester, 'Zoom in');
      expect(find.text('125%'), findsOneWidget);
      await press(tester, 'Zoom out');
      await press(tester, 'Zoom out');
      expect(find.text('80%'), findsOneWidget);
      await press(tester, 'Fit');
      expect(find.text('100%'), findsOneWidget);

      await press(tester, 'Zoom out');
      await press(tester, 'Zoom out');
      expect(find.text('65%'), findsOneWidget);
      expect(find.text('RM 131.52'), findsOneWidget);
      await press(tester, 'Zoom out');
      expect(find.text('50%'), findsOneWidget);
      expect(find.text('2 seats'), findsNothing);
      expect(find.text('RM 131.52'), findsNothing);
      expect(find.text('T3'), findsOneWidget);
      expect(tile('T3'), findsOneWidget);
    });

    testWidgets('a double tap on the floor zooms one step in', (tester) async {
      await pumpFloor(tester);
      await tester.tapAt(floor);
      await tester.pump(const Duration(milliseconds: 100));
      await tester.tapAt(floor);
      await tester.pumpAndSettle();
      expect(find.text('125%'), findsOneWidget);
    });

    testWidgets('a flick glides on, then stops', (tester) async {
      await pumpFloor(tester);
      final atFit = tester.getRect(tile('T1'));
      final gesture = await tester.startGesture(floor);
      for (var i = 1; i <= 6; i++) {
        await gesture.moveBy(
          const Offset(-8, 0),
          timeStamp: Duration(milliseconds: 10 * i),
        );
        await tester.pump(const Duration(milliseconds: 10));
      }
      final held = tester.getRect(tile('T1'));
      expect(held, atFit.shift(const Offset(-48, 0)));
      await gesture.up(timeStamp: const Duration(milliseconds: 60));
      await tester.pumpAndSettle();
      final after = tester.getRect(tile('T1'));
      expect(after.left, lessThan(held.left - 10));
      expect(after.top, closeTo(atFit.top, .01));
    });

    testWidgets('a pinch zooms about the fingers', (tester) async {
      await pumpFloor(tester);
      final before = tester.getRect(tile('T3'));
      // Midway across the tables, so there is room to zoom about it.
      final middle = Offset(640, before.center.dy);
      final first = await tester.startGesture(middle - const Offset(30, 0));
      final second = await tester.startGesture(middle + const Offset(30, 0));
      for (var i = 0; i < 10; i++) {
        await first.moveBy(const Offset(-3, 0));
        await second.moveBy(const Offset(3, 0));
        await tester.pump(const Duration(milliseconds: 16));
      }
      await first.up();
      await second.up();
      await tester.pumpAndSettle();
      expect(find.text('100%'), findsNothing);
      final after = tester.getRect(tile('T3'));
      final zoomed = after.width / before.width;
      expect(zoomed, inInclusiveRange(1.1, 2));
      final at = middle + (before.center - middle) * zoomed;
      expect((after.center - at).distance, lessThan(4));
    });

    testWidgets('a drag pans, and past the tables springs back to the edge', (
      tester,
    ) async {
      final container = await pumpFloor(tester);
      final atFit = tester.getRect(tile('T1'));
      await drag(tester, floor, const Offset(-30, 0));
      expect(tester.getRect(tile('T1')), atFit.shift(const Offset(-30, 0)));

      // Far past the edge: the floor gives, then springs back until the
      // tables' left edge sits 24 inside the floor's (x 17).
      await drag(tester, floor, const Offset(-900, 0));
      final mainHall = container.read(floorViewProvider)!.areas.first.tables;
      final left = mainHall.reduce(
        (a, b) => FloorBoard.tableRect(a).left <= FloorBoard.tableRect(b).left
            ? a
            : b,
      );
      expect(tester.getRect(tile(left.name)).left, 17 + 24);
    });
  });

  group('opening a table', () {
    testWidgets('a tap on a free or a seated table opens it', (tester) async {
      final container = await pumpFloor(tester);
      await tester.tap(tile('T1'));
      await tester.pumpAndSettle();
      expect(location(container), '/tables/table/${tableIdOf('T1')}');

      await goTo(tester, 'Tables');
      await tester.tap(tile('T3'));
      await tester.pumpAndSettle();
      expect(location(container), '/tables/table/${tableIdOf('T3')}');
    });

    testWidgets("a drag starting on a table pans and doesn't open it", (
      tester,
    ) async {
      final container = await pumpFloor(tester);
      final before = tester.getRect(tile('T3'));
      await drag(tester, tester.getCenter(tile('T3')), const Offset(-40, 0));
      expect(location(container), '/tables');
      expect(tester.getRect(tile('T3')).left, before.left - 40);
    });
  });
}

final _now = NotifierProvider<_Now, DateTime>(_Now.new);

/// A clock the test moves.
class _Now extends Notifier<DateTime> {
  @override
  DateTime build() => testNow;

  // ignore: use_setters_to_change_properties, a clock moved by the test.
  void set(DateTime now) => state = now;
}

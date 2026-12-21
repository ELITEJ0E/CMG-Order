import 'dart:ui';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_geometry.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';

/// Where the floor editor lets tables stand (slice T9g): the prototype's
/// `fits30`, `near30`, `snapA30` and `lines30`, held to the server's grid.
void main() {
  const square = Size(104, 104);
  const circle = Size(136, 136);

  Map<String, Rect> hall(Catalog catalog) => {
    for (final table in FloorView.of(catalog, const []).areas.first.tables)
      table.name: FloorBoard.tableRect(table),
  };
  final plain = hall(hungryHouseCatalog());
  final editor = hall(floorCatalog());

  test('snap: the nearest grid step, halves up', () {
    expect([11, 12, 36, -11, -12, -13].map(FloorGeometry.snap), [
      0,
      24,
      48,
      0,
      0,
      -24,
    ]);
  });

  group('fits', () {
    bool fits(double x, double y, [List<Rect> others = const []]) =>
        FloorGeometry.fits(Offset(x, y) & square, others);

    test('24 inside each edge of the board', () {
      expect(fits(24, 24), isTrue);
      expect(fits(0, 24), isFalse);
      expect(fits(24, 0), isFalse);
      expect(fits(1576 - 104, 1076 - 104), isTrue);
      expect(fits(1576 - 103, 24), isFalse);
      expect(fits(24, 1076 - 103), isFalse);
    });

    test('touching a table is clear, within the pad is not', () {
      final other = const Offset(240, 240) & square;
      final touching = const Offset(344, 240) & square;
      expect(FloorGeometry.fits(touching, [other]), isTrue);
      expect(
        FloorGeometry.fits(touching.shift(const Offset(-1, 0)), [other]),
        isFalse,
      );
      expect(FloorGeometry.fits(touching, [other], pad: 24), isFalse);
      expect(
        FloorGeometry.fits(touching.shift(const Offset(24, 0)), [
          other,
        ], pad: 24),
        isTrue,
      );
    });
  });

  group('nearestClear', () {
    test('b14: the Circle at the middle of the view', () {
      final corner = const Offset(532.4, 318.3) - circle.center(Offset.zero);
      Offset? near(Map<String, Rect> tables) => FloorGeometry.nearestClear(
        corner,
        circle,
        tables.values.toList(),
        pad: 24,
      );
      expect(near(editor), const Offset(312, 384));
      expect(near(plain), const Offset(504, 360));
    });

    test('b15: T10 turned about its middle', () {
      final t10 = editor['T10']!;
      const turned = Size(104, 176);
      expect(
        FloorGeometry.nearestClear(
          t10.center - turned.center(Offset.zero),
          turned,
          [
            for (final MapEntry(:key, :value) in editor.entries)
              if (key != 'T10') value,
          ],
        ),
        const Offset(888, 24),
      );
    });

    test('none on a full board', () {
      expect(
        FloorGeometry.nearestClear(const Offset(400, 400), square, [
          FloorBoard.rect,
        ]),
        isNull,
      );
    });
  });

  group('alignment', () {
    final other = const Offset(240, 240) & square;

    test('left to left, within the tolerance only', () {
      ({double? dx, double? dy}) at(double x) =>
          FloorGeometry.alignment([other], Offset(x, 600) & circle, 8);
      expect(at(247), (dx: -7.0, dy: null));
      expect(at(249), (dx: null, dy: null));
    });

    test("not where the corner would leave the grid: a Circle's middle on a "
        "Square's", () {
      // Middle to middle puts the Circle's corner at 224, 16 short of the
      // grid.
      expect(
        FloorGeometry.alignment([other], const Offset(225, 600) & circle, 8),
        (dx: null, dy: null),
      );
      expect(
        FloorGeometry.landing([other], const Offset(225, 607) & circle, 8),
        const Offset(216, 600),
      );
    });

    test('reaches past the grid step when zoomed out', () {
      // At 25 % the 8 px on screen are 32 on the board: the grid would
      // take 265 to 264.
      expect(
        FloorGeometry.landing([other], const Offset(265, 600) & square, 32),
        const Offset(240, 600),
      );
    });
  });

  group('guides', () {
    test("T5 under T11: one line through both middles, from T11's top to "
        "T5's bottom", () {
      expect(
        FloorGeometry.guides([
          for (final MapEntry(:key, :value) in editor.entries)
            if (key != 'T5') value,
        ], const Offset(672, 384) & circle),
        [(vertical: true, at: 740.0, start: 216.0, end: 520.0)],
      );
    });

    test('lines at one position are one, from the first to the last', () {
      final guides = FloorGeometry.guides([
        const Offset(240, 48) & square,
        const Offset(240, 800) & square,
        const Offset(800, 400) & square,
      ], const Offset(240, 400) & square);
      expect(guides, [
        (vertical: true, at: 292.0, start: 48.0, end: 904.0),
        (vertical: false, at: 452.0, start: 240.0, end: 904.0),
      ]);
    });
  });

  test('a new table seats 2, 4 or 6 by its shape', () {
    expect(api.TableShapeValue.values.map(FloorGeometry.seatsFor), [2, 4, 6]);
  });
}

import 'dart:ui';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/floor_fixtures.dart';

/// The floor's board and camera (slice T9c §1): the prototype's `fit30`,
/// `cont30`, `clampv30` and `zstep30`.
void main() {
  // b01's viewport: 1246 × 619, the foot's 72 left out of Fit.
  final safe = FloorCameraMath.safe(const Size(1246, 619));
  final floor = FloorView.of(floorCatalog(banquet: true), const []);
  List<Rect> rects(int area) => [
    for (final t in floor.areas[area].tables) FloorBoard.tableRect(t),
  ];

  group('FloorBoard.tableSize', () {
    test('Square 104, Circle 136, Long 176 × 104, turned Long 104 × 176', () {
      expect(
        FloorBoard.tableSize(api.TableShapeValue.square, 0),
        const Size(104, 104),
      );
      expect(
        FloorBoard.tableSize(api.TableShapeValue.circle, 0),
        const Size(136, 136),
      );
      expect(
        FloorBoard.tableSize(api.TableShapeValue.long, 0),
        const Size(176, 104),
      );
      expect(
        FloorBoard.tableSize(api.TableShapeValue.long, 90),
        const Size(104, 176),
      );
    });
  });

  group('FloorCameraMath', () {
    test('safe leaves out the foot and the right inset', () {
      expect(safe, const Rect.fromLTRB(0, 0, 1246, 547));
      expect(
        FloorCameraMath.safe(const Size(1246, 619), rightInset: 300),
        const Rect.fromLTRB(0, 0, 946, 547),
      );
    });

    test('content is the tables grown by 24, or the board when none', () {
      expect(
        FloorCameraMath.content(const [
          Rect.fromLTWH(100, 100, 104, 104),
          Rect.fromLTWH(400, 300, 136, 136),
        ]),
        const Rect.fromLTRB(76, 76, 560, 460),
      );
      expect(
        FloorCameraMath.content(const []),
        const Rect.fromLTRB(-24, -24, 1624, 1124),
      );
    });

    test('clamp keeps smaller content inside and bigger content edge to '
        'edge', () {
      const small = Rect.fromLTRB(100, 100, 500, 400);
      // Smaller than the floor: x within [0 − 100, 1246 − 500].
      expect(
        FloorCameraMath.clamp(safe, small, const FloorCamera(1, 900, -200)),
        const FloorCamera(1, 746, -100),
      );
      // At 2 the content is 800 × 600: narrower than the floor, so x
      // stays within [0 − 200, 1246 − 1000]; taller, so y keeps it edge to
      // edge within [547 − 800, 0 − 200].
      expect(
        FloorCameraMath.clamp(safe, small, const FloorCamera(2, 0, 0)),
        const FloorCamera(2, 0, -200),
      );
      expect(
        FloorCameraMath.clamp(safe, small, const FloorCamera(2, -900, -600)),
        const FloorCamera(2, -200, -253),
      );
    });

    test("fit: b01's Main Hall at 100 %, x 91, y 74", () {
      expect(FloorCameraMath.fit(safe, rects(0)), const FloorCamera(1, 91, 74));
    });

    test('fit: the Banquet Hall at 547 / 784 (70 %), x 59, y −22', () {
      final view = FloorCameraMath.fit(safe, rects(3));
      expect(view.zoom, closeTo(547 / 784, 1e-9));
      expect(view.percent, 70);
      expect(view.x, 59);
      expect(view.y, -22);
      expect(view.far, isFalse);
    });

    test("zoomTo .35 round the middle: b24's view", () {
      final banquet = rects(3);
      final view = FloorCameraMath.zoomTo(
        FloorCameraMath.fit(safe, banquet),
        .35,
        safe,
        FloorCameraMath.content(banquet),
      );
      expect(view.zoom, .35);
      expect(view.x, closeTo(340.1, .1));
      expect(view.y, closeTo(125.3, .1));
      expect(view.far, isTrue);
    });

    test('fit: an area with no tables shows the top left at 100 %', () {
      expect(FloorCameraMath.fit(safe, const []), const FloorCamera(1, 0, 0));
    });

    group('step', () {
      final banquet = rects(3);
      final content = FloorCameraMath.content(banquet);
      final between = FloorCameraMath.fit(safe, banquet);

      test('from between steps: in to .8, out to .65', () {
        expect(FloorCameraMath.step(between, 1, safe, content).zoom, .8);
        expect(FloorCameraMath.step(between, -1, safe, content).zoom, .65);
      });

      test('from a step: to the next one', () {
        final at1 = FloorCameraMath.zoomTo(between, 1, safe, content);
        expect(FloorCameraMath.step(at1, 1, safe, content).zoom, 1.25);
        expect(FloorCameraMath.step(at1, -1, safe, content).zoom, .8);
      });

      test('at the ends: stays at 2 and at .25', () {
        final top = FloorCameraMath.zoomTo(between, 2, safe, content);
        final bottom = FloorCameraMath.zoomTo(between, .25, safe, content);
        expect(FloorCameraMath.step(top, 1, safe, content).zoom, 2);
        expect(FloorCameraMath.step(bottom, -1, safe, content).zoom, .25);
      });

      test("anchored: the anchor's board point stays put", () {
        const camera = FloorCamera(1, 91, 74);
        const anchor = Offset(400, 300);
        // The whole board, so the clamp doesn't move it.
        final board = FloorCameraMath.content(const []);
        final before = camera.toBoard(anchor);
        final after = FloorCameraMath.step(
          camera,
          1,
          safe,
          board,
          anchor: anchor,
        );
        expect(after.zoom, 1.25);
        final moved = after.toBoard(anchor);
        expect(moved.dx, closeTo(before.dx, 1e-9));
        expect(moved.dy, closeTo(before.dy, 1e-9));
      });
    });

    test('dotPitch: a whole number of grid steps', () {
      expect(FloorCameraMath.dotPitch(.35), closeTo(24 * 3 * .35, 1e-9));
      expect(FloorCameraMath.dotPitch(.7), closeTo(24 * .7, 1e-9));
      expect(FloorCameraMath.dotPitch(1), 24);
      expect(FloorCameraMath.dotPitch(2), 48);
    });

    test('jsRound rounds halves up, as Math.round', () {
      expect(FloorCameraMath.jsRound(2.5), 3);
      expect(FloorCameraMath.jsRound(-2.5), -2);
      expect(FloorCameraMath.jsRound(-22.4), -22);
    });
  });

  group('FloorCamera', () {
    test('far below 60 % by the label', () {
      expect(const FloorCamera(.594, 0, 0).far, isTrue);
      expect(const FloorCamera(.595, 0, 0).far, isFalse);
      expect(const FloorCamera(.6, 0, 0).far, isFalse);
    });

    test('maps board points to the screen and back', () {
      const camera = FloorCamera(.5, 10, 20);
      expect(camera.toScreen(const Offset(100, 200)), const Offset(60, 120));
      expect(camera.toBoard(const Offset(60, 120)), const Offset(100, 200));
    });
  });

  group('providers', () {
    test('floorAreaProvider starts unset and keeps the selected area', () {
      final container = ProviderContainer.test();
      expect(container.read(floorAreaProvider), isNull);
      container.read(floorAreaProvider.notifier).select(banquetHallId);
      expect(container.read(floorAreaProvider), banquetHallId);
    });

    test("floorCamerasProvider keeps each view; reset drops the service's", () {
      final container = ProviderContainer.test();
      final cameras = container.read(floorCamerasProvider.notifier)
        ..put(serviceViewKey('a'), const FloorCamera(1, 1, 2))
        ..put(serviceViewKey('b'), const FloorCamera(.5, 3, 4))
        ..put('e:a', const FloorCamera(2, 5, 6));
      expect(container.read(floorCamerasProvider), hasLength(3));
      expect(
        container.read(floorCamerasProvider)['s:a'],
        const FloorCamera(1, 1, 2),
      );

      cameras.drop('s:b');
      expect(container.read(floorCamerasProvider).keys, ['s:a', 'e:a']);
      cameras.reset();
      expect(container.read(floorCamerasProvider), {
        'e:a': const FloorCamera(2, 5, 6),
      });
    });
  });
}

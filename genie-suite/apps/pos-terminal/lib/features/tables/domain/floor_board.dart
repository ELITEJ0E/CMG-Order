import 'dart:math' as math;
import 'dart:ui';

import 'package:flutter/foundation.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'floor_board.g.dart';

/// The floor's board (B9's `FloorBoard`, the prototype's `CW30`, `CH30`,
/// `G30`, `SZ30`, `ZS30`, `FOOT30`): 1600 × 1100 on a 24 px grid, and the
/// sizes of its tables.
abstract final class FloorBoard {
  static const double width = 1600;
  static const double height = 1100;
  static const double grid = 24;

  /// The strip at the floor's foot the zoom pill, the area switch and the
  /// Key float in: left out of Fit, so no table hides under them.
  static const double foot = 72;

  /// The zoom pill's steps.
  static const steps = [.25, .35, .5, .65, .8, 1.0, 1.25, 1.5, 2.0];
  static const double minZoom = .25;
  static const double maxZoom = 2;

  /// The whole board.
  static const Rect rect = Rect.fromLTWH(0, 0, width, height);

  /// A table's size on the board: Square 104, Circle 136, Long 176 × 104
  /// (104 × 176 when turned 90°).
  static Size tableSize(api.TableShapeValue shape, int rotation) =>
      switch (shape) {
        api.TableShapeValue.circle => const Size(136, 136),
        api.TableShapeValue.long =>
          rotation == 90 ? const Size(104, 176) : const Size(176, 104),
        _ => const Size(104, 104),
      };

  /// [table]'s box on the board.
  static Rect tableRect(FloorTableView table) =>
      Offset(table.x.toDouble(), table.y.toDouble()) &
      tableSize(table.shape, table.rotation);
}

/// A view of the board: board point p shows at viewport point
/// `(x + p.dx × zoom, y + p.dy × zoom)`.
@immutable
final class FloorCamera {
  const new(this.zoom, this.x, this.y);

  final double zoom;
  final double x;
  final double y;

  /// The zoom pill's label, in percent.
  int get percent => (zoom * 100).round();

  /// Zoomed out below 60 %: each table shows its name only (the
  /// prototype's `k30-far`).
  bool get far => percent < 60;

  /// The viewport point where board point [board] shows.
  Offset toScreen(Offset board) =>
      Offset(x + board.dx * zoom, y + board.dy * zoom);

  /// The board point under viewport point [screen].
  Offset toBoard(Offset screen) =>
      Offset((screen.dx - x) / zoom, (screen.dy - y) / zoom);

  @override
  bool operator ==(Object other) =>
      other is FloorCamera &&
      other.zoom == zoom &&
      other.x == x &&
      other.y == y;

  @override
  int get hashCode => Object.hash(zoom, x, y);

  @override
  String toString() => 'FloorCamera($zoom, $x, $y)';
}

/// The camera's rules (the prototype's `fit30`, `cont30`, `bnd30`,
/// `clampv30`, `zstep30`, `setv30`), all in viewport coordinates.
abstract final class FloorCameraMath {
  /// Where tables may show in a viewport of [size]: all of it but the foot
  /// strip and, in the editor, the studio panel on the right.
  static Rect safe(Size size, {double rightInset = 0}) => Rect.fromLTRB(
    0,
    0,
    size.width - rightInset,
    size.height - FloorBoard.foot,
  );

  /// What a pan keeps in reach: the [tables]' box grown by 24 on each side;
  /// with none, the board grown by 24.
  static Rect content(List<Rect> tables) =>
      (tables.isEmpty ? FloorBoard.rect : _bounds(tables)).inflate(24);

  /// [camera] moved so [content] never leaves a gap at an edge of [safe]
  /// when it is bigger, and stays inside it when smaller.
  static FloorCamera clamp(Rect safe, Rect content, FloorCamera camera) {
    final z = camera.zoom;
    return FloorCamera(
      z,
      _between(
        camera.x,
        safe.left - content.left * z,
        safe.right - content.right * z,
      ),
      _between(
        camera.y,
        safe.top - content.top * z,
        safe.bottom - content.bottom * z,
      ),
    );
  }

  /// Every table 16 clear and centred in [safe], at most 100 %; with no
  /// tables, the board's top left at 100 %.
  static FloorCamera fit(Rect safe, List<Rect> tables) {
    final content = FloorCameraMath.content(tables);
    if (tables.isEmpty) {
      return clamp(safe, content, FloorCamera(1, safe.left, safe.top));
    }
    final box = _bounds(tables).inflate(16);
    final double z = math.max(
      FloorBoard.minZoom,
      math.min(1, math.min(safe.width / box.width, safe.height / box.height)),
    );
    return clamp(
      safe,
      content,
      FloorCamera(
        z,
        jsRound(safe.left + (safe.width - box.width * z) / 2 - box.left * z),
        jsRound(safe.top + (safe.height - box.height * z) / 2 - box.top * z),
      ),
    );
  }

  /// One zoom step in ([direction] > 0) or out from [camera], round
  /// [anchor] (default: [safe]'s centre), so the board point under it
  /// stays put; clamped.
  static FloorCamera step(
    FloorCamera camera,
    int direction,
    Rect safe,
    Rect content, {
    Offset? anchor,
  }) {
    final z = camera.zoom;
    final double next;
    if (direction > 0) {
      next = FloorBoard.steps.firstWhere(
        (s) => s > z + .001,
        orElse: () => FloorBoard.maxZoom,
      );
    } else {
      next = FloorBoard.steps.lastWhere(
        (s) => s < z - .001,
        orElse: () => FloorBoard.minZoom,
      );
    }
    return zoomTo(camera, next, safe, content, anchor: anchor);
  }

  /// [camera] at [zoom] round [anchor] (default: [safe]'s centre); clamped.
  static FloorCamera zoomTo(
    FloorCamera camera,
    double zoom,
    Rect safe,
    Rect content, {
    Offset? anchor,
  }) {
    final a = anchor ?? safe.center;
    final z = zoom.clamp(FloorBoard.minZoom, FloorBoard.maxZoom);
    final k = z / camera.zoom;
    return clamp(
      safe,
      content,
      FloorCamera(
        z,
        a.dx - (a.dx - camera.x) * k,
        a.dy - (a.dy - camera.y) * k,
      ),
    );
  }

  /// How far apart the floor's dots are at [zoom]: a whole number of grid
  /// steps, so they stay 19–31 px apart up to 125 % and each is a snap
  /// point.
  static double dotPitch(double zoom) =>
      FloorBoard.grid * math.max(1, (1 / zoom).round()) * zoom;

  /// JavaScript's `Math.round`: halves go up.
  static double jsRound(double value) => (value + .5).floorToDouble();

  static double _between(double value, double a, double b) =>
      value.clamp(math.min(a, b), math.max(a, b));

  static Rect _bounds(List<Rect> rects) =>
      rects.skip(1).fold(rects.first, (box, rect) => box.expandToInclude(rect));
}

/// The floor's selected area, kept while the app runs (slice T9c call C2):
/// null until one is picked, which reads as the catalogue's first. The
/// floor editor sets it on leaving, Move from a ticket before opening the
/// floor.
@Riverpod(keepAlive: true)
class FloorAreaNotifier extends _$FloorAreaNotifier {
  @override
  String? build() => null;

  // A verb the floor, the editor and Move call, not a property.
  // ignore: use_setters_to_change_properties
  void select(String areaId) => state = areaId;
}

/// The floor's views (zoom and pan), by view key (`s:<areaId>` on the
/// service floor, `e:<areaId>` in the editor), kept while the app runs; a
/// view with none opens at its Fit.
@Riverpod(keepAlive: true)
class FloorCamerasNotifier extends _$FloorCamerasNotifier {
  @override
  Map<String, FloorCamera> build() => const {};

  void put(String key, FloorCamera camera) {
    if (state[key] == camera) return;
    state = {...state, key: camera};
  }

  /// Drops [key]'s view: it opens at its Fit again.
  void drop(String key) {
    if (!state.containsKey(key)) return;
    state = {...state}..remove(key);
  }

  /// Drops every view of the floor editor, so it opens each area at its Fit
  /// again (each time it is entered).
  void dropEditor() => state = {
    for (final entry in state.entries)
      if (!entry.key.startsWith('e:')) entry.key: entry.value,
  };

  /// Drops every service floor view, so each area opens at Fit again
  /// (after the floor plan is saved).
  void reset() => state = {
    for (final entry in state.entries)
      if (!entry.key.startsWith('s:')) entry.key: entry.value,
  };
}

/// The service floor's view key for [areaId].
String serviceViewKey(String areaId) => 's:$areaId';

/// The floor editor's view key for the draft's area [areaKey].
String editorViewKey(String areaKey) => 'e:$areaKey';

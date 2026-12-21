import 'dart:math' as math;
import 'dart:ui';

import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// A guide between tables that line up: at `at` on its axis, from `start`
/// to `end` along the other, in board coordinates.
typedef FloorGuide = ({bool vertical, double at, double start, double end});

/// Where tables may stand on the [FloorBoard] (slice T9g; the prototype's
/// `fits30`, `near30`, `snapA30`, `lines30`). The floor editor places every
/// table by these rules, which are the server's (B9's `FloorBoard`) or
/// stricter, so a save can't fail them.
abstract final class FloorGeometry {
  /// How far a table stays from the board's edge.
  static const double margin = 24;

  /// The room a table added by a tap, or a duplicate, keeps round it.
  static const double pad = 24;

  /// How many grid steps [nearestClear] looks out.
  static const int _reach = 48;

  /// [value] on the grid: the nearest step, halves up (JavaScript's
  /// `Math.round`, where Dart's `round` takes negative halves down).
  static int snap(num value) =>
      (value / FloorBoard.grid + .5).floor() * FloorBoard.grid.toInt();

  static bool onGrid(double value) => (value - snap(value)).abs() < 1e-6;

  /// Whether [box] is [margin] inside the board and keeps [pad] clear of
  /// every one of [others] (touching is clear at 0).
  static bool fits(Rect box, Iterable<Rect> others, {double pad = 0}) =>
      box.left >= margin &&
      box.top >= margin &&
      box.right <= FloorBoard.width - margin &&
      box.bottom <= FloorBoard.height - margin &&
      !others.any(
        (o) =>
            box.left < o.right + pad &&
            o.left < box.right + pad &&
            box.top < o.bottom + pad &&
            o.top < box.bottom + pad,
      );

  /// The corner nearest [corner] where a table of [size] fits: its grid
  /// point, then ring by ring round it, each from the top left, row by
  /// row. Null when there is none.
  static Offset? nearestClear(
    Offset corner,
    Size size,
    List<Rect> others, {
    double pad = 0,
  }) {
    final x = snap(corner.dx);
    final y = snap(corner.dy);
    for (var r = 0; r <= _reach; r++) {
      for (var dy = -r; dy <= r; dy++) {
        // Only the ring's own cells: its whole first and last row, the two
        // ends of the others.
        final step = dy.abs() == r ? 1 : 2 * r;
        for (var dx = -r; dx <= r; dx += step) {
          final at = Offset(x + dx * FloorBoard.grid, y + dy * FloorBoard.grid);
          if (fits(at & size, others, pad: pad)) return at;
        }
      }
    }
    return null;
  }

  /// How far to move [moving] on each axis so an edge or its middle meets
  /// one of [others]', within [tolerance]; null on an axis where none does.
  ///
  /// Only where the moved corner lands on the grid, as the server takes no
  /// other place (slice T9g call 6): the middles of a Circle and a Square
  /// are 16 off it.
  static ({double? dx, double? dy}) alignment(
    Iterable<Rect> others,
    Rect moving,
    double tolerance,
  ) {
    double? dx;
    double? dy;
    for (final other in others) {
      dx = _nearer(
        dx,
        (other.left, other.right),
        (moving.left, moving.right),
        tolerance,
      );
      dy = _nearer(
        dy,
        (other.top, other.bottom),
        (moving.top, moving.bottom),
        tolerance,
      );
    }
    return (dx: dx, dy: dy);
  }

  /// [best], or the smaller move that puts a point of [moving] (start,
  /// middle, end) on one of [other]'s.
  static double? _nearer(
    double? best,
    (double, double) other,
    (double, double) moving,
    double tolerance,
  ) {
    var nearest = best;
    for (final to in _points(other)) {
      for (final from in _points(moving)) {
        final by = to - from;
        if (by.abs() <= tolerance &&
            (nearest == null || by.abs() < nearest.abs()) &&
            onGrid(moving.$1 + by)) {
          nearest = by;
        }
      }
    }
    return nearest;
  }

  static List<double> _points((double, double) span) => [
    span.$1,
    (span.$1 + span.$2) / 2,
    span.$2,
  ];

  /// Where a table dragged to [moving] lands: lined up with one of [others]
  /// within [tolerance], else on the grid, each axis by itself.
  static Offset landing(Iterable<Rect> others, Rect moving, double tolerance) {
    final by = alignment(others, moving, tolerance);
    return Offset(
      snap(moving.left + (by.dx ?? 0)).toDouble(),
      snap(moving.top + (by.dy ?? 0)).toDouble(),
    );
  }

  /// The lines to draw while a table is held at [at]: for each of [others]
  /// and each axis, the first of its middle, start and end that is also one
  /// of [at]'s, from the nearer start to the farther end of the two. Lines
  /// at one position are one line.
  static List<FloorGuide> guides(Iterable<Rect> others, Rect at) {
    final vertical = <double, (double, double)>{};
    final horizontal = <double, (double, double)>{};
    for (final o in others) {
      _guide(vertical, (o.left, o.right), (at.left, at.right), (
        math.min(o.top, at.top),
        math.max(o.bottom, at.bottom),
      ));
      _guide(horizontal, (o.top, o.bottom), (at.top, at.bottom), (
        math.min(o.left, at.left),
        math.max(o.right, at.right),
      ));
    }
    return [
      for (final MapEntry(:key, :value) in vertical.entries)
        (vertical: true, at: key, start: value.$1, end: value.$2),
      for (final MapEntry(:key, :value) in horizontal.entries)
        (vertical: false, at: key, start: value.$1, end: value.$2),
    ];
  }

  static void _guide(
    Map<double, (double, double)> lines,
    (double, double) other,
    (double, double) at,
    (double, double) span,
  ) {
    final [start, middle, end] = _points(other);
    final own = _points(at);
    for (final point in [middle, start, end]) {
      if (!own.any((each) => (each - point).abs() < .5)) continue;
      final drawn = lines[point];
      lines[point] = drawn == null
          ? span
          : (math.min(drawn.$1, span.$1), math.max(drawn.$2, span.$2));
      return;
    }
  }

  /// The seats a new table of [shape] starts with (`TableShape::forSeats`
  /// the other way round).
  static int seatsFor(api.TableShapeValue shape) => switch (shape) {
    api.TableShapeValue.square => 2,
    api.TableShapeValue.circle => 4,
    api.TableShapeValue.long => 6,
  };
}

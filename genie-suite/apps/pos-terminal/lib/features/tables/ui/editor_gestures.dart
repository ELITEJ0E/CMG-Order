import 'dart:ui' as ui;

import 'package:flutter/foundation.dart';
import 'package:flutter/gestures.dart';
import 'package:flutter/rendering.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/domain/floor_geometry.dart';
import 'package:pos_terminal/features/tables/ui/floor_viewport.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// Tables held by a drag: `by` is how far from their places they would
/// land, `clear` whether all of them can.
typedef HeldTables = ({Set<String> keys, Offset by, bool clear});

/// A stamp held by a drag: `box` is the new table's, in the floor's own
/// pixels (on its landing place over the floor, under the finger
/// elsewhere); `at` is that place on the board, null off the floor.
typedef HeldStamp = ({
  api.TableShapeValue shape,
  Rect box,
  Offset? at,
  bool clear,
});

/// The floor editor's one-finger gestures (slice T9g; the prototype's
/// `P30`): a tap picks, a drag moves a table or draws a box, the Hand tool
/// pans, a stamp is tapped or dragged onto the floor. The floor's
/// listener and the stamps' hand their pointers here, all positions in
/// the floor's own pixels. A second finger drops whatever the first began:
/// the pinch is [FloorViewport]'s.
///
/// What a drag would do is in the notifiers, to draw; the draft changes
/// when the finger lifts.
class EditorGestures {
  new({
    required this.view,
    required this.editor,
    required this.edit,
    required this.change,
  });

  /// A move shorter than this, on screen, is a tap.
  static const double slop = 8;

  /// Tables line up within this far, on screen.
  static const double pull = 8;

  static const _doubleTap = Duration(milliseconds: 300);

  final FloorViewportController view;
  final FloorEditorState Function() editor;

  /// Runs an edit and toasts what it came to.
  final void Function(DraftResult Function(FloorDraft draft) edit) edit;

  /// Runs an edit that can't be refused.
  final void Function(FloorDraft Function(FloorDraft draft) change) change;

  final ValueNotifier<HeldTables?> held = ValueNotifier(null);
  final ValueNotifier<HeldStamp?> stamp = ValueNotifier(null);

  /// The box being drawn, and the tables it crosses.
  final ValueNotifier<Rect?> box = ValueNotifier(null);
  final ValueNotifier<Set<String>> crossed = ValueNotifier(const {});

  /// The lines a held table or stamp lines up on, in board coordinates.
  final ValueNotifier<List<FloorGuide>> guides = ValueNotifier(const []);

  final Set<int> _down = {};
  _Press? _press;

  /// The last tap on the bare floor, for a double tap.
  ({Duration at, Offset position})? _lastTap;

  FloorDraft get _draft => editor().draft;

  /// A finger on the floor.
  void floorDown(PointerDownEvent event) {
    view.stop();
    if (!_begin(event)) return;
    final table = _draft.tableAt(view.toBoard(event.localPosition));
    _press = _Press(event, event.localPosition, table: table);
  }

  /// A finger on the stamp [shape], at [position] on the floor.
  void stampDown(
    PointerDownEvent event,
    Offset position,
    api.TableShapeValue shape,
  ) {
    if (!_begin(event)) return;
    _press = _Press(event, position, shape: shape);
  }

  /// Whether [event] starts a press: the only finger down.
  bool _begin(PointerDownEvent event) {
    _down.add(event.pointer);
    if (_down.length == 1) return true;
    _drop();
    return false;
  }

  void move(PointerMoveEvent event, Offset position) {
    final press = _press;
    if (press == null || press.pointer != event.pointer) return;
    press.tracker.addPosition(event.timeStamp, position);
    if (!press.moved) {
      if ((position - press.from).distance < slop) return;
      press.moved = true;
      _startDrag(press);
    }
    switch (press.drag) {
      case _Drag.none:
        break;
      case _Drag.pan:
        view.panUpdate(position - press.last);
      case _Drag.tables:
        _holdTables(press, position);
      case _Drag.box:
        _drawBox(press, position);
      case _Drag.stamp:
        _holdStamp(press, position);
    }
    press.last = position;
  }

  void up(PointerUpEvent event, Offset position) {
    _down.remove(event.pointer);
    final press = _press;
    if (press == null || press.pointer != event.pointer) return;
    _press = null;
    if (!press.moved) {
      _clear();
      _tap(press, event.timeStamp);
      return;
    }
    final held = this.held.value;
    final stamp = this.stamp.value;
    final crossed = this.crossed.value;
    _clear();
    switch (press.drag) {
      case _Drag.none:
        break;
      case _Drag.pan:
        view.panEnd(press.tracker.getVelocity().pixelsPerSecond);
      case _Drag.tables:
        if (held != null) {
          edit((draft) => draft.moveBy(held.keys, held.by.dx, held.by.dy));
        }
      case _Drag.box:
        change((draft) => draft.pickMany(crossed));
      case _Drag.stamp:
        if (stamp?.at case final at?) {
          edit((draft) => draft.dropAt(stamp!.shape, at.dx, at.dy));
        }
    }
  }

  void cancel(PointerCancelEvent event) {
    _down.remove(event.pointer);
    if (_press?.pointer == event.pointer) _drop();
  }

  /// The stamp [shape] tapped: the table goes near the view's middle.
  void addNear(api.TableShapeValue shape) {
    final middle = view.toBoard(view.middle());
    edit((draft) => draft.addNear(shape, middle.dx, middle.dy));
  }

  void dispose() {
    held.dispose();
    stamp.dispose();
    box.dispose();
    crossed.dispose();
    guides.dispose();
  }

  /// Ends the press with nothing done.
  void _drop() {
    final press = _press;
    _press = null;
    _clear();
    // Springs back if it was pulled past an edge; a pinch takes over from
    // wherever it is.
    if (press?.drag == _Drag.pan) view.panEnd(Offset.zero);
  }

  void _clear() {
    held.value = null;
    stamp.value = null;
    box.value = null;
    crossed.value = const {};
    guides.value = const [];
  }

  void _tap(_Press press, Duration at) {
    if (press.shape case final shape?) {
      addNear(shape);
      return;
    }
    if (press.table case final table?) {
      _lastTap = null;
      edit((draft) => draft.pickOne(table.key));
      return;
    }
    final last = _lastTap;
    if (last != null &&
        at - last.at <= _doubleTap &&
        (press.from - last.position).distance <= 24) {
      _lastTap = null;
      view.doubleTapAt(press.from);
      return;
    }
    _lastTap = (at: at, position: press.from);
    change((draft) => draft.clearPick());
  }

  void _startDrag(_Press press) {
    final draft = _draft;
    final table = press.table;
    if (press.shape != null) {
      press.drag = _Drag.stamp;
    } else if (editor().tool == EditorTool.hand) {
      press.drag = _Drag.pan;
      view.panStart();
    } else if (table == null) {
      press.drag = _Drag.box;
    } else if (!draft.isLocked(table.key)) {
      press.drag = _Drag.tables;
      // A table that is not picked is, as its drag starts; one of a group
      // takes the group with it.
      if (!draft.pick.keys.contains(table.key)) {
        edit((draft) => draft.pickOne(table.key));
      }
      press.keys = _draft.pick.keys.toSet();
    }
  }

  void _holdTables(_Press press, Offset position) {
    final draft = _draft;
    final grabbed = press.table!.rect;
    final others = draft.othersThan(press.keys);
    final at = FloorGeometry.landing(
      others,
      grabbed.shift((position - press.from) / view.view.zoom),
      pull / view.view.zoom,
    );
    final by = at - grabbed.topLeft;
    final last = held.value;
    if (last != null && last.by == by) return;
    held.value = (
      keys: press.keys,
      by: by,
      clear: draft.fitsMoved(press.keys, by.dx, by.dy),
    );
    guides.value = FloorGeometry.guides(others, at & grabbed.size);
  }

  void _drawBox(_Press press, Offset position) {
    final drawn = Rect.fromPoints(press.from, position);
    box.value = drawn;
    final now = _draft.crossing(
      Rect.fromPoints(
        view.toBoard(drawn.topLeft),
        view.toBoard(drawn.bottomRight),
      ),
    );
    if (!setEquals(now, crossed.value)) crossed.value = now;
  }

  void _holdStamp(_Press press, Offset position) {
    final shape = press.shape!;
    final size = FloorBoard.tableSize(shape, 0);
    final zoom = view.view.zoom;
    final overFloor =
        position.dx >= 0 &&
        position.dx < view.safe.right &&
        position.dy >= 0 &&
        position.dy < view.safe.bottom + FloorBoard.foot;
    if (!overFloor) {
      stamp.value = (
        shape: shape,
        box: Rect.fromCenter(
          center: position,
          width: size.width * zoom,
          height: size.height * zoom,
        ),
        at: null,
        clear: true,
      );
      guides.value = const [];
      return;
    }
    final others = _draft.othersThan(const {});
    final at = FloorGeometry.landing(
      others,
      (view.toBoard(position) - size.center(Offset.zero)) & size,
      pull / zoom,
    );
    if (stamp.value?.at == at) return;
    stamp.value = (
      shape: shape,
      box: view.toScreen(at) & (size * zoom),
      at: at,
      clear: FloorGeometry.fits(at & size, others),
    );
    guides.value = FloorGeometry.guides(others, at & size);
  }
}

/// What a press turned into.
enum _Drag { none, pan, tables, box, stamp }

/// One finger, from down to up.
class _Press {
  new(PointerDownEvent event, this.from, {this.table, this.shape})
    : pointer = event.pointer,
      last = from,
      tracker = VelocityTracker.withKind(event.kind)
        ..addPosition(event.timeStamp, from);

  final int pointer;
  final Offset from;
  final DraftTable? table;
  final api.TableShapeValue? shape;
  final VelocityTracker tracker;
  Offset last;
  bool moved = false;
  _Drag drag = _Drag.none;

  /// The tables a [_Drag.tables] holds.
  Set<String> keys = const {};
}

/// The guides under the tables (`.k30-gd`): 1 px dashed lines, 8 past the
/// outer tables, drawn in the floor's pixels.
class GuidesPainter extends CustomPainter {
  new({required this.guides, required this.view, required this.colour})
    : super(repaint: Listenable.merge([guides, view]));

  final ValueListenable<List<FloorGuide>> guides;
  final FloorViewportController view;
  final Color colour;

  static const double _past = 8;

  /// A browser's dashes on a 1 px line.
  static const double _dash = 3;
  static const double _gap = 2;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = colour
      ..strokeWidth = 1;
    for (final guide in guides.value) {
      Offset point(double along) => view.toScreen(
        guide.vertical ? Offset(guide.at, along) : Offset(along, guide.at),
      );
      final a = point(guide.start);
      final b = point(guide.end);
      final (from, to, across) = guide.vertical
          ? (a.dy - _past, b.dy + _past, a.dx.roundToDouble() + .5)
          : (a.dx - _past, b.dx + _past, a.dy.roundToDouble() + .5);
      for (var at = from; at < to; at += _dash + _gap) {
        final end = at + _dash < to ? at + _dash : to;
        canvas.drawLine(
          guide.vertical ? Offset(across, at) : Offset(at, across),
          guide.vertical ? Offset(across, end) : Offset(end, across),
          paint,
        );
      }
    }
  }

  @override
  bool shouldRepaint(GuidesPainter old) =>
      old.guides != guides || old.view != view || old.colour != colour;
}

/// The box drawn over the floor to pick several tables (`.k30-marq`).
class PickBoxPainter extends CustomPainter {
  new({required this.box, required this.colour}) : super(repaint: box);

  final ValueListenable<Rect?> box;
  final Color colour;

  @override
  void paint(Canvas canvas, Size size) {
    final rect = box.value;
    if (rect == null) return;
    final edge = RRect.fromRectAndRadius(
      rect.deflate(.5),
      const ui.Radius.circular(2),
    );
    canvas
      ..drawRRect(edge, Paint()..color = colour.withValues(alpha: .08))
      ..drawRRect(
        edge,
        Paint()
          ..color = colour
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1,
      );
  }

  @override
  bool shouldRepaint(PickBoxPainter old) =>
      old.box != box || old.colour != colour;
}

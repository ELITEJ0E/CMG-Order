import 'dart:async';
import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/foundation.dart';
import 'package:flutter/scheduler.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';

/// The floor's view (zoom and pan) and every way it moves: the pill's
/// steps and Fit, a pan with soft edges, a flick's glide, a pinch, a
/// double tap. [FloorViewport] drives it from its own gestures; the floor
/// editor (T9g) calls the same methods from its pointer listener.
///
/// The view is the viewport's while it is laid out; it is written back to
/// [floorCamerasProvider] under the viewport's key each time it comes to
/// rest.
class FloorViewportController extends ChangeNotifier {
  FloorCamera? _view;
  final ValueNotifier<bool> _far = ValueNotifier(false);
  final ValueNotifier<double?> _farZoom = ValueNotifier(null);

  Rect _safe = Rect.zero;
  List<Rect> _tables = const [];
  Rect _content = FloorCameraMath.content(const []);

  TickerProvider? _vsync;
  Ticker? _ticker;
  bool Function()? _reducedMotion;
  void Function(FloorCamera view)? _onRest;

  /// The view; 100 % at the board's top left before the first layout.
  FloorCamera get view => _view ?? const FloorCamera(1, 0, 0);

  /// Whether the viewport has laid out and placed its first view.
  bool get ready => _view != null;

  /// Zoomed out below 60 %: tiles show their names only.
  ValueListenable<bool> get far => _far;

  /// The zoom while [far], else null: far tiles keep their names a set
  /// size on screen, so they follow every zoom change there.
  ValueListenable<double?> get farZoom => _farZoom;

  /// Where tables may show, in viewport coordinates.
  Rect get safe => _safe;

  /// What a pan keeps in reach, in board coordinates.
  Rect get content => _content;

  Offset toBoard(Offset screen) => view.toBoard(screen);
  Offset toScreen(Offset board) => view.toScreen(board);

  /// The middle of the safe area (the prototype's `vpMid30`).
  Offset middle() => _safe.center;

  /// The view at its Fit.
  FloorCamera get fitView => FloorCameraMath.fit(_safe, _tables);

  /// Eases to the Fit.
  void fit() => _animateTo(fitView);

  /// One zoom step in ([direction] > 0) or out, round [anchor] (default
  /// the safe area's middle).
  void step(int direction, {Offset? anchor}) => _animateTo(
    FloorCameraMath.step(view, direction, _safe, _content, anchor: anchor),
  );

  /// Puts [camera] on at once, clamped.
  void jumpTo(FloorCamera camera) {
    _stop();
    _set(FloorCameraMath.clamp(_safe, _content, camera));
    _rest();
  }

  /// Pans the least that brings every one of [rects] (board coordinates)
  /// into the safe area, 16 clear; zooms out to Fit them when they can't
  /// all show at this zoom.
  void reveal(List<Rect> rects) {
    if (rects.isEmpty || !ready) return;
    final box = rects
        .skip(1)
        .fold(rects.first, (b, r) => b.expandToInclude(r))
        .inflate(16);
    final v = view;
    final screen = Rect.fromPoints(
      v.toScreen(box.topLeft),
      v.toScreen(box.bottomRight),
    );
    if (screen.width > _safe.width || screen.height > _safe.height) {
      _animateTo(FloorCameraMath.fit(_safe, rects));
      return;
    }
    double shift(double lo, double hi, double safeLo, double safeHi) =>
        lo < safeLo ? safeLo - lo : (hi > safeHi ? safeHi - hi : 0);
    final dx = shift(screen.left, screen.right, _safe.left, _safe.right);
    final dy = shift(screen.top, screen.bottom, _safe.top, _safe.bottom);
    if (dx == 0 && dy == 0) return;
    _animateTo(FloorCamera(v.zoom, v.x + dx, v.y + dy));
  }

  // Pan: the floor follows the finger, with growing resistance past the
  // clamp range (at most 120 px), and springs back on release.
  Offset _raw = Offset.zero;

  void panStart() {
    _stop();
    _raw = Offset(view.x, view.y);
  }

  void panUpdate(Offset delta) {
    _raw += delta;
    final (xLo, xHi, yLo, yHi) = _range(view.zoom);
    _set(
      FloorCamera(
        view.zoom,
        _rubber(_raw.dx, xLo, xHi),
        _rubber(_raw.dy, yLo, yHi),
      ),
    );
  }

  /// Ends a pan; [velocity] in px per second: a flick glides on.
  void panEnd(Offset velocity) {
    final v = velocity / 1000;
    if (v.distance < .05 || _reducedMotion?.call() == true) {
      _settle();
      return;
    }
    _glide(v);
  }

  // Pinch: zoom round the fingers' midpoint, kept within 25–200 %.
  FloorCamera? _pinchFrom;
  Offset _pinchFocal = Offset.zero;

  void pinchStart(Offset focal) {
    _stop();
    _pinchFrom = view;
    _pinchFocal = focal;
  }

  void pinchUpdate(double scale, Offset focal) {
    final from = _pinchFrom;
    if (from == null) return;
    final z = (from.zoom * scale).clamp(FloorBoard.minZoom, FloorBoard.maxZoom);
    final k = z / from.zoom;
    _set(
      FloorCameraMath.clamp(
        _safe,
        _content,
        FloorCamera(
          z,
          focal.dx - (_pinchFocal.dx - from.x) * k,
          focal.dy - (_pinchFocal.dy - from.y) * k,
        ),
      ),
    );
  }

  void pinchEnd() {
    _pinchFrom = null;
    _settle();
  }

  /// A double tap on the floor at [position]: one step in round it; at
  /// 200 %, back to Fit.
  void doubleTapAt(Offset position) {
    if (view.percent >= 200) {
      fit();
    } else {
      step(1, anchor: position);
    }
  }

  /// Stops any animation where it is (a touch on the floor).
  void stop() {
    if (_tick != null) {
      _stop();
      _rest();
    }
  }

  // The viewport's side.

  void _attach({
    required TickerProvider vsync,
    required bool Function() reducedMotion,
    required void Function(FloorCamera view) onRest,
  }) {
    _vsync = vsync;
    _reducedMotion = reducedMotion;
    _onRest = onRest;
  }

  void _detach() {
    _tick = null;
    _ticker?.dispose();
    _ticker = null;
    _vsync = null;
    _onRest = null;
    _reducedMotion = null;
  }

  /// Takes the viewport's geometry; [initial] is the view to show when
  /// none is shown yet ([reset] drops the current one: another view key).
  void _layout({
    required Rect safe,
    required List<Rect> tables,
    required Rect content,
    FloorCamera? initial,
    bool reset = false,
  }) {
    final before = _view;
    final moved = safe != _safe || content != _content;
    _safe = safe;
    _tables = tables;
    _content = content;
    if (reset || _view == null) {
      _stop();
      _view = FloorCameraMath.clamp(safe, content, initial ?? fitView);
    } else if (moved && _tick == null) {
      _view = FloorCameraMath.clamp(safe, content, _view!);
    }
    if (_view == before) return;
    // The zoom pill and the tiles were built before this layout, and can't
    // be told during it.
    SchedulerBinding.instance.addPostFrameCallback((_) {
      final view = _view;
      if (_vsync == null || view == null) return;
      _flags(view);
      notifyListeners();
    });
  }

  (double, double, double, double) _range(double z) {
    double lo(double a, double b) => math.min(a, b);
    double hi(double a, double b) => math.max(a, b);
    final xa = _safe.left - _content.left * z;
    final xb = _safe.right - _content.right * z;
    final ya = _safe.top - _content.top * z;
    final yb = _safe.bottom - _content.bottom * z;
    return (lo(xa, xb), hi(xa, xb), lo(ya, yb), hi(ya, yb));
  }

  /// The prototype's `rb30`: past [lo] or [hi], the floor gives at most
  /// 120 px, harder the further it goes.
  static double _rubber(double value, double lo, double hi) {
    if (value < lo) return lo - 120 * (1 - 1 / ((lo - value) * .55 / 120 + 1));
    if (value > hi) return hi + 120 * (1 - 1 / ((value - hi) * .55 / 120 + 1));
    return value;
  }

  void _set(FloorCamera camera) {
    if (camera == _view) return;
    _view = camera;
    _flags(camera);
    notifyListeners();
  }

  void _flags(FloorCamera camera) {
    _far.value = camera.far;
    _farZoom.value = camera.far ? camera.zoom : null;
  }

  void _rest() {
    final view = _view;
    if (view != null) _onRest?.call(view);
  }

  void _stop() {
    _tick = null;
    _ticker?.stop();
  }

  bool Function(Duration elapsed)? _tick;
  VoidCallback? _done;

  /// Runs [tick] each frame while it answers true, then [done] (default:
  /// the view rests).
  void _run(bool Function(Duration elapsed) tick, {VoidCallback? done}) {
    _stop();
    final vsync = _vsync;
    if (vsync == null) return;
    final ticker = _ticker ??= vsync.createTicker(_onTick);
    _tick = tick;
    _done = done ?? _rest;
    ticker.start();
  }

  void _onTick(Duration elapsed) {
    final tick = _tick;
    if (tick == null || tick(elapsed)) return;
    final done = _done;
    _stop();
    done?.call();
  }

  /// Springs back inside the clamp range (240 ms), then rests.
  void _settle() {
    final target = FloorCameraMath.clamp(_safe, _content, view);
    if (target == view) {
      _rest();
      return;
    }
    _ease(view, target, const Duration(milliseconds: 240));
  }

  /// Eases to [target] in 200 ms, the zoom in log space round the point
  /// both views share; at once under reduced motion.
  void _animateTo(FloorCamera target) {
    final to = FloorCameraMath.clamp(_safe, _content, target);
    if (_vsync == null || _reducedMotion?.call() == true) {
      _stop();
      _set(to);
      _rest();
      return;
    }
    _ease(view, to, const Duration(milliseconds: 200));
  }

  void _ease(FloorCamera from, FloorCamera to, Duration duration) {
    if (from == to) {
      _stop();
      _rest();
      return;
    }
    final ms = duration.inMicroseconds / 1000;
    _run((elapsed) {
      final double t = math.min(1, elapsed.inMicroseconds / 1000 / ms);
      final e = Curves.easeOutCubic.transform(t);
      _set(t >= 1 ? to : _between(from, to, e));
      return t < 1;
    });
  }

  /// The view [e] of the way from [a] to [b]: with the zoom changing, the
  /// zoom goes in log space and the board point both views put at the same
  /// place stays there; else a straight pan.
  static FloorCamera _between(FloorCamera a, FloorCamera b, double e) {
    if ((a.zoom - b.zoom).abs() < 1e-9) {
      return FloorCamera(
        a.zoom,
        ui.lerpDouble(a.x, b.x, e)!,
        ui.lerpDouble(a.y, b.y, e)!,
      );
    }
    final z = a.zoom * math.pow(b.zoom / a.zoom, e);
    // The screen point p with (p − a.x) / a.zoom == (p − b.x) / b.zoom.
    double fixed(double pa, double pb) =>
        (pb * a.zoom - pa * b.zoom) / (a.zoom - b.zoom);
    final px = fixed(a.x, b.x);
    final py = fixed(a.y, b.y);
    final k = z / a.zoom;
    return FloorCamera(z, px - (px - a.x) * k, py - (py - a.y) * k);
  }

  /// A flick: keeps the finger's speed ([velocity], px per ms) and slows,
  /// much faster once past an edge, then springs back.
  void _glide(Offset velocity) {
    var v = velocity;
    var last = Duration.zero;
    _run((elapsed) {
      final dt = (elapsed - last).inMicroseconds / 1000;
      last = elapsed;
      if (dt <= 0) return true;
      final (xLo, xHi, yLo, yHi) = _range(view.zoom);
      var x = view.x + v.dx * dt;
      var y = view.y + v.dy * dt;
      x = x.clamp(xLo - 120, xHi + 120);
      y = y.clamp(yLo - 120, yHi + 120);
      final out = x < xLo || x > xHi || y < yLo || y > yHi;
      v *= math.exp(-dt / (out ? 90 / 24 : 90));
      _set(FloorCamera(view.zoom, x, y));
      return v.distance >= .02;
    }, done: _settle);
  }

  @override
  void dispose() {
    _detach();
    _far.dispose();
    _farZoom.dispose();
    super.dispose();
  }
}

/// How the viewport treats one finger.
enum FloorTouch {
  /// A drag pans, a double tap zooms (the service floor).
  all,

  /// Two-finger pinch only: the caller handles one finger (the editor).
  pinchOnly,
}

/// The floor: the dotted fill and the board drawn through one transform,
/// its [children] `Positioned` in board coordinates inside a 1600 × 1100
/// `Stack` that paints outside itself (`Clip.none`). It clips to itself.
///
/// The view is [controller]'s, kept under [viewKey] in
/// [floorCamerasProvider]; the first time a key shows, it opens at its Fit
/// over [tables]. [content] is what a pan keeps in reach (default the
/// tables ± 24); [rightInset] keeps the right edge clear (the editor's
/// panel). [underlay] and [overlay] are drawn in viewport px under and
/// over the board.
class FloorViewport extends ConsumerStatefulWidget {
  const new({
    required this.controller,
    required this.viewKey,
    required this.tables,
    required this.children,
    this.content,
    this.rightInset = 0,
    this.underlay,
    this.overlay,
    this.fill = FloorViewport.serviceFill,
    this.dot = FloorViewport.serviceDot,
    this.dotRadius = 1.45,
    this.touch = FloorTouch.all,
    this.borderRadius = BorderRadius.zero,
    super.key,
  });

  /// The service floor's fill and dots.
  static const serviceFill = Color(0xFFF4F6FA);
  static const serviceDot = Color(0xFFC9D2E1);

  final FloorViewportController controller;
  final String viewKey;
  final List<Rect> tables;
  final List<Widget> children;
  final Rect? content;
  final double rightInset;
  final Widget? underlay;
  final Widget? overlay;
  final Color fill;
  final Color dot;

  /// The dot's drawn radius: the CSS's solid 1.2 px fading out by 1.7.
  final double dotRadius;
  final FloorTouch touch;
  final BorderRadius borderRadius;

  @override
  ConsumerState<FloorViewport> createState() => _FloorViewportState();
}

class _FloorViewportState extends ConsumerState<FloorViewport>
    with TickerProviderStateMixin {
  String? _laidOutKey;
  bool _pinching = false;

  /// The fingers on the floor, and where the first of them came down: a
  /// drag follows the finger from there, so the recogniser's slop is not
  /// lost (the floor stays under the finger, as the prototype's).
  final Set<int> _down = {};
  Offset? _downAt;
  Timer? _tapWindow;
  Offset? _lastTap;

  FloorViewportController get _controller => widget.controller;

  @override
  void initState() {
    super.initState();
    _attach();
  }

  @override
  void didUpdateWidget(FloorViewport old) {
    super.didUpdateWidget(old);
    if (old.controller != widget.controller) {
      old.controller._detach();
      _laidOutKey = null;
      _attach();
    }
  }

  void _attach() => _controller._attach(
    vsync: this,
    reducedMotion: () => mounted && MediaQuery.disableAnimationsOf(context),
    onRest: _keep,
  );

  /// Writes the view at rest back under its key.
  void _keep(FloorCamera view) {
    final key = _laidOutKey;
    if (key == null || !mounted) return;
    ref.read(floorCamerasProvider.notifier).put(key, view);
  }

  @override
  void dispose() {
    _tapWindow?.cancel();
    _controller._detach();
    super.dispose();
  }

  void _onScaleStart(ScaleStartDetails details) {
    _controller.stop();
    if (details.pointerCount >= 2) {
      _pinching = true;
      _controller.pinchStart(details.localFocalPoint);
    } else if (widget.touch == FloorTouch.all) {
      _pinching = false;
      _controller.panStart();
      final from = _downAt;
      if (from != null) _controller.panUpdate(details.localFocalPoint - from);
    }
  }

  void _onScaleUpdate(ScaleUpdateDetails details) {
    if (_pinching) {
      _controller.pinchUpdate(details.scale, details.localFocalPoint);
    } else if (widget.touch == FloorTouch.all) {
      _controller.panUpdate(details.focalPointDelta);
    }
  }

  void _onScaleEnd(ScaleEndDetails details) {
    if (_pinching) {
      _pinching = false;
      _controller.pinchEnd();
    } else if (widget.touch == FloorTouch.all) {
      _controller.panEnd(details.velocity.pixelsPerSecond);
    }
  }

  /// A tap on the floor (not on a table): two within 300 ms and 24 px are
  /// a double tap. Not a double-tap recogniser, which would hold up every
  /// table's tap.
  void _onTapUp(TapUpDetails details) {
    final at = details.localPosition;
    final last = _lastTap;
    if (_tapWindow?.isActive == true &&
        last != null &&
        (at - last).distance <= 24) {
      _tapWindow?.cancel();
      _lastTap = null;
      _controller.doubleTapAt(at);
      return;
    }
    _lastTap = at;
    _tapWindow?.cancel();
    _tapWindow = Timer(const Duration(milliseconds: 300), () {});
  }

  @override
  Widget build(BuildContext context) {
    ref.listen(floorCamerasProvider, (_, views) {
      final key = _laidOutKey;
      if (key == null) return;
      final kept = views[key];
      if (kept == null) {
        // Dropped: the next layout opens it at the Fit of the tables it then
        // has. This floor may be under another page (the editor, saving),
        // not laid out, with its tables about to change.
        setState(() => _laidOutKey = null);
      } else if (kept != _controller.view) {
        _controller.jumpTo(kept);
      }
    });
    return ClipRRect(
      borderRadius: widget.borderRadius,
      child: ColoredBox(
        color: widget.fill,
        child: LayoutBuilder(
          builder: (context, constraints) {
            final size = constraints.biggest;
            final safe = FloorCameraMath.safe(
              size,
              rightInset: widget.rightInset,
            );
            final content =
                widget.content ?? FloorCameraMath.content(widget.tables);
            final key = widget.viewKey;
            final fresh = key != _laidOutKey;
            _controller._layout(
              safe: safe,
              tables: widget.tables,
              content: content,
              initial: fresh ? ref.read(floorCamerasProvider)[key] : null,
              reset: fresh,
            );
            if (fresh) {
              _laidOutKey = key;
              final view = _controller.view;
              SchedulerBinding.instance.addPostFrameCallback((_) {
                if (mounted && _laidOutKey == key) _keep(view);
              });
            }
            return Listener(
              onPointerDown: (event) {
                if (_down.isEmpty) _downAt = event.localPosition;
                _down.add(event.pointer);
              },
              onPointerUp: (event) => _down.remove(event.pointer),
              onPointerCancel: (event) => _down.remove(event.pointer),
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onScaleStart: _onScaleStart,
                onScaleUpdate: _onScaleUpdate,
                onScaleEnd: _onScaleEnd,
                onTapUp: widget.touch == FloorTouch.all ? _onTapUp : null,
                child: Stack(
                  children: [
                    Positioned.fill(
                      child: CustomPaint(
                        painter: _DotsPainter(
                          controller: _controller,
                          color: widget.dot,
                          radius: widget.dotRadius,
                        ),
                      ),
                    ),
                    if (widget.underlay != null)
                      Positioned.fill(child: widget.underlay!),
                    // The board's own size, so a hit far out on it still
                    // lands: the viewport's points are inside it.
                    Positioned(
                      left: 0,
                      top: 0,
                      width: FloorBoard.width,
                      height: FloorBoard.height,
                      child: ListenableBuilder(
                        listenable: _controller,
                        builder: (context, child) {
                          final v = _controller.view;
                          return Transform(
                            transform: Matrix4.identity()
                              ..translateByDouble(v.x, v.y, 0, 1)
                              ..scaleByDouble(v.zoom, v.zoom, 1, 1),
                            child: child,
                          );
                        },
                        child: Stack(
                          clipBehavior: Clip.none,
                          children: widget.children,
                        ),
                      ),
                    ),
                    if (widget.overlay != null)
                      Positioned.fill(child: widget.overlay!),
                  ],
                ),
              ),
            );
          },
        ),
      ),
    );
  }
}

/// The floor's dots: the same size at every zoom, [FloorCameraMath.dotPitch]
/// apart, on the board's grid.
class _DotsPainter extends CustomPainter {
  new({required this.controller, required this.color, required this.radius})
    : super(repaint: controller);

  final FloorViewportController controller;
  final Color color;
  final double radius;

  @override
  void paint(Canvas canvas, Size size) {
    final v = controller.view;
    final pitch = FloorCameraMath.dotPitch(v.zoom);
    if (pitch < 4) return;
    double first(double origin) => origin - (origin / pitch).floor() * pitch;
    final x0 = first(v.x);
    final y0 = first(v.y);
    final points = <Offset>[
      for (var y = y0; y < size.height + radius; y += pitch)
        for (var x = x0; x < size.width + radius; x += pitch) Offset(x, y),
    ];
    canvas.drawPoints(
      ui.PointMode.points,
      points,
      Paint()
        ..color = color
        ..strokeWidth = radius * 2
        ..strokeCap = StrokeCap.round,
    );
  }

  @override
  bool shouldRepaint(_DotsPainter old) =>
      old.color != color ||
      old.radius != radius ||
      old.controller != controller;
}

/// The floor's zoom pill (`.k30-zoom`): − , the zoom in percent, +, a
/// divider and Fit. − at 25 % and + at 200 % stay enabled (they do
/// nothing).
class FloorZoomPill extends StatelessWidget {
  const new({required this.controller, super.key});

  final FloorViewportController controller;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final label = tokens.text.xs.bold.body.tabular.copyWith(color: c.inkMuted);
    return Semantics(
      container: true,
      label: l10n.tablesZoom,
      child: FloorFloat(
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            _PillButton(
              label: l10n.tablesZoomOut,
              onTap: () => controller.step(-1),
              child: Icon(LucideIcons.minus, size: 16, color: c.ink),
            ),
            const SizedBox(width: 2),
            ConstrainedBox(
              constraints: const BoxConstraints(minWidth: 48),
              child: ListenableBuilder(
                listenable: controller,
                builder: (context, _) => Text(
                  l10n.tablesZoomPercent(controller.view.percent),
                  textAlign: TextAlign.center,
                  style: label,
                ),
              ),
            ),
            const SizedBox(width: 2),
            _PillButton(
              label: l10n.tablesZoomIn,
              onTap: () => controller.step(1),
              child: Icon(LucideIcons.plus, size: 16, color: c.ink),
            ),
            const SizedBox(width: 2),
            Container(
              width: 1,
              height: 24,
              margin: const EdgeInsets.symmetric(horizontal: 2),
              color: FloorFloat.edge,
            ),
            const SizedBox(width: 2),
            _PillButton(
              label: l10n.tablesFit,
              padding: 12,
              onTap: controller.fit,
              child: Text(
                l10n.tablesFit,
                style: tokens.text.xs.bold.body.copyWith(color: c.ink),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// A floating box over the floor (the zoom pill, the area switch, the Key):
/// white, a 1px edge, radius 14, padding 4, a soft shadow.
class FloorFloat extends StatelessWidget {
  const new({
    required this.child,
    this.padding = const EdgeInsets.all(4),
    this.shadowAlpha = .25,
    super.key,
  });

  static const edge = Color(0xFFDCE2EE);

  final Widget child;
  final EdgeInsets padding;
  final double shadowAlpha;

  @override
  // A Container: its padding counts the 1px edge, as CSS's border does.
  Widget build(BuildContext context) => Container(
    padding: padding,
    decoration: BoxDecoration(
      color: const Color(0xFFFFFFFF),
      borderRadius: BorderRadius.circular(14),
      border: Border.all(color: edge),
      boxShadow: [
        BoxShadow(
          color: const Color(0xFF0F172A).withValues(alpha: shadowAlpha),
          offset: const Offset(0, 10),
          blurRadius: 24,
          spreadRadius: -10,
        ),
      ],
    ),
    child: child,
  );
}

class _PillButton extends StatelessWidget {
  const new({
    required this.label,
    required this.onTap,
    required this.child,
    this.padding,
  });

  final String label;
  final VoidCallback onTap;
  final Widget child;

  /// Horizontal padding; null for a 40 × 40 square.
  final double? padding;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: label,
    excludeSemantics: true,
    child: GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Container(
        height: 40,
        width: padding == null ? 40 : null,
        padding: padding == null
            ? null
            : EdgeInsets.symmetric(horizontal: padding!),
        alignment: Alignment.center,
        child: child,
      ),
    ),
  );
}

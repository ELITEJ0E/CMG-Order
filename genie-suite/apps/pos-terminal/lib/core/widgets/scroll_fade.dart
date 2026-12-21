import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// Fades the last [extent] of a scrolling [child] to transparent while
/// there is more below (the prototype's `.k50-more`: the ticket's lines and
/// the category rail), so a cut-off row reads as "scroll for more".
class ScrollFade extends StatefulWidget {
  const new({
    required this.child,
    super.key,
    this.extent = 36,
    this.shadow = false,
  });

  /// A scrollable, or a widget with one inside.
  final Widget child;
  final double extent;

  /// Lays a soft grey shadow over the foot in place of fading it out (the
  /// availability table's, f14).
  final bool shadow;

  @override
  State<ScrollFade> createState() => _ScrollFadeState();
}

class _ScrollFadeState extends State<ScrollFade> {
  bool _more = false;

  bool _update(ScrollMetrics metrics) {
    if (metrics.axis != Axis.vertical) return false;
    final more = metrics.extentAfter > 0.5;
    if (more != _more) setState(() => _more = more);
    return false;
  }

  @override
  Widget build(BuildContext context) {
    final child = NotificationListener<ScrollMetricsNotification>(
      onNotification: (n) => _update(n.metrics),
      child: NotificationListener<ScrollUpdateNotification>(
        onNotification: (n) => _update(n.metrics),
        child: widget.child,
      ),
    );
    if (widget.shadow) {
      return Stack(
        children: [
          Positioned.fill(child: child),
          Positioned(
            left: 0,
            right: 0,
            bottom: 0,
            height: widget.extent,
            child: IgnorePointer(
              child: DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [
                      const Color(0x000F172A),
                      Color(_more ? 0x1A0F172A : 0x000F172A),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      );
    }
    // Always the mask, so the scrollable below keeps its state; with
    // nothing more below it is opaque all the way down.
    return ShaderMask(
      blendMode: BlendMode.dstIn,
      shaderCallback: (bounds) {
        final stop = bounds.height <= 0
            ? 0.0
            : (1 - widget.extent / bounds.height).clamp(0.0, 1.0);
        return LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [
            const Color(0xFF000000),
            Color(_more ? 0x00000000 : 0xFF000000),
          ],
          stops: [stop, 1],
        ).createShader(bounds);
      },
      child: child,
    );
  }
}

/// Fades [extent] of a sideways-scrolling [child] into the white it is on, on
/// each side that has more. Its items may paint [overhang] past its edges (a
/// ring round one), where the child's own clip is off.
class SideFade extends StatefulWidget {
  const new({
    required this.child,
    super.key,
    this.extent = 40,
    this.overhang = 0,
  });

  final Widget child;
  final double extent;
  final double overhang;

  @override
  State<SideFade> createState() => _SideFadeState();
}

class _SideFadeState extends State<SideFade> {
  bool _before = false;
  bool _after = false;

  bool _update(ScrollMetrics metrics) {
    // Not a list scrolling down inside it.
    if (metrics.axis != Axis.horizontal) return false;
    final before = metrics.extentBefore > .5;
    final after = metrics.extentAfter > .5;
    if (before != _before || after != _after) {
      setState(() {
        _before = before;
        _after = after;
      });
    }
    return false;
  }

  @override
  Widget build(BuildContext context) {
    final white = PosTokens.of(context).colors.surface;
    final overhang = widget.overhang;
    final width = widget.extent + overhang;
    Widget fade(AlignmentGeometry from, AlignmentGeometry to) => IgnorePointer(
      child: SizedBox(
        width: width,
        child: DecoratedBox(
          decoration: BoxDecoration(
            gradient: LinearGradient(
              begin: from,
              end: to,
              colors: [white, white, white.withValues(alpha: 0)],
              // White over what hangs past the edge.
              stops: [0, overhang / width, 1],
            ),
          ),
        ),
      ),
    );
    return NotificationListener<ScrollMetricsNotification>(
      onNotification: (n) => _update(n.metrics),
      child: NotificationListener<ScrollUpdateNotification>(
        onNotification: (n) => _update(n.metrics),
        child: Stack(
          clipBehavior: overhang == 0 ? Clip.hardEdge : Clip.none,
          children: [
            if (overhang == 0)
              widget.child
            else
              ClipRect(clipper: _Overhang(overhang), child: widget.child),
            if (_before)
              Positioned(
                left: -overhang,
                top: -overhang,
                bottom: -overhang,
                child: fade(Alignment.centerLeft, Alignment.centerRight),
              ),
            if (_after)
              Positioned(
                right: -overhang,
                top: -overhang,
                bottom: -overhang,
                child: fade(Alignment.centerRight, Alignment.centerLeft),
              ),
          ],
        ),
      ),
    );
  }
}

/// Clips [by] past a box's edges.
class _Overhang extends CustomClipper<Rect> {
  const new(this.by);

  final double by;

  @override
  Rect getClip(Size size) => (Offset.zero & size).inflate(by);

  @override
  bool shouldReclip(_Overhang oldClipper) => oldClipper.by != by;
}

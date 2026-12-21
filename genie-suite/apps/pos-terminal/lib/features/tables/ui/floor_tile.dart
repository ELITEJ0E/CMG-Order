import 'dart:math' as math;

import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/move_merge_session.dart';
import 'package:pos_terminal/features/tables/domain/table_display.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// A table on the floor (`.k-ft.k30-t`), at its place and size on the
/// board: free (name, seats), seated or billed (name, the Bill or 1h+
/// badge, the [display] values, the dining-time ring); in the [far] view,
/// the name only. While Move or Merge picks tables, [pick] rings it or fades
/// it.
class FloorTile extends StatelessWidget {
  const new({
    required this.table,
    required this.display,
    required this.now,
    required this.far,
    required this.zoom,
    this.pick = TilePick.none,
    this.onTap,
    super.key,
  });

  final FloorTableView table;

  /// What the tile shows besides the name, in order (Table display).
  final List<TableDisplay> display;
  final DateTime now;
  final bool far;

  /// The board's zoom: the far view keeps its name and edge a set size on
  /// screen.
  final double zoom;

  /// Its place in Move or Merge's picking (`.k30-picking`): a table to pick
  /// has a ring in place of its shadow, a picked one an accent ring and a
  /// halo; one that can't be picked is faded and takes no tap.
  final TilePick pick;
  final VoidCallback? onTap;

  // The tiles' colours (the prototype's `.k-ft`, v0.8).
  static const freeEdge = Color(0xFFDCE3F0);
  static const seatedEdge = Color(0xFFC8D1E2);
  static const billedFill = Color(0xFFEEFAF5);
  static const billedEdge = Color(0xFF6ED4B0);
  static const over = Color(0xFFBE123C);
  static const ringTrack = Color(0x140F172A);
  static const ringFresh = Color(0xFF64748B);
  static const ringMid = Color(0xFFF59E0B);
  static const ringOver = Color(0xFFE11D48);

  @override
  Widget build(BuildContext context) {
    final size = FloorBoard.tableSize(table.shape, table.rotation);
    final circle = table.shape == api.TableShapeValue.circle;
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final busy = !table.isFree;
    final billed = table.state == TableState.billed;
    final edgeWidth = far ? 1.5 / zoom : 1.5;
    final dining = table.diningTime(now);
    final band = DiningBand.of(dining);
    final ringed = pick == TilePick.pick || pick == TilePick.picked;

    final decoration = ShapeDecoration(
      color: billed ? billedFill : c.surface,
      shape: circle
          ? CircleBorder(
              side: BorderSide(color: _edge(billed, busy), width: edgeWidth),
            )
          : RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
              side: BorderSide(color: _edge(billed, busy), width: edgeWidth),
            ),
      // A ring takes the shadow's place (CSS's one `box-shadow`).
      shadows: busy && !ringed
          ? [
              BoxShadow(
                color: billed
                    ? const Color(0x33066B49)
                    : const Color(0x330F172A),
                offset: const Offset(0, 8),
                blurRadius: 20,
                spreadRadius: -12,
              ),
            ]
          : null,
    );

    final nameColour = billed ? c.positive : (busy ? c.ink : c.inkMuted);
    final Widget body;
    if (far) {
      body = TableName(
        table.name,
        least: TableName.leastFar / zoom,
        style: tokens.text.xs
            .lineHeight(1.2)
            .copyWith(
              fontSize: 13 / zoom,
              fontWeight: FontWeight.w800,
              color: nameColour,
            ),
      );
    } else {
      final name = TableName(
        table.name,
        style: tokens.text.lg.heavy
            .lineHeight(1)
            .copyWith(color: nameColour, letterSpacing: -.3),
      );
      final l10n = context.l10n;
      body = busy
          ? Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                name,
                const SizedBox(height: 2),
                for (final (i, shown) in display.take(2).indexed)
                  OneLine(
                    child: _value(context, shown, dining, band, first: i == 0),
                  ),
              ],
            )
          : Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                name,
                const SizedBox(height: 4),
                OneLine(
                  child: Text(
                    l10n.tablesSeats(table.seats),
                    maxLines: 1,
                    softWrap: false,
                    style: tokens.text.xs
                        .lineHeight(20 / 14)
                        .copyWith(color: c.inkSubtle),
                  ),
                ),
              ],
            );
    }

    final padding = far
        // A seated table's ring is mostly inside the edge.
        ? EdgeInsets.symmetric(horizontal: busy ? 5 + 1 / zoom : 3 / zoom)
        : busy
        ? const EdgeInsets.symmetric(vertical: 12, horizontal: 10)
        : const EdgeInsets.symmetric(vertical: 12, horizontal: 8);

    Widget tile = DecoratedBox(
      decoration: decoration,
      child: Padding(
        padding: padding + EdgeInsets.all(edgeWidth),
        child: Center(child: body),
      ),
    );
    if (busy) {
      tile = CustomPaint(
        foregroundPainter: DiningRingPainter(
          circle: circle,
          percent: DiningBand.ringPercent(dining),
          colour: switch (band) {
            DiningBand.fresh => ringFresh,
            DiningBand.mid => ringMid,
            DiningBand.over => ringOver,
          },
          stroke: far ? 9 : 4,
        ),
        child: tile,
      );
    }
    final badge = !far && busy
        ? (billed
              ? _Badge.bill(context)
              : band == DiningBand.over
              ? _Badge.longStay(context)
              : null)
        : null;

    Widget shown = GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          if (pick == TilePick.pick)
            TileRing(circle: circle, width: 2, colour: c.accentLine),
          if (pick == TilePick.picked) ...[
            TileRing(circle: circle, width: 8, colour: c.accentSoft),
            TileRing(circle: circle, width: 3, colour: c.accent),
          ],
          Positioned.fill(child: tile),
          // On a circle's rim at 45°; else its right edge 12 inside
          // the padding box and its middle on that box's top, both 1.5
          // inside the tile's edge.
          if (badge != null && circle)
            Positioned(
              left: size.width * .854,
              top: size.height * .146,
              child: FractionalTranslation(
                translation: const Offset(-.5, -.5),
                child: badge,
              ),
            )
          else if (badge != null)
            Positioned(right: 13.5, top: 1.5 - 13, child: badge),
        ],
      ),
    );
    // Only then: an opacity layer, even at 1, shifts the edges of a scaled
    // tile.
    if (pick == TilePick.dim) shown = Opacity(opacity: .4, child: shown);

    return Positioned(
      left: table.x.toDouble(),
      top: table.y.toDouble(),
      width: size.width,
      height: size.height,
      child: IgnorePointer(
        ignoring: pick == TilePick.dim,
        child: Semantics(
          button: true,
          enabled: pick == TilePick.none ? null : pick != TilePick.dim,
          selected: pick == TilePick.none ? null : pick == TilePick.picked,
          label: context.l10n.tileSemantics(table, display, now),
          excludeSemantics: true,
          child: shown,
        ),
      ),
    );
  }

  static Color _edge(bool billed, bool busy) =>
      billed ? billedEdge : (busy ? seatedEdge : freeEdge);

  Widget _value(
    BuildContext context,
    TableDisplay shown,
    Duration dining,
    DiningBand band, {
    required bool first,
  }) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final long = band == DiningBand.over && shown == TableDisplay.diningTime;
    final style = (first ? tokens.text.sm : tokens.text.xs).bold
        .lineHeight(20 / (first ? 16 : 14))
        .tabular
        .copyWith(
          color: long
              ? over
              : first
              ? c.ink
              : c.ink.withValues(alpha: .72),
        );
    return switch (shown) {
      TableDisplay.amount => Text(formatRinggit(table.amount), style: style),
      TableDisplay.diningTime => Text(l10n.diningTime(dining), style: style),
      TableDisplay.guests => Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(LucideIcons.user, size: 16, color: style.color),
          const SizedBox(width: 4),
          Text(
            l10n.tablesGuestsOfSeats(table.guests, table.seats),
            style: style,
          ),
        ],
      ),
    };
  }
}

/// A ring [width] wide outside a tile's edge, drawn under the tile, which
/// covers the rest of it. Its corners grow with it, as a CSS spread's do.
class TileRing extends StatelessWidget {
  const new({
    required this.circle,
    required this.width,
    required this.colour,
    super.key,
  });

  final bool circle;
  final double width;
  final Color colour;

  @override
  Widget build(BuildContext context) => Positioned.fill(
    left: -width,
    top: -width,
    right: -width,
    bottom: -width,
    child: DecoratedBox(
      decoration: ShapeDecoration(
        color: colour,
        shape: circle
            ? const CircleBorder()
            : RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(16 + width),
              ),
      ),
    ),
  );
}

/// A table's name on its tile: one line, scaled down to fit a narrow one, to
/// [least] at most; what is longer still ends in an ellipsis. The
/// prototype's names are at most 3 characters; Back Office takes 20.
class TableName extends StatelessWidget {
  const new(
    this.name, {
    required this.style,
    this.least = leastNear,
    super.key,
  });

  final String name;
  final TextStyle style;

  /// The smallest the name's letters get.
  final double least;

  /// [least] on the board.
  static const double leastNear = 12;

  /// [least] on screen in the far view (names only).
  static const double leastFar = 9;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) => OneLine(
      child: ConstrainedBox(
        constraints: BoxConstraints(
          maxWidth: constraints.maxWidth * style.fontSize! / least,
        ),
        child: Text(
          name,
          maxLines: 1,
          softWrap: false,
          overflow: TextOverflow.ellipsis,
          // A cut name is narrower than the room it was cut to; centred by
          // its own width. (textAlign would move every name a little.)
          textWidthBasis: TextWidthBasis.longestLine,
          style: style,
        ),
      ),
    ),
  );
}

/// A line on a tile, scaled down to fit a narrow one (slice T9c call C8).
class OneLine extends StatelessWidget {
  const new({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context) =>
      FittedBox(fit: BoxFit.scaleDown, child: child);
}

/// The Bill or 1h+ badge on a tile's top edge (`.k-ft-stage`), with a 2px
/// white ring.
class _Badge extends StatelessWidget {
  const new({
    required this.icon,
    required this.label,
    required this.fill,
    required this.ink,
    this.edge,
  });

  factory bill(BuildContext context) => _Badge(
    icon: LucideIcons.receiptText,
    label: context.l10n.tablesBill,
    fill: PosTokens.of(context).colors.positive,
    ink: const Color(0xFFFFFFFF),
  );

  factory longStay(BuildContext context) => _Badge(
    icon: LucideIcons.clock,
    label: context.l10n.tablesLongStay,
    fill: const Color(0xFFFDE3E9),
    ink: const Color(0xFFB01238),
    edge: const Color(0xFFFDA4AF),
  );

  final IconData icon;
  final String label;
  final Color fill;
  final Color ink;
  final Color? edge;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      height: 26,
      padding: const EdgeInsets.symmetric(horizontal: 8),
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(8),
        border: edge == null ? null : Border.all(color: edge!),
        boxShadow: const [BoxShadow(color: Color(0xFFFFFFFF), spreadRadius: 2)],
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 16, color: ink),
          const SizedBox(width: 4),
          Text(
            label,
            style: tokens.text.xs.bold.lineHeight(1).copyWith(color: ink),
          ),
        ],
      ),
    );
  }
}

/// The dining-time ring on a seated tile's edge (the prototype's `rim30`):
/// a [stroke] wide line whose centre runs 2 inside the tile's edge, a faint
/// track all round, and from the top centre, clockwise, [percent] % of it in
/// [colour] with round caps.
class DiningRingPainter extends CustomPainter {
  const new({
    required this.circle,
    required this.percent,
    required this.colour,
    this.stroke = 4,
  });

  final bool circle;
  final int percent;
  final Color colour;
  final double stroke;

  @override
  void paint(Canvas canvas, Size size) {
    final rect = (Offset.zero & size).deflate(2);
    final path = circle ? _circle(rect) : _rounded(rect, 14);
    canvas.drawPath(
      path,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = stroke
        ..strokeCap = StrokeCap.butt
        ..color = FloorTile.ringTrack,
    );
    final metric = path.computeMetrics().first;
    final part = metric.extractPath(0, metric.length * percent / 100);
    canvas.drawPath(
      part,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = stroke
        ..strokeCap = StrokeCap.round
        ..strokeJoin = StrokeJoin.round
        ..color = colour,
    );
  }

  /// A circle from its top, clockwise.
  static Path _circle(Rect rect) =>
      Path()..addArc(rect, -math.pi / 2, 2 * math.pi - 1e-6);

  /// A rounded rectangle from its top centre, clockwise.
  static Path _rounded(Rect r, double radius) {
    final k = math.min(radius, math.min(r.width, r.height) / 2);
    return Path()
      ..moveTo(r.center.dx, r.top)
      ..lineTo(r.right - k, r.top)
      ..arcToPoint(Offset(r.right, r.top + k), radius: Radius.circular(k))
      ..lineTo(r.right, r.bottom - k)
      ..arcToPoint(Offset(r.right - k, r.bottom), radius: Radius.circular(k))
      ..lineTo(r.left + k, r.bottom)
      ..arcToPoint(Offset(r.left, r.bottom - k), radius: Radius.circular(k))
      ..lineTo(r.left, r.top + k)
      ..arcToPoint(Offset(r.left + k, r.top), radius: Radius.circular(k))
      ..lineTo(r.center.dx, r.top);
  }

  @override
  bool shouldRepaint(DiningRingPainter old) =>
      old.circle != circle ||
      old.percent != percent ||
      old.colour != colour ||
      old.stroke != stroke;
}

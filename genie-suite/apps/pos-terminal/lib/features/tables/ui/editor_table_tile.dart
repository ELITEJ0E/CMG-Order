import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/ui/floor_tile.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// How a table is held in the floor editor.
enum EditorHold {
  none,

  /// Picked, or crossed by the box being drawn: an accent ring.
  picked,

  /// Under the finger: the ring, lifted.
  dragged,

  /// Under the finger where it can't land: crimson.
  blocked,
}

/// A table in the floor editor (`.k-ft.free.k30-et`), at its place on the
/// board moved by [by]: its name and seats, or "Occupied" with a lock while
/// it has an open order. It draws only; the editor's gestures take its
/// touches.
class EditorTableTile extends StatelessWidget {
  const new({
    required this.table,
    required this.locked,
    required this.farZoom,
    required this.onTap,
    this.hold = EditorHold.none,
    this.by = Offset.zero,
    super.key,
  });

  final DraftTable table;
  final bool locked;

  /// The board's zoom in the far view (names only), else null.
  final double? farZoom;
  final EditorHold hold;
  final Offset by;

  /// A screen reader's tap.
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final rect = table.rect.shift(by);
    final blocked = hold == EditorHold.blocked;
    final nameColour = blocked
        ? c.dangerInk
        : locked
        ? c.inkSubtle
        : c.inkMuted;
    final detail = locked
        ? l10n.floorEditorOccupied
        : l10n.tablesSeats(table.seats);

    final Widget body;
    if (farZoom case final zoom?) {
      body = Padding(
        padding: EdgeInsets.symmetric(horizontal: 4.5 / zoom),
        child: TableName(
          table.name,
          least: TableName.leastFar / zoom,
          style: tokens.text.xs.heavy
              .lineHeight(1.2)
              .copyWith(fontSize: 13 / zoom, color: nameColour),
        ),
      );
    } else {
      final small = tokens.text.xs
          .lineHeight(20 / 14)
          .copyWith(color: blocked ? c.dangerInk : c.inkSubtle);
      body = Padding(
        // The floor's free tile's, its edge included.
        padding: const EdgeInsets.symmetric(horizontal: 9.5),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TableName(
              table.name,
              style: _nameStyle(tokens).copyWith(color: nameColour),
            ),
            const SizedBox(height: 4),
            OneLine(
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (locked) ...[
                    Icon(LucideIcons.lock, size: 12, color: c.inkSubtle),
                    const SizedBox(width: 4),
                  ],
                  Text(detail, maxLines: 1, softWrap: false, style: small),
                ],
              ),
            ),
          ],
        ),
      );
    }

    return Positioned.fromRect(
      rect: rect,
      child: Semantics(
        button: true,
        selected: hold != EditorHold.none,
        label: '${table.name}, $detail',
        onTap: onTap,
        excludeSemantics: true,
        child: _TableBox(
          circle: table.shape == api.TableShapeValue.circle,
          fill: blocked
              ? const Color(0xFFF9EEF1)
              : locked
              ? const Color(0xFFF5F7FA)
              : c.surface,
          edge: blocked
              ? c.dangerInk
              : hold != EditorHold.none
              ? c.accent
              : locked
              ? const Color(0xFFCBD5E1)
              : FloorTile.freeEdge,
          scale: farZoom ?? 1,
          ring: hold == EditorHold.none
              ? null
              : blocked
              ? c.dangerInk
              : c.accent,
          lifted: hold == EditorHold.dragged || blocked,
          child: body,
        ),
      ),
    );
  }
}

/// A new table under the finger (`.k30-gh`): the free tile of its [shape]
/// with only its [name], at the board's zoom, filling its box.
class StampGhost extends StatelessWidget {
  const new({
    required this.shape,
    required this.name,
    required this.clear,
    super.key,
  });

  final api.TableShapeValue shape;
  final String name;

  /// Whether it can be dropped here.
  final bool clear;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return IgnorePointer(
      child: ExcludeSemantics(
        child: FittedBox(
          child: SizedBox.fromSize(
            size: FloorBoard.tableSize(shape, 0),
            child: _TableBox(
              circle: shape == api.TableShapeValue.circle,
              fill: c.surface,
              edge: clear ? c.accent : c.dangerInk,
              scale: 1,
              ring: null,
              lifted: true,
              child: Text(
                name,
                maxLines: 1,
                softWrap: false,
                style: _nameStyle(tokens).copyWith(color: c.inkMuted),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

TextStyle _nameStyle(PosTokens tokens) =>
    tokens.text.lg.heavy.lineHeight(1).copyWith(letterSpacing: -.3);

/// A table's box: its [fill] and [edge], the [ring] round it when held, the
/// shadow when [lifted].
class _TableBox extends StatelessWidget {
  const new({
    required this.circle,
    required this.fill,
    required this.edge,
    required this.scale,
    required this.ring,
    required this.lifted,
    required this.child,
  });

  final bool circle;
  final Color fill;
  final Color edge;

  /// The edge and the ring keep their width on screen at this zoom.
  final double scale;
  final Color? ring;
  final bool lifted;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final width = 1.5 / scale;
    ShapeBorder shape([BorderSide side = BorderSide.none]) => circle
        ? CircleBorder(side: side)
        : RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(16),
            side: side,
          );
    return Stack(
      clipBehavior: Clip.none,
      children: [
        // Under the ring, as CSS lists them.
        if (lifted)
          Positioned.fill(
            child: DecoratedBox(
              decoration: ShapeDecoration(
                shape: shape(),
                shadows: const [
                  BoxShadow(
                    color: Color(0x590F172A),
                    offset: Offset(0, 12),
                    blurRadius: 28,
                    spreadRadius: -8,
                  ),
                ],
              ),
            ),
          ),
        if (ring case final ring?)
          TileRing(circle: circle, width: width, colour: ring),
        Positioned.fill(
          child: DecoratedBox(
            decoration: ShapeDecoration(
              color: fill,
              shape: shape(BorderSide(color: edge, width: width)),
            ),
            child: Center(child: child),
          ),
        ),
      ],
    );
  }
}

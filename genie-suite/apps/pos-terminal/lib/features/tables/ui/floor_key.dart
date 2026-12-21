import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/tables/ui/floor_tile.dart';
import 'package:pos_terminal/features/tables/ui/floor_viewport.dart';

/// The floor's Key button (`.k30-keyb`): slate while its panel is open.
class FloorKeyButton extends StatelessWidget {
  const new({required this.open, required this.onTap, super.key});

  final bool open;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final ink = open ? c.surface : c.inkMuted;
    return Semantics(
      button: true,
      expanded: open,
      label: context.l10n.tablesKey,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 50,
          padding: const EdgeInsets.fromLTRB(14, 0, 16, 0),
          decoration: BoxDecoration(
            color: open ? c.navy : c.surface,
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: open ? c.navy : FloorFloat.edge),
            boxShadow: [
              BoxShadow(
                color: const Color(0xFF0F172A).withValues(alpha: .25),
                offset: const Offset(0, 10),
                blurRadius: 24,
                spreadRadius: -10,
              ),
            ],
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(LucideIcons.info, size: 18, color: ink),
              const SizedBox(width: 8),
              Text(
                context.l10n.tablesKey,
                style: tokens.text.sm.bold.body.copyWith(color: ink),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The Key's panel (`.k30-keyp`): the area's free and billed counts, the
/// ring's colours, and the note on tile sizes. No QR item (slice T9 call
/// 16).
class FloorKeyPanel extends StatelessWidget {
  const new({required this.free, required this.billed, super.key});

  final int free;
  final int billed;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final label = tokens.text.xs.bold.body.copyWith(color: c.inkSubtle);
    Widget row(String name, List<Widget> items) => Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        SizedBox(width: 40, child: Text(name, style: label)),
        for (final item in items) ...[const SizedBox(width: 16), item],
      ],
    );
    return Semantics(
      container: true,
      label: l10n.tablesKey,
      child: Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: c.surface,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: FloorFloat.edge),
          boxShadow: [
            BoxShadow(
              color: const Color(0xFF0F172A).withValues(alpha: .30),
              offset: const Offset(0, 16),
              blurRadius: 40,
              spreadRadius: -16,
            ),
          ],
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            row(l10n.tablesKeyCard, [
              _Legend(
                fill: const Color(0xFFF8FAFD),
                edge: const Color(0xFFC5D0E4),
                label: l10n.tablesKeyFree(free),
              ),
              _Legend(fill: c.positive, label: l10n.tablesKeyBill(billed)),
            ]),
            const SizedBox(height: 12),
            row(l10n.tablesKeyTime, [
              _Legend(fill: FloorTile.ringFresh, label: l10n.tablesKeyUnder30),
              _Legend(
                fill: FloorTile.ringMid,
                label: l10n.tablesKeyThirtyToSixty,
              ),
              _Legend(fill: FloorTile.ringOver, label: l10n.tablesLongStay),
            ]),
            const SizedBox(height: 12),
            Text(
              l10n.tablesKeyNote,
              style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
            ),
          ],
        ),
      ),
    );
  }
}

class _Legend extends StatelessWidget {
  const new({required this.fill, required this.label, this.edge});

  final Color fill;
  final Color? edge;
  final String label;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 10,
          height: 10,
          decoration: BoxDecoration(
            color: fill,
            borderRadius: BorderRadius.circular(3),
            border: edge == null ? null : Border.all(color: edge!, width: 1.5),
          ),
        ),
        const SizedBox(width: 8),
        Text(
          label,
          maxLines: 1,
          softWrap: false,
          style: tokens.text.xs.bold.body.copyWith(
            color: tokens.colors.inkMuted,
          ),
        ),
      ],
    );
  }
}

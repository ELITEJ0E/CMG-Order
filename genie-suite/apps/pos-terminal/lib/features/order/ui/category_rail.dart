import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_menu.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/order/domain/menu.dart';
import 'package:pos_terminal/features/shell/domain/mode_banner_shown.dart';

/// The prototype's category colours, by rail position (call 12): the dot
/// on the rail and the bar on each tile.
const categoryPalette = [
  Color(0xFFE11D48),
  Color(0xFFD97706),
  Color(0xFFEA580C),
  Color(0xFF059669),
  Color(0xFFCA8A04),
  Color(0xFF64748B),
  Color(0xFF7C3AED),
  Color(0xFF0284C7),
  Color(0xFFDB2777),
  Color(0xFF475569),
  Color(0xFF475569),
];

Color categoryColour(MenuCategory category) =>
    categoryPalette[category.colourIndex % categoryPalette.length];

/// The category rail (c01): navy, the catalogue's groups as headings, a row
/// per category (dot, name, count). The selected row is white; while
/// searching none is ([selectedId] null).
class CategoryRail extends ConsumerWidget {
  const new({
    required this.menu,
    required this.selectedId,
    required this.onSelect,
    super.key,
  });

  final Menu menu;
  final String? selectedId;
  final ValueChanged<String> onSelect;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final tight = ref.watch(modeBannerShownProvider);
    // The prototype's `.k-dark-rail` (k-r5): 8 padding, rows 48 tall and
    // 4 apart (0 under a mode banner, `.k-tight`), 18 corners, a hairline
    // and a deep shadow. With more rows below, the whole rail fades out at
    // its foot (`.k50-more`).
    return ScrollFade(
      child: Container(
        clipBehavior: Clip.antiAlias,
        decoration: BoxDecoration(
          color: c.navy,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: const Color(0x14FFFFFF)),
          boxShadow: const [
            BoxShadow(
              color: Color(0x5C0F172A),
              offset: Offset(0, 12),
              blurRadius: 28,
              spreadRadius: -10,
            ),
          ],
        ),
        child: ListView(
          padding: const EdgeInsets.all(8),
          children: [
            for (final (index, section) in menu.rail.indexed) ...[
              if (section.group case final group?)
                Padding(
                  padding: EdgeInsets.fromLTRB(
                    8,
                    index == 0 ? 0 : 4,
                    8,
                    tight ? 4 : 8,
                  ),
                  child: Text(
                    group,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.xs.bold.copyWith(
                      color: _groupColour,
                      height: 18 / 14,
                    ),
                  ),
                ),
              for (final category in section.categories)
                Padding(
                  padding: EdgeInsets.only(bottom: tight ? 0 : 4),
                  child: _RailRow(
                    category: category,
                    selected: category.id == selectedId,
                    onTap: () => onSelect(category.id),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

/// `.k-dr-grp`'s colour.
const _groupColour = Color(0xFF8290AD);

class _RailRow extends StatelessWidget {
  const new({
    required this.category,
    required this.selected,
    required this.onTap,
  });

  final MenuCategory category;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final ink = selected ? c.ink : c.onNavy;
    return Semantics(
      button: true,
      selected: selected,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 48,
          padding: const EdgeInsets.symmetric(horizontal: 8),
          decoration: BoxDecoration(
            color: selected ? c.surface : null,
            borderRadius: BorderRadius.circular(12),
            boxShadow: selected
                ? const [
                    BoxShadow(
                      color: Color(0x38000000),
                      offset: Offset(0, 2),
                      blurRadius: 8,
                    ),
                  ]
                : null,
          ),
          child: Row(
            children: [
              _Dot(color: categoryColour(category)),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  category.name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: tokens.text.md.copyWith(
                    fontWeight: selected ? FontWeight.w800 : FontWeight.w700,
                    color: ink,
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Text(
                '${category.count}',
                style: tokens.text.xs.bold.tabular.copyWith(
                  color: ink.withValues(alpha: 0.75),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Dot extends StatelessWidget {
  const new({required this.color});

  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    width: 8,
    height: 8,
    decoration: BoxDecoration(color: color, shape: BoxShape.circle),
  );
}

/// The side-rail layout's category strip (j01): a pill per category in a
/// row that scrolls sideways, and a chevron that lists them all.
class CategoryStrip extends StatelessWidget {
  const new({
    required this.menu,
    required this.selectedId,
    required this.onSelect,
    super.key,
  });

  final Menu menu;
  final String? selectedId;
  final ValueChanged<String> onSelect;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return SizedBox(
      height: 40,
      child: Row(
        children: [
          Expanded(
            child: ListView(
              scrollDirection: Axis.horizontal,
              children: [
                for (final category in menu.categories)
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: _StripPill(
                      category: category,
                      selected: category.id == selectedId,
                      onTap: () => onSelect(category.id),
                    ),
                  ),
              ],
            ),
          ),
          Builder(
            builder: (anchor) => Semantics(
              button: true,
              label: context.l10n.orderAllCategories,
              child: GestureDetector(
                onTap: () => _showAll(anchor),
                child: Container(
                  width: 40,
                  height: 40,
                  decoration: BoxDecoration(
                    color: c.surface,
                    borderRadius: BorderRadius.circular(tokens.radii.small),
                    border: Border.all(color: c.lineStrong, width: 1.5),
                  ),
                  child: Icon(
                    LucideIcons.chevronDown,
                    size: tokens.sizes.icon,
                    color: c.ink,
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _showAll(BuildContext anchor) async {
    final picked = await showAnchoredMenu<String>(
      anchor,
      builder: (context) => PosMenuCard(
        title: context.l10n.orderAllCategories,
        rows: [
          for (final category in menu.categories)
            PosMenuRow(
              label: category.name,
              dense: true,
              selected: category.id == selectedId,
              onTap: () => Navigator.of(context).pop(category.id),
            ),
        ],
      ),
    );
    if (picked != null) onSelect(picked);
  }
}

class _StripPill extends StatelessWidget {
  const new({
    required this.category,
    required this.selected,
    required this.onTap,
  });

  final MenuCategory category;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      selected: selected,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 40,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          decoration: BoxDecoration(
            color: selected ? c.accent : c.surface,
            borderRadius: BorderRadius.circular(tokens.radii.small),
            border: Border.all(color: selected ? c.accent : c.line, width: 1.5),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              _Dot(
                color: selected
                    ? c.surface.withValues(alpha: 0.7)
                    : categoryColour(category),
              ),
              const SizedBox(width: 8),
              Text(
                category.name,
                style: tokens.text.sm.copyWith(
                  fontWeight: FontWeight.w600,
                  color: selected ? c.surface : c.ink,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart' show CircularProgressIndicator;
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';

/// The floor editor's bar (`.k-edit-bar.k30-ebar`), in the navigation's
/// place: the title, the areas' tabs with "+ Area", then Undo, Discard and
/// Save layout. While [saving], Save says so and the rest are off.
class FloorEditBar extends StatelessWidget {
  const new({
    required this.areas,
    required this.current,
    required this.canUndo,
    required this.saving,
    required this.onArea,
    required this.onAddArea,
    required this.onUndo,
    required this.onDiscard,
    required this.onSave,
    super.key,
  });

  static const double height = 60;

  final List<DraftArea> areas;

  /// The area on screen, by its key.
  final String current;
  final bool canUndo;
  final bool saving;
  final ValueChanged<String> onArea;
  final VoidCallback onAddArea;
  final VoidCallback onUndo;
  final VoidCallback onDiscard;
  final VoidCallback onSave;

  static const _white = Color(0xFFFFFFFF);

  /// `.k-btn.ghost-dk`.
  static const _ghost = PosButtonColors(
    background: Color(0x1AFFFFFF),
    foreground: _white,
    pressed: Color(0x33FFFFFF),
    border: Color(0x2EFFFFFF),
  );

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    return Container(
      height: height,
      padding: const EdgeInsets.symmetric(horizontal: 24),
      decoration: BoxDecoration(
        color: tokens.colors.navy,
        border: const Border(bottom: BorderSide(color: Color(0x1AFFFFFF))),
      ),
      child: Row(
        children: [
          const Icon(LucideIcons.layoutGrid, size: 20, color: _white),
          const SizedBox(width: 12),
          Semantics(
            header: true,
            child: Text(
              l10n.tablesEditFloorPlan,
              maxLines: 1,
              softWrap: false,
              style: tokens.text.md.heavy.body.copyWith(color: _white),
            ),
          ),
          const SizedBox(width: 12 + 4),
          const ColoredBox(
            color: Color(0x2EFFFFFF),
            child: SizedBox(width: 1, height: 24),
          ),
          const SizedBox(width: 4 + 12),
          Expanded(
            child: Align(
              alignment: Alignment.centerLeft,
              child: _AreaTabs(
                areas: areas,
                current: current,
                onArea: saving ? null : onArea,
                onAddArea: saving ? null : onAddArea,
              ),
            ),
          ),
          const SizedBox(width: 12),
          PosButton(
            label: l10n.floorEditorUndo,
            icon: LucideIcons.undo2,
            iconSize: 16,
            size: PosButtonSize.sm,
            padding: 16,
            colors: _ghost,
            disabledOpacity: .4,
            onPressed: canUndo && !saving ? onUndo : null,
          ),
          const SizedBox(width: 12),
          PosButton(
            label: l10n.floorEditorDiscard,
            size: PosButtonSize.sm,
            padding: 16,
            colors: _ghost,
            disabledOpacity: .4,
            onPressed: saving ? null : onDiscard,
          ),
          const SizedBox(width: 12),
          PosButton(
            label: saving ? l10n.floorEditorSaving : l10n.floorEditorSave,
            icon: LucideIcons.check,
            iconSize: 16,
            size: PosButtonSize.sm,
            variant: PosButtonVariant.primary,
            padding: 16,
            onPressed: onSave,
            child: saving ? const _Saving() : null,
          ),
        ],
      ),
    );
  }
}

/// "Saving…", a spinner in the check's place.
class _Saving extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      const SizedBox.square(
        dimension: 16,
        child: CircularProgressIndicator(
          strokeWidth: 2,
          color: FloorEditBar._white,
        ),
      ),
      const SizedBox(width: 8),
      Text(context.l10n.floorEditorSaving, maxLines: 1, softWrap: false),
    ],
  );
}

/// The areas' tabs and "+ Area" (`.k30-etabs`): as wide as they need,
/// scrolling sideways when there is less; the one on screen is brought into
/// view.
class _AreaTabs extends StatefulWidget {
  const new({
    required this.areas,
    required this.current,
    required this.onArea,
    required this.onAddArea,
  });

  final List<DraftArea> areas;
  final String current;
  final ValueChanged<String>? onArea;
  final VoidCallback? onAddArea;

  @override
  State<_AreaTabs> createState() => _AreaTabsState();
}

class _AreaTabsState extends State<_AreaTabs> {
  final GlobalKey _current = GlobalKey();

  @override
  void didUpdateWidget(_AreaTabs old) {
    super.didUpdateWidget(old);
    if (old.current == widget.current) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final tab = _current.currentContext;
      if (tab == null || !tab.mounted) return;
      Scrollable.ensureVisible(
        tab,
        duration: MediaQuery.disableAnimationsOf(tab)
            ? Duration.zero
            : const Duration(milliseconds: 200),
        curve: Curves.easeOutCubic,
        alignment: .5,
      );
    });
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Semantics(
      container: true,
      explicitChildNodes: true,
      label: l10n.floorEditorAreas,
      child: Container(
        padding: const EdgeInsets.all(4),
        decoration: BoxDecoration(
          color: const Color(0x14FFFFFF),
          borderRadius: BorderRadius.circular(12),
        ),
        child: SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final area in widget.areas) ...[
                _Tab(
                  key: area.key == widget.current ? _current : null,
                  label: area.name,
                  selected: area.key == widget.current,
                  onTap: switch (widget.onArea) {
                    final onArea? => () => onArea(area.key),
                    null => null,
                  },
                ),
                const SizedBox(width: 4),
              ],
              _Tab(
                label: l10n.floorEditorAddArea,
                icon: LucideIcons.plus,
                onTap: widget.onAddArea,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// A tab (`.k30-etab`); with an [icon], a button beside them.
class _Tab extends StatelessWidget {
  const new({
    required this.label,
    required this.onTap,
    this.icon,
    this.selected,
    super.key,
  });

  final String label;
  final IconData? icon;

  /// Null for a button that is no tab.
  final bool? selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final on = selected ?? false;
    final ink = on ? c.ink : c.onNavy;
    return Semantics(
      button: true,
      enabled: onTap != null,
      selected: selected,
      label: label,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Opacity(
          opacity: onTap == null ? .4 : 1,
          child: Container(
            height: 40,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            decoration: BoxDecoration(
              color: on ? c.surface : null,
              borderRadius: BorderRadius.circular(8),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (icon != null) ...[
                  Icon(icon, size: 16, color: ink),
                  const SizedBox(width: 6),
                ],
                Text(
                  label,
                  maxLines: 1,
                  softWrap: false,
                  style: tokens.text.xs.bold.body.copyWith(color: ink),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

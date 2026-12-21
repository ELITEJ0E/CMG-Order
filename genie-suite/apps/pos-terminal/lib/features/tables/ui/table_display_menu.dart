import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/domain/table_display.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_words.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';

/// The floor's ⋯ popover (`.k-prop-pop.k30-pop.k30-more`): Table display's
/// chips (at most two chosen) and the Edit floor plan row with its Manager
/// tag, faded and saying why while it is off.
class TableDisplayMenu extends StatefulWidget {
  const new({
    required this.chosen,
    required this.onToggle,
    required this.onEditFloorPlan,
    required this.editBlock,
    super.key,
  });

  /// The width of the popover.
  static const double width = 368;

  final List<TableDisplay> chosen;
  final ValueChanged<TableDisplay> onToggle;

  /// Opens the editor; while [editBlock] is set, says why it can't.
  final VoidCallback onEditFloorPlan;

  /// What keeps the floor plan from being edited now, or null.
  final FloorEditBlock? editBlock;

  @override
  State<TableDisplayMenu> createState() => _TableDisplayMenuState();
}

class _TableDisplayMenuState extends State<TableDisplayMenu>
    with SingleTickerProviderStateMixin {
  late final AnimationController _enter = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 140),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_enter.isDismissed) {
      if (MediaQuery.disableAnimationsOf(context)) {
        _enter.value = 1;
      } else {
        _enter.forward();
      }
    }
  }

  @override
  void dispose() {
    _enter.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final curve = CurvedAnimation(parent: _enter, curve: Curves.easeOutCubic);
    final menu = Container(
      width: TableDisplayMenu.width,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: c.barEdge, width: 1.5),
        boxShadow: [
          BoxShadow(
            color: const Color(0xFF0F172A).withValues(alpha: .28),
            offset: const Offset(0, 18),
            blurRadius: 38,
            spreadRadius: -12,
          ),
        ],
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Semantics(
                header: true,
                child: Text(
                  l10n.tablesDisplayTitle,
                  style: tokens.text.sm.bold.body.copyWith(color: c.ink),
                ),
              ),
              const Spacer(),
              Text(
                l10n.tablesDisplayMax,
                style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final display in TableDisplay.values)
                _Chip(
                  display: display,
                  chosen: widget.chosen.contains(display),
                  onTap: () => widget.onToggle(display),
                ),
            ],
          ),
          const SizedBox(height: 12),
          // The divider across the whole popover (margin 4 −16).
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 4),
            child: SizedBox(
              height: 1,
              child: OverflowBox(
                minWidth: TableDisplayMenu.width - 3,
                maxWidth: TableDisplayMenu.width - 3,
                child: ColoredBox(color: Color(0xFFE2E8F0)),
              ),
            ),
          ),
          const SizedBox(height: 12),
          _EditRow(
            onTap: widget.onEditFloorPlan,
            enabled: widget.editBlock == null,
          ),
          if (widget.editBlock case final block?)
            Padding(
              padding: const EdgeInsets.only(left: 32),
              child: Text(
                l10n.floorEditBlock(block),
                style: tokens.text.xs
                    .lineHeight(20 / 14)
                    .copyWith(color: c.inkSubtle),
              ),
            ),
        ],
      ),
    );
    return AnimatedBuilder(
      animation: curve,
      builder: (context, child) => Opacity(
        opacity: curve.value,
        child: Transform.translate(
          offset: Offset(0, -6 * (1 - curve.value)),
          child: Transform.scale(
            scale: .98 + .02 * curve.value,
            alignment: Alignment.topRight,
            child: child,
          ),
        ),
      ),
      child: menu,
    );
  }
}

class _Chip extends StatelessWidget {
  const new({required this.display, required this.chosen, required this.onTap});

  final TableDisplay display;
  final bool chosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final ink = chosen ? c.surface : c.inkMuted;
    final label = context.l10n.tableDisplayLabel(display);
    return Semantics(
      button: true,
      selected: chosen,
      label: label,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 40,
          padding: const EdgeInsets.symmetric(horizontal: 12),
          decoration: BoxDecoration(
            color: chosen ? c.navy : const Color(0xFFF6F8FC),
            borderRadius: BorderRadius.circular(10),
            border: Border.all(
              color: chosen ? c.navy : const Color(0xFFD5DCEB),
              width: 1.5,
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                switch (display) {
                  TableDisplay.amount => LucideIcons.banknote,
                  TableDisplay.diningTime => LucideIcons.clock,
                  TableDisplay.guests => LucideIcons.user,
                },
                size: 16,
                color: ink,
              ),
              const SizedBox(width: 8),
              Text(label, style: tokens.text.xs.bold.body.copyWith(color: ink)),
            ],
          ),
        ),
      ),
    );
  }
}

/// Edit floor plan (`.k30-edrow`): a pencil, the label, the Manager tag.
class _EditRow extends StatelessWidget {
  const new({required this.onTap, required this.enabled});

  final VoidCallback onTap;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    // margin 0 −8 and padding 0 8: the content sits at the popover's
    // padding.
    final row = SizedBox(
      height: 48,
      child: Row(
        children: [
          Icon(LucideIcons.pencil, size: 20, color: c.inkMuted),
          const SizedBox(width: 12),
          Text(
            l10n.tablesEditFloorPlan,
            style: tokens.text.md.bold.body.copyWith(color: c.ink),
          ),
          const Spacer(),
          Container(
            height: 24,
            padding: const EdgeInsets.symmetric(horizontal: 8),
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: c.surfaceTonal,
              borderRadius: BorderRadius.circular(6),
            ),
            child: Text(
              l10n.tablesManagerTag,
              style: tokens.text.xs.bold
                  .lineHeight(1)
                  .copyWith(color: c.inkMuted),
            ),
          ),
        ],
      ),
    );
    return Semantics(
      button: true,
      enabled: enabled,
      label: l10n.tablesEditFloorPlan,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Opacity(opacity: enabled ? 1 : .45, child: row),
      ),
    );
  }
}

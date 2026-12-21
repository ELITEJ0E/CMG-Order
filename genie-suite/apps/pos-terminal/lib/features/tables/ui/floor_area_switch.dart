import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/floor_viewport.dart';

/// The area switch floating at the floor's foot (`.k-fl-area-float
/// .k30-areas`): one button per area, its name and its count of occupied
/// tables; the selected one slate. As wide as they need, scrolling sideways
/// when there is less room; the selected one is brought into view.
class FloorAreaSwitch extends StatefulWidget {
  const new({
    required this.areas,
    required this.selectedId,
    required this.onSelect,
    super.key,
  });

  final List<FloorArea> areas;
  final String? selectedId;
  final ValueChanged<String> onSelect;

  @override
  State<FloorAreaSwitch> createState() => _FloorAreaSwitchState();
}

class _FloorAreaSwitchState extends State<FloorAreaSwitch> {
  final GlobalKey _selected = GlobalKey();

  @override
  void initState() {
    super.initState();
    _reveal(Duration.zero);
  }

  @override
  void didUpdateWidget(FloorAreaSwitch old) {
    super.didUpdateWidget(old);
    if (old.selectedId != widget.selectedId) {
      _reveal(const Duration(milliseconds: 200));
    }
  }

  void _reveal(Duration duration) {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final button = _selected.currentContext;
      if (button == null || !button.mounted) return;
      Scrollable.ensureVisible(
        button,
        duration: MediaQuery.disableAnimationsOf(button)
            ? Duration.zero
            : duration,
        curve: Curves.easeOutCubic,
        alignment: .5,
      );
    });
  }

  @override
  Widget build(BuildContext context) => FloorFloat(
    shadowAlpha: .24,
    child: SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          for (final (i, area) in widget.areas.indexed) ...[
            if (i > 0) const SizedBox(width: 4),
            _AreaButton(
              key: area.id == widget.selectedId ? _selected : null,
              area: area,
              selected: area.id == widget.selectedId,
              onTap: () => widget.onSelect(area.id),
            ),
          ],
        ],
      ),
    ),
  );
}

class _AreaButton extends StatelessWidget {
  const new({
    required this.area,
    required this.selected,
    required this.onTap,
    super.key,
  });

  final FloorArea area;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final ink = selected ? c.surface : c.inkMuted;
    return Semantics(
      button: true,
      selected: selected,
      label: context.l10n.tablesAreaSemantics(area.name, area.occupied),
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 40,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          decoration: BoxDecoration(
            color: selected ? c.navy : null,
            borderRadius: BorderRadius.circular(10),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                area.name,
                maxLines: 1,
                softWrap: false,
                style: tokens.text.sm.bold.body.copyWith(color: ink),
              ),
              const SizedBox(width: 8),
              Text(
                '${area.occupied}',
                style: tokens.text.xs.bold.body.tabular.copyWith(
                  color: ink.withValues(alpha: .75),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

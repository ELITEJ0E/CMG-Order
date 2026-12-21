import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';

/// The floor panel's header (`.k30-hl` and the buttons beside it):
/// "Tables" over the outlet's name, then Move table, Merge and ⋯.
class FloorHeader extends ConsumerWidget {
  const new({
    required this.onMove,
    required this.onMerge,
    required this.menuOpen,
    required this.onMenu,
    super.key,
  });

  final VoidCallback onMove;
  final VoidCallback onMerge;

  /// Whether the ⋯ popover is open.
  final bool menuOpen;
  final VoidCallback onMenu;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final outlet = ref.watch(deviceSessionProvider).value?.outletName ?? '';
    return Row(
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Semantics(
                header: true,
                child: Text(
                  l10n.navTables,
                  style: tokens.text.lg.heavy
                      .lineHeight(32 / 28)
                      .copyWith(color: c.ink),
                ),
              ),
              Text(
                outlet,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: tokens.text.sm
                    .lineHeight(20 / 16)
                    .copyWith(color: c.inkSubtle),
              ),
            ],
          ),
        ),
        const SizedBox(width: 12),
        PosButton(
          label: l10n.tablesMoveTable,
          size: PosButtonSize.sm,
          padding: 16,
          onPressed: onMove,
        ),
        const SizedBox(width: 12),
        PosButton(
          label: l10n.tablesMerge,
          size: PosButtonSize.sm,
          padding: 16,
          onPressed: onMerge,
        ),
        const SizedBox(width: 12),
        _MoreButton(open: menuOpen, onTap: onMenu),
      ],
    );
  }
}

/// ⋯ (`.k-btn.ic-sm`): a 40 round tonal button; open, a shade darker.
class _MoreButton extends StatelessWidget {
  const new({required this.open, required this.onTap});

  final bool open;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    return Semantics(
      button: true,
      expanded: open,
      label: context.l10n.tablesOptions,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          width: 40,
          height: 40,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: open ? const Color(0xFFE4E8F1) : c.surfaceTonal,
          ),
          child: Icon(
            LucideIcons.ellipsis,
            size: 20,
            color: open ? c.ink : c.inkMuted,
          ),
        ),
      ),
    );
  }
}

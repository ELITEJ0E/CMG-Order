import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/move_merge.dart';
import 'package:pos_terminal/features/tables/domain/move_merge_session.dart';
import 'package:pos_terminal/features/tables/ui/move_merge_flow.dart';
import 'package:pos_terminal/features/tables/ui/move_merge_words.dart';

/// Move and Merge's bar, in the floor header's place and height while the
/// mode runs (`.k30-mbar`): the mode and its step, the tables picked as
/// chips (a tap takes one back), Cancel and Confirm.
class MoveMergeBar extends ConsumerWidget {
  const new({required this.session, super.key});

  final MoveMergeState session;

  /// The floor header's height: the title's 32 and the line's 20.
  static const double _height = 52;

  /// Confirm's least width, which holds every label of it in English, so
  /// Cancel stays put.
  static const double _confirmWidth = 176;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final floor = ref.watch(floorViewProvider);
    final notifier = ref.read(moveMergeSessionProvider.notifier);
    final MoveMergeState(:picks, :busy) = session;
    final move = picks.mode == MoveMergeMode.move;

    return SizedBox(
      height: _height,
      child: Row(
        children: [
          Container(
            width: 48,
            height: 48,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: c.surfaceTonal,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Icon(
              move ? LucideIcons.arrowRightLeft : LucideIcons.merge,
              size: 24,
              color: c.ink,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Semantics(
                  header: true,
                  child: Text(
                    l10n.moveMergeTitle(picks.mode),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.lg.heavy
                        .lineHeight(32 / 28)
                        .copyWith(color: c.ink),
                  ),
                ),
                // Read out as it changes: the next step.
                Semantics(
                  liveRegion: true,
                  child: Text(
                    l10n.moveMergeStep(picks, floor),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.sm
                        .lineHeight(20 / 16)
                        .copyWith(color: c.inkMuted),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          if (picks.from != null) ...[
            _PickChip(
              name: l10n.moveMergeTable(floor, picks.from?.id),
              onTap: busy ? null : notifier.unpickFirst,
            ),
            if (picks.to != null) ...[
              const SizedBox(width: 8),
              Icon(
                move ? LucideIcons.arrowRight : LucideIcons.plus,
                size: 20,
                color: c.inkSubtle,
              ),
              const SizedBox(width: 8),
              _PickChip(
                name: l10n.moveMergeTable(floor, picks.to?.id),
                onTap: busy ? null : notifier.unpickSecond,
              ),
            ],
            const SizedBox(width: 16),
          ],
          PosButton(
            label: l10n.actionCancel,
            size: PosButtonSize.sm,
            padding: 16,
            onPressed: busy ? null : notifier.end,
          ),
          const SizedBox(width: 12),
          ConstrainedBox(
            constraints: const BoxConstraints(minWidth: _confirmWidth),
            child: PosButton(
              label: l10n.moveMergeConfirm(picks, floor),
              size: PosButtonSize.sm,
              variant: PosButtonVariant.primary,
              padding: 16,
              onPressed: picks.ready && !busy
                  ? () => confirmMoveMerge(context, ref)
                  : null,
            ),
          ),
        ],
      ),
    );
  }
}

/// A picked table's chip (`.k30-pk`): its name and an x; a tap takes the
/// pick back.
class _PickChip extends StatefulWidget {
  const new({required this.name, required this.onTap});

  final String name;

  /// Null while the command is applied.
  final VoidCallback? onTap;

  @override
  State<_PickChip> createState() => _PickChipState();
}

class _PickChipState extends State<_PickChip> {
  static const _pressedFill = Color(0xFFE2E5FF);

  bool _pressed = false;

  void _setPressed(bool value) => setState(() => _pressed = value);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      enabled: widget.onTap != null,
      label: context.l10n.tablesUndoPick(widget.name),
      excludeSemantics: true,
      onTap: widget.onTap,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTapDown: (_) => _setPressed(true),
        onTapUp: (_) => _setPressed(false),
        onTapCancel: () => _setPressed(false),
        onTap: widget.onTap,
        child: Container(
          height: 40,
          padding: const EdgeInsets.only(left: 16, right: 12),
          decoration: BoxDecoration(
            color: _pressed ? _pressedFill : c.accentSoft,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: c.accentLine, width: 1.5),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                widget.name,
                maxLines: 1,
                style: tokens.text.sm.bold.copyWith(color: c.accentInk),
              ),
              const SizedBox(width: 8),
              Icon(LucideIcons.x, size: 16, color: c.accentInk),
            ],
          ),
        ),
      ),
    );
  }
}

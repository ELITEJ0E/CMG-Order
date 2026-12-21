import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pill_menu.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/availability/data/availability_repository.dart';
import 'package:pos_terminal/features/availability/domain/item_availability.dart';
import 'package:pos_terminal/features/availability/domain/sale_channel.dart';
import 'package:pos_terminal/features/availability/ui/availability_table.dart';
import 'package:pos_terminal/features/availability/ui/availability_words.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/order/domain/menu.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';

/// Opens Item availability (86, slice T15b) over the Order screen. In
/// training it only says to end training first: it would change the real
/// menu.
Future<void> showAvailability(BuildContext context, WidgetRef ref) async {
  if (trainingBlocks(context)) return;
  ref.read(availabilityControllerProvider.notifier).releaseKept();
  await showPosDialog<void>(
    context: context,
    builder: (_) => const AvailabilityDialog(),
  );
}

/// Every item with a switch for each channel it is sold on, by category,
/// sold out or name (f14): one card of 1040×600 whatever it lists, the table
/// alone scrolling. Every tap is sent at once; Done only closes it.
class AvailabilityDialog extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<AvailabilityDialog> createState() => _AvailabilityDialogState();
}

class _AvailabilityDialogState extends ConsumerState<AvailabilityDialog> {
  late final _search = TextEditingController(
    text: ref.read(availabilityControllerProvider).filters.query,
  );

  AvailabilityController get _controller =>
      ref.read(availabilityControllerProvider.notifier);

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  void _clearSearch() {
    _search.clear();
    _controller.search('');
  }

  /// Waits for [change] and says how it ended: nothing when it was taken,
  /// unless there are words for it ([taken]). The dialog may be closed by
  /// then.
  Future<void> _tell(
    Future<AvailabilityResult?> change, {
    (String, ToastTone)? taken,
  }) async {
    final l10n = context.l10n;
    final toasts = ref.read(toastsProvider.notifier);
    switch (await change) {
      case null:
        return;
      case AvailabilitySet():
        if (taken case (final words, final tone)) {
          toasts.show(words, tone: tone);
        }
      case AvailabilityTraining():
        // Blocked in training before it opens: the server hasn't had the
        // end yet.
        toasts.show(l10n.trainingJustEnded);
      case AvailabilityOffline():
        toasts.show(l10n.availabilityOffline, tone: ToastTone.failure);
      case AvailabilityFailed():
        toasts.show(l10n.availabilityFailed, tone: ToastTone.failure);
    }
  }

  Future<void> _refresh() async {
    final l10n = context.l10n;
    final toasts = ref.read(toastsProvider.notifier);
    switch (await _controller.refreshMenu()) {
      case MenuChanged(:final items, :final changes):
        toasts.show(
          l10n.availabilityMenuUpdated(items, changes),
          tone: ToastTone.success,
        );
      case MenuSame():
        toasts.show(l10n.menuUpToDate, tone: ToastTone.success);
      case MenuNotRead():
        toasts.show(l10n.syncFailed, tone: ToastTone.failure);
    }
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final list = ref.watch(availabilityListProvider);
    final channels = ref.watch(saleChannelsProvider);
    final filters = ref.watch(
      availabilityControllerProvider.select((state) => state.filters),
    );
    final refreshing = ref.watch(
      availabilityControllerProvider.select((state) => state.refreshing),
    );
    final offline = ref.watch(
      connectionMonitorProvider.select((status) => status is ConnectionOffline),
    );
    final outlet = ref.watch(
      catalogProvider.select((catalog) => catalog.value?.resource.outlet.name),
    );

    final table = DecoratedBox(
      position: DecorationPosition.foreground,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: const Color(0xFFE2E7F2)),
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(14),
        child: Padding(
          padding: const EdgeInsets.all(1),
          child: list == null
              ? const SizedBox.shrink()
              : list.rows.isEmpty
              ? _empty(filters)
              : AvailabilityTable(
                  rows: list.rows,
                  channels: channels,
                  offline: offline,
                  onSwitch: (row, channel, {required on}) => unawaited(
                    _tell(_controller.toggle(row.item.id, channel, on: on)),
                  ),
                  onSetAll: (row, {required on}) => unawaited(
                    _tell(
                      _controller.setAll(row.item.id, on: on),
                      taken: (
                        l10n.availabilityMarked(
                          row.item.name,
                          channels,
                          on: on,
                        ),
                        on ? ToastTone.success : ToastTone.neutral,
                      ),
                    ),
                  ),
                ),
        ),
      ),
    );

    final card = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(24, 20, 24, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Semantics(
                  header: true,
                  child: Text(
                    l10n.availabilityTitle,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.lg.heavy
                        .lineHeight(1.25)
                        .copyWith(color: c.ink),
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  l10n.availabilitySubtitle(outlet ?? ''),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: tokens.text.sm.body.copyWith(
                    color: c.inkSubtle,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                const SizedBox(height: 16),
                Row(
                  children: [
                    _CategoryPill(list: list, onPick: _controller.pickCategory),
                    const SizedBox(width: 8),
                    _SoldOutPill(
                      count: list?.soldOutCount ?? 0,
                      on: filters.soldOutOnly,
                      onTap: _controller.toggleSoldOutOnly,
                    ),
                    const Spacer(),
                    SizedBox(
                      width: 300,
                      child: PosTextField(
                        controller: _search,
                        pill: true,
                        icon: LucideIcons.search,
                        iconColor: c.inkSubtle,
                        hint: l10n.availabilitySearch,
                        semanticLabel: l10n.availabilitySearch,
                        textInputAction: TextInputAction.search,
                        onChanged: _controller.search,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                Expanded(child: table),
              ],
            ),
          ),
        ),
        Container(
          decoration: BoxDecoration(
            border: Border(top: BorderSide(color: c.lineDialog)),
          ),
          padding: const EdgeInsets.fromLTRB(24, 12, 24, 20),
          child: Row(
            spacing: 8,
            children: [
              Expanded(
                child: Text(
                  offline
                      ? l10n.availabilityNeedsConnection
                      // Nothing of other channels while the POS stands alone.
                      : channels.length == 1
                      ? ''
                      : l10n.availabilityBackOffice,
                  style: tokens.text.xs.body.copyWith(
                    color: c.inkSubtle,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              PosButton(
                label: l10n.availabilityRefresh,
                icon: LucideIcons.rotateCw,
                variant: PosButtonVariant.tonal,
                disabledOpacity: .5,
                onPressed: offline || refreshing
                    ? null
                    : () => unawaited(_refresh()),
              ),
              PosButton(
                label: l10n.availabilityDone,
                variant: PosButtonVariant.primary,
                onPressed: () => Navigator.of(context).pop(),
              ),
            ],
          ),
        ),
      ],
    );

    return KeyboardLift(
      margin: const EdgeInsets.symmetric(horizontal: 24, vertical: 16),
      child: Center(
        child: SizedBox(
          width: 1040,
          height: 600,
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: c.surface,
              borderRadius: BorderRadius.circular(tokens.radii.dialog),
              boxShadow: tokens.shadows.modal,
            ),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(tokens.radii.dialog),
              child: card,
            ),
          ),
        ),
      ),
    );
  }

  /// Why no row shows, looked at in this order: the search, Sold out, the
  /// category.
  Widget _empty(AvailabilityFilters filters) {
    final l10n = context.l10n;
    final query = filters.query.trim();
    if (query.isNotEmpty) {
      return _Empty(
        icon: LucideIcons.search,
        title: l10n.orderNoMatchTitle(query),
        body: l10n.orderNoMatchBody,
        action: l10n.orderSearchClear,
        onAction: _clearSearch,
      );
    }
    if (filters.soldOutOnly) {
      return _Empty(
        icon: LucideIcons.soup,
        title: l10n.availabilityNoneSoldOut,
        body: l10n.availabilityNoneSoldOutBody,
      );
    }
    return _Empty(
      icon: LucideIcons.soup,
      title: l10n.availabilityNoItems,
      body: l10n.availabilityNoItemsBody,
      action: l10n.availabilityShowAll,
      onAction: () => _controller.pickCategory(null),
    );
  }
}

/// The category list: 40 tall, radius 10, on the tonal grey, at least 160
/// wide; its menu hangs from its left edge.
class _CategoryPill extends StatelessWidget {
  const new({required this.list, required this.onPick});

  final AvailabilityList? list;

  /// Takes the category's ID, null for all.
  final ValueChanged<String?> onPick;

  /// "All categories" in the menu, where null is closing it.
  static const _all = '';

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final names = {
      _all: l10n.orderAllCategories,
      for (final category in list?.categories ?? const <MenuCategory>[])
        category.id: category.name,
    };
    final chosen = list?.categoryId ?? _all;
    return Semantics(
      button: true,
      label: l10n.availabilityCategory,
      value: names[chosen],
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () async {
          final picked = await showPillMenu<String>(
            context,
            options: [...names.keys],
            chosen: chosen,
            word: (id) => names[id]!,
            alignStart: true,
          );
          if (picked != null) onPick(picked == _all ? null : picked);
        },
        child: Container(
          height: 40,
          constraints: const BoxConstraints(minWidth: 160, maxWidth: 280),
          padding: const EdgeInsets.symmetric(horizontal: 12),
          decoration: BoxDecoration(
            color: c.surfaceTonal,
            borderRadius: BorderRadius.circular(10),
          ),
          child: ExcludeSemantics(
            child: IntrinsicWidth(
              child: Row(
                spacing: 8,
                children: [
                  Expanded(
                    child: Text(
                      names[chosen]!,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: tokens.text.sm.bold.copyWith(color: c.ink),
                    ),
                  ),
                  Icon(LucideIcons.chevronDown, size: 16, color: c.ink),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The Sold out filter and how many items it has: on, accent-soft with an
/// accent edge.
class _SoldOutPill extends StatelessWidget {
  const new({required this.count, required this.on, required this.onTap});

  final int count;
  final bool on;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final label = context.l10n.orderSoldOut;
    final style = tokens.text.sm.bold.copyWith(color: on ? c.accentInk : c.ink);
    return Semantics(
      button: true,
      selected: on,
      label: '$label $count',
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 40,
          padding: const EdgeInsets.symmetric(horizontal: 12),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: on ? c.accentSoft : c.surfaceTonal,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(
              color: on ? c.accent : c.surfaceTonal,
              width: 1.5,
            ),
          ),
          child: ExcludeSemantics(
            child: Row(
              mainAxisSize: MainAxisSize.min,
              spacing: 8,
              children: [
                Text(label, style: style),
                Text('$count', style: style.tabular),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// No rows (`.k-emp`): a round icon, why, what to do, and a button that does
/// it. It scrolls when the keyboard leaves it too little room.
class _Empty extends StatelessWidget {
  const new({
    required this.icon,
    required this.title,
    required this.body,
    this.action,
    this.onAction,
  });

  final IconData icon;
  final String title;
  final String body;
  final String? action;
  final VoidCallback? onAction;

  /// The height from which the icon is drawn too: the card with it is
  /// under 200 px tall in every language, so 250 leaves room to spare.
  static const iconNeeds = 250.0;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return LayoutBuilder(
      builder: (context, box) => Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            spacing: 8,
            children: [
              // The round icon is what goes when the keyboard leaves too
              // little room: the words and the button must show whole.
              if (box.maxHeight >= iconNeeds)
                Container(
                  width: 48,
                  height: 48,
                  decoration: BoxDecoration(
                    color: c.surfaceTonal,
                    shape: BoxShape.circle,
                  ),
                  child: Icon(icon, size: 24, color: c.inkSubtle),
                ),
              Text(
                title,
                textAlign: TextAlign.center,
                style: tokens.text.md.heavy.body.copyWith(color: c.ink),
              ),
              ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 320),
                child: Text(
                  body,
                  textAlign: TextAlign.center,
                  style: tokens.text.sm.body.copyWith(
                    color: c.inkSubtle,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              if (action case final action?)
                // A button fills its width; this one is as wide as its label.
                IntrinsicWidth(
                  child: PosButton(
                    label: action,
                    size: PosButtonSize.sm,
                    variant: PosButtonVariant.tonal,
                    onPressed: onAction,
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

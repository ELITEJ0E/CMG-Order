import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pill_menu.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/ui/history_words.dart';

/// Order history's filter bar (`.k-oh-fbar.o08-fbar`, slice T8 call 3): the
/// search, the Period, Channel and Status pills, and Clear filters while
/// any filter is on. A row 8 apart, padding 12, radius 14, `#F6F8FC` with a
/// 1px `#E2E7F2` edge.
class HistoryFilterBar extends ConsumerStatefulWidget {
  const new({super.key});

  static const fill = Color(0xFFF6F8FC);
  static const edge = Color(0xFFE2E7F2);

  @override
  ConsumerState<HistoryFilterBar> createState() => _HistoryFilterBarState();
}

class _HistoryFilterBarState extends ConsumerState<HistoryFilterBar> {
  late final _search = TextEditingController(
    text: ref.read(orderHistoryProvider).filters.query,
  );

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final filters = ref.watch(orderHistoryProvider.select((v) => v.filters));
    final practice = ref.watch(orderHistoryProvider.select((v) => v.practice));
    final history = ref.read(orderHistoryProvider.notifier);
    // Clear filters empties the field too.
    ref.listen(orderHistoryProvider.select((v) => v.filters.query), (_, q) {
      if (q.isEmpty && _search.text.isNotEmpty) _search.clear();
    });
    void set(HistoryFilters next) => unawaited(history.setFilters(next));

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: HistoryFilterBar.fill,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: HistoryFilterBar.edge),
      ),
      child: Row(
        spacing: tokens.space.x2,
        children: [
          Expanded(
            child: _SearchField(controller: _search, onChanged: history.search),
          ),
          _FilterPill<HistoryPeriod>(
            label: l10n.historyPeriodOption(filters.period),
            on: filters.period == HistoryPeriod.lastHour,
            options: HistoryPeriod.offered(practice: practice),
            chosen: filters.period,
            word: l10n.historyPeriodOption,
            onPick: (period) => set(filters.copyWith(period: period)),
          ),
          _FilterPill<HistoryChannel>(
            label: l10n.historyChannel(
              l10n.historyChannelOption(filters.channel),
            ),
            on: filters.channel != HistoryChannel.all,
            options: HistoryChannel.values,
            chosen: filters.channel,
            word: l10n.historyChannelOption,
            onPick: (channel) => set(filters.copyWith(channel: channel)),
          ),
          _FilterPill<HistoryStatusFilter>(
            label: l10n.historyStatus(l10n.historyStatusOption(filters.status)),
            on: filters.status != HistoryStatusFilter.all,
            options: HistoryStatusFilter.values,
            chosen: filters.status,
            word: l10n.historyStatusOption,
            onPick: (status) => set(filters.copyWith(status: status)),
          ),
          if (filters.active)
            ClearFiltersButton(
              onPressed: () {
                _search.clear();
                unawaited(history.clearFilters());
              },
            ),
        ],
      ),
    );
  }
}

/// Clear filters (`k-btn sm danger`): 40, an × 16, crimson.
class ClearFiltersButton extends StatelessWidget {
  const new({required this.onPressed, super.key});

  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return PosButton(
      label: l10n.historyClearFilters,
      size: PosButtonSize.sm,
      variant: PosButtonVariant.danger,
      // 12 a side, not sm's 14 (f11, f12: 2px narrower each side).
      padding: 12,
      onPressed: onPressed,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        spacing: tokens.space.x2,
        children: [
          Icon(LucideIcons.x, size: 16, color: c.dangerInk),
          Text(l10n.historyClearFilters, maxLines: 1),
        ],
      ),
    );
  }
}

/// The search (`.k-oh-fsrch`): 40 tall, padding 0 12, radius 10, white with
/// a 1.5px `#CBD3E2` edge (accent while focused), the magnifier 20 ink3 8
/// before the text, 16/600. No clear ×: Clear filters clears it.
class _SearchField extends StatefulWidget {
  const new({required this.controller, required this.onChanged});

  final TextEditingController controller;
  final ValueChanged<String> onChanged;

  static const edge = Color(0xFFCBD3E2);

  @override
  State<_SearchField> createState() => _SearchFieldState();
}

class _SearchFieldState extends State<_SearchField> {
  final _focus = FocusNode();

  @override
  void initState() {
    super.initState();
    _focus.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final text = tokens.text.sm.copyWith(fontWeight: FontWeight.w600);
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: _focus.requestFocus,
      child: Container(
        height: 40,
        constraints: const BoxConstraints(minWidth: 160),
        padding: const EdgeInsets.symmetric(horizontal: 12),
        decoration: BoxDecoration(
          color: c.surface,
          borderRadius: BorderRadius.circular(10),
          border: Border.all(
            color: _focus.hasFocus ? c.accent : _SearchField.edge,
            width: 1.5,
          ),
        ),
        child: Row(
          spacing: tokens.space.x2,
          children: [
            Icon(
              LucideIcons.search,
              size: tokens.sizes.icon,
              color: c.inkSubtle,
            ),
            Expanded(
              child: Material(
                type: MaterialType.transparency,
                child: TextField(
                  controller: widget.controller,
                  focusNode: _focus,
                  onChanged: widget.onChanged,
                  textInputAction: TextInputAction.search,
                  style: text.copyWith(color: c.ink),
                  cursorColor: c.accent,
                  // Collapsed, and none of the theme's padding, borders or
                  // fill: the box around it is the field.
                  decoration: InputDecoration(
                    isCollapsed: true,
                    contentPadding: EdgeInsets.zero,
                    filled: false,
                    border: InputBorder.none,
                    enabledBorder: InputBorder.none,
                    focusedBorder: InputBorder.none,
                    hintText: context.l10n.historySearchHint,
                    hintStyle: text.copyWith(color: c.inkSubtle),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// A filter pill (`.k-oh-fpill.o08-pill`): 40 tall, padding 0 12, radius
/// 10, white with a 1.5px `#D5DCEB` edge, 16/700 ink and a 16 chevron 8
/// after; [on] (off its default) accent-soft, accent edge, accent-ink.
/// A tap opens its menu of [options].
class _FilterPill<T> extends StatelessWidget {
  const new({
    required this.label,
    required this.on,
    required this.options,
    required this.chosen,
    required this.word,
    required this.onPick,
  });

  final String label;
  final bool on;
  final List<T> options;
  final T chosen;
  final String Function(T option) word;
  final ValueChanged<T> onPick;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final ink = on ? c.accentInk : c.ink;
    return Semantics(
      button: true,
      label: label,
      child: Builder(
        builder: (pill) => GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () async {
            final picked = await showPillMenu<T>(
              pill,
              options: options,
              chosen: chosen,
              word: word,
            );
            if (picked case final T option when option != chosen) {
              onPick(option);
            }
          },
          child: Container(
            height: 40,
            padding: const EdgeInsets.symmetric(horizontal: 12),
            decoration: BoxDecoration(
              color: on ? c.accentSoft : c.surface,
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: on ? c.accent : pillEdge, width: 1.5),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              spacing: tokens.space.x2,
              children: [
                ExcludeSemantics(
                  child: Text(
                    label,
                    maxLines: 1,
                    style: tokens.text.sm.bold
                        .lineHeight(1)
                        .copyWith(color: ink),
                  ),
                ),
                Icon(LucideIcons.chevronDown, size: 16, color: ink),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

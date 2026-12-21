import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/domain/move_merge.dart';
import 'package:pos_terminal/features/tables/domain/move_merge_session.dart';
import 'package:pos_terminal/features/tables/domain/table_display.dart';
import 'package:pos_terminal/features/tables/ui/floor_area_switch.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_entry.dart';
import 'package:pos_terminal/features/tables/ui/floor_header.dart';
import 'package:pos_terminal/features/tables/ui/floor_key.dart';
import 'package:pos_terminal/features/tables/ui/floor_tile.dart';
import 'package:pos_terminal/features/tables/ui/floor_viewport.dart';
import 'package:pos_terminal/features/tables/ui/move_merge_bar.dart';
import 'package:pos_terminal/features/tables/ui/table_display_menu.dart';

/// Tables: the outlet's floor (the prototype's `tables`, v0.8's latest
/// layer; slice T9c). On the canvas 16 in, a white panel: the header, then
/// the floor down to the panel's foot, with the zoom pill, the area switch
/// and the Key floating over it. A tap on a table opens its ticket; while
/// Move or Merge runs, its bar takes the header's place and a tap picks the
/// table.
class TablesPage extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<TablesPage> createState() => _TablesPageState();
}

class _TablesPageState extends ConsumerState<TablesPage> {
  final _view = FloorViewportController();
  bool _menuOpen = false;
  bool _keyOpen = false;

  /// The panel's 1px edge, `rgba(15,23,42,.12)`.
  static const _edge = Color(0x1F0F172A);

  /// The line over the floor.
  static const _floorLine = Color(0xFFE6EAF2);

  @override
  void dispose() {
    _view.dispose();
    super.dispose();
  }

  /// The floor's header, or Move and Merge's bar while [session] runs.
  Widget _header(MoveMergeState? session) => session == null
      ? FloorHeader(
          onMove: () => _startMode(MoveMergeMode.move),
          onMerge: () => _startMode(MoveMergeMode.merge),
          menuOpen: _menuOpen,
          onMenu: () => setState(() {
            _menuOpen = !_menuOpen;
            _keyOpen = false;
          }),
        )
      : MoveMergeBar(session: session);

  void _startMode(MoveMergeMode mode) {
    _closePopovers();
    ref.read(moveMergeSessionProvider.notifier).start(mode);
  }

  /// Edit floor plan, on the area on screen. Off now, the popover stays: its
  /// row says why, as the toast does.
  void _editFloorPlan(String? areaId) {
    if (ref.read(floorEditBlockProvider) == null) _closePopovers();
    unawaited(openFloorEditor(context, ref, areaId: areaId ?? ''));
  }

  void _closePopovers() {
    if (!_menuOpen && !_keyOpen) return;
    setState(() {
      _menuOpen = false;
      _keyOpen = false;
    });
  }

  void _openTable(String tableId) =>
      context.goNamed('table', pathParameters: {'tableId': tableId});

  @override
  Widget build(BuildContext context) {
    final floor = ref.watch(floorViewProvider);
    final session = ref.watch(moveMergeSessionProvider);
    final areas = floor?.areas ?? const <FloorArea>[];
    final selectedId = ref.watch(floorAreaProvider);
    final area = areas.isEmpty
        ? null
        : areas.firstWhere(
            (each) => each.id == selectedId,
            orElse: () => areas.first,
          );

    return PopScope(
      // Android's back closes the open ⋯ menu or Key first, then ends Move
      // or Merge, as its Cancel does (not while a confirm runs, which ends it
      // itself).
      canPop: session == null && !_menuOpen && !_keyOpen,
      onPopInvokedWithResult: (popped, _) {
        if (popped) return;
        if (_menuOpen || _keyOpen) return _closePopovers();
        if (session?.busy ?? true) return;
        ref.read(moveMergeSessionProvider.notifier).end();
      },
      child: _page(context, floor, area, session),
    );
  }

  Widget _page(
    BuildContext context,
    FloorView? floor,
    FloorArea? area,
    MoveMergeState? session,
  ) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final scrim = _menuOpen || _keyOpen;

    return Padding(
      padding: EdgeInsets.all(tokens.space.x4),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: c.surface,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: _edge),
        ),
        child: Padding(
          padding: const EdgeInsets.all(1),
          child: Stack(
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(24, 16, 24, 0),
                    child: _header(session),
                  ),
                  const SizedBox(height: 16),
                  const ColoredBox(
                    color: _floorLine,
                    child: SizedBox(height: 1),
                  ),
                  Expanded(
                    child: ClipRRect(
                      borderRadius: const BorderRadius.vertical(
                        bottom: Radius.circular(17),
                      ),
                      child: _floor(context, floor, area, session),
                    ),
                  ),
                ],
              ),
              if (scrim)
                Positioned.fill(
                  top: 16 + 52,
                  child: GestureDetector(
                    behavior: HitTestBehavior.opaque,
                    onTap: _closePopovers,
                  ),
                ),
              Positioned(
                right: 16,
                bottom: 16,
                child: FloorKeyButton(
                  open: _keyOpen,
                  onTap: () => setState(() {
                    _keyOpen = !_keyOpen;
                    _menuOpen = false;
                  }),
                ),
              ),
              if (_keyOpen)
                Positioned(
                  right: 16,
                  bottom: 16 + 50 + 8,
                  child: FloorKeyPanel(
                    free: area?.tables.where((t) => t.isFree).length ?? 0,
                    billed:
                        area?.tables
                            .where((t) => t.state == TableState.billed)
                            .length ??
                        0,
                  ),
                ),
              if (_menuOpen)
                Positioned(
                  // 52 under the ⋯ button's top, its right edge on the
                  // button's.
                  top: 16 + 6 + 52,
                  right: 24,
                  child: TableDisplayMenu(
                    chosen: ref.watch(tableDisplayProvider).shown,
                    onToggle: (display) =>
                        ref.read(tableDisplayProvider.notifier).toggle(display),
                    editBlock: ref.watch(floorEditBlockProvider),
                    onEditFloorPlan: () => _editFloorPlan(area?.id),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _floor(
    BuildContext context,
    FloorView? floor,
    FloorArea? area,
    MoveMergeState? session,
  ) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    // While the catalogue is read from the store (a moment): the bare floor,
    // no spinner to flash. None stored draws as no tables (C9).
    if (floor == null && ref.watch(catalogProvider).isLoading) {
      return const ColoredBox(color: FloorViewport.serviceFill);
    }
    final display = ref.watch(tableDisplayProvider).shown;
    final now = ref.watch(diningClockProvider);
    final areas = floor?.areas ?? const <FloorArea>[];
    final tables = area?.tables ?? const <FloorTableView>[];
    return Stack(
      children: [
        Positioned.fill(
          child: ValueListenableBuilder<double?>(
            valueListenable: _view.farZoom,
            builder: (context, farZoom, _) => FloorViewport(
              controller: _view,
              viewKey: serviceViewKey(area?.id ?? ''),
              tables: [for (final t in tables) FloorBoard.tableRect(t)],
              children: [
                for (final table in tables)
                  FloorTile(
                    key: ValueKey(table.id),
                    table: table,
                    display: display,
                    now: now,
                    far: farZoom != null,
                    zoom: farZoom ?? 1,
                    pick: session?.pickOf(table, floor!) ?? TilePick.none,
                    onTap: session == null
                        ? () => _openTable(table.id)
                        : () => ref
                              .read(moveMergeSessionProvider.notifier)
                              .tap(table.id),
                  ),
              ],
            ),
          ),
        ),
        if (areas.isEmpty)
          Positioned.fill(
            child: IgnorePointer(
              child: Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      l10n.tablesNoneTitle,
                      style: tokens.text.md.heavy.body.copyWith(color: c.ink),
                    ),
                    Text(
                      l10n.tablesNoneBody,
                      style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
                    ),
                  ],
                ),
              ),
            ),
          ),
        Positioned(
          left: 16,
          bottom: 16,
          child: FloorZoomPill(controller: _view),
        ),
        if (areas.isNotEmpty)
          Positioned(
            // Centred, and clear of the zoom pill in every language.
            left: 260,
            right: 260,
            bottom: 16,
            child: Center(
              child: FloorAreaSwitch(
                areas: areas,
                selectedId: area?.id,
                onSelect: (id) {
                  _closePopovers();
                  ref.read(floorAreaProvider.notifier).select(id);
                },
              ),
            ),
          ),
      ],
    );
  }
}

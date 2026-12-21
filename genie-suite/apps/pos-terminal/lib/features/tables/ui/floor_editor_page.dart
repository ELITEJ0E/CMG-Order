import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/ui/editor_gestures.dart';
import 'package:pos_terminal/features/tables/ui/editor_table_tile.dart';
import 'package:pos_terminal/features/tables/ui/floor_edit_bar.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_save.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_words.dart';
import 'package:pos_terminal/features/tables/ui/floor_studio_panel.dart';
import 'package:pos_terminal/features/tables/ui/floor_toast.dart';
import 'package:pos_terminal/features/tables/ui/floor_viewport.dart';

/// The floor plan editor (slices T9g and T9h; the prototype's `.k30-pg` in
/// edit): the edit bar in the navigation's place, then the floor on the
/// canvas, with the zoom pill, the Select / Hand switch and the studio panel
/// floating over it. Everything is done to the draft: Save layout sends it,
/// leaving drops it.
class FloorEditorPage extends ConsumerStatefulWidget {
  const new({required this.start, super.key});

  final FloorEditorStart start;

  @override
  ConsumerState<FloorEditorPage> createState() => _FloorEditorPageState();
}

class _FloorEditorPageState extends ConsumerState<FloorEditorPage> {
  final _view = FloorViewportController();
  final GlobalKey _floor = GlobalKey();

  late final _gestures = EditorGestures(
    view: _view,
    editor: () => ref.read(_provider),
    edit: _edit,
    change: (change) => _editor.change(change),
  );

  /// The editor's floor and its dots.
  static const _fill = Color(0xFFEEF2FA);
  static const _dot = Color(0xFFC5CFE0);

  /// The card's 1px edge, `rgba(15,23,42,.12)`.
  static const _edge = Color(0x1F0F172A);

  FloorEditorProvider get _provider => floorEditorProvider(widget.start);
  FloorEditor get _editor => ref.read(_provider.notifier);

  @override
  void dispose() {
    _gestures.dispose();
    _view.dispose();
    super.dispose();
  }

  /// Runs an edit and toasts what it came to, over the floor left of the
  /// panel.
  void _edit(DraftResult Function(FloorDraft draft) edit) {
    final outcome = _editor.edit(edit);
    if (outcome == null) return;
    ref
        .read(toastsProvider.notifier)
        .show(
          context.l10n.draftOutcome(outcome),
          tone: switch (outcome) {
            TableAdded() ||
            Duplicated() ||
            DuplicatedMany() => ToastTone.success,
            _ => ToastTone.neutral,
          },
          action: switch (outcome) {
            Deletion(:final step) => ToastAction.undo(context, () {
              // The toast can outlast the editor.
              if (mounted) _editor.change((draft) => draft.undoStep(step));
            }),
            _ => null,
          },
          placement: floorEditorToastPlacement(context),
        );
  }

  void _duplicate() {
    final before = ref.read(_provider).draft;
    _edit((draft) => draft.duplicate());
    final after = ref.read(_provider).draft;
    if (identical(after, before) ||
        after.tables.length == before.tables.length) {
      return;
    }
    _view.reveal([for (final copy in after.pickedTables) copy.rect]);
  }

  void _leave() => discardFloor(context, ref, widget.start);

  Offset _onFloor(Offset global) =>
      (_floor.currentContext!.findRenderObject()! as RenderBox).globalToLocal(
        global,
      );

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(_provider);
    final draft = state.draft;
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (popped, _) {
        if (!popped) _leave();
      },
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FloorEditBar(
            areas: draft.areas,
            current: draft.area,
            canUndo: draft.canUndo,
            saving: state.saving,
            onArea: (key) => _editor.change((draft) => draft.selectArea(key)),
            onAddArea: () =>
                unawaited(addFloorArea(context, ref, widget.start)),
            onUndo: () => _edit((draft) => draft.undo()),
            onDiscard: _leave,
            onSave: () => unawaited(saveFloor(context, ref, widget.start)),
          ),
          Expanded(
            child: AbsorbPointer(
              absorbing: state.saving,
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    color: PosTokens.of(context).colors.surface,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: _edge),
                  ),
                  child: Padding(
                    padding: const EdgeInsets.all(1),
                    // A stamp dragged off the panel is drawn over the bar too.
                    child: Stack(
                      clipBehavior: Clip.none,
                      children: [
                        Positioned.fill(child: _board(state)),
                        Positioned(
                          left: 16,
                          bottom: 16,
                          child: FloorZoomPill(controller: _view),
                        ),
                        Positioned(
                          left: 0,
                          right: FloorStudioPanel.room,
                          bottom: 16,
                          child: Center(
                            child: _ToolSwitch(
                              tool: state.tool,
                              onTool: _editor.setTool,
                            ),
                          ),
                        ),
                        Positioned(
                          top: 16,
                          right: 16,
                          bottom: 16,
                          child: FloorStudioPanel(
                            draft: draft,
                            tool: state.tool,
                            stamps: (
                              down: (event, shape) => _gestures.stampDown(
                                event,
                                _onFloor(event.position),
                                shape,
                              ),
                              move: (event) => _gestures.move(
                                event,
                                _onFloor(event.position),
                              ),
                              up: (event) =>
                                  _gestures.up(event, _onFloor(event.position)),
                              cancel: _gestures.cancel,
                            ),
                            onStamp: _gestures.addNear,
                            onEdit: _edit,
                            onDuplicate: _duplicate,
                            onDone: () =>
                                _editor.change((draft) => draft.clearPick()),
                          ),
                        ),
                        ValueListenableBuilder(
                          valueListenable: _gestures.stamp,
                          builder: (context, stamp, _) => stamp == null
                              ? const SizedBox.shrink()
                              : Positioned.fromRect(
                                  rect: stamp.box,
                                  child: StampGhost(
                                    shape: stamp.shape,
                                    name: draft.nextName(),
                                    clear: stamp.clear,
                                  ),
                                ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _board(FloorEditorState state) {
    final draft = state.draft;
    final c = PosTokens.of(context).colors;
    return Listener(
      key: _floor,
      onPointerDown: _gestures.floorDown,
      onPointerMove: (event) => _gestures.move(event, event.localPosition),
      onPointerUp: (event) => _gestures.up(event, event.localPosition),
      onPointerCancel: _gestures.cancel,
      child: ListenableBuilder(
        listenable: Listenable.merge([
          _gestures.held,
          _gestures.crossed,
          _view.farZoom,
        ]),
        builder: (context, _) => FloorViewport(
          controller: _view,
          viewKey: editorViewKey(draft.area),
          tables: [for (final table in draft.shown) table.rect],
          content: FloorBoard.rect.inflate(FloorBoard.grid),
          rightInset: FloorStudioPanel.room,
          fill: _fill,
          dot: _dot,
          dotRadius: 1.25,
          touch: FloorTouch.pinchOnly,
          borderRadius: BorderRadius.circular(17),
          underlay: IgnorePointer(
            child: CustomPaint(
              painter: GuidesPainter(
                guides: _gestures.guides,
                view: _view,
                colour: c.accent.withValues(alpha: .55),
              ),
            ),
          ),
          overlay: IgnorePointer(
            child: CustomPaint(
              painter: PickBoxPainter(box: _gestures.box, colour: c.accent),
            ),
          ),
          children: _tiles(draft),
        ),
      ),
    );
  }

  /// The area's tables, the picked over the others and the dragged over
  /// those.
  List<Widget> _tiles(FloorDraft draft) {
    final held = _gestures.held.value;
    final crossed = _gestures.crossed.value;
    final picked = draft.pick.keys.toSet();
    EditorHold holdOf(String key) => held != null && held.keys.contains(key)
        ? (held.clear ? EditorHold.dragged : EditorHold.blocked)
        : picked.contains(key) || crossed.contains(key)
        ? EditorHold.picked
        : EditorHold.none;
    final tiles = [
      for (final table in draft.shown)
        EditorTableTile(
          key: ValueKey(table.key),
          table: table,
          locked: draft.isLocked(table.key),
          farZoom: _view.farZoom.value,
          hold: holdOf(table.key),
          by: held != null && held.keys.contains(table.key)
              ? held.by
              : Offset.zero,
          onTap: () => _edit((draft) => draft.pickOne(table.key)),
        ),
    ];
    return [
      ...tiles.where((tile) => tile.hold == EditorHold.none),
      ...tiles.where((tile) => tile.hold == EditorHold.picked),
      ...tiles.where(
        (tile) =>
            tile.hold == EditorHold.dragged || tile.hold == EditorHold.blocked,
      ),
    ];
  }
}

/// Select or Hand (`.k30-tool`): what one finger does on the floor.
class _ToolSwitch extends StatelessWidget {
  const new({required this.tool, required this.onTool});

  final EditorTool tool;
  final ValueChanged<EditorTool> onTool;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Semantics(
      container: true,
      explicitChildNodes: true,
      label: l10n.floorEditorTool,
      child: FloorFloat(
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            _ToolButton(
              icon: LucideIcons.mousePointer2,
              label: l10n.floorEditorSelect,
              selected: tool == EditorTool.select,
              onTap: () => onTool(EditorTool.select),
            ),
            const SizedBox(width: 2),
            _ToolButton(
              icon: LucideIcons.hand,
              label: l10n.floorEditorHand,
              selected: tool == EditorTool.hand,
              onTap: () => onTool(EditorTool.hand),
            ),
          ],
        ),
      ),
    );
  }
}

class _ToolButton extends StatelessWidget {
  const new({
    required this.icon,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final String label;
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
      label: label,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 40,
          padding: const EdgeInsets.only(left: 12, right: 14),
          decoration: BoxDecoration(
            color: selected ? c.navy : null,
            borderRadius: BorderRadius.circular(10),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: 16, color: ink),
              const SizedBox(width: 8),
              Text(label, style: tokens.text.xs.bold.body.copyWith(color: ink)),
            ],
          ),
        ),
      ),
    );
  }
}

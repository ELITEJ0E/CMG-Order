import 'dart:async';
import 'dart:developer' as developer;

import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart' show Permission;
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/tables/data/floor_repository.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft_save.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'floor_editor.g.dart';

/// How the floor editor was entered: who approved it, and the area it opens
/// on. The editor route's `extra`.
@immutable
final class FloorEditorStart {
  const new({required this.approverId, required this.areaId});

  final String approverId;
  final String areaId;

  @override
  bool operator ==(Object other) =>
      other is FloorEditorStart &&
      other.approverId == approverId &&
      other.areaId == areaId;

  @override
  int get hashCode => Object.hash(approverId, areaId);

  @override
  String toString() => 'FloorEditorStart($approverId, $areaId)';
}

/// What one finger does on the editor's floor.
enum EditorTool {
  /// Moves a table, or draws a box over several.
  select,

  /// Pans the floor.
  hand,
}

/// The floor editor as it stands.
@immutable
final class FloorEditorState {
  const new({
    required this.draft,
    required this.approverId,
    required this.floorVersion,
    this.tool = EditorTool.select,
    this.saving = false,
    this.sendApprover = false,
    this.unanswered = const [],
  });

  final FloorDraft draft;
  final EditorTool tool;

  /// The manager whose PIN approved the edit; the save names them.
  final String approverId;

  /// The catalogue's `floor_version` the draft was drawn from: the one when
  /// the editor opened, whatever the catalogue says since, so a floor
  /// changed in Back Office meanwhile refuses the save. It moves on only to
  /// a floor this editor is known to have saved itself.
  final String floorVersion;

  /// A save is on its way: nothing can be changed.
  final bool saving;

  /// The server refused a save, and a manager approved it again: the next
  /// save names them even when this tablet's staff list says the person
  /// signed in needs no approval.
  final bool sendApprover;

  /// The floors sent since [floorVersion] that got no clear answer: the
  /// server may have taken one of them.
  final List<FloorDraftSave> unanswered;

  /// Whether Save has anything to do: the draft is not the saved floor, or
  /// may not be.
  bool get needsSave => draft.changed || unanswered.isNotEmpty;

  FloorEditorState copyWith({
    FloorDraft? draft,
    EditorTool? tool,
    String? approverId,
    String? floorVersion,
    bool? saving,
    bool? sendApprover,
    List<FloorDraftSave>? unanswered,
  }) => FloorEditorState(
    draft: draft ?? this.draft,
    tool: tool ?? this.tool,
    approverId: approverId ?? this.approverId,
    floorVersion: floorVersion ?? this.floorVersion,
    saving: saving ?? this.saving,
    sendApprover: sendApprover ?? this.sendApprover,
    unanswered: unanswered ?? this.unanswered,
  );
}

/// The floor plan being edited (slice T9g call 3). It lives while the
/// editor's page watches it: leaving drops the draft. Nothing is kept on
/// the device; [save] sends the whole floor to the server.
///
/// The edits are [FloorDraft]'s: [edit] runs one that can be refused,
/// [change] one that can't.
@riverpod
class FloorEditor extends _$FloorEditor {
  @override
  FloorEditorState build(FloorEditorStart start) {
    // The catalogue as it is now: a refresh while editing must not touch the
    // draft.
    final catalog = ref.read(catalogProvider).value;
    ref.listen(floorViewProvider, (_, floor) {
      state = state.copyWith(draft: state.draft.withLocked(_locked(floor)));
    });
    return FloorEditorState(
      draft: FloorDraft.fromCatalog(
        catalog?.areas ?? const [],
        areaId: start.areaId,
        locked: _locked(ref.read(floorViewProvider)),
      ),
      approverId: start.approverId,
      floorVersion: catalog?.floorVersion ?? '',
    );
  }

  static Set<String> _locked(FloorView? floor) => {
    for (final table in floor?.tables ?? const <FloorTableView>[])
      if (!table.isFree) table.id,
  };

  /// Runs an edit that answers an outcome, which is returned for its toast.
  /// Nothing while a save runs.
  DraftOutcome? edit(DraftResult Function(FloorDraft draft) edit) {
    if (state.saving) return null;
    final (:draft, :outcome) = edit(state.draft);
    state = state.copyWith(draft: draft);
    return outcome;
  }

  /// Runs an edit that is never refused ([FloorDraft.selectArea],
  /// [FloorDraft.pickMany], [FloorDraft.addArea], [FloorDraft.undoStep]).
  /// Nothing while a save runs.
  void change(FloorDraft Function(FloorDraft draft) change) {
    if (state.saving) return;
    state = state.copyWith(draft: change(state.draft));
  }

  void setTool(EditorTool tool) => state = state.copyWith(tool: tool);

  /// Another manager approved the save, after the server refused the one
  /// before: they are named from now on.
  void keepApprover(String approverId) =>
      state = state.copyWith(approverId: approverId, sendApprover: true);

  /// Sends the whole floor to the server, as drawn on the floor the editor
  /// opened on. Null, sending nothing, while another save runs.
  ///
  /// [FloorEditorState.saving] is on from here to the answer, the catalogue
  /// fetched after it and the floor drawn from that included. It stays on
  /// when the editor is to close (a floor saved or changed elsewhere).
  ///
  /// A floor changed by an earlier save of this editor, whose answer was
  /// lost, is this editor's own: see [_send].
  Future<FloorSaveAttempt?> save() async {
    final staff = ref.read(signedInStaffProvider);
    if (state.saving || staff == null) return null;
    final sent = state.draft.toSave(
      staffId: staff.id,
      approverId: state.sendApprover || !staff.holds(Permission.editFloorPlan)
          ? state.approverId
          : null,
      floorVersion: state.floorVersion,
    );
    state = state.copyWith(saving: true);
    var closes = false;
    try {
      // Kept: the editor can go while these run (the till locks).
      final attempt = await _send(
        sent,
        mine: state.unanswered,
        floors: ref.read(floorRepositoryProvider),
        catalogs: ref.read(catalogRepositoryProvider),
        cameras: ref.read(floorCamerasProvider.notifier),
      );
      closes = attempt.result is FloorSaved || attempt.result is FloorChanged;
      if (attempt.result case FloorInvalid(:final errors)) {
        // The server's own words, in English.
        developer.log('Floor save refused: $errors', name: 'tables');
      }
      return attempt;
    } finally {
      if (!closes && ref.mounted) state = state.copyWith(saving: false);
    }
  }

  /// Sends [sent] and waits until the floor is drawn from what came of it.
  ///
  /// When the floor changed, and to exactly one of [mine] (those this editor
  /// sent without hearing back), nobody else changed it: [sent] is saved
  /// already when it is that floor, else it is sent once more, drawn on that
  /// floor.
  Future<FloorSaveAttempt> _send(
    FloorDraftSave sent, {
    required List<FloorDraftSave> mine,
    required FloorRepository floors,
    required CatalogRepository catalogs,
    required FloorCamerasNotifier cameras,
  }) async {
    final shown = ref.mounted ? ref.read(catalogProvider).value?.version : null;
    final result = await floors.save(sent);
    switch (result) {
      case FloorSaved():
        // A saved floor opens at its Fit.
        cameras.reset();
        await _redrawn(catalogs, shown);
      case FloorOffline() || FloorFailed():
        if (ref.mounted) {
          state = state.copyWith(
            unanswered: List.unmodifiable([...state.unanswered, sent]),
          );
        }
      case FloorChanged():
        Catalog? now;
        try {
          await catalogs.refresh();
          if (await catalogs.stored() case final row?) {
            now = Catalog.tryFromRow(row);
          }
        } on ApiFailure {
          // The next poll brings it.
        }
        await _redrawn(catalogs, shown);
        final areas = now?.areas;
        if (now == null ||
            areas == null ||
            !mine.any((floor) => floor.isFloor(areas))) {
          break;
        }
        if (ref.mounted) {
          state = state.copyWith(
            floorVersion: now.floorVersion,
            unanswered: const [],
          );
        }
        if (!sent.isFloor(areas)) {
          return await _send(
            sent.drawnOn(now.floorVersion),
            // Never a third time.
            mine: const [],
            floors: floors,
            catalogs: catalogs,
            cameras: cameras,
          );
        }
        cameras.reset();
        return (
          result: FloorSaved(
            floorVersion: now.floorVersion,
            catalogVersion: now.version,
          ),
          sent: sent,
        );
      case FloorSaveFailure():
        break;
    }
    return (result: result, sent: sent);
  }

  /// Waits until the app reads the stored catalogue, when that is no longer
  /// the version [shown]: the floor then opens on the new plan, not on the
  /// old one for a frame (whose Fit it would keep).
  Future<void> _redrawn(CatalogRepository catalogs, String? shown) async {
    final stored = await catalogs.stored();
    if (!ref.mounted || stored == null || stored.version == shown) return;
    if (ref.read(catalogProvider).value?.version != shown) return;
    final arrived = Completer<void>();
    void arrive() {
      if (!arrived.isCompleted) arrived.complete();
    }

    final wait = ref.listen(catalogProvider, (_, _) => arrive());
    ref.onDispose(arrive);
    await arrived.future;
    wait.close();
  }

  /// The area the floor shows after [saved]: the one on screen here. A new
  /// area got its ID from the server, which keeps the areas' order, so it is
  /// found by its place; null while the catalogue isn't the saved one (its
  /// fetch failed), which has no such area yet.
  String? areaAfter(FloorSaved saved) {
    final draft = state.draft;
    final at = draft.areas.indexWhere((area) => area.key == draft.area);
    if (at < 0) return null;
    if (draft.areas[at].id case final id?) return id;
    final catalog = ref.read(catalogProvider).value;
    return catalog?.floorVersion == saved.floorVersion
        ? catalog?.areas.elementAtOrNull(at)?.id
        : null;
  }
}

/// A save the editor made: the floor sent, and the answer.
typedef FloorSaveAttempt = ({FloorSaveResult result, FloorDraftSave sent});

/// Why the floor plan can't be edited now.
enum FloorEditBlock {
  /// Only the server can save it.
  offline,

  /// The server refuses a save in training mode.
  training,
}

/// What keeps the floor editor shut, or null.
@riverpod
FloorEditBlock? floorEditBlock(Ref ref) {
  if (ref.watch(connectionMonitorProvider) is ConnectionOffline) {
    return FloorEditBlock.offline;
  }
  return ref.watch(trainingModeProvider) ? FloorEditBlock.training : null;
}

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_rules/pos_rules.dart' show Permission;
import 'package:pos_terminal/app/router.dart' show Routes;
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/tables/data/floor_repository.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/ui/add_area_dialog.dart';
import 'package:pos_terminal/features/tables/ui/floor_save_words.dart';
import 'package:pos_terminal/features/tables/ui/floor_toast.dart';

// What the floor editor's bar does beyond its edits (slice T9h): add an
// area, save, leave.

/// A failed save's words take longer to read than a toast's usual 2.6 s.
const _failureTime = Duration(seconds: 5);

/// "+ Area": asks for the name, then adds the area after the last, on
/// screen. With all the areas a floor can have, it only says so.
Future<void> addFloorArea(
  BuildContext context,
  WidgetRef ref,
  FloorEditorStart start,
) async {
  final provider = floorEditorProvider(start);
  if (ref.read(provider).draft.areasFull) {
    ref
        .read(toastsProvider.notifier)
        .show(
          context.l10n.floorEditorAreasFull(FloorDraft.maxAreas),
          placement: floorEditorToastPlacement(context),
        );
    return;
  }
  final name = await showAddAreaDialog(
    context,
    taken: (name) => ref.read(provider).draft.hasAreaNamed(name),
  );
  if (name == null || !context.mounted) return;
  ref.read(provider.notifier).change((draft) => draft.addArea(name));
}

/// "Save layout": the floor goes to the server and the editor closes on it.
/// With nothing changed it only closes, unless an earlier save went without
/// an answer: the server may have that floor. A failure says why and the editor
/// stays with its draft, except when Back Office changed the floor: that
/// draft can't be saved any more, so the editor closes on the new floor.
/// When the server wants another approval, a manager is asked and the save
/// runs again.
Future<void> saveFloor(
  BuildContext context,
  WidgetRef ref,
  FloorEditorStart start,
) async {
  final provider = floorEditorProvider(start);
  if (ref.read(provider).saving) return;
  if (!ref.read(provider).needsSave) {
    _close(context, ref, _areaOnLeaving(ref, start));
    return;
  }
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  final editor = ref.read(provider.notifier);
  while (true) {
    final attempt = await editor.save();
    // The till locked or was unpaired meanwhile: no one to tell.
    if (attempt == null || !context.mounted) return;
    final (:result, :sent) = attempt;
    if (result is FloorSaveFailure) {
      toasts.show(
        l10n.floorSaveFailure(result, sent),
        tone: ToastTone.failure,
        duration: _failureTime,
        placement: result is FloorChanged
            ? floorToastPlacement(context)
            : floorEditorToastPlacement(context),
      );
    }
    switch (result) {
      case FloorSaved():
        toasts.show(
          l10n.floorEditorSaved,
          tone: ToastTone.success,
          placement: floorToastPlacement(context),
        );
        _close(context, ref, editor.areaAfter(result) ?? start.areaId);
        return;
      case FloorChanged():
        _close(context, ref, start.areaId);
        return;
      case FloorNotAllowed():
        final approval = await requestApproval(
          context,
          Permission.editFloorPlan,
          what: l10n.floorEditorSaveApprovalWhat,
          approveLabel: l10n.floorEditorApprove,
        );
        if (approval == null || !context.mounted) return;
        editor.keepApprover(approval.approverId);
      case FloorSaveFailure():
        return;
    }
  }
}

/// Discard, and Android's back: leaves for the floor, saying so when
/// something had changed. Nothing while a save runs.
void discardFloor(BuildContext context, WidgetRef ref, FloorEditorStart start) {
  final FloorEditorState(:saving, :draft) = ref.read(
    floorEditorProvider(start),
  );
  if (saving) return;
  if (draft.changed) {
    ref
        .read(toastsProvider.notifier)
        .show(
          context.l10n.floorEditorDiscarded,
          placement: floorToastPlacement(context),
        );
  }
  _close(context, ref, _areaOnLeaving(ref, start));
}

/// The area on screen when it is a saved one, else the one the editor
/// opened on.
String _areaOnLeaving(WidgetRef ref, FloorEditorStart start) {
  final draft = ref.read(floorEditorProvider(start)).draft;
  return draft.areas.where((area) => area.key == draft.area).firstOrNull?.id ??
      start.areaId;
}

/// Leaves for the floor on [areaId]; the draft goes with the page.
void _close(BuildContext context, WidgetRef ref, String areaId) {
  ref.read(floorAreaProvider.notifier).select(areaId);
  context.go(Routes.home);
}

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_rules/pos_rules.dart' show Permission;
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/staff/ui/approve_and_run.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/domain/move_merge_session.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_words.dart';
import 'package:pos_terminal/features/tables/ui/floor_toast.dart';

/// Edit floor plan, from the floor's ⋯: a toast says why when it can't be
/// edited now; else a manager approves it, asked even of a manager, and the
/// editor opens on [areaId]. Cancelled, the floor stays as it is.
Future<void> openFloorEditor(
  BuildContext context,
  WidgetRef ref, {
  required String areaId,
}) async {
  final l10n = context.l10n;
  if (ref.read(floorEditBlockProvider) case final block?) {
    ref
        .read(toastsProvider.notifier)
        .show(
          l10n.floorEditBlock(block),
          tone: ToastTone.failure,
          placement: floorToastPlacement(context),
        );
    return;
  }
  final approval = await approveAndRun(
    context,
    ref,
    Permission.editFloorPlan,
    what: l10n.tablesEditFloorPlan,
    approveLabel: l10n.floorEditorApprove,
    // The approval is all there is: the save names the manager.
    run: (approval) async => approval,
    done: (_) => null,
    refused: (code) => code,
  );
  if (approval == null || !context.mounted) return;
  ref.read(moveMergeSessionProvider.notifier).end();
  ref.read(floorCamerasProvider.notifier).dropEditor();
  context.goNamed(
    'floor-editor',
    extra: FloorEditorStart(approverId: approval.approverId, areaId: areaId),
  );
}

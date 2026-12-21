import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/tables/data/floor_repository.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft_save.dart';

/// Why a floor save was not taken, in words (slice T9 call 20: the domain
/// has none).
extension FloorSaveWords on AppLocalizations {
  /// The toast for [failure], the answer to [sent].
  String floorSaveFailure(FloorSaveFailure failure, FloorDraftSave sent) {
    switch (failure) {
      case FloorOffline():
        return floorEditorSaveOffline;
      case FloorChanged():
        return floorEditorSaveChanged;
      case FloorTablesInUse(:final names):
        return floorEditorSaveTablesInUse(names.length, tableNames(names));
      case FloorNotAllowed():
        return floorEditorSaveNotAllowed;
      case FloorTraining():
        // Blocked in training before it is sent: the server hasn't had the
        // end yet.
        return trainingJustEnded;
      case FloorInvalid():
        final names = failure.refusedTableNames(sent);
        return names.isEmpty
            ? floorEditorSaveInvalid
            : floorEditorSaveNamesRefused(names.length, tableNames(names));
      case FloorFailed():
        return floorEditorSaveFailed;
    }
  }

  /// "T3", "T3 and T5", "T3, T5 and T7".
  String tableNames(List<String> names) => names.length < 2
      ? names.join()
      : orderDetailAnd(
          names.sublist(0, names.length - 1).join(', '),
          names.last,
        );
}

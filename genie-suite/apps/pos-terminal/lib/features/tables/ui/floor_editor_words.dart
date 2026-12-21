import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// The floor editor's display text (slice T9 call 20): the domain has none.
extension FloorEditorWords on AppLocalizations {
  /// The toast after an edit.
  String draftOutcome(DraftOutcome outcome) => switch (outcome) {
    TableAdded(:final name) => floorEditorToastAdded(name),
    NoAreaYet() => floorEditorToastNoArea,
    NoRoom() => floorEditorToastNoRoom,
    DropOverlaps() => floorEditorToastDropOverlaps,
    WouldOverlap(:final name?) => floorEditorToastOverlapsOne(name),
    WouldOverlap() => floorEditorToastOverlapsMany,
    TableLocked(:final name) => floorEditorToastLocked(name),
    Duplicated(:final from, :final to) => floorEditorToastDuplicated(from, to),
    DuplicatedMany(:final count) => floorEditorToastDuplicatedMany(count),
    Deleted(:final name) => floorEditorToastDeleted(name),
    DeletedMany(:final count) => floorEditorToastDeletedMany(count),
    NoRoomForShape() => floorEditorToastNoShapeRoom,
    NoRoomToTurn(:final name) => floorEditorToastNoTurnRoom(name),
    NameInvalid() => floorEditorToastNameInvalid,
    NameTaken(:final name) => floorEditorToastNameTaken(name),
    SavedNameReused(:final table, :final name) =>
      floorEditorToastSavedNameReused(table, name),
    NothingToUndo() => floorEditorToastNothingToUndo,
  };

  String shapeName(api.TableShapeValue shape) => switch (shape) {
    api.TableShapeValue.square => floorEditorSquare,
    api.TableShapeValue.circle => floorEditorCircle,
    api.TableShapeValue.long => floorEditorLong,
  };

  /// The picked tables' [names]: all, or the first six and how many more.
  String pickedNames(List<String> names) => names.length <= 6
      ? names.join(', ')
      : floorEditorNamesMore(names.take(6).join(', '), names.length - 6);

  /// Why the floor plan can't be edited now.
  String floorEditBlock(FloorEditBlock block) => switch (block) {
    FloorEditBlock.offline => tablesEditNeedsConnection,
    FloorEditBlock.training => trainingEndFirst,
  };
}

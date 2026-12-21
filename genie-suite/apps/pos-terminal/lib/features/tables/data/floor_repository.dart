import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft_save.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'floor_repository.g.dart';

/// How a floor save went: [FloorSaved], or why not ([FloorSaveFailure]).
sealed class FloorSaveResult {
  const new();
}

/// The server took the floor: its new [floorVersion] and the catalogue's
/// [catalogVersion].
final class FloorSaved extends FloorSaveResult {
  const new({required this.floorVersion, required this.catalogVersion});

  final String floorVersion;
  final String catalogVersion;
}

/// Why a floor save was not taken.
sealed class FloorSaveFailure extends FloorSaveResult {
  const new();
}

/// No answer: the save needs a connection (slice T9 decision 2).
final class FloorOffline extends FloorSaveFailure {
  const new();
}

/// 409 `floor_changed`: Back Office changed the floor since the editor
/// opened (slice T9 decision 3).
final class FloorChanged extends FloorSaveFailure {
  const new();
}

/// 409 `table_in_use`: the floor leaves out tables with an open order, by
/// name.
final class FloorTablesInUse extends FloorSaveFailure {
  new(List<String> names) : names = List.unmodifiable(names);

  final List<String> names;
}

/// 403 `manager_approval_required`: neither the staff member nor the
/// approval may edit the floor plan.
final class FloorNotAllowed extends FloorSaveFailure {
  const new();
}

/// 422: the floor breaks the server's checks, by field.
final class FloorInvalid extends FloorSaveFailure {
  new(Map<String, List<String>> errors) : errors = Map.unmodifiable(errors);

  final Map<String, List<String>> errors;

  static final _tableName = RegExp(r'^areas\.(\d+)\.tables\.(\d+)\.name$');

  /// The table names of [sent] the server refused: its fields name their
  /// place in the request (`areas.0.tables.3.name`). The app checks a name
  /// against the floor it knows, so this is usually the name of a table
  /// taken off the floor by an earlier save, which only the server remembers.
  List<String> refusedTableNames(FloorDraftSave sent) => [
    for (final field in errors.keys)
      if (_tableName.firstMatch(field) case final match?)
        ?sent.areas
            .elementAtOrNull(int.parse(match[1]!))
            ?.tables
            .elementAtOrNull(int.parse(match[2]!))
            ?.name,
  ];
}

/// 409 `training_mode`: the device is in training.
final class FloorTraining extends FloorSaveFailure {
  const new();
}

/// Any other failure.
final class FloorFailed extends FloorSaveFailure {
  const new(this.failure);

  final ApiFailure failure;
}

/// Saves the outlet's floor plan (`PUT floor`), then fetches the catalogue
/// again so the board redraws from the new floor.
class FloorRepository {
  new(this._api, this._catalogs);

  final api.TerminalApi _api;
  final CatalogRepository _catalogs;

  /// Sends [save]; answers the server's word, never throws for an answer
  /// it gives. A save taken is done even when the catalogue fetch after it
  /// fails: the next poll brings the new floor.
  Future<FloorSaveResult> save(FloorDraftSave save) async {
    final api.TerminalFloorUpdateResponse200 saved;
    try {
      final response = await apiCall(
        () => _api.floor.terminalFloorUpdate(body: save.toRequest()),
      );
      saved = response.data!;
    } on ApiFailure catch (failure) {
      return _failure(failure);
    }
    try {
      await _catalogs.refresh();
    } on ApiFailure {
      // As above: the next poll fetches it.
    }
    return FloorSaved(
      floorVersion: saved.floorVersion,
      catalogVersion: saved.catalogVersion,
    );
  }

  static FloorSaveFailure _failure(ApiFailure failure) => switch (failure) {
    ApiUnreachable() => const FloorOffline(),
    ApiProblem(status: 409, code: 'floor_changed') => const FloorChanged(),
    ApiProblem(status: 409, code: 'table_in_use', :final extensions) =>
      FloorTablesInUse([
        if (extensions['tables'] case final List<Object?> names)
          for (final name in names)
            if (name is String) name,
      ]),
    ApiProblem(status: 409, code: 'training_mode') => const FloorTraining(),
    ApiProblem(status: 403, code: 'manager_approval_required') =>
      const FloorNotAllowed(),
    ApiProblem(status: 422, :final errors) => FloorInvalid(errors),
    _ => FloorFailed(failure),
  };
}

@Riverpod(keepAlive: true)
FloorRepository floorRepository(Ref ref) => FloorRepository(
  ref.watch(terminalApiProvider),
  ref.watch(catalogRepositoryProvider),
);

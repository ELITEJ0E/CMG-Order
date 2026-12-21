import 'package:flutter/foundation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// A floor save (`PUT floor`, slice T9 call 17): the floor editor's draft
/// as the server takes it. The whole floor, its areas in order, each with
/// its tables in order; an area or a table with no [FloorDraftArea.id] /
/// [FloorDraftTable.id] is new. Made by staff member [staffId]; with
/// [approverId], a manager's PIN approved it (`edit_floor_plan`).
/// [floorVersion] is the catalogue's the editor started from.
@immutable
final class FloorDraftSave {
  new({
    required this.staffId,
    required this.floorVersion,
    required List<FloorDraftArea> areas,
    this.approverId,
  }) : areas = List.unmodifiable(areas);

  final String staffId;
  final String? approverId;
  final String floorVersion;
  final List<FloorDraftArea> areas;

  /// The same floor, drawn on [floorVersion] instead.
  FloorDraftSave drawnOn(String floorVersion) => FloorDraftSave(
    staffId: staffId,
    approverId: approverId,
    floorVersion: floorVersion,
    areas: areas,
  );

  /// Whether the catalogue's [floor] is exactly this one: the same areas in
  /// order, each with the same tables in order. An area or a table sent
  /// without an ID is there under any.
  bool isFloor(List<api.CatalogAreaResource> floor) =>
      floor.length == areas.length &&
      areas.indexed.every((each) => each.$2._is(floor[each.$1]));

  /// The request body.
  api.TerminalFloorUpdateRequest toRequest() => api.TerminalFloorUpdateRequest(
    staffId: staffId,
    approval: approverId == null
        ? null
        : api.TerminalFloorUpdateRequestApproval(
            staffId: approverId,
            permission:
                api.TerminalFloorUpdateRequestApprovalPermission.editFloorPlan,
          ),
    floorVersion: floorVersion,
    areas: [
      for (final area in areas)
        api.TerminalFloorUpdateRequestAreasItem(
          id: area.id,
          name: area.name,
          tables: [
            for (final table in area.tables)
              api.TerminalFloorUpdateRequestAreasItemTablesItem(
                id: table.id,
                name: table.name,
                seats: table.seats,
                shape: api.TableShapeKnown(table.shape),
                x: table.x,
                y: table.y,
                rotation: table.rotation,
              ),
          ],
        ),
    ],
  );
}

/// An area of a [FloorDraftSave]: [id] null for a new one.
@immutable
final class FloorDraftArea {
  new({
    required this.id,
    required this.name,
    required List<FloorDraftTable> tables,
  }) : tables = List.unmodifiable(tables);

  final String? id;
  final String name;
  final List<FloorDraftTable> tables;

  bool _is(api.CatalogAreaResource area) =>
      (id == null || id == area.id) &&
      name == area.name &&
      tables.length == area.tables.length &&
      tables.indexed.every((each) => each.$2._is(area.tables[each.$1]));
}

/// A table of a [FloorDraftArea]: [id] null for a new one; its place on the
/// board ([x], [y], the top-left corner on the 24 px grid) and [rotation]
/// (0, or 90 for a long table).
@immutable
final class FloorDraftTable {
  const new({
    required this.id,
    required this.name,
    required this.seats,
    required this.shape,
    required this.x,
    required this.y,
    required this.rotation,
  });

  final String? id;
  final String name;
  final int seats;
  final api.TableShapeValue shape;
  final int x;
  final int y;
  final int rotation;

  bool _is(api.CatalogTableResource table) =>
      (id == null || id == table.id) &&
      name == table.name &&
      seats == table.seats &&
      api.TableShapeKnown(shape) == table.shape &&
      x == table.x &&
      y == table.y &&
      rotation == table.rotation;
}

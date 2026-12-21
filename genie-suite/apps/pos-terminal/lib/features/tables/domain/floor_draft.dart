import 'dart:math' as math;
import 'dart:ui';

import 'package:flutter/foundation.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft_save.dart';
import 'package:pos_terminal/features/tables/domain/floor_geometry.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// An area of a [FloorDraft]. [key] names it within the draft: its
/// catalogue ID, or `new-area-<n>` while it has no [id].
@immutable
final class DraftArea {
  const new({required this.key, required this.id, required this.name});

  final String key;
  final String? id;
  final String name;

  @override
  bool operator ==(Object other) =>
      other is DraftArea &&
      other.key == key &&
      other.id == id &&
      other.name == name;

  @override
  int get hashCode => Object.hash(key, id, name);

  @override
  String toString() => 'DraftArea($key, $name)';
}

/// A table of a [FloorDraft]. [key] names it within the draft: its
/// catalogue ID, or `new-<n>` while it has no [id].
@immutable
final class DraftTable {
  const new({
    required this.key,
    required this.id,
    required this.areaKey,
    required this.name,
    required this.seats,
    required this.shape,
    required this.x,
    required this.y,
    this.turned = false,
  });

  final String key;
  final String? id;
  final String areaKey;
  final String name;
  final int seats;
  final api.TableShapeValue shape;

  /// The top-left corner on the board.
  final int x;
  final int y;

  /// A Long table stood on end.
  final bool turned;

  int get rotation => turned ? 90 : 0;

  Size get size => FloorBoard.tableSize(shape, rotation);

  /// Its box on the board.
  Rect get rect => Offset(x.toDouble(), y.toDouble()) & size;

  DraftTable copyWith({
    String? name,
    int? seats,
    api.TableShapeValue? shape,
    Offset? at,
    bool? turned,
  }) => DraftTable(
    key: key,
    id: id,
    areaKey: areaKey,
    name: name ?? this.name,
    seats: seats ?? this.seats,
    shape: shape ?? this.shape,
    x: at?.dx.toInt() ?? x,
    y: at?.dy.toInt() ?? y,
    turned: turned ?? this.turned,
  );

  @override
  bool operator ==(Object other) =>
      other is DraftTable &&
      other.key == key &&
      other.id == id &&
      other.areaKey == areaKey &&
      other.name == name &&
      other.seats == seats &&
      other.shape == shape &&
      other.x == x &&
      other.y == y &&
      other.turned == turned;

  @override
  int get hashCode =>
      Object.hash(key, id, areaKey, name, seats, shape, x, y, turned);

  @override
  String toString() =>
      'DraftTable($key, $name, $seats, ${shape.value}, $x, $y, $rotation)';
}

/// What is picked in the editor.
@immutable
sealed class FloorPick {
  const new();

  factory of(List<String> keys) => switch (keys) {
    [] => const NoPick(),
    [final key] => OnePick(key),
    _ => GroupPick(keys),
  };

  /// The picked tables' keys.
  List<String> get keys;

  @override
  bool operator ==(Object other) =>
      other is FloorPick && listEquals(other.keys, keys);

  @override
  int get hashCode => Object.hashAll(keys);

  @override
  String toString() => 'FloorPick($keys)';
}

final class NoPick extends FloorPick {
  const new();

  @override
  List<String> get keys => const [];
}

/// One table: its panel edits it.
final class OnePick extends FloorPick {
  const new(this.key);

  final String key;

  @override
  List<String> get keys => [key];
}

/// Two tables or more: they move, duplicate and go together.
final class GroupPick extends FloorPick {
  new(List<String> keys) : keys = List.unmodifiable(keys);

  @override
  final List<String> keys;
}

/// What an edit came to, for the toast; the words are the UI's.
@immutable
sealed class DraftOutcome {
  const new();

  /// Every outcome is a value: equal when its kind and figures are.
  List<Object?> get _values => const [];

  @override
  bool operator ==(Object other) =>
      other is DraftOutcome &&
      other.runtimeType == runtimeType &&
      listEquals(other._values, _values);

  @override
  int get hashCode => Object.hash(runtimeType, Object.hashAll(_values));

  @override
  String toString() => '${objectRuntimeType(this, 'DraftOutcome')}$_values';
}

final class TableAdded extends DraftOutcome {
  const new(this.name);

  final String name;

  @override
  List<Object?> get _values => [name];
}

/// The floor has no area yet, and a table stands in one.
final class NoAreaYet extends DraftOutcome {
  const new();
}

/// No clear place left for a new table in this area.
final class NoRoom extends DraftOutcome {
  const new();
}

/// A stamp dropped where it would overlap, or off the board.
final class DropOverlaps extends DraftOutcome {
  const new();
}

/// The table has an open order: it can't be edited until it is free.
final class TableLocked extends DraftOutcome {
  const new(this.name);

  final String name;

  @override
  List<Object?> get _values => [name];
}

/// A drag ended where [name] (null: one of several) can't stand.
final class WouldOverlap extends DraftOutcome {
  const new(this.name);

  final String? name;

  @override
  List<Object?> get _values => [name];
}

final class NoRoomForShape extends DraftOutcome {
  const new();
}

final class NoRoomToTurn extends DraftOutcome {
  const new(this.name);

  final String name;

  @override
  List<Object?> get _values => [name];
}

/// Not 1 to 4 letters or numbers.
final class NameInvalid extends DraftOutcome {
  const new();
}

final class NameTaken extends DraftOutcome {
  const new(this.name);

  /// The name as typed.
  final String name;

  @override
  List<Object?> get _values => [name];
}

final class Duplicated extends DraftOutcome {
  const new(this.from, this.to);

  final String from;
  final String to;

  @override
  List<Object?> get _values => [from, to];
}

final class DuplicatedMany extends DraftOutcome {
  const new(this.count);

  final int count;

  @override
  List<Object?> get _values => [count];
}

/// Tables were deleted; [FloorDraft.undoStep] with [step] brings them back
/// while nothing else changed since.
sealed class Deletion extends DraftOutcome {
  const new(this.step);

  final int step;
}

final class Deleted extends Deletion {
  const new(this.name, super.step);

  final String name;

  @override
  List<Object?> get _values => [name, step];
}

final class DeletedMany extends Deletion {
  const new(this.count, super.step);

  final int count;

  @override
  List<Object?> get _values => [count, step];
}

/// [table] can't be deleted: another saved table was given [name], the name
/// it is saved under, and the server gives a deleted table's name to no
/// other.
final class SavedNameReused extends DraftOutcome {
  const new(this.table, this.name);

  final String table;
  final String name;

  @override
  List<Object?> get _values => [table, name];
}

final class NothingToUndo extends DraftOutcome {
  const new();
}

/// An edit's answer: the draft after it (the same one when it was refused)
/// and what it came to (null: nothing to say).
typedef DraftResult = ({FloorDraft draft, DraftOutcome? outcome});

/// A snapshot [FloorDraft.undo] goes back to. [id] is never used again, so
/// a toast's Undo knows its own step.
@immutable
final class _Step {
  const new({
    required this.id,
    required this.areas,
    required this.tables,
    required this.area,
    required this.pick,
  });

  final int id;
  final List<DraftArea> areas;
  final List<DraftTable> tables;
  final String area;
  final FloorPick pick;
}

/// The floor plan being edited (slice T9g; the prototype's `S.fe30`): the
/// catalogue's areas and tables, changed here until Save sends the whole.
///
/// Immutable: each edit answers a [DraftResult]. Every place, name, count
/// and turn it makes passes the server's checks ([problems] lists any that
/// doesn't), so a save can't fail them.
@immutable
final class FloorDraft {
  new _({
    required List<DraftArea> areas,
    required List<DraftTable> tables,
    required this.area,
    required this.pick,
    required this.locked,
    required this._opening,
    required this._history,
    required this._serial,
  }) : areas = List.unmodifiable(areas),
       tables = List.unmodifiable(tables);

  /// The catalogue's [areas] as a draft, showing [areaId] (the first when
  /// it is not one of them), the tables in [locked] (catalogue IDs) not to
  /// be edited. A shape this app does not know is drawn, and saved, square.
  factory fromCatalog(
    List<api.CatalogAreaResource> areas, {
    required String areaId,
    required Set<String> locked,
  }) {
    final draftAreas = [
      for (final area in areas)
        DraftArea(key: area.id, id: area.id, name: area.name),
    ];
    final tables = [
      for (final area in areas)
        for (final table in area.tables)
          DraftTable(
            key: table.id,
            id: table.id,
            areaKey: area.id,
            name: table.name,
            seats: table.seats,
            shape: switch (table.shape) {
              api.TableShapeKnown(:final value) => value,
              _ => api.TableShapeValue.square,
            },
            x: table.x,
            y: table.y,
            turned: table.rotation == 90,
          ),
    ];
    return FloorDraft._(
      areas: draftAreas,
      tables: tables,
      area: draftAreas.any((area) => area.key == areaId)
          ? areaId
          : draftAreas.firstOrNull?.key ?? '',
      pick: const NoPick(),
      locked: Set.unmodifiable(locked),
      opening: (areas: draftAreas, tables: tables),
      history: const [],
      serial: 1,
    );
  }

  /// How many steps Undo goes back.
  static const int maxSteps = 60;

  /// The seats the stepper gives.
  static const int minSeats = 1;
  static const int maxSeats = 20;

  static final RegExp _name = RegExp(r'^[A-Za-z0-9]{1,4}$');
  static final RegExp _number = RegExp(r'^t(\d{1,9})$', caseSensitive: false);

  final List<DraftArea> areas;

  /// Every area's tables: the catalogue's in its order, then the new ones
  /// in the order made.
  final List<DraftTable> tables;

  /// The area on screen, by its key.
  final String area;
  final FloorPick pick;

  /// The tables with an open order, by catalogue ID.
  final Set<String> locked;

  /// The floor as the editor opened on it.
  final ({List<DraftArea> areas, List<DraftTable> tables}) _opening;
  final List<_Step> _history;

  /// Counts up for every new table, area and step, never back, so none is
  /// taken for another after an undo.
  final int _serial;

  bool get canUndo => _history.isNotEmpty;

  /// Whether a save would change the floor: undone back to the start, it
  /// would not.
  bool get changed =>
      !listEquals(areas, _opening.areas) ||
      !listEquals(tables, _opening.tables);

  List<DraftTable> inArea(String key) => [
    for (final table in tables)
      if (table.areaKey == key) table,
  ];

  /// The area on screen's tables.
  List<DraftTable> get shown => inArea(area);

  DraftTable? table(String key) =>
      tables.where((table) => table.key == key).firstOrNull;

  /// The table on screen at board point [at], the last drawn first.
  DraftTable? tableAt(Offset at) =>
      shown.where((table) => table.rect.contains(at)).lastOrNull;

  /// The tables on screen that [box] crosses and that can be picked.
  Set<String> crossing(Rect box) => {
    for (final table in shown)
      if (!isLocked(table.key) && table.rect.overlaps(box)) table.key,
  };

  bool isLocked(String key) => locked.contains(table(key)?.id);

  /// The picked tables, in the floor's order.
  List<DraftTable> get pickedTables {
    final keys = pick.keys.toSet();
    return [
      for (final table in tables)
        if (keys.contains(table.key)) table,
    ];
  }

  /// The one picked table, or null.
  DraftTable? get one => switch (pick) {
    OnePick(:final key) => table(key),
    _ => null,
  };

  bool hasAreaNamed(String name) {
    final wanted = name.trim().toLowerCase();
    return areas.any((area) => area.name.trim().toLowerCase() == wanted);
  }

  /// The most areas the server takes (`FloorController`: `areas` max 50).
  static const maxAreas = 50;

  /// Whether the floor has all the areas the server takes.
  bool get areasFull => areas.length >= maxAreas;

  /// A new table's name: "T" and one more than the highest T number on the
  /// catalogue's floor or this one, so a deleted table's number isn't given
  /// to another.
  String nextName() {
    var highest = 0;
    for (final table in _opening.tables.followedBy(tables)) {
      final number = _number.firstMatch(table.name)?.group(1);
      if (number != null) highest = math.max(highest, int.parse(number));
    }
    return 'T${highest + 1}';
  }

  // Edits.

  /// The stamp [shape] tapped: the table at the clear spot nearest
  /// ([middleX], [middleY]), picked.
  DraftResult addNear(
    api.TableShapeValue shape,
    double middleX,
    double middleY,
  ) {
    if (areas.isEmpty) return _refuse(const NoAreaYet());
    final size = FloorBoard.tableSize(shape, 0);
    final at = FloorGeometry.nearestClear(
      Offset(middleX - size.width / 2, middleY - size.height / 2),
      size,
      _boxes(),
      pad: FloorGeometry.pad,
    );
    return at == null ? _refuse(const NoRoom()) : _add(shape, at);
  }

  /// The stamp [shape] dropped with its corner at ([x], [y]).
  DraftResult dropAt(api.TableShapeValue shape, num x, num y) {
    if (areas.isEmpty) return _refuse(const NoAreaYet());
    final at = _snapped(x, y);
    return FloorGeometry.fits(at & FloorBoard.tableSize(shape, 0), _boxes())
        ? _add(shape, at)
        : _refuse(const DropOverlaps());
  }

  DraftResult _add(api.TableShapeValue shape, Offset at) {
    final table = DraftTable(
      key: 'new-$_serial',
      id: null,
      areaKey: area,
      name: nextName(),
      seats: FloorGeometry.seatsFor(shape),
      shape: shape,
      x: at.dx.toInt(),
      y: at.dy.toInt(),
    );
    return (
      draft: _step(tables: [...tables, table], pick: OnePick(table.key)),
      outcome: TableAdded(table.name),
    );
  }

  DraftResult pickOne(String key) {
    final table = this.table(key);
    if (table == null) return (draft: this, outcome: null);
    if (isLocked(key)) return _refuse(TableLocked(table.name));
    return (draft: _with(pick: OnePick(key)), outcome: null);
  }

  /// Picks the tables of [keys], less those that are locked.
  FloorDraft pickMany(Iterable<String> keys) => _with(pick: _free(keys));

  FloorDraft clearPick() => _with(pick: const NoPick());

  /// A drag's end: [keys] moved together by ([dx], [dy]), which land on
  /// the grid.
  DraftResult moveBy(Iterable<String> keys, num dx, num dy) {
    final moved = _free(keys);
    final by = _snapped(dx, dy);
    final keySet = moved.keys.toSet();
    if (by == Offset.zero || keySet.isEmpty) {
      return (draft: this, outcome: null);
    }
    if (!fitsMoved(keySet, by.dx, by.dy)) {
      return _refuse(
        WouldOverlap(keySet.length == 1 ? table(keySet.single)!.name : null),
      );
    }
    return (
      draft: _step(
        tables: [
          for (final table in tables)
            if (keySet.contains(table.key))
              table.copyWith(at: table.rect.topLeft + by)
            else
              table,
        ],
        pick: moved,
      ),
      outcome: null,
    );
  }

  /// Whether every one of [keys], moved together by ([dx], [dy]), has a
  /// clear place.
  bool fitsMoved(Set<String> keys, double dx, double dy) {
    final others = othersThan(keys);
    return tables
        .where((table) => keys.contains(table.key))
        .every(
          (table) =>
              FloorGeometry.fits(table.rect.shift(Offset(dx, dy)), others),
        );
  }

  /// The boxes of the area on screen's tables but [keys].
  List<Rect> othersThan(Set<String> keys) => [
    for (final table in shown)
      if (!keys.contains(table.key)) table.rect,
  ];

  /// The picked table's seats, 1 to 20; a count above, from Back Office,
  /// only goes down.
  DraftResult setSeats(int seats) {
    final table = one;
    if (table == null) return (draft: this, outcome: null);
    final most = math.max(maxSeats, table.seats);
    final to = seats.clamp(minSeats, most);
    if (to == table.seats) return (draft: this, outcome: null);
    return (draft: _replace(table.copyWith(seats: to)), outcome: null);
  }

  /// The picked table's shape, about its middle, or as near as it fits.
  DraftResult setShape(api.TableShapeValue shape) {
    final table = one;
    if (table == null || table.shape == shape) {
      return (draft: this, outcome: null);
    }
    return _reshape(
      table.copyWith(shape: shape, turned: false),
      const NoRoomForShape(),
    );
  }

  /// Turns the picked Long table 90°, about its middle, or as near as it
  /// fits.
  DraftResult turn() {
    final table = one;
    if (table == null || table.shape != api.TableShapeValue.long) {
      return (draft: this, outcome: null);
    }
    return _reshape(
      table.copyWith(turned: !table.turned),
      NoRoomToTurn(table.name),
    );
  }

  DraftResult _reshape(DraftTable to, DraftOutcome noRoom) {
    final middle = table(to.key)!.rect.center;
    final at = FloorGeometry.nearestClear(
      middle - to.size.center(Offset.zero),
      to.size,
      othersThan({to.key}),
    );
    if (at == null) return _refuse(noRoom);
    return (draft: _replace(to.copyWith(at: at)), outcome: null);
  }

  /// The picked table's name.
  DraftResult rename(String typed) {
    final table = one;
    final name = typed.trim();
    if (table == null || name == table.name) {
      return (draft: this, outcome: null);
    }
    if (!_name.hasMatch(name)) return _refuse(const NameInvalid());
    final wanted = name.toLowerCase();
    final taken = tables.any(
      (other) => other.key != table.key && other.name.toLowerCase() == wanted,
    );
    // The server keeps a deleted table's name with its record: only a new
    // table, which takes the record back, may have it.
    final deleted =
        table.id != null &&
        _opening.tables.any(
          (saved) =>
              saved.name.toLowerCase() == wanted &&
              this.table(saved.key) == null,
        );
    if (taken || deleted) return _refuse(NameTaken(name));
    return (draft: _replace(table.copyWith(name: name)), outcome: null);
  }

  /// Copies of the picked tables, each to its right or as near as it fits,
  /// until one has no room. The copies are picked.
  DraftResult duplicate() {
    var draft = this;
    final made = <DraftTable>[];
    for (final table in pickedTables) {
      final at = FloorGeometry.nearestClear(
        table.rect.topRight + const Offset(FloorBoard.grid, 0),
        table.size,
        [for (final each in draft.inArea(table.areaKey)) each.rect],
        pad: FloorGeometry.pad,
      );
      if (at == null) break;
      final copy = DraftTable(
        key: 'new-${_serial + made.length}',
        id: null,
        areaKey: table.areaKey,
        name: draft.nextName(),
        seats: table.seats,
        shape: table.shape,
        x: at.dx.toInt(),
        y: at.dy.toInt(),
        turned: table.turned,
      );
      made.add(copy);
      draft = draft._with(tables: [...draft.tables, copy]);
    }
    if (made.isEmpty) {
      return pick is NoPick
          ? (draft: this, outcome: null)
          : _refuse(const NoRoom());
    }
    return (
      draft: _step(
        tables: draft.tables,
        pick: FloorPick.of([for (final copy in made) copy.key]),
        used: made.length,
      ),
      outcome: made.length == 1
          ? Duplicated(pickedTables.first.name, made.single.name)
          : DuplicatedMany(made.length),
    );
  }

  /// Takes the picked tables off the floor.
  DraftResult delete() {
    final gone = pickedTables;
    if (gone.isEmpty) return (draft: this, outcome: null);
    final keys = {for (final table in gone) table.key};
    final left = [
      for (final table in tables)
        if (!keys.contains(table.key)) table,
    ];
    for (final table in gone) {
      final saved = _opening.tables
          .where((each) => each.key == table.key)
          .firstOrNull;
      if (saved == null) continue;
      final name = saved.name.toLowerCase();
      if (left.any((o) => o.id != null && o.name.toLowerCase() == name)) {
        return _refuse(SavedNameReused(table.name, saved.name));
      }
    }
    final draft = _step(tables: left, pick: const NoPick());
    final step = draft._history.last.id;
    return (
      draft: draft,
      outcome: gone.length == 1
          ? Deleted(gone.single.name, step)
          : DeletedMany(gone.length, step),
    );
  }

  /// Shows the area [key]. A group is let go; one picked table stays picked
  /// only in its own area.
  FloorDraft selectArea(String key) {
    if (!areas.any((area) => area.key == key)) return this;
    return _with(area: key, pick: one?.areaKey == key ? pick : const NoPick());
  }

  /// Adds the area [name] after the last and shows it. The name and the
  /// room for it are checked before ([hasAreaNamed], [areasFull]).
  FloorDraft addArea(String name) {
    assert(!areasFull, 'no room for another area');
    final added = DraftArea(
      key: 'new-area-$_serial',
      id: null,
      name: name.trim(),
    );
    return _step(
      areas: [...areas, added],
      area: added.key,
      pick: const NoPick(),
    );
  }

  /// Takes back the last step: its floor, area and pick.
  DraftResult undo() {
    if (_history.isEmpty) return _refuse(const NothingToUndo());
    final last = _history.last;
    final back = FloorDraft._(
      areas: last.areas,
      tables: last.tables,
      area: last.area,
      pick: last.pick,
      locked: locked,
      opening: _opening,
      history: _history.sublist(0, _history.length - 1),
      serial: _serial,
    );
    // A table picked then may have an open order now.
    return (draft: back._with(pick: back._free(last.pick.keys)), outcome: null);
  }

  /// Takes back [step] when it is still the last one, else nothing (a
  /// toast's Undo, pressed after another edit).
  FloorDraft undoStep(int step) =>
      _history.lastOrNull?.id == step ? undo().draft : this;

  /// The tables with an open order are [locked] now; one that is picked is
  /// let go.
  FloorDraft withLocked(Set<String> locked) {
    if (setEquals(locked, this.locked)) return this;
    final draft = _with(locked: Set.unmodifiable(locked));
    return draft._with(pick: draft._free(pick.keys));
  }

  /// The whole floor as Save sends it, made by [staffId] with the approval
  /// of [approverId] (null when they may save it themselves), drawn from
  /// the catalogue's [floorVersion].
  FloorDraftSave toSave({
    required String staffId,
    required String floorVersion,
    String? approverId,
  }) => FloorDraftSave(
    staffId: staffId,
    approverId: approverId,
    floorVersion: floorVersion,
    areas: [
      for (final area in areas)
        FloorDraftArea(
          id: area.id,
          name: area.name,
          tables: [
            for (final table in inArea(area.key))
              FloorDraftTable(
                id: table.id,
                name: table.name,
                seats: table.seats,
                shape: table.shape,
                x: table.x,
                y: table.y,
                rotation: table.rotation,
              ),
          ],
        ),
    ],
  );

  /// Every way this floor breaks the server's rules or the editor's (a test
  /// aid: always empty). A table standing where the catalogue has it is
  /// taken as it is.
  List<String> problems() {
    final problems = <String>[];
    final names = <String>{};
    final saved = {for (final table in _opening.tables) table.key: table};
    final kept = {for (final table in tables) table.id};
    for (final table in tables) {
      final name = table.name.toLowerCase();
      if (!names.add(name)) problems.add('$table: its name is taken');
      if (name.isEmpty || name.length > 20) problems.add('$table: its name');
      if (table.seats < 1 || table.seats > 99) problems.add('$table: seats');
      if (table.turned && table.shape != api.TableShapeValue.long) {
        problems.add('$table: turned');
      }
      if (!areas.any((area) => area.key == table.areaKey)) {
        problems.add('$table: its area');
      }
      if (table.id != null &&
          _opening.tables.any(
            (each) =>
                each.name.toLowerCase() == name && !kept.contains(each.id),
          )) {
        problems.add('$table: the name of a deleted table');
      }
      if (table.rect == saved[table.key]?.rect) continue;
      if (!FloorGeometry.onGrid(table.rect.left) ||
          !FloorGeometry.onGrid(table.rect.top)) {
        problems.add('$table: off the grid');
      }
      if (!FloorGeometry.fits(table.rect, [
        for (final other in inArea(table.areaKey))
          if (other.key != table.key) other.rect,
      ])) {
        problems.add('$table: overlaps, or too near the edge');
      }
    }
    if (areas.length > maxAreas) problems.add('${areas.length} areas');
    final areaNames = <String>{};
    for (final area in areas) {
      final name = area.name.trim();
      if (name.isEmpty || name.length > 50) problems.add('$area: its name');
      if (!areaNames.add(name.toLowerCase())) {
        problems.add('$area: its name is taken');
      }
    }
    return problems;
  }

  DraftResult _refuse(DraftOutcome outcome) => (draft: this, outcome: outcome);

  List<Rect> _boxes() => [for (final table in shown) table.rect];

  static Offset _snapped(num x, num y) => Offset(
    FloorGeometry.snap(x).toDouble(),
    FloorGeometry.snap(y).toDouble(),
  );

  /// A pick of [keys], less those locked or not on the floor.
  FloorPick _free(Iterable<String> keys) => FloorPick.of([
    for (final key in keys)
      if (table(key) != null && !isLocked(key)) key,
  ]);

  FloorDraft _replace(DraftTable to) => _step(
    tables: [
      for (final table in tables)
        if (table.key == to.key) to else table,
    ],
    pick: pick,
  );

  /// The draft after an edit of the floor, this one kept for Undo. [used]
  /// is how many serials the edit's new tables took.
  FloorDraft _step({
    required FloorPick pick,
    List<DraftArea>? areas,
    List<DraftTable>? tables,
    String? area,
    int used = 1,
  }) {
    final step = _Step(
      id: _serial,
      areas: this.areas,
      tables: this.tables,
      area: this.area,
      pick: this.pick,
    );
    final kept = _history.length < maxSteps
        ? _history
        : _history.sublist(_history.length - maxSteps + 1);
    return FloorDraft._(
      areas: areas ?? this.areas,
      tables: tables ?? this.tables,
      area: area ?? this.area,
      pick: pick,
      locked: locked,
      opening: _opening,
      history: [...kept, step],
      serial: _serial + used,
    );
  }

  FloorDraft _with({
    List<DraftTable>? tables,
    String? area,
    FloorPick? pick,
    Set<String>? locked,
  }) => FloorDraft._(
    areas: areas,
    tables: tables ?? this.tables,
    area: area ?? this.area,
    pick: pick ?? this.pick,
    locked: locked ?? this.locked,
    opening: _opening,
    history: _history,
    serial: _serial,
  );
}

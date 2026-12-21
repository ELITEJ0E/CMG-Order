import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart' show DioExceptionType;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/tables/data/floor_repository.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft_save.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/ui/editor_table_tile.dart';
import 'package:pos_terminal/features/tables/ui/floor_viewport.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import 'floor_fixtures.dart';
import 'floor_screen.dart';
import 'pump_app.dart';
import 'staff_fixtures.dart';

/// b12's seated tables: locked in the editor.
const b12Seated = ['T3', 'T4', 'T6', 'T7', 'T8', 'T9', 'T12'];

/// The floor editor (slice T9g) at `testNow` over [catalog] (default
/// [floorCatalog], the prototype's floor), an open order on each of [seated]
/// (tables of the fixture, by name), [staff] signed in (default Aisyah), and
/// the editor opened on [areaId] (default the first area) as if Faizal had
/// approved it.
Future<ProviderContainer> pumpFloorEditor(
  WidgetTester tester, {
  Catalog? catalog,
  List<String> seated = b12Seated,
  StaffMember? staff,
  String? areaId,
  List<Override> overrides = const [],
}) async {
  final shown = catalog ?? floorCatalog();
  final db = await floorDatabase(shown, b01: false);
  await storeServerOrders(db, [
    for (final (i, name) in seated.indexed) seatedOrderJson(name, i),
  ]);
  final container = await pumpPosApp(
    tester,
    catalog: shown,
    database: db,
    signedIn: staff ?? aisyah,
    overrides: overrides,
  );
  openEditor(container, areaId: areaId ?? shown.areas.firstOrNull?.id ?? '');
  await tester.pumpAndSettle();
  return container;
}

/// An open order with one burger on table [name], the [i]th of the test.
Map<String, Object?> seatedOrderJson(String name, int i) => openTableOrderJson(
  id: '0193b000-0000-7000-8000-00000000e1${i.toString().padLeft(2, '0')}',
  number: 401 + i,
  tableName: name,
  seatedAt: testNow.subtract(const Duration(minutes: 20)),
  lines: [
    tableLine(
      '0193b000-0000-7000-8000-00000000e2${i.toString().padLeft(2, '0')}',
      'BUR-001',
    ),
  ],
);

/// The start [pumpFloorEditor] opens with: Faizal's approval.
FloorEditorStart editorStart(String areaId) =>
    FloorEditorStart(approverId: faizal.id, areaId: areaId);

void openEditor(ProviderContainer container, {required String areaId}) =>
    container
        .read(routerProvider)
        .goNamed('floor-editor', extra: editorStart(areaId));

/// The draft on screen, opened on [areaId] (default the first area).
FloorDraft draftOf(ProviderContainer container, {String? areaId}) => container
    .read(
      floorEditorProvider(editorStart(areaId ?? floorCatalog().areas.first.id)),
    )
    .draft;

/// The table [name]'s tile in the editor.
Finder tileFinder(String name) => find.byWidgetPredicate(
  (widget) => widget is EditorTableTile && widget.table.name == name,
);

/// The stamp that adds a [shape] ("Circle").
Finder stampFinder(String shape) => find.bySemanticsLabel('Add a $shape table');

/// The editor's view of the board.
FloorCamera editorView(WidgetTester tester) =>
    tester.widget<FloorViewport>(find.byType(FloorViewport)).controller.view;

/// Where board point [at] is on the screen.
Offset onScreen(WidgetTester tester, Offset at) =>
    tester.getTopLeft(find.byType(FloorViewport)) +
    editorView(tester).toScreen(at);

/// Drags from [from] to [to] (on screen) in small moves, and holds there:
/// `up()` lets go.
Future<TestGesture> dragTo(
  WidgetTester tester,
  Offset from,
  Offset to, {
  int steps = 12,
}) async {
  final gesture = await tester.startGesture(from);
  for (var i = 1; i <= steps; i++) {
    await gesture.moveTo(Offset.lerp(from, to, i / steps)!);
    await tester.pump(const Duration(milliseconds: 16));
  }
  return gesture;
}

/// The floor's server as a screen test scripts it (slice T9h). A save is
/// recorded in [saves] and waits for [hold] when there is one; then the next
/// of [failures] answers it, or it is taken: the stored catalogue becomes
/// the floor sent, as the server's new one fetched after a save (its new
/// areas and tables with IDs, its versions moved).
///
/// [overrides] give it to the app, with a catalogue read from the store, as
/// the app's own is, and [refreshes] counting the fetches: each stores
/// [backOffice], the floor changed elsewhere, when there is one. A save drawn
/// on another floor than [backOffice] is refused, [FloorChanged].
class FakeFloorServer implements FloorRepository {
  late AppDatabase _db;

  final saves = <FloorDraftSave>[];
  final failures = <FloorSaveFailure>[];
  Completer<void>? hold;

  /// How many of the next saves are taken with their answer lost: the server
  /// has the floor ([backOffice]), the app hears nothing.
  int lostAnswers = 0;

  /// The catalogue can't be fetched: no connection.
  bool fetchFails = false;

  Catalog? backOffice;
  int refreshes = 0;

  /// Runs at each fetch, before it is answered.
  void Function()? onRefresh;

  List<Override> get overrides => [
    floorRepositoryProvider.overrideWith((ref) {
      _db = ref.watch(appDatabaseProvider);
      return this;
    }),
    catalogRepositoryProvider.overrideWith(
      (ref) => _Catalogs(
        this,
        database: ref.watch(appDatabaseProvider),
        api: ref.watch(terminalApiProvider),
        staff: ref.watch(staffRepositoryProvider),
      ),
    ),
    catalogProvider.overrideWith(
      (ref) => ref.watch(catalogRepositoryProvider).watch(),
    ),
  ];

  @override
  Future<FloorSaveResult> save(FloorDraftSave save) async {
    saves.add(save);
    await hold?.future;
    if (failures.isNotEmpty) return failures.removeAt(0);
    final changed = backOffice;
    if (changed != null && changed.floorVersion != save.floorVersion) {
      return const FloorChanged();
    }
    final json =
        changed?.resource.toJson() ??
        jsonDecode((await _db.select(_db.storedCatalogs).getSingle()).document)
            as Map<String, Object?>;
    _take(json, save);
    if (lostAnswers > 0) {
      lostAnswers--;
      backOffice = Catalog(
        resource: api.CatalogResource.fromJson(json),
        fetchedAt: testNow,
        checkedAt: testNow,
      );
      return const FloorOffline();
    }
    backOffice = null;
    await storeCatalog(_db, json);
    return FloorSaved(
      floorVersion: json['floor_version']! as String,
      catalogVersion: json['version']! as String,
    );
  }

  /// [save] as [json]'s floor. A new table takes back the record that has
  /// its name, as the server does (`FloorLayout::records`), when the floor
  /// names that record by no ID.
  void _take(Map<String, Object?> json, FloorDraftSave save) {
    final n = saves.length;
    final named = {
      for (final area in save.areas) ...[
        area.id,
        for (final table in area.tables) table.id,
      ],
    };
    final areaIds = <String, String>{};
    final tableIds = <String, String>{};
    void keep(Map<String, String> ids, Map<String, Object?> record) {
      final id = record['id']! as String;
      if (!named.contains(id)) ids[record['name']! as String] = id;
    }

    for (final area
        in (json['areas']! as List<Object?>).cast<Map<String, Object?>>()) {
      keep(areaIds, area);
      for (final table
          in (area['tables']! as List<Object?>).cast<Map<String, Object?>>()) {
        keep(tableIds, table);
      }
    }
    json['version'] = 'catalogue-after-save-$n';
    json['floor_version'] = 'floor-after-save-$n';
    json['areas'] = [
      for (final (i, area) in save.areas.indexed)
        {
          'id':
              area.id ??
              areaIds[area.name] ??
              '0193b000-0000-7000-8000-0000000a$n${_three(i)}',
          'name': area.name,
          'tables': [
            for (final (j, table) in area.tables.indexed)
              {
                'id':
                    table.id ??
                    tableIds[table.name] ??
                    '0193b000-0000-7000-8000-000000$n$i${_three(j)}00',
                'name': table.name,
                'seats': table.seats,
                'shape': table.shape.value,
                'x': table.x,
                'y': table.y,
                'rotation': table.rotation,
              },
          ],
        },
    ];
  }

  static String _three(int n) => n.toString().padLeft(3, '0');
}

/// Makes [json] the stored catalogue, as a fetch does.
Future<void> storeCatalog(AppDatabase db, Map<String, Object?> json) =>
    db.transaction(() async {
      final row = await db.select(db.storedCatalogs).getSingle();
      await db.delete(db.storedCatalogs).go();
      await db
          .into(db.storedCatalogs)
          .insert(
            row.copyWith(
              version: json['version']! as String,
              document: jsonEncode(json),
            ),
          );
    });

class _Catalogs extends CatalogRepository {
  new(
    this._server, {
    required super.database,
    required super.api,
    required super.staff,
  });

  final FakeFloorServer _server;

  @override
  Future<bool> refresh() async {
    _server.refreshes++;
    _server.onRefresh?.call();
    if (_server.fetchFails) {
      throw const ApiUnreachable(kind: DioExceptionType.connectionError);
    }
    final changed = _server.backOffice;
    if (changed == null) return false;
    await storeCatalog(_server._db, changed.resource.toJson());
    return true;
  }
}

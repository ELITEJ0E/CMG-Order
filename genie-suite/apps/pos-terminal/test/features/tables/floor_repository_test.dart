import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/tables/data/floor_repository.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft_save.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/api_container.dart';
import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_http.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';

/// The floor's save (slice T9 call 17): `PUT /floor` and what each answer
/// becomes.
void main() {
  const kept = FloorDraftTable(
    id: 'table-1',
    name: 'T1',
    seats: 2,
    shape: api.TableShapeValue.square,
    x: 48,
    y: 72,
    rotation: 0,
  );
  const added = FloorDraftTable(
    id: null,
    name: 'T13',
    seats: 6,
    shape: api.TableShapeValue.long,
    x: 240,
    y: 96,
    rotation: 90,
  );

  FloorDraftSave draft({String? approverId}) => FloorDraftSave(
    staffId: cashierId,
    approverId: approverId,
    floorVersion: 'floor-7',
    areas: [
      FloorDraftArea(
        id: 'area-1',
        name: 'Main Hall',
        tables: const [kept, added],
      ),
      FloorDraftArea(id: null, name: 'Patio', tables: const []),
    ],
  );

  test('a 422 names the tables whose names were refused', () {
    List<String> refused(List<String> fields) => FloorInvalid({
      for (final field in fields) field: const ['No.'],
    }).refusedTableNames(draft());

    expect(refused(['areas.0.tables.1.name', 'areas.0.tables.0.name']), [
      'T13',
      'T1',
    ]);
    // Another field, an area's name, and places the floor sent hasn't.
    expect(
      refused([
        'areas.0.tables.1.x',
        'areas.1.name',
        'areas.1.tables.0.name',
        'areas.7.tables.0.name',
      ]),
      isEmpty,
    );
  });

  group('over the wire', () {
    late List<RequestOptions> requests;

    FloorRepository repository(ResponseBody Function(RequestOptions) floor) {
      final harness = ApiHarness(
        respond: (options) => options.uri.path.endsWith('/floor')
            ? floor(options)
            : jsonBody(200, {}),
      );
      requests = harness.adapter.requests;
      return harness.container.read(floorRepositoryProvider);
    }

    Map<String, Object?> sentBody() {
      final data = requests.single.data;
      return (data is String ? jsonDecode(data) : data) as Map<String, Object?>;
    }

    test('sends the whole floor with its version, the staff member, and no '
        'approval without an approver', () async {
      final result = await repository(
        (_) => jsonBody(200, {
          'floor_version': 'floor-8',
          'catalog_version': 'catalog-9',
          'areas': <Object?>[],
        }),
      ).save(draft());

      expect(requests.single.method, 'PUT');
      final body = sentBody();
      expect(body['staff_id'], cashierId);
      expect(body['floor_version'], 'floor-7');
      expect(body.containsKey('approval'), isFalse);
      final [main, patio] = body['areas']! as List<Object?>;
      expect(main, {
        'id': 'area-1',
        'name': 'Main Hall',
        'tables': [
          {
            'id': 'table-1',
            'name': 'T1',
            'seats': 2,
            'shape': 'square',
            'x': 48,
            'y': 72,
            'rotation': 0,
          },
          {
            'id': null,
            'name': 'T13',
            'seats': 6,
            'shape': 'long',
            'x': 240,
            'y': 96,
            'rotation': 90,
          },
        ],
      });
      expect(patio, {'id': null, 'name': 'Patio', 'tables': <Object?>[]});
      expect(
        result,
        isA<FloorSaved>()
            .having((s) => s.floorVersion, 'floorVersion', 'floor-8')
            .having((s) => s.catalogVersion, 'catalogVersion', 'catalog-9'),
      );
    });

    test("a manager's approval goes with the save", () async {
      await repository(
        (_) => jsonBody(200, {
          'floor_version': 'floor-8',
          'catalog_version': 'catalog-9',
          'areas': <Object?>[],
        }),
      ).save(draft(approverId: managerId));

      expect(sentBody()['approval'], {
        'staff_id': managerId,
        'permission': Permission.editFloorPlan.value,
      });
    });

    for (final (name, answer, matcher) in [
      (
        '409 floor_changed',
        problemBody(409, 'floor_changed'),
        isA<FloorChanged>(),
      ),
      (
        '409 table_in_use',
        problemBody(
          409,
          'table_in_use',
          extra: {
            'tables': ['T3', 'P1'],
          },
        ),
        isA<FloorTablesInUse>().having((f) => f.names, 'names', ['T3', 'P1']),
      ),
      (
        '409 training_mode',
        problemBody(409, 'training_mode'),
        isA<FloorTraining>(),
      ),
      (
        '403 manager_approval_required',
        problemBody(403, 'manager_approval_required'),
        isA<FloorNotAllowed>(),
      ),
      (
        '422',
        problemBody(
          422,
          'validation_failed',
          extra: {
            'errors': {
              'areas.0.tables.1.name': ['The name is taken.'],
            },
          },
        ),
        isA<FloorInvalid>().having((f) => f.errors, 'errors', {
          'areas.0.tables.1.name': ['The name is taken.'],
        }),
      ),
      (
        '500',
        problemBody(500, 'server_error'),
        isA<FloorFailed>().having(
          (f) => f.failure,
          'failure',
          isA<ApiFailure>(),
        ),
      ),
    ]) {
      test('$name is its failure', () async {
        expect(await repository((_) => answer).save(draft()), matcher);
      });
    }

    test('no answer is offline', () async {
      expect(await repository(unreachable).save(draft()), isA<FloorOffline>());
    });
  });

  group('against the server', () {
    late Till till;

    setUp(() async {
      till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
      await till.pairAndSync();
    });

    tearDown(() => till.container.dispose());

    test('a save refreshes the catalogue with the new floor', () async {
      final before = (await till.catalog())!;
      final [main, ...] = before.areas;

      final result = await till.container
          .read(floorRepositoryProvider)
          .save(
            FloorDraftSave(
              staffId: managerId,
              floorVersion: before.floorVersion,
              areas: [
                FloorDraftArea(
                  id: main.id,
                  name: main.name,
                  tables: [
                    for (final table in main.tables.take(2))
                      FloorDraftTable(
                        id: table.id,
                        name: table.name,
                        seats: table.seats,
                        shape: api.TableShapeValue.square,
                        x: table.x,
                        y: table.y,
                        rotation: table.rotation,
                      ),
                    added,
                  ],
                ),
              ],
            ),
          );

      final saved = result as FloorSaved;
      final after = Catalog.tryFromRow(
        (await till.container.read(catalogRepositoryProvider).stored())!,
      )!;
      expect(after.version, saved.catalogVersion);
      expect(after.floorVersion, saved.floorVersion);
      expect(after.floorVersion, isNot(before.floorVersion));
      expect([for (final area in after.areas) area.name], ['Main Hall']);
      expect(
        [for (final t in after.areas.single.tables) t.name],
        ['T1', 'T2', 'T13'],
      );
      expect(after.areas.single.tables.last.id, isNotEmpty);
    });

    test(
      'a stale floor version is floor_changed, the catalogue as it was',
      () async {
        final before = (await till.catalog())!;
        final result = await till.container
            .read(floorRepositoryProvider)
            .save(
              FloorDraftSave(
                staffId: managerId,
                floorVersion: 'old',
                areas: const [],
              ),
            );
        expect(result, isA<FloorChanged>());
        expect((await till.catalog())!.version, before.version);
      },
    );
  });
}

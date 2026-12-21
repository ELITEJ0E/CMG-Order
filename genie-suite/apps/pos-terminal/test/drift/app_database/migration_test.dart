import 'dart:convert';

import 'package:drift/drift.dart';
import 'package:drift_dev/api/migrations_native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';

import 'generated/schema.dart';
import 'generated/schema_v1.dart' as v1;
import 'generated/schema_v2.dart' as v2;
import 'generated/schema_v3.dart' as v3;
import 'generated/schema_v4.dart' as v4;
import 'generated/schema_v5.dart' as v5;
import 'generated/schema_v6.dart' as v6;
import 'generated/schema_v7.dart' as v7;
import 'generated/schema_v8.dart' as v8;

/// Each schema the app has shipped (`drift_schemas/`), upgraded to the
/// current version and checked against the tables in the code.
void main() {
  driftRuntimeOptions.dontWarnAboutMultipleDatabases = true;
  late SchemaVerifier verifier;

  setUpAll(() => verifier = SchemaVerifier(GeneratedHelper()));

  for (final from in GeneratedHelper.versions) {
    test('a store at version $from upgrades to the current schema', () async {
      final schema = await verifier.schemaAt(from);
      final db = AppDatabase(schema.newConnection());
      addTearDown(db.close);
      await verifier.migrateAndValidate(db, db.schemaVersion);
    });
  }

  test('v1 to v2: a paired device keeps its staff and gets its sync state, '
      'carrying on from the sequence the server has', () async {
    await verifier.testWithDataIntegrity(
      oldVersion: 1,
      newVersion: 2,
      createOld: v1.DatabaseAtV1.new,
      createNew: v2.DatabaseAtV2.new,
      openTestedDatabase: AppDatabase.new,
      createItems: (batch, oldDb) {
        batch
          ..insert(
            oldDb.devices,
            v1.DevicesCompanion.insert(
              id: 'dev-1',
              name: 'Samsung SM-X200',
              tenantId: 3,
              lastSequence: 41,
              outletId: 'out-mvm',
              outletName: 'Mid Valley Megamall',
              outletTimezone: 'Asia/Kuala_Lumpur',
              counterId: 'ctr-1',
              counterName: 'Counter 1',
              counterNumber: 1,
              lastOrderNumber: 12,
              receiptBaseUrl: 'https://receipts.example.test',
              pairedAt: '2026-12-01T09:00:00.000Z',
            ),
          )
          ..insert(
            oldDb.staff,
            v1.StaffCompanion.insert(
              id: 'stf-1',
              code: 'HH-0142',
              name: 'Aisyah Rahman',
              shortName: 'Aisyah R.',
              role: 'cashier',
              permissions: '[]',
              pinHash: r'$2b$04$x',
              pinChangedAt: '2026-11-01T00:00:00.000Z',
              position: 0,
            ),
          );
      },
      validateItems: (newDb) async {
        expect(await newDb.select(newDb.devices).get(), hasLength(1));
        expect(await newDb.select(newDb.staff).get(), hasLength(1));
        expect(await newDb.select(newDb.syncState).get(), [
          const v2.SyncStateData(
            deviceId: 'dev-1',
            lastIssuedSequence: 41,
            feedShape: feedShape,
          ),
        ]);
        expect(await newDb.select(newDb.outbox).get(), isEmpty);
      },
    );
  });

  test('v2 to v3: the device, the records and the cursor stay, under the old '
      'feed shape; tax invoices are not offered until GET /device says, and '
      'the training sessions and tax invoices start empty', () async {
    await verifier.testWithDataIntegrity(
      oldVersion: 2,
      newVersion: 3,
      createOld: v2.DatabaseAtV2.new,
      createNew: v3.DatabaseAtV3.new,
      openTestedDatabase: AppDatabase.new,
      createItems: (batch, oldDb) {
        batch
          ..insert(
            oldDb.devices,
            v2.DevicesCompanion.insert(
              id: 'dev-1',
              name: 'Samsung SM-X200',
              tenantId: 3,
              lastSequence: 41,
              outletId: 'out-mvm',
              outletName: 'Mid Valley Megamall',
              outletTimezone: 'Asia/Kuala_Lumpur',
              counterId: 'ctr-1',
              counterName: 'Counter 1',
              counterNumber: 1,
              lastOrderNumber: 12,
              receiptBaseUrl: 'https://receipts.example.test',
              pairedAt: '2026-12-01T09:00:00.000Z',
            ),
          )
          ..insert(
            oldDb.syncState,
            v2.SyncStateCompanion.insert(
              deviceId: 'dev-1',
              lastIssuedSequence: 41,
              cursor: const Value('c-9'),
              feedShape: 1,
            ),
          )
          ..insert(
            oldDb.orders,
            v2.OrdersCompanion.insert(
              id: 'ord-1',
              changedAt: '2026-12-10T06:31:05.120Z',
              document: '{}',
              status: 'open',
              type: 'takeaway',
              counterId: 'ctr-1',
              businessDate: '2026-12-10',
              number: 1,
              displayNumber: 'T1-0001',
              openedAt: '2026-12-10T06:31:05.120Z',
            ),
          );
      },
      validateItems: (newDb) async {
        // An older shape than `feedShape`: the next pull drops the cursor
        // for a snapshot, which brings the new record types.
        expect(feedShape, greaterThan(1));
        expect(await newDb.select(newDb.syncState).get(), [
          const v3.SyncStateData(
            deviceId: 'dev-1',
            lastIssuedSequence: 41,
            cursor: 'c-9',
            feedShape: 1,
          ),
        ]);
        expect(await newDb.select(newDb.orders).get(), hasLength(1));
        final device = await newDb.select(newDb.devices).getSingle();
        expect(device.lastSequence, 41);
        expect(device.taxInvoices, 0);
        expect(await newDb.select(newDb.trainingSessions).get(), isEmpty);
        expect(await newDb.select(newDb.taxInvoices).get(), isEmpty);
      },
    );
  });

  test('v3 to v4: the outbox keeps its commands, with no records stored: '
      'their envelopes name them', () async {
    await verifier.testWithDataIntegrity(
      oldVersion: 3,
      newVersion: 4,
      createOld: v3.DatabaseAtV3.new,
      createNew: v4.DatabaseAtV4.new,
      openTestedDatabase: AppDatabase.new,
      createItems: (batch, oldDb) {
        batch.insert(
          oldDb.outbox,
          v3.OutboxCompanion.insert(
            commandId: 'cmd-1',
            sequence: 42,
            type: 'OrderHeld',
            envelope: '{}',
            outletId: 'out-mvm',
            status: 'pending',
            createdAt: '2026-12-10T06:31:05.120Z',
          ),
        );
      },
      validateItems: (newDb) async {
        final row = await newDb.select(newDb.outbox).getSingle();
        expect(row.commandId, 'cmd-1');
        expect(row.sequence, 42);
        expect(row.records, null);
      },
    );
  });

  test('v4 to v5: each payment of a stored order gets its provider_name, a '
      'copy of its provider, in both documents (B4b)', () async {
    String order(List<Map<String, Object?>> payments) =>
        jsonEncode({'id': 'ord-1', 'payments': payments});
    final card = {'id': 'pay-1', 'tender': 'card', 'provider': 'visa'};
    final cash = {'id': 'pay-2', 'tender': 'cash', 'provider': null};
    final named = {
      'id': 'pay-3',
      'tender': 'ewallet',
      'provider': 'grabpay',
      'provider_name': 'GrabPay',
    };

    await verifier.testWithDataIntegrity(
      oldVersion: 4,
      newVersion: 5,
      createOld: v4.DatabaseAtV4.new,
      createNew: v5.DatabaseAtV5.new,
      openTestedDatabase: AppDatabase.new,
      createItems: (batch, oldDb) {
        v4.OrdersCompanion row(String id, String document, String? server) =>
            v4.OrdersCompanion.insert(
              id: id,
              changedAt: '2026-12-10T06:31:05.120Z',
              document: document,
              serverDocument: Value(server),
              status: 'completed',
              type: 'takeaway',
              counterId: 'ctr-1',
              businessDate: '2026-12-10',
              number: 1,
              displayNumber: 'T1-0001',
              openedAt: '2026-12-10T06:31:05.120Z',
            );
        batch
          ..insert(
            oldDb.orders,
            row('ord-1', order([card, cash]), order([card])),
          )
          ..insert(oldDb.orders, row('ord-2', order([named]), null));
      },
      validateItems: (newDb) async {
        final rows = {
          for (final row in await newDb.select(newDb.orders).get()) row.id: row,
        };
        expect(
          jsonDecode(rows['ord-1']!.document),
          jsonDecode(
            order([
              {...card, 'provider_name': 'visa'},
              {...cash, 'provider_name': null},
            ]),
          ),
        );
        expect(
          jsonDecode(rows['ord-1']!.serverDocument!),
          jsonDecode(
            order([
              {...card, 'provider_name': 'visa'},
            ]),
          ),
        );
        // One already named is left as it was.
        expect(rows['ord-2']!.document, order([named]));
        expect(rows['ord-2']!.serverDocument, null);
      },
    );
  });

  test('v5 to v6: each item of the stored catalogue gets a null image_url, '
      'so it still reads; one that has them is left as it was (B5p)', () async {
    final withPhotos = hungryHouseCatalogJson();
    final before = jsonEncode({
      ...withPhotos,
      'items': [
        for (final item in withPhotos['items']! as List<Object?>)
          {...item! as Map<String, Object?>}..remove('image_url'),
      ],
    });
    final current = jsonEncode(withPhotos);

    await verifier.testWithDataIntegrity(
      oldVersion: 5,
      newVersion: 6,
      createOld: v5.DatabaseAtV5.new,
      createNew: v6.DatabaseAtV6.new,
      openTestedDatabase: AppDatabase.new,
      createItems: (batch, oldDb) {
        v5.CatalogCompanion row(String outletId, String document) =>
            v5.CatalogCompanion.insert(
              outletId: outletId,
              version: 'v-$outletId',
              document: document,
              fetchedAt: '2026-12-10T06:31:05.120Z',
              checkedAt: '2026-12-10T06:31:05.120Z',
            );
        batch
          ..insert(oldDb.catalog, row('out-1', before))
          ..insert(oldDb.catalog, row('out-2', current));
      },
      validateItems: (newDb) async {
        final rows = {
          for (final row in await newDb.select(newDb.catalog).get())
            row.outletId: row,
        };
        // What Catalog.tryFromRow reads.
        final catalog = api.CatalogResource.fromJson(
          jsonDecode(rows['out-1']!.document) as Map<String, Object?>,
        );
        expect(catalog.items, hasLength(65));
        expect(catalog.items.map((item) => item.imageUrl).toSet(), {null});
        // The version stays: the next pull fetches the photos.
        expect(rows['out-1']!.version, 'v-out-1');
        expect(rows['out-2']!.document, current);
      },
    );
  });

  test('v6 to v7: the paired device stays, with no members until GET /device '
      'says', () async {
    await verifier.testWithDataIntegrity(
      oldVersion: 6,
      newVersion: 7,
      createOld: v6.DatabaseAtV6.new,
      createNew: v7.DatabaseAtV7.new,
      openTestedDatabase: AppDatabase.new,
      createItems: (batch, oldDb) => batch.insert(
        oldDb.devices,
        v6.DevicesCompanion.insert(
          id: 'dev-1',
          name: 'Samsung SM-X200',
          tenantId: 3,
          lastSequence: 41,
          outletId: 'out-mvm',
          outletName: 'Mid Valley Megamall',
          outletTimezone: 'Asia/Kuala_Lumpur',
          counterId: 'ctr-1',
          counterName: 'Counter 1',
          counterNumber: 1,
          lastOrderNumber: 12,
          receiptBaseUrl: 'https://receipts.example.test',
          pairedAt: '2026-12-01T09:00:00.000Z',
        ),
      ),
      validateItems: (newDb) async {
        final device = await newDb.select(newDb.devices).getSingle();
        expect(device.id, 'dev-1');
        expect(device.lastSequence, 41);
        expect(device.members, 0);
      },
    );
  });

  test('v7 to v8: the orders and the unsent commands stay, and there are no '
      'practice orders', () async {
    await verifier.testWithDataIntegrity(
      oldVersion: 7,
      newVersion: 8,
      createOld: v7.DatabaseAtV7.new,
      createNew: v8.DatabaseAtV8.new,
      openTestedDatabase: AppDatabase.new,
      createItems: (batch, oldDb) => batch
        ..insert(
          oldDb.orders,
          v7.OrdersCompanion.insert(
            id: 'ord-1',
            changedAt: '2026-12-10T06:31:05.120Z',
            document: '{"id":"ord-1"}',
            status: 'open',
            type: 'takeaway',
            counterId: 'ctr-1',
            businessDate: '2026-12-10',
            number: 421,
            displayNumber: 'T1-0421',
            openedAt: '2026-12-10T06:31:05.120Z',
          ),
        )
        ..insert(
          oldDb.outbox,
          v7.OutboxCompanion.insert(
            commandId: 'cmd-1',
            sequence: 42,
            type: 'OrderHeld',
            envelope: '{"sequence":42}',
            outletId: 'out-mvm',
            status: 'pending',
            createdAt: '2026-12-10T06:31:05.120Z',
          ),
        ),
      validateItems: (newDb) async {
        final order = await newDb.select(newDb.orders).getSingle();
        expect(
          (order.id, order.number, order.status, order.document),
          ('ord-1', 421, 'open', '{"id":"ord-1"}'),
        );
        final command = await newDb.select(newDb.outbox).getSingle();
        expect(
          (command.commandId, command.sequence, command.envelope),
          ('cmd-1', 42, '{"sequence":42}'),
        );
        expect(await newDb.select(newDb.practiceOrders).get(), isEmpty);
      },
    );
  });

  test('v1 to v2: an unpaired store gets no sync state', () async {
    await verifier.testWithDataIntegrity(
      oldVersion: 1,
      newVersion: 2,
      createOld: v1.DatabaseAtV1.new,
      createNew: v2.DatabaseAtV2.new,
      openTestedDatabase: AppDatabase.new,
      createItems: (batch, oldDb) {},
      validateItems: (newDb) async {
        expect(await newDb.select(newDb.syncState).get(), isEmpty);
      },
    );
  });
}

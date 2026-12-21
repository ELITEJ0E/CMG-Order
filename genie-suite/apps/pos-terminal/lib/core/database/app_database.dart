import 'package:drift/drift.dart';
import 'package:drift_flutter/drift_flutter.dart';
import 'package:pos_rules/pos_rules.dart'
    show RecordType, TrainingEnded, TrainingStarted;
import 'package:pos_terminal/core/database/app_database.drift.dart';
import 'package:pos_terminal/core/database/app_database.steps.dart';
import 'package:pos_terminal/core/database/catalog_image_urls.dart';
import 'package:pos_terminal/core/database/outbox_refs.dart';
import 'package:pos_terminal/core/database/payment_names.dart';
import 'package:pos_terminal/core/database/sync_tables.dart';
import 'package:pos_terminal/core/database/tables.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

export 'package:pos_terminal/core/database/sync_tables.dart';
export 'package:pos_terminal/core/database/sync_tables.drift.dart';
export 'package:pos_terminal/core/database/tables.dart';
export 'package:pos_terminal/core/database/tables.drift.dart';

part 'app_database.g.dart';

/// The record types this app reads from the change feed, as a number kept
/// with the cursor: raise it when the app learns a new record type, so the
/// next pull starts from a snapshot and the new records arrive.
///
/// 1: orders, business days, drawer sessions, clock entries. 2: training
/// sessions (B15) and tax invoices (B14a).
const feedShape = 2;

/// The device's local store (SQLite through drift): the device and its
/// staff, the catalogue, the outlet's records and the command outbox.
///
/// Schema changes: bump [schemaVersion], run
/// `fvm dart run drift_dev make-migrations`, and write the step it asks for
/// in [migration] (the app's README, "The local store").
@DriftDatabase(
  tables: [
    Devices,
    StaffMembers,
    SyncState,
    Outbox,
    StoredOrders,
    StoredBusinessDays,
    StoredDrawerSessions,
    StoredClockEntries,
    StoredTrainingSessions,
    StoredTaxInvoices,
    StoredCatalogs,
    PracticeOrders,
  ],
)
class AppDatabase extends $AppDatabase {
  new(super.e);

  /// The database file in the app's private storage.
  factory open() => AppDatabase(driftDatabase(name: 'pos'));

  @override
  int get schemaVersion => 8;

  @override
  MigrationStrategy get migration => MigrationStrategy(
    onCreate: (m) => m.createAll(),
    onUpgrade: stepByStep(
      from1To2: (m, schema) async {
        await m.createTable(schema.syncState);
        await m.createTable(schema.outbox);
        await m.createIndex(schema.outboxLiveSequence);
        await m.createTable(schema.orders);
        await m.createIndex(schema.ordersCounterNumber);
        await m.createIndex(schema.ordersStatus);
        await m.createTable(schema.businessDays);
        await m.createTable(schema.drawerSessions);
        await m.createTable(schema.clockEntries);
        await m.createTable(schema.catalog);
        // A paired device's commands carry on from the server's count.
        await m.database.customStatement(
          'INSERT INTO sync_state '
          '(device_id, last_issued_sequence, feed_shape) '
          'SELECT id, last_sequence, $feedShape FROM devices',
        );
      },
      // `feedShape` 2: the next pull is a snapshot, which brings them. The
      // device's `tax_invoices` is false until the next `GET /device`.
      from2To3: (m, schema) async {
        await m.addColumn(schema.devices, schema.devices.taxInvoices);
        await m.createTable(schema.trainingSessions);
        await m.createTable(schema.taxInvoices);
        await m.createIndex(schema.taxInvoicesOrder);
      },
      // The records each command changed (a cash payment's drawer too, T7);
      // null on the rows already there, whose envelopes name theirs.
      from3To4: (m, schema) async {
        await m.addColumn(schema.outbox, schema.outbox.records);
      },
      // No table changes: each payment of a stored order document gets its
      // `provider_name` (B4b), which the reader now requires.
      from4To5: (m, schema) => PaymentNames.addToStoredOrders(m.database),
      // No table changes: each item of the stored catalogue gets its
      // `image_url` (B5p), which the reader now requires.
      from5To6: (m, schema) => CatalogImageUrls.addToStoredCatalog(m.database),
      // Whether the Tenant has members (B11): false until the next
      // `GET /device`.
      from6To7: (m, schema) async {
        await m.addColumn(schema.devices, schema.devices.members);
      },
      // The practice orders, a table of their own (T16).
      from7To8: (m, schema) async {
        await m.createTable(schema.practiceOrders);
        await m.createIndex(schema.practiceOrdersSessionStatus);
      },
    ),
    beforeOpen: (details) async {
      await customStatement('PRAGMA foreign_keys = ON');
      // A deleted or blanked row is overwritten, not only unlinked: the outbox
      // holds customers' numbers until they are sent. It covers this file
      // alone, so keep SQLite's default journal (deleted at each commit): a
      // write-ahead log would keep them readable beside it.
      await customStatement('PRAGMA secure_delete = ON');
    },
  );

  /// Deletes every row of every table: a revoked device forgets its data.
  ///
  /// With [keepUnsent], the commands the server never had (`pending`) stay,
  /// with the records they change, so a tablet revoked while offline sends
  /// its sales once paired again at the same outlet (`DeviceRepository`).
  /// Drop [keepUnsent] to forget them too.
  ///
  /// Practice goes either way: the practice orders, the training sessions,
  /// and the unsent start or end of one. They were the old pairing's, and
  /// sent by the next they would put it in training unasked.
  Future<void> clearAll({bool keepUnsent = false}) => transaction(() async {
    if (!keepUnsent) {
      for (final table in allTables) {
        await delete(table).go();
      }
      return;
    }

    await (delete(outbox)..where(
          (c) =>
              c.type.isIn([TrainingStarted.typeName, TrainingEnded.typeName]),
        ))
        .go();
    final kept = await (select(
      outbox,
    )..where((c) => c.status.equals('pending'))).get();
    final keep = <RecordType, Set<String>>{
      for (final type in RecordType.values) type: <String>{},
    };
    for (final command in kept) {
      for (final ref in OutboxRefs.of(
        records: command.records,
        envelope: command.envelope,
        outletId: command.outletId,
      )) {
        keep[ref.type]!.add(ref.id);
      }
    }

    await (delete(outbox)..where((c) => c.status.equals('pending').not())).go();
    await (delete(
      storedOrders,
    )..where((r) => r.id.isNotIn(keep[RecordType.order]!))).go();
    await (delete(
      storedBusinessDays,
    )..where((r) => r.id.isNotIn(keep[RecordType.businessDay]!))).go();
    await (delete(
      storedDrawerSessions,
    )..where((r) => r.id.isNotIn(keep[RecordType.drawerSession]!))).go();
    await (delete(
      storedClockEntries,
    )..where((r) => r.id.isNotIn(keep[RecordType.clockEntry]!))).go();
    await (delete(
      storedTrainingSessions,
    )..where((r) => r.id.isNotIn(keep[RecordType.trainingSession]!))).go();
    for (final table in <TableInfo<Table, Object?>>[
      devices,
      staffMembers,
      syncState,
      storedTaxInvoices,
      storedCatalogs,
      practiceOrders,
    ]) {
      await delete(table).go();
    }
  });
}

/// The opened store. `main()` opens it and overrides this; tests use an
/// in-memory one.
@Riverpod(keepAlive: true)
AppDatabase appDatabase(Ref ref) =>
    throw StateError('appDatabaseProvider is set by main() (or a test).');

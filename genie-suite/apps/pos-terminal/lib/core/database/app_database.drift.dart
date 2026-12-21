// dart format width=80
// ignore_for_file: type=lint
import 'package:drift/drift.dart' as i0;
import 'package:pos_terminal/core/database/tables.drift.dart' as i1;
import 'package:pos_terminal/core/database/sync_tables.drift.dart' as i2;

abstract class $AppDatabase extends i0.GeneratedDatabase {
  $AppDatabase(i0.QueryExecutor e) : super(e);
  $AppDatabaseManager get managers => $AppDatabaseManager(this);
  late final i1.$DevicesTable devices = i1.$DevicesTable(this);
  late final i1.$StaffMembersTable staffMembers = i1.$StaffMembersTable(this);
  late final i2.$SyncStateTable syncState = i2.$SyncStateTable(this);
  late final i2.$OutboxTable outbox = i2.$OutboxTable(this);
  late final i2.$StoredOrdersTable storedOrders = i2.$StoredOrdersTable(this);
  late final i2.$StoredBusinessDaysTable storedBusinessDays = i2
      .$StoredBusinessDaysTable(this);
  late final i2.$StoredDrawerSessionsTable storedDrawerSessions = i2
      .$StoredDrawerSessionsTable(this);
  late final i2.$StoredClockEntriesTable storedClockEntries = i2
      .$StoredClockEntriesTable(this);
  late final i2.$StoredTrainingSessionsTable storedTrainingSessions = i2
      .$StoredTrainingSessionsTable(this);
  late final i2.$StoredTaxInvoicesTable storedTaxInvoices = i2
      .$StoredTaxInvoicesTable(this);
  late final i2.$StoredCatalogsTable storedCatalogs = i2.$StoredCatalogsTable(
    this,
  );
  late final i2.$PracticeOrdersTable practiceOrders = i2.$PracticeOrdersTable(
    this,
  );
  @override
  Iterable<i0.TableInfo<i0.Table, Object?>> get allTables =>
      allSchemaEntities.whereType<i0.TableInfo<i0.Table, Object?>>();
  @override
  List<i0.DatabaseSchemaEntity> get allSchemaEntities => [
    devices,
    staffMembers,
    syncState,
    outbox,
    storedOrders,
    storedBusinessDays,
    storedDrawerSessions,
    storedClockEntries,
    storedTrainingSessions,
    storedTaxInvoices,
    storedCatalogs,
    practiceOrders,
    i2.outboxLiveSequence,
    i2.ordersCounterNumber,
    i2.ordersStatus,
    i2.taxInvoicesOrder,
    i2.practiceOrdersSessionStatus,
  ];
  @override
  i0.DriftDatabaseOptions get options =>
      const i0.DriftDatabaseOptions(storeDateTimeAsText: true);
}

class $AppDatabaseManager {
  final $AppDatabase _db;
  $AppDatabaseManager(this._db);
  i1.$$DevicesTableTableManager get devices =>
      i1.$$DevicesTableTableManager(_db, _db.devices);
  i1.$$StaffMembersTableTableManager get staffMembers =>
      i1.$$StaffMembersTableTableManager(_db, _db.staffMembers);
  i2.$$SyncStateTableTableManager get syncState =>
      i2.$$SyncStateTableTableManager(_db, _db.syncState);
  i2.$$OutboxTableTableManager get outbox =>
      i2.$$OutboxTableTableManager(_db, _db.outbox);
  i2.$$StoredOrdersTableTableManager get storedOrders =>
      i2.$$StoredOrdersTableTableManager(_db, _db.storedOrders);
  i2.$$StoredBusinessDaysTableTableManager get storedBusinessDays =>
      i2.$$StoredBusinessDaysTableTableManager(_db, _db.storedBusinessDays);
  i2.$$StoredDrawerSessionsTableTableManager get storedDrawerSessions =>
      i2.$$StoredDrawerSessionsTableTableManager(_db, _db.storedDrawerSessions);
  i2.$$StoredClockEntriesTableTableManager get storedClockEntries =>
      i2.$$StoredClockEntriesTableTableManager(_db, _db.storedClockEntries);
  i2.$$StoredTrainingSessionsTableTableManager get storedTrainingSessions =>
      i2.$$StoredTrainingSessionsTableTableManager(
        _db,
        _db.storedTrainingSessions,
      );
  i2.$$StoredTaxInvoicesTableTableManager get storedTaxInvoices =>
      i2.$$StoredTaxInvoicesTableTableManager(_db, _db.storedTaxInvoices);
  i2.$$StoredCatalogsTableTableManager get storedCatalogs =>
      i2.$$StoredCatalogsTableTableManager(_db, _db.storedCatalogs);
  i2.$$PracticeOrdersTableTableManager get practiceOrders =>
      i2.$$PracticeOrdersTableTableManager(_db, _db.practiceOrders);
}

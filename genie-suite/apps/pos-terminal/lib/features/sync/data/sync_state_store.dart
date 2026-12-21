import 'package:drift/drift.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'sync_state_store.g.dart';

/// The device's sync state row (`sync_state`): its command count, its
/// place in the change feed, and whether its outbox is blocked.
class SyncStateStore {
  new(this._database);

  final AppDatabase _database;
  AppDatabase get _db => _database;

  /// The paired device's row, made from the device's server count when
  /// missing. Null while not paired.
  Future<SyncStateRow?> read() => _db.transaction(() async {
    final device = await _db.select(_db.devices).getSingleOrNull();
    if (device == null) return null;
    final row = await (_db.select(
      _db.syncState,
    )..where((s) => s.deviceId.equals(device.id))).getSingleOrNull();
    if (row != null) return row;
    final made = SyncStateRow(
      deviceId: device.id,
      lastIssuedSequence: device.lastSequence,
      feedShape: feedShape,
    );
    await _db.into(_db.syncState).insert(made);
    return made;
  });

  /// The row as it changes (null while not paired, or before it is made).
  Stream<SyncStateRow?> watch() =>
      _db.select(_db.syncState).watchSingleOrNull();

  Future<void> _write(String deviceId, SyncStateCompanion changes) =>
      (_db.update(
        _db.syncState,
      )..where((s) => s.deviceId.equals(deviceId))).write(changes);

  Future<void> issued(String deviceId, int lastIssuedSequence) => _write(
    deviceId,
    SyncStateCompanion(lastIssuedSequence: Value(lastIssuedSequence)),
  );

  /// Raises the count to at least [sequence] (the server's, or a renumber's
  /// last).
  Future<void> raiseIssued(String deviceId, int sequence) => _db.customUpdate(
    'UPDATE sync_state SET last_issued_sequence = ? '
    'WHERE device_id = ? AND last_issued_sequence < ?',
    variables: [
      Variable.withInt(sequence),
      Variable.withString(deviceId),
      Variable.withInt(sequence),
    ],
    updates: {_db.syncState},
  );

  Future<void> pushed(String deviceId, DateTime at) =>
      _write(deviceId, SyncStateCompanion(pushedAt: Value(at)));

  /// A feed page applied: the cursor it leaves.
  Future<void> pulled(String deviceId, String cursor, DateTime at) => _write(
    deviceId,
    SyncStateCompanion(
      cursor: Value(cursor),
      feedShape: const Value(feedShape),
      pulledAt: Value(at),
    ),
  );

  /// Forgets the cursor: the next pull is a snapshot.
  Future<void> dropCursor(String deviceId) =>
      _write(deviceId, const SyncStateCompanion(cursor: Value(null)));

  Future<void> block(String deviceId, String code, DateTime at) => _write(
    deviceId,
    SyncStateCompanion(blockedCode: Value(code), blockedAt: Value(at)),
  );

  Future<void> unblock(String deviceId) => _write(
    deviceId,
    const SyncStateCompanion(blockedCode: Value(null), blockedAt: Value(null)),
  );
}

@Riverpod(keepAlive: true)
SyncStateStore syncStateStore(Ref ref) =>
    SyncStateStore(ref.watch(appDatabaseProvider));

/// The sync state row, as it changes.
@Riverpod(keepAlive: true)
Stream<SyncStateRow?> syncStateRow(Ref ref) =>
    ref.watch(syncStateStoreProvider).watch();

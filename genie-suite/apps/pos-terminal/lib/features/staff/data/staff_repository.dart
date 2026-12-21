import 'package:drift/drift.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart';

part 'staff_repository.g.dart';

/// The outlet's staff, kept in the local store from `GET /staff` so staff
/// sign in with no connection.
class StaffRepository {
  new({required this._database, required this._api});

  final AppDatabase _database;
  AppDatabase get _db => _database;
  final TerminalApi _api;

  /// The staff in the backend's order (by name), as they change.
  Stream<List<StaffMember>> watchAll() => (_db.select(
    _db.staffMembers,
  )..orderBy([(s) => OrderingTerm.asc(s.position)])).watch();

  /// Fetches the staff list, sending the stored `ETag` so an unchanged list
  /// costs a `304`. Gives whether the list was replaced. Throws an
  /// [ApiFailure].
  Future<bool> refresh() async {
    final device = await _db.select(_db.devices).getSingleOrNull();
    if (device == null) return false;
    final Response<TerminalStaffIndexResponse200> response;
    try {
      response = await apiCall(
        () => _api.staff.terminalStaffIndex(ifNoneMatch: device.staffEtag),
      );
    } on ApiBadResponse catch (failure) {
      if (failure.status == 304) return false;
      rethrow;
    }
    await _replace(
      deviceId: device.id,
      staff: response.data!.data.value,
      etag: response.headers.value('etag'),
    );
    return true;
  }

  Future<void> _replace({
    required String deviceId,
    required List<TerminalStaffResource> staff,
    required String? etag,
  }) => _db.transaction(() async {
    // Revoked or re-paired while the call ran: the list is not this
    // device's any more.
    final device = await _db.select(_db.devices).getSingleOrNull();
    if (device?.id != deviceId) return;
    await _db.delete(_db.staffMembers).go();
    await _db.batch(
      (batch) => batch.insertAll(_db.staffMembers, [
        for (final (i, member) in staff.indexed) _row(member, position: i),
      ]),
    );
    await (_db.update(_db.devices)..where((d) => d.id.equals(deviceId))).write(
      DevicesCompanion(staffEtag: Value(etag)),
    );
  });

  /// Changes [staffId]'s PIN on the server (online only) and stores the new
  /// hash. Throws an [ApiFailure]: `pin_incorrect` (with `tries_left`),
  /// `pin_change_locked` (with `Retry-After`), a weak new PIN's code, or no
  /// answer, in which case [pinChangeLanded] tells whether it happened.
  Future<StaffMember> changePin({
    required String staffId,
    required String currentPin,
    required String newPin,
  }) async {
    final updated = (await apiCall(
      () => _api.staff.terminalStaffPin(
        staff: staffId,
        body: TerminalStaffPinRequest(currentPin: currentPin, newPin: newPin),
      ),
    )).data!;
    return await _db.transaction(() async {
      final stored = await (_db.select(
        _db.staffMembers,
      )..where((s) => s.id.equals(staffId))).getSingleOrNull();
      final row = _row(updated, position: stored?.position ?? 1 << 30);
      await _db.into(_db.staffMembers).insertOnConflictUpdate(row);
      return row;
    });
  }

  /// After a PIN change got no answer: fetches the staff list and checks
  /// [newPin] against [staffId]'s fresh hash, as the contract asks before a
  /// retry. Throws an [ApiFailure] while the server is still out of reach.
  Future<bool> pinChangeLanded({
    required String staffId,
    required String newPin,
    required Future<bool> Function(String pin, String hash) check,
  }) async {
    await refresh();
    final member = await (_db.select(
      _db.staffMembers,
    )..where((s) => s.id.equals(staffId))).getSingleOrNull();
    return member != null && await check(newPin, member.pinHash);
  }

  static StaffMember _row(
    TerminalStaffResource member, {
    required int position,
  }) => StaffMember(
    id: member.id,
    code: member.code,
    name: member.name,
    shortName: member.shortName,
    role: member.role.toJson(),
    permissions: [for (final p in member.permissions) p.toJson()],
    pinHash: member.pinHash,
    pinChangedAt: member.pinChangedAt,
    position: position,
  );
}

@Riverpod(keepAlive: true)
StaffRepository staffRepository(Ref ref) => StaffRepository(
  database: ref.watch(appDatabaseProvider),
  api: ref.watch(terminalApiProvider),
);

/// The outlet's staff from the local store, in the backend's order.
@Riverpod(keepAlive: true)
Stream<List<StaffMember>> staffList(Ref ref) =>
    ref.watch(staffRepositoryProvider).watchAll();

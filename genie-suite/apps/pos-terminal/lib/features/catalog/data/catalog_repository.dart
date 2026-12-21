import 'dart:convert';

import 'package:drift/drift.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart';

part 'catalog_repository.g.dart';

/// The outlet's catalogue, kept whole in the local store from
/// `GET /catalog`, so the till sells with no connection.
///
/// It is fetched when the change feed's `catalog_version` differs from the
/// stored one (the sync engine) and on Sync now; there is no timer.
class CatalogRepository {
  new({
    required this._database,
    required this._api,
    required this._staff,
    this._now = DateTime.now,
  });

  final AppDatabase _database;
  AppDatabase get _db => _database;
  final TerminalApi _api;
  final StaffRepository _staff;
  final DateTime Function() _now;

  /// The stored catalogue's row, or null before the first fetch.
  Future<StoredCatalog?> stored() =>
      _db.select(_db.storedCatalogs).getSingleOrNull();

  /// The catalogue as it changes; null until the first fetch (or while the
  /// stored one cannot be read).
  Stream<Catalog?> watch() => _db
      .select(_db.storedCatalogs)
      .watchSingleOrNull()
      .map((row) => row == null ? null : Catalog.tryFromRow(row));

  /// Fetches the catalogue, sending the stored `ETag`, so an unchanged one
  /// costs a `304` (which only marks it checked). A new one replaces the
  /// stored one and refreshes the staff list too: a staff change raises the
  /// catalogue's version, and `GET /staff` is the staff's one writer. Gives
  /// whether it changed. Throws an [ApiFailure].
  Future<bool> refresh() async {
    final device = await _db.select(_db.devices).getSingleOrNull();
    if (device == null) return false;
    final current = await stored();
    final Response<CatalogResource> response;
    try {
      response = await apiCall(
        () => _api.catalog.terminalCatalog(
          ifNoneMatch: current?.outletId == device.outletId
              ? current?.etag
              : null,
        ),
      );
    } on ApiBadResponse catch (failure) {
      if (failure.status != 304 || current == null) rethrow;
      await (_db.update(_db.storedCatalogs)
            ..where((c) => c.outletId.equals(current.outletId)))
          .write(StoredCatalogsCompanion(checkedAt: Value(_now())));
      return false;
    }

    final catalog = response.data!;
    final now = _now();
    final replaced = await _db.transaction(() async {
      // Revoked or re-paired while the call ran: not this device's.
      final still = await _db.select(_db.devices).getSingleOrNull();
      if (still?.id != device.id) return false;
      await _db.delete(_db.storedCatalogs).go();
      await _db
          .into(_db.storedCatalogs)
          .insert(
            StoredCatalog(
              outletId: device.outletId,
              version: catalog.version,
              etag: response.headers.value('etag'),
              document: jsonEncode(catalog.toJson()),
              fetchedAt: now,
              checkedAt: now,
            ),
          );
      return true;
    });
    if (replaced) await _staff.refresh();
    return replaced;
  }
}

@Riverpod(keepAlive: true)
CatalogRepository catalogRepository(Ref ref) => CatalogRepository(
  database: ref.watch(appDatabaseProvider),
  api: ref.watch(terminalApiProvider),
  staff: ref.watch(staffRepositoryProvider),
  now: ref.watch(clockProvider),
);

/// The outlet's catalogue from the local store: null until the first fetch.
@Riverpod(keepAlive: true)
Stream<Catalog?> catalog(Ref ref) =>
    ref.watch(catalogRepositoryProvider).watch();

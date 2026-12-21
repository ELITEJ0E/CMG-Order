import 'dart:developer' as developer;

import 'package:drift/drift.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/device_credentials.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/pairing/data/device_description.dart';
import 'package:pos_terminal/features/pairing/domain/pairing_code.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/sync_state_store.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart';
import 'package:uuid/uuid.dart';

part 'device_repository.g.dart';

/// This tablet's pairing: the device token in [DeviceCredentials], and what
/// the server says about the device in the local store.
class DeviceRepository {
  new({
    required this._database,
    required this._credentials,
    required this._api,
    required this._describe,
    required this._clearPhotos,
    this._now = DateTime.now,
    String Function()? newKey,
  }) : _newKey = newKey ?? const Uuid().v4;

  final AppDatabase _database;
  AppDatabase get _db => _database;
  final DeviceCredentials _credentials;
  final TerminalApi _api;
  final Future<DeviceDescription> Function() _describe;

  /// Empties the catalogue photos' folder (they are the outlet's, so the
  /// next pairing must not inherit them).
  final Future<void> Function() _clearPhotos;
  final DateTime Function() _now;
  final String Function() _newKey;

  /// The paired device, or null when this tablet is not paired (no token, or
  /// no device stored: a pairing cut short, which is cleared).
  Future<PairedDevice?> current() async {
    final token = await _credentials.readToken();
    final device = await _db.select(_db.devices).getSingleOrNull();
    if (token != null && device != null) return device;
    if (token != null || device != null) await forget();
    return null;
  }

  /// Pairs this tablet with [code], and gives the device as paired.
  ///
  /// The request's `Idempotency-Key` is kept until an answer comes: a retry
  /// of the same code after no answer (or after the app was closed) sends
  /// the same key, so the backend answers again for the same device rather
  /// than refusing the code it already used. An answer of any kind ends it.
  ///
  /// Throws an [ApiFailure].
  Future<PairedDevice> pair(PairingCode code) async {
    final now = _now();
    final pending = await _credentials.readPendingPairing();
    final key =
        pending != null && pending.code == code.value && pending.isLiveAt(now)
        ? pending.idempotencyKey
        : _newKey();
    if (pending?.idempotencyKey != key) {
      await _credentials.writePendingPairing(
        PendingPairing(code: code.value, idempotencyKey: key, startedAt: now),
      );
    }

    final description = await _describe();
    final PairedDeviceResource paired;
    try {
      paired = (await apiCall(
        () => _api.pairDevice.terminalDevicesPair(
          idempotencyKey: key,
          body: TerminalDevicesPairRequest(
            code: code.value,
            name: description.name,
            platform: description.platform,
            appVersion: description.appVersion,
          ),
        ),
      )).data!;
    } on ApiProblem {
      // The backend answered: nothing is in flight any more.
      await _credentials.clearPendingPairing();
      rethrow;
    }

    final device = PairedDevice(
      id: paired.device.id,
      name: paired.device.name,
      tenantId: paired.tenantId,
      lastSequence: paired.device.lastSequence,
      outletId: paired.outlet.id,
      outletName: paired.outlet.name,
      outletTimezone: paired.outlet.timezone,
      counterId: paired.counter.id,
      counterName: paired.counter.name,
      counterNumber: paired.counter.number,
      lastOrderNumber: paired.counter.lastOrderNumber,
      receiptBaseUrl: paired.receiptBaseUrl,
      businessDayId: paired.businessDay?.id,
      businessDate: paired.businessDay?.businessDate,
      businessDayStatus: paired.businessDay?.status.toJson(),
      taxInvoices: paired.taxInvoices,
      members: paired.members,
      pairedAt: now,
    );
    // The token first: the stored device is what says "paired", so nothing
    // calls the API as this device before its token is in place. A crash
    // between the two leaves a token with no device, which [current] clears.
    await _credentials.writeToken(paired.deviceToken);
    await _db.transaction(() async {
      // Commands kept from a revoked pairing (see [forget]) go on from this
      // device's count when it is at the same outlet, and are discarded at
      // another (the pairing screen asked first).
      final kept = await _keptCommands();
      final sameOutlet =
          kept.isNotEmpty && kept.every((c) => c.outletId == device.outletId);
      await _db.clearAll(keepUnsent: sameOutlet);
      await _db.into(_db.devices).insert(device);
      var lastIssued = device.lastSequence;
      if (sameOutlet) {
        lastIssued = await OutboxStore(_db).renumberFrom(lastIssued + 1);
      }
      await _db
          .into(_db.syncState)
          .insert(
            SyncStateRow(
              deviceId: device.id,
              lastIssuedSequence: lastIssued,
              feedShape: feedShape,
            ),
          );
    });
    await _credentials.clearPendingPairing();
    return device;
  }

  /// Reads `GET /device` into the store, and gives the device as now
  /// stored. Throws an [ApiFailure].
  Future<PairedDevice?> refresh() async {
    final fresh = (await apiCall(() => _api.device.terminalDevice())).data!;
    return await _db.transaction(() async {
      final stored = await _db.select(_db.devices).getSingleOrNull();
      // Revoked or re-paired while the call ran.
      if (stored == null || stored.id != fresh.device.id) return stored;
      final updated = stored.copyWith(
        name: fresh.device.name,
        tenantId: fresh.tenantId,
        lastSequence: fresh.device.lastSequence,
        outletId: fresh.outlet.id,
        outletName: fresh.outlet.name,
        outletTimezone: fresh.outlet.timezone,
        counterId: fresh.counter.id,
        counterName: fresh.counter.name,
        counterNumber: fresh.counter.number,
        lastOrderNumber: fresh.counter.lastOrderNumber,
        receiptBaseUrl: fresh.receiptBaseUrl,
        businessDayId: Value(fresh.businessDay?.id),
        businessDate: Value(fresh.businessDay?.businessDate),
        businessDayStatus: Value(fresh.businessDay?.status.toJson()),
        taxInvoices: fresh.taxInvoices,
        members: fresh.members,
      );
      await _db.update(_db.devices).replace(updated);
      // Never number a command below what the server has taken.
      await SyncStateStore(_db)
          .raiseIssued(updated.id, fresh.device.lastSequence);
      return updated;
    });
  }

  /// The stored device as it changes.
  Stream<PairedDevice?> watch() => _db.select(_db.devices).watchSingleOrNull();

  /// Forgets the pairing: the token, a pairing in flight, and every row of
  /// the local store but the commands the server never had and the records
  /// they change, which the next pairing at the same outlet sends.
  ///
  /// The user's call on a revoked tablet's unsent sales is still open
  /// (slice-T4.md, "For the user"): this is option B. For option A (wipe),
  /// drop `keepUnsent` here and the kept commands in [pair], and the
  /// pairing screen's question ([unsentCount]).
  Future<void> forget() async {
    await _credentials.clear();
    await _db.clearAll(keepUnsent: true);
    // The photos are the Tenant's too: a tablet paired again to another one
    // must not hold the first one's. Never fails the unpairing.
    try {
      await _clearPhotos();
    } on Object catch (error) {
      developer.log('Clearing the photos failed: $error', name: 'pairing');
    }
  }

  /// How many orders the commands kept from a revoked pairing change (and
  /// how many commands): pairing at another outlet discards them.
  Future<({int orders, int commands})> unsentCount() async {
    final kept = await _keptCommands();
    return (orders: OutboxStore.ordersOf(kept).length, commands: kept.length);
  }

  /// The commands of a pairing that was revoked: pending ones while no
  /// device is stored.
  Future<List<OutboxCommand>> _keptCommands() async {
    if (await _db.select(_db.devices).getSingleOrNull() != null) return [];
    return await OutboxStore(_db).pending(limit: 1 << 30);
  }
}

@Riverpod(keepAlive: true)
DeviceRepository deviceRepository(Ref ref) => DeviceRepository(
  database: ref.watch(appDatabaseProvider),
  credentials: ref.watch(deviceCredentialsProvider),
  api: ref.watch(terminalApiProvider),
  describe: () => ref.read(deviceDescriptionProvider.future),
  clearPhotos: () async {
    final directory = await ref.read(catalogPhotoDirectoryProvider.future);
    if (directory.existsSync()) {
      await for (final entry in directory.list()) {
        await entry.delete(recursive: true);
      }
    }
    // The shelf names files that are gone.
    ref.invalidate(catalogPhotosProvider);
  },
  now: ref.watch(clockProvider),
);

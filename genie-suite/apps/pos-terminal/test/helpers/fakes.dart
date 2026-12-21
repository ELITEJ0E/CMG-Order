import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/device_credentials.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/data/server_time_api.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/staff/domain/staff_sync.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';

/// A connection that stays as set: no timer, no requests.
class FakeConnectionMonitor extends ConnectionMonitor {
  new(this.initial);

  final ConnectionStatus initial;

  @override
  ConnectionStatus build() => initial;

  /// Sets the status, as a check would.
  // Tests set the state from outside, which is what this fake is for.
  // ignore: use_setters_to_change_properties
  void set(ConnectionStatus status) => state = status;

  @override
  void resume() {}

  @override
  void pause() {}

  @override
  Future<void> check() async {}
}

/// A `/time` that answers, or fails, as the test says.
class FakeServerTimeApi implements ServerTimeApi {
  new({this.online = true});

  bool online;
  int calls = 0;

  /// When set, each call waits for it.
  Completer<void>? gate;

  @override
  Future<DateTime> now({Duration? timeout}) async {
    calls++;
    await gate?.future;
    if (!online) {
      throw const ApiUnreachable(kind: DioExceptionType.connectionError);
    }
    return DateTime.utc(2026, 12, 10, 6, 28);
  }
}

/// Device secrets in memory.
class MemoryDeviceCredentials implements DeviceCredentials {
  String? token;
  PendingPairing? pending;

  @override
  Future<String?> readToken() async => token;

  @override
  Future<void> writeToken(String value) async => token = value;

  @override
  Future<PendingPairing?> readPendingPairing() async => pending;

  @override
  Future<void> writePendingPairing(PendingPairing pairing) async =>
      pending = pairing;

  @override
  Future<void> clearPendingPairing() async => pending = null;

  @override
  Future<void> clear() async {
    token = null;
    pending = null;
  }
}

/// A PIN check on the test's own isolate: the fixtures' hashes are cheap.
Future<bool> testPinChecker(String pin, String hash) async =>
    PinHash.check(pin, hash);

/// The tablet as a test says: paired as [device], or not paired.
class FakeDeviceSession extends DeviceSession {
  new(this.device);

  final PairedDevice? device;

  @override
  Stream<PairedDevice?> build() => Stream.value(device);

  @override
  Future<void> unpair() async {
    state = const AsyncData(null);
  }
}

/// No refreshing in widget tests.
class FakeStaffSync extends StaffSync {
  @override
  DateTime? build() => null;

  @override
  Future<void> refresh() async {}
}

/// No timers and no requests in widget tests: the status stays as given (a
/// test changes it with [status]), and [syncNow] counts into [syncs].
class FakeSyncEngine extends SyncEngine {
  new([this.initial = const SyncStatus(), List<DateTime>? syncs])
    : syncs = syncs ?? [];

  final SyncStatus initial;

  /// When [syncNow] ran, for a test to check (a list the test passes in).
  // A test fake's record, read by the test that made it.
  // ignore: avoid_public_notifier_properties
  final List<DateTime> syncs;

  @override
  SyncStatus build() => initial;

  @override
  Future<void> syncNow() async => syncs.add(DateTime.now());

  @override
  void syncSoon() {}

  @override
  void resume() {}

  @override
  void pause() {}

  /// Sets the status, as a run would.
  // A test's handle on the state; nothing reads it back.
  // ignore: avoid_setters_without_getters
  set status(SyncStatus status) => state = status;
}

import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'staff_sync.g.dart';

/// Keeps the device and its staff list fresh while the tablet is paired: at
/// start, every [interval], when the app comes back to the front
/// ([refresh], from `ConnectionPoller`), and when the connection comes back.
///
/// Its state is when the staff list was last checked. A failed refresh is
/// left for the next: the store keeps what it had, and sign-in works on it.
/// A revoked token unpairs through the device token interceptor.
@Riverpod(keepAlive: true)
class StaffSync extends _$StaffSync {
  static const interval = Duration(minutes: 5);

  Future<void>? _running;

  @override
  DateTime? build() {
    final deviceId = ref.watch(
      deviceSessionProvider.select((session) => session.value?.id),
    );
    if (deviceId == null) return null;

    final timer = Timer.periodic(interval, (_) => unawaited(refresh()));
    ref.onDispose(timer.cancel);
    ref.listen(connectionMonitorProvider, (previous, next) {
      if (previous is ConnectionOffline && next is ConnectionOnline) {
        unawaited(refresh());
      }
    });
    unawaited(Future.microtask(refresh));
    return null;
  }

  /// Refreshes now, unless a refresh is already running.
  Future<void> refresh() =>
      _running ??= _refresh().whenComplete(() => _running = null);

  Future<void> _refresh() async {
    if (ref.read(deviceSessionProvider).value == null) return;
    try {
      await ref.read(deviceRepositoryProvider).refresh();
      await ref.read(staffRepositoryProvider).refresh();
      if (ref.mounted) state = ref.read(clockProvider)();
    } on ApiFailure {
      // Offline or refused: try again at the next tick.
    }
  }
}

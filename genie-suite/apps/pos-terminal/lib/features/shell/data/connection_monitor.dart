import 'dart:async';

import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/shell/data/server_time_api.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'connection_monitor.g.dart';

@Riverpod(keepAlive: true)
ConnectionPolicy connectionPolicy(Ref ref) => const ConnectionPolicy();

/// Online or offline: the POS asks `GET /time` every
/// [ConnectionPolicy.pollEvery] while the app is in front, and is online
/// while its last answer is under [ConnectionPolicy.staleAfter] old.
///
/// [resume] and [pause] follow the app's lifecycle (`ConnectionPoller`). The
/// real sync status (the outbox, the last push) comes with sync (T4).
@Riverpod(keepAlive: true)
class ConnectionMonitor extends _$ConnectionMonitor {
  late ConnectionTracker _tracker;
  Timer? _timer;
  Future<void>? _inFlight;

  @override
  ConnectionStatus build() {
    _tracker = ConnectionTracker(policy: ref.watch(connectionPolicyProvider));
    ref.onDispose(pause);
    return const ConnectionChecking();
  }

  /// Checks now, then every [ConnectionPolicy.pollEvery].
  void resume() {
    if (_timer != null) return;
    _timer = Timer.periodic(
      _tracker.policy.pollEvery,
      (_) => unawaited(check()),
    );
    unawaited(check());
  }

  /// Stops checking (the app went to the background).
  void pause() {
    _timer?.cancel();
    _timer = null;
  }

  /// One check. A check already running is joined, not doubled.
  Future<void> check() =>
      _inFlight ??= _check().whenComplete(() => _inFlight = null);

  Future<void> _check() async {
    final now = ref.read(clockProvider);
    final api = ref.read(serverTimeApiProvider);
    try {
      await api.now(timeout: _tracker.policy.timeout);
      _tracker = _tracker.succeeded(now());
    } on ApiFailure {
      _tracker = _tracker.failed(now());
    }
    if (ref.mounted) state = _tracker.statusAt(now());
  }
}

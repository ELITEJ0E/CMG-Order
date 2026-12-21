import 'dart:async';

import 'package:fake_async/fake_async.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/data/server_time_api.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';

import '../../helpers/fakes.dart';

void main() {
  final start = DateTime.utc(2026, 12, 10, 6);

  /// Runs [body] in fake time, with a monitor on [api].
  void inFakeTime(
    FakeServerTimeApi api,
    void Function(FakeAsync async, ProviderContainer container) body,
  ) {
    fakeAsync((async) {
      final container = ProviderContainer(
        overrides: [
          serverTimeApiProvider.overrideWithValue(api),
          clockProvider.overrideWithValue(() => start.add(async.elapsed)),
        ],
      );
      body(async, container);
      container.dispose();
      async.flushMicrotasks();
    });
  }

  ConnectionStatus status(ProviderContainer c) =>
      c.read(connectionMonitorProvider);
  ConnectionMonitor monitor(ProviderContainer c) =>
      c.read(connectionMonitorProvider.notifier);

  test('checks at once on resume, then every 10s', () {
    final api = FakeServerTimeApi();
    inFakeTime(api, (async, c) {
      expect(status(c), const ConnectionChecking());
      monitor(c).resume();
      async.flushMicrotasks();
      expect(api.calls, 1);
      expect(status(c), ConnectionOnline(lastSeen: start));

      async.elapse(const Duration(seconds: 30));
      expect(api.calls, 4);
    });
  });

  test('goes offline after 25s without an answer, and back', () {
    final api = FakeServerTimeApi();
    inFakeTime(api, (async, c) {
      monitor(c).resume();
      async.flushMicrotasks();

      api.online = false;
      async.elapse(const Duration(seconds: 20));
      expect(status(c), isA<ConnectionOnline>());

      async.elapse(const Duration(seconds: 10));
      expect(
        status(c),
        ConnectionOffline(since: start.add(const Duration(seconds: 10))),
      );

      api.online = true;
      async.elapse(const Duration(seconds: 10));
      expect(status(c), isA<ConnectionOnline>());
    });
  });

  test('stops checking while paused', () {
    final api = FakeServerTimeApi();
    inFakeTime(api, (async, c) {
      monitor(c).resume();
      async.flushMicrotasks();
      monitor(c).pause();
      async.elapse(const Duration(minutes: 1));
      expect(api.calls, 1);

      monitor(c).resume();
      async.flushMicrotasks();
      expect(api.calls, 2);
    });
  });

  test('a slow check is joined, not doubled', () {
    final api = FakeServerTimeApi();
    inFakeTime(api, (async, c) {
      // Made in fake time, so its completion runs in fake time too.
      api.gate = Completer<void>();
      unawaited(monitor(c).check());
      unawaited(monitor(c).check());
      async.flushMicrotasks();
      expect(api.calls, 1);
      api.gate!.complete();
      async.flushMicrotasks();
      expect(status(c), isA<ConnectionOnline>());
    });
  });

  test('offline since the first failure, through pause and resume', () {
    final api = FakeServerTimeApi();
    inFakeTime(api, (async, c) {
      monitor(c).resume();
      async.flushMicrotasks();
      api.online = false;
      async.elapse(const Duration(seconds: 40));
      final since = start.add(const Duration(seconds: 10));
      expect(status(c), ConnectionOffline(since: since));

      monitor(c).pause();
      async.elapse(const Duration(minutes: 6));
      monitor(c).resume();
      async.flushMicrotasks();
      expect(status(c), ConnectionOffline(since: since));
    });
  });

  test('gone while in the background: offline since the last answer', () {
    final api = FakeServerTimeApi();
    inFakeTime(api, (async, c) {
      monitor(c).resume();
      async.flushMicrotasks();
      monitor(c).pause();
      api.online = false;
      async.elapse(const Duration(minutes: 6));
      monitor(c).resume();
      async.flushMicrotasks();
      // Not the moment of the resume: the first moment known to be offline
      // is when the last answer came, as the tracker's own fallback says.
      expect(status(c), ConnectionOffline(since: start));
    });
  });
}

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';

void main() {
  final t0 = DateTime.utc(2026, 12, 10, 6);
  DateTime at(int seconds) => t0.add(Duration(seconds: seconds));
  const tracker = ConnectionTracker();

  test('checking until the first check ends', () {
    expect(tracker.statusAt(t0), const ConnectionChecking());
  });

  test('online while the last answer is under 25s old', () {
    final answered = tracker.succeeded(at(0));
    expect(answered.statusAt(at(25)), ConnectionOnline(lastSeen: at(0)));
    expect(answered.statusAt(at(26)), ConnectionOffline(since: at(0)));
  });

  test('one failed check does not make it offline', () {
    final missedOne = tracker.succeeded(at(0)).failed(at(10));
    expect(missedOne.statusAt(at(10)), ConnectionOnline(lastSeen: at(0)));
  });

  test('offline since the first failed check', () {
    final missed = tracker
        .succeeded(at(0))
        .failed(at(10))
        .failed(at(20))
        .failed(at(30));
    expect(missed.statusAt(at(30)), ConnectionOffline(since: at(10)));
  });

  test('a first check that fails is offline at once', () {
    expect(
      tracker.failed(at(0)).statusAt(at(0)),
      ConnectionOffline(since: at(0)),
    );
  });

  test('an answer ends the outage', () {
    final back = tracker.failed(at(0)).failed(at(10)).succeeded(at(20));
    expect(back.statusAt(at(20)), ConnectionOnline(lastSeen: at(20)));
    expect(back.failed(at(30)).firstFailure, at(30));
  });
}

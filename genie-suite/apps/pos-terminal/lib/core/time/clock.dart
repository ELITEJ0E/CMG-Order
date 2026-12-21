import 'dart:async';

import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'clock.g.dart';

/// The device's clock, as a provider so tests can fix it.
@Riverpod(keepAlive: true)
DateTime Function() clock(Ref ref) => DateTime.now;

/// The time on the bar: now, then again at the start of every minute.
@Riverpod(keepAlive: true)
Stream<DateTime> wallClock(Ref ref) async* {
  final now = ref.watch(clockProvider);
  while (true) {
    final current = now();
    yield current;
    final nextMinute = DateTime(
      current.year,
      current.month,
      current.day,
      current.hour,
      current.minute + 1,
    );
    await Future<void>.delayed(nextMinute.difference(current));
  }
}

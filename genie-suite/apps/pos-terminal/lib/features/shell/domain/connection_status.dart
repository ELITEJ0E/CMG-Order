import 'package:flutter/foundation.dart';

/// Whether the POS can reach its backend, as the top bar and the offline
/// banner show it.
@immutable
sealed class ConnectionStatus {
  const new();
}

/// No check has finished since the app started.
final class ConnectionChecking extends ConnectionStatus {
  const new();

  @override
  bool operator ==(Object other) => other is ConnectionChecking;

  @override
  int get hashCode => 0;
}

final class ConnectionOnline extends ConnectionStatus {
  const new({required this.lastSeen});

  /// When the backend last answered.
  final DateTime lastSeen;

  @override
  bool operator ==(Object other) =>
      other is ConnectionOnline && other.lastSeen == lastSeen;

  @override
  int get hashCode => lastSeen.hashCode;
}

final class ConnectionOffline extends ConnectionStatus {
  const new({required this.since});

  /// When the backend stopped answering: the first failed check after the
  /// last answer.
  final DateTime since;

  @override
  bool operator ==(Object other) =>
      other is ConnectionOffline && other.since == since;

  @override
  int get hashCode => since.hashCode;
}

/// How often the POS checks, and how long it trusts the last answer.
@immutable
class ConnectionPolicy {
  const new({
    this.pollEvery = const Duration(seconds: 10),
    this.timeout = const Duration(seconds: 5),
    this.staleAfter = const Duration(seconds: 25),
  });

  /// The gap between two checks while the app is in front.
  final Duration pollEvery;

  /// How long one check waits for an answer.
  final Duration timeout;

  /// How old the last answer may be for the POS to call itself online: two
  /// missed checks and a margin, so one slow answer never flashes the
  /// offline banner.
  final Duration staleAfter;
}

/// The checks' outcomes so far, and the status they give. Pure: the caller
/// says when each check ended.
@immutable
class ConnectionTracker {
  const new({
    this.policy = const ConnectionPolicy(),
    this.lastSuccess,
    this.firstFailure,
  });

  final ConnectionPolicy policy;
  final DateTime? lastSuccess;

  /// The first failed check since [lastSuccess] (or since the start).
  final DateTime? firstFailure;

  ConnectionTracker succeeded(DateTime at) =>
      ConnectionTracker(policy: policy, lastSuccess: at);

  /// A failure after a gap longer than [ConnectionPolicy.staleAfter] since
  /// the last answer (the app was in the background, nothing was checked) is
  /// not the first failure: the outage began somewhere in the gap, and the
  /// last answer is the earliest time known, so [statusAt] falls back to it.
  ConnectionTracker failed(DateTime at) {
    final success = lastSuccess;
    final gap = success != null && at.difference(success) > policy.staleAfter;
    return ConnectionTracker(
      policy: policy,
      lastSuccess: success,
      firstFailure: firstFailure ?? (gap ? null : at),
    );
  }

  ConnectionStatus statusAt(DateTime now) {
    final success = lastSuccess;
    if (success != null && now.difference(success) <= policy.staleAfter) {
      return ConnectionOnline(lastSeen: success);
    }
    final since = firstFailure ?? success;
    if (since == null) return const ConnectionChecking();
    return ConnectionOffline(since: since);
  }
}

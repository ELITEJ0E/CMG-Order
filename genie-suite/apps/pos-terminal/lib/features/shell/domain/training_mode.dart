import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/sync_outbox.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'training_mode.g.dart';

/// The ID of this counter's open training session, from the store: so the
/// till is still in training after a restart, offline and after a sync. Null
/// while it is in none, and while the tablet is not paired.
///
/// Loading until the paired device and its session have been read: not yet
/// known is not "no session" (`orderBookProvider` gives no book then).
@Riverpod(keepAlive: true)
Stream<String?> trainingSessionId(Ref ref) async* {
  final records = ref.watch(recordStoreProvider);
  final deviceId = await ref.watch(
    deviceSessionProvider.selectAsync((device) => device?.id),
  );
  if (deviceId == null) {
    yield null;
  } else {
    yield* records.watchOpenTrainingSessionId(deviceId);
  }
}

/// Whether the counter is in training mode, which shows its banner: its own
/// training session is open. Which orders the screens work on is
/// `orderBookProvider`'s, from the same session.
///
/// It remembers the session it started and the one it ended, so that a
/// change of mode nobody here asked for can be told apart
/// (`trainingNoticesProvider`).
@Riverpod(keepAlive: true)
class TrainingMode extends _$TrainingMode {
  String? _started;
  String? _ended;

  @override
  bool build() => ref.watch(trainingSessionIdProvider).value != null;

  /// Whether this till's Start began session [id].
  bool startedHere(String id) => id == _started;

  /// For tests that store a session as the feed brings it: this till's
  /// Start began it, so no notice is told.
  @visibleForTesting
  // A test's step, not a property: no getter goes with it.
  // ignore: use_setters_to_change_properties
  void startedHereForTest(String id) => _started = id;

  /// Whether this till's End ended session [id].
  bool endedHere(String id) => id == _ended;

  /// Starts a session, by the signed-in staff member with a manager's
  /// [approval]. Through the outbox, as any real command: it works offline.
  /// Throws the reducers' `CommandRejected`.
  Future<void> start(Approval approval) async {
    final staff = ref.read(signedInStaffProvider);
    if (staff == null) throw StateError('No one is signed in.');
    final id = newId();
    _started = id;
    try {
      await ref
          .read(syncOutboxProvider)
          .submit(
            [TrainingStarted(trainingSessionId: id)],
            staffId: staff.id,
            approval: CommandApproval(
              approval.approverId,
              Permission.startTrainingMode,
            ),
          );
    } on Object {
      _started = null;
      rethrow;
    }
  }

  /// Ends the open session, by [staffId] (anyone signed in). Does nothing
  /// without one, or for one this till has ended already (a second tap,
  /// before the store's answer reaches the screens).
  Future<void> end({required String staffId}) async {
    final session = ref.read(trainingSessionIdProvider).value;
    if (session == null || session == _ended) return;
    // Before the submit: the session closes in its transaction.
    _ended = session;
    try {
      await ref.read(syncOutboxProvider).submit([
        TrainingEnded(trainingSessionId: session),
      ], staffId: staffId);
    } on Object {
      _ended = null;
      rethrow;
    }
  }

  /// The server refused this till's end of [id]: it is open again, and a new
  /// End must be able to send another.
  void endRefused(String id) {
    if (_ended == id) _ended = null;
  }
}

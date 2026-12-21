import 'dart:async';

import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/core/time/outlet_clock.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'training_notice.g.dart';

/// A change of mode that staff must be told of before they sell on (slice
/// T16b calls 5, 6 and 14). Each is a dialog with OK.
enum TrainingNotice {
  /// Training ended without an End here: the server refused the start, or
  /// a snapshot has no session. The screen goes home, every dialog closed.
  ended,

  /// Training left on from an earlier day was ended at this sign-in. Only
  /// the dialog: the sign-in lands where it was going.
  leftOn,

  /// Training came on without a Start here: the server refused this
  /// tablet's End. As [ended], with other words.
  resumed,
}

/// The notice waiting to be shown; null for none. `AppShell` shows it and
/// dismisses it, so one that comes on the lock waits for the sign-in.
@Riverpod(keepAlive: true)
class TrainingNotices extends _$TrainingNotices {
  /// The session as last read, once one has been: a start-up's first value
  /// is no change.
  String? _last;
  bool _known = false;

  @override
  TrainingNotice? build() {
    ref
      ..listen(trainingSessionIdProvider, (_, next) {
        if (next case AsyncData(:final value)) _sessionIs(value);
      })
      ..listen(signedInStaffProvider, (previous, next) {
        if (previous == null && next != null) unawaited(_signedIn(next));
      });
    return null;
  }

  void dismiss() => state = null;

  void _sessionIs(String? session) {
    final last = _last;
    final known = _known;
    _last = session;
    _known = true;
    if (!known || session == last) return;
    // Unpaired: nothing to tell.
    if (ref.read(deviceSessionProvider).value == null) {
      _known = false;
      return;
    }
    final mode = ref.read(trainingModeProvider.notifier);
    if (session == null) {
      if (!mode.endedHere(last!)) state = TrainingNotice.ended;
      return;
    }
    // Its own Start, unless its End of it came back refused.
    if (mode.startedHere(session) && !mode.endedHere(session)) return;
    // This till's end of it was refused: End must send another.
    mode.endRefused(session);
    state = TrainingNotice.resumed;
  }

  /// Ends a session started before today, in outlet time, in the name of
  /// [staff], who has just signed in (call 6, question 2).
  Future<void> _signedIn(StaffMember staff) async {
    final String? session;
    try {
      session = await ref.read(trainingSessionIdProvider.future);
    } on Object {
      return;
    }
    if (session == null || !ref.mounted) return;
    final RecordDocument? document;
    try {
      document = await ref
          .read(recordStoreProvider)
          .read(RecordRef(RecordType.trainingSession, session));
    } on FormatException {
      // One this app can't read stays on, with its banner.
      return;
    }
    if (document is! TrainingSessionDocument || !ref.mounted) return;
    final zone = ref.read(deviceSessionProvider).value?.outletTimezone;
    DateTime dayOf(DateTime time) {
      final local = outletClock(time, zone);
      return DateTime(local.year, local.month, local.day);
    }

    final today = dayOf(ref.read(clockProvider)());
    if (!dayOf(document.startedAt).isBefore(today)) return;
    try {
      await ref.read(trainingModeProvider.notifier).end(staffId: staff.id);
    } on CommandRejected {
      return;
    }
    if (ref.mounted) state = TrainingNotice.leftOn;
  }
}

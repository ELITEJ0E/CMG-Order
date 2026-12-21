import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/shell/domain/training_notice.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/till.dart';
import '../../helpers/training.dart';

/// The changes of mode staff are told of (slice T16b calls 5, 6 and 14),
/// and those they aren't: their own Start and End.
void main() {
  late Till till;
  late List<TrainingNotice?> told;

  TrainingMode mode() => till.container.read(trainingModeProvider.notifier);
  bool training() => till.container.read(trainingModeProvider);
  TrainingNotice? notice() => till.container.read(trainingNoticesProvider);

  Future<void> signIn([String id = cashierId]) async {
    final staff = (await till.db.select(till.db.staffMembers).get()).firstWhere(
      (s) => s.id == id,
    );
    till.container.read(signedInStaffProvider.notifier).signIn(staff);
    await pumpEventQueue();
  }

  Future<void> settle() async {
    for (var i = 0; i < 20; i++) {
      await pumpEventQueue();
    }
  }

  Future<void> pump(Till on) async {
    till = on;
    told = [];
    await till.pairAndSync();
    till.container
      ..listen(trainingModeProvider, (_, _) {})
      ..listen(trainingNoticesProvider, (_, next) => told.add(next));
    await settle();
  }

  const approval = Approval(approverId: managerId);

  setUp(() => pump(Till()));

  test("this till's own Start and End: no notice", () async {
    await signIn();
    await mode().start(approval);
    await settle();
    expect(training(), isTrue);
    await mode().end(staffId: cashierId);
    await settle();
    expect(training(), isFalse);
    await till.sync();
    await settle();
    expect(told, isEmpty);
  });

  test('a double tap on End sends one end', () async {
    await signIn();
    await mode().start(approval);
    await settle();
    await Future.wait([
      mode().end(staffId: cashierId),
      mode().end(staffId: cashierId),
    ]);
    final ends = [
      for (final command in await till.pending())
        if (command.type == 'TrainingEnded') command,
    ];
    expect(ends, hasLength(1));
  });

  test('call 5: the server refuses the start: ended, told', () async {
    await signIn();
    // The starter is no staff member of the server's.
    till.server.staff = [
      for (final member in till.server.staff)
        if (member['id'] != cashierId) member,
    ];
    await mode().start(approval);
    await settle();
    expect(training(), isTrue);
    await till.sync();
    await settle();
    expect(training(), isFalse);
    expect(notice(), TrainingNotice.ended);
    till.container.read(trainingNoticesProvider.notifier).dismiss();
    expect(notice(), isNull);
  });

  test('call 14: the server refuses the end (the staff member gone): '
      'training again, told, and End can send another', () async {
    await signIn();
    await mode().start(approval);
    await till.sync();
    await settle();
    till.server.staff = [
      for (final member in till.server.staff)
        if (member['id'] != cashierId) member,
    ];
    await mode().end(staffId: cashierId);
    await settle();
    expect(training(), isFalse);
    await till.sync();
    await settle();
    expect(training(), isTrue);
    expect(notice(), TrainingNotice.resumed);

    await mode().end(staffId: managerId);
    await till.sync();
    await settle();
    expect(training(), isFalse);
    expect(told.last, TrainingNotice.resumed, reason: 'its own end, untold');
  });

  test('call 6: training left on from an earlier day ends at the sign-in, '
      'told; one from today stays', () async {
    await pump(Till(start: DateTime(2026, 12, 9, 21)));
    await till.startTraining();
    await till.sync();
    await settle();
    expect(training(), isTrue);

    till.now = DateTime(2026, 12, 10, 9);
    await signIn();
    await settle();
    expect(training(), isFalse);
    expect(notice(), TrainingNotice.leftOn);
    final pending = await till.pending();
    expect([
      for (final command in pending) command.type,
    ], contains('TrainingEnded'));
    final envelope = jsonDecode(
      pending.lastWhere((c) => c.type == 'TrainingEnded').envelope,
    ) as Map<String, Object?>;
    expect(envelope['staff_id'], cashierId);
  });

  test('call 6: past midnight with nobody signing in, training stays on, '
      'and nothing is sent', () async {
    await pump(Till(start: DateTime(2026, 12, 9, 21)));
    await till.startTraining();
    await till.sync();
    await settle();
    expect(training(), isTrue);

    till.now = DateTime(2026, 12, 10, 9);
    await till.sync();
    await settle();
    expect(training(), isTrue);
    expect(told, isEmpty);
    expect(await till.pending(), isEmpty);
  });

  test('started and ended offline: both reach the server in order once '
      'online, and nobody is told', () async {
    await signIn();
    till.goOffline();
    await mode().start(approval);
    await settle();
    expect(training(), isTrue);
    final session = till.container.read(trainingSessionIdProvider).value!;
    await mode().end(staffId: cashierId);
    await settle();
    expect(training(), isFalse);
    expect(
      [for (final command in await till.pending()) command.type],
      ['TrainingStarted', 'TrainingEnded'],
    );
    expect(till.server.batches, isEmpty);

    till.goOnline();
    await till.sync();
    await settle();
    expect(await till.pending(), isEmpty);
    final stored = till.server.records[(RecordType.trainingSession, session)]!;
    expect(stored['started_by'], cashierId);
    expect(stored['ended_by'], cashierId);
    expect(training(), isFalse);
    expect(told, isEmpty);
  });

  test('call 6: training started today stays on at a sign-in', () async {
    await till.startTraining();
    await settle();
    await signIn();
    await settle();
    expect(training(), isTrue);
    expect(notice(), isNull);
  });
}

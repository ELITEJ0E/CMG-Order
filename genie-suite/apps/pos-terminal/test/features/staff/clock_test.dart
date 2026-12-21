import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/staff/domain/clock.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/till.dart';

void main() {
  late Till till;

  ClockActions clock() => till.container.read(clockActionsProvider.notifier);

  Future<StaffMember> member(String id) async =>
      (await till.db.select(till.db.staffMembers).get()).firstWhere(
        (s) => s.id == id,
      );

  ClockEntryDocument server(String id) => RecordDocument.fromJson(
    RecordType.clockEntry,
    till.server.records[(RecordType.clockEntry, id)],
  ) as ClockEntryDocument;

  setUp(() async {
    till = Till();
    till.container.listen(businessDayProvider, (_, _) {});
    await till.pairAndSync();
    await pumpEventQueue();
  });

  test('clocking in from the lock: no one signed in, the envelope names the '
      'person clocking in', () async {
    expect(till.container.read(signedInStaffProvider), isNull);
    final entry = await clock().clockIn(await member(cashierId));
    expect(entry.staffId, cashierId);
    expect(entry.isOpen, isTrue);
    expect(entry.businessDate, '2026-12-10');
    expect(entry.counterId, isNotEmpty);

    await till.sync();
    expect(await till.pending(), isEmpty);
    expect(server(entry.id).staffId, cashierId);
    expect(server(entry.id).flags, isEmpty);
  });

  test('a manager signed in clocks someone out: clocked_out_by is the '
      'manager', () async {
    final entry = await clock().clockIn(await member(cashierId));
    till.container
        .read(signedInStaffProvider.notifier)
        .signIn(await member(managerId));
    final out = await clock().clockOut(entry);
    expect(out.isOpen, isFalse);
    expect(out.clockedOutBy, managerId);

    await till.sync();
    expect(server(entry.id).clockedOutBy, managerId);
  });

  test('from the lock, the person clocking out is clocked_out_by', () async {
    final entry = await clock().clockIn(await member(cashierId));
    final out = await clock().clockOut(entry);
    expect(out.clockedOutBy, cashierId);
  });

  test('the open entries follow the store', () async {
    final all = till.container.listen(openClockEntriesProvider, (_, _) {});
    final mine = till.container.listen(
      openClockEntryProvider(cashierId),
      (_, _) {},
    );
    await pumpEventQueue();
    expect(all.read().value, isEmpty);
    expect(mine.read().value, isNull);

    final entry = await clock().clockIn(await member(cashierId));
    await clock().clockIn(await member(managerId));
    await pumpEventQueue();
    expect(
      [for (final e in all.read().value!) e.staffId],
      [cashierId, managerId],
    );
    expect(mine.read().value?.id, entry.id);

    await clock().clockOut(entry);
    await pumpEventQueue();
    expect([for (final e in all.read().value!) e.staffId], [managerId]);
    expect(mine.read().value, isNull);
  });

  test('clocked in twice from two devices: both stand, the second flagged '
      'already_clocked_in', () async {
    // Counter 2 clocks the cashier in; this tablet has not heard yet.
    final first = newId();
    till.server.applyFromOtherDevice([
      StaffClockedIn(clockEntryId: first, businessDate: '2026-12-10'),
    ]);
    final entry = await clock().clockIn(await member(cashierId));
    expect(entry.flags, isEmpty, reason: 'this tablet knew of no other');
    await till.sync();
    expect(await till.pending(), isEmpty);
    final flagged = server(entry.id).flags.single;
    expect(flagged.code, 'already_clocked_in');
    expect(flagged.detail['clock_entry_id'], first);

    // Now it knows: a third clock-in is flagged here at once.
    final third = await clock().clockIn(await member(cashierId));
    expect([for (final f in third.flags) f.code], ['already_clocked_in']);
  });
}

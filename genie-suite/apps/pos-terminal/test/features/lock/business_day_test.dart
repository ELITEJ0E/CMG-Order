import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';

BusinessDayDocument _day(String date, BusinessDayStatus status) =>
    BusinessDayDocument(
      id: businessDayId(syncOutletId, date),
      outletId: syncOutletId,
      businessDate: date,
      status: status,
      openedBy: managerId,
      openedAt: DateTime.utc(2026, 12, 2),
      closedAt: null,
      closedBy: null,
      flags: const [],
      changedAt: DateTime.utc(2026, 12, 2),
      revision: 1,
    );

void main() {
  final today = DateTime(2026, 12, 10);

  group('from the records', () {
    test("today's day open", () {
      final state = BusinessDay.fromRecords([
        _day('2026-12-09', BusinessDayStatus.closed),
        _day('2026-12-10', BusinessDayStatus.open),
      ], today);
      expect(state, BusinessDayOpen(DateTime(2026, 12, 10)));
    });

    test('an earlier day still open', () {
      final state = BusinessDay.fromRecords([
        _day('2026-12-09', BusinessDayStatus.open),
      ], today);
      expect(state, PreviousDayOpen(DateTime(2026, 12, 9)));
    });

    test('the latest day closed: the next is today, or the day after', () {
      expect(
        BusinessDay.fromRecords([
          _day('2026-12-08', BusinessDayStatus.closed),
        ], today),
        BusinessDayClosed(closed: DateTime(2026, 12, 8), next: today),
      );
      expect(
        BusinessDay.fromRecords([
          _day('2026-12-10', BusinessDayStatus.closed),
        ], today),
        BusinessDayClosed(
          closed: DateTime(2026, 12, 10),
          next: DateTime(2026, 12, 11),
        ),
      );
    });

    test('none: closed, opening today', () {
      expect(
        BusinessDay.fromRecords([], today),
        BusinessDayClosed(next: today),
      );
    });
  });

  group('on a paired till', () {
    Future<BusinessDayState> settled(
      Till till,
      bool Function(BusinessDayState) done,
    ) async {
      for (var i = 0; i < 100; i++) {
        final state = till.container.read(businessDayProvider);
        if (done(state)) return state;
        await pumpEventQueue();
      }
      throw StateError('The business day never settled.');
    }

    test("before the first pull: the device's day", () async {
      final till = Till();
      till.container.listen(businessDayProvider, (_, _) {});
      await till.pair();

      final state = await settled(till, (s) => s is BusinessDayOpen);
      expect(state, BusinessDayOpen(DateTime(2026, 12, 10)));
      expect((await till.state())!.cursor, isNull);
    });

    test('after it: the records, as the server changes them', () async {
      final till = Till();
      till.container.listen(businessDayProvider, (_, _) {});
      await till.pairAndSync();
      till.server.edit(
        RecordType.businessDay,
        businessDayId(syncOutletId, '2026-12-10'),
        (day) => {...day, 'status': 'closed'},
      );
      await till.sync();

      final state = await settled(till, (s) => s is BusinessDayClosed);
      expect(
        state,
        BusinessDayClosed(
          closed: DateTime(2026, 12, 10),
          next: DateTime(2026, 12, 11),
        ),
      );
    });

    test('Open business day, offline: submits BusinessDayOpened with the '
        'approval, and the day is open at once', () async {
      final till = Till();
      till.container.listen(businessDayProvider, (_, _) {});
      await till.pairAndSync();
      till.server.edit(
        RecordType.businessDay,
        businessDayId(syncOutletId, '2026-12-10'),
        (day) => {...day, 'status': 'closed'},
      );
      await till.sync();
      await settled(till, (s) => s is BusinessDayClosed);
      till.goOffline();
      final cashier = (await till.db.select(till.db.staffMembers).get())
          .firstWhere((s) => s.id == cashierId);
      till.container.read(signedInStaffProvider.notifier).signIn(cashier);

      await till.container
          .read(businessDayProvider.notifier)
          .open(const Approval(approverId: managerId));

      final state = await settled(till, (s) => s is BusinessDayOpen);
      expect(state, BusinessDayOpen(DateTime(2026, 12, 11)));
      final command = (await till.pending()).single;
      final envelope = jsonDecode(command.envelope) as Map<String, Object?>;
      expect(envelope['type'], 'BusinessDayOpened');
      expect(envelope['staff_id'], cashierId);
      expect(envelope['approval'], {
        'staff_id': managerId,
        'permission': 'open_business_day',
      });
      expect((envelope['payload']! as Map)['business_date'], '2026-12-11');
      expect(till.server.batches, isEmpty);
    });
  });
}

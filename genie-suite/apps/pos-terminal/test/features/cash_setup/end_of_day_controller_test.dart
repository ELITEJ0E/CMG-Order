import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';

import '../../helpers/cash_fixtures.dart';
import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';

const _date = '2026-12-10';
const _manager = Approval(approverId: managerId);

void main() {
  late Till till;

  EndOfDay endOfDay() => till.container.read(endOfDayProvider(_date).notifier);
  EndOfDayState state() => till.container.read(endOfDayProvider(_date));

  Future<void> signIn(String id) async {
    final member = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == id);
    till.container.read(signedInStaffProvider.notifier).signIn(member);
  }

  setUp(() async {
    till = Till();
    till.server.endOfDay[_date] = endOfDayJson();
    till.container
      ..listen(businessDayProvider, (_, _) {})
      ..listen(lastZReportProvider, (_, _) {});
    await till.pairAndSync();
    await signIn(cashierId);
    await pumpEventQueue();
  });

  group('load', () {
    test('sends the outbox first, then reads the day', () async {
      await till.container
          .read(drawerActionsProvider.notifier)
          .addFloat(
            const Money.sen(20000),
            reason: 'Opening float',
            approval: _manager,
          );
      final before = till.server.batches.length;
      await endOfDay().load();

      expect(await till.pending(), isEmpty);
      final read = till.server.endOfDayReads.single;
      expect(read.date, _date);
      expect(read.batches, greaterThan(before), reason: 'pushed before');
      final view = state().view!;
      expect(view.failing, 3);
      expect(view.summary.orders.completed, 142);
      expect(state().loading, isFalse);
      expect(state().problem, isNull);
    });

    test('offline: the last answer stays, marked offline', () async {
      await endOfDay().load();
      till.server.down = true;
      await endOfDay().load();
      expect(state().view!.failing, 3);
      expect(state().offline, isTrue);

      till.server
        ..down = false
        ..endOfDay[_date] = endOfDayJson(checks: clearChecksJson());
      await endOfDay().load();
      expect(state().offline, isFalse);
      expect(state().view!.readyToClose, isTrue);
    });

    test('never loaded and offline: no view, offline', () async {
      till.server.down = true;
      await endOfDay().load();
      expect(state().view, isNull);
      expect(state().problem, EndOfDayProblem.offline);
    });

    test('a failure other than the connection is "failed"', () async {
      till.server.endOfDay.remove(_date);
      await endOfDay().load();
      expect(state().problem, EndOfDayProblem.failed);
    });
  });

  group('close', () {
    test('sends the staff, the approval, the reason and a key; keeps the '
        'Z-report; the day reads closed once synced', () async {
      final report = await endOfDay().close(
        approval: _manager,
        reason: 'Staff forgot to clock out',
      );
      final request = till.server.closeRequests.single;
      expect(request.date, _date);
      expect(request.body, {
        'staff_id': cashierId,
        'approval': {'staff_id': managerId, 'permission': 'close_business_day'},
        'reason': 'Staff forgot to clock out',
      });
      expect(request.key, matches(RegExp(r'^[0-9a-f-]{36}$')));
      expect(report.number, 'Z-20261210-01');
      expect(report.settledBy, managerId);

      await pumpEventQueue();
      expect(
        till.container.read(businessDayProvider),
        isA<BusinessDayClosed>().having(
          (d) => d.closed,
          'closed',
          DateTime(2026, 12, 10),
        ),
      );
      expect(till.container.read(lastZReportProvider).value?.id, report.id);
    });

    test('with every check passed there is no reason', () async {
      await endOfDay().close(approval: _manager);
      expect(
        till.server.closeRequests.single.body.containsKey('reason'),
        false,
      );
    });

    test('a retry after a lost answer reuses the key', () async {
      till.server.loseNextClose = true;
      await expectLater(
        endOfDay().close(approval: _manager),
        throwsA(isA<CloseOffline>()),
      );
      final report = await endOfDay().close(approval: _manager);
      final keys = [for (final r in till.server.closeRequests) r.key];
      expect(keys, hasLength(2));
      expect(keys[1], keys[0]);
      expect(till.server.zReports[_date], hasLength(1));
      expect(report.sequence, 1);
    });

    test(
      'another approver or reason is a new attempt, with a new key',
      () async {
        till.server.loseNextClose = true;
        await expectLater(
          endOfDay().close(approval: _manager),
          throwsA(isA<CloseOffline>()),
        );
        final report = await endOfDay().close(
          approval: _manager,
          reason: 'Late',
        );
        final keys = [for (final r in till.server.closeRequests) r.key];
        expect(keys[1], isNot(keys[0]));
        // The first had closed the day: the second answers its Z-report.
        expect(report.sequence, 1);
        expect(till.server.zReports[_date], hasLength(1));
      },
    );

    test('blocked: the day loads again, then CloseBlocked', () async {
      till.server.closeProblem = (status: 409, code: 'end_of_day_blocked');
      await expectLater(
        endOfDay().close(approval: _manager),
        throwsA(isA<CloseBlocked>()),
      );
      expect(till.server.endOfDayReads, hasLength(1));
      expect(state().view, isNotNull);
      // The next attempt is a new one.
      await endOfDay().close(approval: _manager);
      final keys = [for (final r in till.server.closeRequests) r.key];
      expect(keys[1], isNot(keys[0]));
    });

    test('already closed elsewhere: its last Z-report, as a close', () async {
      till.server
        ..edit(
          RecordType.businessDay,
          businessDayId(syncOutletId, _date),
          (day) => {...day, 'status': 'closed'},
        )
        ..zReports[_date] = [zReportJson(), zReportJson(sequence: 2)];
      final report = await endOfDay().close(approval: _manager);
      expect(report.sequence, 2);
      expect(till.container.read(lastZReportProvider).value?.sequence, 2);
    });

    for (final (status, code, failure) in [
      (404, 'day_not_open', isA<CloseNotOpen>()),
      (403, 'manager_approval_required', isA<CloseNotAllowed>()),
      (409, 'training_mode', isA<CloseInTraining>()),
    ]) {
      test('$status $code', () async {
        till.server.closeProblem = (status: status, code: code);
        await expectLater(
          endOfDay().close(approval: _manager),
          throwsA(failure),
        );
      });
    }

    test('unreachable: CloseOffline', () async {
      till.server.down = true;
      await expectLater(
        endOfDay().close(approval: _manager),
        throwsA(isA<CloseOffline>()),
      );
    });
  });
}

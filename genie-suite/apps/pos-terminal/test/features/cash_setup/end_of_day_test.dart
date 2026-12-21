import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/cash_setup/data/end_of_day_repository.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';

import '../../helpers/api_container.dart';
import '../../helpers/cash_fixtures.dart';
import '../../helpers/fake_http.dart';

EndOfDayView _view(List<Map<String, Object?>> checks) => EndOfDayView.of(
  businessDate: '2026-12-10',
  checks: [for (final json in checks) EndOfDayCheck.fromJson(json)],
  summary: DaySummary.fromJson(daySummaryJson()),
);

void main() {
  group('the rows', () {
    test("g01: the blocking checks in the prototype's order, three failing "
        'with their actions; the automatic ones after', () {
      final view = _view(openChecksJson());
      expect(
        [for (final row in view.preClose) row.known],
        [
          EndOfDayCheckCode.kitchenCleared,
          EndOfDayCheckCode.ordersCleared,
          EndOfDayCheckCode.drawersCounted,
          EndOfDayCheckCode.staffClockedOut,
        ],
      );
      expect(
        [for (final row in view.preClose) row.state],
        [
          EndOfDayRowState.failing,
          EndOfDayRowState.failing,
          EndOfDayRowState.done,
          EndOfDayRowState.failing,
        ],
      );
      expect(
        [for (final row in view.preClose) row.action],
        [
          EndOfDayAction.viewOrders,
          EndOfDayAction.viewOrders,
          null,
          EndOfDayAction.clockOut,
        ],
      );
      expect(
        [for (final row in view.automatic) row.known],
        [EndOfDayCheckCode.cashPickups, EndOfDayCheckCode.cardSettlement],
      );
      expect(
        view.automatic.every((r) => r.state == EndOfDayRowState.automatic),
        isTrue,
      );
      expect(view.failing, 3);
      expect(view.readyToClose, isFalse);
    });

    test('the figures each line needs: counts, names, the pickups', () {
      final view = _view(openChecksJson());
      EndOfDayRow row(EndOfDayCheckCode code) => [
        ...view.preClose,
        ...view.automatic,
      ].firstWhere((row) => row.known == code);
      // "4 orders still waiting for pickup", "7 orders not paid".
      expect(row(EndOfDayCheckCode.kitchenCleared).count, 4);
      expect(row(EndOfDayCheckCode.ordersCleared).count, 7);
      // "2 still clocked in: Aisyah R., Priya S."
      expect(row(EndOfDayCheckCode.staffClockedOut).names, [
        'Aisyah R.',
        'Priya S.',
      ]);
      // "1 pickup, RM 800.00".
      final pickups = row(EndOfDayCheckCode.cashPickups);
      expect((pickups.count, pickups.total?.sen), (1, 80000));
      expect(
        row(EndOfDayCheckCode.cardSettlement).note,
        'The card terminal settles its own batch.',
      );
    });

    test("the kitchen's line counts orders, though the check lists each "
        'round', () {
      int? count(List<String?> orderIds, {int? of}) => _view([
        checkJson(
          EndOfDayCheckCode.kitchenCleared,
          passed: false,
          count: of ?? orderIds.length,
          items: [
            for (final (i, id) in orderIds.indexed)
              {'order_id': ?id, 'round_id': 'round-$i', 'status': 'ready'},
          ],
        ),
      ]).preClose.single.count;
      expect(count(['a', 'b', 'a', 'c', 'a']), 3);
      // More than the list names, and rounds with no order named: each one.
      expect(count(['a', 'a'], of: 12), 11);
      expect(count([null, null, 'a']), 3);
    });

    test(
      'a drawer not counted fails with Count drawer, naming the counter',
      () {
        final view = _view(
          openChecksJson(drawersCounted: false, counterId: 'counter-1'),
        );
        final drawers = view.preClose[2];
        expect(drawers.known, EndOfDayCheckCode.drawersCounted);
        expect(drawers.state, EndOfDayRowState.failing);
        expect(drawers.action, EndOfDayAction.countDrawer);
        expect(drawers.names, ['Counter 1']);
        expect(drawers.counterIds, ['counter-1']);
        expect(view.failing, 4);
      },
    );

    test('g07: all passed, ready to close', () {
      final view = _view(clearChecksJson());
      expect(view.failing, 0);
      expect(view.readyToClose, isTrue);
      expect(view.preClose.every((r) => r.action == null), isTrue);
    });

    test('a check this app does not know goes last in its group, and a '
        'failing one still blocks', () {
      final view = _view([
        ...clearChecksJson(),
        {
          'code': 'tips_paid',
          'blocking': true,
          'passed': false,
          'count': 1,
          'total': null,
          'items': const <Object?>[],
          'note': 'One tip is unpaid.',
        },
      ]);
      expect(view.preClose.last.code, 'tips_paid');
      expect(view.preClose.last.known, isNull);
      expect(view.preClose.last.action, isNull);
      expect(view.failing, 1);
    });
  });

  group('closing, as the repository maps the answers', () {
    Future<Object?> closeAnswering(ResponseBody Function() answer) async {
      final harness = ApiHarness(respond: (_) => answer());
      final repository = harness.container.read(endOfDayRepositoryProvider);
      try {
        return await repository.close(
          '2026-12-10',
          staffId: 's',
          approverId: 'm',
          reason: null,
          idempotencyKey: 'k',
        );
      } on Object catch (failure) {
        return failure;
      }
    }

    for (final (status, code, expected) in [
      (409, 'end_of_day_blocked', isA<CloseBlocked>()),
      (409, 'day_already_closed', isA<CloseAlreadyClosed>()),
      (404, 'day_not_open', isA<CloseNotOpen>()),
      (403, 'manager_approval_required', isA<CloseNotAllowed>()),
      (409, 'training_mode', isA<CloseInTraining>()),
      (422, 'validation_failed', isA<CloseFailed>()),
    ]) {
      test('$status $code', () async {
        expect(await closeAnswering(() => problemBody(status, code)), expected);
      });
    }

    test('no answer: offline', () async {
      expect(
        await closeAnswering(
          () => throw DioException.connectionError(
            requestOptions: RequestOptions(),
            reason: 'down',
          ),
        ),
        isA<CloseOffline>(),
      );
    });

    test('201: the Z-report, read through pos_rules', () async {
      final report = await closeAnswering(
        () => jsonBody(201, zReportJson(reason: 'Late close')),
      );
      expect(report, isA<ZReport>());
      final z = report! as ZReport;
      expect(z.number, 'Z-20261210-01');
      expect(z.reason, 'Late close');
      expect(z.summary.orders.completed, 142);
    });

    test('a Z-report outside the contract is a bad response', () async {
      final failure = await closeAnswering(
        () => jsonBody(201, {...zReportJson(), 'summary': <String, Object?>{}}),
      );
      expect(
        failure,
        isA<CloseFailed>().having(
          (f) => f.failure,
          'failure',
          isA<ApiBadResponse>(),
        ),
      );
    });
  });
}

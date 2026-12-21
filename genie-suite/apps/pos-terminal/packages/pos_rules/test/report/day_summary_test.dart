import 'dart:convert';
import 'dart:io';

import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import '../sync/support/sync_cases.dart';

/// The reports' documents (`resources/contracts/reports`), parsed and never
/// computed: every summary of `cases/summary.json` reads and writes back as
/// the same JSON, and a Z-report made of one does too.
void main() {
  final reports = Directory('${syncDirectory.parent.path}/reports');
  final cases =
      ((jsonDecode(
                File('${reports.path}/cases/summary.json').readAsStringSync(),
              ) as Json)['cases']!
              as List<Object?>)
          .cast<Json>();

  test('finds the summary cases', () => expect(cases, isNotEmpty));

  group('DaySummary', () {
    for (final summaryCase in cases) {
      test('${summaryCase['name']} reads back as the same JSON', () {
        final expected = summaryCase['expected']! as Json;
        expect(DaySummary.fromJson(expected).toJson(), expected);
      });
    }

    test('reads the tenders it adds up', () {
      final full = cases.firstWhere(
        (each) => each['name'] == 'a full day at two counters',
      );
      final summary = DaySummary.fromJson(full['expected']);
      final json = full['expected']! as Json;
      final tenders = (json['tenders']! as List<Object?>).cast<Json>();
      expect(
        summary.tender(Tender.cash).collected.sen,
        tenders[0]['collected'],
      );
      expect(
        summary.nonCashCollected.sen,
        tenders
            .skip(1)
            .fold<int>(0, (sum, each) => sum + (each['collected']! as int)),
      );
    });

    test('a member missing is a FormatException', () {
      final json = {...cases.first['expected']! as Json}..remove('cash');
      expect(() => DaySummary.fromJson(json), throwsFormatException);
    });
  });

  group('ZReport', () {
    final summary =
        cases.firstWhere(
              (each) => each['name'] == 'a full day at two counters',
            )['expected']!
            as Json;
    final report = <String, Object?>{
      'id': '0193b000-0000-7000-8000-00000000f001',
      'number': 'Z-20261210-01',
      'sequence': 1,
      'supplementary_of': null,
      'outlet': {
        'id': '0193a000-0000-7000-8000-000000000001',
        'name': 'Mid Valley',
      },
      'business_date': '2026-12-10',
      'issued_at': '2026-12-10T14:42:00.000Z',
      'closed_by': '0193a000-0000-7000-8000-000000000101',
      'approval': {
        'staff_id': '0193a000-0000-7000-8000-000000000102',
        'permission': 'close_business_day',
      },
      'reason': 'Kitchen closing late',
      'checks': [
        {
          'code': 'staff_clocked_out',
          'blocking': true,
          'passed': false,
          'count': 1,
          'total': null,
          'items': [
            {
              'clock_entry_id': '0193b000-0000-7000-8000-00000000e001',
              'staff_id': '0193a000-0000-7000-8000-000000000101',
              'name': 'Aisyah R.',
              'clocked_in_at': '2026-12-10T01:56:00.000Z',
            },
          ],
          'note': null,
        },
        {
          'code': 'cash_pickups',
          'blocking': false,
          'passed': true,
          'count': 1,
          'total': 80000,
          'items': <Object?>[],
          'note': null,
        },
      ],
      'summary': summary,
    };

    test('reads back as the same JSON', () {
      expect(ZReport.fromJson(report).toJson(), report);
    });

    test('names who settled the day and its checks', () {
      final z = ZReport.fromJson(report);
      expect(z.settledBy, '0193a000-0000-7000-8000-000000000102');
      expect(z.checks.first.known, EndOfDayCheckCode.staffClockedOut);
      expect(z.checks.last.total, const Money.sen(80000));
      expect(
        ZReport.fromJson({...report, 'approval': null}).settledBy,
        '0193a000-0000-7000-8000-000000000101',
      );
    });

    test('a check code this app does not know is kept', () {
      final check = EndOfDayCheck.fromJson(const {
        'code': 'tips_paid',
        'blocking': false,
        'passed': true,
        'count': 0,
        'total': null,
        'items': <Object?>[],
        'note': 'later',
      });
      expect(check.known, isNull);
      expect(check.toJson()['code'], 'tips_paid');
    });
  });
}

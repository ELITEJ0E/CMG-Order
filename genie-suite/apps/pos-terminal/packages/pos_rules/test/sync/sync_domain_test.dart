import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import 'support/sync_cases.dart';

/// What the shared cases do not reach: the time format, PHP's reading of
/// JSON, the records a command names, and the reducers' one entry.
void main() {
  group('Time', () {
    test('writes UTC with milliseconds, dropping a fraction of one', () {
      expect(
        Time.format(DateTime.utc(2026, 12, 10, 6, 31, 5, 120, 999)),
        '2026-12-10T06:31:05.120Z',
      );
      expect(Time.format(DateTime.utc(2026)), '2026-01-01T00:00:00.000Z');
    });

    test('reads RFC 3339 with its offset, into UTC', () {
      expect(
        Time.parse('2026-12-10T14:31:05.120+08:00'),
        DateTime.utc(2026, 12, 10, 6, 31, 5, 120),
      );
      expect(
        Time.parse('2026-12-10T06:31:05Z'),
        DateTime.utc(2026, 12, 10, 6, 31, 5),
      );
      // As PHP: `.1` is 100 ms, and an offset is hours and minutes as written.
      expect(Time.parse('2026-12-10T06:31:05.1Z').millisecond, 100);
      expect(
        Time.parse('2026-12-10T06:31:05+99:99'),
        DateTime.utc(
          2026,
          12,
          10,
          6,
          31,
          5,
        ).subtract(const Duration(hours: 99, minutes: 99)),
      );
    });

    test('refuses what is not RFC 3339, or a time that does not exist', () {
      for (final value in [
        '2026-12-10T06:31:05',
        '2026-12-10 06:31:05Z',
        '2026-02-30T06:31:05Z',
        '2026-12-10T24:00:00Z',
        '2026-12-10T06:60:00Z',
        '2026-12-10T06:31:05.1234567Z',
      ]) {
        expect(Time.tryParse(value), isNull, reason: value);
      }
    });
  });

  group('PayloadReader reads JSON as PHP does', () {
    test('an empty list is an empty object', () {
      expect(() => PayloadReader.of(<Object?>[]).finish(), returnsNormally);
    });

    test('an object keyed "0", "1"… is a list, not an object', () {
      expect(
        () => PayloadReader.of({'0': 'a'}).finish(),
        throwsA(
          isA<CommandRejected>().having(
            (rejected) => rejected.problems.keys,
            'problems',
            ['(root)'],
          ),
        ),
      );
    });
  });

  group('recordsOf', () {
    const outletId = '0193a000-0000-7000-8000-000000000001';

    CommandEnvelope envelope(String type, Map<String, Object?> payload) =>
        CommandEnvelope(
          commandId: '0193b000-0000-7000-8000-00000000c001',
          sequence: 1,
          type: type,
          occurredAt: DateTime.utc(2026, 12, 10),
          staffId: '0193a000-0000-7000-8000-000000000101',
          approval: null,
          payload: payload,
        );

    test('names the order an order command changes', () {
      expect(
        recordsOf(
          envelope('OrderHeld', {
            'order_id': '0193b000-0000-7000-8000-00000000a001',
          }),
          outletId: outletId,
        ),
        [
          const RecordRef(
            RecordType.order,
            '0193b000-0000-7000-8000-00000000a001',
          ),
        ],
      );
    });

    test('names the business day by the ID the server gives it', () {
      // day.json's expected ID for the outlet's 10 December.
      expect(
        recordsOf(
          envelope('BusinessDayOpened', {'business_date': '2026-12-10'}),
          outletId: outletId,
        ),
        [
          const RecordRef(
            RecordType.businessDay,
            '59ae1817-4099-5bdc-ab3d-e3856266db8e',
          ),
        ],
      );
    });

    test('a command type the contracts do not have is refused', () {
      expect(
        () => recordsOf(envelope('TableOpened', {}), outletId: outletId),
        throwsA(
          isA<CommandRejected>().having(
            (rejected) => rejected.reason,
            'reason',
            RejectionCode.unknownCommandType,
          ),
        ),
      );
    });
  });

  group('SyncReducers.apply', () {
    final status = readCases('status');
    final context = contextOf(status.first.context);
    final order = RecordDocument.fromJson(
      RecordType.order,
      status.firstWhere((syncCase) => syncCase.state != null).state,
    );

    CommandEnvelope resumed(String orderId) => CommandEnvelope(
      commandId: '0193b000-0000-7000-8000-00000000c0ff',
      sequence: 9,
      type: 'OrderResumed',
      occurredAt: DateTime.utc(2026, 12, 10, 7),
      staffId: '0193a000-0000-7000-8000-000000000101',
      approval: null,
      payload: {'order_id': orderId},
    );

    test("refuses a rule's violation with the rule's code", () {
      expect(
        () => SyncReducers.apply(order, resumed(order.id), context),
        throwsA(
          isA<CommandRejected>()
              .having((rejected) => rejected.code, 'code', 'illegal_transition')
              .having(
                (rejected) => rejected.violation,
                'violation',
                isA<IllegalTransition>(),
              ),
        ),
      );
    });

    test("refuses another record's document as the state", () {
      final day = RecordDocument.fromJson(
        RecordType.businessDay,
        readCases('day').firstWhere((c) => c.expected != null).expected,
      );
      expect(
        () => SyncReducers.apply(day, resumed(order.id), context),
        throwsArgumentError,
      );
    });
  });
}

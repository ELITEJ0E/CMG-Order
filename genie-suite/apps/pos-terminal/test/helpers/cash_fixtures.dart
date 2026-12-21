import 'package:pos_rules/pos_rules.dart';

import 'fake_sync_server.dart';
import 'staff_fixtures.dart';

/// T7's records and server answers, with the prototype screenshots'
/// figures (f06 / g11, g01, g07, g02): a drawer session, clock entries,
/// end-of-day checks, a day summary and a Z-report.

/// The f06 drawer's session ID.
const drawerSessionId = '0193a5c0-0000-7000-8000-0000000007d1';

/// f06's drawer: a float of RM 200.00 (10:02 am, Aisyah R.), cash sales
/// RM 2,115.25, refunds RM 27.80, one pickup of RM 800.00 at 1:15 pm by
/// Faizal R.: RM 1,487.45 expected. Times are Kuala Lumpur's (UTC+8).
Map<String, Object?> drawerSessionJson({
  String id = drawerSessionId,
  String businessDate = '2026-12-10',
  String counterId = FakeSyncServer.counterId,
  String? openedBy,
  String? pickedUpBy,
  int openingFloat = 20000,
  int floatsAdded = 0,
  int cashSales = 211525,
  int cashRefunds = 2780,
  List<Map<String, Object?>>? movements,
  int? counted,
  String? varianceReason,
  String? countedBy,
  String outletId = syncOutletId,
}) {
  final day = DateTime.parse(businessDate);
  DateTime at(int hour, int minute) =>
      DateTime.utc(day.year, day.month, day.day, hour - 8, minute);
  final opener = openedBy ?? aisyah.id;
  final allMovements =
      movements ??
      [
        movementJson(
          kind: MovementKind.openingFloat,
          amount: openingFloat,
          staffId: opener,
          approvedBy: faizal.id,
          at: at(10, 2),
        ),
        movementJson(
          kind: MovementKind.cashPickup,
          amount: 80000,
          reason: 'Scheduled pickup',
          staffId: pickedUpBy ?? faizal.id,
          approvedBy: faizal.id,
          at: at(13, 15),
        ),
      ];
  final pickups = [
    for (final movement in allMovements)
      if (movement['kind'] == MovementKind.cashPickup.value)
        movement['amount']! as int,
  ].fold(0, (sum, amount) => sum + amount);
  final expected =
      openingFloat + floatsAdded + cashSales - pickups - cashRefunds;
  return {
    'id': id,
    'outlet_id': outletId,
    'counter_id': counterId,
    'device_id': syncDeviceId,
    'business_date': businessDate,
    'status': counted == null ? 'open' : 'counted',
    'opening_float': openingFloat,
    'floats_added': floatsAdded,
    'cash_sales': cashSales,
    'cash_refunds': cashRefunds,
    'pickups': pickups,
    'counted': counted,
    'variance': counted == null ? null : counted - expected,
    'variance_reason': varianceReason,
    'movements': allMovements,
    'flags': const <Object?>[],
    'opened_by': opener,
    'opened_at': Time.format(at(10, 2)),
    'counted_by': counted == null ? null : (countedBy ?? opener),
    'counted_at': counted == null ? null : Time.format(at(22, 30)),
    'changed_at': Time.format(at(counted == null ? 13 : 22, 30)),
    'revision': allMovements.length,
  };
}

/// One drawer movement's JSON.
Map<String, Object?> movementJson({
  required MovementKind kind,
  required int amount,
  required String staffId,
  required DateTime at,
  String? reason,
  String? approvedBy,
  String? commandId,
}) => {
  'command_id': commandId ?? '0193a5c0-0000-7000-8000-${_hex(at)}',
  'kind': kind.value,
  'amount': amount,
  'reason': reason,
  'staff_id': staffId,
  'approved_by': approvedBy,
  'occurred_at': Time.format(at),
};

String _hex(DateTime at) => at.millisecondsSinceEpoch
    .toRadixString(16)
    .padLeft(12, '0')
    .substring(0, 12);

/// A clock entry's JSON: clocked in at [clockedInAt] (UTC), open unless
/// [clockedOutAt].
Map<String, Object?> clockEntryJson({
  required String id,
  required String staffId,
  required DateTime clockedInAt,
  String businessDate = '2026-12-10',
  String counterId = FakeSyncServer.counterId,
  String outletId = syncOutletId,
  DateTime? clockedOutAt,
  String? clockedOutBy,
}) => {
  'id': id,
  'outlet_id': outletId,
  'counter_id': counterId,
  'staff_id': staffId,
  'business_date': businessDate,
  'clocked_in_at': Time.format(clockedInAt),
  'clocked_out_at': clockedOutAt == null ? null : Time.format(clockedOutAt),
  'clocked_out_by': clockedOutBy,
  'flags': const <Object?>[],
  'changed_at': Time.format(clockedOutAt ?? clockedInAt),
  'revision': clockedOutAt == null ? 1 : 2,
};

/// One end-of-day check's JSON.
Map<String, Object?> checkJson(
  EndOfDayCheckCode code, {
  required bool passed,
  bool? blocking,
  int count = 0,
  int? total,
  List<Map<String, Object?>> items = const [],
  String? note,
}) => {
  'code': code.value,
  'blocking':
      blocking ??
      !const {
        EndOfDayCheckCode.cashPickups,
        EndOfDayCheckCode.cardSettlement,
      }.contains(code),
  'passed': passed,
  'count': count,
  'total': total,
  'items': items,
  'note': note,
};

/// g01's checks, in the server's order: 7 orders not paid, 4 rounds
/// waiting for pickup, the drawers counted, Aisyah R. and Priya S. still
/// clocked in; one pickup of RM 800.00; the card terminal's note.
List<Map<String, Object?>> openChecksJson({
  bool drawersCounted = true,
  String counterId = FakeSyncServer.counterId,
}) => [
  checkJson(
    EndOfDayCheckCode.ordersCleared,
    passed: false,
    count: 7,
    total: 31250,
    items: [
      for (var i = 1; i <= 7; i++)
        {
          'order_id': '0193a5c0-0000-7000-8000-00000000c0${i}0',
          'display_number': 'T-00$i',
          'status': 'open',
          'total': 4464,
        },
    ],
  ),
  checkJson(
    EndOfDayCheckCode.kitchenCleared,
    passed: false,
    count: 4,
    items: [
      for (var i = 1; i <= 4; i++)
        {
          'order_id': '0193a5c0-0000-7000-8000-00000000d0${i}0',
          'display_number': 'T-01$i',
          'round_id': '0193a5c0-0000-7000-8000-00000000e0${i}0',
          'status': 'ready',
        },
    ],
  ),
  checkJson(
    EndOfDayCheckCode.drawersCounted,
    passed: drawersCounted,
    count: drawersCounted ? 0 : 1,
    total: drawersCounted ? null : 148745,
    items: [
      if (!drawersCounted)
        {
          'drawer_session_id': drawerSessionId,
          'counter': {'id': counterId, 'number': 1, 'name': 'Counter 1'},
          'expected': 148745,
        },
    ],
  ),
  checkJson(
    EndOfDayCheckCode.staffClockedOut,
    passed: false,
    count: 2,
    items: [
      {
        'clock_entry_id': '0193a5c0-0000-7000-8000-0000000007e1',
        'staff_id': aisyah.id,
        'name': 'Aisyah R.',
        'clocked_in_at': '2026-12-10T01:56:00Z',
      },
      {
        'clock_entry_id': '0193a5c0-0000-7000-8000-0000000007e2',
        'staff_id': priya.id,
        'name': 'Priya S.',
        'clocked_in_at': '2026-12-10T02:10:00Z',
      },
    ],
  ),
  checkJson(
    EndOfDayCheckCode.cashPickups,
    passed: true,
    count: 1,
    total: 80000,
  ),
  checkJson(
    EndOfDayCheckCode.cardSettlement,
    passed: true,
    note: 'The card terminal settles its own batch.',
  ),
];

/// g07's checks: every one passed.
List<Map<String, Object?>> clearChecksJson() => [
  for (final code in EndOfDayCheckCode.values)
    checkJson(
      code,
      passed: true,
      count: code == EndOfDayCheckCode.cashPickups ? 1 : 0,
      total: code == EndOfDayCheckCode.cashPickups ? 80000 : null,
      note: code == EndOfDayCheckCode.cardSettlement
          ? 'The card terminal settles its own batch.'
          : null,
    ),
];

/// The day's summary (`summary.schema.json`): 142 orders, gross sales
/// RM 5,651.15, cash RM 2,115.25 collected and RM 1,487.45 expected, card
/// and e-wallet RM 3,535.90.
///
/// The screens' figures differ ([gross], [discount], the tenders' [cash],
/// [card] and [ewallet] collected, [voided], [refunded], [refundTotal]):
/// End of day's and the Day closed card's gross sales RM 4,820.50, the
/// summary report's (g03).
Map<String, Object?> daySummaryJson({
  String businessDate = '2026-12-10',
  Map<String, Object?>? counter,
  int completed = 142,
  int cashExpected = 148745,
  int cashCounted = 148745,
  int uncounted = 0,
  int gross = 565115,
  int discount = 0,
  int cash = 211525,
  int card = 280000,
  int ewallet = 73590,
  int voided = 2,
  int refunded = 1,
  int refundTotal = 2780,
}) {
  final sales = {
    'gross': gross,
    'discount': discount,
    'net': gross - discount,
    'service_charge': 0,
    'tax': 0,
    'total': gross - discount,
  };
  const zeroSales = {
    'gross': 0,
    'discount': 0,
    'net': 0,
    'service_charge': 0,
    'tax': 0,
    'total': 0,
  };
  return {
    'business_date': businessDate,
    'counter': counter,
    'sales': sales,
    'orders': {
      'completed': completed,
      'cancelled': 0,
      'voided': voided,
      'refunded': refunded,
    },
    'payments': {
      'count': completed,
      'amount': 565115,
      'rounding': 0,
      'collected': 565115,
    },
    'tenders': [
      _tender('cash', 60, cash),
      _tender('card', 52, card),
      _tender('ewallet', 30, ewallet),
    ],
    'refunds': {
      'count': refunded,
      'amount': refundTotal,
      'rounding': 0,
      'total': refundTotal,
      'sales': zeroSales,
      'tenders': [
        {'tender': 'cash', 'count': refunded, 'refunded': refundTotal},
      ],
    },
    'drawers': const <Object?>[],
    'cash': {
      'expected': cashExpected,
      'counted': cashCounted,
      'variance': cashCounted - cashExpected,
      'uncounted': uncounted,
    },
    'flagged_orders': const <Object?>[],
  };
}

Map<String, Object?> _tender(String tender, int count, int collected) => {
  'tender': tender,
  'count': count,
  'collected': collected,
  'online': collected,
  'offline': 0,
};

/// `GET business-days/{date}/end-of-day`'s answer.
Map<String, Object?> endOfDayJson({
  String businessDate = '2026-12-10',
  List<Map<String, Object?>>? checks,
  Map<String, Object?>? summary,
  String status = 'open',
}) => {
  'business_date': businessDate,
  'status': status,
  'checks': checks ?? openChecksJson(),
  'summary': summary ?? daySummaryJson(businessDate: businessDate),
};

/// A Z-report's JSON (`ZReportResource`): g02's Z-20261210-01, closed by
/// [closedBy] with [approverId]'s approval at 10:42 pm.
Map<String, Object?> zReportJson({
  String businessDate = '2026-12-10',
  int sequence = 1,
  String? closedBy,
  String? approverId,
  String? reason,
  List<Map<String, Object?>>? checks,
  Map<String, Object?>? summary,
}) {
  final day = DateTime.parse(businessDate);
  final compact = businessDate.replaceAll('-', '');
  final number = sequence.toString().padLeft(2, '0');
  return {
    'id': '0193a5c0-0000-7000-8000-0000000002$number',
    'number': 'Z-$compact-$number',
    'sequence': sequence,
    'supplementary_of': null,
    'outlet': {'id': syncOutletId, 'name': 'Mid Valley Megamall'},
    'business_date': businessDate,
    'issued_at': Time.format(
      DateTime.utc(day.year, day.month, day.day, 22 - 8, 42),
    ),
    'closed_by': closedBy ?? aisyah.id,
    'approval': {
      'staff_id': approverId ?? faizal.id,
      'permission': 'close_business_day',
    },
    'reason': reason,
    'checks': checks ?? clearChecksJson(),
    'summary': summary ?? daySummaryJson(businessDate: businessDate),
  };
}

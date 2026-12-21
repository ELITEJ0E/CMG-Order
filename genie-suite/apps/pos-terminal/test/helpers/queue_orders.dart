import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';

import 'catalog_fixtures.dart';
import 'floor_fixtures.dart';
import 'floor_screen.dart';
import 'pump_app.dart';
import 'staff_fixtures.dart';

/// A line of a [queueOrderJson]: `quantity` of the fixture's item `code` in
/// the order's round `round` (from 1), with the names of its `options` as
/// they print.
typedef QueueLine = ({
  int round,
  String code,
  int quantity,
  List<String> options,
  String note,
  bool takeaway,
  bool voided,
});

QueueLine queueLine(
  String code, {
  int round = 1,
  int quantity = 1,
  List<String> options = const [],
  String note = '',
  bool takeaway = false,
  bool voided = false,
}) => (
  round: round,
  code: code,
  quantity: quantity,
  options: options,
  note: note,
  takeaway: takeaway,
  voided: voided,
);

String queueOrderId(int number) =>
    '0193b000-0000-7000-8000-0000000${number.toString().padLeft(5, '0')}';
String queueRoundId(int number, int round) =>
    '0193b000-0000-7000-8e0$round-0000000${number.toString().padLeft(5, '0')}';

/// Order T1-[number] with the kitchen: its [rounds], each at its status for
/// so many minutes before [now] (`testNow`), holding the [lines] that name
/// them. A paid takeaway, or with a [table] an open table's order, unless
/// [status] says otherwise.
Map<String, Object?> queueOrderJson(
  int number, {
  required List<(RoundStatus, int)> rounds,
  List<QueueLine>? lines,
  String? table,
  OrderStatus? status,
  String note = '',
  String businessDate = '2026-12-10',
  String? closedBusinessDate,
  String? trainingSessionId,
  DateTime? now,
}) {
  final at = now ?? testNow;
  final sold = status ?? (table == null ? OrderStatus.completed : null);
  final said = lines ?? [queueLine('SID-001')];
  final json = openTableOrderJson(
    id: queueOrderId(number),
    number: number,
    tableName: table ?? 'T7',
    seatedAt: at.subtract(const Duration(minutes: 60)),
    lines: [
      for (final (index, line) in said.indexed)
        tableLine(
          '0193b000-0000-7000-8f${index.toString().padLeft(2, '0')}-'
          '0000000${number.toString().padLeft(5, '0')}',
          line.code,
          quantity: line.quantity,
          note: line.note,
          takeaway: line.takeaway,
          roundId: queueRoundId(number, line.round),
          status: line.voided
              ? LineStatus.voided
              : rounds[line.round - 1].$1.isServed
              ? LineStatus.served
              : LineStatus.sent,
        ),
    ],
    rounds: [
      for (final (index, (status, minutes)) in rounds.indexed)
        {
          ...roundJson(
            queueRoundId(number, index + 1),
            at.subtract(Duration(minutes: status.isServed ? 30 : minutes)),
          ),
          'status': status.value,
          'status_at': Time.format(at.subtract(Duration(minutes: minutes))),
        },
    ],
  );
  return {
    ...json,
    'lines': [
      for (final (index, line)
          in (json['lines']! as List<Object?>)
              .cast<Map<String, Object?>>()
              .indexed)
        {
          ...line,
          'options': [
            for (final (n, name) in said[index].options.indexed)
              {
                'group_id': '0193b000-0000-7000-8a00-00000000000$n',
                'option_id': '0193b000-0000-7000-8b00-00000000000$n',
                'name': name,
                'price': 0,
                'quantity': 1,
              },
          ],
        },
    ],
    'note': note,
    // This till's, so its moves apply.
    'outlet_id': testDevice().outletId,
    'business_date': businessDate,
    'training_session_id': trainingSessionId,
    if (sold != null) 'status': sold.value,
    if (sold?.isSold ?? false)
      'closed_business_date': closedBusinessDate ?? businessDate,
    if (table == null) ...{
      'type': 'takeaway',
      'table_id': null,
      'guests': null,
      'seated_at': null,
    },
  };
}

OrderDocument queueOrder(
  int number, {
  required List<(RoundStatus, int)> rounds,
  List<QueueLine>? lines,
  String? table,
  OrderStatus? status,
  String businessDate = '2026-12-10',
  String? closedBusinessDate,
  String? trainingSessionId,
}) => OrderDocument.fromJson(
  queueOrderJson(
    number,
    rounds: rounds,
    lines: lines,
    table: table,
    status: status,
    businessDate: businessDate,
    closedBusinessDate: closedBusinessDate,
    trainingSessionId: trainingSessionId,
  ),
);

/// f03's board, as till and table orders: four cards, T1-0418 late.
List<Map<String, Object?>> f03Orders() => [
  queueOrderJson(
    419,
    rounds: [(RoundStatus.newRound, 0)],
    lines: [
      queueLine(
        'COM-001',
        options: ['Onion Rings', 'Coca-Cola'],
        note: 'No pickles',
      ),
      queueLine('DES-003', options: ['Chocolate Sauce']),
    ],
  ),
  queueOrderJson(
    420,
    rounds: [(RoundStatus.preparing, 6)],
    lines: [
      queueLine('COM-004', options: ['Soup of the Day', 'Iced Lemon Tea']),
    ],
  ),
  queueOrderJson(
    418,
    table: 'T7',
    rounds: [(RoundStatus.preparing, 12)],
    lines: [
      queueLine('DRK-002', quantity: 2, options: ['Regular', 'Less Sugar']),
      queueLine('DES-002', options: ['Vanilla Ice Cream Scoop']),
    ],
  ),
  queueOrderJson(
    417,
    rounds: [(RoundStatus.ready, 0)],
    lines: [
      queueLine('KID-002', options: ['Regular Fries', 'Hot Chocolate']),
    ],
  ),
];

/// The app on the Orders tab, which opens on the Queue, with [orders] in the
/// store; Thu 10 Dec 2026 open unless [businessDay] says otherwise.
Future<ProviderContainer> pumpQueue(
  WidgetTester tester,
  List<Map<String, Object?>> orders, {
  Catalog? catalog,
  BusinessDayState? businessDay,
  AppLanguage language = AppLanguage.en,
  ConnectionStatus? connection,
  List<Override> overrides = const [],
}) async {
  final shown = catalog ?? hungryHouseCatalog();
  final db = await floorDatabase(shown, b01: false);
  await storeServerOrders(db, orders);
  final container = await pumpPosApp(
    tester,
    catalog: shown,
    database: db,
    ordersBadge: 0,
    language: language,
    connection: connection,
    businessDay: businessDay ?? BusinessDayOpen(DateTime(2026, 12, 10)),
    overrides: overrides,
  );
  container.read(routerProvider).go(ShellTab.orders.path);
  await tester.pumpAndSettle();
  return container;
}

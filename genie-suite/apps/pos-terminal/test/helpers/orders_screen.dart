import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/domain/orders_part.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';

import 'catalog_fixtures.dart';
import 'pump_app.dart';
import 'staff_fixtures.dart';
import 'training.dart';

/// The history as a screen test scripts it: [orders] (newest first), each
/// with its detail when it has one, filtered by status and search as the
/// server does (B8), a page at a time. [failure] fails every read. The
/// reads are recorded.
class FakeOrderHistoryRepository implements OrderHistoryRepository {
  new({List<FakeHistoryOrder> orders = const [], this.failure})
    : orders = [...orders];

  final List<FakeHistoryOrder> orders;
  HistoryFailure? failure;

  final reads = <({HistoryQuery query, String? cursor, int limit})>[];
  final detailReads = <String>[];

  /// The server's tax invoices and notes of an order, by its ID, as the
  /// feed's records (`taxInvoiceJson`): its detail answers them (T17).
  final taxInvoices = <String, List<Map<String, Object?>>>{};

  @override
  Future<HistoryPage> page(
    HistoryQuery query, {
    String? cursor,
    int limit = 50,
  }) async {
    reads.add((query: query, cursor: cursor, limit: limit));
    if (failure case final failure?) throw failure;
    final search = query.search?.toLowerCase();
    final matching = [
      for (final order in orders)
        if (query.statuses.contains(order.row.status) &&
            (search == null ||
                order.row.displayNumber.toLowerCase().contains(search) ||
                order.row.items.any(
                  (item) => item.name.toLowerCase().contains(search),
                )))
          order.row,
    ];
    final from = cursor == null ? 0 : int.parse(cursor);
    final to = (from + limit).clamp(0, matching.length);
    return HistoryPage(
      rows: matching.sublist(from, to),
      nextCursor: to < matching.length ? '$to' : null,
    );
  }

  @override
  Future<HistoryDetail> detail(String id) async {
    detailReads.add(id);
    if (failure case final failure?) throw failure;
    final json = orders.firstWhere((order) => order.row.id == id).json;
    if (json == null) throw const HistoryNotFound();
    return HistoryDetail(
      json: json,
      document: orderDocumentOf(json),
      taxInvoices: [
        for (final invoice in taxInvoices[id] ?? const <Map<String, Object?>>[])
          TaxInvoiceDocument.fromJson(invoice),
      ],
    );
  }
}

/// An order of [FakeOrderHistoryRepository]: its row, and the server's
/// document of it (null: no detail).
typedef FakeHistoryOrder = ({HistoryRow row, Map<String, Object?>? json});

OrderDocument orderDocumentOf(Map<String, Object?> json) =>
    RecordDocument.fromJson(RecordType.order, json) as OrderDocument;

/// A time of the business day (Thu 10 Dec 2026) in the outlet's clock, as
/// UTC (Kuala Lumpur is 8 hours ahead).
DateTime outletTime(int hour, int minute, [int second = 0]) =>
    DateTime.utc(2026, 12, 10, hour - 8, minute, second);

/// A fixed lowercase UUIDv7 (the commands' rule) for the [n]th record of
/// a [kind]: 1 orders, 2 lines, 3 payments, 4 items, 5 refunds, 6 commands.
String fixtureId(int kind, int n) =>
    '01939f00-000$kind-7000-8000-${n.toString().padLeft(12, '0')}';

/// The ID of the order numbered [number] (418 for T1-0418).
String orderIdOf(int number) => fixtureId(1, number);

/// A line of a stored order.
typedef FakeLine = ({String name, int quantity, int unitPrice});

/// The server's document of a paid order (`GET orders/{id}`' `order`):
/// [lines], its [bill] figures, paid with [payments] (tender and amount)
/// at [closedAt]; [status] and [refunds] as given. Its IDs come from its
/// number (`fixtureId`).
Map<String, Object?> historyOrderJson({
  required String displayNumber,
  required List<FakeLine> lines,
  required ({int gross, int serviceCharge, int tax, int total}) bill,
  required List<({String tender, int amount, int rounding})> payments,
  required DateTime openedAt,
  required DateTime closedAt,
  String type = 'takeaway',
  String? tableId,
  String status = 'completed',
  List<Map<String, Object?>> refunds = const [],
}) {
  final billJson = {
    'gross': bill.gross,
    'discount': 0,
    'net': bill.gross,
    'service_charge': bill.serviceCharge,
    'tax': bill.tax,
    'total': bill.total,
  };
  final number = int.parse(displayNumber.split('-').last);
  return {
    'id': orderIdOf(number),
    'outlet_id': 'out-mvm',
    'counter_id': 'ctr-1',
    'device_id': 'dev-1',
    'type': type,
    'number': number,
    'display_number': displayNumber,
    'business_date': '2026-12-10',
    'closed_business_date': '2026-12-10',
    'status': status,
    'note': '',
    'lines': [
      for (final (i, line) in lines.indexed)
        {
          'id': fixtureId(2, number * 10 + i),
          'item_id': fixtureId(4, number * 10 + i),
          'item_code': 'ITEM-$i',
          'category_id': 'cat-1',
          'name': line.name,
          'item_price': line.unitPrice,
          'unit_price': line.unitPrice,
          'quantity': line.quantity,
          'options': <Object?>[],
          'note': '',
          'takeaway': false,
          'status': 'sent',
          'discount_id': null,
          'round_id': null,
          'void_reason': null,
        },
    ],
    'discounts': <Object?>[],
    'payments': [
      for (final (i, payment) in payments.indexed)
        {
          'id': fixtureId(3, number * 10 + i),
          'tender': payment.tender,
          'amount': payment.amount,
          'rounding': payment.rounding,
          'received': null,
          'offline': false,
          'reason': null,
          'provider': null,
          'provider_name': null,
          'approval_code': null,
          'trace_number': null,
          'reference': null,
          'staff_id': aisyah.id,
          'taken_at': closedAt.toIso8601String(),
          'business_date': '2026-12-10',
          'counter_id': 'ctr-1',
          'drawer_session_id': null,
          'part_id': null,
          'receipt_token': null,
        },
    ],
    'bill': billJson,
    'server_bill': billJson,
    'flags': <Object?>[],
    'cancel_reason': null,
    'void_reason': null,
    'receipt_token': null,
    'receipts': <Object?>[],
    'refunds': refunds,
    'split': null,
    'member': null,
    'tax_invoice': null,
    'training_session_id': null,
    'table_id': tableId,
    'guests': tableId == null ? null : 2,
    'seated_at': tableId == null ? null : openedAt.toIso8601String(),
    'rounds': <Object?>[],
    'bill_printed_at': null,
    'bill_printed_by': null,
    'merged_into': null,
    'opened_by': aisyah.id,
    'opened_at': openedAt.toIso8601String(),
    'held_at': null,
    'closed_at': closedAt.toIso8601String(),
    'closed_by': aisyah.id,
    'changed_at': closedAt.toIso8601String(),
    'revision': 4,
  };
}

/// A history row for [json] as the server lists it, with its [tableName].
HistoryRow historyRowOf(Map<String, Object?> json, {String? tableName}) {
  final order = orderDocumentOf(json);
  return HistoryRow(
    id: order.id,
    displayNumber: order.displayNumber,
    type: order.type,
    status: order.status,
    tableName: tableName,
    openedAt: order.openedAt,
    closedAt: order.closedAt,
    total: order.bill.total,
    tenders: {for (final payment in order.payments) payment.tender}.toList(),
    items: [
      for (final line in order.lines)
        HistoryItem(name: line.name, quantity: line.quantity),
    ],
  );
}

/// A row with no detail behind it.
HistoryRow plainRow(
  String number,
  DateTime openedAt,
  int total,
  List<(int, String)> items, {
  OrderStatus status = OrderStatus.completed,
}) => HistoryRow(
  id: 'order-$number',
  displayNumber: number,
  type: OrderType.takeaway,
  status: status,
  tableName: null,
  openedAt: openedAt,
  closedAt: status == OrderStatus.completed ? openedAt : null,
  total: Money.sen(total),
  tenders: const [Tender.card],
  items: [
    for (final (quantity, name) in items)
      HistoryItem(name: name, quantity: quantity),
  ],
);

/// T1-0418 (f13): dine-in at T7, 2× Café Latte 25.80 and 1× Chocolate
/// Lava Cake 18.30, service charge 4.41, SST 2.91, RM 51.42 by card at
/// 2:24 pm.
Map<String, Object?> order0418Json() => historyOrderJson(
  displayNumber: 'T1-0418',
  type: 'dine_in',
  tableId: 'table-t7',
  lines: const [
    (name: 'Café Latte', quantity: 2, unitPrice: 1290),
    (name: 'Chocolate Lava Cake', quantity: 1, unitPrice: 1830),
  ],
  bill: (gross: 4410, serviceCharge: 441, tax: 291, total: 5142),
  payments: const [(tender: 'card', amount: 5142, rounding: 0)],
  openedAt: outletTime(14, 24),
  closedAt: outletTime(14, 24, 50),
);

/// T1-0415 (f04's Refunded row): a takeaway Family Feast, RM 113.22 paid
/// by card and cash, refunded whole.
Map<String, Object?> order0415Json() {
  const parts = [
    (tender: 'cash', amount: 1322, rounding: 0),
    (tender: 'card', amount: 10000, rounding: 0),
  ];
  return historyOrderJson(
    displayNumber: 'T1-0415',
    lines: const [(name: 'Family Feast', quantity: 1, unitPrice: 10681)],
    bill: (gross: 10681, serviceCharge: 0, tax: 641, total: 11322),
    payments: [
      (tender: 'card', amount: 10000, rounding: 0),
      (tender: 'cash', amount: 1322, rounding: 0),
    ],
    openedAt: outletTime(13, 51),
    closedAt: outletTime(13, 52),
    status: 'refunded',
    refunds: [
      {
        'id': fixtureId(5, 415),
        'kind': 'sale',
        'lines': [
          {'line_id': fixtureId(2, 4150), 'quantity': 1},
        ],
        'bill': {
          'gross': 10681,
          'discount': 0,
          'net': 10681,
          'service_charge': 0,
          'tax': 641,
          'total': 11322,
        },
        'payments': [
          for (final (i, part) in parts.indexed)
            {
              'payment_id': fixtureId(3, 4150 + 1 - i),
              'tender': part.tender,
              'amount': part.amount,
              'rounding': part.rounding,
            },
        ],
        'reason': 'Customer cancelled',
        'staff_id': aisyah.id,
        'approved_by': faizal.id,
        'business_date': '2026-12-10',
        'counter_id': 'ctr-1',
        'drawer_session_id': null,
        'refunded_at': outletTime(14, 5).toIso8601String(),
        'command_id': fixtureId(6, 415),
      },
    ],
  );
}

/// T1-0412: a cash takeaway, 1× Nasi Lemak Ayam RM 18.37, paid RM 18.35
/// (cash rounding −0.02) at 1:20 pm.
Map<String, Object?> cashOrderJson() => historyOrderJson(
  displayNumber: 'T1-0412',
  lines: const [(name: 'Nasi Lemak Ayam', quantity: 1, unitPrice: 1733)],
  bill: (gross: 1733, serviceCharge: 0, tax: 104, total: 1837),
  payments: const [(tender: 'cash', amount: 1837, rounding: -2)],
  openedAt: outletTime(13, 18),
  closedAt: outletTime(13, 20),
);

/// f04's nine orders, newest first: T1-0421 and T1-0418 (with its
/// detail), then the screenshot's others with their items, totals and
/// statuses, every one the till's (T1-0416 Voided, T1-0415 Refunded with
/// its detail).
List<FakeHistoryOrder> f04Orders() => [
  (
    row: plainRow('T1-0421', outletTime(14, 31), 10727, [
      (1, 'Spicy Chicken Combo'),
      (2, 'Classic Beef Burger'),
      (1, 'Vanilla Ice Cream Sundae'),
    ]),
    json: null,
  ),
  (row: historyRowOf(order0418Json(), tableName: 'T7'), json: order0418Json()),
  (
    row: plainRow('T2-0241', outletTime(14, 20), 2618, [
      (1, 'Classic Burger Combo'),
    ]),
    json: null,
  ),
  (
    row: plainRow('T2-0240', outletTime(14, 19), 8883, [
      (3, 'Spicy Chicken Combo'),
      (1, 'Regular Fries'),
    ]),
    json: null,
  ),
  (
    row: plainRow('T1-0417', outletTime(14, 15), 4219, [
      (1, 'Pepperoni Pizza'),
      (1, 'Coca-Cola'),
    ]),
    json: null,
  ),
  (
    row: plainRow('T1-0416', outletTime(14, 2), 1473, [
      (1, 'Loaded Fries'),
    ], status: OrderStatus.voided),
    json: null,
  ),
  (
    row: plainRow('T2-0236', outletTime(13, 52), 8565, [
      (2, 'Chicken Chop Combo'),
      (2, 'Iced Lemon Tea'),
    ]),
    json: null,
  ),
  (row: historyRowOf(order0415Json()), json: order0415Json()),
  (
    row: plainRow('T1-0414', outletTime(13, 38), 5470, [
      (2, 'Spicy Chicken Combo'),
    ]),
    json: null,
  ),
];

/// Pumps the app on Orders, on its Order history part, with [repository]
/// answering, the business day [businessDay] (Thu 10 Dec 2026 open by
/// default), the Hungry House catalogue, no Orders badge (T15's); with
/// [training], in training as this till started it (T16b: the history
/// lists the practice orders).
Future<ProviderContainer> pumpOrders(
  WidgetTester tester, {
  FakeOrderHistoryRepository? repository,
  BusinessDayState? businessDay,
  bool training = false,
  AppLanguage language = AppLanguage.en,
  List<Override> overrides = const [],
}) async {
  final container = await pumpPosApp(
    tester,
    language: language,
    catalog: hungryHouseCatalog(),
    ordersBadge: 0,
    businessDay: businessDay ?? BusinessDayOpen(DateTime(2026, 12, 10)),
    overrides: [
      orderHistoryRepositoryProvider.overrideWithValue(
        repository ?? FakeOrderHistoryRepository(orders: f04Orders()),
      ),
      ...overrides,
    ],
  );
  if (training) await startTraining(tester, container);
  container.read(routerProvider).go(ShellTab.orders.path);
  container.read(shownOrdersPartProvider.notifier).show(OrdersPart.history);
  await tester.pumpAndSettle();
  return container;
}

/// The history's rows as the screen has them.
List<String> shownNumbers(ProviderContainer container) => [
  for (final row in container.read(orderHistoryProvider).rows)
    row.displayNumber,
];

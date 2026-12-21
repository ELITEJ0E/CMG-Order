import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';

import 'catalog_fixtures.dart';
import 'order_screen.dart';
import 'staff_fixtures.dart';

/// The Hungry House fixture's floor (`hungry_house_catalog.json`): Main Hall
/// T1–T12, Outdoor O1–O4, Private Room P1–P2.

/// The fixture's table [name]'s ID.
String tableIdOf(String name) =>
    _tableIds[name] ?? (throw ArgumentError.value(name, 'name', 'no table'));

/// The fixture's table [name]'s seats.
int seatsOf(String name) =>
    hungryHouseCatalog().table(tableIdOf(name))!.table.seats;

final Map<String, String> _tableIds = {
  for (final area in hungryHouseCatalog().areas)
    for (final table in area.tables) table.name: table.id,
};

/// A line of [openTableOrderJson]: `quantity` of the fixture's item `code`,
/// its `status` (a sent or served line names its `roundId`), takeaway or
/// not, its `options` by name with their quantities (null: none, or the
/// defaults when the order asks for them) and its `note`.
typedef TableLine = ({
  String id,
  String code,
  int quantity,
  LineStatus status,
  bool takeaway,
  String? roundId,
  Map<String, int>? options,
  String note,
});

/// A [TableLine], unsent and dine-in unless said.
TableLine tableLine(
  String id,
  String code, {
  int quantity = 1,
  LineStatus status = LineStatus.unsent,
  bool takeaway = false,
  String? roundId,
  Map<String, int>? options,
  String note = '',
}) => (
  id: id,
  code: code,
  quantity: quantity,
  status: status,
  takeaway: takeaway,
  roundId: roundId,
  options: options,
  note: note,
);

/// [line] as an order line of [catalog]: its item's price and name, with the
/// options it names, else the item's defaults when [defaultOptions].
OrderLine _orderLine(
  Catalog catalog,
  TableLine line, {
  required bool defaultOptions,
}) {
  final item = itemByCode(catalog, line.code);
  OrderLine sold(List<SoldOption> options) => OrderLine(
    id: line.id,
    itemId: item.id,
    itemCode: line.code,
    categoryId: item.categoryId,
    name: item.name,
    itemPrice: Money.sen(item.price),
    options: options,
    quantity: line.quantity,
    note: line.note,
    takeaway: line.takeaway,
    status: line.status,
    roundId: line.roundId,
    voidReason: line.status == LineStatus.voided ? 'Wrong item' : null,
  );

  final named = line.options;
  if (named == null) {
    return sold(
      defaultOptions
          ? ItemOptionsDraft.forNew(catalog, item).soldOptions()
          : const [],
    );
  }
  // From the line without options: a draft with nothing picked.
  var draft = ItemOptionsDraft.forLine(catalog, sold(const []))!;
  for (final MapEntry(key: name, value: count) in named.entries) {
    draft = tapOption(draft, name);
    for (var i = 1; i < count; i++) {
      draft = stepOption(draft, name);
    }
  }
  return sold(draft.soldOptions());
}

/// A kitchen round of [openTableOrderJson], sent at [sentAt].
Map<String, Object?> roundJson(String id, DateTime sentAt) => {
  'id': id,
  'sent_at': Time.format(sentAt),
  'sent_by': cashierId,
  'device_id': '0193a000-0000-7000-8000-000000000021',
  'status': 'new',
  'status_at': Time.format(sentAt),
};

/// An open dine-in order at the fixture's table [tableName], as stored:
/// [lines] (with their statuses), [rounds], the bill worked out from them
/// (`billAfter`, dine-in), [guests] (the table's seats unless given),
/// [seatedAt], and [billPrintedAt] when the bill was printed; each line with
/// its item's default options when [defaultOptions]; priced from [catalog]
/// (default the Hungry House fixture).
Map<String, Object?> openTableOrderJson({
  required String id,
  required String tableName,
  required DateTime seatedAt,
  int number = 421,
  List<TableLine> lines = const [],
  List<Map<String, Object?>> rounds = const [],
  int? guests,
  DateTime? billPrintedAt,
  bool defaultOptions = false,
  Catalog? catalog,
}) {
  catalog ??= hungryHouseCatalog();
  final orderLines = [
    for (final line in lines)
      _orderLine(catalog, line, defaultOptions: defaultOptions),
  ];
  final bill = billAfter(
    catalog,
    OrderType.dineIn,
    orderLines,
    const [],
  ).toJson();
  final at = Time.format(seatedAt);
  return {
    'id': id,
    'outlet_id': '0193a000-0000-7000-8000-000000000001',
    'counter_id': '0193a000-0000-7000-8000-000000000011',
    'device_id': '0193a000-0000-7000-8000-000000000021',
    'type': 'dine_in',
    'number': number,
    'display_number': 'T1-${number.toString().padLeft(4, '0')}',
    'business_date': '2026-12-10',
    'closed_business_date': null,
    'status': 'open',
    'note': '',
    'lines': [for (final line in orderLines) line.toJson()],
    'discounts': <Object?>[],
    'payments': <Object?>[],
    'bill': bill,
    'server_bill': bill,
    'flags': <Object?>[],
    'cancel_reason': null,
    'void_reason': null,
    'receipt_token': null,
    'receipts': <Object?>[],
    'refunds': <Object?>[],
    'split': null,
    'member': null,
    'tax_invoice': null,
    'training_session_id': null,
    'table_id': tableIdOf(tableName),
    'guests': guests ?? seatsOf(tableName),
    'seated_at': at,
    'rounds': rounds,
    'bill_printed_at': billPrintedAt == null
        ? null
        : Time.format(billPrintedAt),
    'bill_printed_by': billPrintedAt == null ? null : cashierId,
    'merged_into': null,
    'opened_by': cashierId,
    'opened_at': at,
    'held_at': null,
    'closed_at': null,
    'closed_by': null,
    'changed_at': at,
    'revision': 1,
  };
}

/// [openTableOrderJson] read as the app reads it.
OrderDocument openTableOrder({
  required String id,
  required String tableName,
  required DateTime seatedAt,
  int number = 421,
  List<TableLine> lines = const [],
  List<Map<String, Object?>> rounds = const [],
  int? guests,
  DateTime? billPrintedAt,
}) => RecordDocument.fromJson(
  RecordType.order,
  openTableOrderJson(
    id: id,
    tableName: tableName,
    seatedAt: seatedAt,
    number: number,
    lines: lines,
    rounds: rounds,
    guests: guests,
    billPrintedAt: billPrintedAt,
  ),
) as OrderDocument;

// The floor's shared fixture (slice T9c; T9d–T9h reuse it).

/// The prototype's T9 (b01): four seats, so a circle, where the catalogue
/// fixture has a 2-seat square (slice T9c call C6).
void prototypeT9(Map<String, Object?> json) {
  for (final area in (json['areas']! as List<Object?>).cast<Json>()) {
    for (final table in (area['tables']! as List<Object?>).cast<Json>()) {
      if (table['name'] == 'T9') {
        table['seats'] = 4;
        table['shape'] = 'circle';
      }
    }
  }
}

/// The Banquet Hall area's ID in [addBanquetHall].
const banquetHallId = '0193b000-0000-7000-8000-00000000b000';

/// Appends the area "Banquet Hall" (fixed IDs) with B1–B32 as the backend's
/// seed (`apps/pos/database/seeders/catalogs/banquet-hall.json`): B1–B8
/// long 6 seats on the top row, B9–B24 circles of 4 on two rows, B25–B32
/// squares of 2 on the last, 192 apart.
void addBanquetHall(Map<String, Object?> json) {
  final tables = <Json>[];
  for (var i = 0; i < 32; i++) {
    final row = i ~/ 8;
    final (seats, shape) = switch (row) {
      0 => (6, 'long'),
      3 => (2, 'square'),
      _ => (4, 'circle'),
    };
    tables.add({
      'id': '0193b000-0000-7000-8000-00000000b${_three(i + 1)}',
      'name': 'B${i + 1}',
      'seats': seats,
      'shape': shape,
      'x': 48 + 192 * (i % 8),
      'y': const [48, 264, 480, 696][row],
      'rotation': 0,
    });
  }
  (json['areas']! as List<Object?>).add({
    'id': banquetHallId,
    'name': 'Banquet Hall',
    'tables': tables,
  });
}

/// The floor's catalogue: Hungry House with the prototype's T9, and the
/// Banquet Hall when [banquet].
Catalog floorCatalog({bool banquet = false}) => hungryHouseCatalog(
  change: (json) {
    prototypeT9(json);
    if (banquet) addBanquetHall(json);
  },
);

/// [floorCatalog] with its areas and tables in [names] renamed, and T11
/// turned into a free long table stood up, so every shape is there.
Catalog renamedFloor(Map<String, String> names) => hungryHouseCatalog(
  change: (json) {
    prototypeT9(json);
    for (final area in (json['areas']! as List<Object?>).cast<Json>()) {
      area['name'] = names[area['name']] ?? area['name'];
      for (final table in (area['tables']! as List<Object?>).cast<Json>()) {
        if (table['name'] == 'T11') {
          table['shape'] = 'long';
          table['rotation'] = 90;
        }
        table['name'] = names[table['name']] ?? table['name'];
      }
    }
  },
);

/// b01's open orders (the prototype's `S.tables`, patched: T2 free, T8
/// seated, T9 four seats), at `testNow` (2:31 pm): seven tables, T6's bill
/// printed. Every line sent, each with its item's default options; served
/// rounds `collected`, the rest `preparing`. The orders are at this
/// till's outlet (`testDevice`), so it can change them.
List<OrderDocument> b01FloorOrders(Catalog catalog) => [
  for (final json in b01FloorOrderJson(catalog))
    RecordDocument.fromJson(RecordType.order, json) as OrderDocument,
];

/// [b01FloorOrders] as stored JSON.
List<Json> b01FloorOrderJson(Catalog catalog) {
  DateTime at(int hour, int minute) => DateTime(2026, 12, 10, hour, minute);
  var lineNo = 0;
  Json order({
    required int n,
    required String table,
    required int guests,
    required DateTime seated,
    required List<(DateTime, RoundStatus, List<(int, String)>)> rounds,
    DateTime? billPrintedAt,
  }) {
    final lines = <TableLine>[];
    final roundJsons = <Json>[];
    for (final (i, (sentAt, status, items)) in rounds.indexed) {
      final roundId = '0193b000-0000-7000-8000-00000004${n}0${i + 1}0';
      roundJsons.add({...roundJson(roundId, sentAt), 'status': status.value});
      for (final (quantity, code) in items) {
        lineNo++;
        lines.add(
          tableLine(
            '0193b000-0000-7000-8000-000000005${_three(lineNo)}',
            code,
            quantity: quantity,
            status: LineStatus.sent,
            roundId: roundId,
          ),
        );
      }
    }
    final json = openTableOrderJson(
      id: '0193b000-0000-7000-8000-00000000040$n',
      tableName: table,
      seatedAt: seated,
      number: 400 + n,
      lines: lines,
      rounds: roundJsons,
      guests: guests,
      billPrintedAt: billPrintedAt,
      defaultOptions: true,
      catalog: catalog,
    );
    // At this till's outlet, so its commands apply to them, though another
    // took them: this till's own numbers start from 1.
    return {...json, 'outlet_id': testDevice().outletId};
  }

  const served = RoundStatus.collected;
  const preparing = RoundStatus.preparing;
  return [
    order(
      n: 1,
      table: 'T12',
      guests: 6,
      seated: at(13, 5),
      rounds: [
        (at(13, 10), served, [(2, 'COM-001'), (2, 'COM-002')]),
        (at(13, 50), served, [(2, 'SID-001'), (3, 'DRK-003')]),
      ],
    ),
    order(
      n: 2,
      table: 'T6',
      guests: 2,
      seated: at(13, 20),
      rounds: [
        (at(13, 24), served, [(1, 'COM-001'), (1, 'COM-002')]),
      ],
      billPrintedAt: at(13, 50),
    ),
    order(
      n: 3,
      table: 'T3',
      guests: 4,
      seated: at(13, 35),
      rounds: [
        (at(13, 38), served, [(2, 'COM-002'), (1, 'COM-001'), (1, 'PAS-001')]),
        (at(14, 5), preparing, [(1, 'SID-003')]),
      ],
    ),
    order(
      n: 4,
      table: 'T8',
      guests: 2,
      seated: at(13, 58),
      rounds: [
        (at(14, 0), served, [(1, 'COM-001'), (1, 'DRK-002')]),
      ],
    ),
    order(
      n: 5,
      table: 'T4',
      guests: 3,
      seated: at(14, 2),
      rounds: [
        (at(14, 2), served, [(2, 'COM-002')]),
        (at(14, 10), served, [(1, 'KID-002')]),
        (at(14, 24), preparing, [(2, 'DRK-003')]),
      ],
    ),
    order(
      n: 6,
      table: 'T7',
      guests: 2,
      seated: at(14, 10),
      rounds: [
        (at(14, 12), served, [(2, 'DRK-002')]),
        (at(14, 22), preparing, [(1, 'DES-002')]),
      ],
    ),
    order(
      n: 7,
      table: 'T9',
      guests: 1,
      seated: at(14, 24),
      rounds: [
        (at(14, 24), preparing, [(1, 'COM-001')]),
      ],
    ),
  ];
}

/// Stores [b01FloorOrders] in [db] as the server's, nothing pending. The
/// store needs its device and [catalog] first (`seedStore`).
Future<void> seedB01Floor(AppDatabase db, Catalog catalog) =>
    storeServerOrders(db, b01FloorOrderJson(catalog));

/// Stores [orders] (order JSON) in [db] as the server's, nothing pending: a
/// new one, or a later revision of one stored. The store needs its device
/// and catalogue first (`seedStore`).
Future<void> storeServerOrders(AppDatabase db, Iterable<Json> orders) async {
  final context = await loadReducerContext(db);
  if (context == null) {
    throw StateError('storeServerOrders needs the device and catalogue');
  }
  final records = RecordStore(db, OutboxStore(db));
  for (final json in orders) {
    await records.applyServer(
      RecordType.order,
      json['id']! as String,
      json,
      context,
    );
  }
}

// The table's ticket (slice T9d; T9e reuses it).

/// The order on T3 ([t3OrderJson]).
const t3OrderId = '0193b000-0000-7000-8000-000000000403';

/// The [n]th line of T3's order: 1–4 are the sent ones; new ones start at 11.
String t3LineId(int n) => '0193b000-0000-7000-8000-000000006${_three(n)}';

/// The combos' options in the prototype's tickets.
const _friesAndTea = {'Regular Fries': 1, 'Iced Lemon Tea': 1};
const _friesAndCoke = {'Regular Fries': 1, 'Coca-Cola': 1};

/// The prototype's T3 (`SEED30.T3`): Main Hall, 4 guests, seated 1:35 pm.
/// Round 1, sent 1:38 pm and served: 2 Spicy Chicken Combo, a Classic Burger
/// Combo, a Creamy Carbonara; round 2, sent 2:05 pm: Cheesy Potato Wedges
/// (to go when [wedgesTakeaway], as the Burger Combo is when
/// [burgerTakeaway]); 112.80 in all. Then [unsent]. With [sent] false, only
/// [unsent].
Json t3OrderJson(
  Catalog catalog, {
  List<TableLine> unsent = const [],
  bool wedgesTakeaway = false,
  bool burgerTakeaway = false,
  bool sent = true,
  int number = 403,
  String note = '',
}) {
  const round1 = '0193b000-0000-7000-8000-000000040310';
  const round2 = '0193b000-0000-7000-8000-000000040320';
  final order = openTableOrderJson(
    id: t3OrderId,
    tableName: 'T3',
    seatedAt: DateTime(2026, 12, 10, 13, 35),
    number: number,
    guests: 4,
    catalog: catalog,
    rounds: [
      if (sent) ...[
        {
          ...roundJson(round1, DateTime(2026, 12, 10, 13, 38)),
          'status': RoundStatus.ready.value,
        },
        roundJson(round2, DateTime(2026, 12, 10, 14, 5)),
      ],
    ],
    lines: [
      if (sent) ...[
        tableLine(
          t3LineId(1),
          'COM-002',
          quantity: 2,
          status: LineStatus.served,
          roundId: round1,
          options: _friesAndTea,
        ),
        tableLine(
          t3LineId(2),
          'COM-001',
          status: LineStatus.served,
          roundId: round1,
          takeaway: burgerTakeaway,
          options: _friesAndCoke,
        ),
        tableLine(
          t3LineId(3),
          'PAS-001',
          status: LineStatus.served,
          roundId: round1,
        ),
        tableLine(
          t3LineId(4),
          'SID-003',
          status: LineStatus.sent,
          roundId: round2,
          takeaway: wedgesTakeaway,
        ),
      ],
      ...unsent,
    ],
  );
  // This till's own, so its commands apply to it.
  return {...order, 'note': note, ..._ownIds()};
}

/// The outlet, counter and device of `testDevice`.
Json _ownIds() {
  final device = testDevice();
  return {
    'outlet_id': device.outletId,
    'counter_id': device.counterId,
    'device_id': device.id,
  };
}

/// [order] with a RM 10.00 card payment on it, as stored.
Json withCardPayment(Json order) => {
  ...order,
  'payments': [
    {
      'id': '0193b000-0000-7000-8000-000000007001',
      'tender': 'card',
      'amount': 1000,
      'rounding': 0,
      'received': null,
      'offline': false,
      'reason': null,
      'provider': 'visa',
      'provider_name': 'Visa',
      'approval_code': 'A1',
      'trace_number': null,
      'reference': null,
      'staff_id': cashierId,
      'taken_at': order['opened_at'],
      'business_date': '2026-12-10',
      'counter_id': order['counter_id'],
      'drawer_session_id': null,
      'part_id': null,
      'receipt_token': null,
    },
  ],
};

/// An open order on every table of the fixture's floor.
List<Json> everyTableSeated(Catalog catalog) => [
  for (final (i, name) in _tableIds.keys.indexed)
    openTableOrderJson(
      id: '0193b000-0000-7000-8000-000000000${_three(500 + i)}',
      tableName: name,
      seatedAt: DateTime(2026, 12, 10, 13, 35),
      number: 300 + i,
      lines: [tableLine('seated-$name', 'SID-003')],
      catalog: catalog,
    ),
];

String _three(int n) => n.toString().padLeft(3, '0');

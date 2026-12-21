// A table's ticket, drawn at the prototype's 1280×800 to compare with its
// screens: `b02`, `b30`, `b32`, `b33`, `b34`, and Pick a table, `b29`;
// `t9d_*` are ours. Thu 10 Dec 2026, 2:31 pm; T3 as the prototype seeds it
// (`t3OrderJson`). The menu shows its photos, as the prototype does.
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/ui/item_options_sheet.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';

import '../helpers/catalog_fixtures.dart';
import '../helpers/floor_fixtures.dart';
import '../helpers/floor_screen.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';

/// A Spicy Chicken Combo as the prototype's ticket words it.
const _combo = {'Regular Fries': 1, 'Iced Lemon Tea': 1};

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Finder _inTicket(String text) =>
    find.descendant(of: find.byType(TicketPanel), matching: find.text(text));

/// The seated T3 with [unsent] new lines, its ticket open.
Future<void> _t3(
  WidgetTester tester, {
  List<TableLine> unsent = const [],
  bool wedgesTakeaway = false,
}) async {
  final catalog = floorCatalog();
  await pumpTable(
    tester,
    'T3',
    catalog: catalog,
    photos: true,
    orders: [
      t3OrderJson(catalog, unsent: unsent, wedgesTakeaway: wedgesTakeaway),
    ],
  );
}

/// b32: T3's unsent combo open in the item sheet. The combo is the sheet's
/// own, with its spice level.
Future<void> _comboSheet(WidgetTester tester) async {
  await _t3(
    tester,
    unsent: [
      tableLine(t3LineId(11), 'COM-002', options: {..._combo, 'Mild': 1}),
    ],
  );
  await _tap(tester, _inTicket('Spicy Chicken Combo').first);
}

/// The Takeaway tab with a Classic Burger Combo and a Café Latte, over
/// [orders]' seated tables, at Pick a table.
Future<void> _pickTable(
  WidgetTester tester,
  List<Map<String, Object?>> orders,
) async {
  final catalog = floorCatalog();
  final container = await pumpFloorOrders(
    tester,
    orders,
    catalog: catalog,
    photos: true,
  );
  await openTakeaway(tester);
  await settleTicket(tester, container);
  for (final code in ['COM-001', 'DRK-002']) {
    final item = itemByCode(catalog, code);
    await onTicket(
      tester,
      container,
      (t) => t.addLine(item, ItemOptionsDraft.forNew(catalog, item)),
    );
  }
  await _tap(tester, _inTicket('Takeaway'));
  await _tap(tester, find.text('Dine-in').last);
}

void main() {
  golden('b02 a table with orders', (tester) async {
    await _t3(tester, unsent: [tableLine(t3LineId(11), 'DES-001')]);
    await matchesApp('b02_table_ticket');
  });

  golden('b30 new items with their controls', (tester) async {
    await _t3(
      tester,
      unsent: [
        tableLine(t3LineId(11), 'COM-002', options: _combo),
        tableLine(t3LineId(12), 'BUR-001', quantity: 2, takeaway: true),
        tableLine(
          t3LineId(13),
          'COM-002',
          options: {..._combo, 'Truffle Mayo': 2},
          note: 'Sauce on the side, extra napkins',
        ),
        tableLine(t3LineId(14), 'BUR-001', options: {'Add Cheese Slice': 1}),
      ],
    );
    await matchesApp('b30_table_new_items');
  });

  golden('b32 item options with the serving option', (tester) async {
    await _comboSheet(tester);
    await matchesApp('b32_item_options_table');
  });

  golden('t9d item options, to go', (tester) async {
    await _comboSheet(tester);
    await _tap(
      tester,
      find.descendant(
        of: find.byType(ItemOptionsSheet),
        matching: find.text('Takeaway'),
      ),
    );
    await matchesApp('t9d_item_options_takeaway');
  });

  golden('b33 the dining option menu', (tester) async {
    await _t3(tester);
    await _tap(tester, _inTicket('Dine-in'));
    await matchesApp('b33_dining_option_table');
  });

  golden('b34 one item to takeaway', (tester) async {
    await _t3(
      tester,
      unsent: [tableLine(t3LineId(11), 'DES-002', takeaway: true)],
    );
    await _tap(tester, _inTicket('+10% SC & SST'));
    await matchesApp('b34_table_one_takeaway');
  });

  golden('t9d a sent item to takeaway', (tester) async {
    await _t3(tester, wedgesTakeaway: true);
    await _tap(tester, _inTicket('+10% SC & SST'));
    await matchesApp('t9d_sent_takeaway');
  });

  golden('t9d a free table', (tester) async {
    await pumpTable(tester, 'T5', photos: true);
    await matchesApp('t9d_table_empty');
  });

  golden('b29 pick a table', (tester) async {
    await _pickTable(tester, b01FloorOrderJson(floorCatalog()));
    await matchesApp('b29_pick_table');
  });

  golden('t9d pick a table: none free', (tester) async {
    await _pickTable(tester, everyTableSeated(floorCatalog()));
    await matchesApp('t9d_pick_no_free');
  });
}

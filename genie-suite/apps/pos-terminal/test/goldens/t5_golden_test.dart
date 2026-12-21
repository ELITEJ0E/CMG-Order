// The Order screen drawn at the prototype's 1280×800, to compare with its
// screens: `c01`–`c12`, `e13` and `j01`; `t5_*` are ours. The clock is
// testNow (2:31 pm), so breakfast is out. The menu shows its photos, as the
// prototype does (T8p).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/order/domain/held_orders.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/ui/category_rail.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';

import '../helpers/catalog_fixtures.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';

/// Taps [category] on the rail.
Future<void> _category(WidgetTester tester, String category) async {
  await tester.tap(
    find.descendant(
      of: find.byType(CategoryRail),
      matching: find.text(category),
    ),
  );
  await tester.pumpAndSettle();
}

/// Taps the tile of the item with [code].
Future<void> _tile(WidgetTester tester, Catalog catalog, String code) async {
  await tester.tap(
    find.byKey(ValueKey('tile-${itemByCode(catalog, code).id}')),
  );
  await tester.pumpAndSettle();
}

Future<void> _orderMenu(WidgetTester tester) async {
  await tester.tap(find.bySemanticsLabel('More actions'));
  await tester.pumpAndSettle();
}

/// c02's ticket, on Combo Meals.
Future<(ProviderContainer, Catalog)> _demo(
  WidgetTester tester, {
  int lastOrderNumber = 420,
  NavLayout layout = NavLayout.topBar,
  int ordersBadge = 3,
}) async {
  final catalog = hungryHouseCatalog();
  final container = await pumpOrderScreen(
    tester,
    photos: true,
    catalog: catalog,
    lastOrderNumber: lastOrderNumber,
    layout: layout,
    ordersBadge: ordersBadge,
  );
  await fillDemoTicket(tester, container, catalog);
  return (container, catalog);
}

void main() {
  golden('c01 order, empty', (tester) async {
    await pumpOrderScreen(tester, photos: true);
    await matchesApp('c01_order_empty');
  });

  golden('c02 order with items', (tester) async {
    await _demo(tester);
    await matchesApp('c02_order_with_items');
  });

  golden('c03 item options, combo', (tester) async {
    final (_, catalog) = await _demo(tester);
    await _tile(tester, catalog, 'COM-002');
    await matchesApp('c03_item_options_combo');
  });

  golden('c04 item options, drink', (tester) async {
    final catalog = hungryHouseCatalog();
    await pumpOrderScreen(tester, photos: true, catalog: catalog);
    await _category(tester, 'Coffee & Hot');
    await _tile(tester, catalog, 'DRK-002');
    await matchesApp('c04_item_options_drink');
  });

  golden('c05 item options, a required choice missing', (tester) async {
    // A steak with no default doneness: the cashier must pick one.
    final catalog = hungryHouseCatalog(
      change: (json) {
        final links =
            itemJsonByCode(json, 'STK-002')['modifier_groups']!
                as List<Object?>;
        (links.first! as Map<String, Object?>)['defaults'] = <Object?>[];
      },
    );
    await pumpOrderScreen(tester, photos: true, catalog: catalog);
    await _category(tester, 'Grill & Salads');
    await _tile(tester, catalog, 'STK-002');
    await matchesApp('c05_item_options_required_missing');
  });

  golden('c06 item options, pizza', (tester) async {
    final catalog = hungryHouseCatalog();
    await pumpOrderScreen(tester, photos: true, catalog: catalog);
    await _category(tester, 'Pizza & Pasta');
    await _tile(tester, catalog, 'PIT-001');
    await matchesApp('c06_item_options_pizza');
  });

  golden('c07 item added, with Undo', (tester) async {
    final (_, catalog) = await _demo(tester);
    await _tile(tester, catalog, 'COM-002');
    await tester.tap(find.textContaining('Add to order'));
    // The toast's entrance, not its stay.
    await tester.pump();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
    await matchesApp('c07_item_added_undo');
    await tester.pumpAndSettle(const Duration(seconds: 10));
  });

  golden('c08 search, no results', (tester) async {
    await pumpOrderScreen(tester, photos: true);
    await tester.enterText(find.byType(EditableText), 'sushi');
    await tester.pumpAndSettle();
    await matchesApp('c08_search_no_results');
  });

  // R's state is the plain menu on Breakfast: nothing sold out, every
  // breakfast item outside its hours.
  golden('c09 sold out and breakfast items', (tester) async {
    await pumpOrderScreen(tester, photos: true);
    await _category(tester, 'Breakfast');
    await matchesApp('c09_sold_out_and_breakfast');
  });

  golden('c10 held orders', (tester) async {
    // Held with the button, so its toast shows as in the prototype.
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(
      tester,
      photos: true,
      catalog: catalog,
      lastOrderNumber: 419,
    );
    for (final code in ['COM-001', 'DRK-002']) {
      final item = itemByCode(catalog, code);
      await onTicket(
        tester,
        container,
        (t) => t.addLine(item, ItemOptionsDraft.forNew(catalog, item)),
      );
    }
    await tester.tap(find.text('Hold'));
    await pumpUntil(
      tester,
      () => container.read(heldTakeawayOrdersProvider).length == 1,
    );
    await settleTicket(tester, container);
    await onTicket(
      tester,
      container,
      (t) => t.quickAdd(itemByCode(catalog, 'BUR-001')),
    );
    await _orderMenu(tester);
    await tester.tap(find.text('Held orders (1)'));
    await tester.pumpAndSettle();
    await matchesApp('c10_held_orders');
  });

  // R's state: c02's ticket and no held order (the prototype adds "Held
  // orders" only while one is held), the Orders badge at 2.
  golden('c11 order menu', (tester) async {
    await _demo(tester, ordersBadge: 2);
    await _orderMenu(tester);
    await matchesApp('c11_order_menu');
  });

  golden('c12 dining option', (tester) async {
    await _demo(tester, ordersBadge: 2);
    await tester.tap(
      find.descendant(
        of: find.byType(TicketPanel),
        matching: find.text('Takeaway'),
      ),
    );
    await tester.pumpAndSettle();
    await matchesApp('c12_dining_option');
  });

  golden('e13 cancel order', (tester) async {
    await _demo(tester);
    await _orderMenu(tester);
    await tester.tap(find.text('Cancel order'));
    await tester.pumpAndSettle();
    await matchesApp('e13_cancel_order');
  });

  golden('j01 side rail, order', (tester) async {
    await _demo(tester, layout: NavLayout.sideRail);
    await matchesApp('j01_side_rail_order');
  });

  golden('t5 item edit', (tester) async {
    await _demo(tester);
    await tester.tap(
      find.descendant(
        of: find.byType(TicketPanel),
        matching: find.text('Spicy Chicken Combo'),
      ),
    );
    await tester.pumpAndSettle();
    await matchesApp('t5_item_edit');
  });

  golden('t5 order note', (tester) async {
    await _demo(tester);
    await tester.tap(find.text('Add order note'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byType(EditableText).last,
      'Pack sauces separately',
    );
    await tester.pumpAndSettle();
    await matchesApp('t5_order_note');
  });

  golden('t5 clear new items', (tester) async {
    await _demo(tester);
    await _orderMenu(tester);
    await tester.tap(find.text('Clear new items'));
    await tester.pumpAndSettle();
    await matchesApp('t5_clear_new_items');
  });

  golden('t5 no menu', (tester) async {
    await pumpOrderScreen(tester, photos: true, withCatalog: false);
    await matchesApp('t5_no_menu');
  });
}

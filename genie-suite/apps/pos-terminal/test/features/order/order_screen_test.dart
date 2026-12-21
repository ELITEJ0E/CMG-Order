// The Order screen (takeaway) as the cashier uses it: the menu, the item
// sheet, the ticket and its dialogs, on Hungry House's catalogue at
// testNow (2:31 pm, so breakfast is out).
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_menu.dart';
import 'package:pos_terminal/features/availability/ui/availability_dialog.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/order/domain/held_orders.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/category_rail.dart';
import 'package:pos_terminal/features/order/ui/item_options_sheet.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/tables/ui/pick_table_dialog.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/order_screen.dart';

const _takeaway = TakeawayTicket();

Ticket _draft(ProviderContainer container) =>
    container.read(ticketControllerProvider(_takeaway));

PosButton _button(WidgetTester tester, String label) =>
    tester.widget<PosButton>(find.widgetWithText(PosButton, label).last);

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Future<void> _tile(WidgetTester tester, Catalog catalog, String code) =>
    _tap(tester, find.byKey(ValueKey('tile-${itemByCode(catalog, code).id}')));

Future<void> _category(WidgetTester tester, String name) => _tap(
  tester,
  find.descendant(of: find.byType(CategoryRail), matching: find.text(name)),
);

Future<void> _orderMenu(WidgetTester tester) =>
    _tap(tester, find.bySemanticsLabel('More actions'));

void main() {
  testWidgets('a tile with nothing to choose adds at once, with Undo', (
    tester,
  ) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await _category(tester, 'Desserts');
    await _tile(tester, catalog, 'DES-003');
    await pumpUntil(tester, () => _draft(container).lines.isNotEmpty);

    expect(_draft(container).lines.single.name, 'Vanilla Ice Cream Sundae');
    expect(find.text('Vanilla Ice Cream Sundae added (RM 11.80)'), findsOne);

    await tester.tap(find.text('Undo'));
    await pumpUntil(tester, () => _draft(container).lines.isEmpty);
    expect(_draft(container).lines, isEmpty);
  });

  testWidgets('a combo opens the sheet; Add waits for its required groups', (
    tester,
  ) async {
    // The steak's doneness has no default, so it needs a pick.
    final catalog = hungryHouseCatalog(
      change: (json) {
        final links =
            itemJsonByCode(json, 'STK-002')['modifier_groups']!
                as List<Object?>;
        (links.first! as Map<String, Object?>)['defaults'] = <Object?>[];
      },
    );
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await _category(tester, 'Grill & Salads');
    await _tile(tester, catalog, 'STK-002');

    expect(find.byType(ItemOptionsSheet), findsOne);
    expect(find.text('Choose 1 doneness'), findsOne);
    expect(_button(tester, 'Add to order, RM 53.90').onPressed, isNull);

    await _tap(tester, find.text('Medium Rare'));
    expect(_button(tester, 'Add to order, RM 53.90').onPressed, isNotNull);

    await _tap(tester, find.text('Truffle Mayo'));
    expect(find.text('Add to order, RM 56.80'), findsOne);
    await tester.tap(find.text('Add to order, RM 56.80'));
    await pumpUntil(tester, () => _draft(container).lines.isNotEmpty);

    expect(find.byType(ItemOptionsSheet), findsNothing);
    expect(find.text('Black Pepper Beef Steak added (RM 56.80)'), findsOne);
    final line = _draft(container).lines.single;
    expect(line.options.map((o) => o.name), ['Medium Rare', 'Truffle Mayo']);
  });

  testWidgets('a combo with defaults commits as it opens', (tester) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await _tile(tester, catalog, 'COM-002');
    expect(find.text('Add to order, RM 25.80'), findsOne);
    await tester.tap(find.text('Add to order, RM 25.80'));
    await pumpUntil(tester, () => _draft(container).lines.isNotEmpty);
    expect(_draft(container).lines.single.name, 'Spicy Chicken Combo');
  });

  testWidgets('a sold-out tile names an item to try instead', (tester) async {
    final catalog = hungryHouseCatalog(
      change: (json) => soldOutAtPos(json, 'BUR-002'),
    );
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await _category(tester, 'Burgers');
    expect(find.text('Sold out'), findsOne);
    await _tile(tester, catalog, 'BUR-002');

    expect(
      find.text(
        'Smoky BBQ Beef Burger is sold out. Try Classic Beef Burger '
        'instead.',
      ),
      findsOne,
    );
    expect(_draft(container).lines, isEmpty);
  });

  testWidgets('sold out with nothing else to sell, and outside its daypart', (
    tester,
  ) async {
    final catalog = hungryHouseCatalog(
      change: (json) => soldOutAtPos(json, 'BRK-003'),
    );
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await _category(tester, 'Breakfast');

    await _tile(tester, catalog, 'BRK-003');
    expect(find.text('Chicken Sausage Muffin is sold out.'), findsOne);

    await _tile(tester, catalog, 'BRK-001');
    expect(
      find.text('Big Breakfast Set is served during Breakfast (7–11 am)'),
      findsOne,
    );
    expect(_draft(container).lines, isEmpty);
  });

  testWidgets('search finds items across categories, then clears', (
    tester,
  ) async {
    await pumpOrderScreen(tester);
    await tester.enterText(find.byType(EditableText).first, 'fries');
    await tester.pumpAndSettle();

    expect(find.text('Search results'), findsOne);
    expect(find.text('Large Fries'), findsOne);
    expect(find.textContaining(' found'), findsOne);

    await tester.enterText(find.byType(EditableText).first, 'sushi');
    await tester.pumpAndSettle();
    expect(find.text('0 found'), findsOne);
    expect(find.text('No items match “sushi”'), findsOne);

    await _tap(tester, find.text('Clear search'));
    expect(find.text('Search results'), findsNothing);
    expect(find.text('Combo Meals'), findsWidgets);
  });

  testWidgets('the pencil beside Search opens Item availability', (
    tester,
  ) async {
    await pumpOrderScreen(tester);
    await _tap(tester, find.bySemanticsLabel('Item availability'));
    expect(find.byType(AvailabilityDialog), findsOne);
  });

  testWidgets('the empty ticket: Hold and Pay off, Pay without a total', (
    tester,
  ) async {
    await pumpOrderScreen(tester);
    expect(find.text('Order T1-0421'), findsOne);
    expect(find.text('Ticket is empty'), findsOne);
    expect(_button(tester, 'Hold').onPressed, isNull);
    expect(_button(tester, 'Pay').onPressed, isNull);
    // Nothing to clear, cancel or resume.
    expect(find.bySemanticsLabel('More actions'), findsNothing);
  });

  testWidgets('Pay on a ticket with lines opens Checkout for its order', (
    tester,
  ) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await fillDemoTicket(tester, container, catalog);
    await _tap(tester, find.text('Pay RM 107.27'));
    final orderId = (_draft(container) as OrderTicket).order.id;
    expect(
      tester.widget<CheckoutPage>(find.byType(CheckoutPage)).orderId,
      orderId,
    );
    expect(find.text('Confirm cash payment'), findsOne);
  });

  testWidgets('the stepper and the trash change a line, with Undo', (
    tester,
  ) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await onTicket(
      tester,
      container,
      (t) => t.quickAdd(itemByCode(catalog, 'BUR-001')),
    );
    await tester.tap(find.bySemanticsLabel('One more Classic Beef Burger'));
    await pumpUntil(tester, () => _draft(container).lines.single.quantity == 2);
    expect(find.text('34.40'), findsOne);

    await tester.tap(find.bySemanticsLabel('Remove Classic Beef Burger'));
    await pumpUntil(tester, () => _draft(container).lines.isEmpty);
    expect(find.text('Classic Beef Burger removed'), findsOne);

    await tester.tap(find.text('Undo'));
    await pumpUntil(tester, () => _draft(container).lines.isNotEmpty);
    expect(_draft(container).lines.single.quantity, 2);
  });

  testWidgets('tapping a line edits it in the sheet', (tester) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await fillDemoTicket(tester, container, catalog);
    await _tap(
      tester,
      find.descendant(
        of: find.byType(TicketPanel),
        matching: find.text('Classic Beef Burger'),
      ),
    );
    expect(find.textContaining('Update item'), findsOne);
    await tester.tap(find.textContaining('Update item'));
    await pumpUntil(tester, () => find.text('Item updated').hasFound);
    expect(find.text('Item updated'), findsOne);
  });

  testWidgets('the ⋯ menu offers what the ticket allows', (tester) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(
      tester,
      catalog: catalog,
      lastOrderNumber: 419,
    );
    await onTicket(
      tester,
      container,
      (t) => t.quickAdd(itemByCode(catalog, 'BUR-001')),
    );
    await _orderMenu(tester);
    expect(find.text('Held orders (0)'), findsNothing);
    expect(find.text('Clear new items'), findsOne);
    expect(find.text('Cancel order'), findsOne);
    await tester.tapAt(const Offset(400, 600));
    await tester.pumpAndSettle();

    // Held, the ticket starts over empty, and the menu offers only the
    // held order.
    await tester.tap(find.text('Hold'));
    await pumpUntil(
      tester,
      () => container.read(heldTakeawayOrdersProvider).length == 1,
    );
    await settleTicket(tester, container);
    expect(
      find.text('Order T1-0420 held. Find it under Held orders on the ⋯ menu'),
      findsOne,
    );
    expect(find.text('Order T1-0421'), findsOne);
    await _orderMenu(tester);
    expect(find.text('Held orders (1)'), findsOne);
    expect(find.text('Clear new items'), findsNothing);
    expect(find.text('Cancel order'), findsNothing);
  });

  testWidgets('a held order comes back from the Held orders dialog', (
    tester,
  ) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(
      tester,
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
    await onTicket(tester, container, (t) => t.hold());
    await settleTicket(tester, container);
    await _orderMenu(tester);
    await _tap(tester, find.text('Held orders (1)'));

    expect(find.text('Held orders'), findsOne);
    expect(find.text('Order T1-0420, 2 items, RM 39.86'), findsOne);
    expect(find.text('Held 2:31 pm'), findsOne);

    await tester.tap(find.text('Order T1-0420, 2 items, RM 39.86'));
    await pumpUntil(tester, () => _draft(container).displayNumber == 'T1-0420');
    expect(find.text('Order T1-0420 back on the ticket'), findsOne);
    expect(find.text('Order T1-0420'), findsOne);
    expect(container.read(heldTakeawayOrdersProvider), isEmpty);
  });

  testWidgets('cancel needs a reason, and no PIN', (tester) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await fillDemoTicket(tester, container, catalog);
    await _orderMenu(tester);
    await _tap(tester, find.text('Cancel order'));

    expect(find.text('Cancel this order?'), findsOne);
    expect(find.text('Required'), findsOne);
    expect(_button(tester, 'Cancel order').onPressed, isNull);

    await _tap(tester, find.text('Customer changed mind'));
    expect(find.text('Required'), findsNothing);
    expect(_button(tester, 'Cancel order').onPressed, isNotNull);

    await tester.tap(find.widgetWithText(PosButton, 'Cancel order'));
    await pumpUntil(
      tester,
      () => find.text('Order cancelled and saved to history').hasFound,
    );
    await settleTicket(tester, container);
    expect(find.text('Order cancelled and saved to history'), findsOne);
    expect(find.text('Order T1-0422'), findsOne);
    expect(find.text('Ticket is empty'), findsOne);
  });

  testWidgets('clear new items empties the ticket', (tester) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await fillDemoTicket(tester, container, catalog);
    await _orderMenu(tester);
    await _tap(tester, find.text('Clear new items'));
    expect(find.text('Clear 5 new items?'), findsOne);

    await tester.tap(find.widgetWithText(PosButton, 'Clear'));
    await pumpUntil(tester, () => _draft(container).lines.isEmpty);
    expect(find.text('Ticket is empty'), findsOne);
  });

  testWidgets('the order note saves, then removes', (tester) async {
    final catalog = hungryHouseCatalog();
    final container = await pumpOrderScreen(tester, catalog: catalog);
    await onTicket(
      tester,
      container,
      (t) => t.quickAdd(itemByCode(catalog, 'BUR-001')),
    );
    await _tap(tester, find.text('Add order note'));
    expect(find.text('Remove note'), findsNothing);
    await tester.enterText(find.byType(EditableText).last, 'No onions');
    await tester.tap(find.text('Save note'));
    await pumpUntil(tester, () => _draft(container).note == 'No onions');
    expect(find.text('Order note saved'), findsOne);
    expect(find.text('No onions'), findsOne);

    await _tap(tester, find.text('No onions'));
    await tester.tap(find.text('Remove note'));
    await pumpUntil(tester, () => _draft(container).note.isEmpty);
    expect(find.text('Order note removed'), findsOne);
    expect(find.text('Add order note'), findsOne);
  });

  group('Dine-in asks for a table', () {
    final catalog = floorCatalog();

    Future<void> dineIn(WidgetTester tester) async {
      await _tap(
        tester,
        find.descendant(
          of: find.byType(TicketPanel),
          matching: find.text('Takeaway'),
        ),
      );
      expect(find.text('Dining option'), findsOne);
      await tester.tap(find.text('Dine-in').last, warnIfMissed: false);
      await tester.pumpAndSettle();
    }

    Finder inDialog(String text) => find.descendant(
      of: find.byType(PickTableDialog),
      matching: find.text(text),
    );

    String location(ProviderContainer container) =>
        container.read(routerProvider).state.uri.path;

    /// The Takeaway tab over [orders] (default b01's seven seated tables).
    Future<ProviderContainer> pump(
      WidgetTester tester, {
      List<Map<String, Object?>>? orders,
    }) async {
      final container = await pumpFloorOrders(
        tester,
        orders ?? b01FloorOrderJson(catalog),
        catalog: catalog,
      );
      await openTakeaway(tester);
      await settleTicket(tester, container);
      return container;
    }

    Future<void> addSundae(WidgetTester tester, ProviderContainer container) =>
        onTicket(
          tester,
          container,
          (ticket) => ticket.quickAdd(itemByCode(catalog, 'DES-003')),
        );

    testWidgets('the free tables by area; a pick takes the order there', (
      tester,
    ) async {
      final container = await pump(tester);
      await addSundae(tester, container);
      final order = (_draft(container) as OrderTicket).order;

      await dineIn(tester);
      expect(
        inDialog('The 1 item on this ticket goes to the table you pick.'),
        findsOne,
      );
      for (final text in ['Main Hall', 'Outdoor', 'Private Room', 'T5', 'P2']) {
        expect(inDialog(text), findsOne);
      }
      for (final seated in ['T3', 'T4', 'T12']) {
        expect(inDialog(seated), findsNothing);
      }

      await _tap(tester, inDialog('T5'));
      await pumpUntil(
        tester,
        () => location(container) == '/tables/table/${tableIdOf('T5')}',
      );
      final seated = container.read(
        ticketControllerProvider(TableTicket(tableIdOf('T5'))),
      ) as OrderTicket;
      expect(seated.order.id, order.id);
      expect(seated.order.number, order.number);
      expect(seated.order.type, OrderType.dineIn);
      expect(find.text('Table T5'), findsOne);
      expect(find.text('Vanilla Ice Cream Sundae'), findsWidgets);

      // The takeaway ticket moves on to the next number.
      await openTakeaway(tester);
      await settleTicket(tester, container);
      final next = _draft(container);
      expect(next.isEmpty, isTrue);
      expect(next.displayNumber, isNot(order.displayNumber));
    });

    testWidgets('an empty ticket opens the table and records nothing', (
      tester,
    ) async {
      final container = await pump(tester);
      await dineIn(tester);
      expect(inDialog('Free tables'), findsOne);
      await _tap(tester, inDialog('T5'));
      expect(location(container), '/tables/table/${tableIdOf('T5')}');
      expect(find.text('Ticket is empty'), findsOne);
      final pending = await pumpUntilDone(
        tester,
        container.read(outboxStoreProvider).pending(),
      );
      expect(pending, isEmpty);
    });

    testWidgets('Cancel leaves the ticket as it is', (tester) async {
      final container = await pump(tester);
      await addSundae(tester, container);
      await dineIn(tester);
      await _tap(tester, inDialog('Cancel'));
      expect(find.byType(PickTableDialog), findsNothing);
      expect(location(container), '/takeaway');
      expect(_draft(container).lines, hasLength(1));
    });

    testWidgets('no free table: the dialog says so', (tester) async {
      await pump(tester, orders: everyTableSeated(catalog));
      await dineIn(tester);
      expect(inDialog('No free tables'), findsOne);
    });

    testWidgets('a payment on the order turns Dine-in off', (tester) async {
      final taken = {
        ...withCardPayment(
          t3OrderJson(
            catalog,
            sent: false,
            unsent: [tableLine(t3LineId(11), 'COM-002')],
          ),
        ),
        'type': 'takeaway',
        'table_id': null,
        'guests': null,
        'seated_at': null,
      };
      final container = await pump(tester, orders: [taken]);
      await pumpUntil(tester, () => _draft(container).holdsPayment);
      expect(_draft(container).holdsPayment, isTrue);
      await dineIn(tester);
      expect(find.byType(PickTableDialog), findsNothing);
      expect(find.text('Dining option'), findsOne);
    });

    testWidgets('a payment on the order turns Held orders off in its menu', (
      tester,
    ) async {
      final container = await pump(tester, orders: const []);
      await addSundae(tester, container);
      await _tap(tester, find.text('Hold'));
      await pumpUntil(tester, () => _draft(container) is DraftTicket);
      await addSundae(tester, container);
      final id = (_draft(container) as OrderTicket).order.id;

      PosMenuRow held() => tester.widget(
        find.ancestor(
          of: find.text('Held orders (1)'),
          matching: find.byType(PosMenuRow),
        ),
      );
      await _tap(tester, find.bySemanticsLabel('More actions'));
      expect(held().onTap, isNotNull);
      await tester.tapAt(const Offset(400, 700));
      await tester.pumpAndSettle();

      await onTicket(tester, container, (ticket) async {
        final split = await ticket.setSplit(id, SplitMode.amount, const []);
        return await ticket.payPart(
          id,
          const RecordedDraft(tender: Tender.card),
          splitId: split.split!.id,
          partId: null,
          amount: const Money.sen(100),
        );
      });
      await _tap(tester, find.bySemanticsLabel('More actions'));
      expect(held().onTap, isNull);
    });

    testWidgets('a payment on the order fixes its items; what is left is to '
        'pay', (tester) async {
      final container = await pump(tester, orders: const []);
      await addSundae(tester, container);
      final id = (_draft(container) as OrderTicket).order.id;
      await onTicket(tester, container, (ticket) async {
        final split = await ticket.setSplit(id, SplitMode.amount, const []);
        return await ticket.payPart(
          id,
          const RecordedDraft(tender: Tender.card),
          splitId: split.split!.id,
          partId: null,
          amount: const Money.sen(100),
        );
      });
      expect(_draft(container).holdsPayment, isTrue);
      final left = _draft(container).bill.total - const Money.sen(100);
      expect(find.text('Pay ${formatRinggit(left)} left'), findsOne);
      expect(_button(tester, 'Hold').onPressed, isNull);

      Future<int> commands() async => (await pumpUntilDone(
        tester,
        container.read(outboxStoreProvider).pending(),
      )).length;
      final before = await commands();
      await _tile(tester, catalog, 'COM-001');
      expect(
        find.text("Part of this order is paid, so its items can't change"),
        findsOne,
      );
      expect(_draft(container).itemCount, 1);
      expect(await commands(), before);

      await _tap(tester, find.text('Pay ${formatRinggit(left)} left'));
      expect(find.byType(CheckoutPage), findsOne);
    });
  });

  testWidgets('with no catalogue the menu says so', (tester) async {
    await pumpOrderScreen(tester, withCatalog: false);
    expect(
      find.text(
        "The menu hasn't loaded yet. It loads once the tablet is "
        'online.',
      ),
      findsOne,
    );
    expect(find.byType(CategoryRail), findsNothing);
  });

  for (final language in [AppLanguage.ms, AppLanguage.zh]) {
    testWidgets('${language.name}: the full ticket fits at 1280×800', (
      tester,
    ) async {
      final catalog = hungryHouseCatalog();
      final container = await pumpOrderScreen(
        tester,
        catalog: catalog,
        language: language,
      );
      await fillDemoTicket(tester, container, catalog);
      await _tile(tester, catalog, 'COM-002');
      // An overflow would have failed the test as an exception.
      expect(find.byType(ItemOptionsSheet), findsOne);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('the side rail shows the categories as a strip', (tester) async {
    await pumpOrderScreen(tester, layout: NavLayout.sideRail);
    expect(find.byType(CategoryStrip), findsOne);
    expect(find.byType(CategoryRail), findsNothing);
  });
}

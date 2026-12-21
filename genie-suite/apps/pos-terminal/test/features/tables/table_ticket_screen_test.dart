// A table's ticket as the cashier uses it (slice T9d): opened from the
// floor, its rounds, the Takeaway toggle, the item sheet's serving option,
// the dining option menu and Send, at testNow (2:31 pm).
import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/category_rail.dart';
import 'package:pos_terminal/features/order/ui/item_options_sheet.dart';
import 'package:pos_terminal/features/order/ui/ticket_line.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/training.dart';

void main() {
  final catalog = floorCatalog();

  Ticket ticket(ProviderContainer container, String table) =>
      container.read(ticketControllerProvider(TableTicket(tableIdOf(table))));

  String location(ProviderContainer container) =>
      container.read(routerProvider).state.uri.path;

  Finder inTicket(Finder finder) =>
      find.descendant(of: find.byType(TicketPanel), matching: finder);
  Finder inSheet(Finder finder) =>
      find.descendant(of: find.byType(ItemOptionsSheet), matching: finder);
  Finder tile(String code) =>
      find.byKey(ValueKey('tile-${itemByCode(catalog, code).id}'));

  Future<void> tap(WidgetTester tester, Finder finder) async {
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }

  PosButton button(WidgetTester tester, String label) =>
      tester.widget<PosButton>(inTicket(find.widgetWithText(PosButton, label)));

  Future<ProviderContainer> pumpT3(
    WidgetTester tester, {
    List<TableLine> unsent = const [],
    bool sent = true,
  }) => pumpTable(
    tester,
    'T3',
    catalog: catalog,
    orders: [t3OrderJson(catalog, unsent: unsent, sent: sent)],
  );

  Future<List<(String, Map<String, Object?>)>> commands(
    WidgetTester tester,
    ProviderContainer container,
  ) async {
    final pending = await pumpUntilDone(
      tester,
      container.read(outboxStoreProvider).pending(),
    );
    return [
      for (final command in pending)
        (
          command.type,
          (jsonDecode(command.envelope) as Map<String, Object?>)['payload']!
              as Map<String, Object?>,
        ),
    ];
  }

  final cheesecake = tableLine(t3LineId(11), 'DES-001');

  group('getting there and back', () {
    testWidgets("a seated table's tile opens its order", (tester) async {
      final container = await pumpFloorOrders(tester, [
        t3OrderJson(catalog, unsent: [cheesecake]),
      ], catalog: catalog);
      await tester.tap(find.bySemanticsLabel(RegExp('^T3, ')));
      await tester.pump(const Duration(milliseconds: 400));
      await tester.pumpAndSettle();

      expect(location(container), '/tables/table/${tableIdOf('T3')}');
      expect(inTicket(find.text('Table T3')), findsOne);
      expect(inTicket(find.text('6 items')), findsOne);
      expect(inTicket(find.text('RM 151.58')), findsOne);
      expect(find.byType(CategoryRail), findsOne);
      expect(find.byType(TopBar), findsOne);
    });

    testWidgets('Back, the Tables tab and coming back from Takeaway all '
        'show the floor', (tester) async {
      final container = await pumpT3(tester);
      await tap(tester, find.bySemanticsLabel('Back to Tables'));
      expect(location(container), '/tables');

      await openTable(tester, container, 'T3');
      await tap(tester, find.text('Tables').first);
      expect(location(container), '/tables');

      await openTable(tester, container, 'T3');
      await openTakeaway(tester);
      await tap(tester, find.text('Tables').first);
      expect(location(container), '/tables');
      expect(find.byType(TablesPage), findsOne);
    });
  });

  testWidgets('a free table: the first item seats it', (tester) async {
    final container = await pumpTable(tester, 'T3', catalog: catalog);
    expect(find.text('Ticket is empty'), findsOne);
    expect(button(tester, 'Pay bill').onPressed, isNull);
    expect(inTicket(find.byType(PosButton)), findsOne);
    expect(find.bySemanticsLabel('More actions'), findsNothing);

    await tap(tester, tile('COM-002'));
    await tap(tester, inSheet(find.textContaining('Add to order')));
    await pumpUntil(tester, () => !ticket(container, 'T3').isEmpty);

    final order = (ticket(container, 'T3') as OrderTicket).order;
    expect(order.type, OrderType.dineIn);
    expect(order.tableId, tableIdOf('T3'));
    expect(order.guests, 4);
    expect(order.bill.serviceCharge, isNot(Money.zero));
    expect(inTicket(find.text('New, not sent')), findsOne);
    expect(inTicket(find.text('1 item')), findsWidgets);
    expect(button(tester, 'Pay bill').onPressed, isNotNull);
    expect(button(tester, 'Send 1 new').onPressed, isNotNull);
  });

  testWidgets(
    'in training a table is free whatever is at it, and its first item '
    'opens a practice order',
    (tester) async {
      final db = await floorDatabase(catalog, b01: false);
      final real = t3OrderJson(catalog);
      await storeServerOrders(db, [real]);
      await storeTraining(db);
      final container = await pumpStore(tester, db, catalog: catalog);
      await openTable(tester, container, 'T3');

      await tap(tester, tile('COM-002'));
      await tester.tap(inSheet(find.textContaining('Add to order')));
      await pumpUntil(tester, () => ticket(container, 'T3') is OrderTicket);
      final order = (ticket(container, 'T3') as OrderTicket).order;
      expect(order.trainingSessionId, trainingSession);
      expect(order.displayNumber, 'TR-T1-0001');
      expect(order.tableId, tableIdOf('T3'));
      expect(await commands(tester, container), isEmpty);

      await storeTrainingEnded(db);
      await tester.pumpAndSettle();
      await pumpUntil(tester, () => ticket(container, 'T3') is OrderTicket);
      expect(
        (ticket(container, 'T3') as OrderTicket).order.displayNumber,
        real['display_number'],
      );
    },
  );

  testWidgets('the rounds, newest first, with a tag a line; a voided line '
      'is not shown or counted', (tester) async {
    final json = t3OrderJson(catalog);
    final lines = json['lines']! as List<Object?>;
    (lines[1]! as Map<String, Object?>)
      ..['status'] = 'voided'
      ..['void_reason'] = 'Wrong item';
    await pumpTable(tester, 'T3', catalog: catalog, orders: [json]);

    final sent = inTicket(find.text('Sent to kitchen'));
    final served = find.descendant(
      of: find.byType(CustomScrollView).last,
      matching: find.text('Served'),
    );
    expect(inTicket(find.text('2:05 pm')), findsOne);
    expect(inTicket(find.text('1:38 pm')), findsOne);
    expect(
      tester.getTopLeft(sent).dy,
      lessThan(tester.getTopLeft(served.first).dy),
    );
    expect(inTicket(find.text('Preparing')), findsOne);
    expect(inTicket(find.text('2×')), findsOne);
    expect(inTicket(find.text('Classic Burger Combo')), findsNothing);
    expect(inTicket(find.text('4 items')), findsOne);
  });

  testWidgets('the Takeaway toggle packs a new line to go', (tester) async {
    final container = await pumpT3(tester, unsent: [cheesecake]);
    await tap(tester, inTicket(find.text('+10% SC & SST')));
    expect(inTicket(find.text('Service charge 10%')), findsOne);

    await tap(tester, inTicket(find.text('Takeaway')));
    await pumpUntil(
      tester,
      () => ticket(container, 'T3').unsent.single.takeaway,
    );
    expect(inTicket(find.text('Service charge 10% (dine-in items)')), findsOne);
    expect(inTicket(find.text('RM 11.28')), findsOne);
    expect(container.read(toastsProvider), isNull);

    final sent = await commands(tester, container);
    expect(sent.single.$1, 'LinesTakeawaySet');
    expect(sent.single.$2['line_ids'], [cheesecake.id]);

    await tap(tester, inTicket(find.text('Takeaway')));
    await pumpUntil(
      tester,
      () => !ticket(container, 'T3').unsent.single.takeaway,
    );
    expect(inTicket(find.text('Service charge 10%')), findsOne);
  });

  group('Send', () {
    testWidgets('sends every new line as one round, then shows the floor', (
      tester,
    ) async {
      final container = await pumpT3(
        tester,
        unsent: [cheesecake, tableLine(t3LineId(12), 'DES-003', quantity: 2)],
      );
      final send = inTicket(find.text('Send 3 new'));
      await tester.tap(send);
      // A double tap: the button is off while the first one runs.
      await tester.pump();
      if (tester.any(send)) await tester.tap(send);
      await tester.pumpAndSettle();
      await pumpUntil(tester, () => location(container) == '/tables');

      expect(find.text('Sent to kitchen for Table T3'), findsOne);
      final toast = container.read(toastsProvider)!;
      expect(toast.placement?.centerX, 640);
      expect(toast.placement?.bottom, 90);
      final sent = await commands(tester, container);
      expect(sent.single.$1, 'RoundSent');
      expect(sent.single.$2['line_ids'], [t3LineId(11), t3LineId(12)]);
    });

    testWidgets('in training it is refused and the ticket stays', (
      tester,
    ) async {
      final db = await floorDatabase(catalog, b01: false);
      await storeServerOrders(db, [
        t3OrderJson(catalog, unsent: [cheesecake]),
      ]);
      await storeTraining(db);
      final container = await pumpStore(
        tester,
        db,
        catalog: catalog,
        overrides: [keepsOutletOrders],
      );
      await openTable(tester, container, 'T3');

      await tap(tester, inTicket(find.text('Send 1 new')));
      expect(find.text('End training first.'), findsOne);
      expect(inTicket(find.text('Table T3')), findsOne);
      expect(button(tester, 'Send 1 new').onPressed, isNotNull);
      expect(await commands(tester, container), isEmpty);
    });
  });

  testWidgets('Pay bill opens Checkout for the order; its back, the ticket', (
    tester,
  ) async {
    final container = await pumpT3(tester);
    expect(inTicket(find.text('Print bill')), findsOne);
    await tap(tester, inTicket(find.text('Pay bill')));
    expect(find.byType(CheckoutPage), findsOne);
    expect(
      location(container),
      '/tables/table/${tableIdOf('T3')}/checkout/$t3OrderId',
    );
    expect(find.byType(TopBar), findsNothing);

    container.read(routerProvider).pop();
    await tester.pumpAndSettle();
    expect(inTicket(find.text('Table T3')), findsOne);
  });

  group('the item sheet', () {
    testWidgets('offers the serving option, not Packaging; Add keeps it', (
      tester,
    ) async {
      final container = await pumpTable(tester, 'T3', catalog: catalog);
      await tap(tester, tile('COM-002'));
      expect(inSheet(find.text('Serving option')), findsOne);
      expect(inSheet(find.text('Packaging')), findsNothing);

      await tap(tester, inSheet(find.text('Takeaway')));
      await tap(tester, inSheet(find.textContaining('Add to order')));
      await pumpUntil(tester, () => !ticket(container, 'T3').isEmpty);
      final line = ticket(container, 'T3').unsent.single;
      expect(line.takeaway, isTrue);
      expect(
        [for (final option in line.options) option.name],
        ['Mild', 'Regular Fries', 'Iced Lemon Tea'],
      );
    });

    testWidgets('opens on the line as it is, and Update changes it', (
      tester,
    ) async {
      final container = await pumpT3(
        tester,
        unsent: [
          tableLine(t3LineId(11), 'DES-001', takeaway: true, quantity: 2),
        ],
      );
      await tap(tester, inTicket(find.text('New York Cheesecake')));
      final update = inSheet(find.textContaining('Update item'));
      final trash = inSheet(find.byType(TrashButton));
      expect(
        tester.getRect(trash).right,
        lessThan(tester.getRect(update).left),
      );

      await tap(tester, update);
      expect(ticket(container, 'T3').unsent.single.takeaway, isTrue);

      await tap(tester, inTicket(find.text('New York Cheesecake')));
      await tap(tester, inSheet(find.text('Dine-in')));
      await tap(tester, inSheet(find.textContaining('Update item')));
      await pumpUntil(
        tester,
        () => !ticket(container, 'T3').unsent.single.takeaway,
      );
      expect(ticket(container, 'T3').unsent.single.quantity, 2);
    });
  });

  group('the dining option menu', () {
    Future<void> choose(WidgetTester tester, String now, String next) async {
      await tap(tester, inTicket(find.text(now)).first);
      await tap(tester, find.text(next).last);
    }

    testWidgets('packs everything to go, and brings it back', (tester) async {
      final container = await pumpT3(tester);
      await tap(tester, inTicket(find.text('Dine-in')));
      expect(
        find.text(
          'Table T3. Takeaway packs every item to go; '
          'the table stays on the bill.',
        ),
        findsOne,
      );
      await tap(tester, find.text('Takeaway').last);
      await pumpUntil(tester, () => ticket(container, 'T3').allTakeaway);
      expect(
        find.text('All items to takeaway. Kitchen told to pack the sent ones'),
        findsOne,
      );
      // No charge for service once nothing is eaten here.
      expect(inTicket(find.text('+SST 6%')), findsOne);

      await choose(tester, 'Takeaway', 'Dine-in');
      await pumpUntil(tester, () => !ticket(container, 'T3').allTakeaway);
      expect(find.text('All items back to dine-in'), findsOne);
      expect(inTicket(find.text('Dine-in')), findsOne);
    });

    testWidgets('with nothing sent, the kitchen is not mentioned', (
      tester,
    ) async {
      final container = await pumpT3(tester, sent: false, unsent: [cheesecake]);
      await choose(tester, 'Dine-in', 'Takeaway');
      await pumpUntil(tester, () => ticket(container, 'T3').allTakeaway);
      expect(find.text('All items to takeaway'), findsOne);
    });

    testWidgets('the option it has records nothing; Takeaway is off on an '
        'empty ticket', (tester) async {
      final container = await pumpT3(tester);
      await tap(tester, inTicket(find.text('Dine-in')));
      await tap(tester, find.text('Dine-in').last);
      expect(find.text('Dining option'), findsNothing);
      expect(await commands(tester, container), isEmpty);

      await openTable(tester, container, 'T5');
      await tap(tester, inTicket(find.text('Dine-in')));
      await tester.tap(find.text('Takeaway').last, warnIfMissed: false);
      await tester.pumpAndSettle();
      expect(find.text('Dining option'), findsOne);
    });
  });

  for (final language in AppLanguage.values) {
    testWidgets('${language.name}: the ticket fits at 1280×800', (
      tester,
    ) async {
      await pumpTable(
        tester,
        'T3',
        catalog: catalog,
        language: language,
        orders: [
          t3OrderJson(
            catalog,
            unsent: [
              tableLine(t3LineId(11), 'COM-002', quantity: 12, takeaway: true),
            ],
          ),
        ],
      );
      expect(tester.takeException(), isNull);
    });
  }
}

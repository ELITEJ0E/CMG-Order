// Moving and merging tables on the floor (slice T9f), over b01's Main Hall
// at testNow (2:31 pm) and the till's own store and outbox.
import 'dart:async';
import 'dart:convert';

import 'package:flutter/services.dart' show SystemChannels;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/move_merge_session.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_entry.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_page.dart';
import 'package:pos_terminal/features/tables/ui/floor_header.dart';
import 'package:pos_terminal/features/tables/ui/move_merge_bar.dart';
import 'package:pos_terminal/features/tables/ui/move_merge_flow.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_actions.dart';

import '../../helpers/catalog_fixtures.dart' show managerId;
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/tax_invoices.dart';
import '../../helpers/training.dart';

void main() {
  final catalog = floorCatalog();

  Finder tile(String name) => find.bySemanticsLabel(RegExp('^$name, '));
  Finder inBar(Finder finder) =>
      find.descendant(of: find.byType(MoveMergeBar), matching: finder);
  Finder chip(String name) => find.bySemanticsLabel('Undo $name');
  PosButton button(WidgetTester tester, String label) =>
      tester.widget<PosButton>(inBar(find.widgetWithText(PosButton, label)));
  bool shown(Finder finder) => finder.evaluate().isNotEmpty;
  MoveMergeState? session(ProviderContainer container) =>
      container.read(moveMergeSessionProvider);

  Future<void> tap(WidgetTester tester, Finder finder) async {
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }

  /// Starts [mode] from the header and taps [tables].
  Future<void> start(
    WidgetTester tester,
    String mode, [
    List<String> tables = const [],
  ]) async {
    await tap(tester, find.widgetWithText(PosButton, mode));
    for (final name in tables) {
      await tap(tester, tile(name));
    }
  }

  /// Taps Confirm, labelled [label], and waits for the toast [said].
  Future<void> confirm(WidgetTester tester, String label, String said) async {
    await tester.tap(inBar(find.widgetWithText(PosButton, label)));
    await pumpUntil(tester, () => shown(find.text(said)));
    expect(find.text(said), findsOne);
  }

  Future<List<Map<String, Object?>>> commands(
    WidgetTester tester,
    ProviderContainer container,
  ) async => [
    for (final command in await pumpUntilDone(
      tester,
      container.read(outboxStoreProvider).pending(),
    ))
      jsonDecode(command.envelope) as Map<String, Object?>,
  ];

  Future<OrderDocument> stored(
    WidgetTester tester,
    ProviderContainer container,
    String id,
  ) async =>
      (await pumpUntilDone(
            tester,
            container
                .read(recordStoreProvider)
                .read(RecordRef(RecordType.order, id)),
          ))!
          as OrderDocument;

  String orderAt(ProviderContainer container, String name) =>
      container.read(floorViewProvider)!.table(tableIdOf(name))!.order!.id;

  testWidgets("Move table: T3's order goes to T5", (tester) async {
    final container = await pumpFloor(tester);
    final order = orderAt(container, 'T3');

    await start(tester, 'Move table');
    expect(find.byType(FloorHeader), findsNothing);
    expect(inBar(find.text('Step 1 of 2: tap the table to move')), findsOne);
    expect(button(tester, 'Move table').onPressed, isNull);

    // T1 is free: faded, no tap.
    await tester.tap(tile('T1'), warnIfMissed: false);
    await tester.pumpAndSettle();
    expect(session(container)!.picks.from, isNull);

    await tap(tester, tile('T3'));
    expect(chip('T3'), findsOne);
    expect(
      inBar(find.text('Step 2 of 2: tap a free table with 4 or more seats')),
      findsOne,
    );
    expect(button(tester, 'Move table').onPressed, isNull);

    await tap(tester, tile('T5'));
    expect(chip('T5'), findsOne);
    expect(
      inBar(find.text('Ready: T3 moves to T5 with its order and guests')),
      findsOne,
    );
    await confirm(tester, 'Move T3 to T5', 'T3 moved to T5');

    final at5 = find.bySemanticsLabel('T5, seated, RM 131.52, 56m');
    await pumpUntil(tester, () => shown(at5));
    expect(at5, findsOne);
    expect(find.bySemanticsLabel('T3, free, 4 seats'), findsOne);
    expect(find.byType(MoveMergeBar), findsNothing);
    expect(find.byType(FloorHeader), findsOne);
    expect((await stored(tester, container, order)).tableId, tableIdOf('T5'));
    final sent = await commands(tester, container);
    expect([for (final each in sent) each['type']], ['OrderMoved']);
    expect(container.read(toastsProvider)!.tone, ToastTone.success);
  });

  testWidgets("Merge: T3 joins T8's bill", (tester) async {
    final container = await pumpFloor(tester);
    final source = orderAt(container, 'T3');
    final target = orderAt(container, 'T8');

    await start(tester, 'Merge');
    expect(inBar(find.text('Merge tables')), findsNWidgets(2));
    expect(
      inBar(find.text('Step 1 of 2: tap the first table to merge')),
      findsOne,
    );
    expect(button(tester, 'Merge tables').onPressed, isNull);
    await tap(tester, tile('T3'));
    expect(
      inBar(find.text('Step 2 of 2: tap the table to merge T3 with')),
      findsOne,
    );
    await tap(tester, tile('T8'));
    expect(inBar(find.text('Ready: T3 joins T8 on one bill')), findsOne);
    await confirm(tester, 'Merge T3 and T8', 'T3 merged into T8');

    // The joined bill, seated since T3's 1:35 pm.
    final at8 = find.bySemanticsLabel('T8, seated, RM 175.37, 56m');
    await pumpUntil(tester, () => shown(at8));
    expect(at8, findsOne);
    expect(find.bySemanticsLabel('T3, free, 4 seats'), findsOne);
    expect(find.bySemanticsLabel('Main Hall, 6 occupied'), findsOne);
    expect(
      (await stored(tester, container, source)).status,
      OrderStatus.merged,
    );
    expect((await stored(tester, container, target)).guests, 6);
    final sent = await commands(tester, container);
    expect([for (final each in sent) each['type']], ['OrdersMerged']);
  });

  group('started on the floor, an item not yet sent goes with the order', () {
    final dessert = t3LineId(11);
    final t3 = t3OrderJson(catalog, unsent: [tableLine(dessert, 'DES-001')]);

    Future<LineStatus?> statusOn(
      WidgetTester tester,
      ProviderContainer container,
      String order,
    ) async => (await stored(tester, container, order)).line(dessert)?.status;

    testWidgets('moved', (tester) async {
      final container = await pumpFloorOrders(tester, [t3]);
      await start(tester, 'Move table', ['T3', 'T5']);
      await confirm(tester, 'Move T3 to T5', 'T3 moved to T5');
      final moved = await stored(tester, container, t3OrderId);
      expect(moved.tableId, tableIdOf('T5'));
      expect(await statusOn(tester, container, t3OrderId), LineStatus.unsent);
    });

    testWidgets('merged', (tester) async {
      final t8 = b01FloorOrderJson(catalog)
          .singleWhere((order) => order['table_id'] == tableIdOf('T8'));
      final container = await pumpFloorOrders(tester, [t3, t8]);
      final target = orderAt(container, 'T8');
      await start(tester, 'Merge', ['T3', 'T8']);
      await confirm(tester, 'Merge T3 and T8', 'T3 merged into T8');
      expect(await statusOn(tester, container, target), LineStatus.unsent);
    });
  });

  testWidgets('a chip takes its pick back, the first with the second', (
    tester,
  ) async {
    final container = await pumpFloor(tester);
    await start(tester, 'Move table', ['T3', 'T5']);
    await tap(tester, chip('T5'));
    expect(chip('T3'), findsOne);
    expect(chip('T5'), findsNothing);

    await tap(tester, tile('T5'));
    await tap(tester, chip('T3'));
    expect(find.bySemanticsLabel(RegExp('^Undo ')), findsNothing);
    expect(session(container)!.picks.from, isNull);
  });

  testWidgets('a guest count of two asks for any free table', (tester) async {
    await pumpFloor(tester);
    await start(tester, 'Move table', ['T7']);
    expect(inBar(find.text('Step 2 of 2: tap a free table')), findsOne);
  });

  testWidgets('the tiles say what is picked and what is off', (tester) async {
    final semantics = tester.ensureSemantics();
    await pumpFloor(tester);
    expect(
      tester.getSemantics(tile('T3')),
      isSemantics(hasEnabledState: false, hasSelectedState: false),
    );
    await start(tester, 'Move table', ['T3']);
    expect(
      tester.getSemantics(tile('T3')),
      isSemantics(isSelected: true, isEnabled: true, hasEnabledState: true),
    );
    expect(
      tester.getSemantics(tile('T5')),
      isSemantics(isSelected: false, isEnabled: true, hasEnabledState: true),
    );
    expect(
      tester.getSemantics(tile('T1')),
      isSemantics(hasEnabledState: true, isEnabled: false, hasTapAction: false),
    );
    semantics.dispose();
  });

  testWidgets('starting closes the open popover', (tester) async {
    await pumpFloor(tester);
    await tap(tester, find.bySemanticsLabel('Table options'));
    expect(find.text('Table display'), findsOne);
    await start(tester, 'Merge');
    expect(find.text('Table display'), findsNothing);
    expect(find.byType(MoveMergeBar), findsOne);
  });

  group('ending with nothing changed', () {
    testWidgets('Cancel', (tester) async {
      final container = await pumpFloor(tester);
      await start(tester, 'Move table', ['T3', 'T5']);
      await tap(tester, inBar(find.text('Cancel')));
      expect(find.byType(FloorHeader), findsOne);
      expect(await commands(tester, container), isEmpty);
      // A tap opens a ticket again.
      await tap(tester, tile('T3'));
      expect(find.byType(TicketPanel), findsOne);
    });

    testWidgets("Android's back stays on the floor", (tester) async {
      var left = false;
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        (call) async {
          if (call.method == 'SystemNavigator.pop') left = true;
          return null;
        },
      );
      final container = await pumpFloor(tester);
      for (final (mode, tables) in [
        ('Move table', ['T3', 'T5']),
        ('Merge', <String>[]),
      ]) {
        await start(tester, mode, tables);
        await tester.binding.handlePopRoute();
        await tester.pumpAndSettle();
        expect(session(container), isNull);
        expect(find.byType(FloorHeader), findsOne);
        expect(container.read(routerProvider).state.uri.path, '/tables');
        expect(left, isFalse);
      }
      expect(await commands(tester, container), isEmpty);

      // Out of the mode it leaves the app, as ever.
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(left, isTrue);
    });

    testWidgets('opening the floor editor', (tester) async {
      final container = await pumpFloor(tester);
      await start(tester, 'Move table', ['T3', 'T5']);
      // ⋯ is not on screen in the mode: opened as its row does.
      final page = tester.element(find.byType(TablesPage));
      unawaited(
        openFloorEditor(
          page,
          page as WidgetRef,
          areaId: catalog.areas.first.id,
        ),
      );
      await tester.pumpAndSettle();
      expect(session(container), isNotNull, reason: 'not approved yet');
      await enterPin(tester, faizalPin);
      await tap(tester, find.text('Approve floor plan edit'));
      expect(find.byType(FloorEditorPage), findsOne);
      expect(session(container), isNull);
    });

    testWidgets('leaving Tables; tapping Tables keeps it', (tester) async {
      final container = await pumpFloor(tester);
      await start(tester, 'Move table', ['T3']);
      await tap(tester, find.text('Tables').first);
      expect(chip('T3'), findsOne);

      await tap(tester, find.text('Takeaway').first);
      expect(session(container), isNull);
      await tap(tester, find.text('Tables').first);
      expect(find.byType(FloorHeader), findsOne);
      expect(find.byType(MoveMergeBar), findsNothing);
      expect(await commands(tester, container), isEmpty);
    });

    testWidgets('locking the POS', (tester) async {
      final container = await pumpFloor(tester);
      await start(tester, 'Move table', ['T3']);
      container.read(signedInStaffProvider.notifier).lock();
      await tester.pumpAndSettle();
      await enterPin(tester, aisyahPin);
      expect(find.byType(FloorHeader), findsOne);
      expect(session(container), isNull);
    });
  });

  testWidgets('the area switch works in the mode', (tester) async {
    final container = await pumpFloor(tester);
    await start(tester, 'Move table', ['T3']);
    await tap(tester, find.text('Outdoor'));
    expect(chip('T3'), findsOne);
    final outdoor = container
        .read(floorViewProvider)!
        .areas
        .firstWhere((area) => area.name == 'Outdoor');
    final fits = outdoor.tables.firstWhere((t) => t.isFree && t.seats >= 4);
    await tap(tester, tile(fits.name));
    expect(chip(fits.name), findsOne);
  });

  group("from the table's ticket", () {
    Future<void> moveFromMenu(WidgetTester tester) async {
      await tap(tester, find.bySemanticsLabel('More actions'));
      await tap(tester, find.text('Move table'));
    }

    testWidgets('the floor on its area, the table picked', (tester) async {
      final container = await pumpFloor(tester);
      await openTable(tester, container, 'T3');
      // Another area was last on screen.
      final areas = container.read(floorViewProvider)!.areas;
      container.read(floorAreaProvider.notifier).select(areas.last.id);
      await moveFromMenu(tester);

      expect(container.read(routerProvider).state.uri.path, '/tables');
      expect(find.byType(TicketPanel), findsNothing);
      expect(chip('T3'), findsOne);
      expect(
        inBar(find.text('Step 2 of 2: tap a free table with 4 or more seats')),
        findsOne,
      );
      await tap(tester, tile('T5'));
      await confirm(tester, 'Move T3 to T5', 'T3 moved to T5');
      final sent = await commands(tester, container);
      expect([for (final each in sent) each['type']], ['OrderMoved']);
    });

    testWidgets('with a new item, the ticket stays', (tester) async {
      final container = await pumpTable(
        tester,
        'T3',
        catalog: catalog,
        orders: [
          t3OrderJson(catalog, unsent: [tableLine(t3LineId(11), 'DES-001')]),
        ],
      );
      await moveFromMenu(tester);
      expect(
        find.text('Send or clear the new items before moving the table'),
        findsOne,
      );
      expect(find.byType(TicketPanel), findsOne);
      expect(session(container), isNull);
    });

    /// Starts it as the menu's row does, where the menu offers no row (an
    /// empty ticket) or has it off (a payment).
    Future<void> moveAnyway(WidgetTester tester) async {
      final ticket = tester.element(find.byType(TicketPanel));
      startMoveFromTicket(ticket, ticket as WidgetRef, tableIdOf('T3'));
      await tester.pumpAndSettle();
    }

    testWidgets('with no order yet, the ticket stays and says so', (
      tester,
    ) async {
      final container = await pumpTable(tester, 'T3', catalog: catalog);
      await moveAnyway(tester);
      expect(
        find.text('T3 has no order yet, so there is nothing to move'),
        findsOne,
      );
      expect(find.byType(TicketPanel), findsOne);
      expect(session(container), isNull);
    });

    testWidgets('with a payment on it, nothing', (tester) async {
      final container = await pumpTable(
        tester,
        'T3',
        catalog: catalog,
        orders: [withCardPayment(t3OrderJson(catalog))],
      );
      await moveAnyway(tester);
      expect(find.byType(TicketPanel), findsOne);
      expect(session(container), isNull);
      expect(container.read(toastsProvider), isNull);
    });
  });

  group('refused', () {
    testWidgets('a bill discount on both: the mode ends, both as they '
        'were', (tester) async {
      final container = await pumpFloor(tester);
      final orders = [orderAt(container, 'T3'), orderAt(container, 'T8')];
      await discountBills(tester, container);
      final before = [
        for (final id in orders) (await stored(tester, container, id)).toJson(),
      ];
      final sent = (await commands(tester, container)).length;

      await start(tester, 'Merge', ['T3', 'T8']);
      await confirm(
        tester,
        'Merge T3 and T8',
        'Remove the bill discount from T3 or T8 first.',
      );
      expect(find.byType(FloorHeader), findsOne);
      expect(container.read(toastsProvider)!.tone, ToastTone.neutral);
      expect([
        for (final id in orders) (await stored(tester, container, id)).toJson(),
      ], before);
      expect(await commands(tester, container), hasLength(sent));
    });

    testWidgets('a tax invoice asked for on the table joining: says so, '
        'nothing moves', (tester) async {
      final container = await pumpFloor(tester);
      final id = orderAt(container, 'T3');
      final book = container.read(orderBookProvider)!;
      await pumpUntilDone(
        tester,
        container
            .read(taxInvoiceActionsProvider.notifier)
            .request(
              order: (await book.read(id))!,
              serverJson: null,
              buyer: madeUpBuyer(),
              approval: const Approval(approverId: managerId),
            ),
      );
      final before = (await stored(tester, container, id)).toJson();
      await start(tester, 'Merge', ['T3', 'T8']);
      await confirm(
        tester,
        'Merge T3 and T8',
        "T3 has a tax invoice requested, so it can't be merged into T8.",
      );
      expect(find.byType(FloorHeader), findsOne);
      expect((await stored(tester, container, id)).toJson(), before);
    });

    testWidgets('the same discount on both says so too', (tester) async {
      const studentCombo = '01a2789f-b08f-7c41-b492-9f5df1d6cade';
      final container = await pumpFloor(tester);
      await discountBills(
        tester,
        container,
        discounts: {'T3': studentCombo, 'T12': studentCombo},
      );
      await start(tester, 'Merge', ['T3', 'T12']);
      await confirm(
        tester,
        'Merge T3 and T12',
        'T3 and T12 have the same discount. Remove it from one first.',
      );
      expect(find.byType(FloorHeader), findsOne);
      expect(orderAt(container, 'T3'), isNot(orderAt(container, 'T12')));
    });

    testWidgets('T5 seated since it was picked', (tester) async {
      final container = await pumpFloor(tester);
      await start(tester, 'Move table', ['T3', 'T5']);
      await pumpUntilDone(
        tester,
        storeServerOrders(container.read(appDatabaseProvider), [
          openTableOrderJson(
            id: '0193b000-0000-7000-8000-000000000499',
            tableName: 'T5',
            seatedAt: DateTime(2026, 12, 10, 14, 30),
            lines: [tableLine('t5-1', 'SID-003')],
            catalog: catalog,
          ),
        ]),
      );
      await pumpUntil(
        tester,
        () =>
            !container.read(floorViewProvider)!.table(tableIdOf('T5'))!.isFree,
      );
      await confirm(
        tester,
        'Move T3 to T5',
        'The tables changed, pick them again',
      );
      expect(find.byType(FloorHeader), findsOne);
      expect(await commands(tester, container), isEmpty);
    });

    testWidgets('in training, a real order stays', (tester) async {
      final db = await floorDatabase(catalog);
      await storeTraining(db);
      final container = await pumpStore(
        tester,
        db,
        catalog: catalog,
        overrides: [keepsOutletOrders],
      );
      await start(tester, 'Move table', ['T3', 'T5']);
      await confirm(tester, 'Move T3 to T5', 'End training first.');
      expect(find.byType(FloorHeader), findsOne);
      expect(await commands(tester, container), isEmpty);
    });
  });

  testWidgets('training starting ends it: the tables picked had real orders', (
    tester,
  ) async {
    final container = await pumpFloor(tester);
    await start(tester, 'Move table', ['T3', 'T5']);
    expect(find.text('Move T3 to T5'), findsOne);
    expect(find.byType(FloorHeader), findsNothing);
    await startTraining(tester, container);
    expect(find.byType(FloorHeader), findsOne);
    expect(
      container.read(floorViewProvider)!.table(tableIdOf('T3'))!.isFree,
      isTrue,
    );
  });

  testWidgets('its toasts sit above the area switch', (tester) async {
    final container = await pumpFloor(tester);
    await start(tester, 'Move table', ['T3', 'T5']);
    await confirm(tester, 'Move T3 to T5', 'T3 moved to T5');
    expect(container.read(toastsProvider)!.placement, (
      centerX: 640.0,
      bottom: 90.0,
    ));
  });
}

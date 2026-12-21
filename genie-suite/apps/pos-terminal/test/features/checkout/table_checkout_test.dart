// Checkout for a table's order (slice T9e): its head and its bill, and where
// the Paid card and a vanished order leave the cashier.
import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/ui/bill_row.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_bill.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/ticket_line.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/till.dart';

void main() {
  _onScreen();
  _onTheTill();
}

void _onScreen() {
  final catalog = floorCatalog();
  final t3 = TableTicket(tableIdOf('T3'));
  final cheesecake = tableLine(t3LineId(11), 'DES-001');

  Finder inBill(Finder finder) =>
      find.descendant(of: find.byType(CheckoutBill), matching: finder);

  Future<ProviderContainer> checkout(
    WidgetTester tester, {
    bool wedgesTakeaway = false,
  }) async {
    final container = await pumpTable(
      tester,
      'T3',
      catalog: catalog,
      orders: [
        t3OrderJson(
          catalog,
          unsent: [cheesecake],
          wedgesTakeaway: wedgesTakeaway,
          number: 420,
        ),
      ],
    );
    await tester.tap(find.text('Pay bill'));
    await tester.pumpAndSettle();
    expect(find.byType(CheckoutPage), findsOne);
    return container;
  }

  String path(ProviderContainer container) =>
      container.read(routerProvider).state.uri.path;

  TableState tableState(ProviderContainer container) =>
      container.read(floorViewProvider)!.table(t3.tableId)!.state;

  testWidgets('names the table and its guests without the navigation; back is '
      "the table's ticket", (tester) async {
    final container = await checkout(tester);
    expect(container.read(routerProvider).state.name, 'table-checkout');
    expect(find.byType(TopBar), findsNothing);
    expect(inBill(find.text('Table T3')), findsOne);
    expect(inBill(find.text('4 guests')), findsOne);

    await tester.tap(find.bySemanticsLabel('Back to Table T3'));
    await tester.pumpAndSettle();
    expect(path(container), '/tables/table/${t3.tableId}');
    expect(find.byType(TicketPanel), findsOne);
  });

  testWidgets('all dine-in: the service charge covers the bill, no tag', (
    tester,
  ) async {
    await checkout(tester);
    expect(inBill(find.text('Service charge 10%')), findsOne);
    expect(inBill(find.byType(TakeawayTag)), findsNothing);
  });

  testWidgets('the last row of the bill has no hairline, the others '
      'have', (tester) async {
    List<bool> ruled() => [
      for (final row in tester.widgetList<BillRow>(find.byType(BillRow)))
        row.ruled,
    ];

    await checkout(tester);
    expect(ruled(), [true, true, true, true, false]);
  });

  testWidgets('a voided last line is out of the bill and the one before it '
      'ends it unruled', (tester) async {
    final order = t3OrderJson(catalog, unsent: [cheesecake]);
    final lines = (order['lines']! as List).cast<Map<String, Object?>>();
    lines.last['status'] = LineStatus.voided.value;
    await pumpTable(tester, 'T3', catalog: catalog, orders: [order]);
    await tester.tap(find.text('Pay bill'));
    await tester.pumpAndSettle();

    final rows = tester.widgetList<BillRow>(find.byType(BillRow)).toList();
    expect(rows.map((row) => row.ruled), [true, true, true, false]);
  });

  testWidgets('a takeaway line is tagged, and the service charge says it '
      'covers the dine-in items', (tester) async {
    await checkout(tester, wedgesTakeaway: true);
    expect(inBill(find.text('Service charge 10% (dine-in items)')), findsOne);
    expect(inBill(find.byType(TakeawayTag)), findsOne);
    final tag = tester.getRect(inBill(find.byType(TakeawayTag)));
    final wedges = tester.getRect(inBill(find.text('Cheesy Potato Wedges')));
    final next = tester.getRect(inBill(find.text('New York Cheesecake')));
    expect(tag.top, greaterThanOrEqualTo(wedges.bottom));
    expect(tag.bottom, lessThan(next.top));
  });

  testWidgets('cash with an item still unsent: one batch, then the Paid card, '
      'then the floor with the table free', (tester) async {
    final container = await checkout(tester);
    await tester.tap(
      find.descendant(of: find.byType(CashStage), matching: find.text('Exact')),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Confirm cash payment'));
    await pumpUntil(tester, () => find.byType(PaidCard).evaluate().isNotEmpty);
    await tester.pumpAndSettle();
    expect(find.text('Order T1-0420, Table T3'), findsOne);

    final pending = await pumpUntilDone(
      tester,
      container.read(outboxStoreProvider).pending(),
    );
    expect(
      [for (final command in pending) command.type],
      ['PaymentTaken', 'RoundSent', 'OrderCompleted'],
    );
    final sent = jsonDecode(pending[1].envelope) as Map<String, Object?>;
    expect((sent['payload']! as Map)['line_ids'], [cheesecake.id]);

    const toast = 'No receipt. Table T3 is free';
    await tester.tap(find.text('No receipt'));
    await pumpUntil(tester, () => find.text(toast).evaluate().isNotEmpty);
    await tester.pumpAndSettle();
    expect(path(container), '/tables');
    expect(find.byType(CheckoutPage), findsNothing);
    expect(tableState(container), TableState.free);
    // Above the floor's area switch and zoom pill.
    expect(tester.getRect(find.text(toast)).bottom, lessThan(710));
  });

  testWidgets('the order voided elsewhere: the floor, saying so', (
    tester,
  ) async {
    final container = await checkout(tester);
    final records = container.read(recordStoreProvider);
    final order =
        (await pumpUntilDone(
              tester,
              records.read(const RecordRef(RecordType.order, t3OrderId)),
            ))!
            as OrderDocument;
    await pumpUntilDone(
      tester,
      records.saveLocal(order.copyWith(status: OrderStatus.voided)),
    );
    const toast = 'Order T1-0420 is no longer on this ticket';
    await pumpUntil(tester, () => find.text(toast).evaluate().isNotEmpty);
    await tester.pumpAndSettle();
    expect(path(container), '/tables');
    expect(find.byType(CheckoutPage), findsNothing);
    expect(tableState(container), TableState.free);
  });
}

/// The same payment on a till against the fake server.
void _onTheTill() {
  final catalog = hungryHouseCatalog();
  const takeaway = TakeawayTicket();
  final t3 = TableTicket(tableIdOf('T3'));
  late Till till;

  Future<T> settled<T extends Ticket>(TicketSource source) async {
    // What was just done reaches the ticket through the store's streams.
    await pumpEventQueue();
    for (var i = 0; i < 200; i++) {
      final state = till.container.read(ticketControllerProvider(source));
      if (state is T) return state;
      await pumpEventQueue();
    }
    throw StateError('The ticket never settled on $T.');
  }

  Future<TableState> tableStateOnce(TableState state) async {
    TableState now() =>
        till.container.read(floorViewProvider)!.table(t3.tableId)!.state;
    for (var i = 0; i < 200 && now() != state; i++) {
      await pumpEventQueue();
    }
    return now();
  }

  setUp(() async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    till.container
      ..listen(ticketControllerProvider(takeaway), (_, _) {})
      ..listen(ticketControllerProvider(t3), (_, _) {})
      ..listen(floorViewProvider, (_, _) {});
    await till.pairAndSync();
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
    await settled<DraftTicket>(takeaway);
    await settled<DraftTicket>(t3);
  });

  tearDown(() => till.container.dispose());

  test('a table paid in cash with an item unsent: the server agrees, and the '
      "Takeaway tab's order number stays", () async {
    // An open drawer, or the server flags the cash.
    await till.container
        .read(drawerActionsProvider.notifier)
        .addFloat(
          const Money.sen(20000),
          reason: 'Opening float',
          approval: const Approval(approverId: managerId),
        );
    final ticket = till.container.read(ticketControllerProvider(t3).notifier);
    Future<void> add(String code) {
      final item = itemByCode(catalog, code);
      return ticket.addLine(item, ItemOptionsDraft.forNew(catalog, item));
    }

    await add('BUR-001');
    final orderId = (await settled<OrderTicket>(t3)).order.id;
    await ticket.send();
    await add('BUR-001');
    final next = (await settled<DraftTicket>(takeaway)).displayNumber;
    final before = (await till.outboxRows()).length;

    final paid = await ticket.pay(
      orderId,
      const CashDraft(received: Money.sen(10000)),
    );
    expect(
      [for (final row in (await till.outboxRows()).skip(before)) row.type],
      ['PaymentTaken', 'RoundSent', 'OrderCompleted'],
    );
    expect(paid.status, OrderStatus.completed);
    expect(paid.rounds, hasLength(2));

    await till.sync();
    expect(await till.pending(), isEmpty);
    final local = await till.orderDocument(orderId);
    expect(local, till.server.records[(RecordType.order, orderId)]);
    expect(local!['flags'], isEmpty);
    expect(await tableStateOnce(TableState.free), TableState.free);
    await settled<DraftTicket>(t3);
    expect((await settled<DraftTicket>(takeaway)).displayNumber, next);
  });
}

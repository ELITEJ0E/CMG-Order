// What a cashier does to a table's order after it was sent (slice T9e): a
// sent line's dialog and its void, the table's order menu, Print bill,
// voiding and cancelling the order, at testNow (2:31 pm).
import 'dart:convert';
import 'dart:ui' show Tristate;

import 'package:flutter/rendering.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_menu.dart';
import 'package:pos_terminal/core/widgets/pos_segmented.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/cancel_order_dialog.dart';
import 'package:pos_terminal/features/order/ui/item_options_sheet.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/sent_line_dialog.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/training.dart';

const _voidReasons = [
  'Wrong item entered',
  'Customer cancelled',
  'Item out of stock',
  'Order prepared wrongly',
  'Payment issue',
  'Other',
];

void main() {
  final catalog = floorCatalog();
  final t3 = TableTicket(tableIdOf('T3'));
  final cheesecake = tableLine(t3LineId(11), 'DES-001');

  Ticket ticket(ProviderContainer container) =>
      container.read(ticketControllerProvider(t3));

  Finder inTicket(Finder finder) =>
      find.descendant(of: find.byType(TicketPanel), matching: finder);
  Finder inDialog(Finder finder) =>
      find.descendant(of: find.byType(SentLineDialog), matching: finder);
  Finder inApproval(Finder finder) =>
      find.descendant(of: find.byType(ManagerApprovalDialog), matching: finder);

  bool shown(Finder finder) => finder.evaluate().isNotEmpty;

  Future<void> tap(WidgetTester tester, Finder finder) async {
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }

  /// Taps [finder] and waits for [done]: for a tap whose work goes through
  /// the store.
  Future<void> tapUntil(WidgetTester tester, Finder finder, Finder done) async {
    await tester.tap(finder);
    await pumpUntil(tester, () => shown(done));
    expect(done, findsOne);
  }

  Future<ProviderContainer> pumpT3(
    WidgetTester tester, {
    List<TableLine> unsent = const [],
    bool sent = true,
    bool paid = false,
  }) async {
    final order = t3OrderJson(catalog, unsent: unsent, sent: sent, number: 421);
    return await pumpTable(
      tester,
      'T3',
      catalog: catalog,
      orders: [if (paid) withCardPayment(order) else order],
    );
  }

  Future<List<Map<String, Object?>>> envelopes(
    WidgetTester tester,
    ProviderContainer container,
  ) async => [
    for (final command in await pumpUntilDone(
      tester,
      container.read(outboxStoreProvider).pending(),
    ))
      jsonDecode(command.envelope) as Map<String, Object?>,
  ];

  Future<List<Object?>> types(
    WidgetTester tester,
    ProviderContainer container,
  ) async => [
    for (final envelope in await envelopes(tester, container)) envelope['type'],
  ];

  Future<OrderDocument> stored(
    WidgetTester tester,
    ProviderContainer container,
  ) async =>
      (await pumpUntilDone(
            tester,
            container
                .read(recordStoreProvider)
                .read(const RecordRef(RecordType.order, t3OrderId)),
          ))!
          as OrderDocument;

  Future<void> openWedges(WidgetTester tester) async {
    await tap(tester, inTicket(find.text('Cheesy Potato Wedges')));
    expect(find.byType(SentLineDialog), findsOne);
  }

  Future<void> openMenu(WidgetTester tester) async {
    await tap(tester, find.bySemanticsLabel('More actions'));
    expect(find.byType(PosMenuCard), findsOne);
  }

  List<String> menuRows(WidgetTester tester) => [
    for (final row in tester.widgetList<PosMenuRow>(find.byType(PosMenuRow)))
      row.label,
  ];

  PosMenuRow menuRow(WidgetTester tester, String label) =>
      tester.widget<PosMenuRow>(find.widgetWithText(PosMenuRow, label));

  /// Picks [reason] on the open approval and approves it as Faizal, then
  /// waits for [done].
  Future<void> approve(WidgetTester tester, String reason, Finder done) async {
    await tap(tester, inApproval(find.text(reason)));
    await enterPin(
      tester,
      faizalPin,
      within: find.byType(ManagerApprovalDialog),
    );
    await tapUntil(tester, inApproval(find.text('Approve void')), done);
  }

  /// A toast over the floor sits above its area switch and zoom pill.
  void expectOverTheFloor(WidgetTester tester, String toast) {
    expect(find.byType(TablesPage), findsOne);
    final rect = tester.getRect(find.text(toast));
    expect(rect.center.dx, closeTo(640, 12));
    expect(rect.bottom, lessThan(800 - 90));
  }

  group('a sent line', () {
    testWidgets('says when it went and whether it is served; Done and a tap '
        'outside close it', (tester) async {
      await pumpT3(tester);
      await openWedges(tester);
      expect(inDialog(find.text('1× Cheesy Potato Wedges')), findsOne);
      expect(inDialog(find.text('Sent at 2:05 pm, preparing')), findsOne);
      expect(
        tester
            .widget<PosSegmented<bool>>(
              inDialog(find.byType(PosSegmented<bool>)),
            )
            .value,
        isFalse,
      );
      await tap(tester, find.text('Done'));
      expect(find.byType(SentLineDialog), findsNothing);

      await tap(tester, inTicket(find.text('Spicy Chicken Combo')));
      expect(inDialog(find.text('2× Spicy Chicken Combo')), findsOne);
      expect(
        inDialog(
          find.text('Sent at 1:38 pm, served. Regular Fries, Iced Lemon Tea'),
        ),
        findsOne,
      );
      await tester.tapAt(const Offset(20, 400));
      await tester.pumpAndSettle();
      expect(find.byType(SentLineDialog), findsNothing);
    });

    testWidgets('turns to takeaway and back, the dialog open', (tester) async {
      final container = await pumpT3(tester);
      final before = ticket(container).bill;
      await openWedges(tester);

      await tapUntil(
        tester,
        inDialog(find.text('Takeaway')),
        find.text('Kitchen told to pack 1× Cheesy Potato Wedges'),
      );
      final packed = await stored(tester, container);
      expect(packed.line(t3LineId(4))!.takeaway, isTrue);
      expect(
        before.serviceCharge - packed.bill.serviceCharge,
        const Money.sen(118),
      );
      expect(
        tester
            .widget<PosSegmented<bool>>(
              inDialog(find.byType(PosSegmented<bool>)),
            )
            .value,
        isTrue,
      );

      // The side already on does nothing.
      await tap(tester, inDialog(find.text('Takeaway')));
      expect(await types(tester, container), ['LinesTakeawaySet']);

      await tapUntil(
        tester,
        inDialog(find.text('Dine-in')),
        find.text('Cheesy Potato Wedges back to dine-in'),
      );
      expect((await stored(tester, container)).bill, before);
      expect(find.byType(SentLineDialog), findsOne);
    });

    testWidgets('Void item: a reason and a manager, then off the bill', (
      tester,
    ) async {
      final container = await pumpT3(tester);
      expect(ticket(container).bill.total, const Money.sen(13152));
      await openWedges(tester);
      await tapUntil(
        tester,
        inDialog(find.text('Void item')),
        find.byType(ManagerApprovalDialog),
      );
      expect(find.byType(SentLineDialog), findsNothing);
      expect(inApproval(find.text('Void 1× Cheesy Potato Wedges')), findsOne);
      expect([
        for (final reason
            in tester
                .widget<ReasonList>(inApproval(find.byType(ReasonList)))
                .reasons)
          reason.label,
      ], _voidReasons);
      expect(
        tester
            .widget<PosButton>(
              inApproval(find.widgetWithText(PosButton, 'Approve void')),
            )
            .onPressed,
        isNull,
      );

      await approve(
        tester,
        'Wrong item entered',
        find.text('Cheesy Potato Wedges voided (Wrong item entered)'),
      );
      expect(inTicket(find.text('Cheesy Potato Wedges')), findsNothing);
      // 11.80, its 10% service charge and the 6% SST on both.
      expect(ticket(container).bill.total, const Money.sen(11777));
      final [envelope] = await envelopes(tester, container);
      expect(envelope['type'], 'LineVoided');
      expect(envelope['approval'], {
        'staff_id': 'stf-faizal',
        'permission': 'void_sent_line',
      });
      expect(
        envelope['payload'],
        allOf(
          containsPair('line_id', t3LineId(4)),
          containsPair('reason', 'Wrong item entered'),
        ),
      );
    });

    testWidgets('Cancel on the approval records nothing', (tester) async {
      final container = await pumpT3(tester);
      await openWedges(tester);
      await tapUntil(
        tester,
        inDialog(find.text('Void item')),
        find.byType(ManagerApprovalDialog),
      );
      await tap(tester, inApproval(find.text('Cancel')));
      expect(find.byType(ManagerApprovalDialog), findsNothing);
      expect(await types(tester, container), isEmpty);
      expect(inTicket(find.text('Cheesy Potato Wedges')), findsOne);
    });

    testWidgets('closes when its line leaves the ticket', (tester) async {
      final container = await pumpT3(tester);
      await openWedges(tester);
      final order = await stored(tester, container);
      await pumpUntilDone(
        tester,
        container
            .read(recordStoreProvider)
            .saveLocal(order.copyWith(status: OrderStatus.cancelled)),
      );
      await pumpUntil(tester, () => !shown(find.byType(SentLineDialog)));
      expect(find.byType(SentLineDialog), findsNothing);
      expect(find.byType(TicketPanel), findsOne);
    });

    testWidgets('once the order holds a payment, nothing changes', (
      tester,
    ) async {
      final container = await pumpT3(tester, paid: true);
      await openWedges(tester);
      expect(
        tester
            .widget<PosButton>(
              inDialog(find.widgetWithText(PosButton, 'Void item')),
            )
            .onPressed,
        isNull,
      );
      await tap(tester, inDialog(find.text('Takeaway')));
      expect(find.byType(SentLineDialog), findsOne);
      expect(await types(tester, container), isEmpty);
    });

    testWidgets('in training, voiding a real line is refused', (tester) async {
      final db = await floorDatabase(catalog, b01: false);
      await storeServerOrders(db, [t3OrderJson(catalog)]);
      await storeTraining(db);
      final container = await pumpStore(
        tester,
        db,
        catalog: catalog,
        overrides: [keepsOutletOrders],
      );
      await openTable(tester, container, 'T3');
      await openWedges(tester);
      await tapUntil(
        tester,
        inDialog(find.text('Void item')),
        find.byType(ManagerApprovalDialog),
      );
      await approve(
        tester,
        'Wrong item entered',
        find.text('End training first.'),
      );
      expect(await types(tester, container), isEmpty);
      expect(inTicket(find.text('Cheesy Potato Wedges')), findsOne);
    });
  });

  group('once part of the bill is paid', () {
    const fixed = "Part of this order is paid, so its items can't change";

    /// T3 with RM 10.00 of it paid, and a cheesecake still to send.
    Future<ProviderContainer> pumpPaid(WidgetTester tester) async {
      final container = await pumpT3(tester, unsent: [cheesecake], paid: true);
      await pumpUntil(tester, () => ticket(container).holdsPayment);
      expect(ticket(container).unsent, hasLength(1));
      return container;
    }

    testWidgets('a menu tile only says the items are fixed', (tester) async {
      final container = await pumpPaid(tester);
      final tile = itemByCode(catalog, 'COM-001').id;
      await tap(tester, find.byKey(ValueKey('tile-$tile')));
      expect(find.text(fixed), findsOne);
      expect(find.byType(ItemOptionsSheet), findsNothing);
      expect(ticket(container).unsent, hasLength(1));
      expect(await types(tester, container), isEmpty);
    });

    testWidgets("the new line's controls are off, and do nothing", (
      tester,
    ) async {
      final semantics = tester.ensureSemantics();
      final container = await pumpPaid(tester);
      for (final label in ['One more', 'One fewer', 'Remove', 'Edit']) {
        final control = inTicket(find.bySemanticsLabel(RegExp('^$label ')))
            .first;
        expect(
          tester.getSemantics(control).flagsCollection.isEnabled,
          Tristate.isFalse,
          reason: label,
        );
        await tester.tap(control, warnIfMissed: false);
        await tester.pumpAndSettle();
      }
      await tester.tap(inTicket(find.text('Takeaway')), warnIfMissed: false);
      await tester.pumpAndSettle();
      expect(find.byType(ItemOptionsSheet), findsNothing);
      final [line] = ticket(container).unsent;
      expect((line.quantity, line.takeaway), (1, false));
      expect(await types(tester, container), isEmpty);
      semantics.dispose();
    });

    testWidgets('Clear new items is off, Print bill is not', (tester) async {
      final container = await pumpPaid(tester);
      await openMenu(tester);
      expect(menuRow(tester, 'Clear new items').onTap, isNull);
      expect(menuRow(tester, 'Print bill').onTap, isNotNull);
      await tester.tap(find.text('Clear new items'), warnIfMissed: false);
      await tester.pumpAndSettle();
      expect(ticket(container).unsent, hasLength(1));
      expect(await types(tester, container), isEmpty);
    });

    testWidgets('both dining rows are off', (tester) async {
      final container = await pumpPaid(tester);
      await tap(tester, inTicket(find.text('Dine-in')).first);
      expect(find.text('Dining option'), findsOne);
      for (final row in ['Takeaway', 'Dine-in']) {
        await tester.tap(find.text(row).last, warnIfMissed: false);
        await tester.pumpAndSettle();
        expect(find.text('Dining option'), findsOne, reason: row);
      }
      expect(await types(tester, container), isEmpty);
    });

    testWidgets('the new items still go to the kitchen', (tester) async {
      final container = await pumpPaid(tester);
      final left = ticket(container).leftToPay;
      expect(left, ticket(container).bill.total - const Money.sen(1000));
      expect(find.text('Pay ${formatRinggit(left)} left'), findsOne);
      await tester.tap(find.text('Send 1 new'));
      await pumpUntil(tester, () => ticket(container).unsent.isEmpty);
      expect(await types(tester, container), ['RoundSent']);
      expect(ticket(container).leftToPay, left);
    });

    testWidgets('with nothing new, its bill still prints', (tester) async {
      final container = await pumpT3(tester, paid: true);
      await pumpUntil(tester, () => ticket(container).holdsPayment);
      final left = formatRinggit(ticket(container).leftToPay);
      expect(find.text('Pay $left left'), findsOne);
      await tapUntil(
        tester,
        find.text('Print bill'),
        find.text('Bill printed for Table T3'),
      );
      expect(await types(tester, container), ['BillPrinted']);
    });

    for (final language in AppLanguage.values) {
      for (final fresh in [true, false]) {
        testWidgets('${language.name}: RM 1,234.56 left fits its button '
            '${fresh ? 'beside Send' : 'beside Print bill'}', (tester) async {
          final order = withCardPayment(
            t3OrderJson(
              catalog,
              unsent: [
                if (fresh) tableLine(t3LineId(11), 'DES-001', quantity: 12),
              ],
            ),
          );
          order['bill'] = {
            ...order['bill']! as Map<String, Object?>,
            'total': 124456,
          };
          await pumpTable(
            tester,
            'T3',
            catalog: catalog,
            orders: [order],
            language: language,
          );
          expect(inTicket(find.textContaining('RM 1,234.56')), findsOne);
          final labels = find.descendant(
            of: inTicket(find.byType(PosButton)),
            matching: find.byType(RichText),
          );
          for (final label in labels.evaluate()) {
            final text = label.renderObject! as RenderParagraph;
            expect(
              text.didExceedMaxLines,
              isFalse,
              reason: text.text.toPlainText(),
            );
          }
        });
      }
    }
  });

  group('the order menu', () {
    testWidgets('sent and new items: every row, titled by the table alone', (
      tester,
    ) async {
      await pumpT3(tester, unsent: [cheesecake]);
      await openMenu(tester);
      expect(menuRows(tester), [
        'Print bill',
        'Move table',
        'Clear new items',
        'Void order',
      ]);
      final card = tester.widget<PosMenuCard>(find.byType(PosMenuCard));
      expect(card.title, 'Table T3');
      expect(card.subtitle, isNull);
    });

    testWidgets('nothing new: Move table and Void order', (tester) async {
      await pumpT3(tester);
      await openMenu(tester);
      expect(menuRows(tester), ['Move table', 'Void order']);
    });

    testWidgets('nothing sent: Cancel order, not Void', (tester) async {
      await pumpT3(tester, sent: false, unsent: [cheesecake]);
      await openMenu(tester);
      expect(menuRows(tester), [
        'Print bill',
        'Move table',
        'Clear new items',
        'Cancel order',
      ]);
    });

    testWidgets('an empty table has no ⋯', (tester) async {
      await pumpTable(tester, 'T3', catalog: catalog);
      expect(find.bySemanticsLabel('More actions'), findsNothing);
    });

    testWidgets('once every line was voided, Cancel order frees the table', (
      tester,
    ) async {
      final order = t3OrderJson(catalog, number: 421);
      for (final line
          in (order['lines']! as List<Object?>).cast<Map<String, Object?>>()) {
        line
          ..['status'] = 'voided'
          ..['void_reason'] = 'Customer cancelled';
      }
      final container = await pumpTable(
        tester,
        'T3',
        catalog: catalog,
        orders: [order],
      );
      expect(ticket(container).isEmpty, isTrue);
      await openMenu(tester);
      expect(menuRows(tester), ['Move table', 'Cancel order']);
    });

    testWidgets('a payment turns Move table and Void order off', (
      tester,
    ) async {
      await pumpT3(tester, paid: true, unsent: [cheesecake]);
      await openMenu(tester);
      expect(menuRow(tester, 'Move table').onTap, isNull);
      expect(menuRow(tester, 'Void order').onTap, isNull);
      expect(menuRow(tester, 'Print bill').onTap, isNotNull);
      // The reducer refuses it too (slice T10, call 10).
      expect(menuRow(tester, 'Clear new items').onTap, isNull);
    });

    testWidgets('Clear new items leaves what was sent', (tester) async {
      final container = await pumpT3(tester, unsent: [cheesecake]);
      await openMenu(tester);
      await tap(tester, find.text('Clear new items'));
      await tester.tap(find.text('Clear'));
      await pumpUntil(tester, () => ticket(container).unsent.isEmpty);
      expect(ticket(container).itemCount, 5);
      expect(inTicket(find.text('Table T3')), findsOne);
    });

    testWidgets('Move table waits for the new items', (tester) async {
      final container = await pumpT3(tester, unsent: [cheesecake]);
      await openMenu(tester);
      await tap(tester, find.text('Move table'));
      expect(
        find.text('Send or clear the new items before moving the table'),
        findsOne,
      );
      expect(inTicket(find.text('Table T3')), findsOne);
      expect(await types(tester, container), isEmpty);
    });
  });

  group('Print bill', () {
    Future<void> expectPrinted(
      WidgetTester tester,
      ProviderContainer container,
    ) async {
      expect(await types(tester, container), ['BillPrinted']);
      expect(inTicket(find.text('Table T3')), findsOne);
      expect(
        container.read(floorViewProvider)!.table(t3.tableId)!.state,
        TableState.billed,
      );
    }

    testWidgets('on the footer, with nothing new', (tester) async {
      final container = await pumpT3(tester);
      await tapUntil(
        tester,
        inTicket(find.text('Print bill')),
        find.text('Bill printed for Table T3'),
      );
      await expectPrinted(tester, container);
    });

    testWidgets('in the menu, while new items wait', (tester) async {
      final container = await pumpT3(tester, unsent: [cheesecake]);
      expect(inTicket(find.text('Print bill')), findsNothing);
      await openMenu(tester);
      await tapUntil(
        tester,
        find.text('Print bill'),
        find.text('Bill printed for Table T3'),
      );
      await expectPrinted(tester, container);
    });
  });

  testWidgets('Void order: a reason and a manager, then the floor with the '
      'table free', (tester) async {
    final container = await pumpT3(tester, unsent: [cheesecake]);
    await openMenu(tester);
    await tapUntil(
      tester,
      find.text('Void order'),
      find.byType(ManagerApprovalDialog),
    );
    expect(inApproval(find.text('Void order T1-0421, Table T3')), findsOne);

    const toast = 'Order T1-0421 voided. Table T3 is free';
    await approve(tester, 'Customer cancelled', find.text(toast));
    expect(container.read(routerProvider).state.uri.path, '/tables');
    expectOverTheFloor(tester, toast);
    expect(
      container.read(floorViewProvider)!.table(t3.tableId)!.state,
      TableState.free,
    );
    final order = await stored(tester, container);
    expect(order.status, OrderStatus.voided);
    expect(order.voidReason, 'Customer cancelled');
    final [envelope] = await envelopes(tester, container);
    expect(envelope['approval'], {
      'staff_id': 'stf-faizal',
      'permission': 'void_unpaid_order',
    });
  });

  testWidgets('in training, voiding a real order is refused', (tester) async {
    final db = await floorDatabase(catalog, b01: false);
    await storeServerOrders(db, [t3OrderJson(catalog)]);
    await storeTraining(db);
    final container = await pumpStore(
      tester,
      db,
      catalog: catalog,
      overrides: [keepsOutletOrders],
    );
    await openTable(tester, container, 'T3');
    await openMenu(tester);
    await tapUntil(
      tester,
      find.text('Void order'),
      find.byType(ManagerApprovalDialog),
    );
    await approve(
      tester,
      'Customer cancelled',
      find.text('End training first.'),
    );
    expect(await types(tester, container), isEmpty);
    expect((await stored(tester, container)).status, OrderStatus.open);
    expect(container.read(routerProvider).state.uri.path, isNot('/tables'));
  });

  testWidgets('Cancel order with nothing sent: a reason, no PIN, then the '
      'floor with the table free', (tester) async {
    final container = await pumpT3(tester, sent: false, unsent: [cheesecake]);
    await openMenu(tester);
    await tapUntil(
      tester,
      find.text('Cancel order'),
      find.byType(CancelOrderDialog),
    );
    expect(find.textContaining('Order T1-0421 '), findsOne);
    final dialog = find.byType(CancelOrderDialog);
    final reason = tester.widget<CancelOrderDialog>(dialog).reasons.first.label;
    await tap(tester, find.text(reason));

    const toast = 'Order cancelled and saved to history';
    await tapUntil(
      tester,
      find.descendant(of: dialog, matching: find.text('Cancel order')),
      find.text(toast),
    );
    expect(container.read(routerProvider).state.uri.path, '/tables');
    expectOverTheFloor(tester, toast);
    expect(
      container.read(floorViewProvider)!.table(t3.tableId)!.state,
      TableState.free,
    );
    final order = await stored(tester, container);
    expect(order.status, OrderStatus.cancelled);
    expect(order.cancelReason, reason);
  });
}

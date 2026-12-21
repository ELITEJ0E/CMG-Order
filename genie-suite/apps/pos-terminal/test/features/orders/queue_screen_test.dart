import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/ui/history_table.dart';
import 'package:pos_terminal/features/orders/ui/queue_board.dart';
import 'package:pos_terminal/features/orders/ui/queue_card.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/shell/ui/count_badge.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import '../../helpers/order_screen.dart';
import '../../helpers/orders_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/queue_orders.dart';

const RoundStatus _new = RoundStatus.newRound;
const RoundStatus _preparing = RoundStatus.preparing;
const RoundStatus _ready = RoundStatus.ready;

/// The Orders hub's Queue on screen (f03, slice T15a).
void main() {
  Finder card(String number) => find.ancestor(
    of: find.text(number),
    matching: find.byType(QueueCardView),
  );
  Finder button(String number, String label) => find.descendant(
    of: card(number),
    matching: find.widgetWithText(PosButton, label),
  );
  Finder onCard(String number, String text) =>
      find.descendant(of: card(number), matching: find.text(text));

  bool filled(WidgetTester tester, Finder button) =>
      tester.widget<PosButton>(button).variant == PosButtonVariant.primary;

  /// Lets a move reach the store and its guard end.
  Future<void> settle(WidgetTester tester) async {
    // The store's work needs the clock to move in steps.
    for (var i = 0; i < 50; i++) {
      await tester.pump(const Duration(milliseconds: 10));
    }
    await tester.pumpAndSettle();
  }

  List<int> counts(ProviderContainer container) {
    final queue = container.read(kitchenQueueProvider)!;
    return [queue.newCards.length, queue.preparing.length, queue.ready.length];
  }

  testWidgets('Orders opens on the Queue, with its count, each card in its '
      'column', (tester) async {
    await pumpQueue(tester, f03Orders());
    expect(find.byType(QueueBoard), findsOne);
    expect(find.widgetWithText(CountBadge, '4'), findsOne);
    expect(find.text('No orders'), findsNothing);

    expect(onCard('T1-0419', 'POS'), findsOne);
    expect(onCard('T1-0419', '0 min'), findsOne);
    expect(onCard('T1-0419', '1× Classic Burger Combo'), findsOne);
    expect(onCard('T1-0419', 'Onion Rings'), findsOne);
    expect(onCard('T1-0419', 'No pickles'), findsOne);
    expect(onCard('T1-0420', '6 min'), findsOne);
    expect(onCard('T1-0418', 'Dine-in, T7'), findsOne);
    expect(onCard('T1-0418', '12 min late'), findsOne);
    expect(onCard('T1-0418', '2× Café Latte'), findsOne);
    expect(onCard('T1-0417', 'Ready 0 min'), findsOne);

    expect(filled(tester, button('T1-0419', 'Start')), isFalse);
    expect(filled(tester, button('T1-0420', 'Ready')), isFalse);
    expect(filled(tester, button('T1-0418', 'Ready')), isTrue);
    expect(filled(tester, button('T1-0417', 'Collected')), isTrue);
  });

  testWidgets('the three buttons and the Undo, each with its toast', (
    tester,
  ) async {
    final container = await pumpQueue(tester, [
      queueOrderJson(1, rounds: [(_new, 3)]),
    ]);
    await tester.tap(button('T1-0001', 'Start'));
    await settle(tester);
    expect(counts(container), [0, 1, 0]);
    expect(find.textContaining('Order T1-0001'), findsNothing);
    expect(onCard('T1-0001', '3 min'), findsOne);

    await tester.tap(button('T1-0001', 'Ready'));
    await settle(tester);
    expect(counts(container), [0, 0, 1]);
    expect(find.text('Order T1-0001 ready'), findsOne);
    expect(onCard('T1-0001', 'Ready 0 min'), findsOne);

    await tester.tap(button('T1-0001', 'Collected'));
    await settle(tester);
    expect(counts(container), [0, 0, 0]);
    expect(find.byType(CountBadge), findsNothing);
    expect(find.text('No orders'), findsNWidgets(3));
    expect(find.text('Order T1-0001 collected'), findsOne);

    await tester.tap(find.text('Undo'));
    await settle(tester);
    expect(counts(container), [0, 0, 1]);
    expect(find.text('Order T1-0001 collected'), findsNothing);
  });

  testWidgets('the Undo still works from another tab, and does nothing once '
      'the till is locked', (tester) async {
    final container = await pumpQueue(tester, [
      queueOrderJson(1, rounds: [(_ready, 3)]),
      queueOrderJson(2, rounds: [(_ready, 2)]),
    ]);
    await tester.tap(button('T1-0001', 'Collected'));
    await settle(tester);
    container.read(routerProvider).go(ShellTab.tables.path);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Undo'));
    await settle(tester);

    container.read(routerProvider).go(ShellTab.orders.path);
    await settle(tester);
    expect(counts(container), [0, 0, 2]);
    expect(card('T1-0001'), findsOne);
    await tester.tap(button('T1-0002', 'Collected'));
    await settle(tester);
    container.read(signedInStaffProvider.notifier).lock();
    await tester.pumpAndSettle();
    if (find.text('Undo').evaluate().isNotEmpty) {
      await tester.tap(find.text('Undo'));
      await settle(tester);
    }
    expect(tester.takeException(), isNull);
    expect(counts(container), [0, 0, 1]);
  });

  testWidgets('a double tap on Collected takes one card; the next can go '
      'after a moment', (tester) async {
    final container = await pumpQueue(tester, [
      for (var i = 1; i <= 3; i++) queueOrderJson(i, rounds: [(_ready, 9 - i)]),
    ]);
    final spot = tester.getCenter(button('T1-0001', 'Collected'));
    await tester.tapAt(spot);
    await pumpUntil(tester, () => card('T1-0001').evaluate().isEmpty);
    // The next card stands under the finger by now.
    expect(card('T1-0001'), findsNothing);
    await tester.tapAt(spot);
    await settle(tester);
    expect(counts(container), [0, 0, 2]);

    await tester.tapAt(spot);
    await settle(tester);
    expect(counts(container), [0, 0, 1]);
  });

  testWidgets('a round whose items were all voided is cleared', (tester) async {
    final container = await pumpQueue(tester, [
      queueOrderJson(
        1,
        table: 'T7',
        rounds: [(_new, 12)],
        lines: [queueLine('SID-001', voided: true)],
      ),
    ]);
    expect(filled(tester, button('T1-0001', 'Clear')), isFalse);
    expect(button('T1-0001', 'Start'), findsNothing);
    final name = tester.widget<Text>(onCard('T1-0001', '1× Regular Fries'));
    expect(name.style!.decoration, TextDecoration.lineThrough);

    await tester.tap(button('T1-0001', 'Clear'));
    await settle(tester);
    expect(find.text('Order T1-0001 cleared'), findsOne);
    expect(counts(container), [0, 0, 0]);
  });

  testWidgets("a table's second round, a takeaway line, the order's note and "
      'a refunded order say so', (tester) async {
    await pumpQueue(tester, [
      queueOrderJson(
        1,
        table: 'T7',
        note: 'Birthday table',
        rounds: [(_preparing, 4), (_new, 1)],
        lines: [
          queueLine('SID-001'),
          queueLine(
            'COM-001',
            round: 2,
            takeaway: true,
            options: ['Onion Rings'],
          ),
        ],
      ),
      queueOrderJson(2, rounds: [(_ready, 1)], status: OrderStatus.refunded),
    ]);
    expect(find.text('Dine-in, T7, round 1'), findsOne);
    expect(find.text('Dine-in, T7, round 2'), findsOne);
    // The order's note is on each of its cards.
    expect(find.text('Order note'), findsNWidgets(2));
    expect(find.text('Birthday table'), findsNWidgets(2));
    final toGo = find.descendant(
      of: find.byType(QueueCardView),
      matching: find.text('Takeaway'),
    );
    expect(toGo, findsOne);
    expect(
      tester.getTopLeft(toGo).dy,
      lessThan(tester.getTopLeft(find.text('Onion Rings')).dy),
    );
    expect(onCard('T1-0002', 'Refunded'), findsOne);
  });

  testWidgets('the waits grow as the clock moves', (tester) async {
    final clock = StreamController<DateTime>();
    addTearDown(() => unawaited(clock.close()));
    await pumpQueue(
      tester,
      [
        queueOrderJson(1, rounds: [(_preparing, 4)]),
        queueOrderJson(2, rounds: [(_ready, 0)]),
      ],
      overrides: [wallClockProvider.overrideWith((ref) => clock.stream)],
    );
    expect(onCard('T1-0001', '4 min'), findsOne);

    clock.add(testNow.add(const Duration(minutes: 6)));
    await tester.pumpAndSettle();
    expect(onCard('T1-0001', '10 min late'), findsOne);
    expect(filled(tester, button('T1-0001', 'Ready')), isTrue);
    expect(onCard('T1-0002', 'Ready 6 min'), findsOne);
  });

  testWidgets("a press on an order voided meanwhile says it's no longer in "
      'the kitchen', (tester) async {
    final container = await pumpQueue(
      tester,
      [
        queueOrderJson(
          1,
          table: 'T7',
          rounds: [(_new, 1)],
          status: OrderStatus.voided,
        ),
      ],
      // The board as it was before the void.
      overrides: [
        outletKitchenOrdersProvider.overrideWithValue(
          AsyncData([
            queueOrder(1, table: 'T7', rounds: [(_new, 1)]),
          ]),
        ),
      ],
    );
    expect(container.read(kitchenQueueProvider)!.count, 1);
    await tester.tap(button('T1-0001', 'Start'));
    await settle(tester);
    expect(find.text('Order T1-0001 is no longer in the kitchen'), findsOne);
  });

  testWidgets('Queue is disabled with nothing shown until the store is '
      'read', (tester) async {
    final orders = StreamController<List<OrderDocument>>();
    addTearDown(() => unawaited(orders.close()));
    await pumpQueue(
      tester,
      const [],
      overrides: [
        outletKitchenOrdersProvider.overrideWith((ref) => orders.stream),
      ],
    );
    expect(find.text('No orders'), findsNothing);
    await tester.tap(find.text('Order history'));
    await tester.pumpAndSettle();
    expect(find.byType(HistoryTable), findsOne);
    await tester.tap(find.text('Queue'));
    await tester.pumpAndSettle();
    expect(find.byType(HistoryTable), findsOne);

    orders.add(const []);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Queue'));
    await tester.pumpAndSettle();
    expect(find.text('No orders'), findsNWidgets(3));
  });

  testWidgets('the hub keeps the part last seen; the history is read when '
      'chosen, its filters staying', (tester) async {
    final repository = FakeOrderHistoryRepository(orders: f04Orders());
    final container = await pumpQueue(
      tester,
      f03Orders(),
      overrides: [orderHistoryRepositoryProvider.overrideWithValue(repository)],
    );
    expect(repository.reads, isEmpty);

    await tester.tap(find.text('Order history'));
    await tester.pumpAndSettle();
    expect(repository.reads, hasLength(1));
    expect(shownNumbers(container), hasLength(f04Orders().length));

    container.read(routerProvider).go(ShellTab.tables.path);
    await tester.pumpAndSettle();
    container.read(routerProvider).go(ShellTab.orders.path);
    await tester.pumpAndSettle();
    expect(find.byType(HistoryTable), findsOne);
    expect(repository.reads, hasLength(2));

    await tester.enterText(find.byType(EditableText), 'pasta');
    await tester.pumpAndSettle(const Duration(milliseconds: 400));
    final read = repository.reads.length;
    await tester.tap(find.text('Queue'));
    await tester.pumpAndSettle();
    expect(find.byType(QueueBoard), findsOne);
    expect(repository.reads, hasLength(read));

    await tester.tap(find.text('Order history'));
    await tester.pumpAndSettle();
    expect(repository.reads, hasLength(read + 1));
    expect(container.read(orderHistoryProvider).filters.query, 'pasta');
  });

  testWidgets('Incoming and Find delivery order stay disabled', (tester) async {
    await pumpQueue(tester, f03Orders());
    await tester.tap(find.text('Incoming'));
    await tester.pumpAndSettle();
    expect(find.byType(QueueBoard), findsOne);
    expect(
      tester
          .widget<PosButton>(
            find.widgetWithText(PosButton, 'Find delivery order'),
          )
          .onPressed,
      isNull,
    );
  });

  for (final language in AppLanguage.values) {
    testWidgets('long names, a 100-letter note and late tables fit in '
        '${language.name}', (tester) async {
      await pumpQueue(tester, [
        for (final (i, status) in [_new, _preparing, _ready].indexed)
          queueOrderJson(
            i + 1,
            table: 'T7',
            note: 'n' * 100,
            rounds: [(status, 123), (status, 125)],
            lines: [
              queueLine('SID-001'),
              queueLine(
                'COM-001',
                round: 2,
                quantity: 12,
                note: 'No onions, sauce on the side please ' * 3,
                options: ['A very long option name indeed ' * 3],
              ),
            ],
          ),
      ], language: language);
      expect(tester.takeException(), isNull);
      expect(find.byType(QueueCardView), findsAtLeast(3));
    });
  }

  testWidgets('30 cards in a column scroll by themselves', (tester) async {
    await pumpQueue(tester, [
      for (var i = 1; i <= 30; i++) queueOrderJson(i, rounds: [(_new, 31 - i)]),
      queueOrderJson(40, rounds: [(_ready, 1)]),
    ]);
    expect(find.widgetWithText(CountBadge, '31'), findsOne);
    expect(card('T1-0030'), findsNothing);
    final ready = tester.getTopLeft(card('T1-0040'));
    await tester.dragUntilVisible(
      card('T1-0030'),
      find.byType(ListView).first,
      const Offset(0, -400),
    );
    await tester.pumpAndSettle();
    expect(card('T1-0030'), findsOne);
    expect(tester.getTopLeft(card('T1-0040')), ready);
  });
}

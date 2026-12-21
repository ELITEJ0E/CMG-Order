import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';
import 'package:pos_terminal/features/orders/ui/order_detail_dialog.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import '../../helpers/fakes.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/orders_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

/// Order history (T8b): the hub, the filters, the table's states, the
/// detail and a whole refund through the manager's approval.

PosButton _button(WidgetTester tester, String label) =>
    tester.widget<PosButton>(find.widgetWithText(PosButton, label).last);

/// The row reading [number].
Finder _row(String number) => find
    .ancestor(
      of: find.text(number),
      matching: find.byWidgetPredicate((w) => w is GestureDetector),
    )
    .first;

/// Taps [label] in [number]'s row.
Future<void> _tapInRow(WidgetTester tester, String number, String label) async {
  await tester.tap(
    find.descendant(
      of: _row(number),
      matching: find.widgetWithText(PosButton, label),
    ),
  );
  await tester.pumpAndSettle();
}

/// Picks [option] in the pill reading [pill].
Future<void> _pick(WidgetTester tester, String pill, String option) async {
  await tester.tap(find.text(pill));
  await tester.pumpAndSettle();
  await tester.tap(find.text(option).last);
  await tester.pumpAndSettle();
}

/// From T1-0418's detail to its reason step, [reason] picked.
Future<void> _toReason(WidgetTester tester, {String? reason}) async {
  await _tapInRow(tester, 'T1-0418', 'Details');
  await tester.tap(find.widgetWithText(PosButton, 'Refund RM 51.42'));
  await tester.pumpAndSettle();
  if (reason != null) {
    await tester.tap(find.text(reason));
    await tester.pumpAndSettle();
  }
}

/// A voided takeaway with its detail.
FakeHistoryOrder _voided() {
  final json = historyOrderJson(
    displayNumber: 'T1-0416',
    lines: const [(name: 'Loaded Fries', quantity: 1, unitPrice: 1390)],
    bill: (gross: 1390, serviceCharge: 0, tax: 83, total: 1473),
    payments: const [],
    openedAt: outletTime(14, 2),
    closedAt: outletTime(14, 3),
    status: 'voided',
  );
  return (row: historyRowOf(json), json: json);
}

/// A cancelled takeaway with its detail.
FakeHistoryOrder _cancelled() {
  final json = historyOrderJson(
    displayNumber: 'T1-0413',
    lines: const [(name: 'Hash Brown', quantity: 1, unitPrice: 640)],
    bill: (gross: 640, serviceCharge: 0, tax: 38, total: 678),
    payments: const [],
    openedAt: outletTime(13, 30),
    closedAt: outletTime(13, 31),
    status: 'cancelled',
  );
  return (row: historyRowOf(json), json: json);
}

/// A RefundActions whose refund the local reducer refuses with [code].
class _Refusing extends RefundActions {
  new(this.code);

  final RejectionCode code;

  @override
  Future<OrderDocument> refundWhole({
    required OrderDocument order,
    required Map<String, Object?>? serverJson,
    required ReasonChoice reason,
    required Approval approval,
  }) async => throw CommandRejected(code);
}

void main() {
  testWidgets('the hub draws the history, newest first, with Incoming, '
      'Queue and Find delivery order disabled', (tester) async {
    final repository = FakeOrderHistoryRepository(orders: f04Orders());
    final container = await pumpOrders(tester, repository: repository);

    expect(find.text('Orders'), findsWidgets);
    expect(shownNumbers(container).take(3), ['T1-0421', 'T1-0418', 'T2-0241']);
    expect(find.text('2× Café Latte, 1× Chocolate Lava Cake'), findsOneWidget);
    expect(_button(tester, 'Find delivery order').onPressed, isNull);
    expect(repository.reads, hasLength(1));
    expect(repository.reads.single.query.businessDate, '2026-12-10');
    expect(repository.reads.single.query.search, isNull);

    await tester.tap(find.text('Incoming'));
    await tester.pumpAndSettle();
    expect(find.text('Order history'), findsOneWidget);
    expect(repository.reads, hasLength(1));
  });

  testWidgets('typing searches once, after the pause', (tester) async {
    final repository = FakeOrderHistoryRepository(orders: f04Orders());
    final container = await pumpOrders(tester, repository: repository);

    for (final text in ['l', 'la', 'latte']) {
      await tester.enterText(find.byType(EditableText), text);
      await tester.pump(const Duration(milliseconds: 100));
    }
    expect(repository.reads, hasLength(1));
    await tester.pumpAndSettle(const Duration(milliseconds: 400));

    expect(repository.reads, hasLength(2));
    expect(repository.reads.last.query.search, 'latte');
    expect(shownNumbers(container), ['T1-0418']);
  });

  testWidgets("each pill's menu filters the history, and Clear filters "
      'resets all and reads again', (tester) async {
    final morning = plainRow('T1-0402', outletTime(12, 10), 2580, [
      (2, 'Café Latte'),
    ]);
    final repository = FakeOrderHistoryRepository(
      orders: [...f04Orders(), (row: morning, json: null)],
    );
    final container = await pumpOrders(tester, repository: repository);
    expect(find.text('Clear filters'), findsNothing);

    await _pick(tester, 'Status: All', 'Refunded');
    expect(find.text('Status: Refunded'), findsOneWidget);
    expect(repository.reads.last.query.statuses, [
      OrderStatus.partiallyRefunded,
      OrderStatus.refunded,
    ]);
    expect(shownNumbers(container), ['T1-0415']);

    await _pick(tester, 'Channel: All', 'POS');
    expect(find.text('Channel: POS'), findsOneWidget);
    expect(shownNumbers(container), ['T1-0415']);

    // Last hour: orders from 1:31 pm (the clock reads 2:31 pm).
    await _pick(tester, 'Status: Refunded', 'All');
    await _pick(tester, 'Today', 'Last hour');
    expect(find.text('Last hour'), findsOneWidget);
    expect(shownNumbers(container), isNot(contains('T1-0402')));
    expect(shownNumbers(container), contains('T1-0414'));

    final reads = repository.reads.length;
    await tester.tap(find.text('Clear filters'));
    await tester.pumpAndSettle();
    expect(find.text('Today'), findsOneWidget);
    expect(find.text('Channel: All'), findsOneWidget);
    expect(find.text('Status: All'), findsOneWidget);
    expect(find.text('Clear filters'), findsNothing);
    expect(repository.reads.length, greaterThan(reads));
    expect(shownNumbers(container), hasLength(10));
  });

  testWidgets('Time flips the sort: oldest first, then newest again', (
    tester,
  ) async {
    final container = await pumpOrders(tester);
    expect(find.bySemanticsLabel('Sort by time, newest first'), findsOneWidget);

    await tester.tap(find.text('Time'));
    await tester.pumpAndSettle();
    expect(shownNumbers(container).first, 'T1-0414');
    expect(find.bySemanticsLabel('Sort by time, oldest first'), findsOneWidget);

    await tester.tap(find.text('Time'));
    await tester.pumpAndSettle();
    expect(shownNumbers(container).first, 'T1-0421');
  });

  testWidgets('scrolling to the end reads the next page', (tester) async {
    final orders = [
      for (var i = 0; i < 60; i++)
        (
          row: plainRow(
            'T1-${(500 - i).toString().padLeft(4, '0')}',
            outletTime(14, 30).subtract(Duration(minutes: i)),
            1000 + i,
            [(1, 'Café Latte')],
          ),
          json: null,
        ),
    ];
    final repository = FakeOrderHistoryRepository(orders: orders);
    final container = await pumpOrders(tester, repository: repository);
    expect(shownNumbers(container), hasLength(50));
    expect(repository.reads.single.limit, 50);

    await tester.fling(find.text('T1-0495'), const Offset(0, -3000), 3000);
    await tester.pumpAndSettle();
    expect(repository.reads, hasLength(2));
    expect(repository.reads.last.cursor, '50');
    expect(shownNumbers(container), hasLength(60));
  });

  testWidgets('no orders yet, and no match with a filter on', (tester) async {
    await pumpOrders(tester, repository: FakeOrderHistoryRepository());
    expect(find.text('No orders yet today'), findsOneWidget);
    expect(find.text('Clear filters'), findsNothing);

    await _pick(tester, 'Status: All', 'Voided');
    expect(find.text('No orders match these filters'), findsOneWidget);
    expect(find.widgetWithText(PosButton, 'Clear filters'), findsNWidgets(2));
  });

  testWidgets('offline: the message, and Try again reads again', (
    tester,
  ) async {
    final repository = FakeOrderHistoryRepository(
      orders: f04Orders(),
      failure: const HistoryOffline(),
    );
    final container = await pumpOrders(tester, repository: repository);
    expect(find.text('Order history needs a connection.'), findsOneWidget);

    repository.failure = null;
    await tester.tap(find.widgetWithText(PosButton, 'Try again'));
    await tester.pumpAndSettle();
    expect(find.text('Order history needs a connection.'), findsNothing);
    expect(shownNumbers(container), hasLength(9));
  });

  testWidgets('Details and a tap on the row open the detail', (tester) async {
    await pumpOrders(tester);
    await _tapInRow(tester, 'T1-0418', 'Details');
    expect(find.byType(OrderDetailDialog), findsOneWidget);
    expect(find.text('Order T1-0418'), findsOneWidget);
    expect(find.text('Paid by card at 2:24 pm, Dine-in T7'), findsOneWidget);
    expect(find.text('Service charge 10%'), findsOneWidget);
    expect(find.text('RM 51.42'), findsWidgets);
    expect(find.text('The refund goes back to the card.'), findsOneWidget);

    await tester.tap(find.byType(DialogCloseButton));
    await tester.pumpAndSettle();
    expect(find.byType(OrderDetailDialog), findsNothing);

    await tester.tap(find.text('2× Café Latte, 1× Chocolate Lava Cake'));
    await tester.pumpAndSettle();
    expect(find.text('Order T1-0418'), findsOneWidget);
  });

  testWidgets('Refund: the reason step, Cancel back to the detail, then a '
      'reason, the approval, the toast, and the row reads Refunded', (
    tester,
  ) async {
    final container = await pumpOrders(tester);
    await _toReason(tester);
    expect(find.text('Refund order T1-0418'), findsOneWidget);
    expect(find.text('Subtotal'), findsNothing);
    expect(find.text('Wrong item entered'), findsOneWidget);
    expect(_button(tester, 'Refund RM 51.42').onPressed, isNull);

    await tester.tap(find.widgetWithText(PosButton, 'Cancel'));
    await tester.pumpAndSettle();
    expect(find.text('Order T1-0418'), findsOneWidget);
    expect(find.text('Subtotal'), findsOneWidget);

    await tester.tap(find.widgetWithText(PosButton, 'Refund RM 51.42'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Customer cancelled'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(PosButton, 'Refund RM 51.42'));
    await tester.pumpAndSettle();
    expect(find.byType(OrderDetailDialog), findsNothing);
    expect(find.byType(ManagerApprovalDialog), findsOneWidget);
    expect(
      find.text('Refund order T1-0418, RM 51.42 (Customer cancelled)'),
      findsOneWidget,
    );

    await enterPin(
      tester,
      faizalPin,
      within: find.byType(ManagerApprovalDialog),
    );
    await tester.tap(find.widgetWithText(PosButton, 'Approve'));
    await pumpUntil(
      tester,
      () => find.text('Order T1-0418 refunded').evaluate().isNotEmpty,
    );
    await tester.pumpAndSettle();

    final stored =
        await container
                .read(recordStoreProvider)
                .read(RecordRef(RecordType.order, orderIdOf(418)))
            as OrderDocument?;
    expect(stored?.status, OrderStatus.refunded);
    expect(stored?.refunds.single.reason, 'Customer cancelled');
    expect(stored?.refunds.single.approvedBy, faizal.id);
    final row = container
        .read(orderHistoryProvider)
        .rows
        .firstWhere((row) => row.displayNumber == 'T1-0418');
    expect(row.status, OrderStatus.refunded);
    expect(
      find.descendant(of: _row('T1-0418'), matching: find.text('Refunded')),
      findsOneWidget,
    );
  });

  testWidgets('Cancel on the approval records nothing', (tester) async {
    final container = await pumpOrders(tester);
    await _toReason(tester, reason: 'Customer cancelled');
    await tester.tap(find.widgetWithText(PosButton, 'Refund RM 51.42'));
    await tester.pumpAndSettle();
    await tester.tap(
      find.descendant(
        of: find.byType(ManagerApprovalDialog),
        matching: find.widgetWithText(PosButton, 'Cancel'),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.byType(ManagerApprovalDialog), findsNothing);
    expect(find.byType(OrderDetailDialog), findsNothing);
    expect(
      await container
          .read(recordStoreProvider)
          .read(RecordRef(RecordType.order, orderIdOf(418))),
      isNull,
    );
    expect(find.text('Order T1-0418 refunded'), findsNothing);
  });

  testWidgets('a refunded or voided order shows Reprint only', (tester) async {
    await pumpOrders(
      tester,
      repository: FakeOrderHistoryRepository(
        orders: [_voided(), f04Orders()[7]],
      ),
    );
    for (final number in ['T1-0415', 'T1-0416']) {
      await _tapInRow(tester, number, 'Details');
      expect(find.text('Order $number'), findsOneWidget);
      expect(find.widgetWithText(PosButton, 'Reprint'), findsWidgets);
      expect(find.textContaining('Refund RM'), findsNothing);
      expect(find.textContaining('The refund'), findsNothing);
      await tester.tap(find.byType(DialogCloseButton));
      await tester.pumpAndSettle();
    }
  });

  testWidgets('the day closed: the note, no refund', (tester) async {
    await pumpOrders(
      tester,
      businessDay: BusinessDayClosed(
        closed: DateTime(2026, 12, 10),
        next: DateTime(2026, 12, 11),
      ),
    );
    await _tapInRow(tester, 'T1-0418', 'Details');
    expect(find.text('Open the business day to refund.'), findsOneWidget);
    expect(find.textContaining('Refund RM'), findsNothing);
  });

  testWidgets('training: no real order, so no real refund (T16b)', (
    tester,
  ) async {
    await pumpOrders(tester, training: true);
    expect(find.text('T1-0418'), findsNothing);
    expect(find.text('No practice orders yet'), findsOneWidget);
    expect(
      find.text('Practice orders show here as they are paid.'),
      findsOneWidget,
    );
  });

  testWidgets('Reprint toasts, on a row and in the detail', (tester) async {
    await pumpOrders(tester);
    await _tapInRow(tester, 'T1-0421', 'Reprint');
    expect(find.text('Reprinting T1-0421'), findsOneWidget);

    await _tapInRow(tester, 'T1-0418', 'Details');
    await tester.tap(find.widgetWithText(PosButton, 'Reprint').last);
    await tester.pump();
    expect(find.text('Reprinting T1-0418'), findsOneWidget);
    expect(find.byType(OrderDetailDialog), findsOneWidget);
  });

  for (final (code, toast) in [
    (RejectionCode.refundExceedsPaid, 'This order has nothing left to refund.'),
    (RejectionCode.orderNotCompleted, 'Only a paid order can be refunded.'),
    // Training is hidden here; the server had it still (T16b).
    (RejectionCode.trainingMode, 'Training has just ended. Try again.'),
    (RejectionCode.refundExists, "The refund wasn't recorded (refund_exists)."),
  ]) {
    testWidgets('a refund refused as ${code.value}: the toast "$toast", '
        'nothing refunded', (tester) async {
      final container = await pumpOrders(
        tester,
        overrides: [refundActionsProvider.overrideWith(() => _Refusing(code))],
      );
      await _toReason(tester, reason: 'Customer cancelled');
      await tester.tap(find.widgetWithText(PosButton, 'Refund RM 51.42'));
      await tester.pumpAndSettle();
      await enterPin(
        tester,
        faizalPin,
        within: find.byType(ManagerApprovalDialog),
      );
      await tester.tap(find.widgetWithText(PosButton, 'Approve'));
      await pumpUntil(tester, () => find.text(toast).evaluate().isNotEmpty);
      expect(find.text(toast), findsOneWidget);
      expect(find.text('Order T1-0418 refunded'), findsNothing);
      expect(
        container
            .read(orderHistoryProvider)
            .rows
            .firstWhere((row) => row.displayNumber == 'T1-0418')
            .status,
        OrderStatus.completed,
      );
    });
  }

  testWidgets("the detail's read fails offline: the message in the dialog, "
      'no Refund', (tester) async {
    final repository = FakeOrderHistoryRepository(orders: f04Orders());
    await pumpOrders(tester, repository: repository);
    repository.failure = const HistoryOffline();
    await _tapInRow(tester, 'T1-0418', 'Details');
    expect(find.byType(OrderDetailDialog), findsOneWidget);
    expect(
      find.descendant(
        of: find.byType(OrderDetailDialog),
        matching: find.text('Order history needs a connection.'),
      ),
      findsOneWidget,
    );
    expect(find.textContaining('Refund RM'), findsNothing);
    expect(find.text('Subtotal'), findsNothing);
  });

  testWidgets("the detail's read fails otherwise: \"didn't load\" in the "
      'dialog', (tester) async {
    final repository = FakeOrderHistoryRepository(orders: f04Orders());
    await pumpOrders(tester, repository: repository);
    repository.failure = const HistoryFailed(ApiBadResponse(status: 500));
    await _tapInRow(tester, 'T1-0418', 'Details');
    expect(
      find.descendant(
        of: find.byType(OrderDetailDialog),
        matching: find.text("Order history didn't load."),
      ),
      findsOneWidget,
    );
    expect(find.text('Order history needs a connection.'), findsNothing);
  });

  testWidgets('a cancelled order: its Cancelled row, and a detail with '
      'Reprint only', (tester) async {
    await pumpOrders(
      tester,
      repository: FakeOrderHistoryRepository(orders: [_cancelled()]),
    );
    expect(
      find.descendant(of: _row('T1-0413'), matching: find.text('Cancelled')),
      findsOneWidget,
    );
    await _tapInRow(tester, 'T1-0413', 'Details');
    expect(find.text('Order T1-0413'), findsOneWidget);
    expect(
      find.textContaining('Cancelled, ordered at 1:30 pm'),
      findsOneWidget,
    );
    expect(find.widgetWithText(PosButton, 'Reprint'), findsWidgets);
    expect(find.textContaining('Refund RM'), findsNothing);
    expect(find.textContaining('The refund'), findsNothing);
  });
  group('the page stays mounted: the history reads again', () {
    FakeHistoryOrder newSale() => (
      row: plainRow('T1-0422', outletTime(14, 40), 1200, [(1, 'Cola')]),
      json: null,
    );

    testWidgets('when the Orders tab is shown again, keeping its filters', (
      tester,
    ) async {
      final repository = FakeOrderHistoryRepository(orders: f04Orders());
      final container = await pumpOrders(tester, repository: repository);
      await _pick(tester, 'Status: All', 'Paid');
      final filters = container.read(orderHistoryProvider).filters;
      final reads = repository.reads.length;
      repository.orders.insert(0, newSale());

      final router = container.read(routerProvider)..go(ShellTab.takeaway.path);
      await tester.pumpAndSettle();
      // Away from Orders: nothing is read.
      expect(repository.reads.length, reads);
      expect(shownNumbers(container), isNot(contains('T1-0422')));

      router.go(ShellTab.orders.path);
      await tester.pumpAndSettle();
      expect(repository.reads.length, reads + 1);
      expect(shownNumbers(container), contains('T1-0422'));
      expect(container.read(orderHistoryProvider).filters, filters);
    });

    testWidgets('the rows stay on screen while it reads', (tester) async {
      final repository = FakeOrderHistoryRepository(orders: f04Orders());
      final container = await pumpOrders(tester, repository: repository);
      final before = shownNumbers(container);
      expect(before, isNotEmpty);

      final reading = container.read(orderHistoryProvider.notifier).refresh();
      // Synchronous: loading, the rows still there.
      expect(container.read(orderHistoryProvider).loading, isTrue);
      expect(shownNumbers(container), before);
      await tester.pump();
      expect(find.text(before.first), findsOneWidget);
      await reading;
      await tester.pumpAndSettle();
      expect(container.read(orderHistoryProvider).loading, isFalse);
    });

    testWidgets('when back online while it shows the offline state', (
      tester,
    ) async {
      final repository = FakeOrderHistoryRepository(
        orders: f04Orders(),
        failure: const HistoryOffline(),
      );
      final container = await pumpOrders(tester, repository: repository);
      final monitor =
          (container.read(connectionMonitorProvider.notifier)
                as FakeConnectionMonitor)
            ..set(ConnectionOffline(since: DateTime(2026, 12, 10, 14, 30)));
      await tester.pumpAndSettle();
      expect(find.text('Order history needs a connection.'), findsOneWidget);
      final reads = repository.reads.length;

      repository.failure = null;
      monitor.set(ConnectionOnline(lastSeen: DateTime(2026, 12, 10, 14, 32)));
      await tester.pumpAndSettle();
      expect(repository.reads.length, reads + 1);
      expect(find.text('Order history needs a connection.'), findsNothing);
      expect(shownNumbers(container), hasLength(9));
    });

    testWidgets('back online with rows on screen reads nothing', (
      tester,
    ) async {
      final repository = FakeOrderHistoryRepository(orders: f04Orders());
      final container = await pumpOrders(tester, repository: repository);
      final monitor =
          (container.read(connectionMonitorProvider.notifier)
                as FakeConnectionMonitor)
            ..set(ConnectionOffline(since: DateTime(2026, 12, 10, 14, 30)));
      await tester.pumpAndSettle();
      final reads = repository.reads.length;
      monitor.set(ConnectionOnline(lastSeen: DateTime(2026, 12, 10, 14, 32)));
      await tester.pumpAndSettle();
      expect(repository.reads.length, reads);
    });
  });
}

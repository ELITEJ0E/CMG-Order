import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/data/practice_history.dart';
import 'package:pos_terminal/features/orders/domain/order_detail.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';

import '../../helpers/orders_screen.dart';
import '../../helpers/till.dart';
import '../../helpers/training.dart';

/// Order history in training (slice T16b call 11): the tablet's practice
/// orders, offline too, and no real one; outside training, no practice one.
void main() {
  late Till till;
  late FakeOrderHistoryRepository server;

  setUp(() async {
    server = FakeOrderHistoryRepository();
    till = Till(
      overrides: [orderHistoryRepositoryProvider.overrideWithValue(server)],
    );
    await till.pairAndSync();
  });

  /// The history as it shows once read.
  Future<HistoryView> shown() async {
    final container = till.container..listen(orderHistoryProvider, (_, _) {});
    for (var i = 0; i < 200; i++) {
      await pumpEventQueue();
      final view = container.read(orderHistoryProvider);
      if (!view.loading) return view;
    }
    throw StateError('The history never loaded.');
  }

  Future<HistoryView> filtered(HistoryFilters filters) async {
    await shown();
    await till.container
        .read(orderHistoryProvider.notifier)
        .setFilters(filters);
    return await shown();
  }

  List<String> numbers(HistoryView view) => [
    for (final row in view.rows) row.displayNumber,
  ];

  test('in training: the practice orders, newest first, from the tablet; '
      'Not finished for one an earlier session left open', () async {
    await till.payOrder();
    final first = await till.startTraining();
    final left = await till.practiseSale(paid: false);
    await till.endTraining(first);
    till.now = till.now.add(const Duration(minutes: 5));

    await till.startTraining();
    await till.practiseSale(quantity: 2);
    // Still on this session's ticket: not history yet.
    await till.practiseSale(paid: false);
    till.goOffline();

    final view = await shown();
    expect(view.practice, isTrue);
    expect(view.failure, isNull);
    expect(view.filters.period, HistoryPeriod.last30Days);
    expect(view.filters.active, isFalse);
    expect(numbers(view), ['TR-T1-0002', 'TR-T1-0001']);
    expect(
      [for (final row in view.rows) row.tag],
      [HistoryStatus.paid, HistoryStatus.notFinished],
    );
    expect(view.rows.last.id, left);
    final paid = view.rows.first;
    expect(paid.tenders, [Tender.cash]);
    expect(paid.items.single.quantity, 2);
    expect(server.reads, isEmpty, reason: 'no real order is read');
  });

  test('the filters and the search run over the practice orders', () async {
    await till.startTraining();
    await till.practiseSale();
    till.now = till.now.add(const Duration(hours: 2));
    await till.practiseSale();

    expect(
      numbers(
        await filtered(const HistoryFilters(period: HistoryPeriod.lastHour)),
      ),
      ['TR-T1-0002'],
    );
    expect(
      numbers(
        await filtered(
          const HistoryFilters(
            period: HistoryPeriod.last30Days,
            status: HistoryStatusFilter.voided,
          ),
        ),
      ),
      isEmpty,
    );
    expect(
      numbers(
        await filtered(
          const HistoryFilters(period: HistoryPeriod.last30Days, query: '0001'),
        ),
      ),
      ['TR-T1-0001'],
    );
    expect(
      numbers(
        await filtered(
          const HistoryFilters(period: HistoryPeriod.last30Days, query: 'NASI'),
        ),
      ),
      ['TR-T1-0002', 'TR-T1-0001'],
    );
    await till.container.read(orderHistoryProvider.notifier).clearFilters();
    final cleared = await shown();
    expect(cleared.filters.period, HistoryPeriod.last30Days);
    expect(numbers(cleared), ['TR-T1-0002', 'TR-T1-0001']);
  });

  test('a change of mode starts again: no practice row outside training, no '
      'real row in it', () async {
    final session = await till.startTraining();
    await till.practiseSale();
    expect(numbers(await shown()), ['TR-T1-0001']);

    await till.endTraining(session);
    final real = await shown();
    expect(real.practice, isFalse);
    expect(real.filters.period, HistoryPeriod.today);
    expect(numbers(real), isEmpty);
    expect(server.reads, isNotEmpty);
  });

  test("the detail of a practice order is the tablet's, as it changes; this "
      "session's refunds, an earlier one's doesn't", () async {
    final first = await till.startTraining();
    final earlier = await till.practiseSale();
    await till.endTraining(first);
    final session = await till.startTraining();
    final now = await till.practiseSale();

    final day = BusinessDayOpen(DateTime(2026, 12, 10));
    for (final (id, can) in [(now, true), (earlier, false)]) {
      final sub = till.container.listen(orderDetailProvider(id), (_, _) {});
      final detail = await till.container.read(orderDetailProvider(id).future);
      expect(detail.serverJson, isNull);
      expect(detail.document.trainingSessionId, isNotNull);
      expect(
        refundabilityOf(
          detail.document,
          day,
          trainingSessionId: session,
        ).canRefund,
        can,
      );
      sub.close();
    }
  });

  test('a row is built as the server lists one', () async {
    await till.startTraining();
    final id = await till.practiseSale(quantity: 3);
    final order = (await till.practice.read(id))!;
    final row = PracticeHistory.rowOf(order, tableName: (_) => 'T9');
    expect(row.displayNumber, 'TR-T1-0001');
    expect(row.status, OrderStatus.completed);
    expect(row.tableName, isNull, reason: 'a takeaway');
    expect(row.total, order.bill.total);
    expect(row.items.single.quantity, 3);
  });
}

import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';

import '../../helpers/api_container.dart';
import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fakes.dart';
import '../../helpers/till.dart';

/// The repository as the controller tests script it: each page call waits
/// for the test to answer it.
class _Pages implements OrderHistoryRepository {
  final calls =
      <
        ({
          HistoryQuery query,
          String? cursor,
          int limit,
          Completer<HistoryPage> answer,
        })
      >[];

  @override
  Future<HistoryPage> page(
    HistoryQuery query, {
    String? cursor,
    int limit = 50,
  }) {
    final answer = Completer<HistoryPage>();
    calls.add((query: query, cursor: cursor, limit: limit, answer: answer));
    return answer.future;
  }

  @override
  Future<HistoryDetail> detail(String id) => throw UnimplementedError();
}

final _now = DateTime(2026, 12, 10, 14, 31);

HistoryRow _row(int n, {Duration ago = Duration.zero}) => HistoryRow(
  id: 'order-$n',
  displayNumber: 'T1-${n.toString().padLeft(4, '0')}',
  type: OrderType.takeaway,
  status: OrderStatus.completed,
  tableName: null,
  openedAt: _now.subtract(ago).toUtc(),
  closedAt: null,
  total: Money.sen(1000 + n),
  tenders: const [Tender.cash],
  items: const [HistoryItem(name: 'Nasi Lemak', quantity: 1)],
);

HistoryPage _page(List<HistoryRow> rows, [String? next]) =>
    HistoryPage(rows: rows, nextCursor: next);

List<String> _ids(HistoryView view) => [for (final row in view.rows) row.id];

void main() {
  group('the query (call 3)', () {
    test("each Status maps to B8's statuses", () {
      String status(HistoryStatusFilter filter) =>
          HistoryQuery.of(HistoryFilters(status: filter), '2026-12-10').status;
      expect(
        status(HistoryStatusFilter.all),
        'completed,partially_refunded,refunded,voided,cancelled',
      );
      expect(status(HistoryStatusFilter.paid), 'completed');
      expect(status(HistoryStatusFilter.voided), 'voided');
      expect(status(HistoryStatusFilter.cancelled), 'cancelled');
      expect(
        status(HistoryStatusFilter.refunded),
        'partially_refunded,refunded',
      );
    });

    test('the search is trimmed; empty sends none; Last hour, the channel '
        "and the sort are not the API's", () {
      expect(
        HistoryQuery.of(const HistoryFilters(query: '  latte '), 'd').search,
        'latte',
      );
      expect(
        HistoryQuery.of(const HistoryFilters(query: '   '), 'd').search,
        isNull,
      );
      expect(
        HistoryQuery.of(
          const HistoryFilters(
            period: HistoryPeriod.lastHour,
            channel: HistoryChannel.pos,
            sort: HistorySort.oldest,
          ),
          '2026-12-10',
        ),
        HistoryQuery.of(const HistoryFilters(), '2026-12-10'),
      );
    });

    test('Today is the open day, an earlier day still open, or with the day '
        'closed the last closed day (else the next)', () {
      expect(
        historyBusinessDate(BusinessDayOpen(DateTime(2026, 12, 10))),
        '2026-12-10',
      );
      expect(
        historyBusinessDate(PreviousDayOpen(DateTime(2026, 12, 9))),
        '2026-12-09',
      );
      expect(
        historyBusinessDate(
          BusinessDayClosed(
            closed: DateTime(2026, 12, 10),
            next: DateTime(2026, 12, 11),
          ),
        ),
        '2026-12-10',
      );
      expect(
        historyBusinessDate(BusinessDayClosed(next: DateTime(2026, 12, 11))),
        '2026-12-11',
      );
    });

    test('a filter is on with a search or a pill off its default; Clear '
        'keeps the sort', () {
      expect(const HistoryFilters().active, isFalse);
      expect(const HistoryFilters(query: ' ').active, isFalse);
      expect(const HistoryFilters(sort: HistorySort.oldest).active, isFalse);
      expect(const HistoryFilters(query: 'x').active, isTrue);
      expect(
        const HistoryFilters(period: HistoryPeriod.lastHour).active,
        isTrue,
      );
      expect(const HistoryFilters(channel: HistoryChannel.pos).active, isTrue);
      expect(
        const HistoryFilters(status: HistoryStatusFilter.voided).active,
        isTrue,
      );
      expect(
        const HistoryFilters(
          query: 'x',
          status: HistoryStatusFilter.paid,
          sort: HistorySort.oldest,
        ).cleared(),
        const HistoryFilters(sort: HistorySort.oldest),
      );
    });

    test('the row tags (call 4): Paid ok, Not finished plain, the others '
        'crimson; open and held Not finished (T16b), merged none', () {
      expect(HistoryStatus.of(OrderStatus.completed), HistoryStatus.paid);
      expect(
        HistoryStatus.of(OrderStatus.partiallyRefunded),
        HistoryStatus.partRefunded,
      );
      expect(HistoryStatus.of(OrderStatus.refunded), HistoryStatus.refunded);
      expect(HistoryStatus.of(OrderStatus.voided), HistoryStatus.voided);
      expect(HistoryStatus.of(OrderStatus.cancelled), HistoryStatus.cancelled);
      for (final status in [OrderStatus.open, OrderStatus.held]) {
        expect(HistoryStatus.of(status), HistoryStatus.notFinished);
      }
      expect(HistoryStatus.of(OrderStatus.merged), isNull);
      expect(
        [
          for (final tag in HistoryStatus.values)
            if (tag.isOk) tag,
        ],
        [HistoryStatus.paid],
      );
      expect(
        [
          for (final tag in HistoryStatus.values)
            if (tag.isPlain) tag,
        ],
        [HistoryStatus.notFinished],
      );
    });
  });

  group('the controller, its pages scripted', () {
    late _Pages pages;
    late List<DateTime> syncs;
    late ProviderContainer container;

    HistoryView view() => container.read(orderHistoryProvider);
    OrderHistory history() => container.read(orderHistoryProvider.notifier);

    setUp(() async {
      pages = _Pages();
      syncs = [];
      final harness = ApiHarness(
        now: _now,
        overrides: [
          orderHistoryRepositoryProvider.overrideWithValue(pages),
          syncEngineProvider.overrideWith(
            () => FakeSyncEngine(const SyncStatus(), syncs),
          ),
        ],
      );
      container = harness.container..listen(orderHistoryProvider, (_, _) {});
      await pumpEventQueue();
    });

    test('the first page after a sync; more pages as asked', () async {
      expect(syncs, hasLength(1));
      expect(view().loading, isTrue);
      final first = pages.calls.single;
      expect(
        first.query,
        HistoryQuery.of(const HistoryFilters(), '2026-12-10'),
      );
      expect((first.cursor, first.limit), (null, 50));

      first.answer.complete(_page([_row(2), _row(1)], 'c1'));
      await pumpEventQueue();
      expect(view().loading, isFalse);
      expect(_ids(view()), ['order-2', 'order-1']);
      expect(view().more, isTrue);

      unawaited(history().loadMore());
      await pumpEventQueue();
      expect(view().loadingMore, isTrue);
      final second = pages.calls.last;
      expect((second.cursor, second.limit), ('c1', 50));
      second.answer.complete(_page([_row(0)]));
      await pumpEventQueue();
      expect(_ids(view()), ['order-2', 'order-1', 'order-0']);
      expect((view().more, view().loadingMore), (false, false));

      await history().loadMore();
      expect(pages.calls, hasLength(2));
    });

    test('Last hour keeps the rows within the hour and stops paging at the '
        'first before it', () async {
      pages.calls.single.answer.complete(_page([_row(9)], 'c1'));
      await pumpEventQueue();

      unawaited(
        history().setFilters(
          const HistoryFilters(period: HistoryPeriod.lastHour),
        ),
      );
      await pumpEventQueue();
      expect(view().loading, isTrue);
      pages.calls.last.answer.complete(
        _page([
          _row(4, ago: const Duration(minutes: 5)),
          _row(3, ago: const Duration(minutes: 59)),
          _row(2, ago: const Duration(minutes: 61)),
          _row(1, ago: const Duration(minutes: 90)),
        ], 'c2'),
      );
      await pumpEventQueue();
      expect(_ids(view()), ['order-4', 'order-3']);
      expect(view().more, isFalse);
      await history().loadMore();
      expect(pages.calls, hasLength(2));
    });

    test('oldest first reads every remaining page (of 100) and reverses; '
        'newest again reverses with no read', () async {
      pages.calls.single.answer.complete(_page([_row(4), _row(3)], 'c1'));
      await pumpEventQueue();

      unawaited(
        history().setFilters(const HistoryFilters(sort: HistorySort.oldest)),
      );
      await pumpEventQueue();
      expect(view().loadingMore, isTrue);
      expect((pages.calls.last.cursor, pages.calls.last.limit), ('c1', 100));
      pages.calls.last.answer.complete(_page([_row(2)], 'c2'));
      await pumpEventQueue();
      expect((pages.calls.last.cursor, pages.calls.last.limit), ('c2', 100));
      pages.calls.last.answer.complete(_page([_row(1)]));
      await pumpEventQueue();

      expect(_ids(view()), ['order-1', 'order-2', 'order-3', 'order-4']);
      expect(view().filters.sort, HistorySort.oldest);
      expect((view().more, view().loadingMore), (false, false));

      await history().setFilters(const HistoryFilters());
      expect(_ids(view()), ['order-4', 'order-3', 'order-2', 'order-1']);
      expect(pages.calls, hasLength(3));
    });

    test('a filter change reads again from the first page and drops the '
        'earlier answer', () async {
      final late = pages.calls.single;
      unawaited(
        history().setFilters(
          const HistoryFilters(status: HistoryStatusFilter.refunded),
        ),
      );
      await pumpEventQueue();
      final now = pages.calls.last;
      expect(now.query.status, 'partially_refunded,refunded');
      expect(now.cursor, isNull);

      now.answer.complete(_page([_row(2)]));
      await pumpEventQueue();
      late.answer.complete(_page([_row(1)], 'c1'));
      await pumpEventQueue();
      expect(_ids(view()), ['order-2']);
      expect(view().more, isFalse);
      expect(view().filters.status, HistoryStatusFilter.refunded);
    });

    test('the search reads once, a pause after the last keystroke', () async {
      pages.calls.single.answer.complete(_page([_row(1)]));
      await pumpEventQueue();
      history()
        ..search('lat')
        ..search(' latte ');
      await Future<void>.delayed(
        OrderHistory.searchPause + const Duration(milliseconds: 100),
      );
      expect(pages.calls, hasLength(2));
      expect(pages.calls.last.query.search, 'latte');
      expect(view().filters.query, ' latte ');
    });

    test('a failure takes the rows; Try again syncs and reads again', () async {
      pages.calls.single.answer.completeError(const HistoryOffline());
      await pumpEventQueue();
      expect(view().failure, isA<HistoryOffline>());
      expect(view().loading, isFalse);
      expect(view().rows, isEmpty);

      unawaited(history().load());
      await pumpEventQueue();
      expect(syncs, hasLength(2));
      expect(view().failure, isNull);
      pages.calls.last.answer.complete(_page([_row(1)]));
      await pumpEventQueue();
      expect(_ids(view()), ['order-1']);
    });

    test('a failed next page keeps the rows read', () async {
      pages.calls.single.answer.complete(_page([_row(2)], 'c1'));
      await pumpEventQueue();
      unawaited(history().loadMore());
      await pumpEventQueue();
      pages.calls.last.answer.completeError(const HistoryOffline());
      await pumpEventQueue();
      expect(_ids(view()), ['order-2']);
      expect(view().failure, isA<HistoryOffline>());
      expect(view().loadingMore, isFalse);
    });
  });

  group('against the fake server', () {
    late Till till;

    HistoryView view() => till.container.read(orderHistoryProvider);

    setUp(() async {
      till = Till();
      till.container.listen(businessDayProvider, (_, _) {});
      await till.pairAndSync();
      final member = (await till.db.select(till.db.staffMembers).get())
          .firstWhere((s) => s.id == cashierId);
      till.container.read(signedInStaffProvider.notifier).signIn(member);
      await pumpEventQueue();
    });

    Future<void> loaded() async {
      for (var i = 0; i < 100 && view().loading; i++) {
        await pumpEventQueue();
      }
      expect(view().loading, isFalse);
    }

    test('a sale just paid here lists: the outbox goes first', () async {
      final orderId = await till.payOrder(tenders: [Tender.card]);
      expect(await till.pending(), isNotEmpty);
      till.container.listen(orderHistoryProvider, (_, _) {});
      await loaded();

      expect(await till.pending(), isEmpty);
      expect(_ids(view()), [orderId]);
      expect(view().rows.single.tag, HistoryStatus.paid);
      expect(till.server.historyReads.single, {
        'business_date': '2026-12-10',
        'status': 'completed,partially_refunded,refunded,voided,cancelled',
        'limit': '50',
      });
    });

    test(
      'a row with a pending command shows the document here: a refund '
      'reads Refunded before it syncs; the detail is the stored one',
      () async {
        final orderId = await till.payOrder(tenders: [Tender.card]);
        till.container
          ..listen(orderHistoryProvider, (_, _) {})
          ..listen(orderDetailProvider(orderId), (_, _) {});
        await loaded();
        expect(view().rows.single.status, OrderStatus.completed);
        final fromServer = await till.container.read(
          orderDetailProvider(orderId).future,
        );
        expect(fromServer.serverJson, isNotNull);

        final order = fromServer.document;
        await till.container
            .read(refundActionsProvider.notifier)
            .refundWhole(
              order: order,
              serverJson: fromServer.serverJson,
              reason: const ReasonChoice(id: 'r', label: 'Customer cancelled'),
              approval: const Approval(approverId: managerId),
            );
        await pumpEventQueue();
        expect(await till.pending(), isNotEmpty);
        expect(view().rows.single.status, OrderStatus.refunded);
        expect(view().rows.single.tag, HistoryStatus.refunded);

        final pendingHere = await till.container.read(
          orderDetailProvider(orderId).future,
        );
        expect(pendingHere.serverJson, isNull);
        expect(pendingHere.document.status, OrderStatus.refunded);
        expect(till.server.orders[orderId]!['status'], 'completed');
      },
    );

    test('the server filters by status and search', () async {
      final card = await till.payOrder(tenders: [Tender.card]);
      final cash = await till.payOrder();
      await till.sync();
      till.container.listen(orderHistoryProvider, (_, _) {});
      await loaded();
      expect(_ids(view()).toSet(), {card, cash});

      await till.container
          .read(orderHistoryProvider.notifier)
          .setFilters(const HistoryFilters(status: HistoryStatusFilter.voided));
      expect(view().rows, isEmpty);
      await till.container
          .read(orderHistoryProvider.notifier)
          .setFilters(const HistoryFilters(query: 'nasi'));
      expect(_ids(view()).toSet(), {card, cash});
      await till.container
          .read(orderHistoryProvider.notifier)
          .setFilters(const HistoryFilters(query: 'latte'));
      expect(view().rows, isEmpty);
    });
  });
}

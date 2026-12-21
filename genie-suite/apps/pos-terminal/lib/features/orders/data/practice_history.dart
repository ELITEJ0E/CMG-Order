import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'practice_history.g.dart';

/// Order history in training (slice T16b call 11): the practice orders the
/// tablet keeps, read from it, so it works offline. One page holds every
/// row (they are kept 30 days, a few hundred at most): the status filters
/// in the store's read, the period and the search here.
final class PracticeHistory {
  const new(this._store);

  final PracticeStore _store;

  /// How long practice orders are kept, and so Last 30 days' reach.
  static const kept = Duration(days: 30);

  /// The rows [filters] give at [now], newest first, with no next page.
  /// Not finished shows under All only. [tableName] names a dine-in
  /// order's table, as the server does.
  Future<HistoryPage> page(
    HistoryFilters filters, {
    required DateTime now,
    required String? Function(String tableId) tableName,
  }) async {
    final orders = await _store.history(
      statuses: filters.status == HistoryStatusFilter.all
          ? null
          : filters.status.statuses,
    );
    final since = now.subtract(switch (filters.period) {
      HistoryPeriod.lastHour => const Duration(hours: 1),
      HistoryPeriod.today || HistoryPeriod.last30Days => kept,
    });
    final search = filters.query.trim().toLowerCase();
    return HistoryPage(
      rows: [
        for (final order in orders)
          if (!order.openedAt.isBefore(since) && _finds(order, search))
            rowOf(order, tableName: tableName),
      ],
      nextCursor: null,
    );
  }

  /// [order] as `GET orders` would list it: voided lines out, the tenders
  /// distinct in payment order, the bill's total without rounding.
  static HistoryRow rowOf(
    OrderDocument order, {
    required String? Function(String tableId) tableName,
  }) => HistoryRow(
    id: order.id,
    displayNumber: order.displayNumber,
    type: order.type,
    status: order.status,
    tableName: switch (order.tableId) {
      final id? => tableName(id),
      null => null,
    },
    openedAt: order.openedAt,
    closedAt: order.closedAt,
    total: order.bill.total,
    tenders: {for (final payment in order.payments) payment.tender}.toList(),
    items: [
      for (final line in _kept(order))
        HistoryItem(name: line.name, quantity: line.quantity),
    ],
  );

  /// As the server's `q`: the number or an item's name contains [search],
  /// in any case. An empty search finds all.
  static bool _finds(OrderDocument order, String search) =>
      search.isEmpty ||
      order.displayNumber.toLowerCase().contains(search) ||
      _kept(order).any((line) => line.name.toLowerCase().contains(search));

  static Iterable<OrderLine> _kept(OrderDocument order) =>
      order.lines.where((line) => line.status != LineStatus.voided);
}

/// The practice history, from the practice store.
@riverpod
PracticeHistory practiceHistory(Ref ref) =>
    PracticeHistory(ref.watch(practiceStoreProvider));

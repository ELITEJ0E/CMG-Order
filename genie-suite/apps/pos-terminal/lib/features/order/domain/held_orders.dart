import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'held_orders.g.dart';

/// The outlet's held takeaway orders as this tablet knows them, the oldest
/// hold first: any till may resume one.
@Riverpod(keepAlive: true)
List<OrderDocument> heldTakeawayOrders(Ref ref) {
  final orders = ref.watch(openOrdersProvider).value ?? const [];
  return [
    for (final order in orders)
      if (order.status == OrderStatus.held && order.type == OrderType.takeaway)
        order,
  ]..sort((a, b) {
    final at = (a.heldAt ?? a.openedAt).compareTo(b.heldAt ?? b.openedAt);
    return at != 0 ? at : a.id.compareTo(b.id);
  });
}

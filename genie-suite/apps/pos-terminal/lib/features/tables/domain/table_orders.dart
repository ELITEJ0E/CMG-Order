import 'package:pos_rules/pos_rules.dart';

/// Whether [order] is on table [tableId]: open, with the table's ID (slice
/// T9 call 3). Paid, cancelled, voided and merged orders leave it free.
bool isAtTable(OrderDocument order, String tableId) =>
    order.status == OrderStatus.open && order.tableId == tableId;

/// The order table [tableId] shows among [orders]: the open one at it, the
/// earliest seated when there are two (`table_occupied`: only another
/// device or Back Office can put a second there); null when it is free.
OrderDocument? tableOrderOf(Iterable<OrderDocument> orders, String tableId) {
  OrderDocument? first;
  for (final order in orders) {
    if (!isAtTable(order, tableId)) continue;
    if (first == null || seatedBefore(order, first)) first = order;
  }
  return first;
}

/// Whether [a] was seated before [b]; one with no `seated_at` comes last.
bool seatedBefore(OrderDocument a, OrderDocument b) =>
    switch ((a.seatedAt, b.seatedAt)) {
      (final x?, final y?) => x.isBefore(y),
      (_?, null) => true,
      _ => false,
    };

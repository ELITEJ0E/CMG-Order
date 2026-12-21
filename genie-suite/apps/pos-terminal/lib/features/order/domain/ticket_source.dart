import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';

/// Which ticket a `TicketController` keeps: this till's takeaway ticket, or
/// a table's (slice T9 call 5). Compared by value: the controller's family
/// key.
@immutable
sealed class TicketSource {
  const new();

  /// The ticket [order] is on: its table's, else the takeaway ticket.
  factory of(OrderDocument order) => switch (order.tableId) {
    final tableId? => TableTicket(tableId),
    null => const TakeawayTicket(),
  };
}

/// The till's takeaway ticket: the order it is building, or a draft.
final class TakeawayTicket extends TicketSource {
  const new();

  @override
  bool operator ==(Object other) => other is TakeawayTicket;

  @override
  int get hashCode => (TakeawayTicket).hashCode;

  @override
  String toString() => 'TakeawayTicket()';
}

/// Table [tableId]'s ticket: the open order at the table, or a draft before
/// its first item.
final class TableTicket extends TicketSource {
  const new(this.tableId);

  final String tableId;

  @override
  bool operator ==(Object other) =>
      other is TableTicket && other.tableId == tableId;

  @override
  int get hashCode => Object.hash(TableTicket, tableId);

  @override
  String toString() => 'TableTicket($tableId)';
}

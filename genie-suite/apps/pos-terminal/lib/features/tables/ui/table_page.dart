import 'package:flutter/widgets.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_screen.dart';

/// A table's ticket (route `table/:tableId`, slice T9 call 4): the Order
/// screen inside the Tables tab, on the table's ticket.
class TablePage extends StatelessWidget {
  const new({required this.tableId, super.key});

  final String tableId;

  @override
  Widget build(BuildContext context) =>
      OrderScreen(source: TableTicket(tableId));
}

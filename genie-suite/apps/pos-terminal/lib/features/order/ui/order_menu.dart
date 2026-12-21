import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_menu.dart';
import 'package:pos_terminal/features/order/domain/held_orders.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/cancel_order_dialog.dart';
import 'package:pos_terminal/features/order/ui/clear_new_items_dialog.dart';
import 'package:pos_terminal/features/order/ui/held_orders_dialog.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/order/ui/void_flows.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/move_merge_flow.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';

enum _OrderMenuChoice { held, printBill, move, clear, voidOrder, cancel }

/// The ticket's ⋯ menu, under ⋯ with right edges lined up.
///
/// Takeaway (c11): "Held orders (n)" when the outlet has any, "Clear new
/// items" when the ticket has unsent lines, "Cancel order" when it has
/// lines. All are disabled once it holds a payment.
///
/// A table's (b37, slice T9 call 11): "Print bill" while new items wait
/// (the footer has it otherwise), "Move table", "Clear new items" while
/// they wait, then "Void order" once something was sent, else "Cancel
/// order". Move, Void and Cancel are disabled once it holds a payment.
abstract final class OrderMenu {
  /// Whether the menu would have a row; ⋯ hides when not. A table's order
  /// whose every line was voided still has its menu: Cancel order is then
  /// the way to free the table.
  static bool hasRows(Ticket ticket, {required int heldCount}) =>
      heldCount > 0 ||
      !ticket.isEmpty ||
      (ticket is OrderTicket && ticket.tableId != null);
}

Future<void> showOrderMenu(
  BuildContext anchor,
  WidgetRef ref, {
  required TicketSource source,
}) async {
  final ticket = ref.read(ticketControllerProvider(source));
  final held = source is TableTicket
      ? 0
      : ref.read(heldTakeawayOrdersProvider).length;
  final floor = ref.read(floorViewProvider);
  final atTable = source is TableTicket;
  final choice = await showAnchoredMenu<_OrderMenuChoice>(
    anchor,
    builder: (context) {
      final l10n = context.l10n;
      void pick(_OrderMenuChoice choice) => Navigator.of(context).pop(choice);
      return PosMenuCard(
        title: switch (source) {
          TableTicket(:final tableId) => l10n.tableTitle(floor, tableId),
          TakeawayTicket() => l10n.orderTakeaway,
        },
        subtitle: atTable ? null : l10n.orderTitle(ticket.displayNumber),
        rows: [
          if (held > 0)
            PosMenuRow(
              icon: LucideIcons.shoppingBag,
              label: l10n.orderMenuHeld(held),
              dense: true,
              // Resuming one would hold this order.
              onTap: ticket.holdsPayment
                  ? null
                  : () => pick(_OrderMenuChoice.held),
            ),
          if (atTable && ticket.unsent.isNotEmpty)
            PosMenuRow(
              icon: LucideIcons.printer,
              label: l10n.tableTicketPrintBill,
              dense: true,
              onTap: () => pick(_OrderMenuChoice.printBill),
            ),
          if (atTable)
            PosMenuRow(
              icon: LucideIcons.utensils,
              label: l10n.orderMenuMove,
              dense: true,
              onTap: ticket.holdsPayment
                  ? null
                  : () => pick(_OrderMenuChoice.move),
            ),
          if (ticket.unsent.isNotEmpty)
            PosMenuRow(
              icon: LucideIcons.trash2,
              label: l10n.orderMenuClearNew,
              dense: true,
              danger: true,
              onTap: ticket.holdsPayment
                  ? null
                  : () => pick(_OrderMenuChoice.clear),
            ),
          if (atTable && ticket.anySent)
            PosMenuRow(
              icon: LucideIcons.x,
              label: l10n.orderMenuVoid,
              dense: true,
              danger: true,
              onTap: ticket.holdsPayment
                  ? null
                  : () => pick(_OrderMenuChoice.voidOrder),
            )
          else if (atTable || !ticket.isEmpty)
            PosMenuRow(
              icon: LucideIcons.x,
              label: l10n.orderMenuCancel,
              dense: true,
              danger: true,
              onTap: ticket.holdsPayment
                  ? null
                  : () => pick(_OrderMenuChoice.cancel),
            ),
        ],
      );
    },
  );
  if (!anchor.mounted) return;
  switch (choice) {
    case _OrderMenuChoice.held:
      await showHeldOrdersDialog(anchor, ref);
    case _OrderMenuChoice.printBill when source is TableTicket:
      await printTableBill(anchor, ref, source);
    case _OrderMenuChoice.move when source is TableTicket:
      startMoveFromTicket(anchor, ref, source.tableId);
    case _OrderMenuChoice.voidOrder when source is TableTicket:
      await voidTableOrder(anchor, ref, source: source);
    case _OrderMenuChoice.clear:
      await showClearNewItemsDialog(anchor, ref, source: source);
    case _OrderMenuChoice.cancel:
      await showCancelOrderDialog(anchor, ref, source: source);
    // The table's rows, which only a table's menu offers.
    case _OrderMenuChoice.printBill ||
        _OrderMenuChoice.move ||
        _OrderMenuChoice.voidOrder ||
        null:
  }
}

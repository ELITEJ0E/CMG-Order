import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_menu.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/pick_table_dialog.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';

/// The takeaway ticket's dining option menu (c12, `p08-type`), under the
/// pill: Takeaway is on; Dine-in asks for a table (b29) and takes the order
/// to it. Dine-in is off once a payment is on the order.
Future<void> showDiningOptionMenu(BuildContext anchor, WidgetRef ref) async {
  const source = TakeawayTicket();
  final ticket = ref.read(ticketControllerProvider(source));
  final takeaway = await _showDiningMenu(
    anchor,
    subtitle: anchor.l10n.diningSubtitle,
    takeaway: true,
    canDineIn: !ticket.holdsPayment,
  );
  if (takeaway != false || !anchor.mounted) return;

  final tableId = await showPickTableDialog(anchor, items: ticket.itemCount);
  if (tableId == null || !anchor.mounted) return;
  final router = GoRouter.of(anchor);
  // An empty ticket has nothing to seat: the table's own ticket just opens.
  if (!ref.read(ticketControllerProvider(source)).isEmpty) {
    final seated = await runTicketAction(anchor, (ticket) async {
      await ticket.seatAt(tableId);
      return true;
    }, source: source);
    if (!(seated ?? false)) return;
  }
  router.goNamed('table', pathParameters: {'tableId': tableId});
}

/// A table's dining option menu (b33), under the pill: Takeaway packs every
/// item on the ticket to go, Dine-in brings them all back; the table stays
/// on the bill. Takeaway is off on an empty ticket, and both are once a
/// payment is on the order.
Future<void> showTableDiningMenu(
  BuildContext anchor,
  WidgetRef ref,
  TableTicket source,
) async {
  final l10n = anchor.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  final ticket = ref.read(ticketControllerProvider(source));
  final takeaway = await _showDiningMenu(
    anchor,
    subtitle: l10n.tableTicketDiningSubtitle(
      l10n.tableTitle(ref.read(floorViewProvider), source.tableId),
    ),
    takeaway: ticket.allTakeaway,
    canDineIn: !ticket.holdsPayment,
    canTakeaway: !ticket.isEmpty && !ticket.holdsPayment,
  );
  if (takeaway == null || takeaway == ticket.allTakeaway || !anchor.mounted) {
    return;
  }
  final done = await runTicketAction(anchor, (ticket) async {
    await ticket.setAllTakeaway(takeaway: takeaway);
    return true;
  }, source: source);
  if (!(done ?? false)) return;
  toasts.show(
    !takeaway
        ? l10n.tableTicketAllDineIn
        : ticket.anySent
        ? l10n.tableTicketAllTakeawaySent
        : l10n.tableTicketAllTakeaway,
    tone: ToastTone.success,
  );
}

/// The menu both show: answers true for Takeaway, false for Dine-in, null
/// when closed. [takeaway] says which row is on.
Future<bool?> _showDiningMenu(
  BuildContext anchor, {
  required String subtitle,
  required bool takeaway,
  bool canDineIn = true,
  bool canTakeaway = true,
}) => showAnchoredMenu<bool>(
  anchor,
  builder: (context) {
    final l10n = context.l10n;
    return PosMenuCard(
      title: l10n.diningTitle,
      subtitle: subtitle,
      rows: [
        PosMenuRow(
          icon: LucideIcons.utensils,
          label: l10n.orderDineIn,
          dense: true,
          selected: !takeaway,
          onTap: canDineIn ? () => Navigator.of(context).pop(false) : null,
        ),
        PosMenuRow(
          icon: LucideIcons.shoppingBag,
          label: l10n.orderTakeaway,
          dense: true,
          selected: takeaway,
          onTap: canTakeaway ? () => Navigator.of(context).pop(true) : null,
        ),
      ],
    );
  },
);

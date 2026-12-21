import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/move_merge.dart';
import 'package:pos_terminal/features/tables/domain/move_merge_session.dart';
import 'package:pos_terminal/features/tables/ui/floor_toast.dart';
import 'package:pos_terminal/features/tables/ui/move_merge_words.dart';

/// Moves or merges the tables picked, which ends the mode, and says what
/// became of it in a toast over the floor: done, or why not.
Future<void> confirmMoveMerge(BuildContext context, WidgetRef ref) async {
  // Read before the command: the bar that started this goes with the mode.
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  final placement = floorToastPlacement(context);
  final outcome = await ref.read(moveMergeSessionProvider.notifier).confirm();
  if (outcome == null) return;
  toasts.show(
    l10n.moveMergeOutcome(outcome),
    tone: outcome is MoveMergeDone ? ToastTone.success : ToastTone.neutral,
    placement: placement,
  );
}

/// Starts moving [tableId]'s order from its ticket (⋯ › Move table, slice T9
/// call 15): the floor, on the table's area, in Move mode with this table
/// picked (b07). New items are sent or cleared first, and a table with no order
/// has nothing to move: a toast says so and the ticket stays. An order that
/// holds a payment doesn't move (its row is off).
void startMoveFromTicket(BuildContext context, WidgetRef ref, String tableId) {
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  final ticket = ref.read(ticketControllerProvider(TableTicket(tableId)));
  final table = ref.read(floorViewProvider)?.table(tableId);
  if (ticket.unsent.isNotEmpty) {
    toasts.show(l10n.moveTableNewItems);
    return;
  }
  if (ticket is! OrderTicket) {
    toasts.show(
      l10n.moveTableNoOrder(table?.name ?? l10n.tableTicketTitleUnnamed),
    );
    return;
  }
  if (ticket.holdsPayment || table == null) return;
  ref.read(floorAreaProvider.notifier).select(table.areaId);
  ref
      .read(moveMergeSessionProvider.notifier)
      .start(MoveMergeMode.move, from: table);
  context.goNamed('tables');
}

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/catalog/data/loaded_catalog.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/ui/approve_and_run.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/floor_toast.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// Voids [line], sent to the kitchen, off [source]'s bill (b35, slice T9
/// call 10): a void reason and a manager's PIN, then "Cheesy Potato Wedges
/// voided (Wrong item entered)".
Future<void> voidSentLine(
  BuildContext context,
  WidgetRef ref,
  OrderLine line, {
  required TableTicket source,
}) async {
  final l10n = context.l10n;
  await _approveVoid(
    context,
    ref,
    Permission.voidSentLine,
    source: source,
    what: l10n.voidLineWhat(l10n.sentLineTitle(line.quantity, line.name)),
    run: (ticket, reason, approval) =>
        ticket.voidLine(line.id, reason, approval),
    done: (reason) => l10n.voidLineDone(line.name, reason.label),
  );
}

/// Voids the whole unpaid order of [source]'s table, some of it sent to the
/// kitchen (slice T9 call 11): a void reason and a manager's PIN, then the
/// floor with "Order T1-0421 voided. Table T3 is free" over it.
Future<void> voidTableOrder(
  BuildContext context,
  WidgetRef ref, {
  required TableTicket source,
}) async {
  // Read before the void: the ⋯ that started this goes with the order.
  final l10n = context.l10n;
  final router = GoRouter.of(context);
  final toasts = ref.read(toastsProvider.notifier);
  final placement = floorToastPlacement(context);
  final table = l10n.tableTitle(ref.read(floorViewProvider), source.tableId);
  final number = ref.read(ticketControllerProvider(source)).displayNumber;
  final voided = await _approveVoid(
    context,
    ref,
    Permission.voidUnpaidOrder,
    source: source,
    what: l10n.voidOrderWhat(number, table),
    run: (ticket, reason, approval) => ticket.voidOrder(reason, approval),
  );
  if (!voided) return;
  router.goNamed('tables');
  toasts.show(
    l10n.voidOrderDone(number, table),
    tone: ToastTone.success,
    placement: placement,
  );
}

/// Asks for a void reason and a manager's PIN on one card, then [run]s the
/// void on [source]'s ticket with both; [done] words its toast. Answers
/// whether it was voided. With no void reasons set up nothing can be voided,
/// and the toast says so.
Future<bool> _approveVoid(
  BuildContext context,
  WidgetRef ref,
  Permission permission, {
  required TableTicket source,
  required String what,
  required Future<void> Function(
    TicketController ticket,
    ReasonChoice reason,
    Approval approval,
  )
  run,
  String Function(ReasonChoice reason)? done,
}) async {
  final l10n = context.l10n;
  final container = ProviderScope.containerOf(context, listen: false);
  final catalog = await ref.loadedCatalog();
  if (!context.mounted) return false;
  final reasons = [
    for (final reason
        in catalog?.reasons(api.ReasonKind.void2) ??
            const <api.CatalogReasonResource>[])
      ReasonChoice(id: reason.id, label: reason.text),
  ];
  if (reasons.isEmpty) {
    ref.read(toastsProvider.notifier).show(l10n.drawerNoReasons);
    return false;
  }
  final reason = await approveAndRun<ReasonChoice>(
    context,
    ref,
    permission,
    what: what,
    reasons: reasons,
    approveLabel: l10n.voidApprove,
    run: (approval) async {
      final reason = reasons.firstWhere((r) => r.id == approval.reasonId);
      await run(
        container.read(ticketControllerProvider(source).notifier),
        reason,
        approval,
      );
      return reason;
    },
    done: (reason) => done?.call(reason),
    refused: (code) => ticketRefused(
      l10n,
      code,
      training: container.read(trainingModeProvider),
    ),
  );
  return reason != null;
}

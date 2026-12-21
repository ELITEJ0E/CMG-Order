import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_actions.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_form.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_dialog.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_status.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_words.dart';

/// How a way in shows the flow's toasts (Checkout's sit over its console).
typedef TaxInvoiceToast = void Function(String text, {ToastTone tone});

/// The view of [order]'s tax invoice for a button or the status sheet
/// (slice T17 call 12): this tablet's records with the server's [served]
/// under them (Order history's detail), and [order] when the book holds
/// none. Null when none was asked for, or while the store loads. The one way
/// every place reads it.
TaxInvoiceView? watchTaxInvoiceView(
  WidgetRef ref,
  OrderDocument order, {
  List<TaxInvoiceDocument> served = const [],
}) => switch (ref.watch(taxInvoiceInputsProvider(order.id))) {
  final inputs? => taxInvoiceViewOf(inputs.withServed(served, given: order)),
  null => null,
};

/// What a tax invoice button for [order] does (call 1), read as
/// [watchTaxInvoiceView] reads the view.
TaxInvoiceEntry watchTaxInvoiceEntry(
  WidgetRef ref,
  OrderDocument order, {
  List<TaxInvoiceDocument> served = const [],
}) => taxInvoiceEntryOf(
  order,
  view: watchTaxInvoiceView(ref, order, served: served),
  offered: ref.watch(taxInvoicesOnProvider),
);

/// The orders a flow runs for: a second tap while one runs does nothing.
final Set<String> _running = {};

/// The one way in (call 1): for [order], the form, the manager's approval
/// and the request; or the status sheet once one was asked for; or, for a
/// practice order, "End training first." Answers the order as it now stands.
///
/// [serverJson] is the server's order when this tablet may not hold it
/// (Order history), [served] the server's invoices of it. [toast] shows the
/// flow's toasts (the app's by default).
Future<OrderDocument> showTaxInvoice(
  BuildContext context,
  WidgetRef ref,
  OrderDocument order, {
  Map<String, Object?>? serverJson,
  List<TaxInvoiceDocument> served = const [],
  TaxInvoiceToast? toast,
}) async {
  if (!_running.add(order.id)) return order;
  // Held for the whole flow: the button that read it may close first.
  final inputs = ref.listenManual(
    taxInvoiceInputsProvider(order.id),
    (_, _) {},
  );
  try {
    final loaded = await _loaded(ref, order.id, inputs);
    if (loaded == null || !context.mounted) return order;
    final now = loaded.withServed(served, given: order);
    final current = now.order ?? order;
    final entry = taxInvoiceEntryOf(
      current,
      view: taxInvoiceViewOf(now),
      offered: now.offered,
    );
    void say(String text, {ToastTone tone = ToastTone.neutral}) =>
        (toast ?? ref.read(toastsProvider.notifier).show)(text, tone: tone);
    switch (entry) {
      case TaxInvoiceEntry.hidden:
        return current;
      case TaxInvoiceEntry.practice:
        if (!trainingBlocks(context, toast: say)) {
          say(context.l10n.trainingEndFirst);
        }
        return current;
      case TaxInvoiceEntry.status:
        final again = await showPosDialog<bool>(
          context: context,
          builder: (_) => TaxInvoiceStatusSheet(order: current, served: served),
        );
        // Ask again: the form, empty; not if the page went meanwhile.
        if (again != true ||
            !context.mounted ||
            !await _stillHere(context) ||
            !context.mounted) {
          return current;
        }
        return await _ask(
          context,
          ref,
          current,
          serverJson: serverJson,
          say: say,
        );
      case TaxInvoiceEntry.form:
        return await _ask(
          context,
          ref,
          current,
          serverJson: serverJson,
          say: say,
        );
    }
  } finally {
    inputs.close();
    _running.remove(order.id);
  }
}

/// The inputs once loaded; null if they never come.
Future<TaxInvoiceInputs?> _loaded(
  WidgetRef ref,
  String orderId,
  ProviderSubscription<TaxInvoiceInputs?> inputs,
) async {
  if (inputs.read() case final now?) return now;
  final loaded = Completer<TaxInvoiceInputs?>();
  final waiting = ref.listenManual(taxInvoiceInputsProvider(orderId), (
    _,
    next,
  ) {
    if (next != null && !loaded.isCompleted) loaded.complete(next);
  });
  try {
    return await loaded.future.timeout(
      const Duration(seconds: 5),
      onTimeout: () => null,
    );
  } finally {
    waiting.close();
  }
}

/// The form, then the approval, then the request (calls 7 and 11). Cancel
/// at the approval brings the form back with everything typed; the buyer
/// lives in this loop's locals alone (call 19).
Future<OrderDocument> _ask(
  BuildContext context,
  WidgetRef ref,
  OrderDocument order, {
  required Map<String, Object?>? serverJson,
  required void Function(String text, {ToastTone tone}) say,
}) async {
  final l10n = context.l10n;
  var form = const TaxInvoiceForm();
  while (true) {
    if (!context.mounted) return order;
    final filled = await showPosDialog<TaxInvoiceForm>(
      context: context,
      dismissible: false,
      builder: (_) => TaxInvoiceDialog(order: order, form: form),
    );
    if (filled == null || !context.mounted) return order;
    if (!await _stillHere(context) || !context.mounted) return order;
    final buyer = filled.toBuyer();
    if (buyer == null) return order;
    form = filled;
    final approval = await requestApproval(
      context,
      Permission.issueTaxInvoice,
      what: l10n.taxInvoiceApprovalWhat(order.displayNumber),
      approveLabel: l10n.taxInvoiceApprove,
    );
    // Closed because the page is leaving (Checkout's order went elsewhere):
    // neither the form again nor the request.
    if (!context.mounted) return order;
    if (!await _stillHere(context) || !context.mounted) return order;
    if (approval == null) continue;
    try {
      final answered = await ref
          .read(taxInvoiceActionsProvider.notifier)
          .request(
            order: order,
            serverJson: serverJson,
            buyer: buyer,
            approval: approval,
          );
      // The page went while it was sent: its toast can't show.
      if (!context.mounted) return answered;
      final online = ref.read(connectionMonitorProvider) is! ConnectionOffline;
      say(switch (TaxInvoiceAsked.of(answered, online: online)) {
        TaxInvoiceAsked.requested => l10n.taxInvoiceRequested,
        TaxInvoiceAsked.unpaid => l10n.taxInvoiceRequestedUnpaid,
        TaxInvoiceAsked.offline => l10n.taxInvoiceRequestedOffline,
      });
      return answered;
    } on CommandRejected catch (refused) {
      if (!context.mounted) return order;
      say(
        l10n.taxInvoiceReasonWords(
          TaxInvoiceReason.ofRefused(refused.code),
          training: ref.read(trainingModeProvider),
        ),
        tone: ToastTone.failure,
      );
      return order;
    }
  }
}

/// Whether the page [context] belongs to is still the one shown, a frame
/// after the flow's overlay closed: a page leaving (Checkout's `_leave`)
/// pops every overlay, which answers as Cancel does, and stays mounted
/// until its route goes.
Future<bool> _stillHere(BuildContext context) async {
  if (!context.mounted) return false;
  await WidgetsBinding.instance.endOfFrame;
  if (!context.mounted) return false;
  return ModalRoute.isCurrentOf(context) ?? true;
}

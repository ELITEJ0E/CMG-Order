import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/ledger_card.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/order_detail.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';
import 'package:pos_terminal/features/orders/ui/history_table.dart';
import 'package:pos_terminal/features/orders/ui/history_words.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/staff/ui/approve_and_run.dart';
import 'package:pos_terminal/features/staff/ui/clock_dialog.dart';
import 'package:pos_terminal/features/staff/ui/reason_picker.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_flow.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// Opens [row]'s detail (slice T8 calls 5–9 and 18). Its Refund, once a
/// reason is picked, closes it, then asks the manager's approval (one
/// overlay at a time; Cancel there records nothing and reopens nothing),
/// then refunds the order whole, toasts, and reads the history again (it
/// syncs first). Its Tax invoice button closes it too and runs the tax
/// invoice's flow (T17), then the detail opens again, showing what the
/// flow left.
Future<void> openOrderDetail(
  BuildContext context,
  WidgetRef ref,
  HistoryRow row,
) async {
  OrderDetailAnswer? answer;
  while (true) {
    answer = await showPosDialog<OrderDetailAnswer>(
      context: context,
      builder: (_) => OrderDetailDialog(row: row),
    );
    if (answer is! TaxInvoiceAsk || !context.mounted) break;
    final detail = answer.detail;
    await showTaxInvoice(
      context,
      ref,
      detail.document,
      serverJson: detail.serverJson,
      served: detail.taxInvoices,
    );
    if (!context.mounted) return;
  }
  if (answer is! RefundRequest || !context.mounted) return;
  final request = answer;

  final l10n = context.l10n;
  final refunded = await approveAndRun<OrderDocument>(
    context,
    ref,
    Permission.refund,
    what: l10n.refundWhat(
      row.displayNumber,
      formatRinggit(request.plan.paidBack),
      request.reason.label,
    ),
    run: (approval) => ref
        .read(refundActionsProvider.notifier)
        .refundWhole(
          order: request.detail.document,
          serverJson: request.detail.serverJson,
          reason: request.reason,
          approval: approval,
        ),
    done: (_) => l10n.refundDone(row.displayNumber),
    refused: l10n.historyRefundRefused,
  );
  if (refunded == null || !context.mounted) return;
  await ref.read(orderHistoryProvider.notifier).load();
}

/// Reprint on a row or a detail (call 12): a toast; printing is T12's.
void reprintOrder(BuildContext context, WidgetRef ref, HistoryRow row) => ref
    .read(toastsProvider.notifier)
    .show(context.l10n.historyReprinting(row.displayNumber));

/// What the detail answers when it closes on a button: [RefundRequest] or
/// [TaxInvoiceAsk]; closed any other way, nothing.
sealed class OrderDetailAnswer {
  const new();
}

/// Its Tax invoice was pressed: the flow runs on this [detail] (its order,
/// the server's copy of it and the invoices served), then the detail opens
/// again.
final class TaxInvoiceAsk extends OrderDetailAnswer {
  const new(this.detail);

  final OrderDetail detail;
}

/// What the detail answers when its Refund is pressed: the order, the
/// reason picked and what the refund pays back.
final class RefundRequest extends OrderDetailAnswer {
  const new({required this.detail, required this.reason, required this.plan});

  final OrderDetail detail;
  final ReasonChoice reason;
  final RefundPlan plan;
}

/// An order's detail (`O.hdetail`, f13; 560 with the ×): its figures in a
/// ledger and where a refund's money would go; Reprint, and Refund for a
/// paid order with something left. Refund turns it into its reason step
/// (f05): the lines and Total, the catalogue's refund reasons, Cancel back
/// to the detail, and Refund once a reason is picked.
class OrderDetailDialog extends ConsumerStatefulWidget {
  const new({required this.row, super.key});

  final HistoryRow row;

  @override
  ConsumerState<OrderDetailDialog> createState() => _OrderDetailDialogState();
}

class _OrderDetailDialogState extends ConsumerState<OrderDetailDialog> {
  bool _reasonStep = false;
  String? _reasonId;

  /// The whole refund of [_planOf] (null while it is worked out).
  RefundPlan? _plan;
  OrderDocument? _planOf;

  /// Works out the refund of [order] once per document.
  void _planFor(OrderDocument order) {
    if (identical(order, _planOf)) return;
    _planOf = order;
    _plan = null;
    unawaited(
      ref.read(refundActionsProvider.notifier).plan(order).then((plan) {
        if (mounted && identical(order, _planOf)) setState(() => _plan = plan);
      }),
    );
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final row = widget.row;
    final detail = ref.watch(orderDetailProvider(row.id));
    final catalog = ref.watch(catalogProvider).value;
    final day = ref.watch(businessDayProvider);
    final session = ref.watch(orderBookProvider)?.trainingSessionId;
    final counter = ref.watch(deviceSessionProvider).value?.counterName ?? '';

    final loaded = detail.value;
    final document = loaded?.document;
    final refundability = document == null
        ? Refundability.none
        : refundabilityOf(document, day, trainingSessionId: session);
    if (document != null && refundability.canRefund) _planFor(document);
    final plan = refundability.canRefund && !(_plan?.isEmpty ?? true)
        ? _plan
        : null;
    final reasonStep = _reasonStep && plan != null;
    final reasons = [
      for (final reason
          in catalog?.reasons(api.ReasonKind.refund) ??
              const <api.CatalogReasonResource>[])
        ReasonChoice(id: reason.id, label: reason.text),
    ];
    final reason = reasons.where((r) => r.id == _reasonId).firstOrNull;

    final note = switch (refundability) {
      Refundability.dayClosed => l10n.refundDayClosed,
      Refundability.allowed => switch (plan) {
        final plan? => switch (RefundNote.of(
          plan,
          practice: document?.trainingSessionId != null,
        )) {
          final note? => l10n.historyRefundNote(note, counter),
          null => null,
        },
        null => null,
      },
      Refundability.none || Refundability.training => null,
    };

    final Widget body;
    if (document == null || catalog == null) {
      body = SizedBox(
        height: 120,
        child: Center(
          child: detail.hasError
              ? Text(
                  detail.error is HistoryOffline
                      ? l10n.historyOffline
                      : l10n.historyFailed,
                  style: tokens.text.sm.body.copyWith(color: c.inkMuted),
                )
              : const HistorySpinner(),
        ),
      );
    } else {
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _OrderLedgerCard(
            ledger: OrderLedger.of(document, catalog.charges),
            linesOnly: reasonStep,
          ),
          // The ledger's 16 below and the note's 12 above (f13: 28).
          if (note != null) ...[
            SizedBox(height: tokens.space.x4 + tokens.space.x3),
            Text(note, style: tokens.text.sm.body.copyWith(color: c.inkMuted)),
          ],
          if (reasonStep) ...[
            SizedBox(height: tokens.space.x4),
            ReasonPicker(
              inset: 14,
              smallInColumns: false,
              reasons: reasons,
              selectedId: _reasonId,
              onPick: (id) => setState(() => _reasonId = id),
            ),
          ],
        ],
      );
    }

    // Order history offers it only where Checkout would: never for a
    // practice order, and not in the reason step.
    final taxInvoice = loaded == null || reasonStep
        ? null
        : switch (watchTaxInvoiceEntry(
            ref,
            loaded.document,
            served: loaded.taxInvoices,
          )) {
            TaxInvoiceEntry.hidden || TaxInvoiceEntry.practice => null,
            final entry => (asked: entry == TaxInvoiceEntry.status),
          };

    final refund = plan == null
        ? null
        : PosButton(
            label: l10n.refundButton(formatRinggit(plan.paidBack)),
            variant: PosButtonVariant.danger,
            onPressed: !reasonStep
                ? () => setState(() => _reasonStep = true)
                : reason == null
                ? null
                : () => Navigator.of(context).pop(
                    RefundRequest(detail: loaded!, reason: reason, plan: plan),
                  ),
          );

    return PosDialog(
      title: reasonStep
          ? l10n.orderDetailRefundTitle(row.displayNumber)
          : l10n.orderDetailTitle(row.displayNumber),
      subtitle: switch (document) {
        null => null,
        final order => switch (OrderContext.of(order, row)) {
          final about => l10n.historyContextLine(
            about,
            formatOutletClockTime(context, ref, about.at),
          ),
        },
      },
      showClose: true,
      body: body,
      // The footer's buttons sit apart: Reprint (or Cancel) on the left,
      // Refund on the right. A Row, not an Align: a button fills the width
      // an Align offers.
      footerHint: Row(
        children: [
          if (reasonStep)
            PosButton(
              label: l10n.actionCancel,
              variant: PosButtonVariant.tonal,
              onPressed: () => setState(() {
                _reasonStep = false;
                _reasonId = null;
              }),
            )
          else
            PosButton(
              label: l10n.historyReprint,
              icon: LucideIcons.printer,
              onPressed: () => reprintOrder(context, ref, row),
            ),
          if (taxInvoice != null) ...[
            SizedBox(width: tokens.space.x3),
            // Flexible: with a long refund amount, or in Malay, its words
            // give way before the footer overflows.
            Flexible(
              child: IntrinsicWidth(
                child: PosButton(
                  label: taxInvoice.asked
                      ? l10n.taxInvoiceRequested
                      : l10n.paidTaxInvoice,
                  variant: PosButtonVariant.tonal,
                  onPressed: () =>
                      Navigator.of(context).pop(TaxInvoiceAsk(loaded!)),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        taxInvoice.asked
                            ? LucideIcons.circleCheck
                            : LucideIcons.receiptText,
                      ),
                      SizedBox(width: tokens.space.x2),
                      Flexible(
                        child: Text(
                          l10n.paidTaxInvoice,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
      actions: [?refund],
    );
  }
}

/// The detail's ledger (`.k20-lines`, call 6): rows at least 40 with their
/// line, padding 8 16; the amounts without "RM" 18/800 (f13 measures 18,
/// not the map's 16); the total row padding 12 16, "Total" 18/800 and the
/// amount 28/800 with "RM". In the reason step ([linesOnly]) the lines and
/// Total only.
class _OrderLedgerCard extends StatelessWidget {
  const new({required this.ledger, required this.linesOnly});

  final OrderLedger ledger;
  final bool linesOnly;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    Widget row(String label, Money money, {bool minus = false}) => LedgerRow(
      label: label,
      amount: '${minus ? '−' : ''}${formatAmount(money)}',
      vertical: 8,
    );
    final serviceCharge = ledger.serviceCharge;
    final rounding = ledger.rounding;
    return LedgerCard(
      rowMinHeight: 40,
      rows: [
        for (final item in ledger.items)
          row(l10n.historyItem(item.quantity, item.name), item.amount),
        if (!linesOnly) ...[
          row(l10n.orderDetailSubtotal, ledger.subtotal),
          for (final discount in ledger.discounts)
            row(discount.name, discount.amount, minus: true),
          if (serviceCharge != null)
            row(
              l10n.orderDetailServiceCharge(
                formatPercent(ledger.serviceChargeRate),
              ),
              serviceCharge,
            ),
          row(l10n.orderDetailSst(formatPercent(ledger.taxRate)), ledger.tax),
          if (rounding != null) row(l10n.orderDetailRounding, rounding),
        ],
      ],
      total: LedgerTotalRow(
        label: l10n.orderDetailTotal,
        amount: formatRinggit(ledger.total),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      ),
    );
  }
}

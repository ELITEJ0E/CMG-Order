import 'package:collection/collection.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_menu.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/catalog/data/loaded_catalog.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';
import 'package:pos_terminal/features/checkout/ui/paid_parts.dart';
import 'package:pos_terminal/features/checkout/ui/split_words.dart';
import 'package:pos_terminal/features/staff/ui/approve_and_run.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// Shows how paid [part] of [order]'s split was paid, under its [chip] and
/// kept inside the console ([within]). Answers the payment to refund, or
/// null when closed by a tap outside or by the part no longer being paid.
Future<Payment?> showPartDetails(
  BuildContext chip,
  OrderDocument order,
  SplitPartView part, {
  required Rect within,
}) => showAnchoredMenu<Payment>(
  chip,
  within: within,
  builder: (_) => PartDetails(order: order, part: part),
);

/// Asks for a refund reason and a manager's PIN on one card, then [refund]s
/// [payment] of [order] with both. Answers what [refund] does; null when
/// cancelled, or when the outlet has no refund reasons ([onNoReasons]).
Future<OrderDocument?> approvePartRefund(
  BuildContext context,
  WidgetRef ref,
  OrderDocument order,
  Payment payment, {
  required Future<OrderDocument?> Function(
    ReasonChoice reason,
    Approval approval,
  )
  refund,
  required String Function(String code) refused,
  required VoidCallback onNoReasons,
}) async {
  final l10n = context.l10n;
  final catalog = await ref.loadedCatalog();
  if (!context.mounted) return null;
  final reasons = [
    for (final reason
        in catalog?.reasons(api.ReasonKind.refund) ??
            const <api.CatalogReasonResource>[])
      ReasonChoice(id: reason.id, label: reason.text),
  ];
  if (reasons.isEmpty) {
    onNoReasons();
    return null;
  }
  return await approveAndRun<OrderDocument?>(
    context,
    ref,
    Permission.refund,
    what: l10n.splitRefundWhat(
      paymentNumberOf(order, payment),
      paidMethodOf(l10n, payment),
      formatRinggit(payment.collected),
    ),
    reasons: reasons,
    approveLabel: l10n.splitRefundApprove,
    run: (approval) =>
        refund(reasons.firstWhere((r) => r.id == approval.reasonId), approval),
    // The page says it, over the console.
    done: (_) => null,
    refused: refused,
  );
}

/// The popover of a paid part: 296 wide, how each of its payments was paid
/// and a button to pay that one back. It follows the order: another till's
/// payment of the part joins it, and it closes once none holds money.
class PartDetails extends ConsumerWidget {
  const new({required this.order, required this.part, super.key});

  static const width = 296.0;

  final OrderDocument order;
  final SplitPartView part;

  /// [part] as [order] has it now; null once it holds no payment.
  SplitPartView? _of(OrderDocument? order) {
    final now = order == null
        ? null
        : SplitView.of(order)?.parts.firstWhereOrNull(
            // By amount the payment is the part: its number may change.
            (now) => part.partId == null
                ? now.payments.any((p) => p.id == part.payments.first.id)
                : now.partId == part.partId,
          );
    return now == null || now.payments.isEmpty ? null : now;
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    ref.listen(bookOrderProvider(order.id), (_, next) {
      if (!next.hasValue || _of(next.value) != null) return;
      if (ModalRoute.of(context)?.isCurrent ?? false) {
        Navigator.of(context).pop();
      }
    });
    final live = ref.watch(bookOrderProvider(order.id)).value;
    // As it was while it closes.
    final (shown, now) = switch (_of(live)) {
      final now? => (live!, now),
      null => (order, part),
    };
    final title = l10n.splitPartPaidTitle(
      l10n.partName(shown.split!.mode, now.number),
    );

    return Semantics(
      container: true,
      explicitChildNodes: true,
      namesRoute: true,
      label: title,
      child: Container(
        width: width,
        decoration: BoxDecoration(
          color: c.surface,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: c.line),
          boxShadow: const [
            BoxShadow(
              color: Color(0x290F172A),
              offset: Offset(0, 12),
              blurRadius: 32,
            ),
          ],
        ),
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              ExcludeSemantics(
                child: Padding(
                  padding: const EdgeInsets.only(bottom: 4),
                  child: Row(
                    children: [
                      PartCircle(
                        size: 28,
                        color: c.positive,
                        child: Icon(
                          LucideIcons.check,
                          size: 18,
                          color: c.surface,
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          title,
                          style: tokens.text.sm.bold.body.copyWith(
                            color: c.ink,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              for (final payment in now.payments) ...[
                if (now.payments.length > 1)
                  _Row(
                    label: l10n.paidPaymentNumber(
                      paymentNumberOf(shown, payment),
                    ),
                    heading: true,
                  ),
                for (final (label, value) in _rowsOf(l10n, payment))
                  _Row(label: label, value: value),
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: PosButton(
                    label: l10n.splitRefund,
                    variant: PosButtonVariant.danger,
                    expand: true,
                    onPressed: () => Navigator.of(context).pop(payment),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  static List<(String, String)> _rowsOf(
    AppLocalizations l10n,
    Payment payment,
  ) => [
    (l10n.splitMethod, paidMethodOf(l10n, payment)),
    (l10n.splitPaid, formatRinggit(payment.collected)),
    if (!payment.rounding.isZero)
      (l10n.splitRounding, formatSigned(payment.rounding)),
    if (payment.received case final received? when payment.tender.isCash) ...[
      (l10n.paidReceived, formatRinggit(received)),
      (l10n.splitChangeGiven, formatRinggit(paidChangeOf(payment))),
    ],
  ];
}

/// A row of the popover, 16 on 32: a [label] and its [value], or a
/// [heading] over a payment's rows.
class _Row extends StatelessWidget {
  const new({required this.label, this.value, this.heading = false});

  final String label;
  final String? value;
  final bool heading;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final text = tokens.text.sm.body;
    return MergeSemantics(
      child: SizedBox(
        height: 32,
        child: Row(
          children: [
            Text(
              label,
              style: heading
                  ? text.bold.copyWith(color: c.ink)
                  : text
                        .copyWith(fontWeight: FontWeight.w600)
                        .copyWith(color: c.inkSubtle),
            ),
            const SizedBox(width: 12),
            if (value case final value?)
              Expanded(
                child: Text(
                  value,
                  textAlign: TextAlign.end,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: text.bold.tabular.copyWith(color: c.ink),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

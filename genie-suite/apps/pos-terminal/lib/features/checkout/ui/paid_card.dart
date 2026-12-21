import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/checkout/domain/receipts.dart';
import 'package:pos_terminal/features/checkout/ui/email_receipt_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/paid_parts.dart';
import 'package:pos_terminal/features/checkout/ui/receipt_qr_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/split_words.dart';
import 'package:pos_terminal/features/checkout/ui/training_tag.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_flow.dart';

/// The Paid card's four ways out.
enum PaidChoice { print, email, qr, taxInvoice, none }

/// Shows the Paid card for [paid] (the completed order the payment
/// returned) until a receipt choice is recorded, and answers what the
/// finish toast says ("Receipt printed"). Email and QR e-receipt take the
/// card's place while open (e16); their Cancel brings it back. Copy per
/// payer prints each payment's receipt and leaves the card open. Not
/// dismissible.
Future<String> showPaidCard(
  BuildContext context,
  WidgetRef ref,
  OrderDocument paid,
) async {
  var order = paid;
  final l10n = context.l10n;
  // Kept while Email or QR e-receipt takes the card's place.
  var copied = false;

  /// Records a copy for each payer; whether it was taken.
  Future<bool> copy() async {
    final staff = ref.read(signedInStaffProvider);
    final book = ref.read(orderBookProvider);
    if (staff == null || book == null) return false;
    final toasts = ref.read(toastsProvider.notifier);
    final payments = _heldOf(order);
    try {
      await requestCopies(
        book,
        orderId: order.id,
        paymentIds: [for (final payment in payments) payment.id],
        staffId: staff.id,
      );
    } on CommandRejected catch (refused) {
      toasts.show(
        ticketRefused(
          l10n,
          refused.code,
          training: ref.read(trainingModeProvider),
        ),
        tone: ToastTone.failure,
      );
      return false;
    }
    toasts.show(
      l10n.paidCopiesPrinted(payments.length),
      tone: ToastTone.success,
    );
    return copied = true;
  }

  while (true) {
    if (!context.mounted) return l10n.paidSaidNone;
    final choice = await showPosDialog<PaidChoice>(
      context: context,
      dismissible: false,
      builder: (_) => PaidCard(order: order, copied: copied, onCopy: copy),
    );
    if (!context.mounted) return l10n.paidSaidNone;
    final String said;
    final ReceiptKind kind;
    String? email;
    switch (choice) {
      case null || PaidChoice.none:
        return l10n.paidSaidNone;
      case PaidChoice.print:
        kind = ReceiptKind.print;
        said = l10n.paidSaidPrinted;
      case PaidChoice.email:
        email = await showPosDialog<String>(
          context: context,
          builder: (_) => const EmailReceiptDialog(),
        );
        if (email == null) continue;
        kind = ReceiptKind.email;
        said = l10n.paidSaidEmailed;
      case PaidChoice.taxInvoice:
        // The card comes back with the order as the request left it.
        order = await showTaxInvoice(context, ref, order);
        continue;
      case PaidChoice.qr:
        final base =
            ref.read(deviceSessionProvider).value?.receiptBaseUrl ?? '';
        final done = await showPosDialog<bool>(
          context: context,
          builder: (_) =>
              ReceiptQrDialog(url: '$base${order.receiptToken ?? ''}'),
        );
        if (done != true) continue;
        kind = ReceiptKind.qr;
        said = l10n.paidSaidQr;
    }
    final staff = ref.read(signedInStaffProvider);
    final book = ref.read(orderBookProvider);
    if (staff == null || book == null) return said;
    try {
      await requestReceipt(
        book,
        orderId: order.id,
        kind: kind,
        staffId: staff.id,
        email: email,
      );
      return said;
    } on CommandRejected catch (refused) {
      ref
          .read(toastsProvider.notifier)
          .show(
            ticketRefused(
              l10n,
              refused.code,
              training: ref.read(trainingModeProvider),
            ),
            tone: ToastTone.failure,
          );
    }
  }
}

/// The payments of [order] that still hold money: each a payer's.
List<Payment> _heldOf(OrderDocument order) => [
  for (final payment in order.payments)
    if (order.leftToRefund(payment).isPositive) payment,
];

/// The Paid card (e15, `.sheet.k60-paid`): the order [order] the payment
/// returned, completed. It pops with the cashier's [PaidChoice]. A split
/// bill lists what each part paid; a payment paid back is left out. With two
/// payments or more, [onCopy] prints each payer's copy and the card stays.
class PaidCard extends ConsumerStatefulWidget {
  const new({
    required this.order,
    required this.copied,
    required this.onCopy,
    super.key,
  });

  final OrderDocument order;

  /// The copies were asked for already.
  final bool copied;

  /// Asks for the copies; whether they were taken.
  final Future<bool> Function() onCopy;

  @override
  ConsumerState<PaidCard> createState() => _PaidCardState();
}

class _PaidCardState extends ConsumerState<PaidCard> {
  late bool _copied = widget.copied;

  /// On its way: a second tap prints nothing more.
  bool _copying = false;

  Future<void> _copy() async {
    if (_copying) return;
    _copying = true;
    final taken = await widget.onCopy();
    _copying = false;
    if (taken && mounted) setState(() => _copied = true);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final order = widget.order;
    final payments = _heldOf(order);
    final copies = payments.length > 1;
    // A bill of RM 0.00 is paid with a payment that holds nothing.
    if (payments.isEmpty) payments.addAll(order.payments);
    final single = payments.length == 1 ? payments.single : null;
    final last = payments.lastOrNull;
    final collected = Money.sum(payments.map((payment) => payment.collected));
    final subtitle = paidSubtitleOf(
      l10n,
      order,
      table: switch (order.tableId) {
        final tableId? => l10n.tableTitle(
          ref.watch(floorViewProvider),
          tableId,
        ),
        null => null,
      },
    );

    // A practice order reaches no customer (T16b call 9): read from the
    // order, so a card left open can't change with the mode.
    final practice = order.trainingSessionId != null;
    final entry = watchTaxInvoiceEntry(ref, order);
    final asked = watchTaxInvoiceView(ref, order)?.asked ?? false;
    Widget receipt(String label, IconData icon, PaidChoice choice) =>
        PaidReceiptButton(
          label: label,
          icon: icon,
          onPressed: practice && choice != PaidChoice.print
              ? null
              : () => Navigator.of(context).pop(choice),
        );

    return PaidFrame(
      tag: practice ? const TrainingTag() : null,
      note: practice
          ? l10n.trainingPaidOff
          : taxInvoiceSuggested(order, entry)
          ? l10n.taxInvoiceOfferAbove
          : null,
      head: PaidHead(
        title: l10n.paidTitle,
        subtitle: switch (order.split) {
          OrderSplit(mode: SplitMode.item, :final parts) =>
            l10n.paidSubtitleChecks(subtitle, parts.length),
          _ => subtitle,
        },
      ),
      tiles: [
        PaidTile(label: l10n.paidAmount, amount: collected),
        // The change to hand over now: the last payer's.
        if (last != null && last.tender.isCash)
          PaidTile(
            label: l10n.paidChangeDue,
            amount: paidChangeOf(last),
            positive: true,
          ),
      ],
      rows: [
        if (single != null) ...[
          PaidRow(label: l10n.paidMethod, value: paidMethodOf(l10n, single)),
          if (single.received case final received? when single.tender.isCash)
            PaidRow(label: l10n.paidReceived, value: formatRinggit(received)),
        ] else
          for (final payment in payments)
            PaidRow(
              label: l10n.paymentName(order, payment),
              value: payment.tender.isCash && payment.received != null
                  ? l10n.paidPaymentLineChange(
                      paidMethodOf(l10n, payment),
                      formatRinggit(payment.collected),
                      formatRinggit(paidChangeOf(payment)),
                    )
                  : l10n.paidPaymentLine(
                      paidMethodOf(l10n, payment),
                      formatRinggit(payment.amount),
                    ),
            ),
      ],
      receipts: [
        receipt(l10n.paidPrint, LucideIcons.printer, PaidChoice.print),
        receipt(l10n.paidEmail, LucideIcons.mail, PaidChoice.email),
        receipt(l10n.paidQr, LucideIcons.qrCode, PaidChoice.qr),
        if (copies)
          PaidReceiptButton(
            label: _copied ? l10n.splitPrinted : l10n.paidCopyPerPayer,
            icon: LucideIcons.users,
            done: _copied,
            onPressed: _copy,
          ),
      ],
      footer: [
        if (entry != TaxInvoiceEntry.hidden)
          PosButton(
            // Once asked for, the icon is a tick and the screen reader says
            // so; the words stay (T17 call 16).
            label: asked ? l10n.taxInvoiceRequested : l10n.paidTaxInvoice,
            variant: PosButtonVariant.tonal,
            padding: 24,
            onPressed: entry == TaxInvoiceEntry.practice
                ? null
                : () => Navigator.of(context).pop(PaidChoice.taxInvoice),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(asked ? LucideIcons.circleCheck : LucideIcons.receiptText),
                SizedBox(width: PosTokens.of(context).space.x2),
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
        const Spacer(),
        PosButton(
          label: l10n.paidNoReceipt,
          variant: PosButtonVariant.tonal,
          padding: 24,
          onPressed: () => Navigator.of(context).pop(PaidChoice.none),
        ),
      ],
    );
  }
}

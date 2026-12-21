import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/receipts.dart';
import 'package:pos_terminal/features/checkout/ui/email_receipt_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/paid_parts.dart';
import 'package:pos_terminal/features/checkout/ui/receipt_qr_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/training_tag.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';

/// Shows the paid card of a part of [order]'s split bill (e23): [payment],
/// taken from [name] ("Guest 1"), with [next] ("Guest 2") to continue to.
/// Until Continue it stays: each receipt is a request for that payment, and
/// a payer can have more than one kind. Email and QR e-receipt take the
/// card's place while open. Not dismissible.
Future<void> showPartPaidCard(
  BuildContext context,
  WidgetRef ref,
  OrderDocument order, {
  required Payment payment,
  required String name,
  required String? next,
}) async {
  final l10n = context.l10n;
  final done = <ReceiptKind>{};

  /// Records the request; whether it was taken.
  Future<bool> request(ReceiptKind kind, {String? email}) async {
    final staff = ref.read(signedInStaffProvider);
    final book = ref.read(orderBookProvider);
    if (staff == null || book == null) return false;
    try {
      await requestReceipt(
        book,
        orderId: order.id,
        kind: kind,
        staffId: staff.id,
        email: email,
        paymentId: payment.id,
      );
    } on CommandRejected catch (refused) {
      if (!context.mounted) return false;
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
      return false;
    }
    done.add(kind);
    return true;
  }

  while (true) {
    if (!context.mounted) return;
    final asked = await showPosDialog<ReceiptKind>(
      context: context,
      dismissible: false,
      builder: (_) => PartPaidCard(
        order: order,
        payment: payment,
        name: name,
        next: next,
        done: done,
        onPrint: () => request(ReceiptKind.print),
      ),
    );
    if (!context.mounted) return;
    switch (asked) {
      case null || ReceiptKind.print:
        return;
      case ReceiptKind.email:
        final email = await showPosDialog<String>(
          context: context,
          builder: (_) => const EmailReceiptDialog(),
        );
        if (email != null && context.mounted) {
          await request(ReceiptKind.email, email: email);
        }
      case ReceiptKind.qr:
        final base =
            ref.read(deviceSessionProvider).value?.receiptBaseUrl ?? '';
        final shown = await showPosDialog<bool>(
          context: context,
          builder: (_) =>
              ReceiptQrDialog(url: '$base${payment.receiptToken ?? ''}'),
        );
        if (shown == true && context.mounted) await request(ReceiptKind.qr);
    }
  }
}

/// The card itself. It pops with the receipt whose dialog takes its place,
/// or with nothing to continue.
class PartPaidCard extends ConsumerStatefulWidget {
  const new({
    required this.order,
    required this.payment,
    required this.name,
    required this.next,
    required this.done,
    required this.onPrint,
    super.key,
  });

  final OrderDocument order;
  final Payment payment;
  final String name;
  final String? next;

  /// The receipts already asked for.
  final Set<ReceiptKind> done;
  final Future<bool> Function() onPrint;

  @override
  ConsumerState<PartPaidCard> createState() => _PartPaidCardState();
}

class _PartPaidCardState extends ConsumerState<PartPaidCard> {
  Future<void> _print() async {
    await widget.onPrint();
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final order = widget.order;
    final payment = widget.payment;
    final done = widget.done;
    final next = widget.next;
    // A practice order reaches no customer (T16b call 9).
    final practice = order.trainingSessionId != null;

    return PaidFrame(
      part: true,
      tag: practice ? const TrainingTag() : null,
      note: practice ? l10n.trainingPaidOff : null,
      head: PaidHead(
        title: l10n.splitPartPaidTitle(widget.name),
        subtitle: paidSubtitleOf(
          l10n,
          order,
          table: switch (order.tableId) {
            final tableId? => l10n.tableTitle(
              ref.watch(floorViewProvider),
              tableId,
            ),
            null => null,
          },
        ),
      ),
      tiles: [
        PaidTile(label: l10n.paidAmount, amount: payment.collected),
        if (payment.tender.isCash)
          PaidTile(
            label: l10n.paidChangeDue,
            amount: paidChangeOf(payment),
            positive: true,
          ),
      ],
      rows: [
        PaidRow(
          part: true,
          label: l10n.paidMethod,
          value: paidMethodOf(l10n, payment),
        ),
        if (payment.received case final received? when payment.tender.isCash)
          PaidRow(
            part: true,
            label: l10n.paidReceived,
            value: formatRinggit(received),
          ),
        PaidRow(
          part: true,
          label: l10n.checkoutLeftToPay,
          value: formatRinggit(PaymentDraft.leftOf(order)),
        ),
      ],
      receipts: [
        for (final (kind, icon, label, said) in [
          (
            ReceiptKind.print,
            LucideIcons.printer,
            l10n.paidPrint,
            l10n.splitPrinted,
          ),
          (
            ReceiptKind.email,
            LucideIcons.mail,
            l10n.paidEmail,
            l10n.splitEmailed,
          ),
          (ReceiptKind.qr, LucideIcons.qrCode, l10n.paidQr, l10n.splitQrShown),
        ])
          PaidReceiptButton(
            label: done.contains(kind) ? said : label,
            icon: icon,
            done: done.contains(kind),
            onPressed: kind == ReceiptKind.print
                ? _print
                : practice
                ? null
                : () => Navigator.of(context).pop(kind),
          ),
      ],
      footer: [
        const Spacer(),
        PosButton(
          label: next == null ? l10n.receiptQrDone : l10n.splitContinueTo(next),
          variant: PosButtonVariant.primary,
          keycap: true,
          padding: 24,
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    );
  }
}

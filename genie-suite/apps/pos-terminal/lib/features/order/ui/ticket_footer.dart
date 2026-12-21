import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';

/// The ticket's footer: the items, the charges in the total and the total,
/// the breakdown over them when [breakdown], and the buttons: Hold and Pay
/// on takeaway (c02); at a table Pay bill with Send (b02), or with Print
/// bill once nothing is new (b33).
class TicketFooter extends StatelessWidget {
  const new({
    required this.source,
    required this.ticket,
    required this.charges,
    required this.breakdown,
    required this.onBreakdown,
    required this.onPrintBill,
    super.key,
  });

  final TicketSource source;
  final Ticket ticket;
  final Charges? charges;
  final bool breakdown;
  final VoidCallback onBreakdown;

  /// A table's Print bill.
  final VoidCallback onPrintBill;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final bill = ticket.bill;
    final source = this.source;
    final atTable = source is TableTicket;
    final serviceRate = charges == null
        ? ''
        : formatPercent(charges!.serviceChargeRate);
    final taxRate = charges == null ? '' : formatPercent(charges!.taxRate);
    // Takeaway shows what the outlet charges; a table what its bill carries,
    // which its takeaway lines change.
    final taxed = atTable
        ? bill.tax != Money.zero
        : charges?.taxOnTakeaway ?? false;
    final serviceCharged = atTable
        ? bill.serviceCharge != Money.zero
        : charges?.serviceChargeOnTakeaway ?? false;
    final chip = switch ((service: atTable && serviceCharged, tax: taxed)) {
      (service: true, tax: _) => l10n.tableTicketChargesChip(serviceRate),
      (service: false, tax: true) => l10n.orderTaxChip(taxRate),
      _ => null,
    };

    // `.k-bfoot`: padded 12 16 16, the rows 12 apart. The keycaps' lip
    // takes 4 of the bottom 16 (a shadow in the prototype, laid out here).
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      decoration: const BoxDecoration(
        border: Border(top: BorderSide(color: Color(0xFFE5E8F0))),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (breakdown && charges != null && chip != null)
            _Breakdown(
              rows: [
                (l10n.orderSubtotal, bill.net),
                if (serviceCharged)
                  (
                    atTable && ticket.lines.any((line) => line.takeaway)
                        ? l10n.tableTicketServiceChargeDineIn(serviceRate)
                        : l10n.orderServiceCharge(serviceRate),
                    bill.serviceCharge,
                  ),
                if (taxed) (l10n.orderTax(taxRate), bill.tax),
              ],
            ),
          // `.k50-tot`: as tall as the total's 28 on 1.5.
          SizedBox(
            height: 42,
            child: Row(
              children: [
                Text(
                  l10n.orderItems(ticket.itemCount),
                  style: tokens.text.sm.bold.copyWith(color: c.ink),
                ),
                if (chip != null) ...[
                  SizedBox(width: tokens.space.x2),
                  _ChargesChip(
                    label: chip,
                    open: breakdown,
                    onTap: onBreakdown,
                  ),
                ],
                const Spacer(),
                Text(
                  formatRinggit(bill.total),
                  style: tokens.text.lg.heavy.tabular.copyWith(color: c.ink),
                ),
              ],
            ),
          ),
          SizedBox(height: tokens.space.x3),
          switch (source) {
            TableTicket() => _TableButtons(
              source: source,
              ticket: ticket,
              onPrintBill: onPrintBill,
            ),
            TakeawayTicket() => _TakeawayButtons(ticket: ticket),
          },
        ],
      ),
    );
  }
}

/// Hold and Pay (c01, c02).
class _TakeawayButtons extends ConsumerWidget {
  const new({required this.ticket});

  final Ticket ticket;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final canSell = !ticket.isEmpty && !ticket.holdsPayment;
    return _ButtonPair(
      left: PosButton(
        label: l10n.orderHold,
        size: PosButtonSize.lg,
        keycap: true,
        expand: true,
        onPressed: canSell ? () => _hold(context, ref) : null,
      ),
      right: PosButton(
        label: ticket.isEmpty
            ? l10n.orderPay
            : ticket.holdsPayment
            ? l10n.orderPayLeft(formatRinggit(ticket.leftToPay))
            : l10n.orderPayTotal(formatRinggit(ticket.bill.total)),
        size: PosButtonSize.lg,
        padding: _heldPadding(context, ticket),
        variant: PosButtonVariant.primary,
        keycap: true,
        expand: true,
        onPressed: switch (ticket) {
          OrderTicket(:final order) when !ticket.isEmpty =>
            () => context.goNamed(
              'checkout',
              pathParameters: {'orderId': order.id},
            ),
          _ => null,
        },
      ),
    );
  }

  Future<void> _hold(BuildContext context, WidgetRef ref) async {
    final l10n = context.l10n;
    final toasts = ref.read(toastsProvider.notifier);
    final number = await runTicketAction(
      context,
      (ticket) => ticket.hold(),
      source: const TakeawayTicket(),
    );
    if (number != null) {
      toasts.show(l10n.orderHeld(number), tone: ToastTone.success);
    }
  }
}

/// A table's buttons: Pay bill and Send n new while new items wait, Print
/// bill and Pay bill once none does, Pay bill alone and off on an empty
/// ticket.
class _TableButtons extends ConsumerStatefulWidget {
  const new({
    required this.source,
    required this.ticket,
    required this.onPrintBill,
  });

  final TableTicket source;
  final Ticket ticket;
  final VoidCallback onPrintBill;

  @override
  ConsumerState<_TableButtons> createState() => _TableButtonsState();
}

class _TableButtonsState extends ConsumerState<_TableButtons> {
  /// While a send runs, both buttons are off: a second tap can't send twice
  /// (slice T9d call 15), nor leave for Checkout under it.
  bool _sending = false;

  Future<void> _send() async {
    setState(() => _sending = true);
    await sendTableTicket(context, ref, widget.source);
    if (mounted) setState(() => _sending = false);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final ticket = widget.ticket;
    final fresh = ticket.unsent.fold(0, (sum, line) => sum + line.quantity);
    final pay = PosButton(
      label: ticket.holdsPayment
          ? l10n.orderPayLeft(formatRinggit(ticket.leftToPay))
          : l10n.tableTicketPayBill,
      size: PosButtonSize.lg,
      padding: _heldPadding(context, ticket),
      variant: fresh > 0
          ? PosButtonVariant.secondary
          : PosButtonVariant.primary,
      keycap: true,
      expand: true,
      onPressed: switch (ticket) {
        OrderTicket(:final order) when !ticket.isEmpty && !_sending =>
          () => context.goNamed(
            'table-checkout',
            pathParameters: {
              'tableId': widget.source.tableId,
              'orderId': order.id,
            },
          ),
        _ => null,
      },
    );
    if (ticket.isEmpty) return pay;
    if (fresh > 0) {
      return _ButtonPair(
        wideLeft: ticket.holdsPayment,
        left: pay,
        right: PosButton(
          label: l10n.tableTicketSend(fresh),
          size: PosButtonSize.lg,
          padding: _heldPadding(context, ticket),
          variant: PosButtonVariant.primary,
          keycap: true,
          expand: true,
          onPressed: _sending ? null : _send,
        ),
      );
    }
    return _ButtonPair(
      left: PosButton(
        label: l10n.tableTicketPrintBill,
        icon: LucideIcons.printer,
        size: PosButtonSize.lg,
        keycap: true,
        expand: true,
        onPressed: widget.onPrintBill,
      ),
      right: pay,
    );
  }
}

/// The padding of the pay button, and of Send beside it: less than their
/// size's once a payment is held, as "Pay RM 1,234.56 left" is longer than any
/// other label here.
double? _heldPadding(BuildContext context, Ticket ticket) =>
    ticket.holdsPayment ? PosTokens.of(context).space.x2 : null;

/// The footer's two buttons, 1 : 1.45.
class _ButtonPair extends StatelessWidget {
  const new({required this.left, required this.right, this.wideLeft = false});

  final Widget left;
  final Widget right;

  /// The left button takes the bigger share: it is to pay what is left, whose
  /// label is the long one.
  final bool wideLeft;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) {
      // `flex: 1` and `flex: 1.45` on `.k-btn.lg` (border-box): each starts
      // at its padding and border (24 + 24 + 1.5 + 1.5), and the rest of the
      // row is shared 1 : 1.45.
      const base = 51.0;
      final gap = PosTokens.of(context).space.x2;
      final free = constraints.maxWidth - gap - 2 * base;
      return Row(
        children: [
          SizedBox(
            width: base + free * (wideLeft ? 1.45 : 1) / 2.45,
            child: left,
          ),
          SizedBox(width: gap),
          Expanded(child: right),
        ],
      );
    },
  );
}

/// The bill over the totals (`.k-bkd`, b34): 16 rows 4 apart, the amounts
/// bold, 8 over a hairline, and 12 to the totals.
class _Breakdown extends StatelessWidget {
  const new({required this.rows});

  final List<(String, Money)> rows;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final text = tokens.text.sm.body.copyWith(color: tokens.colors.ink);
    return Container(
      margin: EdgeInsets.only(bottom: tokens.space.x3),
      padding: EdgeInsets.only(bottom: tokens.space.x2),
      decoration: const BoxDecoration(
        border: Border(bottom: BorderSide(color: Color(0xFFEAEEF5))),
      ),
      child: Column(
        children: [
          for (final (index, (label, amount)) in rows.indexed)
            Padding(
              padding: EdgeInsets.only(top: index == 0 ? 0 : tokens.space.x1),
              child: Row(
                children: [
                  Expanded(child: Text(label, style: text)),
                  Text(formatRinggit(amount), style: text.bold.tabular),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// "+SST 6% ⌄": opens the bill's breakdown above the footer.
class _ChargesChip extends StatelessWidget {
  const new({required this.label, required this.open, required this.onTap});

  final String label;
  final bool open;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      expanded: open,
      child: GestureDetector(
        onTap: onTap,
        child: Container(
          height: 40,
          padding: const EdgeInsets.symmetric(horizontal: 12),
          // `.k-lnk` in the footer: 16 bold, the chevron 4 after it.
          decoration: BoxDecoration(
            color: c.surfaceTonal,
            borderRadius: BorderRadius.circular(10),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(label, style: tokens.text.sm.bold.copyWith(color: c.ink)),
              const SizedBox(width: 4),
              Icon(
                open ? LucideIcons.chevronUp : LucideIcons.chevronDown,
                size: 16,
                color: c.ink,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

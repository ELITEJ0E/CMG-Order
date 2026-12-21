import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';

/// A line of an order's detail: "2× Café Latte", its amount as the ticket
/// shows it (unit price with options × quantity, before discounts).
@immutable
final class LedgerItem {
  const new({required this.name, required this.quantity, required this.amount});

  final String name;
  final int quantity;
  final Money amount;

  @override
  bool operator ==(Object other) =>
      other is LedgerItem &&
      other.name == name &&
      other.quantity == quantity &&
      other.amount == amount;

  @override
  int get hashCode => Object.hash(name, quantity, amount);

  @override
  String toString() => 'LedgerItem($quantity× $name, $amount)';
}

/// A discount of an order's detail, by its name, and what it took.
@immutable
final class LedgerDiscount {
  const new({required this.name, required this.amount});

  final String name;
  final Money amount;

  @override
  bool operator ==(Object other) =>
      other is LedgerDiscount && other.name == name && other.amount == amount;

  @override
  int get hashCode => Object.hash(name, amount);
}

/// The figures of an order's detail (slice T8 call 6), top to bottom.
@immutable
final class OrderLedger {
  new({
    required List<LedgerItem> items,
    required this.subtotal,
    required List<LedgerDiscount> discounts,
    required this.serviceCharge,
    required this.serviceChargeRate,
    required this.tax,
    required this.taxRate,
    required this.rounding,
    required this.total,
  }) : items = List.unmodifiable(items),
       discounts = List.unmodifiable(discounts);

  /// [order]'s figures, its rates the outlet's now ([charges], the
  /// catalogue's: the order keeps none), as Checkout labels them.
  factory of(OrderDocument order, Charges charges) {
    final rounding = order.rounding;
    return OrderLedger(
      items: [
        for (final line in order.lines)
          if (line.status != LineStatus.voided)
            LedgerItem(
              name: line.name,
              quantity: line.quantity,
              amount: line.unitPrice * line.quantity,
            ),
      ],
      subtotal: order.bill.gross,
      discounts: [
        for (final discount in order.discounts)
          LedgerDiscount(name: discount.name, amount: discount.taken),
      ],
      serviceCharge: order.bill.serviceCharge.isZero
          ? null
          : order.bill.serviceCharge,
      serviceChargeRate: charges.serviceChargeRate,
      tax: order.bill.tax,
      taxRate: charges.taxRate,
      rounding: rounding.isZero ? null : rounding,
      total: order.bill.total + rounding,
    );
  }

  /// The lines not voided.
  final List<LedgerItem> items;

  /// `bill.gross`.
  final Money subtotal;

  /// Each discount, shown "−4.41".
  final List<LedgerDiscount> discounts;

  /// Null when none is charged (the row is left out).
  final Money? serviceCharge;
  final Rate serviceChargeRate;
  final Money tax;
  final Rate taxRate;

  /// The payments' cash rounding summed; null when zero (no row).
  final Money? rounding;

  /// What the customer paid: `bill.total` with the rounding.
  final Money total;
}

/// The line under an order detail's title (call 6): "Paid by card at
/// 2:24 pm, Dine-in T7". The screen words it; this says what it names.
@immutable
final class OrderContext {
  new({
    required this.status,
    required List<Tender> tenders,
    required this.at,
    required this.type,
    required this.tableName,
  }) : tenders = List.unmodifiable(tenders);

  /// [order]'s, its table's name from its history [row] (the document has
  /// only its ID).
  factory of(OrderDocument order, HistoryRow row) => OrderContext(
    status: order.status,
    tenders: <Tender>{for (final payment in order.payments) payment.tender}
        .toList(),
    at: order.status == OrderStatus.completed
        ? order.closedAt ?? order.openedAt
        : order.openedAt,
    type: order.type,
    tableName: row.tableName,
  );

  /// Paid (completed), Refunded, Part refunded, Voided, Cancelled.
  final OrderStatus status;

  /// The tenders paid with, distinct, in payment order.
  final List<Tender> tenders;

  /// When it was paid (a completed order) or opened (any other); UTC.
  final DateTime at;

  final OrderType type;

  /// The table's name ("T7") of a dine-in order; null for none.
  final String? tableName;

  /// Whether the line says "ordered at" (voided, cancelled) rather than
  /// "paid by … at".
  bool get ordered => switch (status) {
    OrderStatus.voided ||
    OrderStatus.cancelled ||
    // A practice order left unfinished (T16b).
    OrderStatus.open ||
    OrderStatus.held => true,
    _ => false,
  };
}

/// Where a refund's money goes (the note under the ledger, call 18): by the
/// tenders of the refund plan's parts, so a partly refunded order names only
/// what is left. The screen words it, with the counter's name for cash.
enum RefundNote {
  /// "The refund comes out of the Counter 1 drawer."
  cash,

  /// "The refund goes back to the card."
  card,

  /// "The refund goes back to the account that paid."
  duitNow,

  /// "The refund goes back to the e-wallet."
  eWallet,

  /// "Each part goes back the way it was paid, cash from the Counter 1
  /// drawer."
  mixedWithCash,

  /// "Each part goes back the way it was paid."
  mixedWithoutCash,

  /// "Practice refund. No money goes back." (T16b call 10).
  practice;

  /// The note of [plan], of a [practice] order or a real one; null when it
  /// pays nothing back.
  static RefundNote? of(RefundPlan plan, {bool practice = false}) =>
      switch (plan.tenders) {
        [] => null,
        _ when practice => RefundNote.practice,
        [Tender.cash] => cash,
        [Tender.card] => card,
        [Tender.duitNow] => duitNow,
        [Tender.eWallet] => eWallet,
        final tenders when tenders.contains(Tender.cash) => mixedWithCash,
        _ => mixedWithoutCash,
      };
}

/// Whether an order's detail offers Refund (calls 8 and 9).
enum Refundability {
  /// The Refund button shows.
  allowed,

  /// No refund: not paid (voided, cancelled), refunded already, or nothing
  /// left to pay back. Reprint alone.
  none,

  /// Not of the till's mode: a real order in training, or a practice one
  /// of another session or outside training. The button is hidden (practice
  /// and real records never mix, B15r).
  training,

  /// The day is closed: "Open the business day to refund." in the button's
  /// place.
  dayClosed;

  /// Whether the Refund button shows.
  bool get canRefund => this == allowed;
}

/// Whether [order] can be refunded here now (calls 8 and 9): paid or part
/// refunded with something left to pay back, of the till's mode (its
/// [trainingSessionId], null outside training: T16b call 12), the day open.
Refundability refundabilityOf(
  OrderDocument order,
  BusinessDayState day, {
  required String? trainingSessionId,
}) {
  final paid =
      order.status == OrderStatus.completed ||
      order.status == OrderStatus.partiallyRefunded;
  if (!paid || !order.settledNet.isPositive) return Refundability.none;
  if (order.trainingSessionId != trainingSessionId) {
    return Refundability.training;
  }
  if (day is BusinessDayClosed) return Refundability.dayClosed;
  return Refundability.allowed;
}

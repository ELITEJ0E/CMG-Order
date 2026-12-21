import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';

/// A part of the stored split; with a split by amount, one payment held.
@immutable
final class SplitPartView {
  new({
    required this.number,
    required this.partId,
    required this.amount,
    required this.left,
    required List<Payment> payments,
  }) : payments = List.unmodifiable(payments);

  /// Its place, from 1: "Guest 2".
  final int number;

  /// Null by amount: the payment is the part.
  final String? partId;
  final Money amount;

  /// What it still owes; zero once paid.
  final Money left;

  /// Its payments that still hold money.
  final List<Payment> payments;

  bool get paid => left == Money.zero;
}

/// The stored split of an order with what its payments have paid: which
/// parts are paid and what each other one owes (slice T10 calls 2 and 7).
@immutable
final class SplitView {
  new _({
    required this.split,
    required List<SplitPartView> parts,
    required this.left,
  }) : parts = List.unmodifiable(parts);

  /// Null when [order] has no split.
  static SplitView? of(OrderDocument order) {
    final split = order.split;
    if (split == null) return null;
    final left = PaymentDraft.leftOf(order).max(Money.zero);
    final held = [
      for (final payment in order.payments)
        if (order.leftToRefund(payment).isPositive) payment,
    ];
    return SplitView._(
      split: split,
      left: left,
      parts: split.mode == SplitMode.amount
          ? [
              for (final (index, payment) in held.indexed)
                SplitPartView(
                  number: index + 1,
                  partId: null,
                  amount: order.leftToRefund(payment),
                  left: Money.zero,
                  payments: [payment],
                ),
            ]
          : [
              for (final (index, part) in split.parts.indexed)
                SplitPartView(
                  number: index + 1,
                  partId: part.id,
                  amount: part.amount,
                  // Never more than the order owes: a payment that named no
                  // part, or overpaid another, covers some of this one.
                  left: (part.amount - order.partPaid(part.id))
                      .min(left)
                      .max(Money.zero),
                  payments: [
                    for (final payment in held)
                      if (payment.partId == part.id) payment,
                  ],
                ),
            ],
    );
  }

  final OrderSplit split;
  final List<SplitPartView> parts;

  /// What is left to pay of the order, never below zero.
  final Money left;

  /// The parts still to pay; 0 by amount, whose parts are payments.
  int get unpaid => parts.where((part) => !part.paid).length;

  /// Whether what is left may be taken as one payment ("Pay rest as one"): an
  /// equal split some of which is paid, with two parts or more to pay.
  bool get canPayRest =>
      split.mode == SplitMode.equal &&
      unpaid > 1 &&
      parts.any((part) => part.payments.isNotEmpty);

  SplitPartView? part(String partId) =>
      parts.where((part) => part.partId == partId).firstOrNull;

  /// The part to pay now: [chosen] while it is unpaid, else the first
  /// unpaid one. Null once every part is paid, and by amount.
  SplitPartView? next([String? chosen]) {
    final unpaid = parts.where((part) => !part.paid);
    return unpaid.where((part) => part.partId == chosen).firstOrNull ??
        unpaid.firstOrNull;
  }
}

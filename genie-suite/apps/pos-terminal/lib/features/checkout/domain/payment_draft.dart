import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/cash_entry.dart';
import 'package:pos_terminal/features/checkout/domain/tender_options.dart';

/// A payment as the console has it, ready to send: what [toCommand] turns
/// into the `PaymentTaken` of what is left to pay (slice T6, call 5), or of
/// a part of a split bill (T10).
@immutable
sealed class PaymentDraft {
  const new();

  Tender get tender;

  /// The payment of [amount] of [order]'s bill, or of all that is left of
  /// it, with the figures the reducer checks: cash rounded to 5 sen when
  /// [cashRounding], other tenders exact with no cash received. An empty
  /// slip field is null. A split's payment has its own [receiptToken], and
  /// names the part it pays ([partId]) unless it pays none.
  PaymentTaken toCommand(
    OrderDocument order, {
    required String paymentId,
    required bool cashRounding,
    required String businessDate,
    Money? amount,
    String? partId,
    String? receiptToken,
  });

  /// What is left to pay of [order]: its bill less what its payments have
  /// settled.
  static Money leftOf(OrderDocument order) =>
      order.bill.total - order.settledNet;
}

/// Cash: the [received] notes.
final class CashDraft extends PaymentDraft {
  const new({required this.received});

  final Money received;

  @override
  Tender get tender => Tender.cash;

  @override
  PaymentTaken toCommand(
    OrderDocument order, {
    required String paymentId,
    required bool cashRounding,
    required String businessDate,
    Money? amount,
    String? partId,
    String? receiptToken,
  }) {
    final due = CashDue.of(
      amount ?? PaymentDraft.leftOf(order),
      cashRounding: cashRounding,
    );
    return PaymentTaken(
      orderId: order.id,
      paymentId: paymentId,
      tender: Tender.cash,
      amount: due.left,
      rounding: due.rounding,
      received: received,
      offline: false,
      reason: null,
      provider: null,
      providerName: null,
      approvalCode: null,
      traceNumber: null,
      reference: null,
      businessDate: businessDate,
      partId: partId,
      receiptToken: receiptToken,
    );
  }
}

/// A card, DuitNow QR or e-wallet payment taken on its own terminal or app
/// and recorded here from its slip (C6): the card type and the approval
/// and trace numbers for a card, the reference for DuitNow QR, the
/// provider and the reference for an e-wallet.
final class RecordedDraft extends PaymentDraft {
  const new({
    required this.tender,
    this.provider,
    this.approvalCode,
    this.traceNumber,
    this.reference,
  }) : assert(tender != Tender.cash, 'Cash is a CashDraft.');

  @override
  final Tender tender;

  /// The picked card type or e-wallet tile; null when none was.
  final TenderOption? provider;
  final String? approvalCode;
  final String? traceNumber;
  final String? reference;

  @override
  PaymentTaken toCommand(
    OrderDocument order, {
    required String paymentId,
    required bool cashRounding,
    required String businessDate,
    Money? amount,
    String? partId,
    String? receiptToken,
  }) => _slipPayment(
    order,
    paymentId: paymentId,
    businessDate: businessDate,
    tender: tender,
    amount: amount,
    partId: partId,
    receiptToken: receiptToken,
    offline: false,
    reason: null,
    provider: provider,
    approvalCode: approvalCode,
    traceNumber: traceNumber,
    reference: reference,
  );
}

/// What an offline payment was taken as: a card on the bank's own
/// terminal, or an e-wallet (DuitNow QR is never offline).
enum OfflineKind {
  card(Tender.card),
  eWallet(Tender.eWallet);

  new(this.tender);

  final Tender tender;
}

/// A card or e-wallet payment taken while the POS was offline (NET60),
/// with its [reason] (the reason's text) and its slip, if kept.
final class OfflineDraft extends PaymentDraft {
  const new({
    required this.kind,
    required this.reason,
    this.provider,
    this.approvalCode,
    this.traceNumber,
    this.reference,
  });

  final OfflineKind kind;
  final String reason;

  /// The picked card type or e-wallet tile; null when none was.
  final TenderOption? provider;
  final String? approvalCode;
  final String? traceNumber;
  final String? reference;

  @override
  Tender get tender => kind.tender;

  @override
  PaymentTaken toCommand(
    OrderDocument order, {
    required String paymentId,
    required bool cashRounding,
    required String businessDate,
    Money? amount,
    String? partId,
    String? receiptToken,
  }) => _slipPayment(
    order,
    paymentId: paymentId,
    businessDate: businessDate,
    tender: tender,
    amount: amount,
    partId: partId,
    receiptToken: receiptToken,
    offline: true,
    reason: reason,
    provider: provider,
    approvalCode: approvalCode,
    traceNumber: traceNumber,
    reference: reference,
  );
}

/// A payment of a slip: exact, no cash received, and only the tender's own
/// slip fields, each null when empty. The picked tile gives the provider
/// and its name as sold (B4b).
PaymentTaken _slipPayment(
  OrderDocument order, {
  required String paymentId,
  required String businessDate,
  required Tender tender,
  required Money? amount,
  required String? partId,
  required String? receiptToken,
  required bool offline,
  required String? reason,
  required TenderOption? provider,
  required String? approvalCode,
  required String? traceNumber,
  required String? reference,
}) {
  final card = tender == Tender.card;
  final picked = tender == Tender.duitNow ? null : provider;
  return PaymentTaken(
    orderId: order.id,
    paymentId: paymentId,
    tender: tender,
    amount: amount ?? PaymentDraft.leftOf(order),
    rounding: Money.zero,
    received: null,
    offline: offline,
    reason: offline ? _text(reason) : null,
    provider: picked?.code,
    providerName: picked?.label,
    approvalCode: card ? _text(approvalCode) : null,
    traceNumber: card ? _text(traceNumber) : null,
    reference: card ? null : _text(reference),
    businessDate: businessDate,
    partId: partId,
    receiptToken: receiptToken,
  );
}

String? _text(String? value) {
  final text = value?.trim() ?? '';
  return text.isEmpty ? null : text;
}

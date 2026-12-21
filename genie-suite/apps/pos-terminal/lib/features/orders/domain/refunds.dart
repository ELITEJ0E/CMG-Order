import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'refunds.g.dart';

/// What a whole refund of an order pays back (slice T8 call 7): built with
/// the `pos_rules` functions the order reducer checks a refund against, so
/// a refund made here raises no `refund_differs`, `refund_tenders_differ`
/// or `rounding_differs`.
@immutable
final class RefundPlan {
  new({
    required List<RefundedLine> lines,
    required this.bill,
    required List<RefundPart> parts,
  }) : lines = List.unmodifiable(lines),
       parts = List.unmodifiable(parts);

  /// The whole of what is left of [order] to refund: every line not voided
  /// with units left, each with those units; their share of the bill
  /// ([RefundCalculator.saleOf], at the outlet's charges now, as the
  /// reducer works it); that total back to the payments, cash first, each
  /// at most what it has left ([RefundCalculator.tenders]), each part by
  /// its payment's tender, a cash part rounded by the outlet's rule.
  factory whole(OrderDocument order, OutletSettings settings) {
    final lines = [
      for (final line in order.lines)
        if (line.status != LineStatus.voided &&
            line.quantity > order.refundedUnits(line.id))
          RefundedLine(line.id, line.quantity - order.refundedUnits(line.id)),
    ];
    final bill = RefundCalculator.saleOf(order, settings.charges, {
      for (final line in lines) line.lineId: line.quantity,
    });
    final amounts = RefundCalculator.tenders(bill.total, order.payments, {
      for (final payment in order.payments)
        payment.id: order.leftToRefund(payment),
    });
    final payments = {
      for (final payment in order.payments) payment.id: payment,
    };
    return RefundPlan(
      lines: lines,
      bill: bill,
      parts: [
        for (final MapEntry(key: paymentId, value: amount) in amounts.entries)
          RefundPart(
            paymentId: paymentId,
            tender: payments[paymentId]!.tender,
            amount: amount,
            rounding: _roundingOf(
              payments[paymentId]!.tender,
              amount,
              settings,
            ),
          ),
      ],
    );
  }

  final List<RefundedLine> lines;
  final BillTotals bill;

  /// The parts in the order they go back (cash first).
  final List<RefundPart> parts;

  /// What goes back: the parts' amounts and cash rounding (the Refund
  /// button's figure).
  Money get paidBack => Money.sum(parts.map((part) => part.paidBack));

  /// The tenders it goes back to, distinct, in [parts]' order.
  List<Tender> get tenders =>
      <Tender>{for (final part in parts) part.tender}.toList();

  /// Whether there is anything to refund.
  bool get isEmpty => lines.isEmpty || parts.isEmpty;

  /// The `OrderRefunded` command that refunds it from [orderId].
  OrderRefunded command({
    required String orderId,
    required String reason,
    required String businessDate,
  }) => OrderRefunded(
    orderId: orderId,
    refundId: newId(),
    lines: lines,
    bill: bill,
    parts: parts,
    reason: reason,
    businessDate: businessDate,
  );
}

/// Refunds at the till (slice T8 calls 7–11), as `DrawerActions` runs the
/// drawer's actions: each to the [OrderBook] (applied here at once, sent on
/// the next sync unless it is practice), with the signed-in staff member and
/// the manager's approval. A refusal by the local reducer throws its
/// `CommandRejected`.
@Riverpod(keepAlive: true)
class RefundActions extends _$RefundActions {
  @override
  void build() {}

  /// The whole refund [order] would make now, at the outlet's settings as
  /// this tablet has them; null before the first catalogue.
  Future<RefundPlan?> plan(OrderDocument order) async {
    final context = await ref.read(orderBookProvider)?.context();
    return context == null
        ? null
        : RefundPlan.whole(order, context.outletSettings);
  }

  /// Refunds the whole of what is left of [order], for [reason], approved
  /// by [approval]; answers the refunded order. An order this tablet does
  /// not hold goes into its store first as the server's [serverJson] (read
  /// a moment ago, call 10). In training that is refused: the server's order
  /// is a real one. The day must be open (call 9).
  Future<OrderDocument> refundWhole({
    required OrderDocument order,
    required Map<String, Object?>? serverJson,
    required ReasonChoice reason,
    required Approval approval,
  }) async {
    final (:book, :staffId, :businessDate, :context) = await _now();
    var held = await book.read(order.id);
    if (held == null) {
      if (book is! OutletOrders) {
        throw CommandRejected(RejectionCode.orderNotFound);
      }
      if (serverJson == null) {
        throw StateError('Order ${order.id} is neither held nor given.');
      }
      held = await book.hold(order.id, serverJson);
      if (held == null) throw StateError('Order ${order.id} did not store.');
    }

    final plan = RefundPlan.whole(held, context.outletSettings);
    final [refunded] = await book.submit(
      [
        plan.command(
          orderId: held.id,
          reason: reason.label,
          businessDate: businessDate,
        ),
      ],
      staffId: staffId,
      approval: CommandApproval(approval.approverId, Permission.refund),
    );
    return refunded;
  }

  /// Pays back all that payment [paymentId] of order [orderId] still holds,
  /// by its own tender, for [reason], approved by [approval]: a split's part
  /// at Checkout, which is then unpaid again (slice T10 call 12). Refused
  /// once the order is closed: its money goes back by [refundWhole]. Answers
  /// the order.
  Future<OrderDocument> refundPayment({
    required String orderId,
    required String paymentId,
    required ReasonChoice reason,
    required Approval approval,
  }) async {
    final (:book, :staffId, :businessDate, :context) = await _now();
    final order = await book.read(orderId);
    if (order == null) throw CommandRejected(RejectionCode.orderNotFound);
    if (order.status != OrderStatus.open) {
      throw CommandRejected(RejectionCode.orderNotOpen);
    }
    final payment =
        order.payment(paymentId) ??
        (throw CommandRejected(RejectionCode.paymentNotFound));
    final amount = order.leftToRefund(payment);
    // Another till paid it back already: nothing is left to send.
    if (!amount.isPositive) {
      throw CommandRejected(RejectionCode.refundExceedsPaid);
    }

    final [refunded] = await book.submit(
      [
        PaymentRefunded(
          orderId: order.id,
          refundId: newId(),
          part: RefundPart(
            paymentId: payment.id,
            tender: payment.tender,
            amount: amount,
            rounding: _roundingOf(
              payment.tender,
              amount,
              context.outletSettings,
            ),
          ),
          reason: reason.label,
          businessDate: businessDate,
        ),
      ],
      staffId: staffId,
      approval: CommandApproval(approval.approverId, Permission.refund),
    );
    return refunded;
  }

  /// The orders, who refunds, the open business day and the context, as a
  /// refund needs them; a [StateError] without one.
  Future<
    ({
      OrderBook book,
      String staffId,
      String businessDate,
      ReducerContext context,
    })
  >
  _now() async {
    final staff = ref.read(signedInStaffProvider);
    if (staff == null) throw StateError('No one is signed in.');
    final businessDate = switch (ref.read(businessDayProvider)) {
      BusinessDayOpen(:final date) ||
      PreviousDayOpen(:final date) => businessDateOf(date),
      BusinessDayClosed() => throw StateError('The business day is closed.'),
    };
    final book = ref.read(orderBookProvider);
    final context = await book?.context();
    if (book == null || context == null) throw StateError('No catalogue yet.');
    return (
      book: book,
      staffId: staff.id,
      businessDate: businessDate,
      context: context,
    );
  }
}

/// The 5-sen rounding of [amount] paid back by [tender]: cash's, where the
/// outlet rounds cash.
Money _roundingOf(Tender tender, Money amount, OutletSettings settings) =>
    tender.isCash && settings.cashRounding
    ? CashRounding.toFiveSen(amount).adjustment
    : Money.zero;

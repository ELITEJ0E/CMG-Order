import 'package:pos_rules/src/bill/bill.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/split/split.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';

/// The server's working of a refund (B8): its share of the bill, and how its
/// total goes back to the order's payments. A port of the backend's
/// `App\Domain\Refund\RefundCalculator`, held by the shared cases in
/// `resources/contracts/sync/cases/refunds.json`: the reducer checks a
/// refund against it, and the till builds its refunds with it.
abstract final class RefundCalculator {
  static const String _refunded = 'refunded';
  static const String _kept = 'kept';

  /// A refund's figures: the share of the bill of every unit refunded with
  /// it, less the share of the units refunded before it. A share is B2's
  /// split by item ([SplitCalculator.byItem]) into a check of the refunded
  /// units and one of the kept, each line weighted by its units, so a refund
  /// carries its lines' discounts and its share of the service charge and
  /// SST by largest remainder, as a split check would. With every unit
  /// refunded the share is the bill as the customer paid it ([sold]), and
  /// with none it is zero: so an order's refunds add up to its bill exactly,
  /// however it is refunded in parts.
  ///
  /// [bill] is the server's working of the order's lines and discounts;
  /// [quantities] each charged line's units, by line ID; [before] the units
  /// of each line refunded before this refund; [after] with this refund
  /// included.
  static BillTotals sale(
    Bill bill,
    BillTotals sold,
    Map<String, int> quantities,
    Map<String, int> before,
    Map<String, int> after,
  ) {
    final through = _share(bill, sold, quantities, after);
    final earlier = _share(bill, sold, quantities, before);

    return BillTotals(
      gross: through.gross - earlier.gross,
      discount: through.discount - earlier.discount,
      net: through.net - earlier.net,
      serviceCharge: through.serviceCharge - earlier.serviceCharge,
      tax: through.tax - earlier.tax,
      total: through.total - earlier.total,
    );
  }

  /// [sale] for a refund of [lines] (units by line ID) of [order], with the
  /// order's lines and discounts worked out at [charges] (the outlet's now,
  /// as the reducer does): what a till shows and sends as the refund's
  /// `bill`, so the reducer's check of it agrees. A line the order does not
  /// charge counts for nothing.
  static BillTotals saleOf(
    OrderDocument order,
    Charges charges,
    Map<String, int> lines,
  ) {
    final quantities = {
      for (final line in order.lines)
        if (line.status.isCharged) line.id: line.quantity,
    };
    final before = {
      for (final lineId in quantities.keys) lineId: order.refundedUnits(lineId),
    };
    final after = {
      for (final MapEntry(key: lineId, value: units) in before.entries)
        lineId: units + (lines[lineId] ?? 0),
    };
    return sale(order.billAt(charges), order.bill, quantities, before, after);
  }

  /// How a refund's [total] goes back: to the cash payments first, then to
  /// the others, each group in the order they were taken, each payment at
  /// most what it has not yet paid back ([left], by payment ID; a payment
  /// missing from it has its whole amount left). A whole refund so gives each
  /// payment back what it paid; a part refund goes back in cash where it
  /// can, at the till at once, with no card refund to settle. Payments given
  /// nothing are left out. Answers the amount for each payment, by payment
  /// ID, in the order paid back.
  static Map<String, Money> tenders(
    Money total,
    List<Payment> payments,
    Map<String, Money> left,
  ) {
    final cashFirst = [
      ...payments.where((payment) => payment.tender.isCash),
      ...payments.where((payment) => !payment.tender.isCash),
    ];

    final amounts = <String, Money>{};
    var owed = total;
    for (final payment in cashFirst) {
      if (!owed.isPositive) break;

      final amount = owed.min(left[payment.id] ?? payment.amount);
      if (amount.isPositive) {
        amounts[payment.id] = amount;
        owed -= amount;
      }
    }
    return amounts;
  }

  /// The `refunded` check's figures for the units [refunded].
  static BillTotals _share(
    Bill bill,
    BillTotals sold,
    Map<String, int> quantities,
    Map<String, int> refunded,
  ) {
    final units = quantities.values.fold(0, (sum, units) => sum + units);
    final refundedUnits = quantities.keys.fold(
      0,
      (sum, lineId) => sum + (refunded[lineId] ?? 0),
    );

    if (refundedUnits == 0) return BillTotals.zero;
    if (refundedUnits == units) return sold;

    final shares = <LineShare>[];
    for (final line in bill.lines) {
      final quantity = quantities[line.lineId] ?? 0;
      final back = refunded[line.lineId] ?? 0;

      if (back > 0) {
        shares.add(
          LineShare(lineId: line.lineId, checkId: _refunded, weight: back),
        );
      }
      if (quantity - back > 0) {
        shares.add(
          LineShare(
            lineId: line.lineId,
            checkId: _kept,
            weight: quantity - back,
          ),
        );
      }
    }

    final check = SplitCalculator.byItem(bill, const [
      _refunded,
      _kept,
    ], shares).first;
    return BillTotals(
      gross: check.gross,
      discount: check.discount,
      net: check.net,
      serviceCharge: check.serviceCharge,
      tax: check.tax,
      total: check.total,
    );
  }
}

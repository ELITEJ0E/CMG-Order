import 'package:meta/meta.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/order/discount.dart';
import 'package:pos_rules/src/order/line.dart';
import 'package:pos_rules/src/rule_violation.dart';

/// An outlet's charges, from its settings: never constants in the rules. The
/// service charge is for table service (dine-in at a table); the tax is SST,
/// charged on the lines it applies to plus the service charge.
@immutable
final class Charges {
  const new({
    required this.serviceChargeRate,
    required this.serviceChargeOnTakeaway,
    required this.taxRate,
    required this.taxOnTakeaway,
  });

  final Rate serviceChargeRate;
  final bool serviceChargeOnTakeaway;
  final Rate taxRate;
  final bool taxOnTakeaway;
}

/// A line's figures on the bill: its [gross] (unit price times quantity), its
/// share of the discounts and what is left ([net], before service charge and
/// tax), and whether the service charge and the tax apply to it. [discount]
/// and [net] are the CDP's `promotion_discount` and `net` for the line.
@immutable
final class BillLine {
  const new({
    required this.lineId,
    required this.gross,
    required this.discount,
    required this.net,
    required this.serviceCharged,
    required this.taxed,
  });

  final String lineId;
  final Money gross;
  final Money discount;
  final Money net;
  final bool serviceCharged;
  final bool taxed;
}

/// A discount as it came off a bill: its [amount] (zero when an item discount
/// found no line of its category) and, for an item discount, the line it came
/// off.
@immutable
final class AppliedDiscount {
  const new({required this.discountId, required this.amount, this.lineId});

  final String discountId;
  final Money amount;
  final String? lineId;
}

/// An order's bill, in ADR-041's order: gross, less discounts, gives net; the
/// service charge on the net it applies to; tax on the net it applies to plus
/// the service charge; the total. [gross], [discount] (the CDP's
/// `promotion_discount`), [serviceCharge], [tax] and [total] are the figures
/// `OrderCompleted` carries; what was collected is the total, or [cash] when
/// paid in cash.
@immutable
final class Bill {
  new({
    required List<BillLine> lines,
    required List<AppliedDiscount> discounts,
    required this.gross,
    required this.discount,
    required this.net,
    required this.serviceCharge,
    required this.tax,
    required this.total,
  }) : lines = List.unmodifiable(lines),
       discounts = List.unmodifiable(discounts);

  /// The charged lines, in the order's order (voided lines are not on the
  /// bill).
  final List<BillLine> lines;

  /// The order's discounts, in the order they were given.
  final List<AppliedDiscount> discounts;

  final Money gross;
  final Money discount;
  final Money net;
  final Money serviceCharge;
  final Money tax;
  final Money total;

  /// The total rounded to 5 sen, and the rounding line: only for a bill paid
  /// wholly in cash.
  RoundedCash get cash => CashRounding.toFiveSen(total);

  /// The bill line of [lineId], or null when it is not on the bill.
  BillLine? line(String lineId) {
    for (final line in lines) {
      if (line.lineId == lineId) return line;
    }
    return null;
  }
}

/// Works out an order's bill in ADR-041's order, in whole sen:
///
/// 1. gross = Σ unit price × quantity, over the lines not voided;
/// 2. item discounts, each off one unit of its line; then the one bill
///    discount, on what is left, shared over the lines in proportion to what
///    each has left (largest remainder), so every line has its discount and
///    its net;
/// 3. service charge = rate × the net of the lines it applies to (table
///    service, and not takeaway);
/// 4. tax = rate × (the net of the lines it applies to + the service charge);
/// 5. total = net + service charge + tax.
///
/// Each percentage is rounded half-up once, on the bill's figure, never per
/// line.
@immutable
final class BillCalculator {
  const new(this.charges);

  final Charges charges;

  /// The bill of an order of [orderType] with [lines] and [discounts].
  ///
  /// A [DiscountAppliedTwice] when a discount is given twice, a
  /// [TooManyBillDiscounts] for a second bill discount, a
  /// [DiscountNotEligible] when an item discount is pinned to a line of
  /// another category.
  Bill calculate(
    OrderType orderType,
    List<Line> lines, {
    List<Discount> discounts = const [],
  }) {
    _checkDiscountsAllowed(discounts);

    final charged = [
      for (final line in lines)
        if (line.status.isCharged) line,
    ];
    final lineDiscounts = List.filled(charged.length, Money.zero);
    final applied = <String, AppliedDiscount>{};

    // A line pinned to one of the order's discounts is taken by it; an
    // unpinned item discount takes a line of its category that no other item
    // discount has.
    final onOrder = {for (final discount in discounts) discount.id};
    final taken = <int>{
      for (var index = 0; index < charged.length; index++)
        if (onOrder.contains(charged[index].discountId)) index,
    };

    for (final discount in discounts) {
      if (discount.isBillLevel) continue;

      final index = _targetLine(discount, charged, taken);
      if (index == null) {
        applied[discount.id] = AppliedDiscount(
          discountId: discount.id,
          amount: Money.zero,
        );
        continue;
      }
      taken.add(index);

      final line = charged[index];
      final left = line.gross - lineDiscounts[index];
      final value = discount.valueOn(line.unitPrice).min(left);
      lineDiscounts[index] += value;
      applied[discount.id] = AppliedDiscount(
        discountId: discount.id,
        amount: value,
        lineId: line.id,
      );
    }

    for (final discount in discounts) {
      if (!discount.isBillLevel) continue;

      final left = [
        for (var index = 0; index < charged.length; index++)
          (charged[index].gross - lineDiscounts[index]).sen,
      ];
      final value = discount.valueOn(Money.sum(left.map(Money.sen)));
      if (charged.isNotEmpty) {
        final shares = value.allocate(left);
        for (var index = 0; index < shares.length; index++) {
          lineDiscounts[index] += shares[index];
        }
      }
      applied[discount.id] = AppliedDiscount(
        discountId: discount.id,
        amount: value,
      );
    }

    final billLines = <BillLine>[
      for (var index = 0; index < charged.length; index++)
        _billLine(orderType, charged[index], lineDiscounts[index]),
    ];

    Money netOf(bool Function(BillLine line) applies) => Money.sum([
      for (final line in billLines)
        if (applies(line)) line.net,
    ]);

    final serviceCharge = netOf((line) => line.serviceCharged)
        .applyRate(charges.serviceChargeRate);
    final tax = (netOf((line) => line.taxed) + serviceCharge).applyRate(
      charges.taxRate,
    );
    final net = netOf((_) => true);

    return Bill(
      lines: billLines,
      discounts: [for (final discount in discounts) applied[discount.id]!],
      gross: Money.sum(billLines.map((line) => line.gross)),
      discount: Money.sum(billLines.map((line) => line.discount)),
      net: net,
      serviceCharge: serviceCharge,
      tax: tax,
      total: net + serviceCharge + tax,
    );
  }

  BillLine _billLine(OrderType orderType, Line line, Money discount) {
    final takeaway = orderType.isTakeaway(line);
    return BillLine(
      lineId: line.id,
      gross: line.gross,
      discount: discount,
      net: line.gross - discount,
      serviceCharged:
          orderType.hasTableService &&
          (!takeaway || charges.serviceChargeOnTakeaway),
      taxed: !takeaway || charges.taxOnTakeaway,
    );
  }

  static void _checkDiscountsAllowed(List<Discount> discounts) {
    final seen = <String>{};
    final billLevel = <String>[];
    for (final discount in discounts) {
      if (!seen.add(discount.id)) throw DiscountAppliedTwice(discount.id);
      if (discount.isBillLevel) billLevel.add(discount.id);
    }
    if (billLevel.length > 1) throw TooManyBillDiscounts(billLevel);
  }

  /// The index of the line an item discount comes off: the line pinned to it,
  /// which must be of its category; otherwise the first line of its category
  /// not yet taken. Null when there is none: the discount takes nothing, and
  /// stays on the order for when a line of its category comes.
  static int? _targetLine(Discount discount, List<Line> lines, Set<int> taken) {
    for (var index = 0; index < lines.length; index++) {
      final line = lines[index];
      if (line.discountId == discount.id) {
        if (line.categoryId != discount.categoryId) {
          throw DiscountNotEligible(
            discountId: discount.id,
            discountCategoryId: discount.categoryId,
            lineId: line.id,
            lineCategoryId: line.categoryId,
          );
        }
        return index;
      }
    }

    for (var index = 0; index < lines.length; index++) {
      if (lines[index].categoryId == discount.categoryId &&
          !taken.contains(index)) {
        return index;
      }
    }
    return null;
  }
}

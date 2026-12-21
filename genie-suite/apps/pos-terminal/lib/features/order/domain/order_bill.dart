import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';

/// The bill an order's command carries: [BillCalculator] with the outlet's
/// charges over the order's [lines] and [discounts] after the change, as an
/// order of [type] (a dine-in bill carries the service charge on its dine-in
/// lines), each line's `discountId` pinning it to its item discount. Each
/// percentage is rounded once on the bill's figures, so it is the same
/// whether the reducer merges a new line into another or not. The reducer
/// works the same bill (`OrderReducer._billed`), so the two never differ.
BillTotals billAfter(
  Catalog catalog,
  OrderType type,
  List<OrderLine> lines,
  List<OrderDiscount> discounts,
) => BillTotals.of(
  BillCalculator(catalog.charges).calculate(
    type,
    [for (final line in lines) line.toLine()],
    discounts: [for (final discount in discounts) discount.toDiscount()],
  ),
);

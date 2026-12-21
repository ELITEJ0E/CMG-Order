import 'package:meta/meta.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/value_enum.dart';

/// Where a discount comes off.
enum DiscountLevel implements ValueEnum {
  /// Off the whole bill, shared over its lines; at most one per order.
  bill('bill'),

  /// Off one unit of one line: the line it is pinned to, or the first line of
  /// its category.
  item('item');

  new(this.value);

  @override
  final String value;
}

/// A discount the POS owns (its discount list): a percentage, with an optional
/// cap, or a flat amount, off the bill or off one item of a category. Member
/// vouchers, points, rewards, partner vouchers and the staff meal are not POS
/// discounts: they come with the CDP's contract.
///
/// Each constructor throws an [InvalidAmount] for a negative amount or cap.
@immutable
final class Discount {
  new _({
    required this.id,
    required this.level,
    this.rate,
    this.amount,
    this.cap,
    this.categoryId,
  }) {
    amount?.checkNotNegative('A discount amount');
    cap?.checkNotNegative('A discount cap');
  }

  /// A percentage off the bill, at most [cap] (Senior Citizen 10 %, at most
  /// RM 20).
  new billPercentage(String id, Rate rate, {Money? cap})
    : this._(id: id, level: DiscountLevel.bill, rate: rate, cap: cap);

  /// A flat amount off the bill (Service Recovery RM 5).
  new billAmount(String id, Money amount)
    : this._(id: id, level: DiscountLevel.bill, amount: amount);

  /// A percentage off one item of [categoryId], at most [cap] (Burger Tuesday
  /// 20 % off one burger).
  new itemPercentage(String id, String categoryId, Rate rate, {Money? cap})
    : this._(
        id: id,
        level: DiscountLevel.item,
        rate: rate,
        cap: cap,
        categoryId: categoryId,
      );

  /// A flat amount off one item of [categoryId] (Student Combo RM 5 off one
  /// combo).
  new itemAmount(String id, String categoryId, Money amount)
    : this._(
        id: id,
        level: DiscountLevel.item,
        amount: amount,
        categoryId: categoryId,
      );

  final String id;
  final DiscountLevel level;

  /// The percentage, for a percentage discount.
  final Rate? rate;

  /// The flat amount, for an amount discount.
  final Money? amount;

  /// The most a percentage discount takes, if capped.
  final Money? cap;

  /// The category of an item discount.
  final String? categoryId;

  bool get isBillLevel => level == DiscountLevel.bill;

  /// What this discount takes off [base] (the bill so far, or one unit's
  /// price): the rate, half-up to the sen and then capped, or the flat amount;
  /// never more than the base, so nothing is ever priced below zero.
  Money valueOn(Money base) {
    final rate = this.rate;
    final cap = this.cap;
    var value = rate != null ? base.applyRate(rate) : amount!;
    if (rate != null && cap != null) value = value.min(cap);
    return value.min(base).max(Money.zero);
  }
}

import 'package:meta/meta.dart';
import 'package:pos_rules/src/rule_violation.dart';

/// An amount of Malaysian ringgit in whole sen: every POS figure is one.
/// Integers only, so a bill adds up the same in the app and on the server.
/// Negative amounts exist (an adjustment, a refund); prices and discounts check
/// their own sign where they are made.
///
/// The backend's `App\Domain\Money\Money`. Its arithmetic refuses to overflow a
/// 64-bit integer with a [RangeError], where PHP would turn the result into a
/// float and fail with a `TypeError`: neither ever wraps around.
@immutable
final class Money implements Comparable<Money> {
  const new sen(this.sen);

  /// The sum of [amounts]; zero when there are none.
  factory sum(Iterable<Money> amounts) {
    var sen = 0;
    for (final amount in amounts) {
      sen = _add(sen, amount.sen);
    }
    return Money.sen(sen);
  }

  static const Money zero = Money.sen(0);

  /// The POS sells in one currency; the CDP's events name it.
  static const String currency = 'MYR';

  final int sen;

  Money operator +(Money other) => Money.sen(_add(sen, other.sen));

  Money operator -(Money other) => Money.sen(_add(sen, _negate(other.sen)));

  Money operator *(int factor) => Money.sen(_multiply(sen, factor));

  Money operator -() => Money.sen(_negate(sen));

  bool operator <(Money other) => sen < other.sen;

  bool operator <=(Money other) => sen <= other.sen;

  bool operator >(Money other) => sen > other.sen;

  bool operator >=(Money other) => sen >= other.sen;

  /// The rate's share of this amount, half-up to the sen (half a sen goes away
  /// from zero, so a refund of a charge rounds as the charge). Every
  /// percentage on a bill is one call, made once on the bill's figure.
  Money applyRate(Rate rate) =>
      Money.sen(_divideHalfUp(_multiply(sen, rate.basisPoints), Rate.whole));

  /// Splits this amount in proportion to [weights] by the largest remainder:
  /// each part gets its whole share, then the sen left over go one each to the
  /// largest remainders (the earlier weight on a tie). The parts add up to the
  /// amount, a zero weight gets zero, and no part is more than its exact share
  /// rounded up. A negative amount splits as the mirror of its magnitude.
  ///
  /// One part per weight, in the weights' order.
  List<Money> allocate(List<int> weights) {
    if (weights.isEmpty) throw const InvalidAllocation.noWeights();
    for (final weight in weights) {
      if (weight < 0) throw InvalidAllocation.negativeWeight(weight);
    }

    final total = weights.fold<int>(0, _add);
    if (sen == 0) return List.filled(weights.length, zero);
    if (total == 0) throw InvalidAllocation.allWeightsZero(sen);

    final sign = sen < 0 ? -1 : 1;
    final amount = _abs(sen);

    // Every operand here is zero or more, so Dart's `~/` and `remainder` give
    // what PHP's `intdiv` and `%` do (Dart's `%` would too, but only because
    // nothing is negative).
    final shares = <int>[];
    final remainders = <int>[];
    for (final weight in weights) {
      final product = _multiply(amount, weight);
      shares.add(product ~/ total);
      remainders.add(product.remainder(total));
    }

    // Largest remainder first, the earlier weight on a tie: a total order, so
    // the unstable sort gives one answer.
    final byRemainder = List.generate(weights.length, (index) => index)
      ..sort((a, b) {
        final byValue = remainders[b].compareTo(remainders[a]);
        return byValue != 0 ? byValue : a.compareTo(b);
      });

    final left = amount - shares.fold<int>(0, _add);
    for (final index in byRemainder.take(left)) {
      shares[index]++;
    }

    return [for (final share in shares) Money.sen(sign * share)];
  }

  /// The smaller amount; this one when they are equal.
  Money min(Money other) => sen <= other.sen ? this : other;

  /// The larger amount; this one when they are equal.
  Money max(Money other) => sen >= other.sen ? this : other;

  bool get isZero => sen == 0;

  bool get isPositive => sen > 0;

  bool get isNegative => sen < 0;

  /// An [InvalidAmount] when this amount is below zero; [what] names it in
  /// the message ("A unit price"). The backend's `assertNotNegative`.
  void checkNotNegative(String what) {
    if (sen < 0) throw InvalidAmount(what, sen);
  }

  @override
  int compareTo(Money other) => sen.compareTo(other.sen);

  @override
  bool operator ==(Object other) => other is Money && other.sen == sen;

  @override
  int get hashCode => sen.hashCode;

  @override
  String toString() => '$sen sen';

  /// Integer division rounded half away from zero, on the magnitude.
  static int _divideHalfUp(int numerator, int denominator) {
    final sign = numerator < 0 ? -1 : 1;
    final doubled = _add(_multiply(_abs(numerator), 2), denominator);
    return sign * (doubled ~/ (denominator * 2));
  }
}

/// A rate in basis points: 1000 is 10 %, 600 is 6 %. Integers, so no figure
/// ever passes through a floating-point number.
@immutable
final class Rate {
  const new _(this.basisPoints);

  /// A rate of 0 to [whole] basis points; an [InvalidRate] otherwise.
  factory basisPoints(int basisPoints) {
    if (basisPoints < 0 || basisPoints > whole) {
      throw InvalidRate(basisPoints);
    }
    return Rate._(basisPoints);
  }

  /// 100 %.
  static const int whole = 10000;

  static const Rate zero = Rate._(0);

  final int basisPoints;

  bool get isZero => basisPoints == 0;

  @override
  bool operator ==(Object other) =>
      other is Rate && other.basisPoints == basisPoints;

  @override
  int get hashCode => basisPoints.hashCode;

  @override
  String toString() => '$basisPoints bp';
}

/// A cash amount after 5-sen rounding: what the customer pays ([amount]), and
/// the rounding line ([adjustment], the amount less the exact total).
@immutable
final class RoundedCash {
  const new({required this.amount, required this.adjustment});

  final Money amount;
  final Money adjustment;

  @override
  bool operator ==(Object other) =>
      other is RoundedCash &&
      other.amount == amount &&
      other.adjustment == adjustment;

  @override
  int get hashCode => Object.hash(amount, adjustment);

  @override
  String toString() => 'RoundedCash($amount, adjustment $adjustment)';
}

/// Bank Negara Malaysia's rounding mechanism: a total paid in cash is rounded
/// to the nearest 5 sen (1–2 sen down, 3–4 up to 5, 6–7 down to 5, 8–9 up).
/// Only cash is rounded; card, QR and e-wallet pay the exact total. A split
/// bill rounds each part paid in cash on its own.
abstract final class CashRounding {
  /// [total] rounded to 5 sen for cash. A negative total (a cash refund)
  /// rounds as the mirror of the sale.
  static RoundedCash toFiveSen(Money total) {
    final sign = total.sen < 0 ? -1 : 1;
    final rounded = sign * _multiply(_add(_abs(total.sen), 2) ~/ 5, 5);
    return RoundedCash(
      amount: Money.sen(rounded),
      adjustment: Money.sen(_add(rounded, _negate(total.sen))),
    );
  }
}

// Checked 64-bit arithmetic. The Dart VM wraps around silently on overflow;
// PHP turns an overflowing int into a float, which `Money` then refuses. Both
// fail loudly, far beyond any bill: `applyRate` past about RM 9 trillion,
// `allocate` when an amount times a weight passes 9.2 × 10^18.

int _add(int a, int b) {
  final sum = a + b;
  // Overflow only when both have the same sign and the sum has the other.
  if ((a ^ sum) & (b ^ sum) < 0) throw _overflow();
  return sum;
}

int _multiply(int a, int b) {
  if (a == 0 || b == 0) return 0;
  if ((a == -1 && b == _minInt) || (b == -1 && a == _minInt)) {
    throw _overflow();
  }
  final product = a * b;
  if (product ~/ b != a) throw _overflow();
  return product;
}

int _negate(int a) {
  if (a == _minInt) throw _overflow();
  return -a;
}

int _abs(int a) => a < 0 ? _negate(a) : a;

const int _minInt = -0x7FFFFFFFFFFFFFFF - 1;

RangeError _overflow() =>
    RangeError('An amount in sen overflowed a 64-bit integer.');

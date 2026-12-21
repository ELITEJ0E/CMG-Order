import 'dart:math';

import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

/// The backend's `MoneyTest`, plus the overflow checks only Dart needs.
void main() {
  test('adds, subtracts, multiplies and compares in whole sen', () {
    const price = Money.sen(2580);

    expect((price + const Money.sen(350)).sen, 2930);
    expect((price - const Money.sen(3000)).sen, -420);
    expect((price * 2).sen, 5160);
    expect((-price).sen, -2580);
    expect(Money.sum(const [Money.sen(1), Money.sen(2), Money.sen(3)]).sen, 6);
    expect(Money.sum(const []).isZero, isTrue);
    expect(price > const Money.sen(2579), isTrue);
    expect(price < const Money.sen(2580), isFalse);
    expect(price == const Money.sen(2580), isTrue);
    expect(price.compareTo(const Money.sen(9999)), -1);
    expect(price.min(const Money.sen(100)).sen, 100);
    expect(price.max(const Money.sen(100)).sen, 2580);
    expect(const Money.sen(-1).isNegative, isTrue);
    expect(const Money.sen(1).isPositive, isTrue);
    expect(Money.currency, 'MYR');
  });

  group('applies a rate half-up to the sen, half a sen away from zero', () {
    for (final (name, sen, basisPoints, expected) in const [
      ('10% of RM 130.00', 13000, 1000, 1300),
      ('6% of RM 143.00', 14300, 600, 858),
      ('6% of RM 134.75 is 808.5 sen: up', 13475, 600, 809),
      ('6% of RM 134.74 is 808.44 sen: down', 13474, 600, 808),
      ('15% of RM 164.10 is 2461.5 sen: up', 16410, 1500, 2462),
      ('a negative half sen goes away from zero', -13475, 600, -809),
      ('0% is nothing', 13000, 0, 0),
      ('100% is all', 13000, 10000, 13000),
      ('1 basis point of 1 sen', 1, 1, 0),
      ('1 basis point of RM 50.00', 5000, 1, 1),
    ]) {
      test(name, () {
        expect(
          Money.sen(sen).applyRate(Rate.basisPoints(basisPoints)).sen,
          expected,
        );
      });
    }
  });

  test('takes rates of 0 to 10000 basis points only', () {
    expect(() => Rate.basisPoints(-1), throwsA(isA<InvalidRate>()));
    expect(() => Rate.basisPoints(10001), throwsA(isA<InvalidRate>()));
    expect(Rate.basisPoints(0), Rate.zero);
    expect(Rate.basisPoints(10000).basisPoints, Rate.whole);
  });

  group('allocates by the largest remainder, ties to the earlier weight', () {
    for (final (name, sen, weights, expected) in const [
      ('evenly', 300, [1, 1, 1], [100, 100, 100]),
      (
        'a sen left over goes to the first of equal remainders',
        100,
        [1, 1, 1],
        [34, 33, 33],
      ),
      ('the largest remainder wins', 100, [1, 2], [33, 67]),
      ('a zero weight gets nothing', 101, [0, 1, 1], [0, 51, 50]),
      ('one weight takes it all', 12345, [7], [12345]),
      (
        'a negative amount mirrors a positive one',
        -100,
        [1, 1, 1],
        [-34, -33, -33],
      ),
      ('zero over zero weights is zeros', 0, [0, 0], [0, 0]),
      (
        "Senior 10% over e01's lines",
        1012,
        [3510, 3940, 1180, 1490],
        [351, 394, 118, 149],
      ),
    ]) {
      test(name, () {
        expect([
          for (final part in Money.sen(sen).allocate(weights)) part.sen,
        ], expected);
      });
    }
  });

  test('refuses weights it cannot allocate over', () {
    for (final weights in const [
      <int>[],
      [1, -1],
      [0, 0],
    ]) {
      expect(
        () => const Money.sen(100).allocate(weights),
        throwsA(isA<InvalidAllocation>()),
        reason: '$weights',
      );
    }
  });

  test('never loses or makes a sen, never goes negative, and never gives a '
      'part more than its share rounded up', () {
    final random = Random(20261210);

    for (var run = 0; run < 2000; run++) {
      final sen = random.nextInt(1000001);
      final weights = List.generate(
        1 + random.nextInt(12),
        (_) => random.nextInt(4) == 0 ? 0 : 1 + random.nextInt(50000),
      );
      if (weights.every((weight) => weight == 0)) weights[0] = 1;

      final parts = [
        for (final part in Money.sen(sen).allocate(weights)) part.sen,
      ];
      final total = weights.reduce((a, b) => a + b);

      expect(parts.reduce((a, b) => a + b), sen);
      for (var index = 0; index < parts.length; index++) {
        final exact = sen * weights[index];
        final floor = exact ~/ total;
        final ceil = floor + (exact.remainder(total) == 0 ? 0 : 1);
        expect(parts[index], inInclusiveRange(floor, ceil));
        if (weights[index] == 0) expect(parts[index], 0);
      }
    }
  });

  test('refuses a negative price, discount or cap where it is made', () {
    expect(
      () => const Money.sen(-1).checkNotNegative('A unit price'),
      throwsA(isA<InvalidAmount>()),
    );
    expect(() => Money.zero.checkNotNegative('A unit price'), returnsNormally);
  });

  group('refuses to overflow a 64-bit integer, as PHP refuses', () {
    const max = Money.sen(0x7FFFFFFFFFFFFFFF);
    const min = Money.sen(-0x7FFFFFFFFFFFFFFF - 1);

    test('adding, subtracting, multiplying, negating', () {
      expect(() => max + const Money.sen(1), throwsRangeError);
      expect(() => min - const Money.sen(1), throwsRangeError);
      expect(() => max * 2, throwsRangeError);
      expect(() => min * -1, throwsRangeError);
      expect(() => -min, throwsRangeError);
      expect(() => Money.sum(const [max, Money.sen(1)]), throwsRangeError);
      expect((max - max).sen, 0);
      expect((-max).sen, -0x7FFFFFFFFFFFFFFF);
    });

    test('applying a rate or allocating', () {
      expect(() => max.applyRate(Rate.basisPoints(600)), throwsRangeError);
      expect(() => max.allocate(const [2, 1]), throwsRangeError);
      expect(
        () => const Money.sen(1).allocate(const [0x7FFFFFFFFFFFFFFF, 1]),
        throwsRangeError,
      );
    });

    test('rounding cash', () {
      expect(() => CashRounding.toFiveSen(max), throwsRangeError);
      expect(() => CashRounding.toFiveSen(min), throwsRangeError);
    });
  });
}

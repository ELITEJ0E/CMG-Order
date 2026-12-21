import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';

void main() {
  group('formatRinggit', () {
    test('writes whole sen as the prototype rm() does', () {
      expect(formatRinggit(Money.zero), 'RM 0.00');
      expect(formatRinggit(const Money.sen(5)), 'RM 0.05');
      expect(formatRinggit(const Money.sen(2680)), 'RM 26.80');
      expect(formatRinggit(const Money.sen(10727)), 'RM 107.27');
    });

    test('groups thousands, as en-MY does', () {
      expect(formatRinggit(const Money.sen(123450)), 'RM 1,234.50');
      expect(formatRinggit(const Money.sen(100000000)), 'RM 1,000,000.00');
      expect(formatRinggit(const Money.sen(99999)), 'RM 999.99');
    });

    test('puts the sign before the figures', () {
      expect(formatRinggit(const Money.sen(-2)), 'RM -0.02');
      expect(formatAmount(const Money.sen(-123450)), '-1,234.50');
    });

    test('formatAmount leaves the currency out', () {
      expect(formatAmount(const Money.sen(3510)), '35.10');
    });
  });

  test('formatSigned always has its sign', () {
    expect(formatSigned(const Money.sen(1)), '+0.01');
    expect(formatSigned(const Money.sen(-2)), '\u22120.02');
  });

  group('formatPercent', () {
    test('drops trailing zeros', () {
      expect(formatPercent(Rate.basisPoints(600)), '6%');
      expect(formatPercent(Rate.basisPoints(1000)), '10%');
      expect(formatPercent(Rate.basisPoints(650)), '6.5%');
      expect(formatPercent(Rate.basisPoints(625)), '6.25%');
      expect(formatPercent(Rate.basisPoints(5)), '0.05%');
      expect(formatPercent(Rate.basisPoints(0)), '0%');
    });
  });
}

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/cash_entry.dart';

void main() {
  Money rm(num ringgit) => Money.sen((ringgit * 100).round());
  CashEntry typed(List<String> keys) =>
      keys.fold(const CashEntry.empty(), (entry, key) => entry.key(key));

  group('the keypad types whole ringgit', () {
    test('"1", "2", "0" is RM 120.00', () {
      expect(typed(['1', '2', '0']).received, rm(120));
    });

    test('00 adds two zeros, never as the first key; nor does 0', () {
      expect(typed(['00']).isEmpty, isTrue);
      expect(typed(['0']).isEmpty, isTrue);
      expect(typed(['5', '00']).received, rm(500));
    });

    test('at most 7 digits', () {
      expect(
        typed(['9', '9', '9', '9', '9', '9', '9', '9']).received,
        rm(9999999),
      );
      expect(typed(['9', '9', '9', '9', '9', '9', '00']).received, rm(999999));
    });

    test('⌫ drops the last digit, and the last one empties', () {
      expect(typed(['1', '2']).backspace().received, rm(1));
      expect(typed(['1']).backspace().isEmpty, isTrue);
      expect(const CashEntry.empty().backspace().isEmpty, isTrue);
    });

    test('a key after a chip starts a new amount; ⌫ after one clears', () {
      final chipped = const CashEntry.empty().chip(const Money.sen(9655));
      expect(chipped.received, const Money.sen(9655));
      expect(chipped.fromChip, isTrue);
      expect(chipped.key('5').received, rm(5));
      expect(chipped.key('00').isEmpty, isTrue);
      expect(chipped.backspace().isEmpty, isTrue);
    });
  });

  group('the chips', () {
    List<Money> amounts(Money due) => [
      for (final chip in smartCashChips(due)) chip.amount,
    ];

    test('RM 96.55: Exact, RM 97, RM 100, RM 150 (e01)', () {
      final chips = smartCashChips(const Money.sen(9655));
      expect(chips.first.exact, isTrue);
      expect(amounts(const Money.sen(9655)), [
        const Money.sen(9655),
        rm(97),
        rm(100),
        rm(150),
      ]);
    });

    test('RM 107.25: Exact, RM 108, RM 110, RM 120 (e20)', () {
      expect(amounts(const Money.sen(10725)), [
        const Money.sen(10725),
        rm(108),
        rm(110),
        rm(120),
      ]);
    });

    test('a round RM 50.00: Exact, then RM 60 (up to 20), 100, 150', () {
      // The prototype's smartCashChips: ceil(50 / 20) * 20 is 60.
      expect(amounts(rm(50)), [rm(50), rm(60), rm(100), rm(150)]);
    });

    test('above RM 200: Exact and the round-ups only', () {
      expect(amounts(const Money.sen(23410)), [
        const Money.sen(23410),
        rm(235),
        rm(240),
        rm(250),
      ]);
    });
  });

  group('the due', () {
    test('rounded to 5 sen when the outlet rounds cash', () {
      final due = CashDue.of(const Money.sen(10727), cashRounding: true);
      expect(due.rounding, const Money.sen(-2));
      expect(due.due, const Money.sen(10725));
      expect(
        CashDue.of(const Money.sen(3986), cashRounding: true).rounding,
        const Money.sen(-1),
      );
      expect(
        CashDue.of(const Money.sen(10728), cashRounding: true).rounding,
        const Money.sen(2),
      );
    });

    test('exact when it does not', () {
      final due = CashDue.of(const Money.sen(10727), cashRounding: false);
      expect(due.rounding, Money.zero);
      expect(due.due, const Money.sen(10727));
    });

    test('change and short', () {
      final due = CashDue.of(const Money.sen(10727), cashRounding: true);
      expect(due.change(rm(120)), const Money.sen(1275));
      expect(due.shortBy(rm(120)), Money.zero);
      expect(due.change(rm(50)), Money.zero);
      expect(due.shortBy(rm(50)), const Money.sen(5725));
      expect(due.change(const Money.sen(10725)), Money.zero);
    });
  });
}

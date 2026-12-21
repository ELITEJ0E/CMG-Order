import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/cash_setup/domain/money_entry.dart';

MoneyEntry _typed(List<String> keys) =>
    keys.fold(const MoneyEntry.empty(), (entry, key) => entry.key(key));

void main() {
  test('fills from the sen side: 1 2 8 4 6 0 reads RM 1,284.60', () {
    expect(
      _typed(['1', '2', '8', '4', '6', '0']).amount,
      const Money.sen(128460),
    );
    expect(_typed(['7']).amount, const Money.sen(7));
  });

  test('00 adds two zeros: 5 then 00 reads RM 5.00', () {
    expect(_typed(['5', '00']).amount, const Money.sen(500));
  });

  test('is empty, with no amount, until a key is typed', () {
    expect(const MoneyEntry.empty().amount, isNull);
    expect(const MoneyEntry.empty().isEmpty, isTrue);
  });

  test('0 or 00 on an empty entry enters RM 0.00 (an empty drawer counted), '
      'which is not empty', () {
    for (final keys in [
      ['0'],
      ['00'],
      ['00', '0'],
      ['0', '00', '0'],
    ]) {
      final zero = _typed(keys);
      expect(zero.isEmpty, isFalse, reason: '$keys');
      expect(zero.amount, Money.zero, reason: '$keys');
      expect(zero, _typed(['0']), reason: 'one entered zero, $keys');
    }
  });

  test('a leading zero is never kept: the next digit replaces it', () {
    expect(_typed(['0', '3']).amount, const Money.sen(3));
    expect(_typed(['00', '1', '2']).amount, const Money.sen(12));
    final full = _typed(['0', '9', '9', '9', '9', '9', '9', '9', '9']);
    expect(full.amount, const Money.sen(99999999), reason: 'the 0 is no digit');
  });

  test('⌫ on an entered zero empties it', () {
    expect(_typed(['0']).backspace().isEmpty, isTrue);
    expect(_typed(['0']).backspace().amount, isNull);
  });

  test('takes at most 8 digits (RM 999,999.99): a longer entry is not '
      'taken', () {
    final full = _typed(['9', '9', '9', '9', '9', '9', '9', '9']);
    expect(full.amount, const Money.sen(99999999));
    expect(full.key('1'), full);
    final seven = _typed(['1', '2', '3', '4', '5', '6', '7']);
    expect(seven.key('00'), seven, reason: '00 would make 9 digits');
    expect(seven.key('8').amount, const Money.sen(12345678));
  });

  test('⌫ drops the last digit, and does nothing when empty', () {
    expect(_typed(['1', '2', '3']).backspace().amount, const Money.sen(12));
    expect(_typed(['5']).backspace().isEmpty, isTrue);
    expect(const MoneyEntry.empty().backspace(), const MoneyEntry.empty());
    expect(
      _typed(['1', '00']).backspace().backspace().amount,
      const Money.sen(1),
    );
  });

  test('of an amount is that amount typed: the next key goes after it', () {
    final of = MoneyEntry.of(const Money.sen(10727));
    expect(of, _typed(['1', '0', '7', '2', '7']));
    expect(of.backspace().amount, const Money.sen(1072));
    expect(MoneyEntry.of(Money.zero), _typed(['0']));
  });

  test('a key that is not a money key is an error', () {
    expect(() => const MoneyEntry.empty().key('.'), throwsArgumentError);
  });
}

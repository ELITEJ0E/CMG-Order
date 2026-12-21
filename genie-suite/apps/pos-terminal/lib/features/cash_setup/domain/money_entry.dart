import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';

/// An amount typed on a money keypad, filled from the sen side (the
/// prototype's layer 66, "one rule, sen first"): 1 2 8 4 6 0 reads
/// RM 1,284.60; 5 then 00 reads RM 5.00.
///
/// At most [maxDigits] digits (RM 999,999.99): a key that would make it
/// longer is not taken. A leading zero is never kept, but 0 or 00 typed on
/// an empty entry enters RM 0.00 (the coordinator's call: counting an empty
/// drawer is a real count). That is not empty: [isEmpty] is false and
/// [amount] is zero; the next digit replaces the zero (0 then 5 reads
/// RM 0.05).
@immutable
final class MoneyEntry {
  const new empty() : _digits = '';

  /// [amount], never negative, as if typed.
  factory of(Money amount) {
    assert(!amount.isNegative, 'Not a typed amount: $amount');
    return MoneyEntry._('${amount.sen}');
  }

  const new _(this._digits);

  /// The longest entry, in digits.
  static const maxDigits = 8;

  /// The keys [key] takes.
  static const keys = {'0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '00'};

  final String _digits;

  bool get isEmpty => _digits.isEmpty;

  /// The amount, or null while nothing is typed (RM 0.00 once 0 or 00 is).
  Money? get amount => isEmpty ? null : Money.sen(int.parse(_digits));

  /// The entry with [key] ("0"–"9", "00") typed after it.
  MoneyEntry key(String key) {
    if (!keys.contains(key)) {
      throw ArgumentError.value(key, 'key', 'is not a money key');
    }
    final digits = '$_digits$key'.replaceFirst(RegExp('^0+'), '');
    // Only zeros typed: an entered RM 0.00, kept as one 0.
    final next = digits.isEmpty ? '0' : digits;
    if (next.length > maxDigits) return this;
    return MoneyEntry._(next);
  }

  /// The entry with its last digit dropped.
  MoneyEntry backspace() =>
      isEmpty ? this : MoneyEntry._(_digits.substring(0, _digits.length - 1));

  @override
  bool operator ==(Object other) =>
      other is MoneyEntry && other._digits == _digits;

  @override
  int get hashCode => _digits.hashCode;

  @override
  String toString() => 'MoneyEntry($_digits)';
}

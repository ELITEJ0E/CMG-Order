import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';

/// What a cash payment collects: what is [left] to pay, and cash's 5-sen
/// [rounding] on it when the outlet rounds cash (`cash_rounding`).
@immutable
class CashDue {
  const new({required this.left, required this.rounding});

  factory of(Money left, {required bool cashRounding}) => CashDue(
    left: left,
    rounding: cashRounding
        ? CashRounding.toFiveSen(left).adjustment
        : Money.zero,
  );

  final Money left;
  final Money rounding;

  /// What the customer hands over at least: the amount and its rounding.
  Money get due => left + rounding;

  /// The change from [received], or zero when short.
  Money change(Money received) => received >= due ? received - due : Money.zero;

  /// How much [received] is short of the due, or zero.
  Money shortBy(Money received) => received < due ? due - received : Money.zero;

  @override
  bool operator ==(Object other) =>
      other is CashDue && other.left == left && other.rounding == rounding;

  @override
  int get hashCode => Object.hash(left, rounding);
}

/// The cash received as typed on the keypad, in whole ringgit ("1", "2",
/// "0" is RM 120.00), or as a quick chip set it. Immutable: each key gives a
/// new entry.
@immutable
class CashEntry {
  const new empty() : _digits = '', _chip = null;

  const new _(this._digits, this._chip);

  /// At most this many digits: RM 9,999,999.
  static const int maxDigits = 7;

  final String _digits;
  final Money? _chip;

  /// The cash received, or null while nothing is entered.
  Money? get received =>
      _chip ?? (_digits.isEmpty ? null : Money.sen(int.parse(_digits) * 100));

  bool get isEmpty => received == null;

  /// Whether a chip set the amount (a key then starts a new one).
  bool get fromChip => _chip != null;

  /// A digit key ("0"–"9") or "00". Zeros never come first (no amount
  /// starts with one); a key that would pass [maxDigits] is ignored; a key
  /// after a chip starts a new amount.
  CashEntry key(String key) {
    assert(RegExp(r'^([0-9]|00)$').hasMatch(key), 'Not a cash key: $key');
    final digits = fromChip ? '' : _digits;
    if (digits.isEmpty && key.startsWith('0')) {
      return fromChip ? const CashEntry.empty() : this;
    }
    final typed = digits + key;
    if (typed.length > maxDigits) return this;
    return CashEntry._(typed, null);
  }

  /// ⌫: drops the last digit; after a chip, clears.
  CashEntry backspace() {
    if (fromChip || _digits.length <= 1) return const CashEntry.empty();
    return CashEntry._(_digits.substring(0, _digits.length - 1), null);
  }

  /// A chip's amount.
  CashEntry chip(Money amount) => CashEntry._('', amount);

  @override
  bool operator ==(Object other) =>
      other is CashEntry && other._digits == _digits && other._chip == _chip;

  @override
  int get hashCode => Object.hash(_digits, _chip);

  @override
  String toString() => 'CashEntry(${received?.sen})';
}

/// A quick cash chip: its amount; `exact` for the due itself.
typedef CashChip = ({Money amount, bool exact});

/// The quick chips for [due] (the prototype's `smartCashChips`): "Exact",
/// then up to three whole-ringgit amounts above the due, from the due
/// rounded up to 1, 5, 10, 20 and 50 ringgit and the notes' 50, 100, 150
/// and 200, in order.
List<CashChip> smartCashChips(Money due) {
  int upTo(int ringgit) {
    final step = ringgit * 100;
    return (due.sen + step - 1) ~/ step * step;
  }

  final candidates = <int>{
    upTo(1),
    upTo(5),
    upTo(10),
    upTo(20),
    upTo(50),
    5000,
    10000,
    15000,
    20000,
  }.where((sen) => sen > due.sen).toList()..sort();
  return [
    (amount: due, exact: true),
    for (final sen in candidates.take(3))
      (amount: Money.sen(sen), exact: false),
  ];
}

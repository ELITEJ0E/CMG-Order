/// A Malaysian mobile number as the cashier types it: its local digits, with
/// no +60 and no leading 0 ("123456789" for 012-345 6789).
///
/// Personal data: never in a log, a `toString` or a route.
abstract final class MyPhone {
  /// The most the keypad takes. Any number may be typed this long, so that
  /// one with a digit too many is refused ([isMobile]): stopping at nine would
  /// drop its last digit and leave another customer's number.
  static const maxDigits = 10;

  /// "11" and "15" numbers have ten digits, the others nine.
  static final RegExp _tenDigits = RegExp('^1[15]');
  static final RegExp _mobile = RegExp(r'^1(?:[15]\d{8}|[02-46-9]\d{7})$');

  /// [digits] with [key] typed after them: the 0 of "012" is dropped, and an
  /// eleventh digit.
  static String press(String digits, String key) {
    if (digits.isEmpty && key == '0') return digits;
    if (digits.length >= maxDigits) return digits;
    return '$digits$key';
  }

  static String backspace(String digits) =>
      digits.isEmpty ? digits : digits.substring(0, digits.length - 1);

  static bool isComplete(String digits) =>
      digits.length >= (_tenDigits.hasMatch(digits) ? 10 : 9);

  /// Whether [digits] are a mobile number. The CDP drops a number it cannot
  /// read and the order ends with no member, and makes a second customer of
  /// one with a digit too many, so the till refuses both first.
  static bool isMobile(String digits) => _mobile.hasMatch(digits);

  /// "12 345 6789"; four in the middle for ten digits and for an 11- or
  /// 15-number, "11 2345 6789". A part-typed number is grouped as far as it
  /// goes.
  static String format(String digits) {
    final middle = digits.length >= maxDigits || _tenDigits.hasMatch(digits)
        ? 4
        : 3;
    final groups = <String>[];
    var start = 0;
    for (final size in [2, middle, 4]) {
      if (start >= digits.length) break;
      final end = start + size;
      groups.add(
        digits.substring(start, end > digits.length ? digits.length : end),
      );
      start = end;
    }
    return groups.join(' ');
  }

  /// E.164, as the terminal API and `MemberCaptured` take it.
  static String e164(String digits) => '+60$digits';
}

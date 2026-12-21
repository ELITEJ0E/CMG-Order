import 'package:pos_rules/src/value_enum.dart';

/// Why a PIN was refused; each value is the code `InvalidPin` carries.
enum PinError implements ValueEnum {
  /// Not exactly 6 digits 0–9.
  notSixDigits('pin_not_six_digits', 'A PIN is exactly 6 digits.'),

  /// Every digit the same, as 000000 or 777777.
  allSameDigit('pin_all_same_digit', 'A PIN cannot be one digit six times.'),

  /// A straight run up or down, as 123456, 012345 or 654321.
  sequential(
    'pin_sequential',
    'A PIN cannot be a straight run of digits, up or down.',
  );

  new(this.value, this.message);

  @override
  final String value;

  /// The backend's English message, for logs (the app words each code).
  final String message;
}

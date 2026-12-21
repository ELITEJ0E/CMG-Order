import 'package:flutter/foundation.dart';

/// A pairing code from the Back Office: 8 characters of
/// [PairingCode.alphabet], which leaves out 0, 1, I, L and O so a code read
/// aloud or off a screen is not mistyped.
@immutable
final class PairingCode {
  const new _(this.value);

  /// Reads what staff typed: case and the spaces or dashes a code is shown
  /// with are ignored. Null when it is not a code.
  static PairingCode? tryParse(String input) {
    final value = normalize(input);
    if (value.length != length) return null;
    if (!value.split('').every(alphabet.contains)) return null;
    return PairingCode._(value);
  }

  /// [input] in upper case, without spaces or dashes.
  static String normalize(String input) =>
      input.toUpperCase().replaceAll(RegExp(r'[\s-]'), '');

  /// The backend's `PairingCode::ALPHABET`.
  static const alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
  static const length = 8;

  final String value;

  @override
  bool operator ==(Object other) =>
      other is PairingCode && other.value == value;

  @override
  int get hashCode => value.hashCode;

  @override
  String toString() => 'PairingCode($value)';
}

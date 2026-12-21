import 'dart:math';

/// A new e-receipt token: 32 lowercase hex characters, 128 bits from the
/// platform's secure random source (B6: the device makes it, and it must
/// not be guessable, as `GET /r/{token}` serves the receipt to whoever has
/// it).
String newReceiptToken([Random? random]) {
  final source = random ?? Random.secure();
  final buffer = StringBuffer();
  for (var i = 0; i < 16; i++) {
    buffer.write(source.nextInt(256).toRadixString(16).padLeft(2, '0'));
  }
  return buffer.toString();
}

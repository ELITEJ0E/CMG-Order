import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/receipt_token.dart';

void main() {
  test('32 lowercase hex characters, as OrderCompleted reads them', () {
    for (var i = 0; i < 50; i++) {
      expect(newReceiptToken(), matches(OrderCompleted.token));
    }
  });

  test('distinct each time', () {
    final tokens = {for (var i = 0; i < 1000; i++) newReceiptToken()};
    expect(tokens, hasLength(1000));
  });
}

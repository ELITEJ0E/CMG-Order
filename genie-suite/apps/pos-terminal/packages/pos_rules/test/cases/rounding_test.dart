import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import '../support/rule_cases.dart';

void main() {
  testCases('rounding', (rule) {
    final total = Money.sen(rule.input['total']! as int);

    expect(cashJson(CashRounding.toFiveSen(total)), rule.expected);
  });
}

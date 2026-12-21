import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import '../support/rule_cases.dart';

void main() {
  testCases('pins', (rule) {
    final pin = rule.input['pin']! as String;
    final hash = rule.input['hash'] as String?;

    if (hash != null) {
      expect(PinHash.check(pin, hash), rule.expectedJson['matches']);
      return;
    }

    if (rule.error == null) expect(rule.expectedJson['valid'], isTrue);
    expect(violationOf(() => Pin.parse(pin)), rule.error);
    expect(Pin.validate(pin)?.value, rule.error);
  });
}

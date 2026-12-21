import 'package:test/test.dart';

import '../support/rule_cases.dart';

void main() {
  testCases('merge', (rule) {
    final into = lineOf(rule.input['into']! as Json);
    final other = lineOf(rule.input['other']! as Json);

    if (rule.error != null) {
      expect(into.canMergeWith(other), isFalse);
      expect(violationOf(() => into.mergeWith(other)), rule.error);
      return;
    }

    final merged = into.mergeWith(other);

    expect(into.canMergeWith(other), isTrue);
    expect(other.canMergeWith(into), isTrue);
    expect(merged.quantity, rule.expectedJson['quantity']);
    expect(merged.id, into.id);
  });
}

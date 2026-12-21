import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import '../support/rule_cases.dart';

void main() {
  testCases('modifiers', (rule) {
    final input = rule.input;

    Json price() {
      final selection = ModifierSelection(
        selectionOf(input['selection']! as List<Object?>),
      );
      final groups = groupsOf(input['groups']! as List<Object?>);
      final violations = selection.validate(groups);

      int? unitPrice;
      try {
        unitPrice = selection
            .unitPrice(Money.sen(input['item_price']! as int), groups)
            .sen;
      } on InvalidModifierSelection catch (invalid) {
        // Pricing refuses exactly what validation reports.
        expect(invalid.violations, violations);
      }

      return {
        'violations': [
          for (final violation in violations)
            {
              'code': violation.code.value,
              'group': violation.groupId,
              'option': violation.optionId,
            },
        ],
        'unit_price': unitPrice,
      };
    }

    if (rule.error != null) {
      expect(violationOf(price), rule.error);
      return;
    }

    expect(price(), rule.expected);
  });
}

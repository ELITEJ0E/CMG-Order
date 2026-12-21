import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import '../support/rule_cases.dart';

void main() {
  testCases('permissions', (rule) {
    final role = Role.values.byValue(rule.input['role']! as String);
    final permission = Permission.values.byValue(
      rule.input['permission']! as String,
    );
    final allowed = rule.expectedJson['allowed'];

    expect(role.can(permission), allowed);
    expect(role.permissions.contains(permission), allowed);
  });

  test('has a case for every role and every permission', () {
    final pairs = [
      for (final rule in readCases('permissions'))
        '${rule.input['role']}:${rule.input['permission']}',
    ];

    for (final role in Role.values) {
      for (final permission in Permission.values) {
        expect(pairs, contains('${role.value}:${permission.value}'));
      }
    }
    expect(pairs, hasLength(Role.values.length * Permission.values.length));
  });

  test('makes the managers the approvers', () {
    expect(Role.values.where((role) => role.isManager), [
      Role.assistantManager,
      Role.outletManager,
    ]);
  });
}

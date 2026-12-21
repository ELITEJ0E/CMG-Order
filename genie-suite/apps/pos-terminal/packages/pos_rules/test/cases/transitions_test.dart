import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import '../support/rule_cases.dart';

/// The states of each machine the shared cases name.
const Map<String, List<ValueEnum>> machines = {
  'order': OrderStatus.values,
  'line': LineStatus.values,
  'table': TableStatus.values,
  'business_day': BusinessDayStatus.values,
  'card_payment': CardPaymentStatus.values,
};

/// [from] → [to] on one machine. Dart can't call `canTransitionTo` on a
/// `Transitions` of an unknown machine, so each machine is named here.
(bool, String? Function()) move(String machine, String from, String to) {
  (bool, String? Function()) on<T extends Transitions<T>>(List<T> states) {
    final source = states.byValue(from);
    final target = states.byValue(to);
    return (
      source.canTransitionTo(target),
      () => source.transitionTo(target).value,
    );
  }

  return switch (machine) {
    'order' => on(OrderStatus.values),
    'line' => on(LineStatus.values),
    'table' => on(TableStatus.values),
    'business_day' => on(BusinessDayStatus.values),
    'card_payment' => on(CardPaymentStatus.values),
    _ => throw FormatException('Unknown machine: $machine'),
  };
}

void main() {
  testCases('transitions', (rule) {
    final (allowed, transition) = move(
      rule.input['machine']! as String,
      rule.input['from']! as String,
      rule.input['to']! as String,
    );

    if (rule.error != null) {
      expect(allowed, isFalse);
      expect(violationOf(transition), rule.error);
      return;
    }

    expect(allowed, isTrue);
    expect(transition(), rule.expectedJson['status']);
  });

  test('has a case for every pair of states of every machine', () {
    final pairs = {
      for (final rule in readCases('transitions'))
        [rule.input['machine'], rule.input['from'], rule.input['to']].join(':'),
    };

    for (final MapEntry(key: name, value: states) in machines.entries) {
      for (final from in states) {
        for (final to in states) {
          expect(pairs, contains('$name:${from.value}:${to.value}'));
        }
      }
    }
  });
}

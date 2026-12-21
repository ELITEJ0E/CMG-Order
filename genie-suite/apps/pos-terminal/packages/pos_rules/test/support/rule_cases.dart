import 'dart:convert';
import 'dart:io';

import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

/// The backend's shared rule cases, read in place (never copied: a copy
/// drifts). `dart test` runs from the package's folder, so the path is
/// relative to it. `POS_CONTRACTS` names another `contracts` folder (a
/// checkout of a given commit, say), as for the sync cases.
final Directory rulesDirectory = Directory(
  '${Platform.environment['POS_CONTRACTS'] ?? _inPlace}/rules',
);

const String _inPlace = '../../../pos/resources/contracts';

typedef Json = Map<String, Object?>;

/// One worked case: an [input], and either what it gives ([expected]) or the
/// code of the rule it breaks ([error]).
final class RuleCase {
  const new(this.name, this.input, this.expected, this.error);

  final String name;
  final Json input;
  final Object? expected;
  final String? error;

  Json get expectedJson => expected! as Json;
}

/// The cases of `rules/<file>.json`, checked to be well formed as the
/// backend's `RuleFixturesTest` checks them: a description, unique names, an
/// input, and an expected result or an error but not both.
List<RuleCase> readCases(String file) {
  final path = '${rulesDirectory.path}/$file.json';
  final fixture = jsonDecode(File(path).readAsStringSync()) as Json;
  final description = fixture['description'];
  if (description is! String || description.isEmpty) {
    throw FormatException('$path has no description.');
  }

  final cases = <RuleCase>[];
  final names = <String>{};
  for (final raw in (fixture['cases']! as List<Object?>).cast<Json>()) {
    final name = raw['name'];
    final input = raw['input'];
    if (name is! String || input is! Json) {
      throw FormatException('$path has a case with no name or input: $raw');
    }
    if (!names.add(name)) throw FormatException('$path names "$name" twice.');
    if (raw.containsKey('expected') == raw.containsKey('error')) {
      throw FormatException('$path: "$name" needs one of expected or error.');
    }
    cases.add(RuleCase(name, input, raw['expected'], raw['error'] as String?));
  }
  return cases;
}

/// One `test` per case of [file], each named after its case.
void testCases(String file, void Function(RuleCase rule) body) {
  group('$file.json', () {
    for (final rule in readCases(file)) {
      test(rule.name, () => body(rule));
    }
  });
}

/// The code of the rule [rule] breaks, or null when it breaks none.
String? violationOf(void Function() rule) {
  try {
    rule();
  } on RuleViolation catch (violation) {
    return violation.code;
  }
  return null;
}

/// The cash figures as the cases write them.
Json cashJson(RoundedCash cash) => {
  'amount': cash.amount.sen,
  'adjustment': cash.adjustment.sen,
};

Line lineOf(Json line) => Line(
  id: line['id']! as String,
  itemId: line['item']! as String,
  categoryId: line['category']! as String,
  unitPrice: Money.sen(line['unit_price']! as int),
  quantity: line['qty']! as int,
  options: selectionOf((line['options'] as List<Object?>?) ?? const []),
  note: (line['note'] as String?) ?? '',
  takeaway: (line['takeaway'] as bool?) ?? false,
  discountId: line['discount'] as String?,
  status: LineStatus.values.byValue((line['status'] as String?) ?? 'unsent'),
);

List<SelectedOption> selectionOf(List<Object?> options) => [
  for (final option in options.cast<Json>())
    SelectedOption(
      groupId: option['group']! as String,
      optionId: option['option']! as String,
      quantity: (option['qty'] as int?) ?? 1,
    ),
];

List<ModifierGroup> groupsOf(List<Object?> groups) => [
  for (final group in groups.cast<Json>())
    ModifierGroup(
      id: group['id']! as String,
      min: group['min']! as int,
      max: group['max']! as int,
      isRequired: group['required']! as bool,
      options: [
        for (final option in (group['options']! as List<Object?>).cast<Json>())
          ModifierOption(
            id: option['id']! as String,
            price: Money.sen(option['price']! as int),
            takesQuantity: option['takes_quantity']! as bool,
          ),
      ],
    ),
];

Discount discountOf(Json discount) {
  final id = discount['id']! as String;
  final cap = discount['cap'] as int?;
  final percent = discount['percent_bp'] as int?;
  final amount = discount['amount'] as int?;
  final category = discount['category'] as String?;

  return switch ((discount['level'], percent)) {
    ('bill', final int bp) => Discount.billPercentage(
      id,
      Rate.basisPoints(bp),
      cap: cap == null ? null : Money.sen(cap),
    ),
    ('bill', null) => Discount.billAmount(id, Money.sen(amount!)),
    ('item', final int bp) => Discount.itemPercentage(
      id,
      category!,
      Rate.basisPoints(bp),
      cap: cap == null ? null : Money.sen(cap),
    ),
    ('item', null) => Discount.itemAmount(id, category!, Money.sen(amount!)),
    _ => throw FormatException('Unknown discount: $discount'),
  };
}

Charges chargesOf(Json charges) => Charges(
  serviceChargeRate: Rate.basisPoints(charges['service_charge_bp']! as int),
  serviceChargeOnTakeaway: charges['service_charge_on_takeaway']! as bool,
  taxRate: Rate.basisPoints(charges['tax_bp']! as int),
  taxOnTakeaway: charges['tax_on_takeaway']! as bool,
);

/// The bill of a case's order: its order_type, charges, lines and discounts.
Bill billOf(Json input) => BillCalculator(chargesOf(input['charges']! as Json))
    .calculate(
      OrderType.values.byValue(input['order_type']! as String),
      [
        for (final line in (input['lines']! as List<Object?>).cast<Json>())
          lineOf(line),
      ],
      discounts: [
        for (final discount
            in (input['discounts']! as List<Object?>).cast<Json>())
          discountOf(discount),
      ],
    );

import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import '../support/rule_cases.dart';

void main() {
  List<LineShare> sharesOf(Json input) => [
    for (final share in (input['shares']! as List<Object?>).cast<Json>())
      LineShare(
        lineId: share['line']! as String,
        checkId: share['check']! as String,
        weight: (share['weight'] as int?) ?? 1,
      ),
  ];

  List<String> checkIdsOf(Json input) =>
      (input['checks']! as List<Object?>).cast<String>();

  testCases('split', (rule) {
    final input = rule.input;

    Json split() => switch (input['mode']) {
      'equally' => {
        'parts': [
          for (final part in SplitCalculator.equally(
            Money.sen(input['total']! as int),
            input['parts']! as int,
          ))
            part.sen,
        ],
      },
      'amount' => {
        'parts': [
          for (final part in SplitCalculator.byAmount(
            Money.sen(input['total']! as int),
            [
              for (final amount in (input['amounts']! as List<Object?>))
                Money.sen(amount! as int),
            ],
          ))
            part.sen,
        ],
      },
      'item' => {
        'checks': [
          for (final check in SplitCalculator.byItem(
            billOf(input),
            checkIdsOf(input),
            sharesOf(input),
          ))
            {
              'id': check.id,
              'gross': check.gross.sen,
              'discount': check.discount.sen,
              'net': check.net.sen,
              'service_charge': check.serviceCharge.sen,
              'tax': check.tax.sen,
              'total': check.total.sen,
              'cash': cashJson(check.cash),
            },
        ],
      },
      final mode => throw FormatException('Unknown split mode: $mode'),
    };

    if (rule.error != null) {
      expect(violationOf(split), rule.error);
      return;
    }

    expect(split(), rule.expected);

    // A split by item adds up to the bill, figure by figure and line by line.
    if (input['mode'] == 'item') {
      final bill = billOf(input);
      final checks = SplitCalculator.byItem(
        bill,
        checkIdsOf(input),
        sharesOf(input),
      );

      Money sum(Money Function(Check check) figure) =>
          Money.sum(checks.map(figure));
      expect(sum((check) => check.gross), bill.gross);
      expect(sum((check) => check.discount), bill.discount);
      expect(sum((check) => check.serviceCharge), bill.serviceCharge);
      expect(sum((check) => check.tax), bill.tax);
      expect(sum((check) => check.total), bill.total);

      for (final line in bill.lines) {
        final shares = [
          for (final check in checks)
            ...check.lines.where((share) => share.lineId == line.lineId),
        ];
        expect(Money.sum(shares.map((share) => share.net)), line.net);
        expect(Money.sum(shares.map((share) => share.discount)), line.discount);
      }
    }
  });
}

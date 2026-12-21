import 'package:test/test.dart';

import '../support/rule_cases.dart';

void main() {
  testCases('bill', (rule) {
    if (rule.error != null) {
      expect(violationOf(() => billOf(rule.input)), rule.error);
      return;
    }

    final bill = billOf(rule.input);

    expect({
      'gross': bill.gross.sen,
      'discount': bill.discount.sen,
      'net': bill.net.sen,
      'service_charge': bill.serviceCharge.sen,
      'tax': bill.tax.sen,
      'total': bill.total.sen,
      'cash': cashJson(bill.cash),
      'discounts': [
        for (final discount in bill.discounts)
          {
            'id': discount.discountId,
            'amount': discount.amount.sen,
            'line': discount.lineId,
          },
      ],
      'lines': [
        for (final line in bill.lines)
          {
            'id': line.lineId,
            'gross': line.gross.sen,
            'discount': line.discount.sen,
            'net': line.net.sen,
            'service_charged': line.serviceCharged,
            'taxed': line.taxed,
          },
      ],
    }, rule.expected);
  });
}

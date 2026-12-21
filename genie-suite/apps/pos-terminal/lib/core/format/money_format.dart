import 'package:pos_rules/pos_rules.dart';

/// Money and rates as the POS shows them, in whole sen and basis points
/// with integer arithmetic only (no `double` touches an amount).

/// [money] as the prototype's `rm()` writes it: "RM 26.80", "RM 1,234.50"
/// (thousands grouped, as `en-MY` does), "RM -0.02".
String formatRinggit(Money money) => 'RM ${formatAmount(money)}';

/// [money] in whole ringgit when it has no sen, as the cash chips show it:
/// "RM 100", "RM 1,200"; with sen as [formatRinggit] writes it.
String formatWholeRinggit(Money money) {
  final amount = formatAmount(money);
  final whole = amount.endsWith('.00')
      ? amount.substring(0, amount.length - 3)
      : amount;
  return 'RM $whole';
}

/// [money] without the currency, as the ticket's line totals and option
/// prices show it: "35.10", "1,234.50", "-0.02".
String formatAmount(Money money) {
  final sen = money.sen;
  final whole = sen.abs() ~/ 100;
  final cents = (sen.abs() % 100).toString().padLeft(2, '0');
  return '${sen < 0 ? '-' : ''}${_grouped(whole)}.$cents';
}

/// A count as the screens show it, such as points: "2,480", "−20".
String formatCount(int count) =>
    '${count < 0 ? '−' : ''}${_grouped(count.abs())}';

String _grouped(int whole) {
  final digits = whole.toString();
  final grouped = StringBuffer();
  for (var i = 0; i < digits.length; i++) {
    if (i > 0 && (digits.length - i) % 3 == 0) grouped.write(',');
    grouped.write(digits[i]);
  }
  return '$grouped';
}

/// [money] with its sign, as the cash roundings show it: "+0.01", "−0.02".
String formatSigned(Money money) {
  final amount = formatAmount(money).replaceFirst('-', '');
  return money < Money.zero ? '−$amount' : '+$amount';
}

/// [rate] as a percentage with no trailing zeros: 600 bp is "6%", 650 bp
/// "6.5%", 625 bp "6.25%".
String formatPercent(Rate rate) {
  final bp = rate.basisPoints;
  final whole = bp ~/ 100;
  final hundredths = bp % 100;
  if (hundredths == 0) return '$whole%';
  final fraction = hundredths.toString().padLeft(2, '0');
  return '$whole.${fraction.endsWith('0') ? fraction[0] : fraction}%';
}

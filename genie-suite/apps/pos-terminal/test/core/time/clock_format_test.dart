import 'dart:ui';

import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:pos_terminal/core/time/clock_format.dart';

void main() {
  setUpAll(initializeDateFormatting);

  final afternoon = DateTime(2026, 12, 10, 14, 31);

  test('English is the prototype\'s lower-case "2:31 pm"', () {
    expect(formatClockTime(afternoon, const Locale('en')), '2:31 pm');
    expect(
      formatClockTime(DateTime(2026, 12, 10, 9, 5), const Locale('en')),
      '9:05 am',
    );
  });

  test('Malay and Chinese use their own short time', () {
    expect(formatClockTime(afternoon, const Locale('ms')), contains('2:31'));
    expect(formatClockTime(afternoon, const Locale('zh')), contains('14:31'));
  });

  test('a business day with its year: "Mon 30 Nov 2026"', () {
    final day = DateTime(2026, 11, 30);
    expect(formatShortDate(day, const Locale('en')), 'Mon 30 Nov 2026');
    expect(formatShortDate(day, const Locale('ms')), contains('2026'));
    expect(formatShortDate(day, const Locale('zh')), contains('2026'));
  });
}

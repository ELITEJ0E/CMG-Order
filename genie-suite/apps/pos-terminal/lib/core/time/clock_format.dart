import 'dart:ui';

import 'package:intl/intl.dart';

/// A time of day as the POS shows it: "2:31 pm" in English (the prototype's
/// lower-case am/pm), the locale's own short time otherwise ("2:31 PTG",
/// "下午2:31").
///
/// Needs the locale's date symbols, which the app's localizations load.
String formatClockTime(DateTime time, Locale locale) {
  final tag = locale.toLanguageTag();
  if (locale.languageCode == 'en') {
    return DateFormat('h:mm a', tag).format(time).toLowerCase();
  }
  return DateFormat.jm(tag).format(time);
}

/// A business day as the POS names it in a sentence: "Sun 29 Nov" in
/// English (the prototype's), the locale's short date otherwise.
String formatShortDay(DateTime date, Locale locale) {
  final tag = locale.toLanguageTag();
  if (locale.languageCode == 'en') {
    return DateFormat('EEE d MMM', tag).format(date);
  }
  return DateFormat.MMMEd(tag).format(date);
}

/// A business day with its year: "Mon 30 Nov 2026" in English (End of day,
/// the Day closed card, the summary report), the locale's short date with
/// the year otherwise.
String formatShortDate(DateTime date, Locale locale) {
  final tag = locale.toLanguageTag();
  if (locale.languageCode == 'en') {
    return DateFormat('EEE d MMM y', tag).format(date);
  }
  return DateFormat.yMMMEd(tag).format(date);
}

/// The lock screen's date: "Monday, 30 November 2026" in English, the
/// locale's full date otherwise.
String formatLongDate(DateTime date, Locale locale) {
  final tag = locale.toLanguageTag();
  if (locale.languageCode == 'en') {
    return DateFormat('EEEE, d MMMM y', tag).format(date);
  }
  return DateFormat.yMMMMEEEEd(tag).format(date);
}

/// A weekday's name: "Sunday".
String formatWeekday(DateTime date, Locale locale) =>
    DateFormat.EEEE(locale.toLanguageTag()).format(date);

/// A daypart's hours, from [starts] to [ends] in minutes of the day: "7–11
/// am", "11 am–2 pm", "7:30–11 am" in English (the prototype's), the
/// locale's 24-hour times otherwise ("07:00–11:00").
String formatHours(int starts, int ends, Locale locale) {
  if (locale.languageCode != 'en') {
    String hm(int minutes) =>
        '${(minutes ~/ 60 % 24).toString().padLeft(2, '0')}:'
        '${(minutes % 60).toString().padLeft(2, '0')}';
    return '${hm(starts)}–${hm(ends)}';
  }
  String half(int minutes) => minutes ~/ 60 % 24 < 12 ? 'am' : 'pm';
  String time(int minutes) {
    final hour = minutes ~/ 60 % 12 == 0 ? 12 : minutes ~/ 60 % 12;
    final minute = minutes % 60;
    return minute == 0 ? '$hour' : '$hour:${minute.toString().padLeft(2, '0')}';
  }

  return half(starts) == half(ends)
      ? '${time(starts)}–${time(ends)} ${half(ends)}'
      : '${time(starts)} ${half(starts)}–${time(ends)} ${half(ends)}';
}

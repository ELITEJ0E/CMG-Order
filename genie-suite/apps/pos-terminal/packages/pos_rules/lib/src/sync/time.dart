/// Times as the sync contracts write them (the backend's
/// `App\Domain\Sync\Time`): a document's times, and the `occurred_at` a device
/// sends, are UTC with milliseconds (`2026-12-10T06:31:05.120Z`); a command's
/// `occurred_at` is read as RFC 3339 with its offset.
///
/// Dart's `toIso8601String` writes microseconds when there are any, and
/// `DateTime.parse` takes far more than RFC 3339: neither is the contract.
abstract final class Time {
  /// RFC 3339 with an offset (`Z` or ±hh:mm) and up to microseconds: the
  /// envelope's `timestamp` (definitions.schema.json).
  static final RegExp _rfc3339 = RegExp(
    r'^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.(\d{1,6}))?'
    r'(?:Z|([+-])(\d{2}):(\d{2}))$',
  );

  /// [time] in UTC with milliseconds and `Z`: a fraction of a millisecond is
  /// dropped, as PHP's `v` format drops it.
  static String format(DateTime time) {
    final utc = time.toUtc();
    final year = utc.year < 0 ? '-${_pad(-utc.year, 4)}' : _pad(utc.year, 4);
    return '$year-${_pad(utc.month, 2)}-${_pad(utc.day, 2)}'
        'T${_pad(utc.hour, 2)}:${_pad(utc.minute, 2)}:${_pad(utc.second, 2)}'
        '.${_pad(utc.millisecond, 3)}Z';
  }

  /// [format], or null for null.
  static String? formatNullable(DateTime? time) =>
      time == null ? null : format(time);

  /// [time] in UTC, without its fraction of a millisecond: what a time is once
  /// it has been written and read back. The engine stamps `occurred_at` with
  /// it, so the device applies a command at the very time the server reads.
  static DateTime toMillis(DateTime time) {
    final utc = time.toUtc();
    return utc.subtract(Duration(microseconds: utc.microsecond));
  }

  /// An RFC 3339 time with its offset, as a [DateTime] in UTC; a
  /// [FormatException] for anything else, a date or time that does not exist
  /// included (`2026-02-30`, `24:00:00`).
  static DateTime parse(String value) =>
      tryParse(value) ??
      (throw FormatException(
        'Not an RFC 3339 time with an offset, as '
        '2026-12-10T14:31:05.120+08:00',
        value,
      ));

  /// [parse], or null.
  ///
  /// The same answer as the backend's `PayloadReader::timestamp`: its pattern,
  /// and a wall-clock time that exists (PHP rolls 30 February over to March,
  /// which it then refuses). The offset is taken as hours and minutes as
  /// written, up to ±99:99, as PHP takes it.
  static DateTime? tryParse(String value) {
    final match = _rfc3339.firstMatch(value);
    if (match == null) return null;

    int part(int group) => int.parse(match.group(group)!);
    final year = part(1);
    final month = part(2);
    final day = part(3);
    final hour = part(4);
    final minute = part(5);
    final second = part(6);
    if (!isDate(year, month, day) || hour > 23 || minute > 59 || second > 59) {
      return null;
    }

    final fraction = match.group(7);
    final microseconds = fraction == null
        ? 0
        : int.parse(fraction.padRight(6, '0'));
    final sign = match.group(8);
    final offset = sign == null
        ? Duration.zero
        : Duration(hours: part(9), minutes: part(10)) * (sign == '-' ? -1 : 1);

    return DateTime.utc(
      year,
      month,
      day,
      hour,
      minute,
      second,
      0,
      microseconds,
    ).subtract(offset);
  }

  /// Whether [year]-[month]-[day] is a day of the proleptic Gregorian
  /// calendar, as PHP's dates are.
  static bool isDate(int year, int month, int day) =>
      month >= 1 && month <= 12 && day >= 1 && day <= _daysIn(year, month);

  static int _daysIn(int year, int month) => switch (month) {
    2 => _isLeap(year) ? 29 : 28,
    4 || 6 || 9 || 11 => 30,
    _ => 31,
  };

  static bool _isLeap(int year) =>
      year.remainder(4) == 0 &&
      (year.remainder(100) != 0 || year.remainder(400) == 0);

  static String _pad(int value, int width) =>
      value.toString().padLeft(width, '0');
}

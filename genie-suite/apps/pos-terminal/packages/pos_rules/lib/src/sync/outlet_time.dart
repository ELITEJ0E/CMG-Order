import 'package:timezone/data/latest_all.dart' as tz_data;
import 'package:timezone/timezone.dart' as tz;

/// The outlet's wall clock, from its IANA time zone (`Asia/Kuala_Lumpur`):
/// what day it is there, for a discount offered on some days only
/// (`discount_not_offered`, and the checkout's Locked rows). The time zone
/// database is the `timezone` package's (pure Dart), loaded once on first
/// use: its `latest_all` data, as only that one has the zones that are links
/// (`Asia/Kuala_Lumpur` is a link to `Asia/Singapore`, `UTC` to `Etc/UTC`).
abstract final class OutletTime {
  static bool _loaded = false;

  /// The ISO day of the week (1 Monday to 7 Sunday) at [time] in
  /// [timezone], as PHP's `format('N')` in the outlet's zone. A zone the
  /// database does not know is an [ArgumentError].
  static int weekday(DateTime time, String timezone) =>
      local(time, timezone).weekday;

  /// [time] on the outlet's wall clock.
  static DateTime local(DateTime time, String timezone) {
    if (!_loaded) {
      tz_data.initializeTimeZones();
      _loaded = true;
    }
    final tz.Location location;
    try {
      location = tz.getLocation(timezone);
    } on tz.LocationNotFoundException {
      throw ArgumentError.value(timezone, 'timezone', 'is not a known zone');
    }
    return tz.TZDateTime.from(time.toUtc(), location);
  }
}

import 'package:pos_rules/pos_rules.dart';

/// [time] on the outlet's clock (its IANA [zone], `PairedDevice`'s
/// `outletTimezone`); the tablet's own when the zone is null or unknown.
DateTime outletClock(DateTime time, String? zone) {
  if (zone == null) return time.toLocal();
  try {
    return OutletTime.local(time, zone);
    // OutletTime's answer to a zone it does not know.
    // ignore: avoid_catching_errors
  } on ArgumentError {
    return time.toLocal();
  }
}

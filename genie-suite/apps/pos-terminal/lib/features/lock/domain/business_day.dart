import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/data/sync_state_store.dart';
import 'package:pos_terminal/features/sync/domain/sync_outbox.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'business_day.g.dart';

/// The outlet's business day as the lock screen and the shell see it.
@immutable
sealed class BusinessDayState {
  const new();
}

/// A day is open, today's (or a later one): staff sign in and sell.
final class BusinessDayOpen extends BusinessDayState {
  const new(this.date);

  final DateTime date;

  @override
  bool operator ==(Object other) =>
      other is BusinessDayOpen && other.date == date;

  @override
  int get hashCode => date.hashCode;
}

/// An earlier day is still open (a02): only a manager closing it lets staff
/// sign in.
final class PreviousDayOpen extends BusinessDayState {
  const new(this.date);

  final DateTime date;

  @override
  bool operator ==(Object other) =>
      other is PreviousDayOpen && other.date == date;

  @override
  int get hashCode => date.hashCode;
}

/// No day is open (a07, and a08 once signed in): a manager opens [next].
/// [closed] is the last day closed, null before the outlet's first.
final class BusinessDayClosed extends BusinessDayState {
  const new({required this.next, this.closed});

  final DateTime? closed;
  final DateTime next;

  @override
  bool operator ==(Object other) =>
      other is BusinessDayClosed &&
      other.closed == closed &&
      other.next == next;

  @override
  int get hashCode => Object.hash(closed, next);
}

/// The business day as this tablet knows it, against today's date on the
/// tablet's clock.
///
/// Once the first pull is done (the feed's cursor is stored), or once the
/// device has opened a day itself, it comes from the business days in the
/// local store: the server's as the feed sent them, with this device's
/// unsent `BusinessDayOpened` folded on. Before that, from what the server
/// last said of the device (`business_day` on pairing and `GET /device`).
@Riverpod(keepAlive: true)
class BusinessDay extends _$BusinessDay {
  @override
  BusinessDayState build() {
    final device = ref.watch(deviceSessionProvider).value;
    // The wall clock ticks each minute, so the day turns over at midnight.
    final now = ref.watch(wallClockProvider).value ?? ref.read(clockProvider)();
    final today = DateTime(now.year, now.month, now.day);
    if (device == null) return BusinessDayClosed(next: today);

    final days = ref.watch(storedBusinessDaysProvider).value ?? const [];
    final pulled = ref.watch(
      syncStateRowProvider.select((row) => row.value?.cursor != null),
    );
    if (pulled || days.isNotEmpty) return fromRecords(days, today);

    return fromDevice(
      date: device.businessDate,
      status: device.businessDayStatus,
      today: today,
    );
  }

  /// The state the outlet's [days] give on [today]: its latest open day
  /// (an earlier one than today is still to be closed), else the day after
  /// its latest, or today.
  static BusinessDayState fromRecords(
    List<BusinessDayDocument> days,
    DateTime today,
  ) {
    BusinessDayDocument? latestOpen;
    BusinessDayDocument? latest;
    for (final day in days) {
      if (latest == null ||
          day.businessDate.compareTo(latest.businessDate) > 0) {
        latest = day;
      }
      if (day.status == BusinessDayStatus.open &&
          (latestOpen == null ||
              day.businessDate.compareTo(latestOpen.businessDate) > 0)) {
        latestOpen = day;
      }
    }
    if (latestOpen != null) {
      return fromDevice(
        date: latestOpen.businessDate,
        status: 'open',
        today: today,
      );
    }
    return fromDevice(
      date: latest?.businessDate,
      status: latest?.status.value,
      today: today,
    );
  }

  /// The state a day's [date] (`yyyy-MM-dd`) and [status] give on [today].
  static BusinessDayState fromDevice({
    required String? date,
    required String? status,
    required DateTime today,
  }) {
    final day = date == null ? null : DateTime.tryParse(date);
    if (day == null) return BusinessDayClosed(next: today);
    if (status == 'open') {
      return day.isBefore(today) ? PreviousDayOpen(day) : BusinessDayOpen(day);
    }
    final dayAfter = DateTime(day.year, day.month, day.day + 1);
    return BusinessDayClosed(
      closed: day,
      next: dayAfter.isAfter(today) ? dayAfter : today,
    );
  }

  /// Opens the next business day, as the signed-in staff member, with the
  /// manager's [approval]: a `BusinessDayOpened` applied here at once and
  /// sent when the tablet can. Throws the reducers' `CommandRejected`.
  Future<void> open(Approval approval) async {
    final current = state;
    if (current is! BusinessDayClosed) return;
    // The day-closed card sits in the shell, so someone is signed in; were
    // no one, the manager who approved is the one opening it.
    final staffId = ref.read(signedInStaffProvider)?.id ?? approval.approverId;
    await ref
        .read(syncOutboxProvider)
        .submit(
          [BusinessDayOpened(businessDate: businessDateOf(current.next))],
          staffId: staffId,
          approval: CommandApproval(
            approval.approverId,
            Permission.openBusinessDay,
          ),
        );
  }
}

/// [date] as a business date, `yyyy-MM-dd`.
String businessDateOf(DateTime date) =>
    '${date.year.toString().padLeft(4, '0')}-'
    '${date.month.toString().padLeft(2, '0')}-'
    '${date.day.toString().padLeft(2, '0')}';

/// The business date a dated command carries (`DrawerOpened`,
/// `StaffClockedIn`) in [state]: the open day's, an earlier day still open,
/// or with the day closed, the next one's (staff clock in before a manager
/// opens it; the server flags `after_day_close` only under a closed date).
String commandBusinessDate(BusinessDayState state) =>
    businessDateOf(switch (state) {
      BusinessDayOpen(:final date) || PreviousDayOpen(:final date) => date,
      BusinessDayClosed(:final next) => next,
    });

import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/sync_outbox.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'clock.g.dart';

/// Clocking in and out (call 10: explicit; signing in clocks no one in).
/// Each is one command through [SyncOutbox.submit], applied here first so
/// it works offline, and real in training mode too. Each answers the entry
/// as it now stands, and throws the reducers' [CommandRejected]
/// (`already_clocked_in`, …) or a [StateError] while not paired.
@Riverpod(keepAlive: true)
class ClockActions extends _$ClockActions {
  @override
  void build() {}

  /// Clocks [staff] in under the day dated commands take
  /// ([commandBusinessDate]). The envelope's staff member is [staff], the
  /// one clocking in, whoever is signed in (from the lock, no one).
  Future<ClockEntryDocument> clockIn(StaffMember staff) => _submit(
    StaffClockedIn(
      clockEntryId: newId(),
      businessDate: commandBusinessDate(ref.read(businessDayProvider)),
    ),
    staffId: staff.id,
  );

  /// Ends [entry]. The envelope's staff member (`clocked_out_by`) is the
  /// one signed in (End of day's Clock out staff, the staff menu), else,
  /// from the lock, the person clocking out.
  Future<ClockEntryDocument> clockOut(ClockEntryDocument entry) => _submit(
    StaffClockedOut(clockEntryId: entry.id),
    staffId: ref.read(signedInStaffProvider)?.id ?? entry.staffId,
  );

  Future<ClockEntryDocument> _submit(
    ClockCommand command, {
    required String staffId,
  }) async {
    final answers = await ref.read(syncOutboxProvider).submit([
      command,
    ], staffId: staffId);
    return answers.single as ClockEntryDocument;
  }
}

import 'package:pos_rules/src/sync/commands.dart';
import 'package:pos_rules/src/sync/context.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/flags.dart';
import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/sync/staff_checks.dart';

/// Applies a command to a clock entry (B7): a port of the backend's
/// `ClockReducer`, held by the shared cases in
/// `resources/contracts/sync/cases/clock.json`.
///
/// It refuses only an unknown staff member, an entry made twice, and a
/// clock-out of an entry that is not the outlet's. Clocking in while clocked
/// in already (`already_clocked_in`) or under a closed day
/// (`after_day_close`) is applied and flagged. Clocking out an entry clocked
/// out already changes nothing. A clock-out is never flagged for a closed
/// day: staff clocking out after the close is one of the close's reasons.
/// Clocking is real in training mode too.
abstract final class ClockReducer {
  /// [entry] is the entry the command names, as the store has it; null when
  /// there is none.
  static ClockEntryDocument apply(
    ClockEntryDocument? entry,
    CommandEnvelope envelope,
    ClockCommand command,
    ReducerContext context,
  ) {
    final staff = StaffChecks.actor(envelope, context);
    final flags = [...StaffChecks.flags(staff, envelope, context)];
    final terminal = context.terminal;

    switch (command) {
      case StaffClockedIn():
        if (entry != null) {
          throw CommandRejected(
            RejectionCode.clockEntryExists,
            message: 'A clock entry ${command.clockEntryId} was made already.',
          );
        }
        if (context.openClockEntry(staff.id, command.clockEntryId)
            case final open?) {
          flags.add(
            Flag(FlagCode.alreadyClockedIn, {
              'clock_entry_id': open,
            }, envelope.commandId),
          );
        }

        return ClockEntryDocument(
          id: command.clockEntryId,
          outletId: terminal.outletId,
          counterId: terminal.counterId,
          staffId: staff.id,
          businessDate: command.businessDate,
          clockedInAt: envelope.occurredAt,
          clockedOutAt: null,
          clockedOutBy: null,
          flags: [
            ...flags,
            ...StaffChecks.dayClosed(command.businessDate, envelope, context),
          ],
          changedAt: envelope.occurredAt,
          revision: 1,
        );

      case StaffClockedOut():
        if (entry == null || entry.outletId != terminal.outletId) {
          throw CommandRejected(
            RejectionCode.clockEntryNotFound,
            message:
                'There is no clock entry ${command.clockEntryId} at this '
                'outlet.',
          );
        }
        if (!entry.isOpen) return entry;

        return entry.copyWith(
          clockedOutAt: envelope.occurredAt,
          clockedOutBy: envelope.staffId,
          flags: [...entry.flags, ...flags],
          changedAt: envelope.occurredAt,
          revision: entry.revision + 1,
        );
    }
  }
}

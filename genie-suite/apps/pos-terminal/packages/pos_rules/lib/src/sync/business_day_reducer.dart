import 'package:pos_rules/src/staff/staff.dart';
import 'package:pos_rules/src/status.dart';
import 'package:pos_rules/src/sync/commands.dart';
import 'package:pos_rules/src/sync/context.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/flags.dart';
import 'package:pos_rules/src/sync/records.dart';
import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/sync/staff_checks.dart';

/// Opens an outlet's business day from a device's `BusinessDayOpened`: a port
/// of the backend's `BusinessDayReducer` (its close is the server's alone).
///
/// Opening refuses only an unknown staff member, and a device in training
/// mode (`training_mode`, B15). A date already open is a no-op (the same
/// day, unchanged). What the till did that the server disagrees with is
/// applied and flagged: opened without a manager (`approval_missing`), while
/// an earlier day is still open (`previous_day_open`), or after the day was
/// closed (`after_day_close`, on the closed day: it stays closed, and the
/// till's records go in a supplementary Z-report).
abstract final class BusinessDayReducer {
  /// [day] is the outlet's day of the command's date, if any.
  static BusinessDayDocument open(
    BusinessDayDocument? day,
    CommandEnvelope envelope,
    BusinessDayOpened command,
    ReducerContext context,
  ) {
    final staff = StaffChecks.actor(envelope, context);
    if (context.terminal.inTraining) {
      throw CommandRejected(
        RejectionCode.trainingMode,
        message:
            'The counter is in training mode: practice opens no business '
            'day.',
      );
    }

    if (day?.status == BusinessDayStatus.open) return day!;

    if (day != null) {
      return day.copyWith(
        flags: [
          ...day.flags,
          Flag(FlagCode.afterDayClose, {
            'business_date': day.businessDate,
          }, envelope.commandId),
        ],
        changedAt: envelope.occurredAt,
        revision: day.revision + 1,
      );
    }

    return _new(command.businessDate, envelope, context, [
      ...StaffChecks.flags(staff, envelope, context),
      ...StaffChecks.approvalMissing(
        staff,
        envelope,
        Permission.openBusinessDay,
      ),
    ]);
  }

  /// The day a sale or drawer command names when the outlet has none for its
  /// date: opened by it, and flagged, so the record lands in a Z-report. (A
  /// device opens its day before it trades, and its commands arrive in
  /// order, so it is rare.)
  static BusinessDayDocument openedByRecord(
    String businessDate,
    CommandEnvelope envelope,
    ReducerContext context,
  ) => _new(businessDate, envelope, context, [
    Flag(FlagCode.dayOpenedByRecord, {
      'command_type': envelope.type,
    }, envelope.commandId),
  ]);

  static BusinessDayDocument _new(
    String businessDate,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    final outletId = context.terminal.outletId;
    final previous = context.openDayBefore(businessDate);

    return BusinessDayDocument(
      id: businessDayId(outletId, businessDate),
      outletId: outletId,
      businessDate: businessDate,
      status: BusinessDayStatus.notOpened.transitionTo(BusinessDayStatus.open),
      openedBy: envelope.staffId,
      openedAt: envelope.occurredAt,
      closedBy: null,
      closedAt: null,
      flags: [
        ...flags,
        if (previous != null)
          Flag(FlagCode.previousDayOpen, {
            'business_date': previous,
          }, envelope.commandId),
      ],
      changedAt: envelope.occurredAt,
      revision: 1,
    );
  }
}

import 'package:pos_rules/src/staff/staff.dart';
import 'package:pos_rules/src/sync/context.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/flags.dart';
import 'package:pos_rules/src/sync/rejection.dart';

/// The checks every reducer makes of who did a command, and who approved it
/// (the backend's `StaffChecks`). An unknown staff member is refused (there
/// is no one to file it under); anything else is flagged, as the till
/// already did it.
abstract final class StaffChecks {
  /// The staff member who did it; a `staff_not_found` [CommandRejected].
  static SyncStaffMember actor(
    CommandEnvelope envelope,
    ReducerContext context,
  ) =>
      context.staffMember(envelope.staffId) ??
      (throw CommandRejected(
        RejectionCode.staffNotFound,
        message: 'There is no staff member ${envelope.staffId}.',
      ));

  /// Flags for a staff member since deactivated or not at the outlet, and for
  /// an approver who is unknown, deactivated or whose role lacks the
  /// permission they approved.
  static List<Flag> flags(
    SyncStaffMember staff,
    CommandEnvelope envelope,
    ReducerContext context,
  ) {
    final detail = {'staff_id': staff.id};
    final flags = [
      if (!staff.active)
        Flag(FlagCode.staffInactive, detail, envelope.commandId),
      if (!staff.worksAtOutlet)
        Flag(FlagCode.staffNotAtOutlet, detail, envelope.commandId),
    ];

    final approval = envelope.approval;
    if (approval == null) return flags;

    final approver = context.staffMember(approval.staffId);
    final reason = switch (approver) {
      null => 'unknown_staff',
      SyncStaffMember(active: false) => 'staff_inactive',
      final approver when !approver.role.can(approval.permission) =>
        'role_lacks_permission',
      _ => null,
    };

    return reason == null
        ? flags
        : [
            ...flags,
            Flag(FlagCode.approvalNotPermitted, {
              'staff_id': approval.staffId,
              'permission': approval.permission.value,
              'reason': reason,
            }, envelope.commandId),
          ];
  }

  /// A flag when an action that needs [required] came from a staff member
  /// whose role does not hold it, without an approval for it. (An approval
  /// for it by someone not permitted is flagged by [flags].)
  static List<Flag> approvalMissing(
    SyncStaffMember staff,
    CommandEnvelope envelope,
    Permission required,
  ) => !staff.role.can(required) && envelope.approval?.permission != required
      ? [
          Flag(FlagCode.approvalMissing, {
            'permission': required.value,
          }, envelope.commandId),
        ]
      : [];

  /// The `after_day_close` flag when the record's business day is closed;
  /// [detail] is what else names the record (a payment's ID).
  static List<Flag> dayClosed(
    String businessDate,
    CommandEnvelope envelope,
    ReducerContext context, [
    Map<String, Object?> detail = const {},
  ]) => context.dayClosed(businessDate)
      ? [
          Flag(FlagCode.afterDayClose, {
            'business_date': businessDate,
            ...detail,
          }, envelope.commandId),
        ]
      : [];
}

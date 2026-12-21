import 'package:pos_rules/src/staff/staff.dart';
import 'package:pos_rules/src/sync/commands.dart';
import 'package:pos_rules/src/sync/context.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/sync/staff_checks.dart';

/// Applies a command to a device's training session (B15): a port of the
/// backend's `TrainingReducer`, held by the shared cases in
/// `resources/contracts/sync/cases/training.json`.
///
/// It refuses only an unknown staff member, a session started twice, a start
/// while the device has a session open (`training_in_progress`), and an end
/// of a session that is not the device's (`training_session_not_found`). A
/// start without `start_training_mode` is applied and flagged
/// `approval_missing`, as the till already did it. Ending a session ended
/// already changes nothing.
abstract final class TrainingReducer {
  /// [session] is the session the command names, as the store has it; null
  /// when there is none.
  static TrainingSessionDocument apply(
    TrainingSessionDocument? session,
    CommandEnvelope envelope,
    TrainingCommand command,
    ReducerContext context,
  ) {
    final staff = StaffChecks.actor(envelope, context);
    final flags = StaffChecks.flags(staff, envelope, context);
    final terminal = context.terminal;

    switch (command) {
      case TrainingStarted():
        if (session != null) {
          throw CommandRejected(
            RejectionCode.trainingSessionExists,
            message:
                'A training session ${command.trainingSessionId} was started '
                'already.',
          );
        }
        if (terminal.trainingSessionId case final open?) {
          throw CommandRejected(
            RejectionCode.trainingInProgress,
            message:
                "The device's training session $open is open: end it "
                'first.',
          );
        }
        final approval = envelope.approval;
        return TrainingSessionDocument(
          id: command.trainingSessionId,
          outletId: terminal.outletId,
          counterId: terminal.counterId,
          deviceId: terminal.deviceId,
          startedAt: envelope.occurredAt,
          startedBy: staff.id,
          approvedBy: approval?.permission == Permission.startTrainingMode
              ? approval!.staffId
              : null,
          endedAt: null,
          endedBy: null,
          flags: [
            ...flags,
            ...StaffChecks.approvalMissing(
              staff,
              envelope,
              Permission.startTrainingMode,
            ),
          ],
          changedAt: envelope.occurredAt,
          revision: 1,
        );

      case TrainingEnded():
        if (session == null || session.deviceId != terminal.deviceId) {
          throw CommandRejected(
            RejectionCode.trainingSessionNotFound,
            message:
                'The device has no training session '
                '${command.trainingSessionId}.',
          );
        }
        if (!session.isOpen) return session;

        return session.copyWith(
          endedAt: envelope.occurredAt,
          endedBy: envelope.staffId,
          flags: [...session.flags, ...flags],
          changedAt: envelope.occurredAt,
          revision: session.revision + 1,
        );
    }
  }
}

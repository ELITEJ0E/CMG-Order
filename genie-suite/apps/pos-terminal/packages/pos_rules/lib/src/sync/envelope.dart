import 'package:meta/meta.dart';
import 'package:pos_rules/src/staff/staff.dart';
import 'package:pos_rules/src/sync/commands.dart';
import 'package:pos_rules/src/sync/payload_reader.dart';
import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/sync/time.dart';
import 'package:pos_rules/src/value_enum.dart';

/// A manager's approval of a gated action, as the envelope carries it: who
/// approved it (their PIN checked on the device) and for which permission.
/// The server checks the approver's role holds it, and flags the command when
/// it does not.
@immutable
final class CommandApproval {
  const new(this.staffId, this.permission);

  final String staffId;
  final Permission permission;

  Map<String, Object?> toJson() => {
    'staff_id': staffId,
    'permission': permission.value,
  };
}

/// One change a device made, as it sends it
/// (`resources/contracts/sync/envelope.schema.json`): the same envelope for
/// every command, with the command's own fields in [payload]
/// ([SyncCommand.parse] reads them).
///
/// - [commandId]: a UUIDv7 the device makes, the idempotency key;
/// - [sequence]: the device's count of its commands, from 1 with no gaps;
/// - [type]: the command, as `LinesAdded`;
/// - [occurredAt]: the device's clock, in UTC to the millisecond (sent as
///   `2026-12-10T06:31:05.120Z`; any RFC 3339 offset is read);
/// - [staffId]: who did it, signed in by PIN on the device;
/// - [approval]: a manager's approval of a gated action, or null.
@immutable
final class CommandEnvelope {
  /// [occurredAt] is kept in UTC to the millisecond ([Time.toMillis]): the
  /// time the server reads back from [toJson].
  new({
    required this.commandId,
    required this.sequence,
    required this.type,
    required DateTime occurredAt,
    required this.staffId,
    required this.approval,
    required Map<String, Object?> payload,
  }) : occurredAt = Time.toMillis(occurredAt),
       payload = Map.unmodifiable(payload);

  /// The envelope of [command].
  new of(
    SyncCommand command, {
    required String commandId,
    required int sequence,
    required DateTime occurredAt,
    required String staffId,
    CommandApproval? approval,
  }) : this(
         commandId: commandId,
         sequence: sequence,
         type: command.type,
         occurredAt: occurredAt,
         staffId: staffId,
         approval: approval,
         payload: command.toPayload(),
       );

  /// The envelope of a command as decoded from JSON, read as strictly as the
  /// server reads it: a [CommandRejected] (`invalid_command`) with every
  /// problem by JSON path. The payload is read by [SyncCommand.parse].
  factory fromJson(Object? json) {
    final reader = PayloadReader.of(json);
    final commandId = reader.uuid7('command_id');
    final sequence = reader.integer('sequence', 1, PayloadReader.maxInt);
    final type = reader.string('type', 50, 1);
    final occurredAt = reader.timestamp('occurred_at');
    final staffId = reader.uuid('staff_id');
    final approval = reader.object('approval', nullable: true);
    final approvedBy = approval?.uuid('staff_id');
    final permission = approval?.oneOf('permission', [
      for (final permission in Permission.values) permission.value,
    ]);
    final payload = reader.fields('payload');
    reader.finish();

    return CommandEnvelope(
      commandId: commandId,
      sequence: sequence,
      type: type,
      occurredAt: occurredAt,
      staffId: staffId,
      approval: approval == null
          ? null
          : CommandApproval(
              approvedBy!,
              Permission.values.byValue(permission!),
            ),
      payload: payload,
    );
  }

  final String commandId;
  final int sequence;
  final String type;
  final DateTime occurredAt;
  final String staffId;
  final CommandApproval? approval;
  final Map<String, Object?> payload;

  /// This envelope with another [sequence]: a renumbered unsent command.
  CommandEnvelope withSequence(int sequence) => CommandEnvelope(
    commandId: commandId,
    sequence: sequence,
    type: type,
    occurredAt: occurredAt,
    staffId: staffId,
    approval: approval,
    payload: payload,
  );

  /// As the device sends it: `occurred_at` in UTC with milliseconds and `Z`.
  Map<String, Object?> toJson() => {
    'command_id': commandId,
    'sequence': sequence,
    'type': type,
    'occurred_at': Time.format(occurredAt),
    'staff_id': staffId,
    'approval': approval?.toJson(),
    'payload': payload,
  };
}

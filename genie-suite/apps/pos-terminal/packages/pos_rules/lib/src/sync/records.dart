import 'package:meta/meta.dart';
import 'package:pos_rules/src/sync/commands.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/value_enum.dart';
import 'package:uuid/uuid.dart';

/// The records a command changes, as the change feed names each change's
/// `type`. The feed's other type, `tax_invoice`, is the server's record,
/// which no command changes ([TaxInvoiceDocument]).
enum RecordType implements ValueEnum {
  order('order'),
  businessDay('business_day'),
  drawerSession('drawer_session'),
  clockEntry('clock_entry'),
  trainingSession('training_session');

  new(this.value);

  @override
  final String value;
}

/// One record: its type and its ID.
@immutable
final class RecordRef {
  const new(this.type, this.id);

  final RecordType type;
  final String id;

  @override
  bool operator ==(Object other) =>
      other is RecordRef && other.type == type && other.id == id;

  @override
  int get hashCode => Object.hash(type, id);

  @override
  String toString() => '${type.value}:$id';
}

/// The ID of the outlet's business day of [businessDate] (`YYYY-MM-DD`): the
/// UUIDv5 of the date in the outlet's ID as namespace, so every device and the
/// server name it alike (ADR-050, decision 8).
String businessDayId(String outletId, String businessDate) =>
    const Uuid().v5(outletId, businessDate);

/// The records the command in [envelope] names, each once: the order an
/// order command names (an `OrdersMerged`'s target, then its source), the
/// day a `BusinessDayOpened` opens, the drawer session a drawer command
/// names, the clock entry a clock command names, the session a
/// `TrainingStarted` or `TrainingEnded` names. A command may
/// change one more record that only applying it can name (the drawer
/// session of a cash `PaymentTaken` or a cash refund): [recordsAlsoChanged].
///
/// The payload is read as [SyncCommand.parse] reads it (with [stored] for an
/// envelope from the outbox): a [CommandRejected] for a malformed command, an
/// [UnsupportedCommand] for one this app does not apply yet.
List<RecordRef> recordsOf(
  CommandEnvelope envelope, {
  required String outletId,
  bool stored = false,
}) => switch (SyncCommand.parse(envelope, stored: stored)) {
  final OrderCommand command when command.deferredTo != null =>
    throw UnsupportedCommand(command.type),
  // Two orders: the target first (it answers the command), then the source.
  OrdersMerged(:final orderId, :final sourceOrderId) => [
    RecordRef(RecordType.order, orderId),
    RecordRef(RecordType.order, sourceOrderId),
  ],
  final OrderCommand command => [RecordRef(RecordType.order, command.orderId)],
  BusinessDayOpened(:final businessDate) => [
    RecordRef(RecordType.businessDay, businessDayId(outletId, businessDate)),
  ],
  final DrawerCommand command => [
    RecordRef(RecordType.drawerSession, command.drawerSessionId),
  ],
  final ClockCommand command => [
    RecordRef(RecordType.clockEntry, command.clockEntryId),
  ],
  final TrainingCommand command => [
    RecordRef(RecordType.trainingSession, command.trainingSessionId),
  ],
};

/// The records the command in [envelope] changed besides those [recordsOf]
/// names, as [changed] (the first of those, just applied) shows: for a cash
/// `PaymentTaken`, the drawer session the order reducer filed the payment to
/// (`payment.drawer_session_id`); for an `OrderRefunded` or
/// `PaymentRefunded` with cash, the one it filed the refund to
/// (`refund.drawer_session_id`): each when it filed it to one. The engine
/// applies the same envelope to each (`SyncReducers.apply`), as the
/// backend's `CommandProcessor` does in the same transaction. Empty for
/// every other command.
///
/// The envelope was read already, so it is read here as [stored] says, as
/// [recordsOf] reads it.
List<RecordRef> recordsAlsoChanged(
  CommandEnvelope envelope,
  RecordDocument changed, {
  bool stored = false,
}) {
  const types = {
    PaymentTaken.typeName,
    OrderRefunded.typeName,
    PaymentRefunded.typeName,
  };
  if (!types.contains(envelope.type) || changed is! OrderDocument) {
    return const [];
  }
  final drawer = switch (SyncCommand.parse(envelope, stored: stored)) {
    final PaymentTaken command when command.tender.isCash =>
      changed.payment(command.paymentId)?.drawerSessionId,
    final RefundCommand command =>
      changed.refund(command.refundId)?.drawerSessionId,
    _ => null,
  };
  return drawer == null
      ? const []
      : [RecordRef(RecordType.drawerSession, drawer)];
}

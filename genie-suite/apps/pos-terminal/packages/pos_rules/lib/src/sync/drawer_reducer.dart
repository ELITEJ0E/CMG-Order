import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/staff/staff.dart';
import 'package:pos_rules/src/sync/commands.dart';
import 'package:pos_rules/src/sync/context.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/flags.dart';
import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/sync/staff_checks.dart';

/// Applies a command to a drawer session (B7): a port of the backend's
/// `DrawerReducer`, held by the shared cases in
/// `resources/contracts/sync/cases/drawer.json`.
///
/// It refuses only what it cannot apply: an unknown staff member, any drawer
/// command from a device in training mode (`training_mode`, B15), a session
/// opened twice, a second open session at a counter, a session that is not
/// the outlet's, and a movement on a session already counted (its figures
/// are final: the till opens a new one). What the till did that the server
/// disagrees with is applied and flagged: a movement without the manager's
/// approval it needs (`approval_missing`) or with an approver not permitted,
/// a business day already closed, and a variance with no reason.
abstract final class DrawerReducer {
  /// [drawer] is the session the command names, as the store has it; null
  /// when there is none.
  static DrawerSessionDocument apply(
    DrawerSessionDocument? drawer,
    CommandEnvelope envelope,
    DrawerCommand command,
    ReducerContext context,
  ) {
    final staff = StaffChecks.actor(envelope, context);
    final flags = [...StaffChecks.flags(staff, envelope, context)];
    final terminal = context.terminal;
    if (terminal.inTraining) {
      throw CommandRejected(
        RejectionCode.trainingMode,
        message: 'The counter is in training mode: the drawer is not touched.',
      );
    }

    if (command is DrawerOpened) {
      if (drawer != null) {
        throw CommandRejected(
          RejectionCode.drawerExists,
          message:
              'A drawer session ${command.drawerSessionId} was opened '
              'already.',
        );
      }
      if (context.openDrawer(terminal.counterId) case final open?) {
        throw CommandRejected(
          RejectionCode.drawerAlreadyOpen,
          message:
              "The counter's drawer session $open is open: count it first.",
        );
      }

      return DrawerSessionDocument(
        id: command.drawerSessionId,
        outletId: terminal.outletId,
        counterId: terminal.counterId,
        deviceId: terminal.deviceId,
        businessDate: command.businessDate,
        status: DrawerStatus.open,
        openingFloat: command.openingFloat,
        floatsAdded: Money.zero,
        cashSales: Money.zero,
        cashRefunds: Money.zero,
        pickups: Money.zero,
        counted: null,
        variance: null,
        varianceReason: null,
        movements: [
          _movement(
            envelope,
            MovementKind.openingFloat,
            command.openingFloat,
            null,
          ),
        ],
        flags: [
          ...flags,
          ...StaffChecks.approvalMissing(staff, envelope, Permission.addFloat),
          ...StaffChecks.dayClosed(command.businessDate, envelope, context),
        ],
        openedBy: envelope.staffId,
        openedAt: envelope.occurredAt,
        countedBy: null,
        countedAt: null,
        changedAt: envelope.occurredAt,
        revision: 1,
      );
    }

    if (drawer == null || drawer.outletId != terminal.outletId) {
      throw CommandRejected(
        RejectionCode.drawerNotFound,
        message:
            'There is no drawer session ${command.drawerSessionId} at this '
            'outlet.',
      );
    }
    if (!drawer.isOpen) {
      throw CommandRejected(
        RejectionCode.drawerClosed,
        message: 'Drawer session ${drawer.id} was counted and closed.',
      );
    }

    final (changed, permission) = switch (command) {
      FloatAdded(:final amount, :final reason) => (
        drawer.copyWith(
          floatsAdded: drawer.floatsAdded + amount,
          movements: [
            ...drawer.movements,
            _movement(envelope, MovementKind.floatAdded, amount, reason),
          ],
        ),
        Permission.addFloat,
      ),
      CashPickedUp(:final amount, :final reason) => (
        drawer.copyWith(
          pickups: drawer.pickups + amount,
          movements: [
            ...drawer.movements,
            _movement(envelope, MovementKind.cashPickup, amount, reason),
          ],
        ),
        Permission.cashPickup,
      ),
      DrawerOpenedWithoutSale(:final reason) => (
        drawer.copyWith(
          movements: [
            ...drawer.movements,
            _movement(envelope, MovementKind.noSale, Money.zero, reason),
          ],
        ),
        Permission.openDrawer,
      ),
      final DrawerCounted counted => (
        _count(drawer, counted, envelope, flags),
        Permission.closeDrawer,
      ),
      DrawerOpened() => throw StateError('Opened above.'),
    };

    return changed.copyWith(
      flags: [
        ...drawer.flags,
        ...flags,
        ...StaffChecks.approvalMissing(staff, envelope, permission),
        ...StaffChecks.dayClosed(drawer.businessDate, envelope, context),
      ],
      changedAt: envelope.occurredAt,
      revision: drawer.revision + 1,
    );
  }

  /// A cash payment the order reducer filed to this drawer
  /// (`payment.drawer_session_id`): its amount and rounding are now in it.
  /// Applied with the order's `PaymentTaken`, in the same transaction; any
  /// other tender leaves it as it is.
  static DrawerSessionDocument cashTaken(
    DrawerSessionDocument drawer,
    CommandEnvelope envelope,
    PaymentTaken command,
  ) {
    if (!command.tender.isCash) return drawer;

    return drawer.copyWith(
      cashSales: drawer.cashSales + command.amount + command.rounding,
      changedAt: envelope.occurredAt,
      revision: drawer.revision + 1,
    );
  }

  /// The cash a refund paid back out of this drawer, as the order reducer
  /// filed it (`refund.drawer_session_id`): its cash parts' amounts and
  /// rounding are now out of it. Applied with the order's `OrderRefunded` or
  /// `PaymentRefunded`, in the same transaction; a refund with no cash leaves
  /// it as it is.
  static DrawerSessionDocument cashRefunded(
    DrawerSessionDocument drawer,
    CommandEnvelope envelope,
    RefundCommand command,
  ) {
    final cash = command.cash;
    if (cash.isZero) return drawer;

    return drawer.copyWith(
      cashRefunds: drawer.cashRefunds + cash,
      changedAt: envelope.occurredAt,
      revision: drawer.revision + 1,
    );
  }

  /// [flags] gains `variance_unexplained` for a variance with no reason.
  static DrawerSessionDocument _count(
    DrawerSessionDocument drawer,
    DrawerCounted command,
    CommandEnvelope envelope,
    List<Flag> flags,
  ) {
    final expected = drawer.expected;
    final variance = command.counted - expected;

    if (!variance.isZero && command.reason == null) {
      flags.add(
        Flag(FlagCode.varianceUnexplained, {
          'expected': expected.sen,
          'counted': command.counted.sen,
          'variance': variance.sen,
        }, envelope.commandId),
      );
    }

    return drawer.copyWith(
      status: DrawerStatus.counted,
      counted: command.counted,
      variance: variance,
      varianceReason: command.reason,
      movements: [
        ...drawer.movements,
        _movement(
          envelope,
          MovementKind.count,
          command.counted,
          command.reason,
        ),
      ],
      countedBy: envelope.staffId,
      countedAt: envelope.occurredAt,
    );
  }

  static Movement _movement(
    CommandEnvelope envelope,
    MovementKind kind,
    Money amount,
    String? reason,
  ) => Movement(
    commandId: envelope.commandId,
    kind: kind,
    amount: amount,
    reason: reason,
    staffId: envelope.staffId,
    approvedBy: envelope.approval?.staffId,
    occurredAt: envelope.occurredAt,
  );
}

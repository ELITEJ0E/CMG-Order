import 'dart:convert';

import 'package:pos_rules/src/bill/bill.dart';
import 'package:pos_rules/src/menu/modifiers.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/order/discount.dart';
import 'package:pos_rules/src/order/line.dart';
import 'package:pos_rules/src/refund/refund_calculator.dart';
import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/split/split.dart';
import 'package:pos_rules/src/staff/staff.dart';
import 'package:pos_rules/src/status.dart';
import 'package:pos_rules/src/sync/commands.dart';
import 'package:pos_rules/src/sync/context.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/flags.dart';
import 'package:pos_rules/src/sync/outlet_time.dart';
import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/sync/staff_checks.dart';

/// Applies a command to an order: the same rules on the device that made it
/// and on the server (ADR-050), held by the shared cases in
/// `apps/pos/resources/contracts/sync/cases`. A port of the backend's
/// `OrderReducer`, for the commands this app applies so far ([SyncCommand]).
///
/// It answers the new order, or refuses the command having changed nothing:
/// a [CommandRejected], or a `RuleViolation` of the rules (an illegal move of
/// the order's state, a second bill discount). It refuses only what it cannot
/// apply: an unknown staff member, an order that is not the outlet's, an
/// order that is closed or held for a ticket change, a line, an item, a
/// discount or a payment that does not exist, a sent line changed, a change
/// to the lines or discounts once a payment is taken, a payment or a round
/// sent twice, a receipt of an order not paid, a refund it cannot make. A
/// payment is never refused
/// otherwise: on an order since completed or cancelled it is kept and
/// flagged. What the till did that the server disagrees with (a price, an
/// option, an item since taken off, a discount's terms, days or approval, the
/// bill's figures, cash rounding, payments short of the bill, a staff member
/// since deactivated, an approver without the permission, a number already
/// used that business day, a business day already closed, cash taken or paid
/// back with no drawer open, an e-receipt token taken, a refund's figures,
/// parts or rounding other than the server's working) is applied and flagged.
///
/// Voids and refunds (B8): an unpaid open order is voided with a manager's
/// `void_unpaid_order`; a paid order's lines are refunded (`OrderRefunded`),
/// or one payment it did not need is paid back (`PaymentRefunded`, also at
/// the checkout of an open order, B10). A refund's cash comes out of the
/// device counter's open drawer, filed on the refund
/// (`refund.drawer_session_id`): `DrawerReducer.cashRefunded` applies it to
/// that drawer.
///
/// Split bills (B10): `SplitSet` fixes the parts as the device worked them
/// out (other than the server's working: `split_differs`), replacing any
/// split, until the order holds a payment; `SplitCleared` drops the split it
/// names, and any change to the bill drops it too.
///
/// Tax invoices (B14a): an order holds one request from the till
/// (`tax_invoice`: who asked, who approved; never the buyer), on an open,
/// held or sold order not refunded in whole, at an outlet whose supplier
/// issues e-invoices. The server numbers and submits the invoice itself.
///
/// Training (B15, B15r): a device in a training session touches no real
/// order and opens none (`training_mode`), and an order naming a training
/// session is refused, as on the server.
///
/// Practice orders (T16) never leave the tablet: they go through this
/// reducer only with [ReducerContext.practice], which the tablet's practice
/// store alone sets. Then the order must be one of the terminal's open
/// training session. It is numbered in its own series ([practiceNumber]),
/// takes no member, no email or QR receipt and no tax invoice
/// (`training_mode`), files no cash to a drawer, and is never flagged for a
/// business day (`after_day_close`), a drawer (`cash_without_drawer`) or a
/// table (`table_occupied`, `table_inactive`). The rest of its rules are a
/// real order's.
abstract final class OrderReducer {
  /// [order] is the order the command names, as the store has it; null when
  /// there is none.
  static OrderDocument apply(
    OrderDocument? order,
    CommandEnvelope envelope,
    OrderCommand command,
    ReducerContext context,
  ) {
    // None now: every command's reducer is here.
    if (command.deferredTo != null) throw UnsupportedCommand(command.type);

    final staff = StaffChecks.actor(envelope, context);
    final flags = StaffChecks.flags(staff, envelope, context);

    if (command is OrdersMerged) {
      throw StateError('OrdersMerged changes two orders: OrderReducer.merge.');
    }

    if (command is OrderOpened) {
      if (order != null) throw CommandRejected(RejectionCode.orderExists);
      _assertOpens(command, context);
      return _open(command, envelope, context, flags);
    }

    if (command is MemberCommand && !context.membersOffered) {
      throw CommandRejected(RejectionCode.membersNotOffered);
    }
    if (command is TaxInvoiceRequested && !context.taxInvoicesOffered) {
      throw CommandRejected(RejectionCode.taxInvoicesNotOffered);
    }

    if (order == null || order.outletId != context.terminal.outletId) {
      throw CommandRejected(
        RejectionCode.orderNotFound,
        message: 'There is no order ${command.orderId} at this outlet.',
      );
    }
    _assertMode(order, context);
    _assertPractises(order, command);

    final changed = switch (command) {
      final ReceiptRequested command => _receiptRequested(
        order,
        command,
        envelope,
      ),
      // A full tax invoice: before payment or after, until nothing is left
      // to invoice.
      final TaxInvoiceRequested command => _taxInvoiceRequested(
        order,
        command,
        envelope,
        flags,
        staff,
      ),
      // Money the till took: kept whatever another device did to the order
      // meanwhile.
      final PaymentTaken command => _takePayment(
        order,
        command,
        envelope,
        context,
        flags,
      ),
      // Money paid back on a paid order, at the checkout or once closed.
      final OrderRefunded command => _refundSale(
        order,
        command,
        envelope,
        context,
        flags,
        staff,
      ),
      final PaymentRefunded command => _refundPayment(
        order,
        command,
        envelope,
        context,
        flags,
        staff,
      ),
      // The member the order earns for: on a sold order too, until its
      // closing business day closes.
      final MemberCommand command => _member(order, command, envelope, context),
      // The kitchen's moves on the Queue: on a sold order too, as a takeaway
      // is paid before it is made.
      RoundStatusSet() ||
      RoundUncollected() => _kitchen(order, command, envelope),
      _ => _change(order, command, envelope, context, flags, staff),
    };

    return changed.copyWith(
      flags: [...order.flags, ...flags],
      changedAt: envelope.occurredAt,
      revision: order.revision + 1,
    );
  }

  /// Two tables' orders merged onto one bill (`OrdersMerged`, `S.mv30`):
  /// [from] (the source, `source_order_id`) into [into] (the target,
  /// `order_id`), each as the store has it, null when there is none. One
  /// command over two orders, so it never half-applies. Answers the target,
  /// then the source, after the merge, or refuses as [apply] does.
  ///
  /// The target takes the source's lines, discounts and rounds (in the order
  /// sent), the guests summed, the earlier seating time, both notes, and its
  /// own member or else the source's; its split is dropped and its bill is
  /// the command's, flagged when the server's working differs. The source is
  /// `merged` into the target, left with nothing on it but its table (for
  /// its history).
  static (OrderDocument, OrderDocument) merge(
    OrderDocument? into,
    OrderDocument? from,
    CommandEnvelope envelope,
    OrdersMerged command,
    ReducerContext context,
  ) {
    final staff = StaffChecks.actor(envelope, context);
    final flags = StaffChecks.flags(staff, envelope, context);

    if (command.orderId == command.sourceOrderId) {
      throw CommandRejected(
        RejectionCode.mergeSameOrder,
        message: 'Order ${command.orderId} is merged into itself.',
      );
    }

    for (final (order, id) in [
      (into, command.orderId),
      (from, command.sourceOrderId),
    ]) {
      if (order == null || order.outletId != context.terminal.outletId) {
        throw CommandRejected(
          RejectionCode.orderNotFound,
          message: 'There is no order $id at this outlet.',
        );
      }
    }
    final target = into!;
    final source = from!;
    _assertMode(target, context);
    _assertMode(source, context);

    for (final order in [target, source]) {
      if (order.status != OrderStatus.open &&
          order.status != OrderStatus.held) {
        throw CommandRejected(
          RejectionCode.orderClosed,
          message: 'Order ${order.displayNumber} is ${order.status.value}.',
        );
      }
      _atTable(_assertOpen(order));
      _assertNoPayment(order, 'a part-paid table is not merged');
    }
    // One tax invoice per order (B14a): the source's request has nowhere to
    // go; the target's stays.
    if (source.taxInvoice != null) {
      throw CommandRejected(
        RejectionCode.taxInvoiceExists,
        message: 'The order being merged has a tax invoice requested.',
      );
    }

    for (final line in source.lines) {
      if (target.line(line.id) != null) {
        throw CommandRejected(
          RejectionCode.lineExists,
          message:
              'Order ${target.displayNumber} already has a line ${line.id}.',
        );
      }
    }
    for (final discount in source.discounts) {
      if (target.discount(discount.discountId) != null) {
        throw DiscountAppliedTwice(discount.discountId);
      }
      for (final applied in target.discounts) {
        if (applied.isBillLevel && discount.isBillLevel) {
          throw TooManyBillDiscounts([applied.discountId, discount.discountId]);
        }
      }
    }

    // In the order sent; at the same time, the target's first (PHP's stable
    // `usort`: Dart's `sort` is not stable, so the index breaks the tie).
    final joined = [...target.rounds, ...source.rounds];
    final sent = [for (var index = 0; index < joined.length; index++) index]
      ..sort((a, b) {
        final bySent = joined[a].sentAt.compareTo(joined[b].sentAt);
        return bySent != 0 ? bySent : a.compareTo(b);
      });
    final rounds = [for (final index in sent) joined[index]];

    final merged = _billed(
      target.copyWith(
        lines: [...target.lines, ...source.lines],
        discounts: [...target.discounts, ...source.discounts],
        rounds: rounds,
        guests: (target.guests ?? 0) + (source.guests ?? 0),
        seatedAt: _earlier(target.seatedAt, source.seatedAt),
        note: [target.note, source.note].where((note) => note != '').join('\n'),
        split: null,
        // One member per order: the target's, else the source's (a capture
        // moves with it).
        member: target.member ?? source.member,
      ),
      command.bill,
      envelope,
      context,
      flags,
    );

    return (
      merged.copyWith(
        flags: [...target.flags, ...flags],
        changedAt: envelope.occurredAt,
        revision: target.revision + 1,
      ),
      source.copyWith(
        status: source.status.transitionTo(OrderStatus.merged),
        lines: const [],
        discounts: const [],
        rounds: const [],
        split: null,
        member: null,
        bill: BillTotals.zero,
        serverBill: BillTotals.zero,
        billPrintedAt: null,
        billPrintedBy: null,
        mergedInto: target.id,
        closedAt: envelope.occurredAt,
        closedBy: envelope.staffId,
        changedAt: envelope.occurredAt,
        revision: source.revision + 1,
      ),
    );
  }

  /// A change to an order not yet closed, by [staff]: its status, or its
  /// ticket. Flags are added to [flags].
  static OrderDocument _change(
    OrderDocument order,
    OrderCommand command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
    SyncStaffMember staff,
  ) {
    if (order.status != OrderStatus.open && order.status != OrderStatus.held) {
      throw CommandRejected(
        RejectionCode.orderClosed,
        message: 'Order ${order.displayNumber} is ${order.status.value}.',
      );
    }

    return switch (command) {
      OrderHeld() => _hold(order, envelope),
      OrderResumed() => order.copyWith(
        status: order.status.transitionTo(OrderStatus.open),
        heldAt: null,
      ),
      final OrderCancelled command => _cancel(
        order,
        command,
        envelope,
        context,
        flags,
      ),
      final OrderVoided command => _void(
        order,
        command,
        envelope,
        context,
        flags,
        staff,
      ),
      OrderOpened() ||
      LinesAdded() ||
      LineChanged() ||
      LinesRemoved() ||
      OrderNoteSet() ||
      DiscountApplied() ||
      DiscountRemoved() ||
      OrderCompleted() ||
      RoundSent() ||
      OrderSeated() ||
      LineVoided() ||
      LinesTakeawaySet() ||
      BillPrinted() ||
      OrderMoved() ||
      SplitSet() ||
      SplitCleared() => _changeTicket(
        _assertOpen(order),
        command,
        envelope,
        context,
        flags,
        staff,
      ),
      PaymentTaken() ||
      ReceiptRequested() ||
      TaxInvoiceRequested() ||
      RefundCommand() ||
      MemberCommand() ||
      RoundStatusSet() ||
      RoundUncollected() ||
      OrdersMerged() => throw StateError(
        '${command.type} is applied before the order state is checked.',
      ),
    };
  }

  /// A round moved on the Queue (B12a), on an open, held or sold order; a
  /// cancelled, voided or merged one is off the board (`order_closed`).
  /// Forward only: a move to the round's status or behind it is accepted and
  /// changes nothing (another device was there first), a skip is applied.
  /// Reaching Ready or Collected serves the round's sent lines (a voided one
  /// stays voided). The Undo takes a collected round back to Ready, its lines
  /// still served; on a round at Ready it changes nothing, and before Ready
  /// it cannot apply (`illegal_transition`). The bill is unchanged.
  static OrderDocument _kitchen(
    OrderDocument order,
    OrderCommand command,
    CommandEnvelope envelope,
  ) {
    if (!order.status.hasKitchenRounds) {
      throw CommandRejected(
        RejectionCode.orderClosed,
        message: 'Order ${order.displayNumber} is ${order.status.value}.',
      );
    }
    final (roundId, to) = switch (command) {
      RoundStatusSet(:final roundId, :final status) => (roundId, status),
      RoundUncollected(:final roundId) => (roundId, null),
      _ => throw StateError('${command.type} is not a kitchen move.'),
    };
    final round =
        order.kitchenRound(roundId) ??
        (throw CommandRejected(
          RejectionCode.roundNotFound,
          message: 'Order ${order.displayNumber} has no round $roundId.',
        ));

    if (to == null) {
      if (!round.status.isServed) {
        throw IllegalTransition(round.status, RoundStatus.ready);
      }
      if (round.status == RoundStatus.ready) return order;
      return _withRound(
        order,
        round.moved(RoundStatus.ready, envelope.occurredAt),
      );
    }

    if (!to.isAfter(round.status)) return order;
    final serves = to.isServed && !round.status.isServed;
    return _withRound(
      serves
          ? order.copyWith(
              lines: order.lines
                  .map(
                    (line) =>
                        line.roundId == round.id &&
                            line.status == LineStatus.sent
                        ? line.served()
                        : line,
                  )
                  .toList(),
            )
          : order,
      round.moved(to, envelope.occurredAt),
    );
  }

  /// [order] with [round] in place of the one of its ID.
  static OrderDocument _withRound(OrderDocument order, Round round) =>
      order.copyWith(
        rounds: order.rounds
            .map((each) => each.id == round.id ? round : each)
            .toList(),
      );

  /// The order's member or capture set, replacing the last, or dropped (B11).
  /// The bill is unchanged.
  static OrderDocument _member(
    OrderDocument order,
    MemberCommand command,
    CommandEnvelope envelope,
    ReducerContext context,
  ) {
    final sold = order.status.isSold;
    if (!sold &&
        order.status != OrderStatus.open &&
        order.status != OrderStatus.held) {
      throw CommandRejected(
        RejectionCode.orderClosed,
        message: 'Order ${order.displayNumber} is ${order.status.value}.',
      );
    }
    final closedOn = order.closedBusinessDate;
    if (sold && closedOn != null && context.dayClosed(closedOn)) {
      throw CommandRejected(
        RejectionCode.memberWindowClosed,
        message:
            "Order ${order.displayNumber}'s business day $closedOn is closed.",
      );
    }

    OrderMember set({String? memberId}) => OrderMember(
      memberId: memberId,
      captured: memberId == null,
      commandId: envelope.commandId,
      linkedAt: envelope.occurredAt,
      linkedBy: envelope.staffId,
    );

    switch (command) {
      case MemberLinked(:final memberId):
        return order.copyWith(member: set(memberId: memberId));
      case MemberCaptured():
        return order.copyWith(member: set());
      case MemberUnlinked():
        if (order.member == null) {
          throw CommandRejected(
            RejectionCode.memberNotLinked,
            message: 'Order ${order.displayNumber} has no member.',
          );
        }
        return order.copyWith(member: null);
    }
  }

  /// A walk-in order put aside. A table's order is not held.
  static OrderDocument _hold(OrderDocument order, CommandEnvelope envelope) {
    if (order.tableId != null) {
      throw CommandRejected(
        RejectionCode.orderAtTable,
        message:
            'Order ${order.displayNumber} is at a table: its order is not '
            'held.',
      );
    }

    return order.copyWith(
      status: order.status.transitionTo(OrderStatus.held),
      heldAt: envelope.occurredAt,
    );
  }

  static OrderDocument _cancel(
    OrderDocument order,
    OrderCancelled command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    _assertNoPayment(order, 'refund it instead');
    flags.addAll(_dayClosed(order, command.businessDate, envelope, context));

    // Lines the kitchen has (sent or served): cancelled all the same, as the
    // till did it, and flagged: it should have been voided with a manager's
    // approval.
    final sent = [
      for (final line in order.lines)
        if (line.status == LineStatus.sent || line.status == LineStatus.served)
          line.id,
    ];
    if (sent.isNotEmpty) {
      flags.add(
        Flag(FlagCode.sentLinesCancelled, {
          'line_ids': sent,
        }, envelope.commandId),
      );
    }

    return order.copyWith(
      status: order.status.transitionTo(OrderStatus.cancelled),
      closedBusinessDate: command.businessDate,
      cancelReason: command.reason,
      closedAt: envelope.occurredAt,
      closedBy: envelope.staffId,
    );
  }

  /// An unpaid open order closed because the kitchen has it (B8), with the
  /// manager's `void_unpaid_order`: without it, flagged. A held order is
  /// cancelled, not voided (B2's machine); a paid one is refunded.
  static OrderDocument _void(
    OrderDocument order,
    OrderVoided command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
    SyncStaffMember staff,
  ) {
    _assertNoPayment(order, 'refund it instead');
    final status = order.status.transitionTo(OrderStatus.voided);
    flags.addAll([
      ...StaffChecks.approvalMissing(
        staff,
        envelope,
        Permission.voidUnpaidOrder,
      ),
      ..._dayClosed(order, command.businessDate, envelope, context),
    ]);

    return order.copyWith(
      status: status,
      closedBusinessDate: command.businessDate,
      voidReason: command.reason,
      closedAt: envelope.occurredAt,
      closedBy: envelope.staffId,
    );
  }

  /// A change at the till: the note, lines, discounts, the split, kitchen
  /// rounds, the table's bill and seat, or completing it. Flags for what the
  /// catalogue disagrees with are added to [flags].
  static OrderDocument _changeTicket(
    OrderDocument order,
    OrderCommand command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
    SyncStaffMember staff,
  ) {
    if (command is OrderNoteSet) return order.copyWith(note: command.note);
    if (command is OrderCompleted) {
      return _complete(order, command, envelope, context, flags);
    }
    // Commands that leave the bill as it is: a part-paid table still sends,
    // prints and moves, and a paid takeaway sends its round (B12a).
    if (command is RoundSent) {
      return _sendRound(order, command, envelope, context);
    }
    if (command is BillPrinted) {
      return _atTable(order).copyWith(
        billPrintedAt: envelope.occurredAt,
        billPrintedBy: envelope.staffId,
      );
    }
    if (command is OrderMoved) {
      return _move(order, command, envelope, context, flags);
    }

    // The rest change the bill or its split, which a payment has settled (in
    // part): refused, never merged (ADR-050).
    _assertNoPayment(order, 'its lines, discounts and split are fixed');

    if (command is SplitSet) {
      return _setSplit(order, command, envelope, context, flags);
    }
    if (command is SplitCleared) return _clearSplit(order, command);

    final (changed, sold) = switch (command) {
      final LinesAdded command => (
        _addLines(order, command, envelope, context, flags),
        command.bill,
      ),
      final LineChanged command => (
        _changeLine(order, command, envelope, context, flags),
        command.bill,
      ),
      final LinesRemoved command => (
        _removeLines(order, command),
        command.bill,
      ),
      final DiscountApplied command => (
        _applyDiscount(order, command, envelope, context, flags),
        command.bill,
      ),
      final DiscountRemoved command => (
        _removeDiscount(order, command),
        command.bill,
      ),
      final LineVoided command => (
        _voidLine(order, command, envelope, flags, staff),
        command.bill,
      ),
      final LinesTakeawaySet command => (
        _setTakeaway(order, command),
        command.bill,
      ),
      final OrderSeated command => (
        _seat(order, command, envelope, context, flags),
        command.bill,
      ),
      _ => throw StateError('OrderReducer does not apply ${command.type}.'),
    };

    // Any change to the bill drops the split: its parts point at the bill as
    // it was.
    return _billed(
      changed.copyWith(split: null),
      sold,
      envelope,
      context,
      flags,
    );
  }

  static OrderDocument _open(
    OrderOpened command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    final terminal = context.terminal;
    final practice = command.trainingSessionId != null;
    final tableId = command.tableId;
    final table = tableId == null ? null : _table(context, tableId);
    final duplicate = context.orderNumbered(
      terminal.counterId,
      command.businessDate,
      command.number,
      command.orderId,
    );

    return OrderDocument(
      id: command.orderId,
      outletId: terminal.outletId,
      counterId: terminal.counterId,
      deviceId: terminal.deviceId,
      type: command.orderType,
      number: command.number,
      displayNumber: (practice ? practiceNumber : displayNumber)(
        context.outletSettings.orderNumberPrefix,
        terminal.counterNumber,
        command.number,
      ),
      businessDate: command.businessDate,
      closedBusinessDate: null,
      status: OrderStatus.open,
      note: '',
      lines: const [],
      discounts: const [],
      payments: const [],
      bill: BillTotals.zero,
      serverBill: BillTotals.zero,
      flags: [
        ...flags,
        if (duplicate != null)
          Flag(FlagCode.numberDuplicate, {
            'number': command.number,
            'order_id': duplicate,
          }, envelope.commandId),
        if (!practice)
          ...StaffChecks.dayClosed(command.businessDate, envelope, context),
        if (table != null && !practice)
          ..._tableFlags(table, command.orderId, envelope, context),
      ],
      cancelReason: null,
      voidReason: null,
      receiptToken: null,
      receipts: const [],
      refunds: const [],
      split: null,
      tableId: command.tableId,
      guests: command.guests,
      seatedAt: command.tableId == null ? null : envelope.occurredAt,
      rounds: const [],
      billPrintedAt: null,
      billPrintedBy: null,
      mergedInto: null,
      member: null,
      taxInvoice: null,
      trainingSessionId: command.trainingSessionId,
      openedBy: envelope.staffId,
      openedAt: envelope.occurredAt,
      heldAt: null,
      closedAt: null,
      closedBy: null,
      changedAt: envelope.occurredAt,
      revision: 1,
    );
  }

  /// `{prefix}{counter}-{number:04}`: `T1-0421` (the backend's
  /// `OrderNumber::format`).
  static String displayNumber(String prefix, int counterNumber, int number) =>
      '$prefix$counterNumber-${number.toString().padLeft(4, '0')}';

  /// A practice order's number, in its own series: `TR-T1-0001`.
  static String practiceNumber(String prefix, int counterNumber, int number) =>
      'TR-${displayNumber(prefix, counterNumber, number)}';

  static OrderDocument _addLines(
    OrderDocument order,
    LinesAdded command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    var lines = order.lines;

    for (final added in command.lines) {
      if (order.line(added.lineId) != null) {
        throw CommandRejected(
          RejectionCode.lineExists,
          message:
              'Order ${order.displayNumber} already has a line '
              '${added.lineId}.',
        );
      }

      final item = _item(context, added.itemId);
      final String lineId;
      (lines, lineId) = _added(order, lines, added.toOrderLine());
      // On the line the order has: a merged line is the one it merged into.
      flags
        ..addAll(_itemFlags(added, lineId, item, envelope))
        ..addAll(_optionFlags(lineId, added.options, item, envelope));
    }

    return order.copyWith(lines: lines);
  }

  /// The lines with [line] merged into the first like unsent one, or added at
  /// the end; and the ID of the line it is in.
  static (List<OrderLine>, String) _added(
    OrderDocument order,
    List<OrderLine> lines,
    OrderLine line,
  ) {
    if (order.mergesLines) {
      for (var index = 0; index < lines.length; index++) {
        final existing = lines[index];
        if (existing.canMergeWith(line)) {
          return (
            [
              ...lines.take(index),
              existing.copyWith(quantity: existing.quantity + line.quantity),
              ...lines.skip(index + 1),
            ],
            existing.id,
          );
        }
      }
    }

    return ([...lines, line], line.id);
  }

  static OrderDocument _changeLine(
    OrderDocument order,
    LineChanged command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    final line = _unsentLine(order, command.lineId);
    final item = _item(context, line.itemId);
    flags.addAll(_optionFlags(line.id, command.options, item, envelope));
    final changed = line.copyWith(
      quantity: command.quantity,
      options: command.options,
      note: command.note,
      takeaway: command.takeaway,
    );

    return order.copyWith(
      lines: [
        for (final each in order.lines)
          if (each.id == line.id) changed else each,
      ],
    );
  }

  static OrderDocument _removeLines(OrderDocument order, LinesRemoved command) {
    for (final lineId in command.lineIds) {
      _unsentLine(order, lineId);
    }

    return order.copyWith(
      lines: [
        for (final line in order.lines)
          if (!command.lineIds.contains(line.id)) line,
      ],
    );
  }

  /// The order with the device's bill, and the server's working of its lines
  /// and discounts (with what each discount takes, and from which line);
  /// flagged when the two bills differ.
  static OrderDocument _billed(
    OrderDocument order,
    BillTotals sold,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    final bill = _calculate(order, context);
    final calculated = BillTotals.of(bill);

    if (sold != calculated) {
      flags.add(
        Flag(FlagCode.billDiffers, {
          'sold': sold.toJson(),
          'calculated': calculated.toJson(),
        }, envelope.commandId),
      );
    }

    return order.copyWith(
      bill: sold,
      serverBill: calculated,
      // A changed bill is no longer the one printed: the table leaves its
      // Bill state.
      billPrintedAt: null,
      billPrintedBy: null,
      // The bill lists the discounts in the order given.
      discounts: [
        for (var index = 0; index < order.discounts.length; index++)
          order.discounts[index].taking(
            bill.discounts[index].amount,
            bill.discounts[index].lineId,
          ),
      ],
    );
  }

  /// A catalogue discount on the order, as the device sold it. What cannot
  /// apply is refused: a discount the catalogue never had, the same one
  /// twice, a second bill discount, an item discount on a line that is not
  /// there, is of another category or has one already. Its eligibility now
  /// is flagged ([_discountFlags]).
  static OrderDocument _applyDiscount(
    OrderDocument order,
    DiscountApplied command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    final catalog =
        context.discount(command.discountId) ??
        (throw CommandRejected(
          RejectionCode.discountNotFound,
          message: 'There is no discount ${command.discountId}.',
        ));
    final discount = command.terms.toDiscount(command.discountId);

    if (order.discount(command.discountId) != null) {
      throw DiscountAppliedTwice(command.discountId);
    }
    for (final applied in order.discounts) {
      if (applied.isBillLevel && discount.level == DiscountLevel.bill) {
        throw TooManyBillDiscounts([applied.discountId, command.discountId]);
      }
    }

    var lines = order.lines;
    if (command.lineId case final lineId?) {
      final line =
          order.line(lineId) ??
          (throw CommandRejected(
            RejectionCode.lineNotFound,
            message: 'Order ${order.displayNumber} has no line $lineId.',
          ));
      if (line.status == LineStatus.voided) {
        throw CommandRejected(
          RejectionCode.lineVoided,
          message: 'Line ${line.id} is voided.',
        );
      }
      if (line.categoryId != command.terms.categoryId) {
        throw DiscountNotEligible(
          discountId: command.discountId,
          discountCategoryId: command.terms.categoryId,
          lineId: line.id,
          lineCategoryId: line.categoryId,
        );
      }
      if (line.discountId case final other?) {
        throw CommandRejected(
          RejectionCode.lineHasDiscount,
          message: 'Line ${line.id} has discount $other.',
        );
      }
      lines = [
        for (final each in lines)
          if (each.id == line.id) each.pinnedTo(command.discountId) else each,
      ];
    }

    final staff = StaffChecks.actor(envelope, context);
    flags.addAll(_discountFlags(command, catalog, envelope, context, staff));

    return order.copyWith(
      lines: lines,
      discounts: [
        ...order.discounts,
        OrderDiscount(
          discountId: command.discountId,
          code: command.code,
          name: command.name,
          terms: command.terms,
          taken: Money.zero,
          lineId: null,
        ),
      ],
    );
  }

  /// What the server's catalogue says now of a discount the till applied:
  /// deactivated, other terms, not offered on the day (in the outlet's
  /// time), or applied without the manager's approval it needs (a staff
  /// member whose role holds the permission needs none).
  static List<Flag> _discountFlags(
    DiscountApplied command,
    CatalogDiscount catalog,
    CommandEnvelope envelope,
    ReducerContext context,
    SyncStaffMember staff,
  ) {
    final about = {'discount_id': command.discountId};
    final day = OutletTime.weekday(
      envelope.occurredAt,
      context.outletSettings.timezone,
    );

    return [
      if (!catalog.active)
        Flag(FlagCode.discountInactive, about, envelope.commandId),
      if (command.terms != catalog.terms)
        Flag(FlagCode.discountDiffers, {
          ...about,
          'sold': command.terms.toJson(),
          'catalog': catalog.terms.toJson(),
        }, envelope.commandId),
      if (!catalog.isOfferedOn(day))
        Flag(FlagCode.discountNotOffered, {
          ...about,
          'day': day,
          'days': catalog.days,
        }, envelope.commandId),
      if (catalog.requiresPermission case final required?)
        ...StaffChecks.approvalMissing(staff, envelope, required),
    ];
  }

  static OrderDocument _removeDiscount(
    OrderDocument order,
    DiscountRemoved command,
  ) {
    if (order.discount(command.discountId) == null) {
      throw CommandRejected(
        RejectionCode.discountNotApplied,
        message:
            'Order ${order.displayNumber} has no discount '
            '${command.discountId}.',
      );
    }

    return order.copyWith(
      lines: [
        for (final line in order.lines)
          if (line.discountId == command.discountId)
            line.pinnedTo(null)
          else
            line,
      ],
      discounts: [
        for (final discount in order.discounts)
          if (discount.discountId != command.discountId) discount,
      ],
    );
  }

  /// A payment, as the device took it, on the order whatever its state: the
  /// money has moved. One on an order another device has since completed or
  /// cancelled is kept and flagged, the order's state unchanged; one on a
  /// held order is kept as on an open one. Only the same payment twice is
  /// refused. Its cash rounding is checked against the outlet's rule, and
  /// cash with no drawer open at the counter is flagged. On a split bill it
  /// names its part: one the split does not have, or more than the part has
  /// left, is flagged. Its e-receipt token, taken already, is flagged and
  /// dropped. Its provider, a code the catalogue's tender options do not
  /// offer as the device's outlet has them, is flagged and kept with the
  /// name as sold (B4b).
  static OrderDocument _takePayment(
    OrderDocument order,
    PaymentTaken command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    if (order.payment(command.paymentId) != null) {
      throw CommandRejected(
        RejectionCode.paymentExists,
        message:
            'Order ${order.displayNumber} has a payment ${command.paymentId}.',
      );
    }

    final cash = command.tender.isCash;
    final rounding = cash && context.outletSettings.cashRounding
        ? CashRounding.toFiveSen(command.amount).adjustment
        : Money.zero;

    final settled = order.settled + command.amount;
    final closed = switch (order.status) {
      OrderStatus.completed ||
      OrderStatus.partiallyRefunded ||
      OrderStatus.refunded => FlagCode.paymentAfterCompletion,
      OrderStatus.cancelled ||
      OrderStatus.voided ||
      OrderStatus.merged => FlagCode.paymentOnCancelledOrder,
      OrderStatus.open || OrderStatus.held => null,
    };
    if (closed != null) {
      flags.add(
        Flag(closed, {
          'payment_id': command.paymentId,
          'status': order.status.value,
          'total': order.bill.total.sen,
          'settled': settled.sen,
        }, envelope.commandId),
      );
    }

    final counterId = context.terminal.counterId;
    // A practice order's cash goes in and out of no drawer.
    final filed = cash && !_isPractice(order);
    final drawer = filed ? context.openDrawer(counterId) : null;
    if (filed && drawer == null) {
      flags.add(
        Flag(FlagCode.cashWithoutDrawer, {
          'payment_id': command.paymentId,
          'counter_id': counterId,
        }, envelope.commandId),
      );
    }
    flags.addAll(
      _dayClosed(order, command.businessDate, envelope, context, {
        'payment_id': command.paymentId,
      }),
    );

    if (command.rounding != rounding) {
      flags.add(
        Flag(FlagCode.roundingDiffers, {
          'payment_id': command.paymentId,
          'sold': command.rounding.sen,
          'calculated': rounding.sen,
        }, envelope.commandId),
      );
    }

    if (command.provider case final provider?) {
      if (_providerFlag(command, provider, context) case final flag?) {
        flags.add(Flag(flag.$1, flag.$2, envelope.commandId));
      }
    }

    if (command.partId case final partId?) {
      final part = order.split?.part(partId);
      final about = {'payment_id': command.paymentId, 'part_id': partId};
      if (part == null) {
        flags.add(Flag(FlagCode.splitPartUnknown, about, envelope.commandId));
      } else {
        final left = (part.amount - order.partPaid(part.id)).max(Money.zero);
        if (command.amount > left) {
          flags.add(
            Flag(FlagCode.splitPartOverpaid, {
              ...about,
              'amount': command.amount.sen,
              'left': left.sen,
            }, envelope.commandId),
          );
        }
      }
    }

    var token = command.receiptToken;
    if (token != null && _receiptTokenTaken(order, token, context)) {
      flags.add(
        Flag(FlagCode.receiptTokenTaken, {
          'receipt_token': token,
          'payment_id': command.paymentId,
        }, envelope.commandId),
      );
      token = null;
    }

    return order.copyWith(
      payments: [
        ...order.payments,
        Payment(
          id: command.paymentId,
          tender: command.tender,
          amount: command.amount,
          rounding: command.rounding,
          received: command.received,
          offline: command.offline,
          reason: command.reason,
          provider: command.provider,
          providerName: command.providerName,
          approvalCode: command.approvalCode,
          traceNumber: command.traceNumber,
          reference: command.reference,
          staffId: envelope.staffId,
          takenAt: envelope.occurredAt,
          businessDate: command.businessDate,
          counterId: counterId,
          drawerSessionId: drawer,
          partId: command.partId,
          receiptToken: token,
        ),
      ],
    );
  }

  /// Whether another order, this order or one of its payments has the
  /// e-receipt token already.
  static bool _receiptTokenTaken(
    OrderDocument order,
    String token,
    ReducerContext context,
  ) =>
      order.receiptToken == token ||
      context.receiptTokenTaken(token, order.id) ||
      order.payments.any((payment) => payment.receiptToken == token);

  /// The order paid and completed, with the device's last bill (checked as
  /// every bill is) and its e-receipt token. Money held that does not settle
  /// the total (payments less what was paid back at the checkout) is
  /// flagged, never refused: the customer has left.
  static OrderDocument _complete(
    OrderDocument order,
    OrderCompleted command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    String? token = command.receiptToken;
    if (_receiptTokenTaken(order, command.receiptToken, context)) {
      flags.add(
        Flag(FlagCode.receiptTokenTaken, {
          'receipt_token': command.receiptToken,
        }, envelope.commandId),
      );
      token = null;
    }

    final billed = _billed(order, command.bill, envelope, context, flags);
    flags.addAll(_dayClosed(order, command.businessDate, envelope, context));
    final total = command.bill.total;
    final settled = order.settledNet;
    final detail = {'total': total.sen, 'settled': settled.sen};

    if (settled < total) {
      flags.add(
        Flag(FlagCode.underpaid, {
          ...detail,
          'short': (total - settled).sen,
        }, envelope.commandId),
      );
    } else if (settled > total) {
      flags.add(
        Flag(FlagCode.overpaid, {
          ...detail,
          'over': (settled - total).sen,
        }, envelope.commandId),
      );
    }

    return billed.copyWith(
      status: order.status.transitionTo(OrderStatus.completed),
      closedBusinessDate: command.businessDate,
      receiptToken: token,
      closedAt: envelope.occurredAt,
      closedBy: envelope.staffId,
    );
  }

  /// A receipt asked for: the order's own, of a paid order only (completed,
  /// or refunded since); or one payment's (a split part's), of a payment the
  /// order has, whatever its state.
  static OrderDocument _receiptRequested(
    OrderDocument order,
    ReceiptRequested command,
    CommandEnvelope envelope,
  ) {
    if (command.paymentId case final paymentId?) {
      if (order.payment(paymentId) == null) {
        throw CommandRejected(
          RejectionCode.paymentNotFound,
          message: 'Order ${order.displayNumber} has no payment $paymentId.',
        );
      }
    } else if (order.status != OrderStatus.completed &&
        order.status != OrderStatus.partiallyRefunded &&
        order.status != OrderStatus.refunded) {
      throw CommandRejected(
        RejectionCode.orderNotCompleted,
        message:
            'Order ${order.displayNumber} is ${order.status.value}: its '
            'receipt is for a paid order.',
      );
    }

    return order.copyWith(
      receipts: [
        ...order.receipts,
        ReceiptRequest(
          kind: command.kind,
          staffId: envelope.staffId,
          requestedAt: envelope.occurredAt,
          commandId: envelope.commandId,
          paymentId: command.paymentId,
        ),
      ],
    );
  }

  /// Unsent lines sent to the kitchen as a new round, new on the Queue: a
  /// table's (Send), or a takeaway's, with its payment (B12a).
  /// A full tax invoice asked for (B14a): on an open, held, completed or
  /// partly refunded order, once. A cancelled, voided, merged or wholly
  /// refunded order has nothing left to invoice (`order_closed`); a second
  /// request goes through the Back Office (`tax_invoice_exists`). Not refused
  /// after the business day closes: an invoice is not a sale. It needs
  /// `issue_tax_invoice`: without it or an approval for it, applied and
  /// flagged `approval_missing`. The approver is kept only when the approval
  /// is for it.
  static OrderDocument _taxInvoiceRequested(
    OrderDocument order,
    TaxInvoiceRequested command,
    CommandEnvelope envelope,
    List<Flag> flags,
    SyncStaffMember staff,
  ) {
    const invoiceable = {
      OrderStatus.open,
      OrderStatus.held,
      OrderStatus.completed,
      OrderStatus.partiallyRefunded,
    };
    if (!invoiceable.contains(order.status)) {
      throw CommandRejected(
        RejectionCode.orderClosed,
        message:
            'Order ${order.displayNumber} is ${order.status.value}: nothing '
            'is left to invoice.',
      );
    }
    if (order.taxInvoice != null) {
      throw CommandRejected(
        RejectionCode.taxInvoiceExists,
        message:
            'Order ${order.displayNumber} has a tax invoice requested '
            'already.',
      );
    }

    flags.addAll(
      StaffChecks.approvalMissing(staff, envelope, Permission.issueTaxInvoice),
    );
    final approval = envelope.approval;

    return order.copyWith(
      taxInvoice: OrderTaxInvoice(
        id: command.taxInvoiceId,
        requestedAt: envelope.occurredAt,
        requestedBy: envelope.staffId,
        approvedBy: approval?.permission == Permission.issueTaxInvoice
            ? approval!.staffId
            : null,
      ),
    );
  }

  /// Units of a paid order's lines refunded (B8), as the device made the
  /// refund. Refused: an order not paid, the same refund twice, a line or
  /// payment the order does not have, more units than are left of a line,
  /// more from a payment than it has left to pay back, or a tender the
  /// payment cannot go back by. The rest is the device's and stands: figures
  /// other than the server's working of the lines' share
  /// ([RefundCalculator.sale]), parts other than the rule's (cash first),
  /// cash rounding and a missing approval are flagged. Its cash comes out of
  /// the counter's open drawer. The order is refunded once every unit is.
  static OrderDocument _refundSale(
    OrderDocument order,
    OrderRefunded command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
    SyncStaffMember staff,
  ) {
    if (order.status != OrderStatus.completed &&
        order.status != OrderStatus.partiallyRefunded &&
        order.status != OrderStatus.refunded) {
      throw CommandRejected(
        RejectionCode.orderNotCompleted,
        message:
            'Order ${order.displayNumber} is ${order.status.value}: a refund '
            'is of a paid order.',
      );
    }
    _assertNewRefund(order, command.refundId);

    // Each charged line's units, and those refunded before this refund and
    // with it.
    final quantities = {
      for (final line in order.lines)
        if (line.status.isCharged) line.id: line.quantity,
    };
    final before = {
      for (final lineId in quantities.keys) lineId: order.refundedUnits(lineId),
    };
    final after = {...before};

    for (final refunded in command.lines) {
      if (order.line(refunded.lineId) == null) {
        throw CommandRejected(
          RejectionCode.lineNotFound,
          message:
              'Order ${order.displayNumber} has no line ${refunded.lineId}.',
        );
      }

      final left =
          (quantities[refunded.lineId] ?? 0) - (before[refunded.lineId] ?? 0);
      if (refunded.quantity > left) {
        throw CommandRejected(
          RejectionCode.refundExceedsPaid,
          message:
              'Line ${refunded.lineId} has $left left to refund, not '
              '${refunded.quantity}.',
        );
      }
      after[refunded.lineId] =
          (after[refunded.lineId] ?? 0) + refunded.quantity;
    }

    final left = _assertParts(order, command.parts);
    final whole = quantities.entries.every(
      (line) => after[line.key] == line.value,
    );
    final status = order.status.transitionTo(
      whole ? OrderStatus.refunded : OrderStatus.partiallyRefunded,
    );

    final calculated = RefundCalculator.sale(
      _calculate(order, context),
      order.bill,
      quantities,
      before,
      after,
    );
    if (command.bill != calculated) {
      flags.add(
        Flag(FlagCode.refundDiffers, {
          'refund_id': command.refundId,
          'sold': command.bill.toJson(),
          'calculated': calculated.toJson(),
        }, envelope.commandId),
      );
    }

    final rule = RefundCalculator.tenders(
      command.bill.total,
      order.payments,
      left,
    );
    final sold = {
      for (final part in command.parts) part.paymentId: part.amount,
    };
    if (!_sameAmounts(sold, rule)) {
      flags.add(
        Flag(FlagCode.refundTendersDiffer, {
          'refund_id': command.refundId,
          'sold': _amounts(sold),
          'calculated': _amounts(rule),
        }, envelope.commandId),
      );
    }

    final refund = _refund(
      order,
      command,
      RefundKind.sale,
      command.lines,
      command.bill,
      envelope,
      context,
      flags,
      staff,
    );

    return order.copyWith(status: status, refunds: [...order.refunds, refund]);
  }

  /// One payment paid back, with no lines: at the checkout of an open or
  /// held order (B10: a split part paid back, and the guest pays again), or
  /// money a closed order did not need (B8), such as a payment taken after
  /// another device completed or cancelled it. Refused as a sale's refund
  /// is. On a closed order, paying back more than it holds beyond its sale is
  /// flagged; an open order has settled nothing yet, so there is no excess to
  /// measure. The order's state is unchanged.
  static OrderDocument _refundPayment(
    OrderDocument order,
    PaymentRefunded command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
    SyncStaffMember staff,
  ) {
    _assertNewRefund(order, command.refundId);
    _assertParts(order, command.parts);

    if (order.status != OrderStatus.open && order.status != OrderStatus.held) {
      // What the closed order holds beyond its sale: its payments, less what
      // was paid back, less the sale still owed.
      final owed = switch (order.status) {
        OrderStatus.cancelled ||
        OrderStatus.voided ||
        OrderStatus.merged => Money.zero,
        _ =>
          (order.bill.total -
                  Money.sum([
                    for (final refund in order.refunds)
                      refund.bill?.total ?? Money.zero,
                  ]))
              .max(Money.zero),
      };
      final excess = (order.settledNet - owed).max(Money.zero);
      if (command.part.amount > excess) {
        flags.add(
          Flag(FlagCode.refundBeyondExcess, {
            'refund_id': command.refundId,
            'payment_id': command.part.paymentId,
            'amount': command.part.amount.sen,
            'excess': excess.sen,
          }, envelope.commandId),
        );
      }
    }

    final refund = _refund(
      order,
      command,
      RefundKind.payment,
      const [],
      null,
      envelope,
      context,
      flags,
      staff,
    );

    return order.copyWith(refunds: [...order.refunds, refund]);
  }

  /// The refund as made at the device's counter: its cash out of the
  /// counter's open drawer, flagged with none open; each cash part's rounding
  /// checked against the outlet's rule; without the manager's `refund`,
  /// flagged; on a closed business day, flagged.
  static Refund _refund(
    OrderDocument order,
    RefundCommand command,
    RefundKind kind,
    List<RefundedLine> lines,
    BillTotals? bill,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
    SyncStaffMember staff,
  ) {
    for (final part in command.parts) {
      final rounding = part.tender.isCash && context.outletSettings.cashRounding
          ? CashRounding.toFiveSen(part.amount).adjustment
          : Money.zero;

      if (part.rounding != rounding) {
        flags.add(
          Flag(FlagCode.roundingDiffers, {
            'refund_id': command.refundId,
            'payment_id': part.paymentId,
            'sold': part.rounding.sen,
            'calculated': rounding.sen,
          }, envelope.commandId),
        );
      }
    }
    flags.addAll(
      StaffChecks.approvalMissing(staff, envelope, Permission.refund),
    );

    final counterId = context.terminal.counterId;
    final cash = command.parts.any((part) => part.tender.isCash);
    // A practice order's cash goes in and out of no drawer.
    final filed = cash && !_isPractice(order);
    final drawer = filed ? context.openDrawer(counterId) : null;
    if (filed && drawer == null) {
      flags.add(
        Flag(FlagCode.cashWithoutDrawer, {
          'refund_id': command.refundId,
          'counter_id': counterId,
        }, envelope.commandId),
      );
    }
    flags.addAll(
      _dayClosed(order, command.businessDate, envelope, context, {
        'refund_id': command.refundId,
      }),
    );

    return Refund(
      id: command.refundId,
      kind: kind,
      lines: lines,
      bill: bill,
      parts: command.parts,
      reason: command.reason,
      staffId: envelope.staffId,
      approvedBy: envelope.approval?.staffId,
      refundedAt: envelope.occurredAt,
      businessDate: command.businessDate,
      counterId: counterId,
      drawerSessionId: drawer,
      commandId: envelope.commandId,
    );
  }

  static void _assertNewRefund(OrderDocument order, String refundId) {
    if (order.refund(refundId) != null) {
      throw CommandRejected(
        RejectionCode.refundExists,
        message: 'Order ${order.displayNumber} has a refund $refundId.',
      );
    }
  }

  /// Each part against a payment of the order, by its tender or in cash, and
  /// within what it has left to pay back. Answers what each of the order's
  /// payments had left to pay back before the refund, by ID.
  static Map<String, Money> _assertParts(
    OrderDocument order,
    List<RefundPart> parts,
  ) {
    final left = {
      for (final payment in order.payments)
        payment.id: order.leftToRefund(payment),
    };

    for (final part in parts) {
      final payment =
          order.payment(part.paymentId) ??
          (throw CommandRejected(
            RejectionCode.paymentNotFound,
            message:
                'Order ${order.displayNumber} has no payment '
                '${part.paymentId}.',
          ));

      if (part.tender != payment.tender && !part.tender.isCash) {
        throw CommandRejected(
          RejectionCode.refundTenderInvalid,
          message:
              'Payment ${payment.id} was ${payment.tender.value}: it goes '
              'back by ${payment.tender.value} or in cash, not by '
              '${part.tender.value}.',
        );
      }
      final paymentLeft = left[payment.id]!;
      if (part.amount > paymentLeft) {
        throw CommandRejected(
          RejectionCode.refundExceedsPaid,
          message:
              'Payment ${payment.id} has ${paymentLeft.sen} sen left to pay '
              'back, not ${part.amount.sen}.',
        );
      }
    }
    return left;
  }

  static bool _sameAmounts(Map<String, Money> a, Map<String, Money> b) =>
      a.length == b.length &&
      a.entries.every((entry) => b[entry.key] == entry.value);

  static List<Map<String, Object?>> _amounts(Map<String, Money> amounts) => [
    for (final MapEntry(key: paymentId, value: amount) in amounts.entries)
      {'payment_id': paymentId, 'amount': amount.sen},
  ];

  /// The server's working of the order's lines and discounts, with the
  /// outlet's charges now.
  static Bill _calculate(OrderDocument order, ReducerContext context) =>
      order.billAt(context.outletSettings.charges);

  /// The bill split as the device set it (B10), replacing any split: each
  /// part's amount fixed now (C8). A check's lines are the order's and on the
  /// bill; [SplitCalculator] refuses what it cannot split, and the parts must
  /// add up to the order's bill, each above zero. The device's parts stand;
  /// parts other than the server's working are flagged `split_differs`. A
  /// split by amount sets no parts.
  static OrderDocument _setSplit(
    OrderDocument order,
    SplitSet command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    for (final part in command.parts) {
      for (final share in part.lines) {
        final line =
            order.line(share.lineId) ??
            (throw CommandRejected(
              RejectionCode.lineNotFound,
              message:
                  'Order ${order.displayNumber} has no line ${share.lineId}.',
            ));
        if (line.status == LineStatus.voided) {
          throw CommandRejected(
            RejectionCode.lineVoided,
            message: 'Line ${line.id} is voided: it is on no check.',
          );
        }
      }
    }

    final working = switch (command.mode) {
      SplitMode.equal => _equalParts(order, command),
      SplitMode.item => _checks(order, command, context),
      SplitMode.amount => const <SplitPart>[],
    };
    if (command.mode != SplitMode.amount) {
      // For its refusals: the amounts are the command's own.
      SplitCalculator.byAmount(order.bill.total, [
        for (final part in command.parts) part.amount,
      ]);
    }

    final sold = [for (final part in command.parts) part.toJson()];
    final calculated = [for (final part in working) part.toJson()];
    // Compared as the document writes them, their order included.
    if (jsonEncode(sold) != jsonEncode(calculated)) {
      flags.add(
        Flag(FlagCode.splitDiffers, {
          'split_id': command.splitId,
          'sold': sold,
          'calculated': calculated,
        }, envelope.commandId),
      );
    }

    return order.copyWith(
      split: OrderSplit(
        id: command.splitId,
        mode: command.mode,
        parts: command.parts,
        setAt: envelope.occurredAt,
        setBy: envelope.staffId,
      ),
    );
  }

  /// The equal parts the server works out of the order's bill: the even
  /// share, the last taking the sen left (C8).
  static List<SplitPart> _equalParts(OrderDocument order, SplitSet command) {
    final parts = command.parts;
    final amounts = SplitCalculator.equally(order.bill.total, parts.length);
    return [
      for (final (index, part) in parts.indexed)
        SplitPart(
          id: part.id,
          amount: amounts[index],
          lines: const [],
          bill: null,
        ),
    ];
  }

  /// The checks the server works out of its own bill with the device's
  /// weights: each check's amount, bill and line figures, its lines in the
  /// order the device gave them.
  static List<SplitPart> _checks(
    OrderDocument order,
    SplitSet command,
    ReducerContext context,
  ) {
    final parts = command.parts;
    final checks = SplitCalculator.byItem(
      _calculate(order, context),
      [for (final part in parts) part.id],
      [
        for (final part in parts)
          for (final line in part.lines)
            LineShare(
              lineId: line.lineId,
              checkId: part.id,
              weight: line.weight,
            ),
      ],
    );

    return [
      for (final (index, part) in parts.indexed)
        _checkPart(part, checks[index]),
    ];
  }

  static SplitPart _checkPart(SplitPart part, Check check) {
    final shares = {for (final line in check.lines) line.lineId: line};
    return SplitPart(
      id: part.id,
      amount: check.total,
      lines: [
        for (final line in part.lines)
          SplitPartLine(
            lineId: line.lineId,
            weight: line.weight,
            gross: shares[line.lineId]!.gross,
            discount: shares[line.lineId]!.discount,
            net: shares[line.lineId]!.net,
          ),
      ],
      bill: BillTotals(
        gross: check.gross,
        discount: check.discount,
        net: check.net,
        serviceCharge: check.serviceCharge,
        tax: check.tax,
        total: check.total,
      ),
    );
  }

  /// The order's split dropped (Back to full bill, Discard these checks): the
  /// one the device names.
  static OrderDocument _clearSplit(OrderDocument order, SplitCleared command) {
    if (order.split?.id != command.splitId) {
      throw CommandRejected(
        RejectionCode.splitNotFound,
        message:
            'Order ${order.displayNumber} has no split ${command.splitId}.',
      );
    }
    return order.copyWith(split: null);
  }

  static bool _isPractice(OrderDocument order) =>
      order.trainingSessionId != null;

  /// Refuses an `OrderOpened` not of the device's mode (`training_mode`): a
  /// real order from a device in training, and an order naming a training
  /// session, but for a practice order of the open session applied as one.
  static void _assertOpens(OrderOpened command, ReducerContext context) {
    final session = command.trainingSessionId;
    final open = context.terminal.trainingSessionId;
    if (context.practice) {
      if (session != null && session == open) return;
      throw CommandRejected(
        RejectionCode.trainingMode,
        message:
            "A practice order is opened in the device's open training session "
            'only.',
      );
    }
    if (session != null) {
      throw CommandRejected(
        RejectionCode.trainingMode,
        message:
            'Practice orders stay on the tablet: the server takes no '
            'training order.',
      );
    }
    if (open != null) {
      throw CommandRejected(
        RejectionCode.trainingMode,
        message: 'The counter is in training mode: it opens no real order.',
      );
    }
  }

  /// Refuses an order not of the device's mode, `training_mode` (B15, B15r):
  /// practice and real records never mix. A real order is refused from a
  /// device in training; a practice order is refused everywhere but in the
  /// practice store, and there outside its own open session (T16).
  static void _assertMode(OrderDocument order, ReducerContext context) {
    final session = order.trainingSessionId;
    final open = context.terminal.trainingSessionId;
    final ofMode = context.practice
        ? session != null && session == open
        : session == null && open == null;
    if (ofMode) return;
    throw CommandRejected(
      RejectionCode.trainingMode,
      message:
          'The counter is in training mode, or order '
          '${order.displayNumber} is a practice order: practice and real '
          'records never mix.',
    );
  }

  /// Refuses what would carry a practice [order] to a customer or the CDP: a
  /// member, an email or QR receipt, a tax invoice (`training_mode`).
  static void _assertPractises(OrderDocument order, OrderCommand command) {
    if (!_isPractice(order)) return;
    final leaves = switch (command) {
      MemberCommand() || TaxInvoiceRequested() => true,
      ReceiptRequested(:final kind) => kind != ReceiptKind.print,
      _ => false,
    };
    if (!leaves) return;
    throw CommandRejected(
      RejectionCode.trainingMode,
      message:
          'Order ${order.displayNumber} is a practice order: it takes no '
          'member and no tax invoice, and its receipt is printed only.',
    );
  }

  /// [StaffChecks.dayClosed]; never for a practice order, which is filed
  /// under no business day.
  static List<Flag> _dayClosed(
    OrderDocument order,
    String businessDate,
    CommandEnvelope envelope,
    ReducerContext context, [
    Map<String, Object?> detail = const {},
  ]) => _isPractice(order)
      ? const []
      : StaffChecks.dayClosed(businessDate, envelope, context, detail);

  static OrderDocument _sendRound(
    OrderDocument order,
    RoundSent command,
    CommandEnvelope envelope,
    ReducerContext context,
  ) {
    if (order.kitchenRound(command.roundId) != null) {
      throw CommandRejected(
        RejectionCode.roundExists,
        message: 'Order ${order.displayNumber} has a round ${command.roundId}.',
      );
    }

    var lines = order.lines;
    for (final lineId in command.lineIds) {
      final line = _unsentLine(order, lineId);
      lines = [
        for (final each in lines)
          if (each.id == line.id) each.sent(command.roundId) else each,
      ];
    }

    return order.copyWith(
      lines: lines,
      rounds: [
        ...order.rounds,
        Round(
          id: command.roundId,
          sentAt: envelope.occurredAt,
          sentBy: envelope.staffId,
          deviceId: context.terminal.deviceId,
          status: RoundStatus.newRound,
          statusAt: envelope.occurredAt,
        ),
      ],
    );
  }

  /// What is wrong with the [provider] a payment names, against the
  /// catalogue's tender options, or null when nothing: no option has the
  /// code, or one of another tender has it; the option is deactivated; the
  /// outlet has switched it off. Flagged, never refused: the money has moved
  /// (ADR-050 §5). The name is not checked: it is the name as sold.
  static (FlagCode, Map<String, Object?>)? _providerFlag(
    PaymentTaken command,
    String provider,
    ReducerContext context,
  ) {
    final option = context.tenderOption(provider);
    if (option == null || option.tender != command.tender) {
      return (
        FlagCode.providerUnknown,
        {
          'payment_id': command.paymentId,
          'tender': command.tender.value,
          'provider': provider,
        },
      );
    }
    if (!option.active) {
      return (
        FlagCode.providerInactive,
        {'payment_id': command.paymentId, 'provider': provider},
      );
    }
    if (!option.offered) {
      return (
        FlagCode.providerNotOffered,
        {'payment_id': command.paymentId, 'provider': provider},
      );
    }
    return null;
  }

  static void _assertNoPayment(OrderDocument order, String why) {
    if (order.holdsPayment) {
      throw CommandRejected(
        RejectionCode.orderHasPayment,
        message: 'Order ${order.displayNumber} holds a payment: $why.',
      );
    }
  }

  /// A takeaway ticket seated at a table (`p80-pickt`): the order becomes
  /// dine-in in place, with its ID, number and lines, so the service charge
  /// now applies. A table another order is on, or one taken off the floor,
  /// is flagged.
  static OrderDocument _seat(
    OrderDocument order,
    OrderSeated command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    if (order.tableId != null) {
      throw CommandRejected(
        RejectionCode.orderAtTable,
        message:
            'Order ${order.displayNumber} is at a table already: move it '
            'instead.',
      );
    }
    final table = _table(context, command.tableId);
    if (!_isPractice(order)) {
      flags.addAll(_tableFlags(table, order.id, envelope, context));
    }

    return order.copyWith(
      type: OrderType.dineIn,
      tableId: table.id,
      guests: command.guests,
      seatedAt: envelope.occurredAt,
    );
  }

  /// A table's order moved to another table (`go30`): its guests, seating
  /// time, rounds and Bill state go with it. A move to its own table changes
  /// nothing.
  static OrderDocument _move(
    OrderDocument order,
    OrderMoved command,
    CommandEnvelope envelope,
    ReducerContext context,
    List<Flag> flags,
  ) {
    _atTable(order);
    if (command.tableId == order.tableId) return order;

    final table = _table(context, command.tableId);
    if (!_isPractice(order)) {
      flags.addAll(_tableFlags(table, order.id, envelope, context));
    }

    return order.copyWith(tableId: table.id);
  }

  /// A line the kitchen has voided, with its reason, off the bill; the item
  /// discount pinned to it goes with it (it was for that unit). Without the
  /// manager's `void_sent_line`, flagged.
  static OrderDocument _voidLine(
    OrderDocument order,
    LineVoided command,
    CommandEnvelope envelope,
    List<Flag> flags,
    SyncStaffMember staff,
  ) {
    final line =
        order.line(command.lineId) ??
        (throw CommandRejected(
          RejectionCode.lineNotFound,
          message:
              'Order ${order.displayNumber} has no line ${command.lineId}.',
        ));
    if (line.status == LineStatus.unsent) {
      throw CommandRejected(
        RejectionCode.lineNotSent,
        message:
            'Line ${line.id} was not sent to the kitchen: remove it instead.',
      );
    }
    final voided = line.voided(command.reason);
    flags.addAll(
      StaffChecks.approvalMissing(staff, envelope, Permission.voidSentLine),
    );

    final discountId = line.discountId;
    return order.copyWith(
      lines: [
        for (final each in order.lines)
          if (each.id == line.id) voided else each,
      ],
      discounts: discountId == null
          ? order.discounts
          : [
              for (final discount in order.discounts)
                if (discount.discountId != discountId) discount,
            ],
    );
  }

  /// A table's lines, sent or not, eaten here or taken away; they never
  /// merge on it.
  static OrderDocument _setTakeaway(
    OrderDocument order,
    LinesTakeawaySet command,
  ) {
    _atTable(order);
    var lines = order.lines;

    for (final lineId in command.lineIds) {
      final line =
          order.line(lineId) ??
          (throw CommandRejected(
            RejectionCode.lineNotFound,
            message: 'Order ${order.displayNumber} has no line $lineId.',
          ));
      if (line.status == LineStatus.voided) {
        throw CommandRejected(
          RejectionCode.lineVoided,
          message: 'Line $lineId is voided.',
        );
      }
      lines = [
        for (final each in lines)
          if (each.id == lineId)
            each.copyWith(takeaway: command.takeaway)
          else
            each,
      ];
    }

    return order.copyWith(lines: lines);
  }

  /// The order, when it is at a table; else the table's command is refused.
  static OrderDocument _atTable(OrderDocument order) {
    if (order.tableId == null) {
      throw CommandRejected(
        RejectionCode.orderNotDineIn,
        message: 'Order ${order.displayNumber} is not at a table.',
      );
    }
    return order;
  }

  static DateTime? _earlier(DateTime? a, DateTime? b) =>
      a == null || (b != null && b.isBefore(a)) ? b : a;

  static FloorTable _table(ReducerContext context, String tableId) =>
      context.table(tableId) ??
      (throw CommandRejected(
        RejectionCode.tableNotFound,
        message: 'There is no table $tableId at this outlet.',
      ));

  /// Flags for a table taken off the floor, or one another open order is on
  /// (two devices seated it offline: both kept).
  static List<Flag> _tableFlags(
    FloorTable table,
    String orderId,
    CommandEnvelope envelope,
    ReducerContext context,
  ) {
    final other = context.tableTaken(table.id, orderId);
    return [
      if (!table.active)
        Flag(FlagCode.tableInactive, {
          'table_id': table.id,
        }, envelope.commandId),
      if (other != null)
        Flag(FlagCode.tableOccupied, {
          'table_id': table.id,
          'order_id': other,
        }, envelope.commandId),
    ];
  }

  static OrderDocument _assertOpen(OrderDocument order) {
    if (order.status != OrderStatus.open) {
      throw CommandRejected(
        RejectionCode.orderNotOpen,
        message: 'Order ${order.displayNumber} is held: resume it first.',
      );
    }
    return order;
  }

  static OrderLine _unsentLine(OrderDocument order, String lineId) {
    final line =
        order.line(lineId) ??
        (throw CommandRejected(
          RejectionCode.lineNotFound,
          message: 'Order ${order.displayNumber} has no line $lineId.',
        ));

    if (line.status != LineStatus.unsent) {
      throw CommandRejected(
        RejectionCode.lineAlreadySent,
        message: 'Line $lineId was sent to the kitchen.',
      );
    }
    return line;
  }

  static CatalogItem _item(ReducerContext context, String itemId) =>
      context.item(itemId) ??
      (throw CommandRejected(
        RejectionCode.itemNotFound,
        message: 'There is no item $itemId.',
      ));

  static List<Flag> _itemFlags(
    NewLine line,
    String lineId,
    CatalogItem item,
    CommandEnvelope envelope,
  ) {
    final about = {'line_id': lineId, 'item_id': item.id};

    return [
      if (!item.active)
        Flag(FlagCode.itemInactive, about, envelope.commandId)
      else if (!item.available)
        Flag(FlagCode.itemUnavailable, about, envelope.commandId),
      if (line.itemPrice != item.price)
        Flag(FlagCode.priceDiffers, {
          ...about,
          'option_id': null,
          'sold': line.itemPrice.sen,
          'catalog': item.price.sen,
        }, envelope.commandId),
    ];
  }

  /// Flags for options sold at another price than the catalogue's now, and
  /// for a selection its rules refuse.
  static List<Flag> _optionFlags(
    String lineId,
    List<SoldOption> options,
    CatalogItem item,
    CommandEnvelope envelope,
  ) {
    final flags = <Flag>[];

    for (final option in options) {
      final price = item.optionPrice(option.groupId, option.optionId);
      if (price != null && price != option.price) {
        flags.add(
          Flag(FlagCode.priceDiffers, {
            'line_id': lineId,
            'item_id': item.id,
            'option_id': option.optionId,
            'sold': option.price.sen,
            'catalog': price.sen,
          }, envelope.commandId),
        );
      }
    }

    final violations = ModifierSelection([
      for (final option in options) option.toSelected(),
    ]).validate(item.modifierGroups);

    if (violations.isNotEmpty) {
      flags.add(
        Flag(FlagCode.optionsInvalid, {
          'line_id': lineId,
          'item_id': item.id,
          'violations': [
            for (final violation in violations)
              {
                'code': violation.code.value,
                'group_id': violation.groupId,
                'option_id': violation.optionId,
              },
          ],
        }, envelope.commandId),
      );
    }

    return flags;
  }
}

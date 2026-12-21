import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/discount_offers.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/receipt_token.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/domain/table_orders.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'ticket_controller.g.dart';

/// The Order screen's ticket, one per [TicketSource]: the takeaway order
/// this till is building, or the open order at a table (slice T9 call 5);
/// either way a draft before its first item. A table's ticket is the open
/// order whose `table_id` is the table's (the earliest seated, if another
/// device put a second there); it never holds or moves on to a next order:
/// once the order closes (paid, voided, cancelled, merged away, moved off)
/// the table's ticket is a draft again.
///
/// The ticket is the record as stored (T4's local apply), never a copy:
/// each action builds its commands from the order as it is stored now and
/// submits them to its [OrderBook], which applies them here at once; the
/// open orders' stream then redraws the screen. What has no record yet is
/// kept here: which order is on the ticket, and a draft's note and member.
///
/// The book is the outlet's, or in training the session's practice orders.
/// When it changes the ticket starts afresh, with nothing of the other
/// mode's, and an action begun before is refused or leaves the new ticket
/// alone ([_followBook], [_isCurrent]).
///
/// Actions run one at a time, in the order called, so quick taps build on
/// each other (three steps up from 1 give 2, 3 and 4). A refused command
/// throws its [CommandRejected] to the caller and changes nothing.
///
/// It reads its inputs with `ref.listen`, never `ref.watch`: a Notifier is
/// made again when its provider rebuilds (Riverpod 3), and this one keeps
/// state of its own.
@Riverpod(keepAlive: true)
class TicketController extends _$TicketController {
  String? _orderId;
  String _draftNote = '';

  /// The member a draft's first item links, or the number it saves: in
  /// memory only, gone when the tablet is unpaired or the day changes.
  MemberChoice? _draftMember;

  /// The ID the draft's order will take, once something names it (Undo of
  /// the member taken off a draft).
  String? _draftId;
  bool _restored = false;
  bool _settleQueued = false;
  Future<void> _tail = Future.value();

  /// The book the ticket shows an order of; null until the mode is read.
  OrderBook? _book;

  /// The reason of the `OrderCancelled` that frees a table whose order lost
  /// its last line before anything was sent (slice T9 decision 4): command
  /// data, shown in reports as written.
  static const clearedBeforeSending = 'Cleared before sending';

  /// The table this ticket is for; null for the takeaway ticket.
  String? get _tableId => switch (source) {
    TableTicket(:final tableId) => tableId,
    TakeawayTicket() => null,
  };

  @override
  Ticket build(TicketSource source) {
    _book = ref.read(orderBookProvider);
    ref
      ..listen(orderBookProvider, (_, _) => _changed())
      ..listen(openOrdersProvider, (_, _) => _changed())
      ..listen(catalogProvider, (_, _) => _changed())
      ..listen(deviceSessionProvider, (_, _) => _changed())
      ..listen(businessDayProvider, (_, _) => _changed())
      ..listen(pairedDeviceIdProvider, (_, _) => _forgetDraftMember())
      ..listen(businessDateNowProvider, (_, _) => _forgetDraftMember())
      ..listen(signedInStaffProvider, (before, now) {
        // After a sign-in, an empty ticket takes this till's open order
        // back, as at start.
        if (before == null && now != null && _orderId == null) {
          _restored = false;
        }
        _changed();
      });
    // A seated table opens on its order when the floor has read it already:
    // what `build` returns replaces a state set while it runs.
    if (_orderNow() case final order?) {
      _took(order);
      return OrderTicket(order);
    }
    _changed();
    return const NoTicket();
  }

  /// Puts [item] on the ticket as [draft] makes it.
  Future<UndoAdd> addLine(
    api.CatalogItemResource item,
    ItemOptionsDraft draft,
  ) => _run(() => _add(item, draft));

  /// Puts one of [item] on the ticket with its default options (a tile
  /// with no choice to make).
  Future<UndoAdd> quickAdd(api.CatalogItemResource item) => _run(
    () => _add(
      item,
      ItemOptionsDraft.forNew(_till().catalog, item, atTable: _tableId != null),
    ),
  );

  /// Sets line [lineId]'s quantity (the stepper): one `LineChanged` with the
  /// whole new quantity.
  Future<void> setQuantity(String lineId, int quantity) => _run(() async {
    final till = _till();
    final order = await _currentOrder(till);
    final line = order?.line(lineId);
    if (order == null || line == null || line.quantity == quantity) return;
    await _change(till, order, line, quantity: quantity);
  });

  /// Replaces line [lineId] with what [draft] has (the sheet's Update item):
  /// quantity, options, note and serving option, never merged into another
  /// line.
  Future<void> replaceLine(String lineId, ItemOptionsDraft draft) =>
      _run(() async {
        final till = _till();
        final order = await _currentOrder(till);
        final line = order?.line(lineId);
        if (order == null || line == null) return;
        await _change(
          till,
          order,
          line,
          quantity: draft.quantity,
          options: draft.soldOptions(),
          note: draft.lineNote,
          takeaway: draft.takeaway,
        );
      });

  /// Takes line [lineId] off the ticket. Answers what Undo takes back; null
  /// when there was no such line, or when it was a table's last and the
  /// order was cancelled with it (nothing to put it back on).
  Future<UndoRemove?> removeLine(String lineId) => _run(() async {
    final till = _till();
    final order = await _currentOrder(till);
    final line = order?.line(lineId);
    if (order == null || line == null) return null;
    final cancelled = await _remove(till, order, [line.id]);
    return cancelled ? null : UndoRemove(orderId: order.id, line: line);
  });

  /// Takes every unsent line off the ticket (Clear new items).
  Future<void> clearNew() => _run(() async {
    final till = _till();
    final order = await _currentOrder(till);
    if (order == null) return;
    final unsent = [
      for (final line in order.lines)
        if (line.status == LineStatus.unsent) line.id,
    ];
    if (unsent.isEmpty) return;
    await _remove(till, order, unsent);
  });

  /// Sets the order note, trimmed; an empty one removes it. On a draft it
  /// waits for the first item, which sends it.
  Future<void> setNote(String note) => _run(() async {
    final till = _till();
    final text = note.trim();
    final order = await _currentOrder(till);
    if (order == null) {
      _draftNote = text;
      await _settle();
      return;
    }
    if (order.note == text) return;
    final [document] = await _submit(till, [
      OrderNoteSet(orderId: order.id, note: text),
    ]);
    _show(document);
  });

  /// Sets the member the order earns for, or saves a number for the CDP, in
  /// place of any it has: on the open order [orderId] (Checkout's, or the
  /// ticket's as Find member opened), or on the ticket's. A draft's waits
  /// for the first item, which sends it. The member already linked sends
  /// nothing. The bill is unchanged, so a split or a payment stands.
  Future<void> setMember(MemberChoice choice, {String? orderId}) =>
      _run(() async {
        final till = _till();
        _notInPractice(till);
        final order = orderId == null
            ? await _currentOrder(till)
            : await _openOrder(till, orderId);
        if (order == null) {
          _draftMember = choice;
          await _settle();
          return;
        }
        if (choice is LinkMember && order.member?.memberId == choice.memberId) {
          return;
        }
        final [document] = await _submit(till, [choice.commandFor(order.id)]);
        _show(document);
      });

  /// Takes the member or saved number off, as [setMember] finds the order.
  /// Answers what its Undo needs; null for a saved number (it is gone from
  /// the tablet), and when the order had none: another till was first.
  Future<UndoRemoveMember?> removeMember({String? orderId}) => _run(() async {
    final till = _till();
    _notInPractice(till);
    final order = orderId == null
        ? await _currentOrder(till)
        : await _openOrder(till, orderId);
    if (order == null) {
      final choice = _draftMember;
      _draftMember = null;
      await _settle();
      return choice is LinkMember
          ? UndoRemoveMember(
              orderId: _draftId ??= newId(),
              memberId: choice.memberId,
            )
          : null;
    }
    final member = order.member;
    if (member == null) return null;
    try {
      final [document] = await _submit(till, [
        MemberUnlinked(orderId: order.id),
      ]);
      _show(document);
    } on CommandRejected catch (refused) {
      if (refused.reason != RejectionCode.memberNotLinked) rethrow;
      return null;
    }
    return switch (member.memberId) {
      null => null,
      final memberId => UndoRemoveMember(orderId: order.id, memberId: memberId),
    };
  });

  /// Puts the order on hold and moves the ticket on. Answers its number.
  /// Refused at a table (`order_at_table`: a table's order is not held) and
  /// once a payment is on it (`order_has_payment`).
  Future<String?> hold() => _run(() async {
    if (_tableId != null) throw CommandRejected(RejectionCode.orderAtTable);
    final till = _till();
    final order = await _currentOrder(till);
    if (order == null || order.lines.isEmpty) return null;
    await _submit(till, [_held(order)]);
    await _moveOn(till);
    return order.displayNumber;
  });

  /// Brings the held order [orderId] back on the ticket. The order on the
  /// ticket, if it has lines, is held in the same batch; a draft or an
  /// empty order is left as it is. Answers the resumed order's number.
  /// Refused, with nothing sent, while the order on the ticket holds a
  /// payment (`order_has_payment`). The takeaway ticket's alone.
  Future<String> resume(String orderId) => _run(() async {
    _takeawayOnly();
    final till = _till();
    final current = await _currentOrder(till);
    final documents = await _submit(till, [
      if (current != null && current.lines.isNotEmpty) _held(current),
      OrderResumed(orderId: orderId),
    ]);
    final resumed = documents.last;
    if (_isCurrent(till)) _orderId = resumed.id;
    _show(resumed);
    return resumed.displayNumber;
  });

  /// [order] put on hold. One that holds a payment stays on the ticket until
  /// it is paid in full or paid back (slice T10 call 10): the server would
  /// take it, so it is refused here.
  OrderHeld _held(OrderDocument order) {
    if (order.holdsPayment) {
      throw CommandRejected(RejectionCode.orderHasPayment);
    }
    return OrderHeld(orderId: order.id);
  }

  /// Cancels the order on the ticket for [reason] (the reason's text) and
  /// moves the ticket on (a table's: to a draft).
  Future<void> cancel(String reason) => _run(() async {
    final till = _till();
    final order = await _currentOrder(till);
    if (order == null) return;
    await _submit(till, [
      OrderCancelled(
        orderId: order.id,
        reason: reason,
        businessDate: till.businessDate,
      ),
    ]);
    await _moveOn(till);
  });

  /// Takes back [undo]: the add or the remove it answers. On the order it
  /// was made on, which may have left the ticket since (then it is
  /// refused).
  Future<void> undo(Undo undo) => _run(() async {
    final till = _till();
    final order = await _stored(till, undo.orderId);
    if (order == null && undo is UndoRemoveMember && undo.orderId == _draftId) {
      _draftMember ??= LinkMember(undo.memberId);
      await _settle();
      return;
    }
    if (order == null) {
      throw CommandRejected(RejectionCode.orderNotFound);
    }
    switch (undo) {
      case UndoRemoveMember(:final memberId):
        if (order.member != null) return;
        final [document] = await _submit(till, [
          MemberLinked(orderId: order.id, memberId: memberId),
        ]);
        _show(document);
      case UndoAdd(:final lineId, :final previousQuantity):
        final line = order.line(lineId);
        if (line == null) return;
        if (previousQuantity == 0) {
          await _remove(till, order, [lineId]);
        } else {
          await _change(till, order, line, quantity: previousQuantity);
        }
      case UndoRemove(:final line):
        final again = NewLine(
          lineId: newId(),
          itemId: line.itemId,
          itemCode: line.itemCode,
          categoryId: line.categoryId,
          name: line.name,
          itemPrice: line.itemPrice,
          quantity: line.quantity,
          options: line.options,
          note: line.note,
          takeaway: line.takeaway,
        );
        final [document] = await _submit(till, [
          LinesAdded(
            orderId: order.id,
            lines: [again],
            bill: billAfter(till.catalog, order.type, [
              ...order.lines,
              again.toOrderLine(),
            ], order.discounts),
          ),
        ]);
        _show(document);
    }
  });

  /// Applies the catalogue's discount [discountId] to the open order
  /// [orderId], with the bill after it, and answers the order. A bill
  /// discount replaces the order's (one per order): `DiscountRemoved` of
  /// the old and `DiscountApplied` of the new in one batch. An item
  /// discount takes the first line of its category that has none. A
  /// manager's [approval] goes on the batch.
  Future<OrderDocument> applyDiscount(
    String orderId,
    String discountId, {
    CommandApproval? approval,
  }) => _run(() async {
    final till = _till();
    final order = await _openOrder(till, orderId);
    final discount = till.catalog.discount(discountId);
    final terms = till.catalog.reducerDiscount(discountId)?.terms;
    if (discount == null || terms == null) {
      throw CommandRejected(RejectionCode.discountNotFound);
    }

    final replaced = terms.level == DiscountLevel.bill
        ? order.discounts.where((each) => each.isBillLevel).firstOrNull
        : null;
    var discounts = order.discounts;
    final commands = <OrderCommand>[];
    if (replaced != null) {
      discounts = [
        for (final each in discounts)
          if (each.discountId != replaced.discountId) each,
      ];
      commands.add(
        DiscountRemoved(
          orderId: order.id,
          discountId: replaced.discountId,
          bill: billAfter(till.catalog, order.type, order.lines, discounts),
        ),
      );
    }

    var lines = order.lines;
    String? lineId;
    if (terms.level == DiscountLevel.item) {
      final line = DiscountOffers.freeLineFor(order, terms.categoryId);
      if (line == null) {
        throw CommandRejected(
          RejectionCode.discountNotEligible,
          message: 'Order ${order.displayNumber} has no line for $discountId.',
        );
      }
      lineId = line.id;
      lines = [
        for (final each in lines)
          if (each.id == line.id) each.pinnedTo(discountId) else each,
      ];
    }
    commands.add(
      DiscountApplied(
        orderId: order.id,
        discountId: discountId,
        code: discount.code,
        name: discount.name,
        terms: terms,
        lineId: lineId,
        bill: billAfter(till.catalog, order.type, lines, [
          ...discounts,
          OrderDiscount(
            discountId: discountId,
            code: discount.code,
            name: discount.name,
            terms: terms,
            taken: Money.zero,
            lineId: lineId,
          ),
        ]),
      ),
    );

    final documents = await _submit(till, commands, approval: approval);
    final applied = documents.last;
    _show(applied);
    return applied;
  });

  /// Takes discount [discountId] off the open order [orderId] (no approval:
  /// the contract asks none), and answers the order.
  Future<OrderDocument> removeDiscount(String orderId, String discountId) =>
      _run(() async {
        final till = _till();
        final order = await _openOrder(till, orderId);
        if (order.discount(discountId) == null) return order;
        final [document] = await _submit(till, [
          DiscountRemoved(
            orderId: order.id,
            discountId: discountId,
            bill: billAfter(
              till.catalog,
              order.type,
              [
                for (final line in order.lines)
                  if (line.discountId == discountId)
                    line.pinnedTo(null)
                  else
                    line,
              ],
              [
                for (final each in order.discounts)
                  if (each.discountId != discountId) each,
              ],
            ),
          ),
        ]);
        _show(document);
        return document;
      });

  /// Pays what is left of the open order [orderId] as [draft] has it, and
  /// completes the order, in one batch: `PaymentTaken`, `RoundSent` of its
  /// unsent lines (a takeaway goes to the kitchen with its payment), and
  /// `OrderCompleted` with a new e-receipt token. Answers the completed
  /// order (the Paid card's). The ticket, if it showed the order, moves on
  /// in the same action, so no "order gone" news is told.
  Future<OrderDocument> pay(String orderId, PaymentDraft draft) =>
      _run(() async {
        final till = _till();
        final order = await _openOrder(till, orderId);
        return await _close(till, order, [
          draft.toCommand(
            order,
            paymentId: newId(),
            cashRounding: till.catalog.settings.cashRounding,
            businessDate: till.businessDate,
          ),
        ]);
      });

  /// Splits the open order [orderId]'s bill by [mode] into [parts] (none by
  /// amount), in place of any split it has (slice T10 call 3). Refused once
  /// it holds a payment.
  Future<OrderDocument> setSplit(
    String orderId,
    SplitMode mode,
    List<SplitPart> parts,
  ) => _run(() async {
    final till = _till();
    final order = await _openOrder(till, orderId);
    return await _submitSplit(
      till,
      SplitSet(orderId: order.id, splitId: newId(), mode: mode, parts: parts),
    );
  });

  /// Drops split [splitId] of the open order [orderId]: one bill again.
  Future<OrderDocument> clearSplit(String orderId, String splitId) =>
      _run(() async {
        final till = _till();
        final order = await _openOrder(till, orderId);
        return await _submitSplit(
          till,
          SplitCleared(orderId: order.id, splitId: splitId),
        );
      });

  /// Pays [amount] of split [splitId] of the open order [orderId] as [draft]
  /// has it, with an e-receipt token of its own: part [partId]; or with no
  /// part, a payment by amount, or all that is left of the other ways. The
  /// payment that settles the bill completes the order in the same batch, as
  /// [pay] does; any other is sent alone. A [PartChanged], and nothing sent,
  /// when the split or what is left is no longer what the cashier saw.
  Future<OrderDocument> payPart(
    String orderId,
    PaymentDraft draft, {
    required String splitId,
    required String? partId,
    required Money amount,
  }) => _run(() async {
    final till = _till();
    final order = await _openOrder(till, orderId);
    final split = SplitView.of(order);
    if (split == null ||
        split.split.id != splitId ||
        !amount.isPositive ||
        amount > split.left) {
      throw const PartChanged();
    }
    final due = switch (partId) {
      final partId? => split.part(partId)?.left,
      null when split.split.mode == SplitMode.amount => amount,
      null => split.left,
    };
    if (amount != due) throw const PartChanged();

    final payment = draft.toCommand(
      order,
      paymentId: newId(),
      cashRounding: till.catalog.settings.cashRounding,
      businessDate: till.businessDate,
      amount: amount,
      partId: partId,
      receiptToken: newReceiptToken(),
    );
    if (amount == split.left) return await _close(till, order, [payment]);
    final [document] = await _submit(till, [payment]);
    _show(document);
    return document;
  });

  /// Completes the open order [orderId], already paid in full: two tills
  /// each took a part, so neither sent the completion (slice T10 call 8). A
  /// [PartChanged] when something is left to pay.
  Future<OrderDocument> completeOrder(String orderId) => _run(() async {
    final till = _till();
    final order = await _openOrder(till, orderId);
    if (PaymentDraft.leftOf(order).isPositive) throw const PartChanged();
    return await _close(till, order, const []);
  });

  /// Sends the table's new items to the kitchen as one round (slice T9
  /// call 8): `RoundSent` of every unsent line. Answers how many units went
  /// ("Send 2 new"); 0, and no command, when nothing was new.
  Future<int> send() => _run(() async {
    _tableOnly();
    final till = _till();
    final order = await _currentOrder(till);
    final unsent = [
      for (final line in order?.lines ?? const <OrderLine>[])
        if (line.status == LineStatus.unsent) line,
    ];
    if (order == null || unsent.isEmpty) return 0;
    final [document] = await _submit(till, [
      RoundSent(
        orderId: order.id,
        roundId: newId(),
        lineIds: [for (final line in unsent) line.id],
      ),
    ]);
    _show(document);
    return unsent.fold<int>(0, (units, line) => units + line.quantity);
  });

  /// Flips lines [lineIds] of the table's order to takeaway, or back to
  /// dine-in (slice T9 call 9): `LinesTakeawaySet` of those not voided and
  /// not that way already, with the bill after (the service charge only on
  /// dine-in lines). Nothing to change sends nothing.
  Future<void> setTakeaway(List<String> lineIds, {required bool takeaway}) =>
      _run(() => _setTakeaway((line) => lineIds.contains(line.id), takeaway));

  /// [setTakeaway] of every line of the table's order ("All items to
  /// takeaway", "All items back to dine-in").
  Future<void> setAllTakeaway({required bool takeaway}) =>
      _run(() => _setTakeaway((_) => true, takeaway));

  Future<void> _setTakeaway(
    bool Function(OrderLine line) chosen,
    bool takeaway,
  ) async {
    _tableOnly();
    final till = _till();
    final order = await _currentOrder(till);
    if (order == null) return;
    final changing = {
      for (final line in order.lines)
        if (chosen(line) &&
            line.status != LineStatus.voided &&
            line.takeaway != takeaway)
          line.id,
    };
    if (changing.isEmpty) return;
    final [document] = await _submit(till, [
      LinesTakeawaySet(
        orderId: order.id,
        lineIds: changing.toList(),
        takeaway: takeaway,
        bill: billAfter(till.catalog, order.type, [
          for (final line in order.lines)
            if (changing.contains(line.id))
              line.copyWith(takeaway: takeaway)
            else
              line,
        ], order.discounts),
      ),
    ]);
    _show(document);
  }

  /// Voids the sent line [lineId] of the table's order for [reason], as a
  /// manager [approval]s (`void_sent_line`, slice T9 call 10): `LineVoided`
  /// with the bill without the line and the item discount pinned to it.
  /// An unsent line is removed instead ([removeLine]; the reducer refuses
  /// it here with `line_not_sent`).
  Future<void> voidLine(
    String lineId,
    ReasonChoice reason,
    Approval approval,
  ) => _run(() async {
    _tableOnly();
    final till = _till();
    final order = await _currentOrder(till);
    if (order == null) throw CommandRejected(RejectionCode.orderNotFound);
    final [document] = await _submit(till, [
      LineVoided(
        orderId: order.id,
        lineId: lineId,
        reason: reason.label,
        bill: billAfter(
          till.catalog,
          order.type,
          [
            for (final line in order.lines)
              if (line.id != lineId) line,
          ],
          [
            for (final discount in order.discounts)
              if (discount.lineId != lineId) discount,
          ],
        ),
      ),
    ], approval: CommandApproval(approval.approverId, Permission.voidSentLine));
    _show(document);
  });

  /// Records the table's bill as printed (`BillPrinted`, slice T9 call 12):
  /// the table shows Bill until the bill changes. Printing it is T12's.
  Future<void> printBill() => _run(() async {
    _tableOnly();
    final till = _till();
    final order = await _currentOrder(till);
    if (order == null) throw CommandRejected(RejectionCode.orderNotFound);
    final [document] = await _submit(till, [BillPrinted(orderId: order.id)]);
    _show(document);
  });

  /// Voids the table's whole unpaid order for [reason], as a manager
  /// [approval]s (`void_unpaid_order`, slice T9 call 11), on the open
  /// business day; the table is free and its ticket a draft again.
  Future<void> voidOrder(ReasonChoice reason, Approval approval) =>
      _run(() async {
        _tableOnly();
        final till = _till();
        final order = await _currentOrder(till);
        if (order == null) throw CommandRejected(RejectionCode.orderNotFound);
        await _submit(
          till,
          [
            OrderVoided(
              orderId: order.id,
              reason: reason.label,
              businessDate: till.businessDate,
            ),
          ],
          approval: CommandApproval(
            approval.approverId,
            Permission.voidUnpaidOrder,
          ),
        );
        await _moveOn(till);
      });

  /// Takes the takeaway ticket's order to table [tableId] in place
  /// (`OrderSeated`, slice T9 call 14): it keeps its number and lines and
  /// turns dine-in, its guests the table's seats; then the takeaway ticket
  /// moves on to a draft with the next number. Answers the seated order;
  /// null, and nothing sent, while the ticket has no order (the screen just
  /// opens the table). Refused once a payment is on it (`order_has_payment`).
  Future<OrderDocument?> seatAt(String tableId) => _run(() async {
    _takeawayOnly();
    final till = _till();
    final order = await _currentOrder(till);
    if (order == null) return null;
    final [document] = await _submit(till, [
      OrderSeated(
        orderId: order.id,
        tableId: tableId,
        guests: _seats(till, tableId),
        bill: billAfter(
          till.catalog,
          OrderType.dineIn,
          order.lines,
          order.discounts,
        ),
      ),
    ]);
    if (_isCurrent(till)) _orderId = null;
    await _moveOn(till);
    return document;
  });

  /// Table [tableId]'s seats, from the catalogue: an order's guests at it
  /// (slice T9 call 6). `table_not_found` for one the floor does not have.
  int _seats(_Till till, String tableId) =>
      till.catalog.table(tableId)?.table.seats ??
      (throw CommandRejected(RejectionCode.tableNotFound));

  void _tableOnly() {
    if (_tableId == null) {
      throw StateError("A table's action on the takeaway ticket.");
    }
  }

  /// A practice order has no member (T16): refused before a draft takes one,
  /// as the reducers refuse it on an order.
  void _notInPractice(_Till till) {
    if (till.book.trainingSessionId != null) {
      throw CommandRejected(RejectionCode.trainingMode);
    }
  }

  void _takeawayOnly() {
    if (_tableId != null) {
      throw StateError("The takeaway ticket's action on a table's.");
    }
  }

  Future<UndoAdd> _add(
    api.CatalogItemResource item,
    ItemOptionsDraft draft,
  ) async {
    final till = _till();
    final line = NewLine(
      lineId: newId(),
      itemId: item.id,
      itemCode: item.code,
      categoryId: item.categoryId,
      name: item.name,
      itemPrice: Money.sen(item.price),
      quantity: draft.quantity,
      options: draft.soldOptions(),
      note: draft.lineNote,
      takeaway: draft.takeaway,
    );
    final order = await _currentOrder(till);

    if (order == null) {
      // A table's first item seats its order: dine-in, at the table, its
      // seats the guests (slice T9 call 6).
      final tableId = _tableId;
      final type = tableId == null ? OrderType.takeaway : OrderType.dineIn;
      final orderId = _draftId ?? newId();
      final documents = await _submit(till, [
        OrderOpened(
          orderId: orderId,
          orderType: type,
          // Read again now: an order since the draft was drawn (another
          // till's on this counter, from the feed) may have taken it.
          number: await till.book.nextNumber(till.businessDate),
          businessDate: till.businessDate,
          trainingSessionId: till.book.trainingSessionId,
          tableId: tableId,
          guests: tableId == null ? null : _seats(till, tableId),
        ),
        LinesAdded(
          orderId: orderId,
          lines: [line],
          bill: billAfter(till.catalog, type, [line.toOrderLine()], const []),
        ),
        if (_draftNote.isNotEmpty)
          OrderNoteSet(orderId: orderId, note: _draftNote),
        // Not once the Tenant's CDP is gone: the refusal would lose the item.
        if (_draftMember case final member? when till.device.members)
          member.commandFor(orderId),
      ]);
      if (_isCurrent(till)) {
        _orderId = orderId;
        _draftNote = '';
        _draftMember = null;
        _draftId = null;
        _show(documents.last);
      }
      return UndoAdd(orderId: orderId, lineId: line.lineId);
    }

    final [document] = await _submit(till, [
      LinesAdded(
        orderId: order.id,
        lines: [line],
        bill: billAfter(till.catalog, order.type, [
          ...order.lines,
          line.toOrderLine(),
        ], order.discounts),
      ),
    ]);
    _show(document);
    if (document.line(line.lineId) != null) {
      return UndoAdd(orderId: order.id, lineId: line.lineId);
    }
    // Merged into a like line: the one whose quantity grew.
    for (final after in document.lines) {
      final before = order.line(after.id);
      if (before != null && after.quantity > before.quantity) {
        return UndoAdd(
          orderId: order.id,
          lineId: after.id,
          previousQuantity: before.quantity,
        );
      }
    }
    throw StateError('Line ${line.lineId} is on no line of ${order.id}.');
  }

  Future<void> _change(
    _Till till,
    OrderDocument order,
    OrderLine line, {
    required int quantity,
    List<SoldOption>? options,
    String? note,
    bool? takeaway,
  }) async {
    final changed = line.copyWith(
      quantity: quantity,
      options: options ?? line.options,
      note: note ?? line.note,
      takeaway: takeaway ?? line.takeaway,
    );
    final [document] = await _submit(till, [
      LineChanged(
        orderId: order.id,
        lineId: line.id,
        quantity: changed.quantity,
        options: changed.options,
        note: changed.note,
        takeaway: changed.takeaway,
        bill: billAfter(till.catalog, order.type, [
          for (final each in order.lines)
            if (each.id == line.id) changed else each,
        ], order.discounts),
      ),
    ]);
    _show(document);
  }

  /// Takes [lineIds] off [order]. On a table, an order left with no line,
  /// no round and no payment is cancelled in the same submit (slice T9
  /// decision 4), and the ticket is a draft again: answers whether it was.
  Future<bool> _remove(
    _Till till,
    OrderDocument order,
    List<String> lineIds,
  ) async {
    final left = [
      for (final line in order.lines)
        if (!lineIds.contains(line.id)) line,
    ];
    final emptied =
        _tableId != null &&
        order.rounds.isEmpty &&
        !order.holdsPayment &&
        left.every((line) => line.status == LineStatus.voided);
    final [document, ...] = await _submit(till, [
      LinesRemoved(
        orderId: order.id,
        lineIds: lineIds,
        bill: billAfter(till.catalog, order.type, left, order.discounts),
      ),
      if (emptied)
        OrderCancelled(
          orderId: order.id,
          reason: clearedBeforeSending,
          businessDate: till.businessDate,
        ),
    ]);
    if (emptied) {
      await _moveOn(till);
    } else {
      _show(document);
    }
    return emptied;
  }

  /// Sends [payment] (none when all is paid) and what completes [order], in
  /// one batch: the round of its unsent lines and the completion, with a new
  /// e-receipt token. The ticket, if it showed the order, moves on.
  Future<OrderDocument> _close(
    _Till till,
    OrderDocument order,
    List<PaymentTaken> payment,
  ) async {
    final unsent = [
      for (final line in order.lines)
        if (line.status == LineStatus.unsent) line.id,
    ];
    final documents = await _submit(till, [
      ...payment,
      if (unsent.isNotEmpty)
        RoundSent(orderId: order.id, roundId: newId(), lineIds: unsent),
      OrderCompleted(
        orderId: order.id,
        bill: order.bill,
        receiptToken: newReceiptToken(),
        businessDate: till.businessDate,
      ),
    ]);
    if (_orderId == order.id) {
      _orderId = null;
      await _moveOn(till);
    }
    return documents.last;
  }

  Future<OrderDocument> _submitSplit(_Till till, OrderCommand command) async {
    final [document] = await _submit(till, [command]);
    _show(document);
    return document;
  }

  Future<List<OrderDocument>> _submit(
    _Till till,
    List<OrderCommand> commands, {
    CommandApproval? approval,
  }) => till.book.submit(commands, staffId: till.staffId, approval: approval);

  /// Shows [document] when it is the order on the ticket.
  void _show(OrderDocument document) {
    if (document.id == _orderId && _belongs(document)) {
      state = OrderTicket(document);
    }
  }

  /// Whether [order] can be on this ticket: an open takeaway order on the
  /// takeaway ticket, the open order at the table on a table's; of the
  /// ticket's book.
  bool _belongs(OrderDocument order) =>
      order.trainingSessionId == _book?.trainingSessionId &&
      switch (_tableId) {
        null =>
          order.status == OrderStatus.open && order.type == OrderType.takeaway,
        final tableId => isAtTable(order, tableId),
      };

  /// The book of now. When it is another than the ticket's, the ticket
  /// starts afresh first: no order, no draft's note or member, to take this
  /// till's open order back from the new book, as after a restart.
  OrderBook? _followBook() {
    final book = ref.read(orderBookProvider);
    if (!identical(book, _book)) {
      _book = book;
      _orderId = null;
      _draftNote = '';
      _draftMember = null;
      _draftId = null;
      _restored = false;
      state = const NoTicket();
    }
    return book;
  }

  /// Whether the ticket is still of [till]'s book. After an `await`, only
  /// then may an action write to the ticket: the mode can change at any
  /// moment, and what finishes late is not the new ticket's.
  bool _isCurrent(_Till till) => identical(_followBook(), till.book);

  /// The table's order among [orders] (slice T9 call 3).
  OrderDocument? _tableOrderIn(List<OrderDocument> orders) =>
      tableOrderOf(orders, _tableId!);

  /// Runs [action], a tap of the cashier's, after every action before it. On
  /// the book of the tap: refused (`training_mode`) when the mode changed
  /// while it waited, since it was meant for the other ticket.
  Future<T> _run<T>(Future<T> Function() action) {
    final tapped = _followBook();
    return _queue(() {
      if (tapped != null && !identical(tapped, _followBook())) {
        throw CommandRejected(RejectionCode.trainingMode);
      }
      return action();
    });
  }

  Future<T> _queue<T>(Future<T> Function() action) {
    final result = _tail.then((_) => action());
    _tail = result.then((_) {}, onError: (Object _) {});
    return result;
  }

  /// The ticket's order as the store last answered: the table's, or the
  /// takeaway order on it. Null when there is none, or it is gone.
  OrderDocument? _orderNow() {
    final orders = ref.read(openOrdersProvider).value ?? const [];
    if (_tableId != null) return _tableOrderIn(orders);
    for (final order in orders) {
      if (order.id == _orderId && _belongs(order)) return order;
    }
    return null;
  }

  /// The ticket shows [order]; null for a draft. A table's order ends its
  /// draft's member: one opened there by another till is that till's party,
  /// and the next draft at the table is someone else's.
  void _took(OrderDocument? order) {
    _orderId = order?.id;
    if (order != null && _tableId != null) _draftMember = null;
  }

  void _forgetDraftMember() {
    if (_draftMember == null) return;
    _draftMember = null;
    _changed();
  }

  /// An input changed: the ticket is settled from the store, after the
  /// actions queued. Not from [openOrdersProvider]'s value, which comes after
  /// the store's: an order just changed here would go back to how it was for
  /// a moment.
  void _changed() {
    _followBook();
    if (_settleQueued) return;
    _settleQueued = true;
    unawaited(
      _queue(() {
        _settleQueued = false;
        return _settle();
      }).catchError((Object _) {}),
    );
  }

  /// Works out the ticket from the store: the order on it if still open
  /// (else the next one, with an event), or a draft. A table's: the order
  /// at the table, or a draft.
  Future<void> _settle() async {
    final till = _tillOrNull();
    if (till == null) {
      state = const NoTicket();
      return;
    }
    if (_tableId != null) {
      await _showTable(till);
      return;
    }
    if (!_restored) {
      _restored = true;
      final restored = await _restore(till);
      if (!_isCurrent(till)) return;
      _orderId ??= restored?.id;
    }

    final orderId = _orderId;
    if (orderId != null) {
      final order = await _stored(till, orderId);
      if (!_isCurrent(till)) return;
      if (order != null && _belongs(order)) {
        state = OrderTicket(order);
        return;
      }
      final number = order?.displayNumber ?? state.displayNumber;
      _orderId = null;
      ref.read(ticketEventsProvider.notifier).add(OrderGone(number));
      await _moveOn(till);
      return;
    }
    await _showDraft(till);
  }

  /// The ticket moves on (a hold, a cancel): to this till's empty open
  /// order, if there is one, else to a draft. A table's: to the order still
  /// at the table, else a draft.
  Future<void> _moveOn(_Till till) async {
    if (_tableId != null) {
      await _showTable(till);
      return;
    }
    final spare = (await _ownOpenOrders(till))
        .where((order) => order.lines.isEmpty)
        .firstOrNull;
    if (!_isCurrent(till)) return;
    _orderId = spare?.id;
    if (spare != null) {
      state = OrderTicket(spare);
    } else {
      await _showDraft(till);
    }
  }

  Future<void> _showDraft(_Till till) async {
    final number = await till.book.nextNumber(till.businessDate);
    if (!_isCurrent(till)) return;
    state = DraftTicket(
      number: number,
      displayNumber: till.book.displayNumber(
        till.catalog.settings.orderNumberPrefix,
        till.device.counterNumber,
        number,
      ),
      note: _draftNote,
      member: _draftMember?.onTicket,
      tableId: _tableId,
    );
  }

  /// The table's ticket from the store: its order, or a draft.
  Future<void> _showTable(_Till till) async {
    final order = _tableOrderIn(await till.book.openOrders());
    if (!_isCurrent(till)) return;
    _took(order);
    if (order != null) {
      state = OrderTicket(order);
    } else {
      await _showDraft(till);
    }
  }

  /// After a restart: this till's newest open order of the day.
  Future<OrderDocument?> _restore(_Till till) async =>
      (await _ownOpenOrders(till)).lastOrNull;

  /// This till's open takeaway orders of the business day, oldest first.
  Future<List<OrderDocument>> _ownOpenOrders(_Till till) async => [
    for (final order in await till.book.openOrders())
      if (order.status == OrderStatus.open &&
          order.type == OrderType.takeaway &&
          order.deviceId == till.device.id &&
          order.businessDate == till.businessDate)
        order,
  ];

  /// The order on the ticket as stored, while open; null for a draft. A
  /// table's is read again from the store: the order at the table now.
  Future<OrderDocument?> _currentOrder(_Till till) async {
    if (_tableId != null) {
      final order = _tableOrderIn(await till.book.openOrders());
      if (_isCurrent(till)) _took(order);
      return order;
    }
    final orderId = _orderId;
    if (orderId == null) return null;
    final order = await _stored(till, orderId);
    return order != null && _belongs(order) ? order : null;
  }

  /// Order [orderId] as stored, refused unless it is open.
  Future<OrderDocument> _openOrder(_Till till, String orderId) async {
    final order = await _stored(till, orderId);
    if (order == null) throw CommandRejected(RejectionCode.orderNotFound);
    if (order.status != OrderStatus.open) {
      throw CommandRejected(
        RejectionCode.orderNotOpen,
        message: 'Order ${order.displayNumber} is ${order.status.value}.',
      );
    }
    return order;
  }

  Future<OrderDocument?> _stored(_Till till, String orderId) =>
      till.book.read(orderId);

  _Till _till() =>
      _tillOrNull() ??
      (throw StateError('The ticket needs the menu, the device and a day.'));

  _Till? _tillOrNull() {
    final book = _followBook();
    final catalog = ref.read(catalogProvider).value;
    final device = ref.read(deviceSessionProvider).value;
    final day = ref.read(businessDayProvider);
    final staff = ref.read(signedInStaffProvider);
    final date = switch (day) {
      BusinessDayOpen(:final date) || PreviousDayOpen(:final date) => date,
      BusinessDayClosed() => null,
    };
    if (book == null ||
        catalog == null ||
        device == null ||
        date == null ||
        staff == null) {
      return null;
    }
    return _Till(
      book: book,
      catalog: catalog,
      device: device,
      businessDate: businessDateOf(date),
      staffId: staff.id,
    );
  }
}

/// A payment of a split was not sent: its part, or what is left to pay, is
/// no longer what the cashier saw (another till took a payment, or changed
/// the split).
final class PartChanged implements Exception {
  const new();

  @override
  String toString() => 'PartChanged';
}

/// What an action needs of the till, taken once: above all the [book] it
/// reads and writes to its end.
class _Till {
  const new({
    required this.book,
    required this.catalog,
    required this.device,
    required this.businessDate,
    required this.staffId,
  });

  final OrderBook book;
  final Catalog catalog;
  final PairedDevice device;
  final String businessDate;
  final String staffId;
}

/// What a toast's Undo takes back.
@immutable
sealed class Undo {
  const new({required this.orderId});

  final String orderId;
}

/// An add: [lineId] is the line it made (taken off again), or the line it
/// merged into, which goes back to [previousQuantity].
final class UndoAdd extends Undo {
  const new({
    required super.orderId,
    required this.lineId,
    this.previousQuantity = 0,
  });

  final String lineId;

  /// 0 when the add made the line.
  final int previousQuantity;

  bool get merged => previousQuantity > 0;
}

/// A remove: [line] goes back on, at the end, with a new ID.
final class UndoRemove extends Undo {
  const new({required super.orderId, required this.line});

  final OrderLine line;
}

/// The member [memberId] taken off the order, or off the draft that will
/// take [orderId].
final class UndoRemoveMember extends Undo {
  const new({required super.orderId, required this.memberId});

  final String memberId;
}

/// The ticket's latest one-off news, for the screen to show as a toast
/// (`ref.listen`): the order on the ticket left it another way (cancelled
/// on another till, or refused by the server). Each piece of news is a new
/// object, so the same news twice is heard twice.
@Riverpod(keepAlive: true)
class TicketEvents extends _$TicketEvents {
  @override
  TicketEvent? build() => null;

  // A method, not a setter: news is told, not stored.
  // ignore: use_setters_to_change_properties
  void add(TicketEvent event) => state = event;
}

/// News from the ticket for a toast. Not const: each is its own.
sealed class TicketEvent {
  new();
}

/// The order on the ticket left it another way.
final class OrderGone extends TicketEvent {
  new(this.displayNumber);

  final String displayNumber;
}

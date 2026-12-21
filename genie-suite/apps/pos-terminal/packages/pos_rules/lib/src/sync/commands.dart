import 'package:meta/meta.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/order/discount.dart';
import 'package:pos_rules/src/order/line.dart';
import 'package:pos_rules/src/sync/context.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/payload_reader.dart';
import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/value_enum.dart';

/// Every command type the contracts have
/// (`apps/pos/resources/contracts/sync/commands/<type>.schema.json`, the
/// backend's `CommandTypes`), whether or not this app applies it yet.
abstract final class CommandTypes {
  static const List<String> known = [
    OrderOpened.typeName,
    LinesAdded.typeName,
    LineChanged.typeName,
    LinesRemoved.typeName,
    OrderNoteSet.typeName,
    OrderHeld.typeName,
    OrderResumed.typeName,
    OrderCancelled.typeName,
    DiscountApplied.typeName,
    DiscountRemoved.typeName,
    PaymentTaken.typeName,
    OrderCompleted.typeName,
    ReceiptRequested.typeName,
    OrderVoided.typeName,
    OrderRefunded.typeName,
    PaymentRefunded.typeName,
    BusinessDayOpened.typeName,
    OrderSeated.typeName,
    RoundSent.typeName,
    LineVoided.typeName,
    LinesTakeawaySet.typeName,
    BillPrinted.typeName,
    OrderMoved.typeName,
    OrdersMerged.typeName,
    SplitSet.typeName,
    SplitCleared.typeName,
    MemberLinked.typeName,
    MemberCaptured.typeName,
    MemberUnlinked.typeName,
    TaxInvoiceRequested.typeName,
    RoundStatusSet.typeName,
    RoundUncollected.typeName,
    DrawerOpened.typeName,
    FloatAdded.typeName,
    CashPickedUp.typeName,
    DrawerOpenedWithoutSale.typeName,
    DrawerCounted.typeName,
    StaffClockedIn.typeName,
    StaffClockedOut.typeName,
    TrainingStarted.typeName,
    TrainingEnded.typeName,
  ];
}

/// A command's payload, typed: one class per command type this app sends and
/// applies. Each reads its payload as strictly as the server
/// ([PayloadReader]) and writes it back with [toPayload].
///
/// Sealed: the reducers' `switch` names every command there is. A later slice
/// adds its commands here, its type's `fromPayload` to [parse], and its
/// handling to the reducer (`docs/plans/pos/notes-T4.md`, "For Part 2").
@immutable
sealed class SyncCommand {
  const new();

  /// The envelope's `type`, as `LinesAdded`.
  String get type;

  /// The command's fields, as its schema has them.
  Map<String, Object?> toPayload();

  /// The envelope's payload as its command: a [CommandRejected]
  /// (`unknown_command_type`, `invalid_command`), or an [UnsupportedCommand]
  /// for a type the contracts have that this app does not apply yet.
  ///
  /// [stored] reads an envelope from this device's outbox: it passed this
  /// strict reading when it was made, and once the server answered it its
  /// personal data was taken out (`ReceiptRequested.redact`,
  /// `MemberCaptured.redact`, `TaxInvoiceRequested.redact`), so a null
  /// address, phone or buyer is read as such; one made before B4b has no
  /// `provider_name` (`PaymentTaken`), read as null. Every other check is the
  /// same.
  static SyncCommand parse(CommandEnvelope envelope, {bool stored = false}) {
    final payload = envelope.payload;
    return switch (envelope.type) {
      OrderOpened.typeName => OrderOpened.fromPayload(payload),
      LinesAdded.typeName => LinesAdded.fromPayload(payload),
      LineChanged.typeName => LineChanged.fromPayload(payload),
      LinesRemoved.typeName => LinesRemoved.fromPayload(payload),
      OrderNoteSet.typeName => OrderNoteSet.fromPayload(payload),
      OrderHeld.typeName => OrderHeld.fromPayload(payload),
      OrderResumed.typeName => OrderResumed.fromPayload(payload),
      OrderCancelled.typeName => OrderCancelled.fromPayload(payload),
      OrderVoided.typeName => OrderVoided.fromPayload(payload),
      OrderRefunded.typeName => OrderRefunded.fromPayload(payload),
      PaymentRefunded.typeName => PaymentRefunded.fromPayload(payload),
      DiscountApplied.typeName => DiscountApplied.fromPayload(payload),
      DiscountRemoved.typeName => DiscountRemoved.fromPayload(payload),
      PaymentTaken.typeName => PaymentTaken.fromPayload(
        payload,
        stored: stored,
      ),
      OrderCompleted.typeName => OrderCompleted.fromPayload(payload),
      ReceiptRequested.typeName => ReceiptRequested.fromPayload(
        payload,
        stored: stored,
      ),
      BusinessDayOpened.typeName => BusinessDayOpened.fromPayload(payload),
      OrderSeated.typeName => OrderSeated.fromPayload(payload),
      RoundSent.typeName => RoundSent.fromPayload(payload),
      LineVoided.typeName => LineVoided.fromPayload(payload),
      LinesTakeawaySet.typeName => LinesTakeawaySet.fromPayload(payload),
      BillPrinted.typeName => BillPrinted.fromPayload(payload),
      OrderMoved.typeName => OrderMoved.fromPayload(payload),
      OrdersMerged.typeName => OrdersMerged.fromPayload(payload),
      SplitSet.typeName => SplitSet.fromPayload(payload),
      SplitCleared.typeName => SplitCleared.fromPayload(payload),
      MemberLinked.typeName => MemberLinked.fromPayload(payload),
      MemberCaptured.typeName => MemberCaptured.fromPayload(
        payload,
        stored: stored,
      ),
      MemberUnlinked.typeName => MemberUnlinked.fromPayload(payload),
      TaxInvoiceRequested.typeName => TaxInvoiceRequested.fromPayload(
        payload,
        stored: stored,
      ),
      TrainingStarted.typeName => TrainingStarted.fromPayload(payload),
      TrainingEnded.typeName => TrainingEnded.fromPayload(payload),
      RoundStatusSet.typeName => RoundStatusSet.fromPayload(payload),
      RoundUncollected.typeName => RoundUncollected.fromPayload(payload),
      DrawerOpened.typeName => DrawerOpened.fromPayload(payload),
      FloatAdded.typeName => FloatAdded.fromPayload(payload),
      CashPickedUp.typeName => CashPickedUp.fromPayload(payload),
      DrawerOpenedWithoutSale.typeName => DrawerOpenedWithoutSale.fromPayload(
        payload,
      ),
      DrawerCounted.typeName => DrawerCounted.fromPayload(payload),
      StaffClockedIn.typeName => StaffClockedIn.fromPayload(payload),
      StaffClockedOut.typeName => StaffClockedOut.fromPayload(payload),
      final type when CommandTypes.known.contains(type) =>
        throw UnsupportedCommand(type),
      final type => throw CommandRejected(
        RejectionCode.unknownCommandType,
        message: 'This server does not know the command type $type.',
      ),
    };
  }
}

/// A command about one order, which the order reducer applies to it.
sealed class OrderCommand extends SyncCommand {
  const new();

  String get orderId;

  /// The slice that ports this command's reducer, while this app only reads
  /// its payload (the reducers and `recordsOf` then answer an
  /// [UnsupportedCommand]); null for a command it applies.
  String? get deferredTo => null;
}

/// The limits on what order commands carry, as the backend's
/// `Order\Commands\Read`.
abstract final class OrderLimits {
  static const int maxQuantity = 999;
  static const int maxOptions = 50;
  static const int maxOptionQuantity = 99;
  static const int maxLineNote = 200;
  static const int maxOrderNote = 500;
  static const int maxReason = 200;
  static const int maxGuests = 99;
  static const int maxLineIds = 100;
  static const int maxSplitWeight = 9999;
}

/// A new order, named by the ID the device made and numbered from its
/// counter's sequence for the business day, which restarts each day. Sent
/// with the first line. A dine-in order is seated at a table of the outlet
/// with its guests (B9); a takeaway names neither. A practice order names the
/// device's open training session (B15); the server refuses any that does
/// (`training_mode`): practice orders stay on the tablet (B15r).
final class OrderOpened extends OrderCommand {
  const new({
    required this.orderId,
    required this.orderType,
    required this.number,
    required this.businessDate,
    this.tableId,
    this.guests,
    this.trainingSessionId,
  });

  /// [payload] read; a [CommandRejected] (`invalid_command`) when malformed.
  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final type = OrderType.values.byValue(
      reader.oneOf('type', [OrderType.takeaway.value, OrderType.dineIn.value]),
    );
    final number = reader.integer('number', 1, maxNumber);
    final businessDate = reader.date('business_date');
    final trainingSessionId =
        !reader.has('training_session_id') ||
            reader.isNull('training_session_id')
        ? null
        : reader.uuid7('training_session_id');
    String? tableId;
    int? guests;

    if (type == OrderType.dineIn) {
      tableId = reader.uuid('table_id');
      guests = reader.integer('guests', 1, OrderLimits.maxGuests);
    } else {
      for (final field in const ['table_id', 'guests']) {
        if (reader.has(field)) {
          reader.problem(field, 'is for a dine-in order only');
        }
      }
    }
    reader.finish();

    return OrderOpened(
      orderId: orderId,
      orderType: type,
      number: number,
      businessDate: businessDate,
      tableId: tableId,
      guests: guests,
      trainingSessionId: trainingSessionId,
    );
  }

  static const String typeName = 'OrderOpened';

  /// The highest order number of a counter.
  static const int maxNumber = 99999999;

  @override
  final String orderId;
  final OrderType orderType;
  final int number;

  /// `YYYY-MM-DD`: the business day the device has open.
  final String businessDate;

  /// The table a dine-in order is seated at, and its guests; null for a
  /// takeaway.
  final String? tableId;
  final int? guests;

  /// The device's open training session, for a practice order (B15); null
  /// for a real one, and then not sent.
  final String? trainingSessionId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'type': orderType.value,
    'number': number,
    'business_date': businessDate,
    if (tableId != null) 'table_id': tableId,
    if (guests != null) 'guests': guests,
    if (trainingSessionId != null) 'training_session_id': trainingSessionId,
  };
}

/// A line as a device adds it: a new ID, the item, and what the device sold
/// it as (its code, name, category and price, and each option's name and
/// price, from the device's catalogue).
@immutable
final class NewLine {
  new({
    required this.lineId,
    required this.itemId,
    required this.itemCode,
    required this.categoryId,
    required this.name,
    required this.itemPrice,
    required this.quantity,
    List<SoldOption> options = const [],
    this.note = '',
    this.takeaway = false,
  }) : options = List.unmodifiable(options);

  /// Reads one line; its problems go to the payload's reader.
  factory read(PayloadReader line) => NewLine(
    lineId: line.uuid7('line_id'),
    itemId: line.uuid('item_id'),
    itemCode: line.string('item_code', 20, 1),
    categoryId: line.uuid('category_id'),
    name: line.string('name', 100, 1),
    itemPrice: Money.sen(line.sen('item_price')),
    quantity: _atLeastOne(line.integer('quantity', 1, OrderLimits.maxQuantity)),
    options: readOptions(line),
    note: line.string('note', OrderLimits.maxLineNote),
    takeaway: line.boolean('takeaway'),
  );

  final String lineId;
  final String itemId;
  final String itemCode;
  final String categoryId;
  final String name;

  final Money itemPrice;
  final int quantity;
  final List<SoldOption> options;
  final String note;
  final bool takeaway;

  OrderLine toOrderLine() => OrderLine(
    id: lineId,
    itemId: itemId,
    itemCode: itemCode,
    categoryId: categoryId,
    name: name,
    itemPrice: itemPrice,
    quantity: quantity,
    options: options,
    note: note,
    takeaway: takeaway,
  );

  Map<String, Object?> toJson() => {
    'line_id': lineId,
    'item_id': itemId,
    'item_code': itemCode,
    'category_id': categoryId,
    'name': name,
    'item_price': itemPrice.sen,
    'quantity': quantity,
    'options': [for (final option in options) option.toJson()],
    'note': note,
    'takeaway': takeaway,
  };
}

/// Lines added to an open order, in order, and the bill the device showed
/// after. Each merges into the first like unsent line while the order merges
/// lines; otherwise it is added at the end.
final class LinesAdded extends OrderCommand {
  new({required this.orderId, required List<NewLine> lines, required this.bill})
    : lines = List.unmodifiable(lines);

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final lines = [
      for (final line in reader.objects('lines', 1, maxLines))
        NewLine.read(line),
    ];
    final bill = readBill(reader);

    final seen = <String>{};
    for (var index = 0; index < lines.length; index++) {
      if (!seen.add(lines[index].lineId)) {
        reader.problem(
          'lines.$index.line_id',
          'is the ID of another line in this command',
        );
      }
    }
    reader.finish();

    return LinesAdded(orderId: orderId, lines: lines, bill: bill);
  }

  static const String typeName = 'LinesAdded';
  static const int maxLines = 50;

  @override
  final String orderId;
  final List<NewLine> lines;
  final BillTotals bill;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'lines': [for (final line in lines) line.toJson()],
    'bill': bill.toJson(),
  };
}

/// An unsent line edited: its quantity, options (as sold now), note and
/// takeaway flag, all given, and the bill the device showed after. The item
/// and its price stay as first sold. An edited line does not merge into
/// another.
final class LineChanged extends OrderCommand {
  new({
    required this.orderId,
    required this.lineId,
    required this.quantity,
    required List<SoldOption> options,
    required this.note,
    required this.takeaway,
    required this.bill,
  }) : options = List.unmodifiable(options);

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final lineId = reader.uuid7('line_id');
    final quantity = reader.integer('quantity', 1, OrderLimits.maxQuantity);
    final options = readOptions(reader);
    final note = reader.string('note', OrderLimits.maxLineNote);
    final takeaway = reader.boolean('takeaway');
    final bill = readBill(reader);
    reader.finish();

    return LineChanged(
      orderId: orderId,
      lineId: lineId,
      quantity: quantity,
      options: options,
      note: note,
      takeaway: takeaway,
      bill: bill,
    );
  }

  static const String typeName = 'LineChanged';

  @override
  final String orderId;
  final String lineId;
  final int quantity;
  final List<SoldOption> options;
  final String note;
  final bool takeaway;
  final BillTotals bill;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'line_id': lineId,
    'quantity': quantity,
    'options': [for (final option in options) option.toJson()],
    'note': note,
    'takeaway': takeaway,
    'bill': bill.toJson(),
  };
}

/// Unsent lines taken off an open order (the trash on a line, or "Clear new
/// items"), all or none, and the bill the device showed after.
final class LinesRemoved extends OrderCommand {
  new({
    required this.orderId,
    required List<String> lineIds,
    required this.bill,
  }) : lineIds = List.unmodifiable(lineIds);

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final lineIds = reader.uuid7s('line_ids', 1, maxLines);
    final bill = readBill(reader);
    reader.finish();

    return LinesRemoved(orderId: orderId, lineIds: lineIds, bill: bill);
  }

  static const String typeName = 'LinesRemoved';
  static const int maxLines = 100;

  @override
  final String orderId;
  final List<String> lineIds;
  final BillTotals bill;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'line_ids': lineIds,
    'bill': bill.toJson(),
  };
}

/// The order note, printed on the kitchen ticket for the whole order; an
/// empty note removes it.
final class OrderNoteSet extends OrderCommand {
  const new({required this.orderId, required this.note});

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final note = reader.string('note', OrderLimits.maxOrderNote);
    reader.finish();

    return OrderNoteSet(orderId: orderId, note: note);
  }

  static const String typeName = 'OrderNoteSet';

  @override
  final String orderId;
  final String note;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {'order_id': orderId, 'note': note};
}

/// An open walk-in order put aside, to be resumed on any device of the
/// outlet. It keeps its number.
final class OrderHeld extends OrderCommand {
  const new({required this.orderId});

  factory fromPayload(Map<String, Object?> payload) =>
      OrderHeld(orderId: _orderIdOnly(payload));

  static const String typeName = 'OrderHeld';

  @override
  final String orderId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {'order_id': orderId};
}

/// A held order back on a ticket.
final class OrderResumed extends OrderCommand {
  const new({required this.orderId});

  factory fromPayload(Map<String, Object?> payload) =>
      OrderResumed(orderId: _orderIdOnly(payload));

  static const String typeName = 'OrderResumed';

  @override
  final String orderId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {'order_id': orderId};
}

/// An unpaid order dropped at the counter, open or held, with a reason's text
/// from the catalogue's cancel list, filed under the device's business day.
final class OrderCancelled extends OrderCommand {
  const new({
    required this.orderId,
    required this.reason,
    required this.businessDate,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final reason = reader.string('reason', OrderLimits.maxReason, 1);
    final businessDate = reader.date('business_date');
    reader.finish();

    return OrderCancelled(
      orderId: orderId,
      reason: reason,
      businessDate: businessDate,
    );
  }

  static const String typeName = 'OrderCancelled';

  @override
  final String orderId;
  final String reason;
  final String businessDate;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'reason': reason,
    'business_date': businessDate,
  };
}

/// An unpaid open order voided (B8): closed because the kitchen has it, with
/// a void reason's text and the manager's `void_unpaid_order`, filed under
/// the device's business day. Unlike a cancellation, it is counted as a void.
final class OrderVoided extends OrderCommand {
  const new({
    required this.orderId,
    required this.reason,
    required this.businessDate,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final reason = reader.string('reason', OrderLimits.maxReason, 1);
    final businessDate = reader.date('business_date');
    reader.finish();

    return OrderVoided(
      orderId: orderId,
      reason: reason,
      businessDate: businessDate,
    );
  }

  static const String typeName = 'OrderVoided';

  @override
  final String orderId;
  final String reason;
  final String businessDate;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'reason': reason,
    'business_date': businessDate,
  };
}

/// The outlet's business day opened at a till, offline if need be. Needs a
/// manager (`open_business_day`), by role or the envelope's approval. Opening
/// a date another device opened already is a no-op: they are one day.
final class BusinessDayOpened extends SyncCommand {
  const new({required this.businessDate});

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final businessDate = reader.date('business_date');
    reader.finish();

    return BusinessDayOpened(businessDate: businessDate);
  }

  static const String typeName = 'BusinessDayOpened';

  final String businessDate;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {'business_date': businessDate};
}

/// An open takeaway ticket seated at a table (B9): it becomes dine-in in
/// place, keeping its ID, number and lines.
final class OrderSeated extends OrderCommand {
  const new({
    required this.orderId,
    required this.tableId,
    required this.guests,
    required this.bill,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final tableId = reader.uuid('table_id');
    final guests = reader.integer('guests', 1, OrderLimits.maxGuests);
    final bill = readBill(reader);
    reader.finish();

    return OrderSeated(
      orderId: orderId,
      tableId: tableId,
      guests: guests,
      bill: bill,
    );
  }

  static const String typeName = 'OrderSeated';

  @override
  final String orderId;
  final String tableId;
  final int guests;
  final BillTotals bill;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'table_id': tableId,
    'guests': guests,
    'bill': bill.toJson(),
  };
}

/// An order's unsent lines sent to the kitchen as one round, named by the
/// device (B9); a takeaway sends one too, new on the Queue (B12a).
final class RoundSent extends OrderCommand {
  new({
    required this.orderId,
    required this.roundId,
    required List<String> lineIds,
  }) : lineIds = List.unmodifiable(lineIds);

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final roundId = reader.uuid7('round_id');
    final lineIds = reader.uuid7s('line_ids', 1, OrderLimits.maxLineIds);
    reader.finish();

    return RoundSent(orderId: orderId, roundId: roundId, lineIds: lineIds);
  }

  static const String typeName = 'RoundSent';

  @override
  final String orderId;
  final String roundId;
  final List<String> lineIds;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'round_id': roundId,
    'line_ids': lineIds,
  };
}

/// A sent or served line voided with a reason's text (B9).
final class LineVoided extends OrderCommand {
  const new({
    required this.orderId,
    required this.lineId,
    required this.reason,
    required this.bill,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final lineId = reader.uuid7('line_id');
    final reason = reader.string('reason', OrderLimits.maxReason, 1);
    final bill = readBill(reader);
    reader.finish();

    return LineVoided(
      orderId: orderId,
      lineId: lineId,
      reason: reason,
      bill: bill,
    );
  }

  static const String typeName = 'LineVoided';

  @override
  final String orderId;
  final String lineId;
  final String reason;
  final BillTotals bill;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'line_id': lineId,
    'reason': reason,
    'bill': bill.toJson(),
  };
}

/// A table's lines, sent or not, set to takeaway or back (B9).
final class LinesTakeawaySet extends OrderCommand {
  new({
    required this.orderId,
    required List<String> lineIds,
    required this.takeaway,
    required this.bill,
  }) : lineIds = List.unmodifiable(lineIds);

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final lineIds = reader.uuid7s('line_ids', 1, OrderLimits.maxLineIds);
    final takeaway = reader.boolean('takeaway');
    final bill = readBill(reader);
    reader.finish();

    return LinesTakeawaySet(
      orderId: orderId,
      lineIds: lineIds,
      takeaway: takeaway,
      bill: bill,
    );
  }

  static const String typeName = 'LinesTakeawaySet';

  @override
  final String orderId;
  final List<String> lineIds;
  final bool takeaway;
  final BillTotals bill;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'line_ids': lineIds,
    'takeaway': takeaway,
    'bill': bill.toJson(),
  };
}

/// The table's bill printed (B9).
final class BillPrinted extends OrderCommand {
  const new({required this.orderId});

  factory fromPayload(Map<String, Object?> payload) =>
      BillPrinted(orderId: _orderIdOnly(payload));

  static const String typeName = 'BillPrinted';

  @override
  final String orderId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {'order_id': orderId};
}

/// A table's order moved to another table (B9).
final class OrderMoved extends OrderCommand {
  const new({required this.orderId, required this.tableId});

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final tableId = reader.uuid('table_id');
    reader.finish();

    return OrderMoved(orderId: orderId, tableId: tableId);
  }

  static const String typeName = 'OrderMoved';

  @override
  final String orderId;
  final String tableId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'table_id': tableId,
  };
}

/// Two tables' orders merged (B9): [sourceOrderId] into [orderId], the target.
/// It changes two orders, so it is applied with both in hand:
/// `OrderReducer.merge` (`SyncReducers.applyMerge`), as the backend's
/// `OrderReducer::merge`.
final class OrdersMerged extends OrderCommand {
  const new({
    required this.orderId,
    required this.sourceOrderId,
    required this.bill,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final sourceOrderId = reader.uuid7('source_order_id');
    final bill = readBill(reader);
    reader.finish();

    return OrdersMerged(
      orderId: orderId,
      sourceOrderId: sourceOrderId,
      bill: bill,
    );
  }

  static const String typeName = 'OrdersMerged';

  @override
  final String orderId;
  final String sourceOrderId;
  final BillTotals bill;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'source_order_id': sourceOrderId,
    'bill': bill.toJson(),
  };
}

/// The bill split as the cashier set it at Continue to pay (B10): its mode
/// and its parts, each named by the device with its amount fixed now.
/// Beyond the schema: a part is named once, a line once within a part, and a
/// check's bill totals its amount.
final class SplitSet extends OrderCommand {
  new({
    required this.orderId,
    required this.splitId,
    required this.mode,
    required List<SplitPart> parts,
  }) : parts = List.unmodifiable(parts);

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final splitId = reader.uuid7('split_id');
    final mode = SplitMode.values.byValue(
      reader.oneOf('mode', [for (final mode in SplitMode.values) mode.value]),
    );

    final parts = <SplitPart>[];
    final partReaders = reader.objects('parts', 0, maxParts);
    for (var index = 0; index < partReaders.length; index++) {
      final part = _readPart(partReaders[index], mode);
      if (parts.any((each) => each.id == part.id)) {
        reader.problem(
          'parts.$index.part_id',
          'is listed twice: each part has its own ID',
        );
      }
      parts.add(part);
    }
    if (mode == SplitMode.amount && partReaders.isNotEmpty) {
      reader.problem(
        'parts',
        'a split by amount sets no parts ahead: each payment is its own '
            'part, so must be []',
      );
    }
    reader.finish();

    return SplitSet(
      orderId: orderId,
      splitId: splitId,
      mode: mode,
      parts: parts,
    );
  }

  static SplitPart _readPart(PayloadReader part, SplitMode mode) {
    final id = part.uuid7('part_id');
    final amount = part.sen('amount');

    final lines = <SplitPartLine>[];
    final lineReaders = part.objects('lines', 0, OrderLimits.maxLineIds);
    for (var index = 0; index < lineReaders.length; index++) {
      final line = lineReaders[index];
      final lineId = line.uuid7('line_id');
      if (lines.any((each) => each.lineId == lineId)) {
        part.problem(
          'lines.$index.line_id',
          'is listed twice: a line is shared once within a part, by its '
              'weight',
        );
      }
      lines.add(
        SplitPartLine(
          lineId: lineId,
          weight: _atLeastOne(
            line.integer('weight', 1, OrderLimits.maxSplitWeight),
          ),
          gross: Money.sen(line.sen('gross')),
          discount: Money.sen(line.sen('discount')),
          net: Money.sen(line.sen('net')),
        ),
      );
    }

    final billReader = part.object('bill', nullable: true);
    final bill = billReader == null ? null : _readFigures(billReader);

    if (mode == SplitMode.item) {
      if (bill == null) {
        part.problem('bill', 'a check by item carries its bill');
      } else if (bill.total.sen != amount) {
        part.problem('bill.total', "is the check's amount, $amount sen");
      }
    } else {
      if (lines.isNotEmpty) {
        part.problem('lines', 'a part split equally has no lines: must be []');
      }
      if (bill != null) {
        part.problem(
          'bill',
          'a part split equally has no bill of its own: must be null',
        );
      }
    }

    return SplitPart(
      id: id,
      amount: Money.sen(amount),
      lines: lines,
      bill: bill,
    );
  }

  static const String typeName = 'SplitSet';

  /// The most parts: a check for each guest of the largest table.
  static const int maxParts = OrderLimits.maxGuests;

  @override
  final String orderId;
  final String splitId;
  final SplitMode mode;
  final List<SplitPart> parts;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'split_id': splitId,
    'mode': mode.value,
    'parts': [
      for (final part in parts)
        {
          'part_id': part.id,
          'amount': part.amount.sen,
          'lines': [for (final line in part.lines) line.toJson()],
          'bill': part.bill?.toJson(),
        },
    ],
  };
}

/// The order's split dropped: the one it names (B10).
final class SplitCleared extends OrderCommand {
  const new({required this.orderId, required this.splitId});

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final splitId = reader.uuid7('split_id');
    reader.finish();

    return SplitCleared(orderId: orderId, splitId: splitId);
  }

  static const String typeName = 'SplitCleared';

  @override
  final String orderId;
  final String splitId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'split_id': splitId,
  };
}

/// The member an order earns for, set or dropped (B11): on an open or held
/// order, and on a sold one until its closing business day closes.
sealed class MemberCommand extends OrderCommand {
  const new();
}

/// A member the CDP found by mobile number or signed up at the till, linked
/// to the order (B11), replacing any member or capture.
final class MemberLinked extends MemberCommand {
  const new({required this.orderId, required this.memberId});

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final memberId = reader.uuid('member_id');
    reader.finish();

    return MemberLinked(orderId: orderId, memberId: memberId);
  }

  static const String typeName = 'MemberLinked';

  @override
  final String orderId;

  /// The CDP's member ID.
  final String memberId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'member_id': memberId,
  };
}

/// A customer's mobile number, and their name, email and consent, taken on
/// the order with no CDP to hand (B11): the CDP makes the member from the
/// completed order.
///
/// Personal data (PDPA). It lives in this command alone, until the server
/// has answered it: the order's document only says a capture was made
/// ([OrderMember]), and [redact] strips the phone, name and email from the
/// stored command once it is answered (as the server keeps it). It is never
/// in a log line: [toString] names the order only.
final class MemberCaptured extends MemberCommand {
  const new({
    required this.orderId,
    required this.phone,
    required this.firstName,
    required this.email,
    required this.smsConsent,
    required this.emailConsent,
    required this.whatsappConsent,
  });

  /// [stored]: an envelope from this device's outbox, whose phone may have
  /// been taken out once answered ([redact]): then [phone] is null.
  factory fromPayload(Map<String, Object?> payload, {bool stored = false}) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final redacted = stored && reader.isNull('phone');
    var phone = redacted ? null : reader.string('phone', 16, 9);
    if (phone != null && phone != '' && !_phone.hasMatch(phone)) {
      reader.problem(
        'phone',
        'must be a mobile number in E.164, as +60123456789',
      );
      phone = '';
    }
    final firstName = reader.isNull('first_name')
        ? null
        : reader.string('first_name', 100, 1);
    var email = reader.isNull('email') ? null : reader.string('email', 255, 3);
    if (email != null && email != '' && !_email.hasMatch(email)) {
      reader.problem('email', 'must be an email address');
      email = '';
    }
    var sms = false;
    var emailConsent = false;
    var whatsapp = false;
    final consent = reader.object('consent');
    if (consent != null) {
      sms = consent.boolean('sms');
      emailConsent = consent.boolean('email');
      whatsapp = consent.boolean('whatsapp');
    }
    reader.finish();

    return MemberCaptured(
      orderId: orderId,
      phone: phone,
      firstName: firstName,
      email: email,
      smsConsent: sms,
      emailConsent: emailConsent,
      whatsappConsent: whatsapp,
    );
  }

  static const String typeName = 'MemberCaptured';

  /// A mobile number in E.164: a plus, then 8 to 15 digits.
  static final RegExp _phone = RegExp(r'^\+[1-9][0-9]{7,14}$');

  /// An address as typed, as `ReceiptRequested` takes one.
  static final RegExp _email = RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$');

  /// The payload fields that are personal data.
  static const List<String> personalFields = ['phone', 'first_name', 'email'];

  /// [envelope] as the server keeps it once answered: a `MemberCaptured`
  /// without its phone, name and email (the consent stays); any other
  /// command as it is.
  static CommandEnvelope redact(CommandEnvelope envelope) {
    if (envelope.type != typeName) return envelope;
    return CommandEnvelope(
      commandId: envelope.commandId,
      sequence: envelope.sequence,
      type: envelope.type,
      occurredAt: envelope.occurredAt,
      staffId: envelope.staffId,
      approval: envelope.approval,
      payload: {
        for (final entry in envelope.payload.entries)
          entry.key: personalFields.contains(entry.key) ? null : entry.value,
      },
    );
  }

  @override
  final String orderId;

  /// E.164, as `+60123456789`; null only on a stored envelope the server
  /// has answered ([redact]).
  final String? phone;
  final String? firstName;
  final String? email;
  final bool smsConsent;
  final bool emailConsent;
  final bool whatsappConsent;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'phone': phone,
    'first_name': firstName,
    'email': email,
    'consent': {
      'sms': smsConsent,
      'email': emailConsent,
      'whatsapp': whatsappConsent,
    },
  };

  @override
  String toString() => 'MemberCaptured(order: $orderId)';
}

/// The order's member or capture dropped (B11).
final class MemberUnlinked extends MemberCommand {
  const new({required this.orderId});

  factory fromPayload(Map<String, Object?> payload) =>
      MemberUnlinked(orderId: _orderIdOnly(payload));

  static const String typeName = 'MemberUnlinked';

  @override
  final String orderId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {'order_id': orderId};
}

/// A kitchen round moved on the Queue (B12a): Start (`preparing`), Ready
/// (its sent lines served) or Collected. Forward only: a move to the round's
/// status or behind it changes nothing.
final class RoundStatusSet extends OrderCommand {
  const new({
    required this.orderId,
    required this.roundId,
    required this.status,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final roundId = reader.uuid7('round_id');
    final status = RoundStatus.values.byValue(
      reader.oneOf('status', [
        RoundStatus.preparing.value,
        RoundStatus.ready.value,
        RoundStatus.collected.value,
      ]),
    );
    reader.finish();

    return RoundStatusSet(orderId: orderId, roundId: roundId, status: status);
  }

  static const String typeName = 'RoundStatusSet';

  @override
  final String orderId;
  final String roundId;

  /// The status the round moves to: never [RoundStatus.newRound].
  final RoundStatus status;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'round_id': roundId,
    'status': status.value,
  };
}

/// The Undo after Collected: the round back to ready (B12a).
final class RoundUncollected extends OrderCommand {
  const new({required this.orderId, required this.roundId});

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final roundId = reader.uuid7('round_id');
    reader.finish();

    return RoundUncollected(orderId: orderId, roundId: roundId);
  }

  static const String typeName = 'RoundUncollected';

  @override
  final String orderId;
  final String roundId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'round_id': roundId,
  };
}

/// A catalogue discount on an open order, as the device's catalogue had it
/// (its code, name and terms as sold), and the bill the device showed after.
/// An item discount names the line it comes off (`line_id`), or none for the
/// first line of its category with no discount.
final class DiscountApplied extends OrderCommand {
  const new({
    required this.orderId,
    required this.discountId,
    required this.code,
    required this.name,
    required this.terms,
    required this.lineId,
    required this.bill,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final discountId = reader.uuid('discount_id');
    final code = reader.string('code', 20, 1);
    final name = reader.string('name', 100, 1);
    final level = DiscountLevel.values.byValue(
      reader.oneOf('level', [
        for (final level in DiscountLevel.values) level.value,
      ]),
    );
    final percent = reader.isNull('percent_bp')
        ? null
        : reader.integer('percent_bp', 1, Rate.whole);
    final amount = reader.isNull('amount') ? null : reader.sen('amount');
    final cap = reader.isNull('cap') ? null : reader.sen('cap');
    final categoryId = reader.isNull('category_id')
        ? null
        : reader.uuid('category_id');
    final lineId = reader.isNull('line_id') ? null : reader.uuid7('line_id');
    final bill = readBill(reader);

    if ((percent == null) == (amount == null)) {
      reader.problem('percent_bp', 'give a percentage or an amount, not both');
    }
    if (cap != null && percent == null) {
      reader.problem('cap', 'caps a percentage only: must be null');
    }
    if (level == DiscountLevel.item &&
        categoryId == null &&
        reader.has('category_id')) {
      reader.problem('category_id', 'an item discount names its category');
    }
    if (level == DiscountLevel.bill && categoryId != null) {
      reader.problem(
        'category_id',
        'a bill discount has no category: must be null',
      );
    }
    if (level == DiscountLevel.bill && lineId != null) {
      reader.problem(
        'line_id',
        'a bill discount goes on no line: must be null',
      );
    }
    reader.finish();

    return DiscountApplied(
      orderId: orderId,
      discountId: discountId,
      code: code,
      name: name,
      terms: DiscountTerms(
        level: level,
        rate: percent == null ? null : Rate.basisPoints(percent),
        amount: amount == null ? null : Money.sen(amount),
        cap: cap == null ? null : Money.sen(cap),
        categoryId: categoryId,
      ),
      lineId: lineId,
      bill: bill,
    );
  }

  static const String typeName = 'DiscountApplied';

  @override
  final String orderId;
  final String discountId;
  final String code;
  final String name;
  final DiscountTerms terms;
  final String? lineId;
  final BillTotals bill;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'discount_id': discountId,
    'code': code,
    'name': name,
    ...terms.toJson(),
    'line_id': lineId,
    'bill': bill.toJson(),
  };
}

/// A discount taken off an open order, and the bill the device showed after.
/// Never needs an approval.
final class DiscountRemoved extends OrderCommand {
  const new({
    required this.orderId,
    required this.discountId,
    required this.bill,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final discountId = reader.uuid('discount_id');
    final bill = readBill(reader);
    reader.finish();

    return DiscountRemoved(
      orderId: orderId,
      discountId: discountId,
      bill: bill,
    );
  }

  static const String typeName = 'DiscountRemoved';

  @override
  final String orderId;
  final String discountId;
  final BillTotals bill;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'discount_id': discountId,
    'bill': bill.toJson(),
  };
}

/// A payment taken on an order, as the till took it (B6, B10): what it
/// settles of the bill ([amount], in sen), cash's 5-sen [rounding] on it and
/// the cash [received]; a card, DuitNow QR or e-wallet payment's slip
/// details; an offline card or e-wallet payment's [reason]. Filed under the
/// device's business day. [partId] names a split part it pays, and
/// [receiptToken] is that part's own e-receipt token; both null otherwise.
final class PaymentTaken extends OrderCommand {
  const new({
    required this.orderId,
    required this.paymentId,
    required this.tender,
    required this.amount,
    required this.rounding,
    required this.received,
    required this.offline,
    required this.reason,
    required this.provider,
    required this.providerName,
    required this.approvalCode,
    required this.traceNumber,
    required this.reference,
    required this.businessDate,
    this.partId,
    this.receiptToken,
  });

  /// [stored]: an envelope from this device's outbox, which may have been
  /// made before B4b, with no `provider_name`: its provider is then read
  /// with [providerName] null.
  factory fromPayload(Map<String, Object?> payload, {bool stored = false}) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final paymentId = reader.uuid7('payment_id');
    final tender = Tender.values.byValue(
      reader.oneOf('tender', [
        for (final tender in Tender.values) tender.value,
      ]),
    );
    final amount = reader.integer('amount', 1, maxAmount);
    final rounding = reader.integer('rounding', -2, 2);
    final received = reader.isNull('received') ? null : reader.sen('received');
    final offline = reader.boolean('offline');
    final reason = reader.isNull('reason')
        ? null
        : reader.string('reason', OrderLimits.maxReason, 1);
    final provider = reader.isNull('provider')
        ? null
        : reader.string('provider', 50, 1);
    final providerName =
        !reader.has('provider_name') || reader.isNull('provider_name')
        ? null
        : reader.string('provider_name', CatalogTenderOption.maxName, 1);
    final approvalCode = reader.isNull('approval_code')
        ? null
        : reader.string('approval_code', 20, 1);
    final traceNumber = reader.isNull('trace_number')
        ? null
        : reader.string('trace_number', 20, 1);
    final reference = reader.isNull('reference')
        ? null
        : reader.string('reference', 64, 1);
    final businessDate = reader.date('business_date');
    final partId = reader.isNull('part_id') ? null : reader.uuid7('part_id');
    final receiptToken = reader.isNull('receipt_token')
        ? null
        : reader.string('receipt_token', 32, 32);
    if (receiptToken != null &&
        receiptToken != '' &&
        !OrderCompleted.token.hasMatch(receiptToken)) {
      reader.problem('receipt_token', OrderCompleted.tokenProblem);
    }

    if (tender.isCash) {
      if (received == null && reader.has('received')) {
        reader.problem('received', 'a cash payment says the cash received');
      } else if (received != null && received < amount + rounding) {
        reader.problem('received', 'must cover the amount and its rounding');
      }
      for (final (field, value) in [
        ('provider', provider),
        ('provider_name', providerName),
        ('approval_code', approvalCode),
        ('trace_number', traceNumber),
        ('reference', reference),
      ]) {
        if (value != null) {
          reader.problem(
            field,
            'is for card, DuitNow QR and e-wallet payments: must be null for '
            'cash',
          );
        }
      }
    } else {
      if (rounding != 0) {
        reader.problem('rounding', 'only cash is rounded: must be 0');
      }
      if (received != null) {
        reader.problem('received', 'is for cash: must be null');
      }
      final beforeNames = stored && !reader.has('provider_name');
      if (provider != null && providerName == null && !beforeNames) {
        reader.problem(
          'provider_name',
          'a provider gives its name, as the till showed it',
        );
      } else if (provider == null && providerName != null) {
        reader.problem(
          'provider_name',
          'is the name of a provider: must be null without one',
        );
      }
    }

    if (offline && !tender.canBeOffline) {
      reader.problem(
        'offline',
        'only a card or e-wallet payment is taken offline',
      );
    } else if (offline && reason == null && reader.has('reason')) {
      reader.problem('reason', 'an offline payment gives its reason');
    } else if (!offline && reason != null) {
      reader.problem('reason', 'is for an offline payment: must be null');
    }
    reader.finish();

    return PaymentTaken(
      orderId: orderId,
      paymentId: paymentId,
      tender: tender,
      amount: Money.sen(amount),
      rounding: Money.sen(rounding),
      received: received == null ? null : Money.sen(received),
      offline: offline,
      reason: reason,
      provider: provider,
      providerName: providerName,
      approvalCode: approvalCode,
      traceNumber: traceNumber,
      reference: reference,
      businessDate: businessDate,
      partId: partId,
      receiptToken: receiptToken,
    );
  }

  static const String typeName = 'PaymentTaken';

  /// The most one payment settles: RM 10,000,000.00.
  static const int maxAmount = 1000000000;

  @override
  final String orderId;
  final String paymentId;
  final Tender tender;
  final Money amount;
  final Money rounding;
  final Money? received;
  final bool offline;
  final String? reason;

  /// A tender option's code (the catalogue's `tender_options`): the card
  /// type or e-wallet picked on the record form; null when none was.
  final String? provider;

  /// The tender option's name as the till showed it, kept as sold: given
  /// with a [provider], null without one (B4b).
  final String? providerName;
  final String? approvalCode;
  final String? traceNumber;
  final String? reference;
  final String businessDate;
  final String? partId;
  final String? receiptToken;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'payment_id': paymentId,
    'tender': tender.value,
    'amount': amount.sen,
    'rounding': rounding.sen,
    'received': received?.sen,
    'offline': offline,
    'reason': reason,
    'provider': provider,
    'provider_name': providerName,
    'approval_code': approvalCode,
    'trace_number': traceNumber,
    'reference': reference,
    'business_date': businessDate,
    'part_id': partId,
    'receipt_token': receiptToken,
  };
}

/// The order paid and completed, with the device's last bill, the e-receipt
/// token the device made (so the QR works offline), filed under its business
/// day.
final class OrderCompleted extends OrderCommand {
  const new({
    required this.orderId,
    required this.bill,
    required this.receiptToken,
    required this.businessDate,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final bill = readBill(reader);
    final receiptToken = reader.string('receipt_token', 32, 32);
    if (receiptToken != '' && !token.hasMatch(receiptToken)) {
      reader.problem('receipt_token', tokenProblem);
    }
    final businessDate = reader.date('business_date');
    reader.finish();

    return OrderCompleted(
      orderId: orderId,
      bill: bill,
      receiptToken: receiptToken,
      businessDate: businessDate,
    );
  }

  static const String typeName = 'OrderCompleted';

  /// An e-receipt token: 32 lowercase hex characters (128 random bits).
  static final RegExp token = RegExp(r'^[0-9a-f]{32}$');

  static const String tokenProblem =
      'must be 32 lowercase hex characters (128 random bits)';

  @override
  final String orderId;
  final BillTotals bill;
  final String receiptToken;
  final String businessDate;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'bill': bill.toJson(),
    'receipt_token': receiptToken,
    'business_date': businessDate,
  };
}

/// A receipt asked for on the Paid card: printed, emailed to [email], or as
/// the e-receipt's QR; the order's own ([paymentId] null) or one payment's
/// (a split part's, B10).
///
/// The address is personal data (PDPA): it travels in the command only, the
/// order's document never holds it, [redact] takes it out of the stored
/// command once the server has answered (as the server keeps it), and
/// [toString] and the payload's problems never repeat it.
final class ReceiptRequested extends OrderCommand {
  const new({
    required this.orderId,
    required this.kind,
    this.email,
    this.paymentId,
  });

  /// [stored]: an envelope from this device's outbox, whose address may have
  /// been taken out once answered ([redact]): then an email receipt's
  /// [email] is null.
  factory fromPayload(Map<String, Object?> payload, {bool stored = false}) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final kind = ReceiptKind.values.byValue(
      reader.oneOf('kind', [for (final kind in ReceiptKind.values) kind.value]),
    );
    final email = reader.isNull('email')
        ? null
        : reader.string('email', 254, 3);
    final paymentId = reader.isNull('payment_id')
        ? null
        : reader.uuid7('payment_id');

    if (kind == ReceiptKind.email &&
        email == null &&
        reader.has('email') &&
        !stored) {
      reader.problem('email', 'an email receipt gives the address');
    } else if (kind == ReceiptKind.email &&
        email != null &&
        email != '' &&
        !emailPattern.hasMatch(email)) {
      reader.problem('email', 'must be an email address');
    } else if (kind != ReceiptKind.email && email != null) {
      reader.problem('email', 'is for an email receipt: must be null');
    }
    reader.finish();

    return ReceiptRequested(
      orderId: orderId,
      kind: kind,
      email: email,
      paymentId: paymentId,
    );
  }

  static const String typeName = 'ReceiptRequested';

  /// An address as typed: something, an @, a domain with a dot; the mail
  /// server is the real check.
  static final RegExp emailPattern = RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$');

  /// Whether [email] is an address the command takes (3 to 254 characters,
  /// [emailPattern]).
  static bool isEmail(String email) {
    final length = email.runes.length;
    return length >= 3 && length <= 254 && emailPattern.hasMatch(email);
  }

  /// [envelope] as the server keeps it once answered: a `ReceiptRequested`
  /// without its address (the backend's `ReceiptRequested::withoutAddress`);
  /// any other command as it is.
  static CommandEnvelope redact(CommandEnvelope envelope) {
    if (envelope.type != typeName || envelope.payload['email'] == null) {
      return envelope;
    }
    return CommandEnvelope(
      commandId: envelope.commandId,
      sequence: envelope.sequence,
      type: envelope.type,
      occurredAt: envelope.occurredAt,
      staffId: envelope.staffId,
      approval: envelope.approval,
      payload: {...envelope.payload, 'email': null},
    );
  }

  @override
  final String orderId;
  final ReceiptKind kind;

  /// An email receipt's address; null for the others, and on a stored
  /// envelope the server has answered ([redact]).
  final String? email;
  final String? paymentId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'kind': kind.value,
    'email': email,
    'payment_id': paymentId,
  };

  @override
  String toString() => 'ReceiptRequested(order: $orderId, ${kind.value})';
}

/// The device's bill after the command, each figure in sen: read whole, or
/// not at all when it has problems.
BillTotals readBill(PayloadReader payload) =>
    _readFigures(payload.object('bill'));

BillTotals _readFigures(PayloadReader? bill) {
  Money figure(String field) => Money.sen(bill?.sen(field) ?? 0);
  return BillTotals(
    gross: figure('gross'),
    discount: figure('discount'),
    net: figure('net'),
    serviceCharge: figure('service_charge'),
    tax: figure('tax'),
    total: figure('total'),
  );
}

/// A line's options as sold, each group and option at most once.
List<SoldOption> readOptions(PayloadReader line) {
  final options = <SoldOption>[];
  final seen = <String>{};
  final readers = line.objects('options', 0, OrderLimits.maxOptions);

  for (var index = 0; index < readers.length; index++) {
    final option = readers[index];
    final groupId = option.uuid('group_id');
    final optionId = option.uuid('option_id');
    final name = option.string('name', 100, 1);
    final price = option.sen('price');
    final quantity = option.integer(
      'quantity',
      1,
      OrderLimits.maxOptionQuantity,
    );

    if (!seen.add('$groupId $optionId')) {
      line.problem(
        'options.$index',
        'repeats an option: give it once, with its quantity',
      );
    }
    options.add(
      SoldOption(
        groupId: groupId,
        optionId: optionId,
        name: name,
        price: Money.sen(price),
        quantity: _atLeastOne(quantity),
      ),
    );
  }
  return options;
}

/// A full tax invoice asked for on the order (B14a), for a business buyer,
/// at the checkout or after payment: a manager on their own, or a cashier
/// with a manager's `issue_tax_invoice` approval (without one it is applied
/// and flagged). The device names the invoice ([taxInvoiceId], a UUIDv7);
/// the server numbers it once the order is sold and submits it to LHDN. One
/// per order from the till.
///
/// The [buyer] is personal data (PDPA). It lives in this command alone, until
/// the server has answered it: the order's document only says an invoice was
/// asked for ([OrderTaxInvoice]), and [redact] takes the buyer out of the
/// stored command once it is answered (as the server keeps it). It is never
/// in a log line: [toString] names the order only, and a problem with a field
/// never repeats its value.
final class TaxInvoiceRequested extends OrderCommand {
  const new({
    required this.orderId,
    required this.taxInvoiceId,
    required this.buyer,
  });

  /// [stored]: an envelope from this device's outbox, whose buyer may have
  /// been taken out once answered ([redact]): then [buyer] is null.
  factory fromPayload(Map<String, Object?> payload, {bool stored = false}) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final taxInvoiceId = reader.uuid7('tax_invoice_id');
    final buyerReader = reader.object('buyer', nullable: stored);
    final buyer = buyerReader == null
        ? null
        : TaxInvoiceBuyer.read(buyerReader);
    reader.finish();

    return TaxInvoiceRequested(
      orderId: orderId,
      taxInvoiceId: taxInvoiceId,
      buyer: buyer,
    );
  }

  static const String typeName = 'TaxInvoiceRequested';

  /// [envelope] as the server keeps it once answered: a
  /// `TaxInvoiceRequested` without its buyer (the invoice's ID stays; the
  /// backend's `TaxInvoiceRequested::withoutBuyer`); any other command as it
  /// is.
  static CommandEnvelope redact(CommandEnvelope envelope) {
    if (envelope.type != typeName || envelope.payload['buyer'] == null) {
      return envelope;
    }
    return CommandEnvelope(
      commandId: envelope.commandId,
      sequence: envelope.sequence,
      type: envelope.type,
      occurredAt: envelope.occurredAt,
      staffId: envelope.staffId,
      approval: envelope.approval,
      payload: {...envelope.payload, 'buyer': null},
    );
  }

  @override
  final String orderId;

  /// The invoice's ID, made by the device: the order's
  /// [OrderTaxInvoice.id] and the feed's `tax_invoice` record's.
  final String taxInvoiceId;

  /// Who the invoice is made out to; null only on a stored envelope the
  /// server has answered ([redact]).
  final TaxInvoiceBuyer? buyer;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'tax_invoice_id': taxInvoiceId,
    'buyer': buyer?.toJson(),
  };

  @override
  String toString() => 'TaxInvoiceRequested(order: $orderId)';
}

/// The buyer a full tax invoice is made out to (B14a), as LHDN's e-invoice
/// needs them: their name, TIN, registration or identity number and its
/// kind, SST registration number (null when none: "NA" on the invoice), an
/// email (optional: without it the buyer has the invoice only from the
/// receipt's link), a contact number and an address (the backend's
/// `Einvoice\Buyer`). Personal data: [toString] says nothing of it.
@immutable
final class TaxInvoiceBuyer {
  const new({
    required this.name,
    required this.tin,
    required this.idType,
    required this.idValue,
    required this.sstNo,
    required this.email,
    required this.phone,
    required this.address,
  });

  /// The buyer of a payload (`buyer`), as strictly as the server reads it;
  /// problems noted on [reader], never repeating a value.
  factory read(PayloadReader reader) {
    final name = reader.string('name', 300, 1);
    final tin = reader.string('tin', 14, 9);
    if (tin != '' && !tinPattern.hasMatch(tin)) {
      reader.problem(
        'tin',
        'must be an LHDN TIN: one or two capital letters, then 8 to 12 '
            'digits',
      );
    }
    final idType = BuyerIdType.values.byValue(
      reader.oneOf('id_type', [
        for (final type in BuyerIdType.values) type.value,
      ]),
    );
    final idValue = reader.string('id_value', 30, 1);
    final sstNo = reader.isNull('sst_no')
        ? null
        : reader.string('sst_no', 35, 1);
    final email = reader.isNull('email')
        ? null
        : reader.string('email', 254, 3);
    if (email != null &&
        email != '' &&
        !ReceiptRequested.emailPattern.hasMatch(email)) {
      reader.problem('email', 'must be an email address');
    }
    final phone = reader.string('phone', 16, 9);
    if (phone != '' && !phonePattern.hasMatch(phone)) {
      reader.problem(
        'phone',
        'must be a phone number in E.164, as +60123456789',
      );
    }
    final addressReader = reader.object('address');
    final address = addressReader == null
        ? const TaxInvoiceAddress(
            line1: '',
            line2: null,
            line3: null,
            postcode: '',
            city: '',
            stateCode: '',
          )
        : TaxInvoiceAddress.read(addressReader);

    return TaxInvoiceBuyer(
      name: name,
      tin: tin,
      idType: idType,
      idValue: idValue,
      sstNo: sstNo,
      email: email,
      phone: phone,
      address: address,
    );
  }

  /// LHDN's TIN shapes: one or two capital letters, then 8 to 12 digits
  /// (`C2584563200`, `IG21136626090`).
  static final RegExp tinPattern = RegExp(r'^[A-Z]{1,2}[0-9]{8,12}$');

  /// A contact number in E.164: a plus, then 8 to 15 digits.
  static final RegExp phonePattern = RegExp(r'^\+[1-9][0-9]{7,14}$');

  /// The company's registered name, or the person's (1 to 300 characters).
  final String name;
  final String tin;
  final BuyerIdType idType;

  /// The registration or identity number of [idType] (1 to 30 characters).
  final String idValue;
  final String? sstNo;
  final String? email;

  /// E.164, as `+60312345678`.
  final String phone;
  final TaxInvoiceAddress address;

  Map<String, Object?> toJson() => {
    'name': name,
    'tin': tin,
    'id_type': idType.value,
    'id_value': idValue,
    'sst_no': sstNo,
    'email': email,
    'phone': phone,
    'address': address.toJson(),
  };

  @override
  String toString() => 'TaxInvoiceBuyer(${idType.value})';
}

/// The kind of a buyer's registration or identity number: business
/// registration, MyKad, passport, MyTentera.
enum BuyerIdType implements ValueEnum {
  brn('BRN'),
  nric('NRIC'),
  passport('PASSPORT'),
  army('ARMY');

  new(this.value);

  @override
  final String value;
}

/// A buyer's postal address as LHDN's e-invoice takes it: up to three lines,
/// a postcode, a city, a state by LHDN's two-digit code (`01` Johor … `14`
/// Kuala Lumpur … `17` not applicable) and a country by ISO 3166-1 alpha-3
/// (`MYS`; the backend's `Einvoice\Address`).
@immutable
final class TaxInvoiceAddress {
  const new({
    required this.line1,
    required this.line2,
    required this.line3,
    required this.postcode,
    required this.city,
    required this.stateCode,
    this.countryCode = 'MYS',
  });

  /// The address of a payload (`buyer.address`); problems noted on
  /// [reader].
  factory read(PayloadReader reader) {
    final line1 = reader.string('line1', 150, 1);
    final line2 = reader.isNull('line2')
        ? null
        : reader.string('line2', 150, 1);
    final line3 = reader.isNull('line3')
        ? null
        : reader.string('line3', 150, 1);
    final postcode = reader.string('postcode', 10, 1);
    final city = reader.string('city', 50, 1);
    final stateCode = reader.string('state_code', 2, 2);
    if (stateCode != '' && !_stateCode.hasMatch(stateCode)) {
      reader.problem(
        'state_code',
        "must be LHDN's two-digit state code, as 14",
      );
    }
    final countryCode = reader.string('country_code', 3, 3);
    if (countryCode != '' && !_countryCode.hasMatch(countryCode)) {
      reader.problem(
        'country_code',
        'must be an ISO 3166-1 alpha-3 code, as MYS',
      );
    }

    return TaxInvoiceAddress(
      line1: line1,
      line2: line2,
      line3: line3,
      postcode: postcode,
      city: city,
      stateCode: stateCode,
      countryCode: countryCode,
    );
  }

  static final RegExp _stateCode = RegExp(r'^[0-9]{2}$');
  static final RegExp _countryCode = RegExp(r'^[A-Z]{3}$');

  final String line1;
  final String? line2;
  final String? line3;
  final String postcode;
  final String city;

  /// LHDN's two-digit state code.
  final String stateCode;

  /// ISO 3166-1 alpha-3: `MYS` for Malaysia.
  final String countryCode;

  Map<String, Object?> toJson() => {
    'line1': line1,
    'line2': line2,
    'line3': line3,
    'postcode': postcode,
    'city': city,
    'state_code': stateCode,
    'country_code': countryCode,
  };

  @override
  String toString() => 'TaxInvoiceAddress($stateCode, $countryCode)';
}

/// A refund of money taken (B8): its parts, each paid back against one of
/// the order's payments.
sealed class RefundCommand extends OrderCommand {
  const new();

  String get refundId;

  /// The parts paid back, each against one payment.
  List<RefundPart> get parts;

  String get reason;

  String get businessDate;

  /// The cash the parts paid back, out of a drawer: the cash parts' amounts
  /// and rounding.
  Money get cash => Money.sum([
    for (final part in parts)
      if (part.tender.isCash) part.paidBack,
  ]);
}

/// Units of a paid order's lines refunded (B8), all of them for a whole
/// refund: the refund's figures as the device showed them ([bill]), and its
/// [parts], each paid back against one of the order's payments, by its
/// tender or in cash. Beyond the schema: each line and each payment is named
/// once, and the parts' amounts add up to the bill's total.
final class OrderRefunded extends RefundCommand {
  new({
    required this.orderId,
    required this.refundId,
    required List<RefundedLine> lines,
    required this.bill,
    required List<RefundPart> parts,
    required this.reason,
    required this.businessDate,
  }) : lines = List.unmodifiable(lines),
       parts = List.unmodifiable(parts);

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final refundId = reader.uuid7('refund_id');

    final lines = <RefundedLine>[];
    final readers = reader.objects('lines', 1, maxLines);
    for (var index = 0; index < readers.length; index++) {
      final line = readers[index];
      final lineId = line.uuid7('line_id');
      final quantity = line.integer('quantity', 1, OrderLimits.maxQuantity);
      if (lines.any((each) => each.lineId == lineId)) {
        reader.problem(
          'lines.$index.line_id',
          'is listed twice: give each line once, with its quantity',
        );
      }
      lines.add(RefundedLine(lineId, _atLeastOne(quantity)));
    }

    final bill = readBill(reader);
    final parts = readRefundParts(reader, maxParts);
    final reason = reader.string('reason', OrderLimits.maxReason, 1);
    final businessDate = reader.date('business_date');

    final amount = Money.sum(parts.map((part) => part.amount));
    if (parts.isNotEmpty && amount != bill.total) {
      reader.problem(
        'payments',
        "the parts' amounts add up to ${amount.sen} sen, not the bill's "
            'total of ${bill.total.sen} sen',
      );
    }
    reader.finish();

    return OrderRefunded(
      orderId: orderId,
      refundId: refundId,
      lines: lines,
      bill: bill,
      parts: parts,
      reason: reason,
      businessDate: businessDate,
    );
  }

  static const String typeName = 'OrderRefunded';

  static const int maxLines = 100;
  static const int maxParts = 20;

  @override
  final String orderId;
  @override
  final String refundId;
  final List<RefundedLine> lines;

  /// The refund's figures as the device showed them.
  final BillTotals bill;

  /// The parts paid back (`payments` in the payload).
  @override
  final List<RefundPart> parts;
  @override
  final String reason;
  @override
  final String businessDate;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'refund_id': refundId,
    'lines': [for (final line in lines) line.toJson()],
    'bill': bill.toJson(),
    'payments': [for (final part in parts) part.toJson()],
    'reason': reason,
    'business_date': businessDate,
  };
}

/// One payment paid back, in whole or in part, with no lines (B8): money a
/// closed order did not need (a payment taken after another device completed
/// or cancelled it, B6's flags), or a split part's payment at the checkout
/// (B10). By the payment's tender, or in cash.
final class PaymentRefunded extends RefundCommand {
  const new({
    required this.orderId,
    required this.refundId,
    required this.part,
    required this.reason,
    required this.businessDate,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final orderId = reader.uuid7('order_id');
    final refundId = reader.uuid7('refund_id');
    final part = readRefundPart(reader);
    final reason = reader.string('reason', OrderLimits.maxReason, 1);
    final businessDate = reader.date('business_date');
    reader.finish();

    return PaymentRefunded(
      orderId: orderId,
      refundId: refundId,
      part: part,
      reason: reason,
      businessDate: businessDate,
    );
  }

  static const String typeName = 'PaymentRefunded';

  @override
  final String orderId;
  @override
  final String refundId;
  final RefundPart part;
  @override
  final String reason;
  @override
  final String businessDate;

  @override
  List<RefundPart> get parts => [part];

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'order_id': orderId,
    'refund_id': refundId,
    ...part.toJson(),
    'reason': reason,
    'business_date': businessDate,
  };
}

/// A refund's parts (`payments`): each against a payment of the order, named
/// once.
List<RefundPart> readRefundParts(PayloadReader payload, int max) {
  final parts = <RefundPart>[];
  final readers = payload.objects('payments', 1, max);
  for (var index = 0; index < readers.length; index++) {
    final part = readRefundPart(readers[index]);
    if (parts.any((each) => each.paymentId == part.paymentId)) {
      payload.problem(
        'payments.$index.payment_id',
        'is listed twice: one part for each payment',
      );
    }
    parts.add(part);
  }
  return parts;
}

/// A part of a refund paid back against one payment: `payment_id`, `tender`,
/// `amount` and `rounding`, the fields of [reader]'s object. Only cash is
/// rounded.
RefundPart readRefundPart(PayloadReader reader) {
  final paymentId = reader.uuid7('payment_id');
  final tender = Tender.values.byValue(
    reader.oneOf('tender', [for (final tender in Tender.values) tender.value]),
  );
  final amount = reader.integer('amount', 1, PaymentTaken.maxAmount);
  final rounding = reader.integer('rounding', -2, 2);
  if (!tender.isCash && rounding != 0) {
    reader.problem('rounding', 'only cash is rounded: must be 0');
  }

  return RefundPart(
    paymentId: paymentId,
    tender: tender,
    amount: Money.sen(amount),
    rounding: Money.sen(rounding),
  );
}

/// A command about one of the device's training sessions (B15), which the
/// training reducer applies to it.
sealed class TrainingCommand extends SyncCommand {
  const new();

  String get trainingSessionId;
}

/// The device enters training mode (B15): a session it names, at its
/// counter, started by the envelope's staff member with a manager's
/// `start_training_mode` approval unless that is a manager. Refused while
/// the device has a session open (`training_in_progress`).
final class TrainingStarted extends TrainingCommand {
  const new({required this.trainingSessionId});

  factory fromPayload(Map<String, Object?> payload) =>
      TrainingStarted(trainingSessionId: _sessionIdOnly(payload));

  static const String typeName = 'TrainingStarted';

  @override
  final String trainingSessionId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'training_session_id': trainingSessionId,
  };
}

/// The device leaves training mode (B15): anyone signed in ends its session.
/// A session ended already is left as it is.
final class TrainingEnded extends TrainingCommand {
  const new({required this.trainingSessionId});

  factory fromPayload(Map<String, Object?> payload) =>
      TrainingEnded(trainingSessionId: _sessionIdOnly(payload));

  static const String typeName = 'TrainingEnded';

  @override
  final String trainingSessionId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'training_session_id': trainingSessionId,
  };
}

/// The limits the drawer commands share, as the backend's
/// `Drawer\Commands\Read`.
abstract final class DrawerLimits {
  /// The most cash, in sen, one drawer movement or count names (RM 10
  /// million).
  static const int maxAmount = 1000000000;

  /// A reason's text, as the device showed it from the outlet's reasons.
  static const int maxReason = 200;

  static String reason(PayloadReader reader) =>
      reader.string('reason', maxReason, 1);
}

/// A command about one drawer session of the device's counter, which the
/// drawer reducer applies to it (B7). Each works offline: the drawer is at
/// the till.
sealed class DrawerCommand extends SyncCommand {
  const new();

  String get drawerSessionId;
}

/// The device's counter's drawer opened for trading, with its opening float,
/// under the device's business day: a new session, named by the ID the
/// device made. Needs `add_float` (the float is cash put in), by role or
/// approval. A counter has one open session: count it before opening the
/// next.
final class DrawerOpened extends DrawerCommand {
  const new({
    required this.drawerSessionId,
    required this.businessDate,
    required this.openingFloat,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final id = reader.uuid7('drawer_session_id');
    final businessDate = reader.date('business_date');
    final float = reader.integer('opening_float', 0, DrawerLimits.maxAmount);
    reader.finish();

    return DrawerOpened(
      drawerSessionId: id,
      businessDate: businessDate,
      openingFloat: Money.sen(float),
    );
  }

  static const String typeName = 'DrawerOpened';

  @override
  final String drawerSessionId;
  final String businessDate;
  final Money openingFloat;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'drawer_session_id': drawerSessionId,
    'business_date': businessDate,
    'opening_float': openingFloat.sen,
  };
}

/// Cash added to an open drawer (change money), with the reason the device
/// showed from the outlet's add-float reasons. Needs `add_float`, by role or
/// approval.
final class FloatAdded extends DrawerCommand {
  const new({
    required this.drawerSessionId,
    required this.amount,
    required this.reason,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final (id, amount, reason) = _movement(payload);
    return FloatAdded(drawerSessionId: id, amount: amount, reason: reason);
  }

  static const String typeName = 'FloatAdded';

  @override
  final String drawerSessionId;
  final Money amount;
  final String reason;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'drawer_session_id': drawerSessionId,
    'amount': amount.sen,
    'reason': reason,
  };
}

/// Cash taken out of an open drawer to the safe, with the reason the device
/// showed from the outlet's pickup reasons. Needs `cash_pickup`, by role or
/// approval. The device keeps a pickup within the cash in the drawer; the
/// server does not refuse one past it (the count's variance shows it).
final class CashPickedUp extends DrawerCommand {
  const new({
    required this.drawerSessionId,
    required this.amount,
    required this.reason,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final (id, amount, reason) = _movement(payload);
    return CashPickedUp(drawerSessionId: id, amount: amount, reason: reason);
  }

  static const String typeName = 'CashPickedUp';

  @override
  final String drawerSessionId;
  final Money amount;
  final String reason;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'drawer_session_id': drawerSessionId,
    'amount': amount.sen,
    'reason': reason,
  };
}

/// The drawer opened with no sale (change money, a cash count check, …),
/// with the reason the device showed from the outlet's open-drawer reasons.
/// No cash moves. Needs `open_drawer`, by role or approval.
final class DrawerOpenedWithoutSale extends DrawerCommand {
  const new({required this.drawerSessionId, required this.reason});

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final id = reader.uuid7('drawer_session_id');
    final reason = DrawerLimits.reason(reader);
    reader.finish();

    return DrawerOpenedWithoutSale(drawerSessionId: id, reason: reason);
  }

  static const String typeName = 'DrawerOpenedWithoutSale';

  @override
  final String drawerSessionId;
  final String reason;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'drawer_session_id': drawerSessionId,
    'reason': reason,
  };
}

/// The drawer counted and closed: the cash counted, and the reason the
/// device showed from the outlet's variance reasons when it differs from
/// expected (null when it does not, or when none was given: flagged). The
/// reducer works out expected and the variance itself. Needs `close_drawer`,
/// by role or approval.
final class DrawerCounted extends DrawerCommand {
  const new({
    required this.drawerSessionId,
    required this.counted,
    required this.reason,
  });

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final id = reader.uuid7('drawer_session_id');
    final counted = reader.integer('counted', 0, DrawerLimits.maxAmount);
    final reason = reader.isNull('reason') ? null : DrawerLimits.reason(reader);
    reader.finish();

    return DrawerCounted(
      drawerSessionId: id,
      counted: Money.sen(counted),
      reason: reason,
    );
  }

  static const String typeName = 'DrawerCounted';

  @override
  final String drawerSessionId;
  final Money counted;
  final String? reason;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'drawer_session_id': drawerSessionId,
    'counted': counted.sen,
    'reason': reason,
  };
}

(String, Money, String) _movement(Map<String, Object?> payload) {
  final reader = PayloadReader.of(payload, 'payload');
  final id = reader.uuid7('drawer_session_id');
  final amount = reader.integer('amount', 1, DrawerLimits.maxAmount);
  final reason = DrawerLimits.reason(reader);
  reader.finish();
  return (id, Money.sen(amount), reason);
}

/// A command about one clock entry, which the clock reducer applies to it
/// (B7).
sealed class ClockCommand extends SyncCommand {
  const new();

  String get clockEntryId;
}

/// The envelope's staff member clocked in at the device's outlet, under the
/// device's business day: a new entry. A clock-in opens no day the outlet
/// does not have; under a closed one it is flagged.
final class StaffClockedIn extends ClockCommand {
  const new({required this.clockEntryId, required this.businessDate});

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final id = reader.uuid7('clock_entry_id');
    final businessDate = reader.date('business_date');
    reader.finish();

    return StaffClockedIn(clockEntryId: id, businessDate: businessDate);
  }

  static const String typeName = 'StaffClockedIn';

  @override
  final String clockEntryId;
  final String businessDate;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {
    'clock_entry_id': clockEntryId,
    'business_date': businessDate,
  };
}

/// A clock entry ended: by its staff member, or by anyone at the outlet
/// clocking them out (end of day's Clock out staff, g09). An entry already
/// clocked out stays as it was.
final class StaffClockedOut extends ClockCommand {
  const new({required this.clockEntryId});

  factory fromPayload(Map<String, Object?> payload) {
    final reader = PayloadReader.of(payload, 'payload');
    final id = reader.uuid7('clock_entry_id');
    reader.finish();

    return StaffClockedOut(clockEntryId: id);
  }

  static const String typeName = 'StaffClockedOut';

  @override
  final String clockEntryId;

  @override
  String get type => typeName;

  @override
  Map<String, Object?> toPayload() => {'clock_entry_id': clockEntryId};
}

String _sessionIdOnly(Map<String, Object?> payload) {
  final reader = PayloadReader.of(payload, 'payload');
  final id = reader.uuid7('training_session_id');
  reader.finish();
  return id;
}

String _orderIdOnly(Map<String, Object?> payload) {
  final reader = PayloadReader.of(payload, 'payload');
  final orderId = reader.uuid7('order_id');
  reader.finish();
  return orderId;
}

/// A quantity read wrong is 0, a placeholder never used ([PayloadReader]);
/// a line or option of one keeps the model's own checks quiet meanwhile.
int _atLeastOne(int quantity) => quantity < 1 ? 1 : quantity;

part of 'documents.dart';

/// An order as the commands left it (the order reducer): the same on the
/// device that made it, on the server, and on every other device of the
/// outlet once it has read the change feed
/// (`resources/contracts/sync/order.schema.json`; the backend's `Order` and
/// `OrderDocument`).
///
/// - Named by the ID its device made, numbered by its counter within the
///   [businessDate] it was opened on; [closedBusinessDate] is the day it was
///   completed, cancelled or voided on.
/// - [bill] is the device's: what the ticket showed. [serverBill] is the
///   server's working of the same lines, to check it (flag `bill_differs`).
/// - [discounts] are catalogue discounts as sold; [payments] are final once
///   taken, and fix the lines and discounts; [refunds] are what was paid back
///   since.
/// - A dine-in order is at a table ([tableId], [guests], [seatedAt]); its
///   lines go to the kitchen in [rounds], which only append. [billPrintedAt]
///   is the table's Bill state. A merged order ([OrderStatus.merged]) names
///   the order it went into ([mergedInto]). [split] is the bill split (B10).
///   [member] is the order's member or capture (B11): never personal data.
///   [taxInvoice] is the full tax invoice asked for on it (B14a): the
///   request only, never the buyer. [trainingSessionId] names the training
///   session a practice order was rung in (B15): practice orders stay on the
///   tablet (B15r), so it is null on every document the server sends.
/// - Times are the device's clock (`occurred_at`); [revision] counts the
///   commands applied to it.
final class OrderDocument extends RecordDocument {
  new({
    required this.id,
    required this.outletId,
    required this.counterId,
    required this.deviceId,
    required this.type,
    required this.number,
    required this.displayNumber,
    required this.businessDate,
    required this.closedBusinessDate,
    required this.status,
    required this.note,
    required List<OrderLine> lines,
    required List<OrderDiscount> discounts,
    required List<Payment> payments,
    required this.bill,
    required this.serverBill,
    required List<Flag> flags,
    required this.cancelReason,
    required this.voidReason,
    required this.receiptToken,
    required List<ReceiptRequest> receipts,
    required List<Refund> refunds,
    required this.split,
    required this.tableId,
    required this.guests,
    required this.seatedAt,
    required List<Round> rounds,
    required this.billPrintedAt,
    required this.billPrintedBy,
    required this.mergedInto,
    required this.member,
    required this.taxInvoice,
    required this.trainingSessionId,
    required this.openedBy,
    required this.openedAt,
    required this.heldAt,
    required this.closedAt,
    required this.closedBy,
    required this.changedAt,
    required this.revision,
  }) : lines = List.unmodifiable(lines),
       discounts = List.unmodifiable(discounts),
       payments = List.unmodifiable(payments),
       flags = List.unmodifiable(flags),
       receipts = List.unmodifiable(receipts),
       refunds = List.unmodifiable(refunds),
       rounds = List.unmodifiable(rounds);

  /// An order from its document; a [FormatException] when it is not one.
  factory fromJson(Object? json) {
    try {
      return _readOrder(_JsonReader.of(json, 'order'));
    } on RuleViolation catch (violation) {
      throw FormatException('order: ${violation.message}', json);
    }
  }

  @override
  final String id;
  final String outletId;
  final String counterId;
  final String deviceId;
  final OrderType type;

  /// The counter's number for the order on its business day.
  final int number;

  /// `{prefix}{counter}-{number:04}`: `T1-0421`.
  final String displayNumber;
  final String businessDate;
  final String? closedBusinessDate;
  final OrderStatus status;
  final String note;
  final List<OrderLine> lines;
  final List<OrderDiscount> discounts;
  final List<Payment> payments;
  final BillTotals bill;
  final BillTotals serverBill;
  @override
  final List<Flag> flags;
  final String? cancelReason;
  final String? voidReason;
  final String? receiptToken;
  final List<ReceiptRequest> receipts;
  final List<Refund> refunds;

  /// The bill split (B10); null when it is paid as one.
  final OrderSplit? split;

  /// The table a dine-in order is at; null for a takeaway.
  final String? tableId;
  final int? guests;
  final DateTime? seatedAt;

  /// The kitchen rounds sent, in the order sent.
  final List<Round> rounds;

  /// The table's Bill state: when the bill was last printed, and by whom.
  final DateTime? billPrintedAt;
  final String? billPrintedBy;

  /// The order a merged order went into.
  final String? mergedInto;

  /// The member linked to the order, or the capture taken for the CDP (B11).
  final OrderMember? member;

  /// The full tax invoice asked for on it (B14a), one per order from the
  /// till; null for none. Its number and LHDN status are the server's, on the
  /// feed's `tax_invoice` record ([TaxInvoiceDocument]).
  final OrderTaxInvoice? taxInvoice;

  /// The training session a practice order was rung in (B15); null for a
  /// real order, and on every document the server holds or sends (B15r).
  final String? trainingSessionId;
  final String openedBy;
  final DateTime openedAt;
  final DateTime? heldAt;
  final DateTime? closedAt;
  final String? closedBy;
  @override
  final DateTime changedAt;
  @override
  final int revision;

  @override
  RecordType get recordType => RecordType.order;

  OrderLine? line(String id) {
    for (final line in lines) {
      if (line.id == id) return line;
    }
    return null;
  }

  OrderDiscount? discount(String discountId) {
    for (final discount in discounts) {
      if (discount.discountId == discountId) return discount;
    }
    return null;
  }

  Round? kitchenRound(String id) {
    for (final round in rounds) {
      if (round.id == id) return round;
    }
    return null;
  }

  Payment? payment(String id) {
    for (final payment in payments) {
      if (payment.id == id) return payment;
    }
    return null;
  }

  /// Whether the order holds a payment: one with something left after its
  /// refunds. While it does, the lines, discounts and split are fixed; a
  /// payment paid back in whole at the checkout (B10) no longer holds it.
  bool get holdsPayment =>
      payments.any((payment) => leftToRefund(payment).isPositive);

  /// What the payments settle of the bill: their amounts, without cash
  /// rounding.
  Money get settled => Money.sum(payments.map((payment) => payment.amount));

  /// What the money held settles: the payments' amounts less what was paid
  /// back of them, without cash rounding.
  Money get settledNet => settled - refunded;

  /// What the payments naming the split part have paid of it: their amounts,
  /// each less what it paid back.
  Money partPaid(String partId) => Money.sum([
    for (final payment in payments)
      if (payment.partId == partId) leftToRefund(payment),
  ]);

  /// The cash rounding of the payments, added up.
  Money get rounding => Money.sum(payments.map((payment) => payment.rounding));

  /// What changed hands: each payment's amount and its rounding.
  Money get collected =>
      Money.sum(payments.map((payment) => payment.collected));

  Refund? refund(String id) {
    for (final refund in refunds) {
      if (refund.id == id) return refund;
    }
    return null;
  }

  /// The units of the line refunded so far.
  int refundedUnits(String lineId) =>
      refunds.fold(0, (units, refund) => units + refund.quantityOf(lineId));

  /// What the payment has paid back so far, without cash rounding.
  Money refundedFrom(String paymentId) =>
      Money.sum(refunds.map((refund) => refund.amountFrom(paymentId)));

  /// What the payment has not yet paid back, of its amount.
  Money leftToRefund(Payment payment) =>
      payment.amount - refundedFrom(payment.id);

  /// What the refunds paid back: their amounts and cash rounding.
  Money get paidBack => Money.sum(refunds.map((refund) => refund.paidBack));

  /// The sen of the order's money its refunds settled, without rounding.
  Money get refunded => Money.sum(refunds.map((refund) => refund.amount));

  /// The server's working of the order's lines and discounts at [charges]
  /// (the outlet's now: the order keeps no rates), as the reducers check a
  /// bill or a refund's figures against it.
  Bill billAt(Charges charges) => BillCalculator(charges).calculate(
    type,
    [for (final line in lines) line.toLine()],
    discounts: [for (final discount in discounts) discount.toDiscount()],
  );

  /// Whether an added line merges into a like unsent one: not while the
  /// order holds a payment or a split is set: they point at the bill as it
  /// was.
  bool get mergesLines => !holdsPayment && split == null;

  /// This order with the members given changed. A nullable member is
  /// cleared when given as null: its parameter is an `Object?` whose default
  /// means "keep" (`_keep`).
  OrderDocument copyWith({
    OrderType? type,
    Object? closedBusinessDate = _keep,
    OrderStatus? status,
    String? note,
    List<OrderLine>? lines,
    List<OrderDiscount>? discounts,
    List<Payment>? payments,
    BillTotals? bill,
    BillTotals? serverBill,
    List<Flag>? flags,
    Object? cancelReason = _keep,
    Object? voidReason = _keep,
    Object? receiptToken = _keep,
    List<ReceiptRequest>? receipts,
    List<Refund>? refunds,
    Object? split = _keep,
    Object? tableId = _keep,
    Object? guests = _keep,
    Object? seatedAt = _keep,
    List<Round>? rounds,
    Object? billPrintedAt = _keep,
    Object? billPrintedBy = _keep,
    Object? mergedInto = _keep,
    Object? member = _keep,
    Object? taxInvoice = _keep,
    Object? heldAt = _keep,
    Object? closedAt = _keep,
    Object? closedBy = _keep,
    DateTime? changedAt,
    int? revision,
  }) => OrderDocument(
    id: id,
    outletId: outletId,
    counterId: counterId,
    deviceId: deviceId,
    type: type ?? this.type,
    number: number,
    displayNumber: displayNumber,
    businessDate: businessDate,
    closedBusinessDate: _kept(closedBusinessDate, this.closedBusinessDate),
    status: status ?? this.status,
    note: note ?? this.note,
    lines: lines ?? this.lines,
    discounts: discounts ?? this.discounts,
    payments: payments ?? this.payments,
    bill: bill ?? this.bill,
    serverBill: serverBill ?? this.serverBill,
    flags: flags ?? this.flags,
    cancelReason: _kept(cancelReason, this.cancelReason),
    voidReason: _kept(voidReason, this.voidReason),
    receiptToken: _kept(receiptToken, this.receiptToken),
    receipts: receipts ?? this.receipts,
    refunds: refunds ?? this.refunds,
    split: _kept(split, this.split),
    tableId: _kept(tableId, this.tableId),
    guests: _kept(guests, this.guests),
    seatedAt: _kept(seatedAt, this.seatedAt),
    rounds: rounds ?? this.rounds,
    billPrintedAt: _kept(billPrintedAt, this.billPrintedAt),
    billPrintedBy: _kept(billPrintedBy, this.billPrintedBy),
    mergedInto: _kept(mergedInto, this.mergedInto),
    member: _kept(member, this.member),
    taxInvoice: _kept(taxInvoice, this.taxInvoice),
    trainingSessionId: trainingSessionId,
    openedBy: openedBy,
    openedAt: openedAt,
    heldAt: _kept(heldAt, this.heldAt),
    closedAt: _kept(closedAt, this.closedAt),
    closedBy: _kept(closedBy, this.closedBy),
    changedAt: changedAt ?? this.changedAt,
    revision: revision ?? this.revision,
  );

  @override
  Map<String, Object?> toJson() => {
    'id': id,
    'outlet_id': outletId,
    'counter_id': counterId,
    'device_id': deviceId,
    'type': type.value,
    'number': number,
    'display_number': displayNumber,
    'business_date': businessDate,
    'closed_business_date': closedBusinessDate,
    'status': status.value,
    'note': note,
    'lines': [for (final line in lines) line.toJson()],
    'discounts': [for (final discount in discounts) discount.toJson()],
    'payments': [for (final payment in payments) payment.toJson()],
    'bill': bill.toJson(),
    'server_bill': serverBill.toJson(),
    'flags': _flagsJson(flags),
    'cancel_reason': cancelReason,
    'void_reason': voidReason,
    'receipt_token': receiptToken,
    'receipts': [for (final receipt in receipts) receipt.toJson()],
    'refunds': [for (final refund in refunds) refund.toJson()],
    'split': split?.toJson(),
    'table_id': tableId,
    'guests': guests,
    'seated_at': Time.formatNullable(seatedAt),
    'rounds': [for (final round in rounds) round.toJson()],
    'bill_printed_at': Time.formatNullable(billPrintedAt),
    'bill_printed_by': billPrintedBy,
    'merged_into': mergedInto,
    'member': member?.toJson(),
    'tax_invoice': taxInvoice?.toJson(),
    'training_session_id': trainingSessionId,
    'opened_by': openedBy,
    'opened_at': Time.format(openedAt),
    'held_at': Time.formatNullable(heldAt),
    'closed_at': Time.formatNullable(closedAt),
    'closed_by': closedBy,
    'changed_at': Time.format(changedAt),
    'revision': revision,
  };
}

OrderDocument _readOrder(_JsonReader order) => OrderDocument(
  id: order.string('id'),
  outletId: order.string('outlet_id'),
  counterId: order.string('counter_id'),
  deviceId: order.string('device_id'),
  type: order.value('type', OrderType.values),
  number: order.integer('number'),
  displayNumber: order.string('display_number'),
  businessDate: order.string('business_date'),
  closedBusinessDate: order.stringOrNull('closed_business_date'),
  status: order.value('status', OrderStatus.values),
  note: order.string('note'),
  lines: [for (final line in order.objects('lines')) OrderLine._read(line)],
  discounts: [
    for (final discount in order.objects('discounts'))
      OrderDiscount._read(discount),
  ],
  payments: [
    for (final payment in order.objects('payments')) Payment._read(payment),
  ],
  bill: _readBill(order.object('bill')),
  serverBill: _readBill(order.object('server_bill')),
  flags: _readFlags(order),
  cancelReason: order.stringOrNull('cancel_reason'),
  // Feed changes stored before B8 have neither `void_reason` nor `refunds`
  // (the backend rewrote only its stored orders): read as none.
  voidReason: order.has('void_reason')
      ? order.stringOrNull('void_reason')
      : null,
  receiptToken: order.stringOrNull('receipt_token'),
  receipts: [
    for (final receipt in order.objects('receipts'))
      ReceiptRequest._read(receipt),
  ],
  refunds: [
    if (order.has('refunds'))
      for (final refund in order.objects('refunds')) Refund._read(refund),
  ],
  split: switch (order.objectOrNull('split')) {
    final split? => OrderSplit._read(split),
    null => null,
  },
  tableId: order.stringOrNull('table_id'),
  guests: order.integerOrNull('guests'),
  seatedAt: order.timeOrNull('seated_at'),
  rounds: [for (final round in order.objects('rounds')) Round._read(round)],
  billPrintedAt: order.timeOrNull('bill_printed_at'),
  billPrintedBy: order.stringOrNull('bill_printed_by'),
  mergedInto: order.stringOrNull('merged_into'),
  member: switch (order.objectOrNull('member')) {
    final member? => OrderMember._read(member),
    null => null,
  },
  taxInvoice: switch (order.objectOrNull('tax_invoice')) {
    final request? => OrderTaxInvoice._read(request),
    null => null,
  },
  trainingSessionId: order.stringOrNull('training_session_id'),
  openedBy: order.string('opened_by'),
  openedAt: order.time('opened_at'),
  heldAt: order.timeOrNull('held_at'),
  closedAt: order.timeOrNull('closed_at'),
  closedBy: order.stringOrNull('closed_by'),
  changedAt: order.time('changed_at'),
  revision: order.integer('revision'),
);

/// A line of an order as sold: the item with the code, name, category and
/// price the device sold it at, the options as sold, a quantity, a note,
/// whether it is takeaway, its kitchen status, and the item discount pinned
/// to it, if any. Its unit price is the item's plus its options'.
@immutable
final class OrderLine {
  /// An [InvalidAmount] for a negative [itemPrice], an [InvalidQuantity] for
  /// a [quantity] below 1.
  new({
    required this.id,
    required this.itemId,
    required this.itemCode,
    required this.categoryId,
    required this.name,
    required this.itemPrice,
    required this.quantity,
    List<SoldOption> options = const [],
    this.note = '',
    this.takeaway = false,
    this.status = LineStatus.unsent,
    this.discountId,
    this.roundId,
    this.voidReason,
  }) : options = List.unmodifiable(options) {
    itemPrice.checkNotNegative('An item price');
    if (quantity < 1) throw InvalidQuantity('A line quantity', quantity);
  }

  factory _read(_JsonReader line) => OrderLine(
    id: line.string('id'),
    itemId: line.string('item_id'),
    itemCode: line.string('item_code'),
    categoryId: line.string('category_id'),
    name: line.string('name'),
    itemPrice: line.money('item_price'),
    quantity: line.integer('quantity'),
    options: [
      for (final option in line.objects('options')) SoldOption._read(option),
    ],
    note: line.string('note'),
    takeaway: line.boolean('takeaway'),
    status: line.value('status', LineStatus.values),
    discountId: line.stringOrNull('discount_id'),
    roundId: line.stringOrNull('round_id'),
    voidReason: line.stringOrNull('void_reason'),
  );

  final String id;
  final String itemId;
  final String itemCode;
  final String categoryId;
  final String name;
  final Money itemPrice;
  final int quantity;
  final List<SoldOption> options;
  final String note;
  final bool takeaway;
  final LineStatus status;
  final String? discountId;

  /// The kitchen round the line was sent in; null while unsent.
  final String? roundId;

  /// A voided line's reason (its text).
  final String? voidReason;

  /// This line sent to the kitchen in the round [roundId].
  OrderLine sent(String roundId) => OrderLine(
    id: id,
    itemId: itemId,
    itemCode: itemCode,
    categoryId: categoryId,
    name: name,
    itemPrice: itemPrice,
    quantity: quantity,
    options: options,
    note: note,
    takeaway: takeaway,
    status: LineStatus.sent,
    discountId: discountId,
    roundId: roundId,
    voidReason: voidReason,
  );

  /// This line served (a round reaching Ready or Collected serves its sent
  /// lines).
  OrderLine served() => OrderLine(
    id: id,
    itemId: itemId,
    itemCode: itemCode,
    categoryId: categoryId,
    name: name,
    itemPrice: itemPrice,
    quantity: quantity,
    options: options,
    note: note,
    takeaway: takeaway,
    status: LineStatus.served,
    discountId: discountId,
    roundId: roundId,
    voidReason: voidReason,
  );

  /// This line voided with [reason] (B9): off the bill, its item discount
  /// unpinned. An [IllegalTransition] for a line not sent or voided already.
  OrderLine voided(String reason) => OrderLine(
    id: id,
    itemId: itemId,
    itemCode: itemCode,
    categoryId: categoryId,
    name: name,
    itemPrice: itemPrice,
    quantity: quantity,
    options: options,
    note: note,
    takeaway: takeaway,
    status: status.transitionTo(LineStatus.voided),
    roundId: roundId,
    voidReason: reason,
  );

  /// One unit: the item's price plus each option's price times its quantity.
  Money get unitPrice =>
      itemPrice + Money.sum(options.map((option) => option.charge));

  /// The line as the rules read it, for merging and for the bill.
  Line toLine() => Line(
    id: id,
    itemId: itemId,
    categoryId: categoryId,
    unitPrice: unitPrice,
    quantity: quantity,
    options: [for (final option in options) option.toSelected()],
    note: note,
    takeaway: takeaway,
    discountId: discountId,
    status: status,
  );

  bool canMergeWith(OrderLine other) => toLine().canMergeWith(other.toLine());

  /// This line with the members given changed.
  OrderLine copyWith({
    int? quantity,
    List<SoldOption>? options,
    String? note,
    bool? takeaway,
  }) => OrderLine(
    id: id,
    itemId: itemId,
    itemCode: itemCode,
    categoryId: categoryId,
    name: name,
    itemPrice: itemPrice,
    quantity: quantity ?? this.quantity,
    options: options ?? this.options,
    note: note ?? this.note,
    takeaway: takeaway ?? this.takeaway,
    status: status,
    discountId: discountId,
    roundId: roundId,
    voidReason: voidReason,
  );

  /// This line with the item discount pinned to it, or none.
  OrderLine pinnedTo(String? discountId) => OrderLine(
    id: id,
    itemId: itemId,
    itemCode: itemCode,
    categoryId: categoryId,
    name: name,
    itemPrice: itemPrice,
    quantity: quantity,
    options: options,
    note: note,
    takeaway: takeaway,
    status: status,
    discountId: discountId,
    roundId: roundId,
    voidReason: voidReason,
  );

  Map<String, Object?> toJson() => {
    'id': id,
    'item_id': itemId,
    'item_code': itemCode,
    'category_id': categoryId,
    'name': name,
    'item_price': itemPrice.sen,
    'unit_price': unitPrice.sen,
    'quantity': quantity,
    'options': [for (final option in options) option.toJson()],
    'note': note,
    'takeaway': takeaway,
    'status': status.value,
    'discount_id': discountId,
    'round_id': roundId,
    'void_reason': voidReason,
  };
}

/// An option on a line as it was sold: its group and option, the name the
/// ticket showed, its price on top of the item's (as the device charged it)
/// and how many. The same JSON in a command's payload and in a document.
@immutable
final class SoldOption {
  /// An [InvalidAmount] for a negative [price], an [InvalidQuantity] for a
  /// [quantity] below 1.
  new({
    required this.groupId,
    required this.optionId,
    required this.name,
    required this.price,
    this.quantity = 1,
  }) {
    price.checkNotNegative('An option price');
    if (quantity < 1) throw InvalidQuantity('An option quantity', quantity);
  }

  factory _read(_JsonReader option) => SoldOption(
    groupId: option.string('group_id'),
    optionId: option.string('option_id'),
    name: option.string('name'),
    price: option.money('price'),
    quantity: option.integer('quantity'),
  );

  final String groupId;
  final String optionId;
  final String name;
  final Money price;
  final int quantity;

  /// What it adds to one unit of its line: its price times its quantity.
  Money get charge => price * quantity;

  SelectedOption toSelected() =>
      SelectedOption(groupId: groupId, optionId: optionId, quantity: quantity);

  Map<String, Object?> toJson() => {
    'group_id': groupId,
    'option_id': optionId,
    'name': name,
    'price': price.sen,
    'quantity': quantity,
  };
}

/// What a discount takes, as the catalogue defines it: its level, a
/// percentage (with an optional cap) or a flat amount, and an item discount's
/// category. An order keeps the terms it was sold with.
@immutable
final class DiscountTerms {
  const new({
    required this.level,
    this.rate,
    this.amount,
    this.cap,
    this.categoryId,
  });

  factory _read(_JsonReader terms) {
    final rate = terms.integerOrNull('percent_bp');
    return DiscountTerms(
      level: terms.value('level', DiscountLevel.values),
      rate: rate == null ? null : Rate.basisPoints(rate),
      amount: terms.moneyOrNull('amount'),
      cap: terms.moneyOrNull('cap'),
      categoryId: terms.stringOrNull('category_id'),
    );
  }

  final DiscountLevel level;
  final Rate? rate;
  final Money? amount;
  final Money? cap;
  final String? categoryId;

  /// The rules' discount, as the bill prices it.
  Discount toDiscount(String id) => switch ((level, rate)) {
    (DiscountLevel.bill, final Rate rate) => Discount.billPercentage(
      id,
      rate,
      cap: cap,
    ),
    (DiscountLevel.bill, null) => Discount.billAmount(id, amount ?? Money.zero),
    (DiscountLevel.item, final Rate rate) => Discount.itemPercentage(
      id,
      categoryId ?? '',
      rate,
      cap: cap,
    ),
    (DiscountLevel.item, null) => Discount.itemAmount(
      id,
      categoryId ?? '',
      amount ?? Money.zero,
    ),
  };

  Map<String, Object?> toJson() => {
    'level': level.value,
    'percent_bp': rate?.basisPoints,
    'amount': amount?.sen,
    'cap': cap?.sen,
    'category_id': categoryId,
  };

  @override
  bool operator ==(Object other) =>
      other is DiscountTerms &&
      other.level == level &&
      other.rate == rate &&
      other.amount == amount &&
      other.cap == cap &&
      other.categoryId == categoryId;

  @override
  int get hashCode => Object.hash(level, rate, amount, cap, categoryId);
}

/// A discount on an order, as the device applied it from its catalogue: the
/// catalogue discount's ID, code and name (what the receipt prints) and its
/// terms then. [taken] is what it takes off the bill as the order stands, and
/// [lineId] the line an item discount comes off: worked out each time the
/// bill changes.
@immutable
final class OrderDiscount {
  const new({
    required this.discountId,
    required this.code,
    required this.name,
    required this.terms,
    required this.taken,
    required this.lineId,
  });

  factory _read(_JsonReader discount) => OrderDiscount(
    discountId: discount.string('discount_id'),
    code: discount.string('code'),
    name: discount.string('name'),
    terms: DiscountTerms._read(discount),
    taken: discount.money('taken'),
    lineId: discount.stringOrNull('line_id'),
  );

  final String discountId;
  final String code;
  final String name;
  final DiscountTerms terms;
  final Money taken;
  final String? lineId;

  bool get isBillLevel => terms.level == DiscountLevel.bill;

  Discount toDiscount() => terms.toDiscount(discountId);

  OrderDiscount taking(Money taken, String? lineId) => OrderDiscount(
    discountId: discountId,
    code: code,
    name: name,
    terms: terms,
    taken: taken,
    lineId: lineId,
  );

  Map<String, Object?> toJson() => {
    'discount_id': discountId,
    'code': code,
    'name': name,
    ...terms.toJson(),
    'taken': taken.sen,
    'line_id': lineId,
  };
}

/// How a payment was made. Cash is the only one rounded to 5 sen; card and
/// e-wallet can be taken offline, DuitNow QR cannot.
enum Tender implements ValueEnum {
  cash('cash'),
  card('card'),
  duitNow('duitnow'),
  eWallet('ewallet');

  new(this.value);

  @override
  final String value;

  bool get isCash => this == cash;

  bool get canBeOffline => this == card || this == eWallet;
}

/// A payment taken on an order, final once taken (B6).
///
/// - [amount] is what it settles of the bill; [rounding] is cash's 5-sen
///   adjustment on it (zero for other tenders); [collected] is both.
/// - [received] is the cash handed over and [change] what went back; null
///   for other tenders.
/// - Filed under the device's [businessDate], at its [counterId], and for
///   cash in that counter's open drawer session ([drawerSessionId]).
@immutable
final class Payment {
  const new({
    required this.id,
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
    required this.staffId,
    required this.takenAt,
    required this.businessDate,
    required this.counterId,
    required this.drawerSessionId,
    required this.partId,
    required this.receiptToken,
  });

  factory _read(_JsonReader payment) => Payment(
    id: payment.string('id'),
    tender: payment.value('tender', Tender.values),
    amount: payment.money('amount'),
    rounding: payment.money('rounding'),
    received: payment.moneyOrNull('received'),
    offline: payment.boolean('offline'),
    reason: payment.stringOrNull('reason'),
    provider: payment.stringOrNull('provider'),
    // Absent from a document stored before B4b: read as null.
    providerName: payment.stringOrNull('provider_name'),
    approvalCode: payment.stringOrNull('approval_code'),
    traceNumber: payment.stringOrNull('trace_number'),
    reference: payment.stringOrNull('reference'),
    staffId: payment.string('staff_id'),
    takenAt: payment.time('taken_at'),
    businessDate: payment.string('business_date'),
    counterId: payment.string('counter_id'),
    drawerSessionId: payment.stringOrNull('drawer_session_id'),
    partId: payment.stringOrNull('part_id'),
    receiptToken: payment.stringOrNull('receipt_token'),
  );

  final String id;
  final Tender tender;
  final Money amount;
  final Money rounding;
  final Money? received;
  final bool offline;
  final String? reason;

  /// A tender option's code, or free text on a payment from before tender
  /// options (B4b).
  final String? provider;

  /// The tender option's name as the till showed it, kept as sold (the
  /// receipt and the Paid card show it): null exactly when [provider] is,
  /// and on a payment from before B4b.
  final String? providerName;
  final String? approvalCode;
  final String? traceNumber;
  final String? reference;
  final String staffId;
  final DateTime takenAt;
  final String businessDate;
  final String counterId;
  final String? drawerSessionId;

  /// The split part it pays (B10); null for none.
  final String? partId;

  /// Its own e-receipt token, made by the device (a split payment's); null
  /// when unused.
  final String? receiptToken;

  /// What changed hands: the amount settled and its rounding.
  Money get collected => amount + rounding;

  /// The change a cash payment gave back; null for other tenders.
  Money? get change {
    final received = this.received;
    return received == null ? null : received - collected;
  }

  Map<String, Object?> toJson() => {
    'id': id,
    'tender': tender.value,
    'amount': amount.sen,
    'rounding': rounding.sen,
    'received': received?.sen,
    'change': change?.sen,
    'offline': offline,
    'reason': reason,
    'provider': provider,
    'provider_name': providerName,
    'approval_code': approvalCode,
    'trace_number': traceNumber,
    'reference': reference,
    'staff_id': staffId,
    'taken_at': Time.format(takenAt),
    'business_date': businessDate,
    'counter_id': counterId,
    'drawer_session_id': drawerSessionId,
    'part_id': partId,
    'receipt_token': receiptToken,
  };
}

/// A receipt the customer asked for on the Paid screen.
enum ReceiptKind implements ValueEnum {
  print('print'),
  email('email'),
  qr('qr');

  new(this.value);

  @override
  final String value;
}

/// A receipt asked for on a paid order, or for one payment: its kind, who
/// asked and when. Never an email's address.
@immutable
final class ReceiptRequest {
  const new({
    required this.kind,
    required this.staffId,
    required this.requestedAt,
    required this.commandId,
    required this.paymentId,
  });

  factory _read(_JsonReader receipt) => ReceiptRequest(
    kind: receipt.value('kind', ReceiptKind.values),
    staffId: receipt.string('staff_id'),
    requestedAt: receipt.time('requested_at'),
    commandId: receipt.string('command_id'),
    paymentId: receipt.stringOrNull('payment_id'),
  );

  final ReceiptKind kind;
  final String staffId;
  final DateTime requestedAt;
  final String commandId;

  /// The payment whose receipt it is (a split part's); null for the order's.
  final String? paymentId;

  Map<String, Object?> toJson() => {
    'kind': kind.value,
    'staff_id': staffId,
    'requested_at': Time.format(requestedAt),
    'command_id': commandId,
    'payment_id': paymentId,
  };
}

/// What a refund pays back: units of the order's lines and their share of
/// the bill (`OrderRefunded`), or one payment the order did not need, with no
/// lines (`PaymentRefunded`).
enum RefundKind implements ValueEnum {
  sale('sale'),
  payment('payment');

  new(this.value);

  @override
  final String value;
}

/// Units of one of the order's lines, refunded.
@immutable
final class RefundedLine {
  const new(this.lineId, this.quantity);

  final String lineId;
  final int quantity;

  Map<String, Object?> toJson() => {'line_id': lineId, 'quantity': quantity};
}

/// A refund's part paid back against one of the order's payments: by its
/// tender, or in cash for any. [rounding] is cash's 5-sen rounding of
/// [amount] (0 for other tenders).
@immutable
final class RefundPart {
  const new({
    required this.paymentId,
    required this.tender,
    required this.amount,
    required this.rounding,
  });

  final String paymentId;
  final Tender tender;
  final Money amount;
  final Money rounding;

  Money get paidBack => amount + rounding;

  Map<String, Object?> toJson() => {
    'payment_id': paymentId,
    'tender': tender.value,
    'amount': amount.sen,
    'rounding': rounding.sen,
  };
}

/// Money paid back on an order, final once made (B8), filed under the
/// business day it was made on, at the counter of the device that made it.
@immutable
final class Refund {
  new({
    required this.id,
    required this.kind,
    required List<RefundedLine> lines,
    required this.bill,
    required List<RefundPart> parts,
    required this.reason,
    required this.staffId,
    required this.approvedBy,
    required this.refundedAt,
    required this.businessDate,
    required this.counterId,
    required this.drawerSessionId,
    required this.commandId,
  }) : lines = List.unmodifiable(lines),
       parts = List.unmodifiable(parts);

  factory _read(_JsonReader refund) {
    final bill = refund.objectOrNull('bill');
    return Refund(
      id: refund.string('id'),
      kind: refund.value('kind', RefundKind.values),
      lines: [
        for (final line in refund.objects('lines'))
          RefundedLine(line.string('line_id'), line.integer('quantity')),
      ],
      bill: bill == null ? null : _readBill(bill),
      parts: [
        for (final part in refund.objects('payments'))
          RefundPart(
            paymentId: part.string('payment_id'),
            tender: part.value('tender', Tender.values),
            amount: part.money('amount'),
            rounding: part.money('rounding'),
          ),
      ],
      reason: refund.string('reason'),
      staffId: refund.string('staff_id'),
      approvedBy: refund.stringOrNull('approved_by'),
      refundedAt: refund.time('refunded_at'),
      businessDate: refund.string('business_date'),
      counterId: refund.string('counter_id'),
      drawerSessionId: refund.stringOrNull('drawer_session_id'),
      commandId: refund.string('command_id'),
    );
  }

  final String id;
  final RefundKind kind;
  final List<RefundedLine> lines;

  /// The refund's figures as the device showed them; null for a payment's.
  final BillTotals? bill;

  /// Its parts, each against one payment (`payments` in the document).
  final List<RefundPart> parts;
  final String reason;
  final String staffId;
  final String? approvedBy;
  final DateTime refundedAt;
  final String businessDate;
  final String counterId;
  final String? drawerSessionId;
  final String commandId;

  /// The sen of the order's money it settles, without cash rounding.
  Money get amount => Money.sum(parts.map((part) => part.amount));

  Money get rounding => Money.sum(parts.map((part) => part.rounding));

  /// What changed hands: each part's amount and its rounding.
  Money get paidBack => amount + rounding;

  /// The cash paid back, out of the drawer.
  Money get cash => Money.sum([
    for (final part in parts)
      if (part.tender.isCash) part.paidBack,
  ]);

  /// The units of the line it refunds.
  int quantityOf(String lineId) => lines.fold(
    0,
    (units, line) => units + (line.lineId == lineId ? line.quantity : 0),
  );

  /// The sen it settles against the payment.
  Money amountFrom(String paymentId) => Money.sum([
    for (final part in parts)
      if (part.paymentId == paymentId) part.amount,
  ]);

  Map<String, Object?> toJson() => {
    'id': id,
    'kind': kind.value,
    'lines': [for (final line in lines) line.toJson()],
    'bill': bill?.toJson(),
    'payments': [for (final part in parts) part.toJson()],
    'reason': reason,
    'staff_id': staffId,
    'approved_by': approvedBy,
    'refunded_at': Time.format(refundedAt),
    'business_date': businessDate,
    'counter_id': counterId,
    'drawer_session_id': drawerSessionId,
    'command_id': commandId,
  };
}

/// A kitchen round of an order (B9, B12a): a table's unsent lines sent
/// together, or a takeaway's sent with its payment, by whom, from which
/// device and when. One card on the Queue. Its lines name it
/// ([OrderLine.roundId]). Rounds only append.
@immutable
final class Round {
  const new({
    required this.id,
    required this.sentAt,
    required this.sentBy,
    required this.deviceId,
    required this.status,
    required this.statusAt,
  });

  factory _read(_JsonReader round) => Round(
    id: round.string('id'),
    sentAt: round.time('sent_at'),
    sentBy: round.string('sent_by'),
    deviceId: round.string('device_id'),
    status: round.value('status', RoundStatus.values),
    statusAt: round.time('status_at'),
  );

  final String id;
  final DateTime sentAt;
  final String sentBy;
  final String deviceId;

  /// Where the round is on the kitchen's Queue (B12a).
  final RoundStatus status;

  /// When it got there: its [sentAt] while it is [RoundStatus.newRound].
  final DateTime statusAt;

  /// Whether the kitchen still has the round (not yet collected): a sold
  /// order with one is kept on the device until it is.
  bool get inKitchen => status != RoundStatus.collected;

  /// This round at [status] since [at].
  Round moved(RoundStatus status, DateTime at) => Round(
    id: id,
    sentAt: sentAt,
    sentBy: sentBy,
    deviceId: deviceId,
    status: status,
    statusAt: at,
  );

  Map<String, Object?> toJson() => {
    'id': id,
    'sent_at': Time.format(sentAt),
    'sent_by': sentBy,
    'device_id': deviceId,
    'status': status.value,
    'status_at': Time.format(statusAt),
  };
}

/// A kitchen round's status on the Queue (B12a), forward only; Collected can
/// be undone back to Ready.
enum RoundStatus implements ValueEnum {
  newRound('new'),
  preparing('preparing'),
  ready('ready'),
  collected('collected');

  new(this.value);

  @override
  final String value;

  /// Whether this status is further along the Queue than [other].
  bool isAfter(RoundStatus other) => index > other.index;

  /// Whether the kitchen has made the round: its lines are served (Ready or
  /// Collected).
  bool get isServed => index >= RoundStatus.ready.index;
}

/// An order's member (B11): one the CDP found or signed up ([memberId]), or a
/// capture taken with no CDP to hand ([captured], no [memberId]). The
/// document only says who set it and when: the phone, name, email and consent
/// of a capture are in the `MemberCaptured` command alone, never here.
@immutable
final class OrderMember {
  const new({
    required this.memberId,
    required this.captured,
    required this.commandId,
    required this.linkedAt,
    required this.linkedBy,
  });

  factory _read(_JsonReader member) => OrderMember(
    memberId: member.stringOrNull('member_id'),
    captured: member.boolean('captured'),
    commandId: member.string('command_id'),
    linkedAt: member.time('linked_at'),
    linkedBy: member.string('linked_by'),
  );

  /// The CDP's member ID; null for a capture.
  final String? memberId;
  final bool captured;

  /// The `MemberLinked` or `MemberCaptured` that set it.
  final String commandId;
  final DateTime linkedAt;
  final String linkedBy;

  Map<String, Object?> toJson() => {
    'member_id': memberId,
    'captured': captured,
    'command_id': commandId,
    'linked_at': Time.format(linkedAt),
    'linked_by': linkedBy,
  };
}

/// A full tax invoice asked for on an order (B14a, `TaxInvoiceRequested`):
/// the invoice's ID (made by the device), when, who asked and who approved.
/// Never the buyer, whose details are in the command alone until the server
/// has them; the invoice's number and LHDN status are the feed's
/// `tax_invoice` record ([TaxInvoiceDocument]).
@immutable
final class OrderTaxInvoice {
  const new({
    required this.id,
    required this.requestedAt,
    required this.requestedBy,
    required this.approvedBy,
  });

  factory _read(_JsonReader request) => OrderTaxInvoice(
    id: request.string('id'),
    requestedAt: request.time('requested_at'),
    requestedBy: request.string('requested_by'),
    approvedBy: request.stringOrNull('approved_by'),
  );

  /// The invoice's ID: the `tax_invoice` record's `id`.
  final String id;
  final DateTime requestedAt;
  final String requestedBy;

  /// The manager whose `issue_tax_invoice` approval it carried; null for a
  /// manager's own request, or none (then flagged `approval_missing`).
  final String? approvedBy;

  Map<String, Object?> toJson() => {
    'id': id,
    'requested_at': Time.format(requestedAt),
    'requested_by': requestedBy,
    'approved_by': approvedBy,
  };
}

/// How a bill is split (B10): equal parts, checks by item, or by amount (no
/// parts set ahead: each payment is its own part).
enum SplitMode implements ValueEnum {
  equal('equal'),
  item('item'),
  amount('amount');

  new(this.value);

  @override
  final String value;
}

/// A check's share of one of the order's lines: its weight against the
/// line's other shares, and the device's figures for it.
@immutable
final class SplitPartLine {
  const new({
    required this.lineId,
    required this.weight,
    required this.gross,
    required this.discount,
    required this.net,
  });

  factory _read(_JsonReader line) => SplitPartLine(
    lineId: line.string('line_id'),
    weight: line.integer('weight'),
    gross: line.money('gross'),
    discount: line.money('discount'),
    net: line.money('net'),
  );

  final String lineId;
  final int weight;
  final Money gross;
  final Money discount;
  final Money net;

  Map<String, Object?> toJson() => {
    'line_id': lineId,
    'weight': weight,
    'gross': gross.sen,
    'discount': discount.sen,
    'net': net.sen,
  };
}

/// A part of a split bill: its amount, fixed when the split was set, and for
/// a check by item its lines and its own [bill]; an equal part has neither.
@immutable
final class SplitPart {
  new({
    required this.id,
    required this.amount,
    required List<SplitPartLine> lines,
    required this.bill,
  }) : lines = List.unmodifiable(lines);

  factory _read(_JsonReader part) {
    final bill = part.objectOrNull('bill');
    return SplitPart(
      id: part.string('id'),
      amount: part.money('amount'),
      lines: [
        for (final line in part.objects('lines')) SplitPartLine._read(line),
      ],
      bill: bill == null ? null : _readBill(bill),
    );
  }

  final String id;
  final Money amount;
  final List<SplitPartLine> lines;
  final BillTotals? bill;

  Map<String, Object?> toJson() => {
    'id': id,
    'amount': amount.sen,
    'lines': [for (final line in lines) line.toJson()],
    'bill': bill?.toJson(),
  };
}

/// An order's bill split (B10), set by `SplitSet`. It changes until the order
/// holds a payment; any change to the bill drops it.
@immutable
final class OrderSplit {
  new({
    required this.id,
    required this.mode,
    required List<SplitPart> parts,
    required this.setAt,
    required this.setBy,
  }) : parts = List.unmodifiable(parts);

  factory _read(_JsonReader split) => OrderSplit(
    id: split.string('id'),
    mode: split.value('mode', SplitMode.values),
    parts: [for (final part in split.objects('parts')) SplitPart._read(part)],
    setAt: split.time('set_at'),
    setBy: split.string('set_by'),
  );

  final String id;
  final SplitMode mode;
  final List<SplitPart> parts;
  final DateTime setAt;
  final String setBy;

  SplitPart? part(String id) {
    for (final part in parts) {
      if (part.id == id) return part;
    }
    return null;
  }

  Map<String, Object?> toJson() => {
    'id': id,
    'mode': mode.value,
    'parts': [for (final part in parts) part.toJson()],
    'set_at': Time.format(setAt),
    'set_by': setBy,
  };
}

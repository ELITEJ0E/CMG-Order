import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/tender_options.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';

import 'package:pos_terminal/features/checkout/domain/discount_offers.dart';

import '../helpers/catalog_fixtures.dart';
import '../helpers/floor_fixtures.dart';
import 'scenario_run.dart';

const _date = scenarioBusinessDate;
const _manager = managerId;

CommandApproval _approved(Permission permission) =>
    CommandApproval(_manager, permission);

List<ScenarioRun> releaseScenarios() => [
  _shift(),
  _dineInOrder(),
  _tenders(),
  _splits(),
  _refunds(),
  _tables(),
  _members(),
  _training(),
];

NewLine _line(
  RunBuilder r,
  String code, {
  int quantity = 1,
  List<String> options = const [],
  String note = '',
  bool takeaway = false,
}) {
  final item = itemByCode(r.catalog, code);
  return NewLine(
    lineId: r.id(IdKind.line),
    itemId: item.id,
    itemCode: item.code,
    categoryId: item.categoryId,
    name: item.name,
    itemPrice: Money.sen(item.price),
    quantity: quantity,
    options: [for (final option in options) _option(r, option)],
    note: note,
    takeaway: takeaway,
  );
}

SoldOption _option(RunBuilder r, String code) {
  final group = groupByCode(
    r.catalog,
    code.substring(0, code.lastIndexOf('-')),
  );
  final option = group.options.firstWhere((option) => option.code == code);
  return SoldOption(
    groupId: group.id,
    optionId: option.id,
    name: option.name,
    price: Money.sen(option.price),
  );
}

({String drawer, String clock}) _openDay(RunBuilder r, {bool drawer = true}) {
  r.send(
    [const BusinessDayOpened(businessDate: _date)],
    staff: _manager,
    approval: _approved(Permission.openBusinessDay),
  );
  final clock = r.id(IdKind.clock);
  r.send([StaffClockedIn(clockEntryId: clock, businessDate: _date)]);
  final session = r.id(IdKind.drawer);
  if (drawer) {
    r.send([
      DrawerOpened(
        drawerSessionId: session,
        businessDate: _date,
        openingFloat: Money.sen(30000),
      ),
    ], approval: _approved(Permission.addFloat));
  }
  return (drawer: session, clock: clock);
}

String _open(
  RunBuilder r,
  OrderType type,
  List<NewLine> lines, {
  required int number,
  String? table,
}) {
  final orderId = r.id(IdKind.order);
  r.send([
    OrderOpened(
      orderId: orderId,
      orderType: type,
      number: number,
      businessDate: _date,
      tableId: table == null ? null : tableIdOf(table),
      guests: table == null ? null : seatsOf(table),
    ),
    LinesAdded(
      orderId: orderId,
      lines: lines,
      bill: billAfter(r.catalog, type, [
        for (final line in lines) line.toOrderLine(),
      ], const []),
    ),
  ]);
  return orderId;
}

void _send(RunBuilder r, String orderId) {
  final unsent = [
    for (final line in r.order(orderId).lines)
      if (line.status == LineStatus.unsent) line.id,
  ];
  r.send([
    RoundSent(orderId: orderId, roundId: r.id(IdKind.round), lineIds: unsent),
  ]);
}

void _payAndComplete(
  RunBuilder r,
  String orderId,
  PaymentDraft draft, {
  Money? amount,
  String? partId,
}) {
  final order = r.order(orderId);
  final unsent = [
    for (final line in order.lines)
      if (line.status == LineStatus.unsent) line.id,
  ];
  r.send([
    draft.toCommand(
      order,
      paymentId: r.id(IdKind.payment),
      cashRounding: true,
      businessDate: _date,
      amount: amount,
      partId: partId,
    ),
    if (unsent.isNotEmpty)
      RoundSent(orderId: orderId, roundId: r.id(IdKind.round), lineIds: unsent),
    OrderCompleted(
      orderId: orderId,
      bill: order.bill,
      receiptToken: r.receiptToken(),
      businessDate: _date,
    ),
  ]);
}

void _payPart(
  RunBuilder r,
  String orderId,
  PaymentDraft draft,
  SplitPart part,
) {
  r.send([
    draft.toCommand(
      r.order(orderId),
      paymentId: r.id(IdKind.payment),
      cashRounding: true,
      businessDate: _date,
      amount: part.amount,
      partId: part.id,
    ),
  ]);
}

const _visa = TenderOption(code: 'visa', label: 'Visa');
const _grabPay = TenderOption(code: 'grabpay', label: 'GrabPay');

List<OrderLine> _linesOf(
  OrderDocument order, {
  Set<String> without = const {},
}) => [
  for (final line in order.lines)
    if (!without.contains(line.id)) line,
];

ScenarioRun _shift() {
  final r = RunBuilder(
    1,
    'shift',
    'The day opens, both staff clock in, the drawer opens with its float, '
        'float is added, cash is picked up, the drawer opens with no sale '
        'and is counted, and both staff clock out.',
  );
  final (:drawer, :clock) = _openDay(r);
  final managerClock = r.id(IdKind.clock);
  r.send([
    StaffClockedIn(clockEntryId: managerClock, businessDate: _date),
  ], staff: _manager);
  r.send([
    FloatAdded(
      drawerSessionId: drawer,
      amount: Money.sen(5000),
      reason: 'Top up change',
    ),
  ], approval: _approved(Permission.addFloat));
  r.send([
    CashPickedUp(
      drawerSessionId: drawer,
      amount: Money.sen(10000),
      reason: 'Scheduled pickup',
    ),
  ], approval: _approved(Permission.cashPickup));
  r.send([
    DrawerOpenedWithoutSale(drawerSessionId: drawer, reason: 'Change money'),
  ], approval: _approved(Permission.openDrawer));
  r.send([
    DrawerCounted(
      drawerSessionId: drawer,
      counted: Money.sen(25000),
      reason: null,
    ),
  ], approval: _approved(Permission.closeDrawer));
  r.send([StaffClockedOut(clockEntryId: managerClock)], staff: _manager);
  r.send([StaffClockedOut(clockEntryId: clock)]);
  return r.finish();
}

ScenarioRun _dineInOrder() {
  final r = RunBuilder(
    2,
    'dine-in-order',
    'A dine-in order at T1 from its first line to a cash payment: lines '
        'with options and a note, a change, a removal, takeaway, bill and '
        'item discounts, a round sent and its kitchen steps, a sent line '
        'voided, the bill printed, the order completed, three receipts and '
        'a tax invoice.',
  );
  _openDay(r);
  final burger = _line(
    r,
    'BUR-001',
    options: ['MOD-002-01'],
    note: 'No onions',
  );
  final orderId = _open(r, OrderType.dineIn, [burger], number: 1, table: 'T1');
  final type = OrderType.dineIn;

  final fries = _line(r, 'SID-001', quantity: 2);
  final tea = _line(r, 'ADD-001');
  var order = r.order(orderId);
  r.send([
    LinesAdded(
      orderId: orderId,
      lines: [fries, tea],
      bill: billAfter(r.catalog, type, [
        ...order.lines,
        fries.toOrderLine(),
        tea.toOrderLine(),
      ], order.discounts),
    ),
  ]);
  order = r.order(orderId);
  r.send([
    LinesRemoved(
      orderId: orderId,
      lineIds: [tea.lineId],
      bill: billAfter(
        r.catalog,
        type,
        _linesOf(order, without: {tea.lineId}),
        order.discounts,
      ),
    ),
  ]);
  r.send([OrderNoteSet(orderId: orderId, note: 'Birthday table')]);

  order = r.order(orderId);
  final bigger = order
      .line(burger.lineId)!
      .copyWith(quantity: 2, note: 'No onions, extra sauce');
  r.send([
    LineChanged(
      orderId: orderId,
      lineId: burger.lineId,
      quantity: bigger.quantity,
      options: bigger.options,
      note: bigger.note,
      takeaway: bigger.takeaway,
      bill: billAfter(r.catalog, type, [
        for (final line in order.lines)
          if (line.id == burger.lineId) bigger else line,
      ], order.discounts),
    ),
  ]);

  order = r.order(orderId);
  r.send([
    LinesTakeawaySet(
      orderId: orderId,
      lineIds: [fries.lineId],
      takeaway: true,
      bill: billAfter(r.catalog, type, [
        for (final line in order.lines)
          if (line.id == fries.lineId) line.copyWith(takeaway: true) else line,
      ], order.discounts),
    ),
  ]);

  final combo = _line(r, 'COM-001', options: ['MOD-003-01', 'MOD-004-01']);
  order = r.order(orderId);
  r.send([
    LinesAdded(
      orderId: orderId,
      lines: [combo],
      bill: billAfter(r.catalog, type, [
        ...order.lines,
        combo.toOrderLine(),
      ], order.discounts),
    ),
  ]);

  _applyDiscount(r, orderId, 'SENIOR-10');
  order = r.order(orderId);
  final senior = _discountId(r, 'SENIOR-10');
  r.send([
    DiscountRemoved(
      orderId: orderId,
      discountId: senior,
      bill: billAfter(r.catalog, type, order.lines, [
        for (final each in order.discounts)
          if (each.discountId != senior) each,
      ]),
    ),
  ]);
  _applyDiscount(r, orderId, 'STUDENT-COMBO-5');
  _applyDiscount(r, orderId, 'MALL-TENANT-15');

  _send(r, orderId);
  final roundId = r.order(orderId).rounds.single.id;
  for (final status in [
    RoundStatus.preparing,
    RoundStatus.ready,
    RoundStatus.collected,
  ]) {
    r.send([
      RoundStatusSet(orderId: orderId, roundId: roundId, status: status),
    ]);
  }
  r.send([RoundUncollected(orderId: orderId, roundId: roundId)]);

  order = r.order(orderId);
  r.send([
    LineVoided(
      orderId: orderId,
      lineId: fries.lineId,
      reason: 'Wrong item entered',
      bill: billAfter(
        r.catalog,
        type,
        _linesOf(order, without: {fries.lineId}),
        [
          for (final each in order.discounts)
            if (each.lineId != fries.lineId) each,
        ],
      ),
    ),
  ], approval: _approved(Permission.voidSentLine));
  r.send([BillPrinted(orderId: orderId)]);

  _payAndComplete(r, orderId, CashDraft(received: Money.sen(20000)));
  final paymentId = r.order(orderId).payments.single.id;
  r.send([ReceiptRequested(orderId: orderId, kind: ReceiptKind.print)]);
  r.send([
    ReceiptRequested(
      orderId: orderId,
      kind: ReceiptKind.email,
      email: 'aminah@example.com',
      paymentId: paymentId,
    ),
  ]);
  r.send([ReceiptRequested(orderId: orderId, kind: ReceiptKind.qr)]);
  r.send([
    TaxInvoiceRequested(
      orderId: orderId,
      taxInvoiceId: r.id(IdKind.taxInvoice),
      buyer: const TaxInvoiceBuyer(
        name: 'Syarikat Maju Jaya Sdn. Bhd.',
        tin: 'C2584563200',
        idType: BuyerIdType.brn,
        idValue: '201901234567',
        sstNo: 'W10-1808-32000001',
        email: 'accounts@majujaya.com.my',
        phone: '+60312345678',
        address: TaxInvoiceAddress(
          line1: 'Lot 66, Jalan Perusahaan 2',
          line2: 'Bangsar South',
          line3: null,
          postcode: '59200',
          city: 'Kuala Lumpur',
          stateCode: '14',
        ),
      ),
    ),
  ], approval: _approved(Permission.issueTaxInvoice));
  return r.finish();
}

String _discountId(RunBuilder r, String code) =>
    r.catalog.resource.discounts.firstWhere((each) => each.code == code).id;

void _applyDiscount(RunBuilder r, String orderId, String code) {
  final discount = r.catalog.resource.discounts.firstWhere(
    (each) => each.code == code,
  );
  final terms = r.catalog.reducerDiscount(discount.id)!.terms;
  final order = r.order(orderId);
  var lines = order.lines;
  var discounts = order.discounts;
  String? lineId;
  if (terms.level == DiscountLevel.item) {
    lineId = DiscountOffers.freeLineFor(order, terms.categoryId)!.id;
    lines = [
      for (final line in lines)
        if (line.id == lineId) line.pinnedTo(discount.id) else line,
    ];
  } else {
    discounts = [
      for (final each in discounts)
        if (!each.isBillLevel) each,
    ];
  }
  r.send(
    [
      if (terms.level == DiscountLevel.bill)
        for (final replaced in order.discounts.where(
          (each) => each.isBillLevel,
        ))
          DiscountRemoved(
            orderId: orderId,
            discountId: replaced.discountId,
            bill: billAfter(r.catalog, order.type, lines, discounts),
          ),
      DiscountApplied(
        orderId: orderId,
        discountId: discount.id,
        code: discount.code,
        name: discount.name,
        terms: terms,
        lineId: lineId,
        bill: billAfter(r.catalog, order.type, lines, [
          ...discounts,
          OrderDiscount(
            discountId: discount.id,
            code: discount.code,
            name: discount.name,
            terms: terms,
            taken: Money.zero,
            lineId: lineId,
          ),
        ]),
      ),
    ],
    approval: discount.requiresPermission == null
        ? null
        : _approved(Permission.applyManagerDiscount),
  );
}

ScenarioRun _tenders() {
  final r = RunBuilder(
    3,
    'tenders',
    'Takeaway orders paid by card, DuitNow QR, an e-wallet offline and a '
        'card offline.',
  );
  _openDay(r);
  var number = 0;
  String takeaway(String code) => _open(r, OrderType.takeaway, [
    _line(r, code, quantity: 2),
  ], number: ++number);

  _payAndComplete(
    r,
    takeaway('BUR-001'),
    const RecordedDraft(
      tender: Tender.card,
      provider: _visa,
      approvalCode: '482913',
      traceNumber: '000417',
    ),
  );
  _payAndComplete(
    r,
    takeaway('BUR-002'),
    const RecordedDraft(
      tender: Tender.duitNow,
      reference: 'DN20261210MBBQR0001',
    ),
  );
  _payAndComplete(
    r,
    takeaway('SID-001'),
    const OfflineDraft(
      kind: OfflineKind.eWallet,
      reason: 'Network outage',
      provider: _grabPay,
      reference: 'GP2026121088123',
    ),
  );
  _payAndComplete(
    r,
    takeaway('SID-002'),
    const OfflineDraft(
      kind: OfflineKind.card,
      reason: 'Card terminal offline',
      provider: _visa,
      approvalCode: '551207',
      traceNumber: '000418',
    ),
  );
  return r.finish();
}

ScenarioRun _splits() {
  final r = RunBuilder(
    4,
    'splits',
    'A dine-in bill split equally in two and paid part by part, one split '
        'cleared, and a split by the amount.',
  );
  _openDay(r);
  final paid = _open(
    r,
    OrderType.dineIn,
    [_line(r, 'BUR-001'), _line(r, 'SID-001', quantity: 2)],
    number: 1,
    table: 'T2',
  );
  var parts = [
    for (final amount in SplitCalculator.equally(r.order(paid).bill.total, 2))
      SplitPart(
        id: r.id(IdKind.part),
        amount: amount,
        lines: const [],
        bill: null,
      ),
  ];
  r.send([
    SplitSet(
      orderId: paid,
      splitId: r.id(IdKind.split),
      mode: SplitMode.equal,
      parts: parts,
    ),
  ]);
  _payPart(r, paid, CashDraft(received: Money.sen(20000)), parts.first);
  _payAndComplete(
    r,
    paid,
    const RecordedDraft(
      tender: Tender.card,
      provider: _visa,
      approvalCode: '482914',
      traceNumber: '000419',
    ),
    amount: parts.last.amount,
    partId: parts.last.id,
  );

  final cleared = _open(
    r,
    OrderType.dineIn,
    [_line(r, 'BUR-002')],
    number: 2,
    table: 'T3',
  );
  final splitId = r.id(IdKind.split);
  parts = [
    for (final amount in SplitCalculator.equally(
      r.order(cleared).bill.total,
      3,
    ))
      SplitPart(
        id: r.id(IdKind.part),
        amount: amount,
        lines: const [],
        bill: null,
      ),
  ];
  r.send([
    SplitSet(
      orderId: cleared,
      splitId: splitId,
      mode: SplitMode.equal,
      parts: parts,
    ),
  ]);
  r.send([SplitCleared(orderId: cleared, splitId: splitId)]);

  final byAmount = _open(
    r,
    OrderType.dineIn,
    [_line(r, 'BUR-001', quantity: 2)],
    number: 3,
    table: 'T4',
  );
  r.send([
    SplitSet(
      orderId: byAmount,
      splitId: r.id(IdKind.split),
      mode: SplitMode.amount,
      parts: const [],
    ),
  ]);
  return r.finish();
}

ScenarioRun _refunds() {
  final r = RunBuilder(
    5,
    'refunds',
    'A takeaway order paid in cash and by card then refunded whole, and a '
        'split part paid back before its order closes.',
  );
  _openDay(r);
  final settings = r.catalog.outletSettings('Asia/Kuala_Lumpur');

  final sale = _open(r, OrderType.takeaway, [
    _line(r, 'BUR-001', quantity: 2),
  ], number: 1);
  var order = r.order(sale);
  r.send([
    CashDraft(received: Money.sen(1000)).toCommand(
      order,
      paymentId: r.id(IdKind.payment),
      cashRounding: true,
      businessDate: _date,
      amount: Money.sen(1000),
    ),
  ]);
  _payAndComplete(
    r,
    sale,
    const RecordedDraft(
      tender: Tender.card,
      provider: _visa,
      approvalCode: '482915',
      traceNumber: '000420',
    ),
  );
  final plan = RefundPlan.whole(r.order(sale), settings);
  r.send([
    OrderRefunded(
      orderId: sale,
      refundId: r.id(IdKind.refund),
      lines: plan.lines,
      bill: plan.bill,
      parts: plan.parts,
      reason: 'Order prepared wrongly',
      businessDate: _date,
    ),
  ], approval: _approved(Permission.refund));

  final split = _open(
    r,
    OrderType.dineIn,
    [_line(r, 'BUR-002'), _line(r, 'SID-001')],
    number: 2,
    table: 'T5',
  );
  final parts = [
    for (final amount in SplitCalculator.equally(r.order(split).bill.total, 2))
      SplitPart(
        id: r.id(IdKind.part),
        amount: amount,
        lines: const [],
        bill: null,
      ),
  ];
  r.send([
    SplitSet(
      orderId: split,
      splitId: r.id(IdKind.split),
      mode: SplitMode.equal,
      parts: parts,
    ),
  ]);
  _payPart(
    r,
    split,
    const RecordedDraft(
      tender: Tender.card,
      provider: _visa,
      approvalCode: '482916',
      traceNumber: '000421',
    ),
    parts.first,
  );
  order = r.order(split);
  final payment = order.payments.single;
  r.send([
    PaymentRefunded(
      orderId: split,
      refundId: r.id(IdKind.refund),
      part: RefundPart(
        paymentId: payment.id,
        tender: payment.tender,
        amount: order.leftToRefund(payment),
        rounding: Money.zero,
      ),
      reason: 'Payment issue',
      businessDate: _date,
    ),
  ], approval: _approved(Permission.refund));
  return r.finish();
}

ScenarioRun _tables() {
  final r = RunBuilder(
    6,
    'tables',
    'A takeaway order seated at a table, moved, and merged into another; '
        'an order held and resumed, one cancelled and one voided.',
  );
  _openDay(r);

  final first = _open(r, OrderType.takeaway, [_line(r, 'BUR-001')], number: 1);
  var order = r.order(first);
  r.send([
    OrderSeated(
      orderId: first,
      tableId: tableIdOf('T6'),
      guests: seatsOf('T6'),
      bill: billAfter(
        r.catalog,
        OrderType.dineIn,
        order.lines,
        order.discounts,
      ),
    ),
  ]);
  r.send([OrderMoved(orderId: first, tableId: tableIdOf('T7'))]);

  final second = _open(
    r,
    OrderType.dineIn,
    [_line(r, 'SID-001')],
    number: 2,
    table: 'T8',
  );
  final target = r.order(second);
  order = r.order(first);
  r.send([
    OrdersMerged(
      orderId: second,
      sourceOrderId: first,
      bill: billAfter(
        r.catalog,
        OrderType.dineIn,
        [...target.lines, ...order.lines],
        [...target.discounts, ...order.discounts],
      ),
    ),
  ]);

  final held = _open(r, OrderType.takeaway, [_line(r, 'DES-001')], number: 3);
  r.send([OrderHeld(orderId: held)]);
  r.send([OrderResumed(orderId: held)]);
  r.send([
    OrderCancelled(
      orderId: held,
      reason: 'Customer changed mind',
      businessDate: _date,
    ),
  ]);

  final voided = _open(
    r,
    OrderType.dineIn,
    [_line(r, 'BUR-002')],
    number: 4,
    table: 'T9',
  );
  _send(r, voided);
  r.send([
    OrderVoided(
      orderId: voided,
      reason: 'Customer cancelled',
      businessDate: _date,
    ),
  ], approval: _approved(Permission.voidUnpaidOrder));
  return r.finish();
}

const scenarioMemberId = '0193c000-0000-7000-8000-000000000001';

ScenarioRun _members() {
  final r = RunBuilder(
    7,
    'members',
    'A member captured at the till and unlinked, then another linked.',
  );
  _openDay(r);
  final orderId = _open(r, OrderType.takeaway, [
    _line(r, 'BUR-001'),
  ], number: 1);
  r.send([
    MemberCaptured(
      orderId: orderId,
      phone: '+60123456789',
      firstName: 'Aminah',
      email: 'aminah@example.com',
      smsConsent: true,
      emailConsent: true,
      whatsappConsent: false,
    ),
  ]);
  r.send([MemberUnlinked(orderId: orderId)]);
  r.send([MemberLinked(orderId: orderId, memberId: scenarioMemberId)]);
  return r.finish();
}

ScenarioRun _training() {
  final r = RunBuilder(
    8,
    'training',
    'Training mode started with a manager and ended.',
  );
  _openDay(r);
  final session = r.id(IdKind.training);
  r.send([
    TrainingStarted(trainingSessionId: session),
  ], approval: _approved(Permission.startTrainingMode));
  r.send([TrainingEnded(trainingSessionId: session)]);
  return r.finish();
}

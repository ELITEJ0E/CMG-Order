import 'package:meta/meta.dart';
import 'package:pos_rules/src/json_reader.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/status.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';

/// A business day's figures as the server added them up (B7,
/// `resources/contracts/reports/summary.schema.json`; the backend's
/// `Report\DaySummary`): the end of day's summary, the summary report by
/// counter, and a Z-report's body.
///
/// Parsed, never computed: the app reads the server's figures and never adds
/// up a day itself. Read as the sync documents are ([JsonReader]): a member
/// this app does not know is ignored; a [FormatException] for one missing
/// or of another JSON type. [toJson] writes it back as the same JSON.
@immutable
final class DaySummary {
  new({
    required this.businessDate,
    required this.counter,
    required this.sales,
    required this.orders,
    required this.payments,
    required List<TenderTotal> tenders,
    required this.refunds,
    required List<DrawerSummary> drawers,
    required this.cash,
    required List<FlaggedOrder> flaggedOrders,
  }) : tenders = List.unmodifiable(tenders),
       drawers = List.unmodifiable(drawers),
       flaggedOrders = List.unmodifiable(flaggedOrders);

  /// A summary from its JSON; a [FormatException] when it is not one.
  factory fromJson(Object? json) {
    final summary = JsonReader.of(json, 'summary');
    return DaySummary(
      businessDate: summary.string('business_date'),
      counter: switch (summary.objectOrNull('counter')) {
        final counter? => SummaryCounter._read(counter),
        null => null,
      },
      sales: SalesFigures._read(summary.object('sales')),
      orders: OrderCounts._read(summary.object('orders')),
      payments: PaymentTotals._read(summary.object('payments')),
      tenders: [
        for (final tender in summary.objects('tenders'))
          TenderTotal._read(tender),
      ],
      refunds: RefundTotals._read(summary.object('refunds')),
      drawers: [
        for (final drawer in summary.objects('drawers'))
          DrawerSummary._read(drawer),
      ],
      cash: CashTotals._read(summary.object('cash')),
      flaggedOrders: [
        for (final order in summary.objects('flagged_orders'))
          FlaggedOrder._read(order),
      ],
    );
  }

  final String businessDate;

  /// The counter it is of; null for the whole outlet.
  final SummaryCounter? counter;
  final SalesFigures sales;
  final OrderCounts orders;
  final PaymentTotals payments;

  /// Every tender, in the order cash, card, duitnow, ewallet.
  final List<TenderTotal> tenders;
  final RefundTotals refunds;

  /// Each drawer session, by counter number then ID.
  final List<DrawerSummary> drawers;
  final CashTotals cash;
  final List<FlaggedOrder> flaggedOrders;

  /// The tender's figures (every tender is listed).
  TenderTotal tender(Tender tender) =>
      tenders.firstWhere((each) => each.tender == tender);

  /// What every tender but cash collected: the card, DuitNow QR and e-wallet
  /// payments.
  Money get nonCashCollected => Money.sum([
    for (final each in tenders)
      if (!each.tender.isCash) each.collected,
  ]);

  Map<String, Object?> toJson() => {
    'business_date': businessDate,
    'counter': counter?.toJson(),
    'sales': sales.toJson(),
    'orders': orders.toJson(),
    'payments': payments.toJson(),
    'tenders': [for (final tender in tenders) tender.toJson()],
    'refunds': refunds.toJson(),
    'drawers': [for (final drawer in drawers) drawer.toJson()],
    'cash': cash.toJson(),
    'flagged_orders': [for (final order in flaggedOrders) order.toJson()],
  };
}

/// A counter, as the reports name one.
@immutable
final class SummaryCounter {
  const new({required this.id, required this.number, required this.name});

  factory _read(JsonReader counter) => SummaryCounter(
    id: counter.string('id'),
    number: counter.integer('number'),
    name: counter.string('name'),
  );

  final String id;
  final int number;
  final String name;

  Map<String, Object?> toJson() => {'id': id, 'number': number, 'name': name};
}

/// Bills added up, as the devices sold them (the day's sales, or its sale
/// refunds').
@immutable
final class SalesFigures {
  const new({
    required this.gross,
    required this.discount,
    required this.net,
    required this.serviceCharge,
    required this.tax,
    required this.total,
  });

  factory _read(JsonReader sales) => SalesFigures(
    gross: sales.money('gross'),
    discount: sales.money('discount'),
    net: sales.money('net'),
    serviceCharge: sales.money('service_charge'),
    tax: sales.money('tax'),
    total: sales.money('total'),
  );

  final Money gross;
  final Money discount;
  final Money net;
  final Money serviceCharge;
  final Money tax;
  final Money total;

  Map<String, Object?> toJson() => {
    'gross': gross.sen,
    'discount': discount.sen,
    'net': net.sen,
    'service_charge': serviceCharge.sen,
    'tax': tax.sen,
    'total': total.sen,
  };
}

/// Orders closed on the day, by how; [refunded] counts the orders with a
/// sale refund among the day's refunds.
@immutable
final class OrderCounts {
  const new({
    required this.completed,
    required this.cancelled,
    required this.voided,
    required this.refunded,
  });

  factory _read(JsonReader orders) => OrderCounts(
    completed: orders.integer('completed'),
    cancelled: orders.integer('cancelled'),
    voided: orders.integer('voided'),
    refunded: orders.integer('refunded'),
  );

  final int completed;
  final int cancelled;
  final int voided;
  final int refunded;

  Map<String, Object?> toJson() => {
    'completed': completed,
    'cancelled': cancelled,
    'voided': voided,
    'refunded': refunded,
  };
}

/// The day's payments added up: [collected] is [amount] + cash [rounding].
@immutable
final class PaymentTotals {
  const new({
    required this.count,
    required this.amount,
    required this.rounding,
    required this.collected,
  });

  factory _read(JsonReader payments) => PaymentTotals(
    count: payments.integer('count'),
    amount: payments.money('amount'),
    rounding: payments.money('rounding'),
    collected: payments.money('collected'),
  );

  final int count;
  final Money amount;
  final Money rounding;
  final Money collected;

  Map<String, Object?> toJson() => {
    'count': count,
    'amount': amount.sen,
    'rounding': rounding.sen,
    'collected': collected.sen,
  };
}

/// One tender's payments: [collected] = [online] + [offline].
@immutable
final class TenderTotal {
  const new({
    required this.tender,
    required this.count,
    required this.collected,
    required this.online,
    required this.offline,
  });

  factory _read(JsonReader tender) => TenderTotal(
    tender: tender.value('tender', Tender.values),
    count: tender.integer('count'),
    collected: tender.money('collected'),
    online: tender.money('online'),
    offline: tender.money('offline'),
  );

  final Tender tender;
  final int count;
  final Money collected;
  final Money online;
  final Money offline;

  Map<String, Object?> toJson() => {
    'tender': tender.value,
    'count': count,
    'collected': collected.sen,
    'online': online.sen,
    'offline': offline.sen,
  };
}

/// The refunds made on the day, whatever the sale's day: [total] =
/// [amount] + cash [rounding], what was paid back.
@immutable
final class RefundTotals {
  new({
    required this.count,
    required this.amount,
    required this.rounding,
    required this.total,
    required this.sales,
    required List<TenderRefund> tenders,
  }) : tenders = List.unmodifiable(tenders);

  factory _read(JsonReader refunds) => RefundTotals(
    count: refunds.integer('count'),
    amount: refunds.money('amount'),
    rounding: refunds.money('rounding'),
    total: refunds.money('total'),
    sales: SalesFigures._read(refunds.object('sales')),
    tenders: [
      for (final tender in refunds.objects('tenders'))
        TenderRefund._read(tender),
    ],
  );

  final int count;
  final Money amount;
  final Money rounding;
  final Money total;

  /// The sale refunds' figures as the devices showed them.
  final SalesFigures sales;

  /// Every tender, in the order cash, card, duitnow, ewallet.
  final List<TenderRefund> tenders;

  Map<String, Object?> toJson() => {
    'count': count,
    'amount': amount.sen,
    'rounding': rounding.sen,
    'total': total.sen,
    'sales': sales.toJson(),
    'tenders': [for (final tender in tenders) tender.toJson()],
  };
}

/// What went back by one tender: its refund parts and their amount and
/// rounding.
@immutable
final class TenderRefund {
  const new({
    required this.tender,
    required this.count,
    required this.refunded,
  });

  factory _read(JsonReader tender) => TenderRefund(
    tender: tender.value('tender', Tender.values),
    count: tender.integer('count'),
    refunded: tender.money('refunded'),
  );

  final Tender tender;
  final int count;
  final Money refunded;

  Map<String, Object?> toJson() => {
    'tender': tender.value,
    'count': count,
    'refunded': refunded.sen,
  };
}

/// One drawer session's figures on the day.
@immutable
final class DrawerSummary {
  const new({
    required this.drawerSessionId,
    required this.counter,
    required this.status,
    required this.openingFloat,
    required this.floatsAdded,
    required this.cashSales,
    required this.cashRefunds,
    required this.pickups,
    required this.expected,
    required this.counted,
    required this.variance,
    required this.varianceReason,
  });

  factory _read(JsonReader drawer) => DrawerSummary(
    drawerSessionId: drawer.string('drawer_session_id'),
    counter: SummaryCounter._read(drawer.object('counter')),
    status: drawer.value('status', DrawerStatus.values),
    openingFloat: drawer.money('opening_float'),
    floatsAdded: drawer.money('floats_added'),
    cashSales: drawer.money('cash_sales'),
    cashRefunds: drawer.money('cash_refunds'),
    pickups: drawer.money('pickups'),
    expected: drawer.money('expected'),
    counted: drawer.moneyOrNull('counted'),
    variance: drawer.moneyOrNull('variance'),
    varianceReason: drawer.stringOrNull('variance_reason'),
  );

  final String drawerSessionId;
  final SummaryCounter counter;
  final DrawerStatus status;
  final Money openingFloat;
  final Money floatsAdded;
  final Money cashSales;
  final Money cashRefunds;
  final Money pickups;
  final Money expected;
  final Money? counted;
  final Money? variance;
  final String? varianceReason;

  Map<String, Object?> toJson() => {
    'drawer_session_id': drawerSessionId,
    'counter': counter.toJson(),
    'status': status.value,
    'opening_float': openingFloat.sen,
    'floats_added': floatsAdded.sen,
    'cash_sales': cashSales.sen,
    'cash_refunds': cashRefunds.sen,
    'pickups': pickups.sen,
    'expected': expected.sen,
    'counted': counted?.sen,
    'variance': variance?.sen,
    'variance_reason': varianceReason,
  };
}

/// The drawers added up: [expected] over every session, [counted] and
/// [variance] over the counted ones, and how many are [uncounted].
@immutable
final class CashTotals {
  const new({
    required this.expected,
    required this.counted,
    required this.variance,
    required this.uncounted,
  });

  factory _read(JsonReader cash) => CashTotals(
    expected: cash.money('expected'),
    counted: cash.money('counted'),
    variance: cash.money('variance'),
    uncounted: cash.integer('uncounted'),
  );

  final Money expected;
  final Money counted;
  final Money variance;
  final int uncounted;

  Map<String, Object?> toJson() => {
    'expected': expected.sen,
    'counted': counted.sen,
    'variance': variance.sen,
    'uncounted': uncounted,
  };
}

/// An order of the day with flags, each code once.
@immutable
final class FlaggedOrder {
  new({
    required this.orderId,
    required this.displayNumber,
    required this.status,
    required List<String> flags,
  }) : flags = List.unmodifiable(flags);

  factory _read(JsonReader order) => FlaggedOrder(
    orderId: order.string('order_id'),
    displayNumber: order.string('display_number'),
    status: order.value('status', OrderStatus.values),
    flags: [for (final code in order.list('flags')) _code(code)],
  );

  final String orderId;
  final String displayNumber;
  final OrderStatus status;

  /// The flags' codes, as the server wrote them (a code this app does not
  /// know is kept).
  final List<String> flags;

  Map<String, Object?> toJson() => {
    'order_id': orderId,
    'display_number': displayNumber,
    'status': status.value,
    'flags': flags,
  };
}

String _code(Object? code) => code is String
    ? code
    : throw FormatException(
        'a flagged order has a flag code not a string',
        code,
      );

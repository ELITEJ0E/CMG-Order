import 'package:meta/meta.dart';
import 'package:pos_rules/src/bill/bill.dart';
import 'package:pos_rules/src/json_reader.dart';
import 'package:pos_rules/src/menu/modifiers.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/order/discount.dart';
import 'package:pos_rules/src/order/line.dart';
import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/status.dart';
import 'package:pos_rules/src/sync/flags.dart';
import 'package:pos_rules/src/sync/records.dart';
import 'package:pos_rules/src/sync/time.dart';
import 'package:pos_rules/src/value_enum.dart';

part 'business_day_document.dart';
part 'clock_entry_document.dart';
part 'drawer_session_document.dart';
part 'order_document.dart';
part 'tax_invoice_document.dart';
part 'training_session_document.dart';

/// The documents' reader ([JsonReader]), by the name the parts use.
typedef _JsonReader = JsonReader;

/// A record as the reducers answer it and the change feed carries it: an
/// order, a business day, a drawer session, a clock entry or a training
/// session, each modelled
/// whole as its schema (`apps/pos/resources/contracts/sync/*.schema.json`)
/// stands, so a document read and written back ([toJson]) is the same JSON.
///
/// Reading is lenient where the wire may run ahead of the app: a member this
/// app does not know is ignored, and a flag code it does not know is kept as
/// it is ([Flag.code]). A member missing or of the wrong JSON type, or a
/// status, tender or other value it cannot read, is a [FormatException]: the
/// app keeps such a document as sent and does not fold commands onto it.
@immutable
sealed class RecordDocument {
  const new();

  /// A [type]'s document from its JSON.
  static RecordDocument fromJson(RecordType type, Object? json) =>
      switch (type) {
        RecordType.order => OrderDocument.fromJson(json),
        RecordType.businessDay => BusinessDayDocument.fromJson(json),
        RecordType.drawerSession => DrawerSessionDocument.fromJson(json),
        RecordType.clockEntry => ClockEntryDocument.fromJson(json),
        RecordType.trainingSession => TrainingSessionDocument.fromJson(json),
      };

  RecordType get recordType;

  String get id;

  /// The time of the last command applied to it.
  DateTime get changedAt;

  /// The commands applied to it.
  int get revision;

  List<Flag> get flags;

  RecordRef get ref => RecordRef(recordType, id);

  /// The document as its schema has it: amounts in sen, times in UTC with
  /// milliseconds.
  Map<String, Object?> toJson();
}

/// An order's, or a refund's, figures in sen: what the device showed, or what
/// the server works out with [BillCalculator] to check it. Cash rounding is
/// not here: it belongs to a cash payment.
@immutable
final class BillTotals {
  const new({
    required this.gross,
    required this.discount,
    required this.net,
    required this.serviceCharge,
    required this.tax,
    required this.total,
  });

  /// The figures of [bill].
  new of(Bill bill)
    : this(
        gross: bill.gross,
        discount: bill.discount,
        net: bill.net,
        serviceCharge: bill.serviceCharge,
        tax: bill.tax,
        total: bill.total,
      );

  factory fromJson(Object? json) => _readBill(_JsonReader.of(json, 'bill'));

  static const BillTotals zero = BillTotals(
    gross: Money.zero,
    discount: Money.zero,
    net: Money.zero,
    serviceCharge: Money.zero,
    tax: Money.zero,
    total: Money.zero,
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

  @override
  bool operator ==(Object other) =>
      other is BillTotals &&
      other.gross == gross &&
      other.discount == discount &&
      other.net == net &&
      other.serviceCharge == serviceCharge &&
      other.tax == tax &&
      other.total == total;

  @override
  int get hashCode =>
      Object.hash(gross, discount, net, serviceCharge, tax, total);

  @override
  String toString() => 'BillTotals(${toJson()})';
}

BillTotals _readBill(_JsonReader bill) => BillTotals(
  gross: bill.money('gross'),
  discount: bill.money('discount'),
  net: bill.money('net'),
  serviceCharge: bill.money('service_charge'),
  tax: bill.money('tax'),
  total: bill.money('total'),
);

List<Flag> _readFlags(_JsonReader document) => [
  for (final flag in document.objects('flags'))
    Flag.raw(
      code: flag.string('code'),
      detail: flag.raw('detail'),
      commandId: flag.string('command_id'),
    ),
];

List<Map<String, Object?>> _flagsJson(List<Flag> flags) => [
  for (final flag in flags) flag.toJson(),
];

/// Marks a `copyWith` argument not given, so null can be given.
const Object _keep = _Keep();

/// A `copyWith` argument: [current] when not given ([_keep]), else [given]
/// (null included). A [TypeError] for a value of another type.
T _kept<T>(Object? given, T current) =>
    identical(given, _keep) ? current : given as T;

final class _Keep {
  const new();
}

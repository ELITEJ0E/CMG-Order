part of 'documents.dart';

/// A drawer session is open from its opening float until it is counted,
/// which closes it for good.
enum DrawerStatus implements ValueEnum {
  open('open'),
  counted('counted');

  new(this.value);

  @override
  final String value;
}

/// What a drawer session's movement was: its log, as the till's drawer
/// history shows it.
enum MovementKind implements ValueEnum {
  /// The cash put in at opening.
  openingFloat('opening_float'),

  /// Cash added since (change money).
  floatAdded('float_added'),

  /// Cash taken out to the safe.
  cashPickup('cash_pickup'),

  /// The drawer opened without a sale; no cash moves.
  noSale('no_sale'),

  /// The drawer counted and closed: the amount is what was counted.
  count('count');

  new(this.value);

  @override
  final String value;
}

/// One entry of a drawer session's log, named by the command that made it.
/// [amount] is never negative: its [kind] says which way the cash went.
@immutable
final class Movement {
  const new({
    required this.commandId,
    required this.kind,
    required this.amount,
    required this.reason,
    required this.staffId,
    required this.approvedBy,
    required this.occurredAt,
  });

  final String commandId;
  final MovementKind kind;
  final Money amount;
  final String? reason;
  final String staffId;
  final String? approvedBy;
  final DateTime occurredAt;

  Map<String, Object?> toJson() => {
    'command_id': commandId,
    'kind': kind.value,
    'amount': amount.sen,
    'reason': reason,
    'staff_id': staffId,
    'approved_by': approvedBy,
    'occurred_at': Time.format(occurredAt),
  };
}

/// A counter's cash drawer from its opening float to its count
/// (`resources/contracts/sync/drawer-session.schema.json`; the backend's
/// `DrawerSession` and `DrawerDocument`): named by the ID the device made,
/// filed under the business day it was opened on (its reducer:
/// `DrawerReducer`).
///
/// [expected] is the cash that should be in it: the opening float, the floats
/// added and the cash sales, less the pickups and the cash refunds.
final class DrawerSessionDocument extends RecordDocument {
  new({
    required this.id,
    required this.outletId,
    required this.counterId,
    required this.deviceId,
    required this.businessDate,
    required this.status,
    required this.openingFloat,
    required this.floatsAdded,
    required this.cashSales,
    required this.cashRefunds,
    required this.pickups,
    required this.counted,
    required this.variance,
    required this.varianceReason,
    required List<Movement> movements,
    required List<Flag> flags,
    required this.openedBy,
    required this.openedAt,
    required this.countedBy,
    required this.countedAt,
    required this.changedAt,
    required this.revision,
  }) : movements = List.unmodifiable(movements),
       flags = List.unmodifiable(flags);

  /// A drawer session from its document; a [FormatException] when it is not
  /// one.
  factory fromJson(Object? json) {
    final drawer = _JsonReader.of(json, 'drawer_session');
    return DrawerSessionDocument(
      id: drawer.string('id'),
      outletId: drawer.string('outlet_id'),
      counterId: drawer.string('counter_id'),
      deviceId: drawer.string('device_id'),
      businessDate: drawer.string('business_date'),
      status: drawer.value('status', DrawerStatus.values),
      openingFloat: drawer.money('opening_float'),
      floatsAdded: drawer.money('floats_added'),
      cashSales: drawer.money('cash_sales'),
      cashRefunds: drawer.money('cash_refunds'),
      pickups: drawer.money('pickups'),
      counted: drawer.moneyOrNull('counted'),
      variance: drawer.moneyOrNull('variance'),
      varianceReason: drawer.stringOrNull('variance_reason'),
      movements: [
        for (final movement in drawer.objects('movements'))
          Movement(
            commandId: movement.string('command_id'),
            kind: movement.value('kind', MovementKind.values),
            amount: movement.money('amount'),
            reason: movement.stringOrNull('reason'),
            staffId: movement.string('staff_id'),
            approvedBy: movement.stringOrNull('approved_by'),
            occurredAt: movement.time('occurred_at'),
          ),
      ],
      flags: _readFlags(drawer),
      openedBy: drawer.string('opened_by'),
      openedAt: drawer.time('opened_at'),
      countedBy: drawer.stringOrNull('counted_by'),
      countedAt: drawer.timeOrNull('counted_at'),
      changedAt: drawer.time('changed_at'),
      revision: drawer.integer('revision'),
    );
  }

  @override
  final String id;
  final String outletId;
  final String counterId;
  final String deviceId;
  final String businessDate;
  final DrawerStatus status;
  final Money openingFloat;
  final Money floatsAdded;

  /// Cash payments filed to it: each one's amount and rounding.
  final Money cashSales;
  final Money cashRefunds;
  final Money pickups;
  final Money? counted;

  /// `counted - expected`, once counted.
  final Money? variance;
  final String? varianceReason;
  final List<Movement> movements;
  @override
  final List<Flag> flags;
  final String openedBy;
  final DateTime openedAt;
  final String? countedBy;
  final DateTime? countedAt;
  @override
  final DateTime changedAt;
  @override
  final int revision;

  @override
  RecordType get recordType => RecordType.drawerSession;

  bool get isOpen => status == DrawerStatus.open;

  /// Float + floats added + cash sales − pickups − cash refunds.
  Money get expected =>
      Money.sum([openingFloat, floatsAdded, cashSales]) - pickups - cashRefunds;

  /// This session with the fields given changed; a counted session's
  /// `counted`, `variance` and `variance_reason` never go back to null, so
  /// null keeps each.
  DrawerSessionDocument copyWith({
    DrawerStatus? status,
    Money? floatsAdded,
    Money? cashSales,
    Money? cashRefunds,
    Money? pickups,
    Money? counted,
    Money? variance,
    String? varianceReason,
    List<Movement>? movements,
    List<Flag>? flags,
    String? countedBy,
    DateTime? countedAt,
    DateTime? changedAt,
    int? revision,
  }) => DrawerSessionDocument(
    id: id,
    outletId: outletId,
    counterId: counterId,
    deviceId: deviceId,
    businessDate: businessDate,
    status: status ?? this.status,
    openingFloat: openingFloat,
    floatsAdded: floatsAdded ?? this.floatsAdded,
    cashSales: cashSales ?? this.cashSales,
    cashRefunds: cashRefunds ?? this.cashRefunds,
    pickups: pickups ?? this.pickups,
    counted: counted ?? this.counted,
    variance: variance ?? this.variance,
    varianceReason: varianceReason ?? this.varianceReason,
    movements: movements ?? this.movements,
    flags: flags ?? this.flags,
    openedBy: openedBy,
    openedAt: openedAt,
    countedBy: countedBy ?? this.countedBy,
    countedAt: countedAt ?? this.countedAt,
    changedAt: changedAt ?? this.changedAt,
    revision: revision ?? this.revision,
  );

  @override
  Map<String, Object?> toJson() => {
    'id': id,
    'outlet_id': outletId,
    'counter_id': counterId,
    'device_id': deviceId,
    'business_date': businessDate,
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
    'movements': [for (final movement in movements) movement.toJson()],
    'flags': _flagsJson(flags),
    'opened_by': openedBy,
    'opened_at': Time.format(openedAt),
    'counted_by': countedBy,
    'counted_at': Time.formatNullable(countedAt),
    'changed_at': Time.format(changedAt),
    'revision': revision,
  };
}

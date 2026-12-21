import 'package:meta/meta.dart';
import 'package:pos_rules/src/json_reader.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/report/day_summary.dart';
import 'package:pos_rules/src/staff/staff.dart';
import 'package:pos_rules/src/sync/envelope.dart';
import 'package:pos_rules/src/sync/time.dart';
import 'package:pos_rules/src/value_enum.dart';

/// A business day's Z-report as the server issued it, never changed after
/// (B7, `resources/contracts/reports/z-report.schema.json`; the backend's
/// `Report\ZReport`): the close issues `-01`; records that reach the day
/// after it go in supplementary ones, `-02` onwards, each naming the first.
///
/// Parsed as [DaySummary] is: [toJson] writes it back as the same JSON.
@immutable
final class ZReport {
  new({
    required this.id,
    required this.number,
    required this.sequence,
    required this.supplementaryOf,
    required this.outletId,
    required this.outletName,
    required this.businessDate,
    required this.issuedAt,
    required this.closedBy,
    required this.approval,
    required this.reason,
    required List<EndOfDayCheck> checks,
    required this.summary,
  }) : checks = List.unmodifiable(checks);

  /// A Z-report from its JSON; a [FormatException] when it is not one.
  factory fromJson(Object? json) {
    final report = JsonReader.of(json, 'z_report');
    final outlet = report.object('outlet');
    final approval = report.objectOrNull('approval');
    return ZReport(
      id: report.string('id'),
      number: report.string('number'),
      sequence: report.integer('sequence'),
      supplementaryOf: report.stringOrNull('supplementary_of'),
      outletId: outlet.string('id'),
      outletName: outlet.string('name'),
      businessDate: report.string('business_date'),
      issuedAt: report.time('issued_at'),
      closedBy: report.stringOrNull('closed_by'),
      approval: approval == null
          ? null
          : CommandApproval(
              approval.string('staff_id'),
              approval.value('permission', Permission.values),
            ),
      reason: report.stringOrNull('reason'),
      checks: [
        for (final check in report.objects('checks')) EndOfDayCheck.read(check),
      ],
      summary: DaySummary.fromJson(report.raw('summary')),
    );
  }

  final String id;

  /// `Z-20261130-01`.
  final String number;
  final int sequence;

  /// The day's first Z-report's number; null on the first.
  final String? supplementaryOf;
  final String outletId;
  final String outletName;
  final String businessDate;
  final DateTime issuedAt;

  /// The staff member signed in who closed the day; null on a
  /// supplementary one.
  final String? closedBy;

  /// The manager who approved the close, when [closedBy] could not close it
  /// alone.
  final CommandApproval? approval;

  /// Why the day closed with blocking checks failing.
  final String? reason;

  /// The end-of-day checks at the close; none on a supplementary one.
  final List<EndOfDayCheck> checks;
  final DaySummary summary;

  /// Who settled the day: the approving manager, else who closed it.
  String? get settledBy => approval?.staffId ?? closedBy;

  Map<String, Object?> toJson() => {
    'id': id,
    'number': number,
    'sequence': sequence,
    'supplementary_of': supplementaryOf,
    'outlet': {'id': outletId, 'name': outletName},
    'business_date': businessDate,
    'issued_at': Time.format(issuedAt),
    'closed_by': closedBy,
    'approval': approval?.toJson(),
    'reason': reason,
    'checks': [for (final check in checks) check.toJson()],
    'summary': summary.toJson(),
  };
}

/// What an end-of-day check is about (B7, the reports README's table).
enum EndOfDayCheckCode implements ValueEnum {
  /// An order of the day is open or held.
  ordersCleared('orders_cleared'),

  /// A kitchen round of the day's orders is not collected (B12a).
  kitchenCleared('kitchen_cleared'),

  /// A drawer session of the day is not counted.
  drawersCounted('drawers_counted'),

  /// A clock entry of the day is not ended.
  staffClockedOut('staff_clocked_out'),

  /// Never fails: how many pickups, and their total.
  cashPickups('cash_pickups'),

  /// Never fails: the card terminal settles its own batch.
  cardSettlement('card_settlement');

  new(this.value);

  @override
  final String value;
}

/// One end-of-day check, as the end of day answers it and a Z-report keeps
/// it: whether it [blocking]ly stops the close, whether it [passed], how
/// many of what fails it ([count], with their [total] where one adds up),
/// what fails it ([items], each as the server wrote it), and a [note].
@immutable
final class EndOfDayCheck {
  new({
    required this.code,
    required this.blocking,
    required this.passed,
    required this.count,
    required this.total,
    required List<Map<String, Object?>> items,
    required this.note,
  }) : items = List.unmodifiable(items);

  /// A check from its JSON (the end of day's or a Z-report's); a
  /// [FormatException] when it is not one.
  factory fromJson(Object? json) =>
      EndOfDayCheck.read(JsonReader.of(json, 'check'));

  /// A check from [check]'s members.
  factory read(JsonReader check) => EndOfDayCheck(
    code: check.string('code'),
    blocking: check.boolean('blocking'),
    passed: check.boolean('passed'),
    count: check.integer('count'),
    total: check.moneyOrNull('total'),
    items: [for (final item in check.list('items')) _item(item)],
    note: check.stringOrNull('note'),
  );

  /// The check's code as the server wrote it; [known] reads it.
  final String code;
  final bool blocking;
  final bool passed;
  final int count;
  final Money? total;
  final List<Map<String, Object?>> items;
  final String? note;

  /// The check this app knows by [code]; null for one it does not.
  EndOfDayCheckCode? get known => EndOfDayCheckCode.values.tryByValue(code);

  Map<String, Object?> toJson() => {
    'code': code,
    'blocking': blocking,
    'passed': passed,
    'count': count,
    'total': total?.sen,
    'items': items,
    'note': note,
  };
}

Map<String, Object?> _item(Object? item) => item is Map<String, Object?>
    ? item
    : throw FormatException("a check's items hold a non-object", item);

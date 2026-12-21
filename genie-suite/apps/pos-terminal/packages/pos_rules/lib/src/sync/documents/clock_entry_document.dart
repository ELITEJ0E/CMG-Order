part of 'documents.dart';

/// A staff member's shift at an outlet, from clock-in to clock-out
/// (`resources/contracts/sync/clock-entry.schema.json`; the backend's
/// `ClockEntry` and `ClockDocument`): named by the ID the device made, filed
/// under the business day it began on, at the counter of the device it was
/// clocked in on (its reducer: `ClockReducer`).
final class ClockEntryDocument extends RecordDocument {
  new({
    required this.id,
    required this.outletId,
    required this.counterId,
    required this.staffId,
    required this.businessDate,
    required this.clockedInAt,
    required this.clockedOutAt,
    required this.clockedOutBy,
    required List<Flag> flags,
    required this.changedAt,
    required this.revision,
  }) : flags = List.unmodifiable(flags);

  /// A clock entry from its document; a [FormatException] when it is not
  /// one.
  factory fromJson(Object? json) {
    final entry = _JsonReader.of(json, 'clock_entry');
    return ClockEntryDocument(
      id: entry.string('id'),
      outletId: entry.string('outlet_id'),
      counterId: entry.string('counter_id'),
      staffId: entry.string('staff_id'),
      businessDate: entry.string('business_date'),
      clockedInAt: entry.time('clocked_in_at'),
      clockedOutAt: entry.timeOrNull('clocked_out_at'),
      clockedOutBy: entry.stringOrNull('clocked_out_by'),
      flags: _readFlags(entry),
      changedAt: entry.time('changed_at'),
      revision: entry.integer('revision'),
    );
  }

  @override
  final String id;
  final String outletId;
  final String counterId;
  final String staffId;
  final String businessDate;
  final DateTime clockedInAt;
  final DateTime? clockedOutAt;
  final String? clockedOutBy;
  @override
  final List<Flag> flags;
  @override
  final DateTime changedAt;
  @override
  final int revision;

  @override
  RecordType get recordType => RecordType.clockEntry;

  bool get isOpen => clockedOutAt == null;

  /// This entry with the fields given changed (a clock-out is final: null
  /// keeps each).
  ClockEntryDocument copyWith({
    DateTime? clockedOutAt,
    String? clockedOutBy,
    List<Flag>? flags,
    DateTime? changedAt,
    int? revision,
  }) => ClockEntryDocument(
    id: id,
    outletId: outletId,
    counterId: counterId,
    staffId: staffId,
    businessDate: businessDate,
    clockedInAt: clockedInAt,
    clockedOutAt: clockedOutAt ?? this.clockedOutAt,
    clockedOutBy: clockedOutBy ?? this.clockedOutBy,
    flags: flags ?? this.flags,
    changedAt: changedAt ?? this.changedAt,
    revision: revision ?? this.revision,
  );

  @override
  Map<String, Object?> toJson() => {
    'id': id,
    'outlet_id': outletId,
    'counter_id': counterId,
    'staff_id': staffId,
    'business_date': businessDate,
    'clocked_in_at': Time.format(clockedInAt),
    'clocked_out_at': Time.formatNullable(clockedOutAt),
    'clocked_out_by': clockedOutBy,
    'flags': _flagsJson(flags),
    'changed_at': Time.format(changedAt),
    'revision': revision,
  };
}

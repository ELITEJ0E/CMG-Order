part of 'documents.dart';

/// An outlet's business day (`resources/contracts/sync/business-day.schema.json`;
/// the backend's `BusinessDay` and `BusinessDayDocument`): the day its tills
/// trade under, keyed by its business date, opened by a device's
/// `BusinessDayOpened` and closed by the server. Its [id] is the UUIDv5 of the
/// date in the outlet's ID ([businessDayId]).
final class BusinessDayDocument extends RecordDocument {
  new({
    required this.id,
    required this.outletId,
    required this.businessDate,
    required this.status,
    required this.openedBy,
    required this.openedAt,
    required this.closedBy,
    required this.closedAt,
    required List<Flag> flags,
    required this.changedAt,
    required this.revision,
  }) : flags = List.unmodifiable(flags);

  /// A business day from its document; a [FormatException] when it is not
  /// one.
  factory fromJson(Object? json) {
    final day = _JsonReader.of(json, 'business_day');
    return BusinessDayDocument(
      id: day.string('id'),
      outletId: day.string('outlet_id'),
      businessDate: day.string('business_date'),
      status: day.value('status', BusinessDayStatus.values),
      openedBy: day.string('opened_by'),
      openedAt: day.time('opened_at'),
      closedBy: day.stringOrNull('closed_by'),
      closedAt: day.timeOrNull('closed_at'),
      flags: _readFlags(day),
      changedAt: day.time('changed_at'),
      revision: day.integer('revision'),
    );
  }

  @override
  final String id;
  final String outletId;

  /// `YYYY-MM-DD`.
  final String businessDate;
  final BusinessDayStatus status;
  final String openedBy;
  final DateTime openedAt;
  final String? closedBy;
  final DateTime? closedAt;
  @override
  final List<Flag> flags;
  @override
  final DateTime changedAt;
  @override
  final int revision;

  @override
  RecordType get recordType => RecordType.businessDay;

  bool get isClosed => status == BusinessDayStatus.closed;

  /// This day with the members given changed.
  BusinessDayDocument copyWith({
    BusinessDayStatus? status,
    Object? closedBy = _keep,
    Object? closedAt = _keep,
    List<Flag>? flags,
    DateTime? changedAt,
    int? revision,
  }) => BusinessDayDocument(
    id: id,
    outletId: outletId,
    businessDate: businessDate,
    status: status ?? this.status,
    openedBy: openedBy,
    openedAt: openedAt,
    closedBy: _kept(closedBy, this.closedBy),
    closedAt: _kept(closedAt, this.closedAt),
    flags: flags ?? this.flags,
    changedAt: changedAt ?? this.changedAt,
    revision: revision ?? this.revision,
  );

  @override
  Map<String, Object?> toJson() => {
    'id': id,
    'outlet_id': outletId,
    'business_date': businessDate,
    'status': status.value,
    'opened_by': openedBy,
    'opened_at': Time.format(openedAt),
    'closed_by': closedBy,
    'closed_at': Time.formatNullable(closedAt),
    'flags': _flagsJson(flags),
    'changed_at': Time.format(changedAt),
    'revision': revision,
  };
}

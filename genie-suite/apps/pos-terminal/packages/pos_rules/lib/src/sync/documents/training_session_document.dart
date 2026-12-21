part of 'documents.dart';

/// A device's training session (B15), from `TrainingStarted` to
/// `TrainingEnded` (`resources/contracts/sync/training-session.schema.json`;
/// the backend's `TrainingSession` and `TrainingDocument`): who started it,
/// on whose approval, at which counter and device, and who ended it. While it
/// is open ([isOpen]) the device is in training mode: its practice orders
/// stay on the tablet (B15r), and it touches no real order, drawer or
/// business day.
final class TrainingSessionDocument extends RecordDocument {
  new({
    required this.id,
    required this.outletId,
    required this.counterId,
    required this.deviceId,
    required this.startedAt,
    required this.startedBy,
    required this.approvedBy,
    required this.endedAt,
    required this.endedBy,
    required List<Flag> flags,
    required this.changedAt,
    required this.revision,
  }) : flags = List.unmodifiable(flags);

  /// A training session from its document; a [FormatException] when it is
  /// not one.
  factory fromJson(Object? json) {
    final session = _JsonReader.of(json, 'training_session');
    return TrainingSessionDocument(
      id: session.string('id'),
      outletId: session.string('outlet_id'),
      counterId: session.string('counter_id'),
      deviceId: session.string('device_id'),
      startedAt: session.time('started_at'),
      startedBy: session.string('started_by'),
      approvedBy: session.stringOrNull('approved_by'),
      endedAt: session.timeOrNull('ended_at'),
      endedBy: session.stringOrNull('ended_by'),
      flags: _readFlags(session),
      changedAt: session.time('changed_at'),
      revision: session.integer('revision'),
    );
  }

  @override
  final String id;
  final String outletId;
  final String counterId;

  /// The device in training: a session is its device's alone.
  final String deviceId;
  final DateTime startedAt;
  final String startedBy;

  /// The manager whose `start_training_mode` approval the start carried;
  /// null for a manager's own start, or none (then flagged
  /// `approval_missing`).
  final String? approvedBy;
  final DateTime? endedAt;
  final String? endedBy;
  @override
  final List<Flag> flags;
  @override
  final DateTime changedAt;
  @override
  final int revision;

  @override
  RecordType get recordType => RecordType.trainingSession;

  bool get isOpen => endedAt == null;

  /// This session with the members given changed.
  TrainingSessionDocument copyWith({
    DateTime? endedAt,
    String? endedBy,
    List<Flag>? flags,
    DateTime? changedAt,
    int? revision,
  }) => TrainingSessionDocument(
    id: id,
    outletId: outletId,
    counterId: counterId,
    deviceId: deviceId,
    startedAt: startedAt,
    startedBy: startedBy,
    approvedBy: approvedBy,
    endedAt: endedAt ?? this.endedAt,
    endedBy: endedBy ?? this.endedBy,
    flags: flags ?? this.flags,
    changedAt: changedAt ?? this.changedAt,
    revision: revision ?? this.revision,
  );

  @override
  Map<String, Object?> toJson() => {
    'id': id,
    'outlet_id': outletId,
    'counter_id': counterId,
    'device_id': deviceId,
    'started_at': Time.format(startedAt),
    'started_by': startedBy,
    'approved_by': approvedBy,
    'ended_at': Time.formatNullable(endedAt),
    'ended_by': endedBy,
    'flags': _flagsJson(flags),
    'changed_at': Time.format(changedAt),
    'revision': revision,
  };
}

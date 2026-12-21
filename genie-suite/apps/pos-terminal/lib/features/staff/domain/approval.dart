import 'package:flutter/foundation.dart';

/// A manager's approval: who approved, and the reason picked, when the
/// approval asked for one. Commands carry both (`approval` in sync).
@immutable
class Approval {
  const new({required this.approverId, this.reasonId});

  final String approverId;
  final String? reasonId;

  @override
  bool operator ==(Object other) =>
      other is Approval &&
      other.approverId == approverId &&
      other.reasonId == reasonId;

  @override
  int get hashCode => Object.hash(approverId, reasonId);

  @override
  String toString() => 'Approval($approverId, $reasonId)';
}

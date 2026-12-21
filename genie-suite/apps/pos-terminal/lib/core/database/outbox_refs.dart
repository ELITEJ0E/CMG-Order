import 'dart:convert';

import 'package:pos_rules/pos_rules.dart';

/// The outbox's `records` column (`Outbox.records`): the records a command
/// changed when it was applied here, as a JSON list of `{"type", "id"}`.
abstract final class OutboxRefs {
  /// [refs] as the column stores them.
  static String encode(Iterable<RecordRef> refs) => jsonEncode([
    for (final ref in refs) {'type': ref.type.value, 'id': ref.id},
  ]);

  /// The refs [stored] names; null for a row written before the column
  /// (or one this app cannot read: its envelope names them then).
  static List<RecordRef>? decode(String? stored) {
    if (stored == null) return null;
    try {
      final list = jsonDecode(stored);
      if (list is! List<Object?>) return null;
      final refs = <RecordRef>[];
      for (final item in list) {
        if (item is! Map<String, Object?>) return null;
        final (type, id) = (item['type'], item['id']);
        if (type is! String || id is! String) return null;
        final recordType = RecordType.values.tryByValue(type);
        if (recordType == null) return null;
        refs.add(RecordRef(recordType, id));
      }
      return refs;
    } on FormatException {
      return null;
    }
  }

  /// The records the stored command changed: the column's, else what its
  /// envelope names (a row from before schema 4). Empty for an envelope
  /// this app cannot read or apply.
  static List<RecordRef> of({
    required String? records,
    required String envelope,
    required String outletId,
  }) {
    if (decode(records) case final refs?) return refs;
    try {
      return recordsOf(
        CommandEnvelope.fromJson(jsonDecode(envelope)),
        outletId: outletId,
        stored: true,
      );
    } on CommandRejected {
      return const [];
    } on UnsupportedCommand {
      return const [];
    } on FormatException {
      return const [];
    }
  }
}

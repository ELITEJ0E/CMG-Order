import 'dart:convert';

import 'package:drift/drift.dart';

/// Schema 6 (T8p): a catalogue item carries `image_url`, its photo (B5p). A
/// catalogue stored before has none, and the strict reader refuses it, so a
/// till updated while offline would have no menu; the step gives each item a
/// null one (no photo: the till shows its icon). The stored `version` stays,
/// so the next pull fetches the catalogue with its photos.
abstract final class CatalogImageUrls {
  /// Gives the items of the stored catalogue their `image_url`.
  static Future<void> addToStoredCatalog(GeneratedDatabase db) async {
    final rows = await db
        .customSelect('SELECT outlet_id, document FROM catalog')
        .get();
    for (final row in rows) {
      final document = row.read<String>('document');
      final added = add(document);
      if (added == document) continue;
      await db.customUpdate(
        'UPDATE catalog SET document = ? WHERE outlet_id = ?',
        variables: [
          Variable.withString(added),
          Variable.withString(row.read<String>('outlet_id')),
        ],
      );
    }
  }

  /// The catalogue [document] (JSON) with `image_url` null after
  /// `description` in each item that has none; as it was when it has nothing
  /// to add or is not a catalogue document this can read.
  static String add(String document) {
    final Object? json;
    try {
      json = jsonDecode(document);
    } on FormatException {
      return document;
    }
    if (json is! Map<String, Object?>) return document;
    final items = json['items'];
    if (items is! List<Object?>) return document;

    bool without(Object? item) =>
        item is Map<String, Object?> && !item.containsKey('image_url');
    if (!items.any(without)) return document;
    return jsonEncode({
      ...json,
      'items': [
        for (final item in items)
          if (without(item)) _withUrl(item! as Map<String, Object?>) else item,
      ],
    });
  }

  /// [item] with a null `image_url` after its `description` (last without
  /// one).
  static Map<String, Object?> _withUrl(Map<String, Object?> item) => {
    for (final MapEntry(:key, :value) in item.entries) ...{
      key: value,
      if (key == 'description') 'image_url': null,
    },
    if (!item.containsKey('description')) 'image_url': null,
  };
}

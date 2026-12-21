import 'dart:convert';

import 'package:drift/drift.dart';

/// Schema 5 (B4b): a payment document carries `provider_name`, the tender
/// option's name as sold. An order document stored before has none, and the
/// strict reader refuses it, so the step gives each payment one: a copy of
/// its `provider` (null with none), as the backend's own migration did
/// (`2026_12_10_000018_create_tender_options`).
abstract final class PaymentNames {
  /// Names the payments of every stored order, both the document the screens
  /// read and the server's.
  static Future<void> addToStoredOrders(GeneratedDatabase db) async {
    final rows = await db
        .customSelect('SELECT id, document, server_document FROM orders')
        .get();
    for (final row in rows) {
      final document = row.read<String>('document');
      final server = row.readNullable<String>('server_document');
      final named = add(document);
      final namedServer = server == null ? null : add(server);
      if (named == document && namedServer == server) continue;
      await db.customUpdate(
        'UPDATE orders SET document = ?, server_document = ? WHERE id = ?',
        variables: [
          Variable.withString(named),
          Variable<String>(namedServer),
          Variable.withString(row.read<String>('id')),
        ],
      );
    }
  }

  /// The order [document] (JSON) with `provider_name` after `provider` in
  /// each payment that has none; as it was when it has nothing to add or is
  /// not an order document this can read.
  static String add(String document) {
    final Object? json;
    try {
      json = jsonDecode(document);
    } on FormatException {
      return document;
    }
    if (json is! Map<String, Object?>) return document;
    final payments = json['payments'];
    if (payments is! List<Object?>) return document;

    bool unnamed(Object? payment) =>
        payment is Map<String, Object?> &&
        !payment.containsKey('provider_name');
    if (!payments.any(unnamed)) return document;
    return jsonEncode({
      ...json,
      'payments': [
        for (final payment in payments)
          if (unnamed(payment))
            _named(payment! as Map<String, Object?>)
          else
            payment,
      ],
    });
  }

  /// [payment] with `provider_name` after its `provider`: a copy of it, or
  /// null with none.
  static Map<String, Object?> _named(Map<String, Object?> payment) => {
    for (final MapEntry(:key, :value) in payment.entries) ...{
      key: value,
      if (key == 'provider') 'provider_name': value,
    },
    if (!payment.containsKey('provider')) 'provider_name': null,
  };
}

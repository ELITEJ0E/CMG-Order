import 'dart:convert';

import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

const _outlet = '0193a000-0000-7000-8000-000000000001';
const _bill = {
  'gross': 0,
  'discount': 0,
  'net': 0,
  'service_charge': 0,
  'tax': 0,
  'total': 0,
};

Map<String, Object?> _round(String id, String status) => {
  'id': id,
  'sent_at': '2026-12-10T06:31:05.000Z',
  'sent_by': '0193a000-0000-7000-8000-000000000101',
  'device_id': '0193a000-0000-7000-8000-000000000021',
  'status': status,
  'status_at': '2026-12-10T06:40:05.000Z',
};

/// A sold order of the day, with the rounds given.
Map<String, Object?> _sold(
  String id,
  String status,
  List<Map<String, Object?>> rounds,
) => {
  'id': id,
  'outlet_id': _outlet,
  'counter_id': '0193a000-0000-7000-8000-000000000011',
  'device_id': '0193a000-0000-7000-8000-000000000021',
  'type': 'takeaway',
  'number': 1,
  'display_number': 'T1-0001',
  'business_date': '2026-12-10',
  'closed_business_date': '2026-12-10',
  'status': status,
  'note': '',
  'lines': <Object?>[],
  'discounts': <Object?>[],
  'payments': <Object?>[],
  'bill': _bill,
  'server_bill': _bill,
  'flags': <Object?>[],
  'cancel_reason': null,
  'void_reason': null,
  'receipt_token': null,
  'receipts': <Object?>[],
  'refunds': <Object?>[],
  'split': null,
  'table_id': null,
  'guests': null,
  'seated_at': null,
  'rounds': rounds,
  'bill_printed_at': null,
  'bill_printed_by': null,
  'merged_into': null,
  'member': null,
  'tax_invoice': null,
  'training_session_id': null,
  'opened_by': '0193a000-0000-7000-8000-000000000101',
  'opened_at': '2026-12-10T06:31:05.000Z',
  'held_at': null,
  'closed_at': '2026-12-10T06:45:05.000Z',
  'closed_by': '0193a000-0000-7000-8000-000000000101',
  'changed_at': '2026-12-10T06:45:05.000Z',
  'revision': 5,
};

String _id(int n) =>
    '0193b000-0000-7000-8000-0000000000${n.toString().padLeft(2, '0')}';

void main() {
  late AppDatabase db;
  late RecordStore store;

  setUp(() {
    db = AppDatabase(NativeDatabase.memory());
    store = RecordStore(db, OutboxStore(db));
  });
  tearDown(() => db.close());

  Future<void> save(Map<String, Object?> order) async {
    final document = RecordDocument.fromJson(RecordType.order, order);
    await store.saveLocal(document);
  }

  Future<bool> has(String id) async =>
      await store.stored(RecordRef(RecordType.order, id)) != null;

  final longAfter = DateTime.utc(2026, 12, 20);

  test('a final order goes after 48 hours', () async {
    await save(_sold(_id(1), 'completed', []));
    await save(_sold(_id(2), 'cancelled', []));

    expect(await store.prune(DateTime.utc(2026, 12, 11)), 0);
    expect(await store.prune(longAfter), 2);
    expect(await has(_id(1)), isFalse);
  });

  test(
    'a sold order stays while one of its rounds is in the kitchen',
    () async {
      for (final (n, status) in [(1, 'new'), (2, 'preparing'), (3, 'ready')]) {
        await save(_sold(_id(n), 'completed', [_round(_id(n + 10), status)]));
      }
      // One collected round does not release an order with another in the
      // kitchen.
      await save(
        _sold(_id(4), 'refunded', [
          _round(_id(14), 'collected'),
          _round(_id(24), 'ready'),
        ]),
      );

      expect(await store.prune(longAfter), 0);
      for (final n in [1, 2, 3, 4]) {
        expect(await has(_id(n)), isTrue);
      }
    },
  );

  test('a sold order goes once its rounds are collected', () async {
    await save(
      _sold(_id(1), 'completed', [
        _round(_id(11), 'collected'),
        _round(_id(12), 'collected'),
      ]),
    );
    await save(_sold(_id(2), 'partially_refunded', [_round(_id(13), 'ready')]));

    expect(await store.prune(longAfter), 1);
    expect(await has(_id(1)), isFalse);
    expect(await has(_id(2)), isTrue);

    // The kitchen collects it: the order's own change date starts the 48
    // hours again.
    await save(
      _sold(_id(2), 'partially_refunded', [_round(_id(13), 'collected')]),
    );
    expect(await store.prune(longAfter), 1);
    expect(await has(_id(2)), isFalse);
  });

  test('a stored order round-trips its rounds and member', () async {
    final order = _sold(_id(1), 'completed', [_round(_id(11), 'preparing')]);
    order['member'] = {
      'member_id': null,
      'captured': true,
      'command_id': _id(30),
      'linked_at': '2026-12-10T06:35:05.000Z',
      'linked_by': '0193a000-0000-7000-8000-000000000101',
    };
    await save(order);

    final stored = await store.stored(RecordRef(RecordType.order, _id(1)));
    expect(jsonDecode(stored!.document), order);
  });
}

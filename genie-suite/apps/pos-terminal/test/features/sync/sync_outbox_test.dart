import 'dart:convert';
import 'dart:io';

import 'package:drift/drift.dart' show Value;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/data/sync_state_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/order_numbers.dart';
import 'package:pos_terminal/features/sync/domain/sync_outbox.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/till.dart';

const _approval = CommandApproval(managerId, Permission.openBusinessDay);

SyncOutbox _outboxOn(AppDatabase db) {
  final outbox = OutboxStore(db);
  return SyncOutbox(
    database: db,
    outbox: outbox,
    records: RecordStore(db, outbox),
    state: SyncStateStore(db),
    nudge: () {},
    now: () => DateTime(2026, 12, 10, 14, 31),
  );
}

void main() {
  test('numbers consecutively from last_issued_sequence + 1, across a '
      'reopened database', () async {
    final dir = await Directory.systemTemp.createTemp('outbox');
    addTearDown(() => dir.delete(recursive: true));
    final file = File('${dir.path}/pos.sqlite');

    var db = AppDatabase(NativeDatabase(file));
    await db
        .into(db.devices)
        .insert(
          testDevice().copyWith(
            id: syncDeviceId,
            outletId: syncOutletId,
            lastSequence: 4,
          ),
        );
    await db.into(db.staffMembers).insert(faizal.copyWith(id: managerId));
    await _outboxOn(db).submit(
      [const BusinessDayOpened(businessDate: '2026-12-10')],
      staffId: managerId,
      approval: _approval,
    );
    await db.close();

    db = AppDatabase(NativeDatabase(file));
    addTearDown(db.close);
    await _outboxOn(db).submit(
      [
        const BusinessDayOpened(businessDate: '2026-12-11'),
        const BusinessDayOpened(businessDate: '2026-12-12'),
      ],
      staffId: managerId,
      approval: _approval,
    );

    final rows = await OutboxStore(db).pending();
    expect(rows.map((r) => r.sequence), [5, 6, 7]);
    expect(rows.map((r) => (jsonDecode(r.envelope) as Map)['sequence']), [
      5,
      6,
      7,
    ]);
    expect((await SyncStateStore(db).read())!.lastIssuedSequence, 7);
  });

  group('on a paired till', () {
    late Till till;

    setUp(() async {
      till = Till();
      await till.pairAndSync();
    });

    test('a two-command submit is all or nothing', () async {
      final orderId = newId();
      await expectLater(
        till.outbox.submit([
          OrderOpened(
            orderId: orderId,
            orderType: OrderType.takeaway,
            number: 1,
            businessDate: '2026-12-10',
          ),
          // Not on the menu.
          till.linesFor(orderId, nasiLemakId).copyWithItem(newId()),
        ], staffId: cashierId),
        throwsA(
          isA<CommandRejected>().having(
            (r) => r.code,
            'code',
            'item_not_found',
          ),
        ),
      );

      expect(await till.order(orderId), isNull);
      expect(await till.outboxRows(), isEmpty);
      expect((await till.state())!.lastIssuedSequence, 0);
    });

    test('a refusal stores nothing', () async {
      await expectLater(
        till.outbox.submit([
          const BusinessDayOpened(businessDate: '2026-12-11'),
        ], staffId: newId()),
        throwsA(
          isA<CommandRejected>().having(
            (r) => r.code,
            'code',
            'staff_not_found',
          ),
        ),
      );
      expect(await till.outboxRows(), isEmpty);
      expect(
        await till.db.select(till.db.storedBusinessDays).get(),
        hasLength(1),
      );
    });

    test("updates the record's document, not the server's", () async {
      final id = await till.openOrder();
      await till.sync();
      final synced = (await till.order(id))!;

      final [held] = await till.outbox.submit([
        OrderHeld(orderId: id),
      ], staffId: cashierId);

      expect((held as OrderDocument).status, OrderStatus.held);
      final row = (await till.order(id))!;
      expect(row.status, 'held');
      expect((jsonDecode(row.document) as Map)['status'], 'held');
      expect(row.serverDocument, synced.serverDocument);
      final [command] = await till.pending();
      expect(command.type, 'OrderHeld');
      expect(command.sequence, 3);
    });

    test('nextOrderNumber counts on from the server and the local '
        'orders', () async {
      expect(await nextOrderNumber(till.db, '2026-12-10'), 1);
      await till.openOrder();
      await till.openOrder();
      expect(await nextOrderNumber(till.db, '2026-12-10'), 3);
      // Another date starts again.
      expect(await nextOrderNumber(till.db, '2026-12-11'), 1);

      await till.db
          .update(till.db.devices)
          .write(const DevicesCompanion(lastOrderNumber: Value(40)));
      expect(await nextOrderNumber(till.db, '2026-12-10'), 41);
    });
  });
}

extension on LinesAdded {
  /// This command with its line's item replaced by [itemId].
  LinesAdded copyWithItem(String itemId) {
    final line = lines.single;
    return LinesAdded(
      orderId: orderId,
      lines: [
        NewLine(
          lineId: line.lineId,
          itemId: itemId,
          itemCode: line.itemCode,
          categoryId: line.categoryId,
          name: line.name,
          itemPrice: line.itemPrice,
          quantity: line.quantity,
          options: line.options,
        ),
      ],
      bill: bill,
    );
  }
}

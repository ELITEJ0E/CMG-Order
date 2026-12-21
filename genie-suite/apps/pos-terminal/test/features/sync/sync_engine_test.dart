@Timeout(Duration(seconds: 10))
library;

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/checkout/domain/receipt_token.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/photos.dart';
import '../../helpers/till.dart';

List<Map<String, Object?>> _lines(Map<String, Object?>? order) => [
  for (final line in order!['lines']! as List<Object?>)
    line! as Map<String, Object?>,
];

void main() {
  test(
    'the first sync reads the snapshot, the catalogue and the staff',
    () async {
      final till = Till();
      await till.pairAndSync();

      expect(till.server.cursors.first, isNull);
      final state = await till.state();
      expect(state!.cursor, 'c${till.server.feed.length}');
      expect(state.pulledAt, till.now);
      expect((await till.catalog())!.version, 'v1');
      expect(till.server.staffFetches, 1);
      final days = await till.db.select(till.db.storedBusinessDays).get();
      expect(days.single.businessDate, '2026-12-10');
      expect(days.single.status, 'open');
    },
  );

  test(
    'orders made offline are sent on reconnect, and match the server',
    () async {
      final till = Till();
      await till.pairAndSync();
      till.goOffline();

      final first = await till.openOrder();
      final second = await till.openOrder(quantity: 2);
      expect(till.server.batches, isEmpty);
      expect(await till.pending(), hasLength(4));

      till.goOnline();
      await till.sync();

      expect(till.server.orders.keys, containsAll([first, second]));
      expect(await till.pending(), isEmpty);
      for (final id in [first, second]) {
        final row = (await till.order(id))!;
        expect(jsonDecode(row.document), till.server.orders[id]);
        expect(row.serverDocument, row.document);
      }
      expect(till.status.backOnline?.orders, 2);
      // The rows the push accepted are gone once the pull after it is done.
      expect(await till.outboxRows(), isEmpty);
    },
  );

  test('a lost answer: no pull until it is answered, then a duplicate that '
      'does not add the lines twice', () async {
    final till = Till();
    await till.pairAndSync();
    final pulls = till.server.cursors.length;

    till.server.loseNextAnswer = true;
    final id = await till.openOrder(quantity: 2);
    await till.sync();

    // The server applied it; the tablet does not know.
    expect(till.server.orders.keys, contains(id));
    expect(await till.pending(), hasLength(2));
    expect(till.server.cursors, hasLength(pulls));
    expect(till.status.failure, 'unreachable');

    await till.sync();

    final second = till.server.batches.last;
    expect(second.map((c) => c['command_id']), [
      for (final row in till.server.batches.first) row['command_id'],
    ]);
    expect(_lines(till.server.orders[id]), hasLength(1));
    expect(_lines(await till.orderDocument(id)).single['quantity'], 2);
    expect(await till.pending(), isEmpty);
    expect(till.server.cursors, hasLength(pulls + 1));
    expect(till.status.failure, isNull);
  });

  test(
    'a failed push (5xx) leaves the commands pending and backs off',
    () async {
      final till = Till();
      await till.pairAndSync();
      final pulls = till.server.cursors.length;
      till.server.failNext = 1;

      await till.openOrder();
      await till.sync();

      expect(await till.pending(), hasLength(2));
      expect(till.server.cursors, hasLength(pulls));
      expect(till.status.failure, 'service_unavailable');
      expect(till.status.retryAt, till.now.add(const Duration(seconds: 2)));
    },
  );

  group('rejected', () {
    test('a rejected OrderOpened removes the order', () async {
      final till = Till();
      await till.pairAndSync();
      // The cashier left the Tenant; the tablet has not heard.
      till.server.staff = [
        for (final member in syncStaffJson())
          if (member['id'] != cashierId) member,
      ];

      final id = await till.openOrder();
      expect(await till.order(id), isNotNull);
      await till.sync();

      expect(till.server.orders, isEmpty);
      expect(await till.order(id), isNull);
      final rows = await till.outboxRows();
      expect(rows.map((r) => r.status), everyElement(OutboxStatus.rejected));
      expect(rows.first.code, 'staff_not_found');
    });

    test('a rejected command is undone on the record', () async {
      final till = Till();
      await till.pairAndSync();
      final id = await till.openOrder();
      await till.sync();

      // Teh Tarik is gone from the server's menu; the tablet's still has it.
      till.server.catalog = {
        ...catalogJson(version: 'v2'),
        'items': [
          for (final item in catalogJson()['items']! as List<Object?>)
            if ((item! as Map)['id'] != tehTarikId) item,
        ],
      };
      await till.outbox.submit([
        till.linesFor(id, tehTarikId),
      ], staffId: cashierId);
      expect(_lines(await till.orderDocument(id)), hasLength(2));

      await till.sync();

      expect(_lines(await till.orderDocument(id)), hasLength(1));
      expect(await till.orderDocument(id), till.server.orders[id]);
      final rejected = (await till.outboxRows()).single;
      expect(rejected.status, OutboxStatus.rejected);
      expect(rejected.code, 'item_not_found');
      // The new catalogue came with the pull.
      expect((await till.catalog())!.version, 'v2');
    });

    // A refold writes the row with its nulls (`RecordStore._write`, T16b):
    // a column a refused command had set goes back to null with the
    // document, not just in it.
    void staffLeaves(Till till) => till.server.staff = [
      for (final member in syncStaffJson())
        if (member['id'] != cashierId) member,
    ];

    test("a refused completion takes the order's closed_at back, in its "
        'column too', () async {
      final till = Till();
      await till.pairAndSync();
      final id = await till.openOrder();
      await till.sync();
      staffLeaves(till);

      final order = (await till.orderDocument(id))!;
      final bill = OrderDocument.fromJson(order).bill;
      await till.outbox.submit([
        Till.payment(id, Tender.cash, bill.total, '2026-12-10'),
        OrderCompleted(
          orderId: id,
          bill: bill,
          receiptToken: newReceiptToken(),
          businessDate: '2026-12-10',
        ),
      ], staffId: cashierId);
      expect((await till.order(id))!.closedAt, isNotNull);

      await till.sync();

      final row = (await till.order(id))!;
      expect(row.status, 'open');
      expect(row.closedAt, isNull);
      expect((await till.orderDocument(id))!['closed_at'], isNull);
      expect(
        (await till.outboxRows()).map((r) => r.code),
        everyElement('staff_not_found'),
      );
    });

    test("a refused clock-out takes the entry's clocked_out_at back, in its "
        'column too', () async {
      final till = Till();
      await till.pairAndSync();
      final entry = newId();
      await till.outbox.submit([
        StaffClockedIn(clockEntryId: entry, businessDate: '2026-12-10'),
      ], staffId: cashierId);
      await till.sync();
      staffLeaves(till);

      await till.outbox.submit([
        StaffClockedOut(clockEntryId: entry),
      ], staffId: cashierId);
      Future<StoredClockEntry> row() async =>
          (await till.db.select(till.db.storedClockEntries).get()).singleWhere(
            (e) => e.id == entry,
          );
      expect((await row()).clockedOutAt, isNotNull);

      await till.sync();

      final stored = await row();
      expect(stored.clockedOutAt, isNull);
      expect(
        (jsonDecode(stored.document) as Map<String, Object?>)['clocked_out_at'],
        isNull,
      );
      expect((await till.outboxRows()).single.code, 'staff_not_found');
    });
  });

  test('a gap renumbers from next_sequence', () async {
    final till = Till();
    await till.pairAndSync();
    await till.syncState.raiseIssued(syncDeviceId, 5);

    final id = await till.openOrder();
    expect((await till.pending()).map((r) => r.sequence), [6, 7]);
    await till.sync();

    expect(till.server.batches.map((b) => b.first['sequence']), [6, 1]);
    expect(till.server.orders.keys, contains(id));
    expect(till.server.lastSequence, 2);
    expect((await till.state())!.lastIssuedSequence, 2);
    expect(await till.pending(), isEmpty);
  });

  group('a conflict', () {
    test('renumbers from GET /device', () async {
      final till = Till();
      await till.pairAndSync();
      till.server.lastSequence = 10;

      final id = await till.openOrder();
      await till.sync();

      expect(till.server.deviceReads, 1);
      expect(till.server.batches.map((b) => b.first['sequence']), [1, 11]);
      expect(till.server.orders.keys, contains(id));
      expect((await till.state())!.lastIssuedSequence, 12);
      expect(till.status.blocked, isFalse);
    });

    test('a second one blocks the outbox, which still pulls', () async {
      final till = Till();
      await till.pairAndSync();
      till.server
        ..lastSequence = 10
        // GET /device answers a count the server does not keep.
        ..deviceLastSequence = 0;
      final pulls = till.server.cursors.length;

      await till.openOrder();
      await till.sync();

      expect(till.server.batches, hasLength(2));
      expect(till.status.blockedCode, 'sequence_conflict');
      expect((await till.state())!.blockedCode, 'sequence_conflict');
      expect(await till.pending(), hasLength(2));
      expect(till.server.cursors, hasLength(pulls + 1));

      // Blocked: the next run sends nothing.
      await till.sync();
      expect(till.server.batches, hasLength(2));
    });
  });

  test('a batch refused 422 blocks the outbox', () async {
    final till = Till();
    await till.pairAndSync();
    till.server.refuseNextBatch = 'invalid_batch';

    await till.openOrder();
    await till.sync();

    expect(till.status.blockedCode, 'invalid_batch');
    expect(await till.pending(), hasLength(2));

    await till.engine.unblock();
    expect(till.status.blocked, isFalse);
    expect(await till.pending(), isEmpty);
  });

  test('an answer missing a command blocks the outbox, rather than sending '
      'it for ever', () async {
    final till = Till();
    await till.pairAndSync();
    till.server.emptyNextAnswer = true;

    await till.openOrder();
    await till.sync();

    expect(till.server.batches, hasLength(1));
    expect(till.status.blockedCode, 'unknown_outcome');
  });

  test('cursor_expired: pushes, then reads a snapshot', () async {
    final till = Till();
    await till.pairAndSync();
    final cursor = (await till.state())!.cursor;
    final pulls = till.server.cursors.length;
    till.server.expireNextCursor = true;

    final id = await till.openOrder();
    await till.sync();

    expect(till.server.cursors.skip(pulls), [cursor, null]);
    expect(till.server.orders.keys, contains(id));
    expect(await till.orderDocument(id), till.server.orders[id]);
    expect((await till.state())!.cursor, 'c${till.server.feed.length}');
  });

  test('a snapshot keeps records with pending commands and drops the '
      'others', () async {
    final till = Till();
    await till.pairAndSync();
    final done = await till.openOrder();
    await till.sync();
    // Completed elsewhere: not in the snapshot.
    till.server.edit(
      RecordType.order,
      done,
      (order) => {...order, 'status': 'completed'},
    );
    // Blocked, so this order stays pending through the run.
    till.server
      ..refuseNextBatch = 'invalid_batch'
      ..refuseNextCursor = true;
    final unsent = await till.openOrder();

    await till.sync();

    expect(till.server.cursors.last, isNull);
    expect(await till.order(done), isNull);
    final kept = (await till.order(unsent))!;
    expect(kept.serverDocument, isNull);
    expect(kept.status, 'open');
  });

  test("another device's change is refolded under a pending command", () async {
    final till = Till();
    await till.pairAndSync();
    final id = await till.openOrder();
    await till.sync();

    till.server.applyFromOtherDevice([till.linesFor(id, nasiLemakId)]);
    till.server.refuseNextBatch = 'invalid_batch';
    await till.outbox.submit([
      till.linesFor(id, tehTarikId),
    ], staffId: cashierId);
    await till.sync();

    // A takeaway order merges like unsent lines: the other device's Nasi
    // Lemak made it 2.
    final row = (await till.order(id))!;
    final server = jsonDecode(row.serverDocument!) as Map<String, Object?>;
    expect(_lines(server).single['quantity'], 2);
    final local = _lines(jsonDecode(row.document) as Map<String, Object?>);
    expect(
      [for (final l in local) (l['name'], l['quantity'])],
      [('Nasi Lemak', 2), ('Teh Tarik', 1)],
    );
  });

  test('150 pending commands go in two batches', () async {
    final till = Till();
    await till.pairAndSync();
    final id = newId();
    await till.outbox.submit([
      OrderOpened(
        orderId: id,
        orderType: OrderType.takeaway,
        number: 1,
        businessDate: '2026-12-10',
      ),
      for (var i = 0; i < 149; i++) till.linesFor(id, tehTarikId),
    ], staffId: cashierId);

    await till.sync();

    expect(till.server.batches.map((b) => b.length), [100, 50]);
    // Like unsent lines merge on a takeaway order.
    expect(_lines(till.server.orders[id]).single['quantity'], 149);
    expect(await till.pending(), isEmpty);
  });

  test(
    'pruning: final orders 48 hours old go, unless a command waits',
    () async {
      final till = Till();
      await till.pairAndSync();
      final old = await till.openOrder();
      final recent = await till.openOrder();
      await till.sync();
      String at(DateTime time) => Time.format(time.toUtc());
      till.server
        ..edit(
          RecordType.order,
          old,
          (o) => {...o, 'status': 'completed', 'changed_at': at(till.now)},
        )
        ..edit(
          RecordType.order,
          recent,
          (o) => {
            ...o,
            'status': 'completed',
            'changed_at': at(till.now.add(const Duration(hours: 47))),
          },
        );
      await till.sync();

      till.now = till.now.add(const Duration(hours: 49));
      await till.sync();

      expect(await till.order(old), isNull);
      expect(await till.order(recent), isNotNull);
    },
  );

  test('a change of a type this app does not know is skipped, and the cursor '
      'moves past it', () async {
    final till = Till();
    await till.pairAndSync();
    till.server.addForeignChange('table_session', 'ts-1');
    final id = await till.openOrder();

    await till.sync();

    expect((await till.state())!.cursor, 'c${till.server.feed.length}');
    expect(await till.orderDocument(id), till.server.orders[id]);
    expect(till.status.failure, isNull);
  });

  group('a revoked token (option B)', () {
    Future<(Till, String)> revoked() async {
      final till = Till();
      await till.pairAndSync();
      final id = await till.openOrder();
      till.server.revoked = true;
      await till.sync();
      // The session forgets the pairing in the background.
      await pumpEventQueue();
      return (till, id);
    }

    test('forgets the pairing but keeps the unsent commands and their '
        'records', () async {
      final (till, id) = await revoked();

      expect(await till.db.select(till.db.devices).get(), isEmpty);
      expect(await till.state(), isNull);
      expect(await till.pending(), hasLength(2));
      expect(await till.order(id), isNotNull);
      expect(
        await till.container.read(deviceRepositoryProvider).unsentCount(),
        (orders: 1, commands: 2),
      );
    });

    test('pairing again at the same outlet sends them, numbered on from the '
        "device's count", () async {
      final (till, id) = await revoked();
      till.server
        ..revoked = false
        ..lastSequence = 7;

      await till.pairAndSync();

      expect(till.server.batches.last.map((c) => c['sequence']), [8, 9]);
      expect(till.server.orders.keys, contains(id));
      expect(await till.orderDocument(id), till.server.orders[id]);
      expect(await till.pending(), isEmpty);
    });

    test('pairing at another outlet discards them', () async {
      final (till, id) = await revoked();
      till.server
        ..revoked = false
        ..pairedOutletId = '0193a5c0-0000-7000-8000-0000000000b9';

      await till.pair();

      expect(await till.pending(), isEmpty);
      expect(await till.order(id), isNull);
      expect((await till.state())!.lastIssuedSequence, 0);
    });
  });

  test('a submit nudges the engine, which sends it at once', () async {
    final till = Till(nudges: true);
    await till.pairAndSync();

    final id = await till.openOrder();
    await till.sync();

    expect(till.server.batches, hasLength(1));
    expect(till.server.orders.keys, contains(id));
  });

  group('item photos (T8p)', () {
    test('each pull nudges the photo store after its catalogue step', () async {
      var fills = 0;
      final till = Till(
        overrides: [
          catalogPhotosProvider.overrideWith(
            () => FixedCatalogPhotos(onFill: () => fills++),
          ),
        ],
      );
      await till.pairAndSync();
      expect(fills, greaterThan(0));
      final before = fills;

      till.server.catalog = catalogJson(version: 'v2');
      await till.sync();

      expect((await till.catalog())!.version, 'v2');
      expect(fills, before + 1);
    });

    test('a fill that throws does not fail the pull', () async {
      final till = Till(
        overrides: [
          catalogPhotosProvider.overrideWith(
            () => FixedCatalogPhotos(fillThrows: true),
          ),
        ],
      );
      await till.pairAndSync();

      expect(till.status.failure, isNull);
      expect(till.status.pulledAt, till.now);
      expect((await till.catalog())!.version, 'v1');
    });
  });
}

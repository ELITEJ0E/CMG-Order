import 'package:drift/drift.dart' show Value;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/till.dart';
import '../../helpers/training.dart';

const _date = '2026-12-10';

/// The practice door (guard 3): the open session's own orders, and nothing
/// else.
void main() {
  late Till till;

  setUp(() async {
    till = Till();
    await till.pairAndSync();
  });

  OrderOpened opened(
    String? session, {
    String? orderId,
    int number = 1,
    String date = _date,
  }) => OrderOpened(
    orderId: orderId ?? newId(),
    orderType: OrderType.takeaway,
    number: number,
    businessDate: date,
    trainingSessionId: session,
  );

  Future<OrderDocument> practise(
    String session, {
    int number = 1,
    String date = _date,
  }) async => (await till.practice.submit(session, [
    opened(session, number: number, date: date),
  ], staffId: cashierId)).single;

  Future<void> nothingStored() async {
    expect(await practiceRows(till.db), isEmpty);
    expect(await outletRows(till.db), isEmpty);
  }

  group('refuses, storing nothing,', () {
    test('a till in no training session', () async {
      final session = newId();
      await expectLater(
        till.practice.submit(session, [opened(session)], staffId: cashierId),
        refused(RejectionCode.trainingMode),
      );
      await nothingStored();
    });

    test('a session that has ended', () async {
      final session = await till.startTraining();
      await till.endTraining(session);
      await expectLater(
        till.practice.submit(session, [opened(session)], staffId: cashierId),
        refused(RejectionCode.trainingMode),
      );
      await nothingStored();
    });

    test("another session than the till's", () async {
      await till.startTraining();
      final other = newId();
      await expectLater(
        till.practice.submit(other, [opened(other)], staffId: cashierId),
        refused(RejectionCode.trainingMode),
      );
      await nothingStored();
    });

    test('an order opened without the session, or naming another', () async {
      final session = await till.startTraining();
      for (final named in [null, newId()]) {
        await expectLater(
          till.practice.submit(session, [opened(named)], staffId: cashierId),
          refused(RejectionCode.trainingMode),
        );
      }
      await nothingStored();
    });

    test('a real order: there is none by its ID', () async {
      final real = await till.openOrder();
      final before = await outletRows(till.db);
      final session = await till.startTraining();
      await expectLater(
        till.practice.submit(session, [
          OrderNoteSet(orderId: real, note: 'Practice'),
        ], staffId: cashierId),
        refused(RejectionCode.orderNotFound),
      );
      expect(await practiceRows(till.db), isEmpty);
      expect(await outletRows(till.db), before);
    });

    test('a batch with one command refused', () async {
      final session = await till.startTraining();
      final id = newId();
      await expectLater(
        till.practice.submit(session, [
          opened(session, orderId: id),
          OrderNoteSet(orderId: id, note: 'Kept out'),
          OrderResumed(orderId: id),
        ], staffId: cashierId),
        throwsA(isA<CommandRejected>()),
      );
      await nothingStored();
    });

    test('a practice order of a session that ended', () async {
      final first = await till.startTraining();
      final order = await practise(first);
      await till.endTraining(first);
      final before = await practiceRows(till.db);
      final second = await till.startTraining();
      await expectLater(
        till.practice.submit(second, [
          OrderNoteSet(orderId: order.id, note: 'Late'),
        ], staffId: cashierId),
        throwsA(isA<CommandRejected>()),
      );
      expect(await practiceRows(till.db), before);
    });
  });

  test(
    "the outlet's door refuses practice, and its store keeps none",
    () async {
      final session = await till.startTraining();
      for (final named in [session, null]) {
        await expectLater(
          till.outbox.submit([opened(named)], staffId: cashierId),
          refused(RejectionCode.trainingMode),
        );
      }
      final order = await practise(session);
      await expectLater(till.records.saveLocal(order), throwsStateError);
      expect(await outletRows(till.db), isEmpty);
      expect(
        [for (final row in await till.outboxRows()) row.type],
        ['TrainingStarted'],
      );
    },
  );

  test('an order is stored with its row, and shown to its session', () async {
    final session = await till.startTraining();
    final order = await practise(session);
    final row = (await practiceRows(till.db)).single;
    expect(
      (row.id, row.trainingSessionId, row.number, row.displayNumber),
      (order.id, session, 1, 'TR-T1-0001'),
    );
    expect((await till.practice.read(order.id))!.toJson(), order.toJson());
    expect((await till.practice.openOrders(session)).single.id, order.id);
    expect(await till.practice.openOrders(newId()), isEmpty);
  });

  test(
    'numbers count from 1 each day, one more than the highest kept',
    () async {
      final session = await till.startTraining();
      expect(await till.practice.nextNumber(_date), 1);
      await practise(session);
      await practise(session, number: 2);
      expect(await till.practice.nextNumber(_date), 3);
      expect(await till.practice.nextNumber('2026-12-11'), 1);

      await till.db.delete(till.db.practiceOrders).go();
      expect(await till.practice.nextNumber(_date), 1);
    },
  );

  test('a practice number takes nothing from the real ones', () async {
    final real = await till.openOrder();
    final session = await till.startTraining();
    await practise(session);
    await practise(session, number: 2);
    await till.endTraining(session);
    final next = await till.openOrder();
    expect((await till.order(real))!.number, 1);
    expect((await till.order(next))!.number, 2);
  });

  test(
    "goes 30 days after it was opened, but not the open session's",
    () async {
      final ended = await till.startTraining();
      await practise(ended);
      await till.endTraining(ended);
      final open = await till.startTraining();
      final kept = await practise(open, number: 2);
      final at = till.now;

      expect(await till.practice.prune(at.add(const Duration(days: 29))), 0);
      expect(await practiceRows(till.db), hasLength(2));
      expect(await till.practice.prune(at.add(const Duration(days: 31))), 1);
      expect((await practiceRows(till.db)).single.id, kept.id);

      await till.endTraining(open);
      expect(await till.practice.prune(at.add(const Duration(days: 31))), 1);
    },
  );

  test('the sync prunes them too', () async {
    final ended = await till.startTraining();
    await practise(ended);
    await till.endTraining(ended);
    await till.db
        .update(till.db.practiceOrders)
        .write(
          PracticeOrdersCompanion(
            openedAt: Value(till.now.subtract(const Duration(days: 31))),
          ),
        );
    await till.sync();
    expect(await practiceRows(till.db), isEmpty);
  });
}

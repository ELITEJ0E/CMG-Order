import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/queue_orders.dart';

const RoundStatus _new = RoundStatus.newRound;
const RoundStatus _preparing = RoundStatus.preparing;
const RoundStatus _ready = RoundStatus.ready;
const RoundStatus _collected = RoundStatus.collected;

/// The kitchen's Queue worked out from the stored orders (slice T15a).
void main() {
  final catalog = hungryHouseCatalog();
  final today = DateTime(2026, 12, 10);

  KitchenQueue queueOf(
    List<OrderDocument> orders, {
    DateTime? from,
    String? trainingSessionId,
  }) => KitchenQueue.of(
    catalog,
    orders,
    from: from ?? today,
    trainingSessionId: trainingSessionId,
  );

  List<String> numbers(List<QueueCard> cards) => [
    for (final card in cards) card.number,
  ];

  QueueCard only(KitchenQueue queue) =>
      [...queue.newCards, ...queue.preparing, ...queue.ready].single;

  group('the wait', () {
    test('counts whole minutes since it was sent, late from 10', () {
      for (final (minutes, late) in [
        (0, false),
        (4, false),
        (5, false),
        (9, false),
        (10, true),
      ]) {
        final card = only(
          queueOf([
            queueOrder(1, rounds: [(_new, minutes)]),
          ]),
        );
        expect((card.minutes(testNow), card.isLate(testNow)), (minutes, late));
        expect(card.minutes(testNow.add(const Duration(seconds: 59))), minutes);
      }
    });

    test("is 0 on a clock behind the till's that sent it", () {
      final card = only(
        queueOf([
          queueOrder(1, rounds: [(_new, 0)]),
        ]),
      );
      expect(card.minutes(testNow.subtract(const Duration(minutes: 3))), 0);
    });

    test('goes on from when it was sent while it is being made', () {
      final json = queueOrderJson(1, rounds: [(_preparing, 2)]);
      final round =
          (json['rounds']! as List<Object?>).single! as Map<String, Object?>;
      round['sent_at'] = Time.format(
        testNow.subtract(const Duration(minutes: 12)),
      );
      final card = only(queueOf([OrderDocument.fromJson(json)]));
      expect(card.minutes(testNow), 12);
    });

    test('starts again at Ready, and is never late there', () {
      final card = only(
        queueOf([
          queueOrder(1, rounds: [(_ready, 14)]),
        ]),
      );
      expect((card.minutes(testNow), card.isLate(testNow)), (14, false));
    });
  });

  group('the columns', () {
    test('each the longest wait first', () {
      final queue = queueOf([
        queueOrder(1, rounds: [(_new, 2)]),
        queueOrder(2, rounds: [(_new, 11)]),
        queueOrder(3, rounds: [(_new, 6)]),
        queueOrder(4, rounds: [(_preparing, 7)]),
        queueOrder(5, rounds: [(_preparing, 8)]),
        queueOrder(6, rounds: [(_ready, 1)]),
        queueOrder(7, rounds: [(_ready, 3)]),
      ]);
      expect(numbers(queue.newCards), ['T1-0002', 'T1-0003', 'T1-0001']);
      expect(numbers(queue.preparing), ['T1-0005', 'T1-0004']);
      expect(numbers(queue.ready), ['T1-0007', 'T1-0006']);
      expect((queue.count, queue.inKitchen), (7, 5));
    });

    test('the filled button is the longest late over New and Preparing', () {
      final orders = [
        queueOrder(1, rounds: [(_new, 11)]),
        queueOrder(2, rounds: [(_preparing, 12)]),
        queueOrder(3, rounds: [(_ready, 40)]),
      ];
      expect(queueOf(orders).mainRoundId(testNow), queueRoundId(2, 1));
      expect(
        queueOf(orders.take(1).toList()).mainRoundId(testNow),
        queueRoundId(1, 1),
      );
      // Nobody is late: no button in those columns is filled.
      expect(
        queueOf([
          queueOrder(4, rounds: [(_new, 9)]),
        ]).mainRoundId(testNow),
        isNull,
      );
    });

    test('a late card with nothing left to make is not the filled one', () {
      final queue = queueOf([
        queueOrder(
          1,
          table: 'T7',
          rounds: [(_new, 20)],
          lines: [queueLine('SID-001', voided: true)],
        ),
        queueOrder(2, rounds: [(_new, 11)]),
      ]);
      expect(queue.mainRoundId(testNow), queueRoundId(2, 1));
    });
  });

  group('which orders', () {
    test('open, held and sold; not cancelled, voided or merged', () {
      bool shows(OrderStatus status) =>
          queueOf([
            queueOrder(1, rounds: [(_new, 1)], status: status),
          ]).count ==
          1;
      expect(
        {for (final status in OrderStatus.values) status: shows(status)},
        {
          OrderStatus.open: true,
          OrderStatus.held: true,
          OrderStatus.completed: true,
          OrderStatus.cancelled: false,
          OrderStatus.voided: false,
          OrderStatus.partiallyRefunded: true,
          OrderStatus.refunded: true,
          OrderStatus.merged: false,
        },
      );
    });

    test('a refunded order is marked; a part-refunded one is not', () {
      QueueCard card(OrderStatus status) => only(
        queueOf([
          queueOrder(1, rounds: [(_new, 1)], status: status),
        ]),
      );
      expect(card(OrderStatus.refunded).refunded, isTrue);
      expect(card(OrderStatus.partiallyRefunded).refunded, isFalse);
    });

    test("a closed day's leftovers leave the board", () {
      final yesterday = queueOrder(
        1,
        rounds: [(_new, 900)],
        businessDate: '2026-12-09',
      );
      // The 9th still open, then closed (the next day from the 10th).
      expect(queueOf([yesterday], from: DateTime(2026, 12, 9)).count, 1);
      expect(queueOf([yesterday]).count, 0);
      // Opened on the 9th, paid on the 10th: today's.
      expect(
        queueOf([
          queueOrder(
            2,
            rounds: [(_new, 5)],
            businessDate: '2026-12-09',
            closedBusinessDate: '2026-12-10',
          ),
        ]).count,
        1,
      );
    });

    test('a table still open from the day before always shows', () {
      final table = queueOrder(
        1,
        table: 'T7',
        rounds: [(_preparing, 900)],
        businessDate: '2026-12-09',
      );
      expect(queueOf([table]).count, 1);
    });

    test("a training session's orders show in it alone", () {
      const session = '0193b000-0000-7000-8000-00000000aa01';
      final orders = [
        queueOrder(1, rounds: [(_new, 1)]),
        queueOrder(2, rounds: [(_new, 1)], trainingSessionId: session),
      ];
      expect(numbers(queueOf(orders).newCards), ['T1-0001']);
      expect(numbers(queueOf(orders, trainingSessionId: session).newCards), [
        'T1-0002',
      ]);
    });
  });

  group('a card', () {
    test("is one round of a table's order, with that round's lines", () {
      final queue = queueOf([
        queueOrder(
          1,
          table: 'T7',
          rounds: [(_collected, 20), (_preparing, 8), (_new, 1)],
          lines: [
            queueLine('SID-001'),
            queueLine('COM-001', round: 2),
            queueLine('DES-002', round: 3),
          ],
        ),
      ]);
      expect(queue.count, 2);
      final card = queue.preparing.single;
      expect((card.isDineIn, card.tableName), (true, 'T7'));
      expect(card.roundNumber, 2);
      expect(
        [for (final line in card.lines) line.name],
        ['Classic Burger Combo'],
      );
      expect(queue.newCards.single.roundNumber, 3);
    });

    test('has no round number when its order has one round', () {
      final card = only(
        queueOf([
          queueOrder(1, table: 'T7', rounds: [(_new, 1)]),
        ]),
      );
      expect(card.roundNumber, isNull);
    });

    test('of a takeaway has no table', () {
      final card = only(
        queueOf([
          queueOrder(1, rounds: [(_new, 1)]),
        ]),
      );
      expect((card.isDineIn, card.tableName), (false, null));
    });

    test('of a table off the floor plan has no table name', () {
      final json = queueOrderJson(1, table: 'T7', rounds: [(_new, 1)]);
      json['table_id'] = '0193b000-0000-7000-8000-00000000dead';
      final card = only(queueOf([OrderDocument.fromJson(json)]));
      expect((card.isDineIn, card.tableName), (true, null));
    });

    test('keeps a voided line; with all voided there is only Clear', () {
      QueueCard card({required bool both}) => only(
        queueOf([
          queueOrder(
            1,
            table: 'T7',
            rounds: [(_new, 1)],
            lines: [
              queueLine('SID-001', voided: true),
              queueLine('COM-001', voided: both),
            ],
          ),
        ]),
      );
      expect(card(both: false).lines, hasLength(2));
      expect(card(both: false).allVoided, isFalse);
      expect(card(both: true).allVoided, isTrue);
    });
  });

  test('the business day as the order records write it', () {
    expect(businessDateOf(today), '2026-12-10');
  });
}

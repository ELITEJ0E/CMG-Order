// Orders, its Queue, drawn at the prototype's 1280×800, to compare with its
// screen `f03`; `t15a_*` are ours. Thu 10 Dec 2026, 2:31 pm.
//
// Remake after an intended change: fvm flutter test --update-goldens
// test/goldens/t15a_golden_test.dart
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';

import '../helpers/goldens.dart';
import '../helpers/queue_orders.dart';

void main() {
  golden('f03 Queue: four orders over the three columns', (tester) async {
    await pumpQueue(tester, f03Orders());
    await matchesApp('f03_queue');
  });

  golden('the Queue with no orders', (tester) async {
    await pumpQueue(tester, const []);
    await matchesApp('t15a_queue_empty');
  });

  golden("a table's second round, a takeaway line, a voided line, a round "
      'all voided, notes and a refunded order', (tester) async {
    await pumpQueue(tester, [
      queueOrderJson(
        421,
        table: 'T7',
        note: 'Birthday, bring the cake last',
        rounds: [(RoundStatus.ready, 3), (RoundStatus.newRound, 2)],
        lines: [
          queueLine('SID-001'),
          queueLine(
            'COM-001',
            round: 2,
            options: ['Onion Rings', 'Coca-Cola'],
            note: 'No pickles',
            takeaway: true,
          ),
          queueLine('DES-002', round: 2, voided: true),
        ],
      ),
      queueOrderJson(
        422,
        table: 'T3',
        rounds: [(RoundStatus.preparing, 14)],
        lines: [queueLine('DRK-002', quantity: 2, voided: true)],
      ),
      queueOrderJson(
        423,
        rounds: [(RoundStatus.preparing, 11)],
        lines: [
          queueLine('COM-004', options: ['Soup of the Day']),
        ],
      ),
      queueOrderJson(
        420,
        rounds: [(RoundStatus.ready, 6)],
        status: OrderStatus.refunded,
      ),
    ]);
    await matchesApp('t15a_queue_rounds');
  });
}

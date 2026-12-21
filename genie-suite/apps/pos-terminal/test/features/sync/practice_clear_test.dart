import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';

import '../../helpers/till.dart';
import '../../helpers/training.dart';

/// Clearing practice orders (slice T16b call 13): counted for the row,
/// refused while a session is open, all gone at once after it.
void main() {
  late Till till;

  setUp(() async {
    till = Till();
    await till.pairAndSync();
  });

  test('the count is every practice order kept, the unfinished too, and '
      'none real', () async {
    await till.payOrder();
    final counts = <int>[];
    till.container.listen(
      practiceCountProvider,
      (_, next) => counts.add(next.value ?? -1),
      fireImmediately: true,
    );
    final session = await till.startTraining();
    await till.practiseSale();
    await till.practiseSale(paid: false);
    await till.endTraining(session);
    await pumpEventQueue();
    expect(await till.practice.count(), 2);
    expect(counts.last, 2);
  });

  test('refused while a session is open; after it, every practice order '
      'goes, and no real one', () async {
    final real = await till.payOrder();
    final session = await till.startTraining();
    await till.practiseSale();
    await expectLater(
      till.practice.clear(),
      throwsA(
        isA<CommandRejected>().having(
          (r) => r.reason,
          'reason',
          RejectionCode.trainingMode,
        ),
      ),
    );
    expect(await till.practice.count(), 1);

    await till.endTraining(session);
    expect(await till.practice.clear(), 1);
    expect(await till.practice.count(), 0);
    expect(await till.practice.history(), isEmpty);
    expect(await till.order(real), isNotNull);
  });
}

import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import 'support/sync_cases.dart';

/// What tables.json, rounds.json, merge.json and split.json do not reach: the
/// records a table or split command names ([recordsOf], two for a merge), and
/// [SyncReducers.apply] refusing a merge and [SyncReducers.applyMerge]
/// applying it.
void main() {
  const outletId = '0193a000-0000-7000-8000-000000000001';
  final merges = readCases('merge');
  final merge = merges.firstWhere(
    (syncCase) => syncCase.name.startsWith('merges two tables'),
  );
  final mergeEnvelope = CommandEnvelope.fromJson(merge.commands.single);
  final mergeCommand = SyncCommand.parse(mergeEnvelope) as OrdersMerged;

  /// The first command of [type] in the case file [file].
  CommandEnvelope first(String file, String type) => CommandEnvelope.fromJson(
    readCases(file)
        .expand((syncCase) => syncCase.commands)
        .firstWhere((command) => command['type'] == type),
  );

  OrderDocument? side(String key) => mergeSide(merge.state, key);

  group('recordsOf', () {
    test('a merge names the target, then the source', () {
      expect(mergeCommand.orderId, isNot(mergeCommand.sourceOrderId));
      expect(recordsOf(mergeEnvelope, outletId: outletId), [
        RecordRef(RecordType.order, mergeCommand.orderId),
        RecordRef(RecordType.order, mergeCommand.sourceOrderId),
      ]);
    });

    for (final (file, type) in [
      ('tables', OrderSeated.typeName),
      ('tables', OrderMoved.typeName),
      ('tables', BillPrinted.typeName),
      ('rounds', LineVoided.typeName),
      ('rounds', LinesTakeawaySet.typeName),
      ('split', SplitSet.typeName),
      ('split', SplitCleared.typeName),
    ]) {
      test('$type names its order', () {
        final envelope = first(file, type);
        final command = SyncCommand.parse(envelope) as OrderCommand;
        expect(command.deferredTo, isNull);
        expect(recordsOf(envelope, outletId: outletId), [
          RecordRef(RecordType.order, command.orderId),
        ]);
      });
    }
  });

  group('SyncReducers', () {
    final context = contextOf(merge.context);

    test('apply refuses a merge: it changes two orders', () {
      expect(
        () => SyncReducers.apply(side('into'), mergeEnvelope, context),
        throwsArgumentError,
      );
    });

    test('applyMerge applies it to both orders', () {
      final (into, from) = SyncReducers.applyMerge(
        side('into'),
        side('from'),
        mergeEnvelope,
        context,
      );
      final expected = merge.expected!;
      expect(into.toJson(), expected['into']);
      expect(from.toJson(), expected['from']);
      expect(from.status, OrderStatus.merged);
      expect(from.mergedInto, into.id);
    });

    test('applyMerge refuses another command', () {
      expect(
        () => SyncReducers.applyMerge(
          side('into'),
          side('from'),
          first('tables', BillPrinted.typeName),
          context,
        ),
        throwsArgumentError,
      );
    });

    test('applyMerge answers a rule broken as a rejection', () {
      final clash = merges.firstWhere(
        (syncCase) => syncCase.error == 'one_bill_discount_per_order',
      );
      expect(
        () => SyncReducers.applyMerge(
          mergeSide(clash.state, 'into'),
          mergeSide(clash.state, 'from'),
          CommandEnvelope.fromJson(clash.commands.single),
          contextOf(clash.context),
        ),
        throwsA(
          isA<CommandRejected>().having(
            (rejected) => rejected.code,
            'code',
            'one_bill_discount_per_order',
          ),
        ),
      );
    });

    test('the order reducer does not apply a merge to one order', () {
      expect(
        () => OrderReducer.apply(
          side('into'),
          mergeEnvelope,
          mergeCommand,
          context,
        ),
        throwsStateError,
      );
    });
  });
}

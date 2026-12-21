import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/move_merge.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';
import '../checkout/support/orders.dart';

/// Move and merge's picking (slice T9 call 15), on Hungry House's floor:
/// T1 (2 seats) seated with 2, T3 (4 seats) seated with 4, T5 billed, O1
/// part-paid; the rest free.
void main() {
  final catalog = hungryHouseCatalog();
  final seated = DateTime.utc(2026, 12, 10, 12);

  OrderDocument at(
    String table, {
    required String id,
    int? guests,
    DateTime? billPrintedAt,
  }) => openTableOrder(
    id: id,
    tableName: table,
    seatedAt: seated,
    lines: [tableLine('$id-l1', 'BUR-001')],
    guests: guests,
    billPrintedAt: billPrintedAt,
  );

  final partPaid = RecordDocument.fromJson(RecordType.order, {
    ...openTableOrderJson(
      id: 'o1',
      tableName: 'O1',
      seatedAt: seated,
      lines: [tableLine('o1-l1', 'BUR-001')],
    ),
    'payments': [paymentJson(id: 'o1-p1', amount: 500)],
  }) as OrderDocument;

  final floor = FloorView.of(catalog, [
    at('T1', id: 't1'),
    at('T3', id: 't3'),
    at('T5', id: 't5', billPrintedAt: seated),
    partPaid,
  ]);
  FloorTableView table(String name) => floor.table(tableIdOf(name))!;
  final t1 = table('T1');
  final t3 = table('T3');
  final t5 = table('T5');

  PickedTable picked(FloorTableView table) =>
      (id: table.id, orderId: table.order?.id);

  group('the first pick', () {
    for (final mode in MoveMergeMode.values) {
      test('$mode: a seated or billed table with no payment', () {
        final start = MoveMerge(mode);
        expect(start.step, MoveMergeStep.pickFirst);
        expect(start.canPick(table('T1'), floor), isTrue);
        expect(start.canPick(table('T5'), floor), isTrue);
        expect(start.canPick(table('O1'), floor), isFalse);
        expect(start.canPick(table('T2'), floor), isFalse);
      });
    }
  });

  group('move', () {
    test("the second is a free table with seats for the first's guests", () {
      final picking = const MoveMerge(MoveMergeMode.move).pick(t3);
      expect(picking.step, MoveMergeStep.pickSecond);

      expect(picking.canPick(table('T4'), floor), isTrue);
      expect(picking.canPick(table('P1'), floor), isTrue);
      expect(picking.canPick(table('T2'), floor), isFalse);
      expect(picking.canPick(table('T1'), floor), isFalse);
      expect(picking.canPick(table('T5'), floor), isFalse);
      expect(picking.canPick(table('T3'), floor), isTrue);
    });

    test('a party of two fits a two-seat table', () {
      final picking = MoveMerge.picked(MoveMergeMode.move, t1);
      expect(picking.canPick(table('T2'), floor), isTrue);
    });
  });

  group('merge', () {
    test('the second is another seated or billed table with no payment', () {
      final picking = MoveMerge.picked(MoveMergeMode.merge, t3);

      expect(picking.canPick(table('T1'), floor), isTrue);
      expect(picking.canPick(table('T5'), floor), isTrue);
      expect(picking.canPick(table('O1'), floor), isFalse);
      expect(picking.canPick(table('T4'), floor), isFalse);
    });
  });

  group('picking', () {
    test('picks the first, then the second, ready to confirm', () {
      final ready = const MoveMerge(MoveMergeMode.merge).pick(t3).pick(t1);
      expect(
        ready,
        MoveMerge(MoveMergeMode.merge, from: picked(t3), to: picked(t1)),
      );
      expect(ready.ready, isTrue);
      expect(ready.step, MoveMergeStep.ready);
    });

    test('another second replaces the one picked before', () {
      final ready = MoveMerge.picked(MoveMergeMode.merge, t3).pick(t1).pick(t5);
      expect(ready.to, picked(t5));
    });

    test('the second tapped again is taken back; the first takes both', () {
      final ready = MoveMerge(
        MoveMergeMode.merge,
        from: picked(t3),
        to: picked(t1),
      );
      expect(ready.pick(t1), MoveMerge.picked(MoveMergeMode.merge, t3));
      expect(ready.pick(t3), const MoveMerge(MoveMergeMode.merge));
      expect(ready.unpickSecond(), MoveMerge.picked(MoveMergeMode.merge, t3));
      expect(ready.unpickFirst(), const MoveMerge(MoveMergeMode.merge));
    });
  });

  group('stillValid', () {
    test('holds while both tables can still be picked', () {
      expect(
        MoveMerge(
          MoveMergeMode.merge,
          from: picked(t3),
          to: picked(t1),
        ).stillValid(floor),
        isTrue,
      );
      expect(const MoveMerge(MoveMergeMode.move).stillValid(floor), isTrue);
    });

    test('fails when the first was freed meanwhile', () {
      final freed = FloorView.of(catalog, [at('T1', id: 't1')]);
      expect(
        MoveMerge(
          MoveMergeMode.merge,
          from: picked(t3),
          to: picked(t1),
        ).stillValid(freed),
        isFalse,
      );
    });

    test('fails when the free table picked to move to was seated', () {
      final move = MoveMerge(
        MoveMergeMode.move,
        from: picked(t3),
        to: picked(table('T4')),
      );
      expect(move.stillValid(floor), isTrue);
      final taken = FloorView.of(catalog, [
        at('T3', id: 't3'),
        at('T4', id: 't4'),
      ]);
      expect(move.stillValid(taken), isFalse);
    });

    test('fails when a picked table has another order now', () {
      final merge = MoveMerge(
        MoveMergeMode.merge,
        from: picked(t3),
        to: picked(t1),
      );
      // Paid and seated again on another till.
      for (final other in ['T1', 'T3']) {
        final again = FloorView.of(catalog, [
          for (final name in ['T1', 'T3'])
            at(name, id: name == other ? 'new' : name.toLowerCase()),
        ]);
        expect(merge.stillValid(again), isFalse, reason: other);
      }
      final move = MoveMerge.picked(MoveMergeMode.move, t3);
      expect(
        move.stillValid(FloorView.of(catalog, [at('T3', id: 'new')])),
        isFalse,
      );
    });

    test('fails when a table left the floor', () {
      expect(
        MoveMerge(
          MoveMergeMode.merge,
          from: picked(t3),
          to: (id: 'gone', orderId: 't1'),
        ).stillValid(floor),
        isFalse,
      );
    });
  });
}

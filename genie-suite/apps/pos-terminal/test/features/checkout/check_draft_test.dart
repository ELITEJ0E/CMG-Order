import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/check_draft.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';

import '../../helpers/catalog_fixtures.dart';
import 'support/orders.dart';

const _combo = '0193a000-0000-7000-8000-000000000201';

String _id(int line) => '0193b000-0000-7000-8000-00000000b00$line';

UnitId _unit(int line, [int unit = 0]) => (lineId: _id(line), unit: unit);

/// The checks of a split by item (slice T10b): units on checks, and the
/// weights, figures and parts they come to at Hungry House's charges.
void main() {
  final catalog = hungryHouseCatalog();
  final charges = catalog.charges;

  /// A dine-in order of lines 1, 2, … at [prices], of [quantities] (1 each
  /// unless given), billed.
  OrderDocument order(
    List<int> prices, {
    Map<int, int> quantities = const {},
    Set<int> voided = const {},
  }) {
    final bare = orderOf(
      type: 'dine_in',
      lines: [
        for (final (index, price) in prices.indexed)
          lineJson(
            id: _id(index + 1),
            categoryId: _combo,
            price: price,
            quantity: quantities[index + 1] ?? 1,
            status: voided.contains(index + 1) ? 'voided' : 'unsent',
          ),
      ],
    );
    return bare.copyWith(
      bill: billAfter(catalog, bare.type, bare.lines, const []),
    );
  }

  List<SplitPart> partsOf(CheckDraft draft, OrderDocument order) {
    var next = 1;
    return draft.toParts(order, charges, () => partIdOf(next++));
  }

  /// Each part's weights by line number.
  List<Map<int, int>> weightsOf(List<SplitPart> parts) => [
    for (final part in parts)
      {
        for (final line in part.lines)
          int.parse(line.lineId.substring(line.lineId.length - 1)): line.weight,
      },
  ];

  OrderDocument splitInto(OrderDocument order, List<SplitPart> parts) =>
      order.copyWith(
        split: OrderSplit(
          id: '0193b000-0000-7000-8000-00000000c000',
          mode: SplitMode.item,
          parts: parts,
          setAt: DateTime.utc(2026, 12, 10, 6, 32),
          setBy: cashierId,
        ),
      );

  group('weights', () {
    final one = order([1000, 2000]);
    final two = order([1000, 2000], quantities: {2: 2});
    final cases = <String, (OrderDocument, CheckDraft, List<Map<int, int>>)>{
      'a whole line is 1': (
        one,
        const CheckDraft().assign([_unit(1)], 0).assign([_unit(2)], 1),
        [
          {1: 1},
          {2: 1},
        ],
      ),
      'both units of a line on one check are 1': (
        two,
        const CheckDraft().assign([_unit(1)], 0).assign([
          _unit(2),
          _unit(2, 1),
        ], 1),
        [
          {1: 1},
          {2: 1},
        ],
      ),
      'a 2× line on two checks is 1 and 1': (
        two,
        const CheckDraft().assign([_unit(1), _unit(2)], 0).assign([
          _unit(2, 1),
        ], 1),
        [
          {1: 1, 2: 1},
          {2: 1},
        ],
      ),
      'unit 1 on A and unit 2 shared by A and B is A 3, B 1': (
        two,
        const CheckDraft()
            .assign([_unit(1), _unit(2)], 0)
            .share([_unit(2, 1)], {0, 1}),
        [
          {1: 1, 2: 3},
          {2: 1},
        ],
      ),
      'one unit by three': (
        one,
        const CheckDraft().add().share([_unit(1)], {0, 1, 2}).assign([
          _unit(2),
        ], 2),
        [
          {1: 1},
          {1: 1},
          {1: 1, 2: 1},
        ],
      ),
    };

    for (final MapEntry(key: name, value: (order, draft, weights))
        in cases.entries) {
      test('$name, and the stored split gives them back', () {
        expect(draft.whyNot(order, charges), isNull);
        final parts = partsOf(draft, order);
        expect(weightsOf(parts), weights);
        expect(Money.sum(parts.map((part) => part.amount)), order.bill.total);

        final again = CheckDraft.fromSplit(splitInto(order, parts));
        expect(again.count, draft.count);
        expect(again.free(order), isEmpty);
        expect(weightsOf(partsOf(again, order)), weights);
      });
    }

    test('a line whose shares a set-up cannot give back is free again', () {
      // Unit 1 by three and unit 2 by two: 5 : 5 : 2.
      final draft = const CheckDraft()
          .add()
          .share([_unit(2)], {0, 1, 2})
          .share([_unit(2, 1)], {0, 1})
          .assign([_unit(1)], 2);
      final parts = partsOf(draft, two);
      expect(weightsOf(parts), [
        {2: 5},
        {2: 5},
        {1: 1, 2: 2},
      ]);
      final again = CheckDraft.fromSplit(splitInto(two, parts));
      expect(again.count, 3);
      expect(again.free(two), [_unit(2), _unit(2, 1)]);
      expect(again.on[_unit(1)], {2});
    });

    test('an order with no split has 2 empty checks', () {
      final draft = CheckDraft.fromSplit(one);
      expect(draft.count, 2);
      expect(draft.on, isEmpty);
    });
  });

  group('moving items', () {
    final three = order([1000, 2000, 500], quantities: {2: 2});

    test('free lists the units on no check, voided lines out', () {
      final voided = order([1000, 2000, 500], quantities: {2: 2}, voided: {1});
      expect(const CheckDraft().free(voided), [
        _unit(2),
        _unit(2, 1),
        _unit(3),
      ]);
      final draft = const CheckDraft().assign([_unit(2, 1)], 0);
      expect(draft.free(voided), [_unit(2), _unit(3)]);
    });

    test('assigning a unit takes it off the checks it was on', () {
      final draft = const CheckDraft().share([_unit(1)], {0, 1}).assign([
        _unit(1),
      ], 1);
      expect(draft.on[_unit(1)], {1});
    });

    test('taking off one of two sharers leaves it whole on the other', () {
      final draft = const CheckDraft()
          .share([_unit(1)], {0, 1})
          .takeOff(_unit(1), 0);
      expect(draft.on[_unit(1)], {1});
      final [first, second] = draft.preview(three, charges);
      expect(first.rows, isEmpty);
      expect(second.rows.single.sharers, 1);
      expect(second.rows.single.gross, const Money.sen(1000));
    });

    test('taking off the last check frees it', () {
      final draft = const CheckDraft()
          .assign([_unit(1)], 0)
          .takeOff(_unit(1), 0);
      expect(draft.free(three), contains(_unit(1)));
      expect(draft.filled, isEmpty);
    });

    test('add stops at 6 checks', () {
      var draft = const CheckDraft();
      for (var i = 0; i < 8; i++) {
        draft = draft.add();
      }
      expect(draft.count, 6);
    });

    test(
      'remove drops an empty check past the second and moves the rest up',
      () {
        final draft = const CheckDraft()
            .add()
            .add()
            .assign([_unit(1)], 0)
            .share([_unit(2)], {1, 3})
            .assign([_unit(3)], 3);
        final removed = draft.remove(2);
        expect(removed.count, 3);
        expect(removed.on[_unit(1)], {0});
        expect(removed.on[_unit(2)], {1, 2});
        expect(removed.on[_unit(3)], {2});
        expect(removed.filled, [0, 1, 2]);

        // Not one that holds something, nor one of the first two.
        expect(draft.remove(3).count, 4);
        expect(const CheckDraft().remove(1).count, 2);
      },
    );

    test('whyNot: items free first, then a single check', () {
      expect(const CheckDraft().whyNot(three, charges), const UnitsFree(4));
      final all = const CheckDraft().assign(const CheckDraft().free(three), 0);
      expect(
        all.takeOff(_unit(2, 1), 0).whyNot(three, charges),
        const UnitsFree(1),
      );
      expect(all.whyNot(three, charges), isA<OneCheck>());
      expect(all.assign([_unit(3)], 1).whyNot(three, charges), isNull);
    });

    test('whyNot: a check of free items has nothing to pay', () {
      final bill = order([1000, 0, 0], quantities: {2: 2});
      final free = const CheckDraft().assign([_unit(1)], 0).assign([
        _unit(2),
        _unit(2, 1),
        _unit(3),
      ], 1);
      expect(free.whyNot(bill, charges), const NothingToPay(1));
      // A share of something is enough.
      final shared = free.share([_unit(1)], {0, 1});
      expect(shared.whyNot(bill, charges), isNull);
      // Items left over, or a single check, are said first.
      expect(
        free.takeOff(_unit(3), 1).whyNot(bill, charges),
        const UnitsFree(1),
      );
      final one = const CheckDraft().assign(const CheckDraft().free(bill), 0);
      expect(one.whyNot(bill, charges), isA<OneCheck>());
    });

    group("whyNot: what SplitSet's schema can't take", () {
      /// [order] sent split as [draft] has it, read as the server reads it.
      SplitSet send(CheckDraft draft, OrderDocument order) =>
          SplitSet.fromPayload(
            SplitSet(
              orderId: order.id,
              splitId: newId(),
              mode: SplitMode.item,
              parts: draft.toParts(order, charges, newId),
            ).toPayload(),
          );

      test('a check takes 100 lines, not 101', () {
        String id(int line) =>
            '0193b000-0000-7000-8000-${'$line'.padLeft(12, '0')}';
        final bare = orderOf(
          type: 'dine_in',
          lines: [
            for (var line = 1; line <= 102; line++)
              lineJson(id: id(line), categoryId: _combo, price: 1000),
          ],
        );
        final bill = bare.copyWith(
          bill: billAfter(catalog, bare.type, bare.lines, const []),
        );
        final units = const CheckDraft().free(bill);
        final full = const CheckDraft()
            .assign(units.take(1), 0)
            .assign(units.skip(1), 1);
        expect(full.whyNot(bill, charges), const TooManyLines(1));
        expect(() => send(full, bill), throwsA(isA<CommandRejected>()));

        // A shared line is a line of both its checks.
        final shared = full.share([units[1]], {0, 1});
        expect(shared.whyNot(bill, charges), const TooManyLines(1));

        final within = full.assign([units[1]], 0);
        expect(within.whyNot(bill, charges), isNull);
        expect(send(within, bill).parts.last.lines, hasLength(100));
      });

      test('a line takes weights up to 9999', () {
        final bill = order([100], quantities: {1: 999});
        final all = const CheckDraft(count: 6)
            .assign(const CheckDraft().free(bill), 0);
        // Thirds, quarters and fifths of three units: sixtieths of each.
        final fine = all
            .share([_unit(1)], {0, 1, 2})
            .share([_unit(1, 1)], {0, 1, 2, 3})
            .share([_unit(1, 2)], {0, 1, 2, 3, 4});
        final name = bill.lines.single.name;
        expect(fine.whyNot(bill, charges), TooFinelyShared(name));
        expect(() => send(fine, bill), throwsA(isA<CommandRejected>()));

        final within = fine.share([_unit(1, 2)], {0, 1});
        expect(within.whyNot(bill, charges), TooFinelyShared(name));
        final halves = within.share([_unit(1), _unit(1, 1)], {0, 1});
        expect(halves.whyNot(bill, charges), isNull);
        expect(send(halves, bill).parts, hasLength(2));
      });
    });

    test('prune drops the units no longer on the order', () {
      final draft = const CheckDraft()
          .assign([_unit(1), _unit(2), _unit(2, 1)], 0)
          .assign([_unit(3)], 1);
      final pruned = draft.prune(order([1000, 2000, 500], voided: {3}));
      expect(pruned.on.keys, [_unit(1), _unit(2)]);
      expect(pruned.filled, [0]);
    });

    test('an empty check between two is not sent', () {
      final draft = const CheckDraft()
          .add()
          .assign([_unit(1), _unit(2), _unit(2, 1)], 0)
          .assign([_unit(3)], 2);
      expect(draft.filled, [0, 2]);
      expect(weightsOf(partsOf(draft, three)), [
        {1: 1, 2: 1},
        {3: 1},
      ]);
    });
  });

  group("the prototype's T3, RM 191.34", () {
    // 2 Spicy Chicken Combo, Classic Burger Combo, Creamy Carbonara, Cheesy
    // Potato Wedges, and what the prototype added: 31.60 and 19.70.
    final t3 = order([2580, 2470, 2470, 1180, 3160, 1970], quantities: {1: 2});

    test('one Spicy Chicken Combo on check 1 reads RM 30.08 (e27)', () {
      expect(t3.bill.total, const Money.sen(19134));
      final draft = const CheckDraft().assign([_unit(1)], 0);
      final [first, second] = draft.preview(t3, charges);
      expect(first.amount, const Money.sen(3008));
      expect(first.units, 1);
      expect(second.amount, Money.zero);
      expect(second.units, 0);
    });

    test('units in turn on two checks: RM 95.61 and RM 95.73 (e29), the same '
        'before Continue and after', () {
      var draft = const CheckDraft();
      for (final (index, unit) in draft.free(t3).indexed) {
        draft = draft.assign([unit], index % 2);
      }
      const amounts = [Money.sen(9561), Money.sen(9573)];
      expect([
        for (final check in draft.preview(t3, charges)) check.amount,
      ], amounts);
      final parts = partsOf(draft, t3);
      expect([for (final part in parts) part.amount], amounts);
      final bill = parts.first.bill!;
      expect(bill.gross, const Money.sen(8200));
      expect(bill.serviceCharge, const Money.sen(820));
      expect(bill.tax, const Money.sen(541));
      expect(bill.total, const Money.sen(9561));
    });

    test('one check holding everything pays the whole bill', () {
      final draft = const CheckDraft().assign(const CheckDraft().free(t3), 1);
      final [first, second] = draft.preview(t3, charges);
      expect(first.amount, Money.zero);
      expect(second.amount, const Money.sen(19134));
      expect(second.units, 7);
    });
  });

  test('the largest share holds the sen left of each item', () {
    Money share(List<int> units, int sharers) =>
        CheckDraft.largestShare(units.map(Money.sen), sharers);
    expect(share([2580], 2), const Money.sen(1290));
    expect(share([2470], 3), const Money.sen(824));
    expect(share([2470, 1001], 2), const Money.sen(1235 + 501));
    expect(share(const [], 2), Money.zero);
  });

  test("a third's sen left goes on the last sharer's row", () {
    final ten = order([1000]);
    final draft = const CheckDraft().add().share([_unit(1)], {0, 1, 2});
    expect(
      [
        for (final check in draft.preview(ten, charges))
          check.rows.single.gross.sen,
      ],
      [333, 333, 334],
    );
  });
}

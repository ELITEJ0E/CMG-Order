import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';

void main() {
  final catalog = hungryHouseCatalog();

  ItemOptionsDraft draftOf(String code) =>
      ItemOptionsDraft.forNew(catalog, itemByCode(catalog, code));

  String groupId(String code) => groupByCode(catalog, code).id;

  String optionId(String group, String name) =>
      groupByCode(catalog, group).options.firstWhere((o) => o.name == name).id;

  List<String> pickedNames(ItemOptionsDraft draft) => [
    for (final option in draft.soldOptions())
      if (option.quantity > 1)
        '${option.quantity}× ${option.name}'
      else
        option.name,
  ];

  group('groups', () {
    test("required first, then by slot, then in the item's order", () {
      expect(
        [for (final g in draftOf('COM-002').groups) g.resource.code],
        [
          'MOD-018', // required, slot 1
          'MOD-003', // required, slot 2
          'MOD-004', // required, slot 3
          'MOD-008', // optional, slot 1
          'MOD-001', // optional, slot 4, before MOD-015 in the item
          'MOD-015',
        ],
      );
      expect(
        [for (final g in draftOf('PIT-001').groups) g.resource.code],
        ['MOD-009', 'MOD-010', 'MOD-015'],
      );
    });

    test('a takeaway-only group never shows at a table (slice T9d call 3)', () {
      final item = itemByCode(catalog, 'BUR-001');
      final packaging = groupId('MOD-015');
      final draft = ItemOptionsDraft.forNew(catalog, item, atTable: true);
      expect([for (final g in draft.groups) g.id], isNot(contains(packaging)));
      expect(draft.pickedIn(packaging), 0);
      expect([
        for (final g in draft.withTakeaway(takeaway: true).groups) g.id,
      ], isNot(contains(packaging)));
    });

    test('a new line is dine-in until its serving option says otherwise', () {
      final draft = ItemOptionsDraft.forNew(
        catalog,
        itemByCode(catalog, 'BUR-001'),
        atTable: true,
      );
      expect(draft.takeaway, isFalse);
      expect(draft.withTakeaway(takeaway: true).takeaway, isTrue);
      // Other changes keep it.
      expect(
        draft.withTakeaway(takeaway: true).withQuantity(3).takeaway,
        isTrue,
      );
    });

    test('a takeaway-only group shows on takeaway', () {
      final packaging = groupByCode(catalog, 'MOD-015');
      expect(packaging.takeawayOnly, isTrue);
      expect(
        draftOf('BUR-001').groups.map((g) => g.id),
        contains(packaging.id),
      );
    });
  });

  group('defaults', () {
    test("a new line picks each link's defaults", () {
      expect(pickedNames(draftOf('COM-002')), [
        'Mild',
        'Regular Fries',
        'Iced Lemon Tea',
      ]);
      expect(pickedNames(draftOf('DRK-002')), [
        'Regular',
        'Regular Sugar',
        'Include Straw',
      ]);
    });

    test('with their quantities', () {
      final feast = draftOf('COM-005');
      expect(pickedNames(feast), ['2× Coca-Cola', '2× Iced Lemon Tea']);
      expect(feast.canCommit, isTrue);
      expect(feast.quantity, 1);
      expect(feast.note, '');
      expect(feast.isEdit, isFalse);
    });
  });

  group('single choice', () {
    test("a tap replaces the group's pick", () {
      final side = groupId('MOD-003');
      final draft = draftOf('COM-002')
          .tap(side, optionId('MOD-003', 'Upgrade to Large Fries'));
      expect(draft.pickedIn(side), 1);
      expect(pickedNames(draft), [
        'Mild',
        'Upgrade to Large Fries',
        'Iced Lemon Tea',
      ]);
    });

    test('tapping the pick again clears it only when the group is '
        'optional', () {
      final side = groupId('MOD-003');
      final regular = optionId('MOD-003', 'Regular Fries');
      final required = draftOf('COM-002').tap(side, regular);
      expect(required.count(side, regular), 1);

      final packaging = groupId('MOD-015');
      final cutlery = optionId('MOD-015', 'No Cutlery');
      final picked = draftOf('BUR-001').tap(packaging, cutlery);
      expect(picked.count(packaging, cutlery), 1);
      expect(picked.tap(packaging, cutlery).count(packaging, cutlery), 0);
    });
  });

  group('more than one', () {
    test('a takes_quantity option steps up to what the group has left', () {
      final sauces = groupId('MOD-008');
      final truffle = optionId('MOD-008', 'Truffle Mayo');
      final bbq = optionId('MOD-008', 'BBQ Sauce');
      var draft = draftOf('BUR-001').tap(sauces, truffle);
      expect(draft.count(sauces, truffle), 1);
      // A tap on a picked stepper tile changes nothing: its stepper does.
      expect(draft.tap(sauces, truffle).count(sauces, truffle), 1);
      draft = draft.step(sauces, truffle, 1).step(sauces, bbq, 1);
      expect(draft.pickedIn(sauces), 3);
      expect(draft.canAdd(sauces, truffle), isFalse);
      expect(draft.step(sauces, truffle, 1).count(sauces, truffle), 2);
      expect(
        draft.tap(sauces, optionId('MOD-008', 'Spicy Mayo')).pickedIn(sauces),
        3,
      );
      draft = draft.step(sauces, truffle, -1).step(sauces, truffle, -1);
      expect(draft.count(sauces, truffle), 0);
      expect(draft.step(sauces, truffle, -1).count(sauces, truffle), 0);
    });

    test('an option without takes_quantity is a toggle, capped at max', () {
      // A two-pick group of options without quantities, in a test copy.
      final copy = hungryHouseCatalog(
        change: (json) {
          for (final group
              in (json['modifier_groups']! as List)
                  .cast<Map<String, Object?>>()) {
            if (group['code'] != 'MOD-001') continue;
            for (final option
                in (group['options']! as List).cast<Map<String, Object?>>()) {
              option['takes_quantity'] = false;
            }
          }
        },
      );
      final cheese = groupByCode(copy, 'MOD-001');
      final [slice, double, vegan] = [for (final o in cheese.options) o.id];
      var draft = ItemOptionsDraft.forNew(copy, itemByCode(copy, 'BUR-001'));
      draft = draft.tap(cheese.id, slice).tap(cheese.id, double);
      expect(draft.pickedIn(cheese.id), 2);
      expect(draft.canAdd(cheese.id, vegan), isFalse);
      expect(draft.tap(cheese.id, vegan).count(cheese.id, vegan), 0);
      expect(draft.tap(cheese.id, slice).count(cheese.id, slice), 0);
    });

    test('MOD-021: four drinks, short until four are picked', () {
      final drinks = groupId('MOD-021');
      final cola = optionId('MOD-021', 'Coca-Cola');
      final sprite = optionId('MOD-021', 'Sprite');
      var draft = draftOf('COM-005')
          .step(drinks, cola, -1)
          .step(drinks, cola, -1);
      expect(draft.pickedIn(drinks), 2);
      expect(draft.canCommit, isFalse);
      final progress = draft.short.single;
      expect(progress.shortBy, 2);
      expect(progress.complete, isFalse);
      expect(
        chooseMoreEnglish(
          progress.group.resource.name,
          minimum: progress.minimum,
          picked: progress.picked,
        ),
        'Choose 2 more drinks',
      );
      draft = draft.step(drinks, sprite, 1).step(drinks, sprite, 1);
      expect(draft.canCommit, isTrue);
      expect(draft.progress(draft.groups.first).complete, isTrue);
      expect(draft.canAdd(drinks, cola), isFalse);
    });
  });

  group('warnings', () {
    test("follow the prototype's why50", () {
      expect(
        chooseMoreEnglish('Doneness', minimum: 1, picked: 0),
        'Choose 1 doneness',
      );
      expect(
        chooseMoreEnglish('Spice Level', minimum: 1, picked: 0),
        'Choose 1 spice level',
      );
      expect(
        chooseMoreEnglish('4 drinks included', minimum: 4, picked: 3),
        'Choose 1 more drink',
      );
      expect(
        chooseMoreEnglish('4 drinks included', minimum: 4, picked: 0),
        'Choose 4 drinks',
      );
      expect(
        chooseMoreEnglish('Side', minimum: 2, picked: 0),
        'Choose 2 sides',
      );
    });

    test('a required group cleared is short, and Add is disabled', () {
      final doneness = groupId('MOD-012');
      final mediumRare = optionId('MOD-012', 'Medium Rare');
      // Required: tapping the pick keeps it. A test sets the state c05
      // shows by building the line with no doneness.
      final steak = itemByCode(catalog, 'STK-002');
      final draft = ItemOptionsDraft.forLine(catalog, _line(steak, const []))!;
      expect(draft.count(doneness, mediumRare), 0);
      expect(draft.canCommit, isFalse);
      expect(
        draft.violations.single.code,
        ModifierViolationCode.requiredGroupMissing,
      );
      expect(draft.short.single.group.id, doneness);
      expect(draft.unitPrice, const Money.sen(5390));
    });
  });

  group('price', () {
    test("the item's price and each option's price times its count", () {
      final side = groupId('MOD-003');
      final sauces = groupId('MOD-008');
      final truffle = optionId('MOD-008', 'Truffle Mayo');
      final draft = draftOf('COM-002')
          .tap(side, optionId('MOD-003', 'Upgrade to Large Fries'))
          .tap(sauces, truffle)
          .step(sauces, truffle, 1)
          .withQuantity(2);
      // 25.80 + 3.50 + 2 × 2.90
      expect(draft.unitPrice, const Money.sen(3510));
      expect(draft.lineTotal, const Money.sen(7020));
    });

    test('quantity stays from 1 to 999, the note to 100 characters', () {
      final draft = draftOf('BUR-001');
      expect(draft.withQuantity(0).quantity, 1);
      expect(draft.withQuantity(1200).quantity, 999);
      expect(draft.withNote('x' * 150).note.length, 100);
      expect(draft.withNote('  no onions ').lineNote, 'no onions');
    });
  });

  test("forLine picks the line's own options, and soldOptions gives them "
      'back', () {
    final combo = itemByCode(catalog, 'COM-002');
    final sold = draftOf('COM-002')
        .tap(groupId('MOD-008'), optionId('MOD-008', 'Truffle Mayo'))
        .step(groupId('MOD-008'), optionId('MOD-008', 'Truffle Mayo'), 1)
        .soldOptions();
    final line = _line(combo, sold, quantity: 3, note: 'Sauce on the side');
    final draft = ItemOptionsDraft.forLine(catalog, line)!;
    expect(draft.isEdit, isTrue);
    expect(draft.lineId, line.id);
    expect(draft.quantity, 3);
    expect(draft.note, 'Sauce on the side');
    expect([
      for (final o in draft.soldOptions()) (o.optionId, o.quantity),
    ], unorderedEquals([for (final o in sold) (o.optionId, o.quantity)]));
    expect(pickedNames(draft), contains('2× Truffle Mayo'));
  });

  test('forLine answers null for an item the catalogue no longer has', () {
    final line = _line(itemByCode(catalog, 'BUR-001'), const []);
    final without = Catalog(
      resource: api.CatalogResource.fromJson({
        ...hungryHouseCatalogJson(),
        'items': const <Object?>[],
      }),
      fetchedAt: DateTime(2026),
      checkedAt: DateTime(2026),
    );
    expect(ItemOptionsDraft.forLine(without, line), isNull);
  });
}

OrderLine _line(
  api.CatalogItemResource item,
  List<SoldOption> options, {
  int quantity = 1,
  String note = '',
}) => NewLine(
  lineId: 'line-1',
  itemId: item.id,
  itemCode: item.code,
  categoryId: item.categoryId,
  name: item.name,
  itemPrice: Money.sen(item.price),
  quantity: quantity,
  options: options,
  note: note,
).toOrderLine();

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/order/domain/menu.dart';

import '../../helpers/catalog_fixtures.dart';

void main() {
  final catalog = hungryHouseCatalog();
  final menu = Menu(catalog);

  group('rail', () {
    test('lists the categories under their group headings, in order', () {
      expect(
        [for (final s in menu.rail) s.group],
        ['Core menu', 'Drinks & extras'],
      );
      expect(
        [for (final c in menu.categories) c.name],
        [
          'Combo Meals',
          'Burgers',
          'Pizza & Pasta',
          'Grill & Salads',
          'Breakfast',
          'Sides & Snacks',
          'Coffee & Hot',
          'Cold Drinks',
          'Desserts',
          'Add-ons',
          'Merchandise',
        ],
      );
      expect(menu.first!.name, 'Combo Meals');
    });

    test("counts each category's items", () {
      expect(
        [for (final c in menu.categories) c.count],
        [
          8, 5, 6, 4, 6, 9, 4, 9, 3, 7, 4, //
        ],
      );
    });

    test('takes the colours by rail position, repeating', () {
      expect(
        [for (final c in menu.categories) c.colourIndex],
        [
          0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, //
        ],
      );
    });

    test('puts categories with no group last, with no heading', () {
      final loose = Menu(
        hungryHouseCatalog(
          change: (json) {
            final categories = (json['categories']! as List)
                .cast<Map<String, Object?>>();
            categories.first['group'] = null;
          },
        ),
      );
      expect(loose.rail.last.group, isNull);
      expect(loose.rail.last.categories.single.name, 'Combo Meals');
      expect(loose.categories.first.name, 'Burgers');
      expect(loose.categories.first.colourIndex, 0);
    });
  });

  group('search', () {
    test('finds a substring of the name in any case, across categories', () {
      expect([
        for (final i in menu.search('BURGER')) i.code,
      ], containsAll(['BUR-001', 'BUR-002']));
      expect(menu.search('latte').map((i) => i.name), contains('Café Latte'));
    });

    test('finds nothing for no match or an empty query', () {
      expect(menu.search('sushi'), isEmpty);
      expect(menu.search('   '), isEmpty);
    });

    test('searches names only, not codes', () {
      expect(menu.search('BUR-001'), isEmpty);
    });
  });

  group('availability', () {
    final at = DateTime(2026, 12, 10, 14, 31);

    test('an item with no daypart is sold all day', () {
      final burger = itemByCode(catalog, 'BUR-001');
      expect(menu.availability(burger, at), isA<Available>());
      expect(
        menu.availability(burger, DateTime(2026, 12, 10, 3)),
        isA<Available>(),
      );
    });

    test('a daypart runs from starts, inclusive, to ends, exclusive', () {
      final breakfast = itemByCode(catalog, 'BRK-001');
      const outside = OutsideDaypart(
        name: 'Breakfast',
        starts: 7 * 60,
        ends: 11 * 60,
      );
      expect(menu.availability(breakfast, at), outside);
      expect(
        menu.availability(breakfast, DateTime(2026, 12, 10, 7)),
        isA<Available>(),
      );
      expect(
        menu.availability(breakfast, DateTime(2026, 12, 10, 10, 59)),
        isA<Available>(),
      );
      expect(menu.availability(breakfast, DateTime(2026, 12, 10, 11)), outside);
      expect(
        menu.availability(breakfast, DateTime(2026, 12, 10, 6, 59)),
        outside,
      );
    });

    test('sold out when the POS does not sell it', () {
      final soldOut = hungryHouseCatalog(
        change: (json) => soldOutAtPos(json, 'BUR-002'),
      );
      final soldOutMenu = Menu(soldOut);
      final item = itemByCode(soldOut, 'BUR-002');
      expect(soldOutMenu.availability(item, at), isA<SoldOut>());
      // The first other burger the POS sells now.
      expect(soldOutMenu.alternativeTo(item, at)!.code, 'BUR-001');
    });

    test('offers no alternative when nothing else in the category sells', () {
      // Breakfast at 2:31 pm: every item is outside its daypart.
      final item = itemByCode(catalog, 'BRK-001');
      expect(menu.alternativeTo(item, at), isNull);
    });
  });

  group('quick add', () {
    test('an item with no groups adds at once', () {
      expect(menu.quickAdds(itemByCode(catalog, 'ADD-001')), isTrue);
    });

    test('an item with only optional groups adds at once', () {
      expect(menu.quickAdds(itemByCode(catalog, 'BUR-001')), isTrue);
      expect(menu.quickAdds(itemByCode(catalog, 'DES-003')), isTrue);
    });

    test('an item with a group that needs a choice opens the sheet', () {
      expect(menu.quickAdds(itemByCode(catalog, 'COM-002')), isFalse);
      expect(menu.quickAdds(itemByCode(catalog, 'DRK-002')), isFalse);
    });

    test('a group the link makes required, with min 0, needs a choice', () {
      final required = hungryHouseCatalog(
        change: (json) {
          final links =
              (itemJsonByCode(json, 'BUR-001')['modifier_groups']! as List)
                  .cast<Map<String, Object?>>();
          links.first['required'] = true;
        },
      );
      expect(
        Menu(required).quickAdds(itemByCode(required, 'BUR-001')),
        isFalse,
      );
    });
  });
}

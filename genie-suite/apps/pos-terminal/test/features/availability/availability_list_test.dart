// The availability dialog's rows and count, on Hungry House's 65 items:
// Seafood Marinara off everywhere, Vanilla Milkshake off on the kiosk.
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/availability/domain/item_availability.dart';
import 'package:pos_terminal/features/availability/domain/sale_channel.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';

import '../../helpers/catalog_fixtures.dart';

void main() {
  final catalog = hungryHouseCatalog();

  String category(String name) =>
      catalog.resource.categories.firstWhere((c) => c.name == name).id;

  List<String> names(AvailabilityList list) => [
    for (final row in list.rows) row.item.name,
  ];

  AvailabilityList list({
    String? categoryId,
    bool soldOutOnly = false,
    String query = '',
    Map<String, ItemChannels> changed = const {},
    Set<String> saving = const {},
    List<SaleChannel> channels = SaleChannel.values,
    Catalog? from,
  }) => AvailabilityList.of(
    from ?? catalog,
    filters: AvailabilityFilters(
      categoryId: categoryId,
      soldOutOnly: soldOutOnly,
      query: query,
    ),
    changed: changed,
    saving: saving,
    channels: channels,
  );

  test('every item in the catalogue order, with its category', () {
    final all = list();
    expect(names(all), [for (final item in catalog.items) item.name]);
    expect(all.rows.first.categoryName, 'Combo Meals');
    expect(all.categoryId, isNull);
    expect(all.categories.first.name, 'Combo Meals');
    expect(all.categories, hasLength(11));
  });

  test('a category', () {
    final burgers = list(categoryId: category('Burgers'));
    expect(burgers.rows, isNotEmpty);
    expect(burgers.rows.every((r) => r.categoryName == 'Burgers'), isTrue);
  });

  test('a category the menu has no more is no filter', () {
    final gone = list(categoryId: 'gone');
    expect(gone.rows, hasLength(65));
    expect(gone.categoryId, isNull);
  });

  test('sold out is off on any channel', () {
    expect(names(list(soldOutOnly: true)), [
      'Seafood Marinara',
      'Vanilla Milkshake',
    ]);
  });

  test('the search ignores capitals, accents and the spaces around it', () {
    expect(names(list(query: 'CAFE l')), ['Café Latte']);
    expect(names(list(query: ' café ')), ['Café Latte']);
    expect(names(list(query: 'zzz')), isEmpty);
    expect(list(query: '  ').rows, hasLength(65));
  });

  test('the three filters work together', () {
    final pizza = category('Pizza & Pasta');
    expect(names(list(categoryId: pizza, soldOutOnly: true, query: 'sea')), [
      'Seafood Marinara',
    ]);
    expect(
      names(list(categoryId: pizza, soldOutOnly: true, query: 'vanilla')),
      isEmpty,
    );
  });

  test('the count is over the whole menu, whatever is filtered', () {
    expect(list().soldOutCount, 2);
    expect(list(categoryId: category('Burgers'), query: 'zzz').soldOutCount, 2);
  });

  test('a change shows instead of the catalogue, and counts', () {
    final burger = itemByCode(catalog, 'BUR-001');
    final marinara = itemByCode(catalog, 'PAS-003');
    final changed = list(
      soldOutOnly: true,
      changed: {
        burger.id: {
          for (final c in SaleChannel.values) c: c != SaleChannel.mobileApp,
        },
        marinara.id: {for (final c in SaleChannel.values) c: true},
      },
      saving: {burger.id},
    );
    expect(changed.soldOutCount, 2);
    expect(names(changed), unorderedEquals([burger.name, 'Vanilla Milkshake']));
    final row = changed.rows.firstWhere((r) => r.item.id == burger.id);
    expect(row.saving, isTrue);
    expect(row.channels[SaleChannel.mobileApp], isFalse);
    expect(row.onEverywhere, isFalse);
  });

  test('POS only: the other channels are neither shown nor counted', () {
    final pos = list(soldOutOnly: true, channels: [SaleChannel.pos]);
    expect(names(pos), ['Seafood Marinara']);
    expect(pos.soldOutCount, 1);
    expect(pos.rows.single.channels, {SaleChannel.pos: false});
  });
}

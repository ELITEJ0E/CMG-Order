import 'package:flutter/foundation.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// The Order screen's menu, read from the catalogue: the category rail, the
/// items of a category or a search, and whether an item can be sold now.
class Menu {
  new(this.catalog) : rail = _rail(catalog);

  final Catalog catalog;

  /// The rail's sections in order: each `group` ("Core menu") with its
  /// categories as the catalogue lists them. Categories with no group come
  /// last, in a section with no heading.
  final List<MenuSection> rail;

  /// The rail's categories, top to bottom.
  List<MenuCategory> get categories => [
    for (final section in rail) ...section.categories,
  ];

  /// The category the screen opens on: the rail's first.
  MenuCategory? get first => categories.firstOrNull;

  MenuCategory? category(String id) {
    for (final category in categories) {
      if (category.id == id) return category;
    }
    return null;
  }

  /// The items of [categoryId], in the catalogue's order.
  List<api.CatalogItemResource> itemsIn(String categoryId) => [
    for (final item in catalog.items)
      if (item.categoryId == categoryId) item,
  ];

  /// The items whose name holds [query] in any case, across every category
  /// (names only, as the prototype searches). An empty query finds nothing.
  List<api.CatalogItemResource> search(String query) {
    final needle = query.trim().toLowerCase();
    if (needle.isEmpty) return const [];
    return [
      for (final item in catalog.items)
        if (item.name.toLowerCase().contains(needle)) item,
    ];
  }

  /// Whether [item] can be sold at [now], the outlet's wall-clock time.
  ItemAvailability availability(api.CatalogItemResource item, DateTime now) {
    if (!item.availability.pos) return const SoldOut();
    final daypart = item.daypart;
    if (daypart == null) return const Available();
    final starts = _minutes(daypart.starts);
    final ends = _minutes(daypart.ends);
    final at = now.hour * 60 + now.minute;
    final inside = starts < ends
        ? at >= starts && at < ends
        : at >= starts || at < ends;
    return inside
        ? const Available()
        : OutsideDaypart(name: daypart.name, starts: starts, ends: ends);
  }

  /// What to offer instead of [item]: the first item of its category that
  /// can be sold at [now], other than itself.
  api.CatalogItemResource? alternativeTo(
    api.CatalogItemResource item,
    DateTime now,
  ) {
    for (final other in itemsIn(item.categoryId)) {
      if (other.id != item.id && availability(other, now) is Available) {
        return other;
      }
    }
    return null;
  }

  /// Whether a tap on [item] adds it at once with its defaults: none of its
  /// groups needs a choice (each one's minimum, counting the link's
  /// `required`, is 0). Otherwise the item options sheet opens.
  bool quickAdds(api.CatalogItemResource item) =>
      catalog.modifierGroups(item).every((group) => group.minimum == 0);

  static List<MenuSection> _rail(Catalog catalog) {
    final counts = <String, int>{};
    for (final item in catalog.items) {
      counts[item.categoryId] = (counts[item.categoryId] ?? 0) + 1;
    }
    final grouped = <String, List<api.CatalogCategoryResource>>{};
    final loose = <api.CatalogCategoryResource>[];
    for (final category in catalog.resource.categories) {
      final group = category.group;
      if (group == null || group.isEmpty) {
        loose.add(category);
      } else {
        grouped.putIfAbsent(group, () => []).add(category);
      }
    }

    var position = 0;
    MenuCategory entry(api.CatalogCategoryResource category) => MenuCategory(
      id: category.id,
      name: category.name,
      colourIndex: position++ % MenuCategory.paletteSize,
      count: counts[category.id] ?? 0,
    );

    return [
      for (final MapEntry(key: group, value: categories) in grouped.entries)
        MenuSection(
          group: group,
          categories: [for (final c in categories) entry(c)],
        ),
      if (loose.isNotEmpty)
        MenuSection(group: null, categories: [for (final c in loose) entry(c)]),
    ];
  }

  static int _minutes(String time) {
    final [hours, minutes] = time.split(':');
    return int.parse(hours) * 60 + int.parse(minutes);
  }
}

/// A heading on the rail and its categories.
@immutable
class MenuSection {
  const new({required this.group, required this.categories});

  /// "Core menu"; null for the categories with no group.
  final String? group;
  final List<MenuCategory> categories;
}

/// A category as the rail shows it.
@immutable
class MenuCategory {
  const new({
    required this.id,
    required this.name,
    required this.colourIndex,
    required this.count,
  });

  /// The prototype's palette has eleven colours, taken by rail position.
  static const paletteSize = 11;

  final String id;
  final String name;

  /// Its colour in the palette (`categoryColour`), by its rail position.
  final int colourIndex;

  /// How many items it has.
  final int count;
}

/// Whether an item can be sold now.
@immutable
sealed class ItemAvailability {
  const new();
}

final class Available extends ItemAvailability {
  const new();
}

/// Sold out at this outlet's POS (`availability.pos` is false).
final class SoldOut extends ItemAvailability {
  const new();
}

/// Sold only in its daypart, which [starts] (inclusive) and [ends]
/// (exclusive) in minutes of the day.
final class OutsideDaypart extends ItemAvailability {
  const new({required this.name, required this.starts, required this.ends});

  final String name;
  final int starts;
  final int ends;

  @override
  bool operator ==(Object other) =>
      other is OutsideDaypart &&
      other.name == name &&
      other.starts == starts &&
      other.ends == ends;

  @override
  int get hashCode => Object.hash(name, starts, ends);
}

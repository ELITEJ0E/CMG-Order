import 'dart:async';

import 'package:collection/collection.dart';
import 'package:flutter/foundation.dart';
import 'package:pos_terminal/core/format/search_fold.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/availability/data/availability_repository.dart';
import 'package:pos_terminal/features/availability/domain/sale_channel.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/order/domain/menu.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'item_availability.g.dart';

/// Which items the availability dialog lists. All three work together.
@immutable
final class AvailabilityFilters {
  const new({this.categoryId, this.soldOutOnly = false, this.query = ''});

  /// Null is every category.
  final String? categoryId;

  /// Only the items off on any channel.
  final bool soldOutOnly;

  /// Part of an item's name, in any case and without its accents.
  final String query;

  @override
  bool operator ==(Object other) =>
      other is AvailabilityFilters &&
      other.categoryId == categoryId &&
      other.soldOutOnly == soldOutOnly &&
      other.query == query;

  @override
  int get hashCode => Object.hash(categoryId, soldOutOnly, query);
}

/// An item and where it is on sale.
@immutable
final class AvailabilityRow {
  const new({
    required this.item,
    required this.categoryName,
    required this.channels,
    this.saving = false,
  });

  final api.CatalogItemResource item;
  final String categoryName;

  /// The channels shown, in their order.
  final ItemChannels channels;

  /// A change of it is on its way to the server: it takes no other.
  final bool saving;

  bool get onEverywhere => channels.values.every((on) => on);
}

/// The availability dialog's table, and what its filters say.
@immutable
final class AvailabilityList {
  const new _({
    required this.categories,
    required this.categoryId,
    required this.rows,
    required this.soldOutCount,
  });

  /// [catalog]'s items under [filters], in the catalogue's order. An item in
  /// [changed] shows those values, not the catalogue's. Only [channels]
  /// count. An item in [kept] stays listed under Sold out only, though it is
  /// on everywhere now.
  factory of(
    Catalog catalog, {
    AvailabilityFilters filters = const AvailabilityFilters(),
    Map<String, ItemChannels> changed = const {},
    Set<String> saving = const {},
    Set<String> kept = const {},
    List<SaleChannel> channels = SaleChannel.values,
  }) {
    final categories = Menu(catalog).categories;
    final names = {for (final c in categories) c.id: c.name};
    // A category the menu has no more is no filter.
    final categoryId = names.containsKey(filters.categoryId)
        ? filters.categoryId
        : null;
    final needle = foldForSearch(filters.query.trim());
    final rows = <AvailabilityRow>[];
    var soldOut = 0;
    for (final item in catalog.items) {
      final on = changed[item.id] ?? channelsOf(item.availability);
      final row = AvailabilityRow(
        item: item,
        categoryName: names[item.categoryId] ?? '',
        channels: {for (final c in channels) c: on[c] ?? true},
        saving: saving.contains(item.id),
      );
      if (!row.onEverywhere) soldOut++;
      if ((categoryId == null || item.categoryId == categoryId) &&
          (!filters.soldOutOnly ||
              !row.onEverywhere ||
              kept.contains(item.id)) &&
          (needle.isEmpty || foldForSearch(item.name).contains(needle))) {
        rows.add(row);
      }
    }
    return AvailabilityList._(
      categories: categories,
      categoryId: categoryId,
      rows: List.unmodifiable(rows),
      soldOutCount: soldOut,
    );
  }

  /// The categories to choose from, in the menu's order.
  final List<MenuCategory> categories;

  /// The category chosen, or null for all.
  final String? categoryId;
  final List<AvailabilityRow> rows;

  /// The items off on any channel, over the whole menu.
  final int soldOutCount;
}

/// How Refresh menu ended.
sealed class MenuRefresh {
  const new();
}

/// The menu has [items], of which [changes] are new, gone or different.
final class MenuChanged extends MenuRefresh {
  const new({required this.items, required this.changes});

  final int items;
  final int changes;
}

final class MenuSame extends MenuRefresh {
  const new();
}

final class MenuNotRead extends MenuRefresh {
  const new();
}

/// What the availability dialog keeps while the app runs.
@immutable
final class AvailabilityState {
  const new({
    this.filters = const AvailabilityFilters(),
    this.saving = const {},
    this.settled = const {},
    this.kept = const {},
    this.refreshing = false,
  });

  final AvailabilityFilters filters;

  /// Changes on their way to the server, by item: shown at once.
  final Map<String, ItemChannels> saving;

  /// What the server answered, by item, until the menu on screen has it.
  final Map<String, ItemChannels> settled;

  /// Items changed since the filters were set or the dialog opened: under
  /// Sold out only they stay in their place, so that a second tap meant for
  /// the first one doesn't land on the row that moved up under the finger.
  final Set<String> kept;

  /// Refresh menu is running.
  final bool refreshing;

  /// What to show instead of the catalogue's values, by item.
  Map<String, ItemChannels> get changed => {...settled, ...saving};

  AvailabilityState copyWith({
    AvailabilityFilters? filters,
    Map<String, ItemChannels>? saving,
    Map<String, ItemChannels>? settled,
    Set<String>? kept,
    bool? refreshing,
  }) => AvailabilityState(
    filters: filters ?? this.filters,
    saving: saving ?? this.saving,
    settled: settled ?? this.settled,
    kept: kept ?? this.kept,
    refreshing: refreshing ?? this.refreshing,
  );
}

/// Marks items sold out and available (slice T15b), and keeps the dialog's
/// filters while the app runs.
///
/// A change shows at once and is taken back if the server doesn't take it.
/// Once taken, the menu is read again, so the Order screen follows without
/// waiting for the next pull.
@Riverpod(keepAlive: true)
class AvailabilityController extends _$AvailabilityController {
  /// The answers a menu read since covers, each with that menu's version
  /// (null when the read failed: the next menu to come covers it).
  final _covered = Map<ItemChannels, String?>.identity();

  Future<bool>? _reading;
  Future<bool>? _nextRead;

  /// A change had no answer and the menu isn't read since: it is, once there
  /// is a connection.
  bool _readOnceBack = false;

  @override
  AvailabilityState build() {
    // Listened to, not watched: a change must not reset the filters.
    ref
      ..listen(catalogProvider, (_, _) => _dropCovered(arrived: true))
      ..listen(connectionMonitorProvider, (_, connection) {
        if (_readOnceBack && connection is ConnectionOnline) {
          _readOnceBack = false;
          unawaited(_readMenu());
        }
      });
    return const AvailabilityState();
  }

  void pickCategory(String? id) => _filter(
    AvailabilityFilters(
      categoryId: id,
      soldOutOnly: state.filters.soldOutOnly,
      query: state.filters.query,
    ),
  );

  void toggleSoldOutOnly() => _filter(
    AvailabilityFilters(
      categoryId: state.filters.categoryId,
      soldOutOnly: !state.filters.soldOutOnly,
      query: state.filters.query,
    ),
  );

  void search(String query) => _filter(
    AvailabilityFilters(
      categoryId: state.filters.categoryId,
      soldOutOnly: state.filters.soldOutOnly,
      query: query,
    ),
  );

  void _filter(AvailabilityFilters filters) =>
      state = state.copyWith(filters: filters, kept: const {});

  /// Lets the items changed so far leave the Sold out list: the dialog opens.
  void releaseKept() {
    if (state.kept.isNotEmpty) state = state.copyWith(kept: const {});
  }

  /// Turns [channel] of the item [itemId] on or off.
  Future<AvailabilityResult?> toggle(
    String itemId,
    SaleChannel channel, {
    required bool on,
  }) => _change(itemId, {channel: on});

  /// Marks the item [itemId] available ([on]) or sold out on every channel.
  Future<AvailabilityResult?> setAll(String itemId, {required bool on}) =>
      _change(itemId, {for (final c in ref.read(saleChannelsProvider)) c: on});

  /// Sends [changes]. Null when nothing was sent: the item is being changed
  /// already, is gone, or there is no connection.
  Future<AvailabilityResult?> _change(
    String itemId,
    ItemChannels changes,
  ) async {
    final staff = ref.read(signedInStaffProvider);
    final item = ref
        .read(catalogProvider)
        .value
        ?.items
        .firstWhereOrNull((item) => item.id == itemId);
    if (staff == null ||
        item == null ||
        state.saving.containsKey(itemId) ||
        ref.read(connectionMonitorProvider) is ConnectionOffline) {
      return null;
    }
    final now = state.settled[itemId] ?? channelsOf(item.availability);
    state = state.copyWith(
      kept: {...state.kept, itemId},
      saving: {
        ...state.saving,
        itemId: {...now, ...changes},
      },
    );
    final result = await ref
        .read(availabilityRepositoryProvider)
        .set(itemId, changes, staffId: staff.id);
    if (!ref.mounted) return result;
    state = state.copyWith(
      saving: {...state.saving}..remove(itemId),
      settled: switch (result) {
        AvailabilitySet(:final channels) => {
          ...state.settled,
          itemId: channels,
        },
        _ => null,
      },
    );
    switch (result) {
      case AvailabilityOffline():
        // The change may have arrived, and the till may be online still (a
        // slow answer): the menu is read now, or once back when it can't be.
        _readOnceBack = true;
        unawaited(
          _readMenu().then((read) {
            if (read) _readOnceBack = false;
          }),
        );
      case AvailabilityTraining():
        break;
      // Failed too: the item may be gone, or the change made all the same.
      case AvailabilitySet() || AvailabilityFailed():
        unawaited(_readMenu());
    }
    return result;
  }

  /// Reads the menu again, and says what changed in it since.
  Future<MenuRefresh> refreshMenu() async {
    final before = ref.read(catalogProvider).value;
    final catalogs = ref.read(catalogRepositoryProvider);
    state = state.copyWith(refreshing: true);
    final row = await _readMenu() ? await catalogs.stored() : null;
    if (ref.mounted) state = state.copyWith(refreshing: false);
    final after = row == null ? null : Catalog.tryFromRow(row);
    if (after == null) return const MenuNotRead();
    final changes = _changes(before?.items ?? const [], after.items);
    return changes == 0
        ? const MenuSame()
        : MenuChanged(items: after.items.length, changes: changes);
  }

  static int _changes(
    List<api.CatalogItemResource> before,
    List<api.CatalogItemResource> after,
  ) {
    const same = DeepCollectionEquality();
    final old = {for (final item in before) item.id: item.toJson()};
    final newOrDifferent = after
        .where((item) => !same.equals(old.remove(item.id), item.toJson()))
        .length;
    // What is left is gone from the menu.
    return newOrDifferent + old.length;
  }

  /// Reads the menu, one read at a time, and says whether it could. A read
  /// asked for while one runs waits for it, and serves everyone who asks
  /// meanwhile.
  Future<bool> _readMenu() {
    if (_nextRead case final next?) return next;
    if (_reading case final running?) {
      Future<bool> next() {
        _nextRead = null;
        return _reading = _read();
      }

      return _nextRead = running.then((_) => next(), onError: (_) => next());
    }
    return _reading = _read();
  }

  Future<bool> _read() async {
    final answers = [...state.settled.values];
    final catalogs = ref.read(catalogRepositoryProvider);
    String? version;
    try {
      await catalogs.refresh();
      version = (await catalogs.stored())?.version;
      return true;
    } on ApiFailure {
      return false;
    } finally {
      _reading = null;
      for (final answer in answers) {
        _covered[answer] = version;
      }
      if (ref.mounted) _dropCovered();
    }
  }

  /// Drops the answers the menu on screen has: those a read begun after them
  /// covers, once that menu or a later one ([arrived]) is shown. Dropped with
  /// just any new menu, a second quick change would go back until the read
  /// after it.
  void _dropCovered({bool arrived = false}) {
    if (_covered.isEmpty) return;
    final shown = ref.read(catalogProvider).value?.version;
    final settled = {...state.settled}
      ..removeWhere(
        (_, answer) =>
            _covered.containsKey(answer) &&
            (arrived || (shown != null && _covered[answer] == shown)),
      );
    _covered.removeWhere(
      (answer, _) => !settled.values.any((kept) => identical(kept, answer)),
    );
    if (settled.length != state.settled.length) {
      state = state.copyWith(settled: settled);
    }
  }
}

/// The dialog's table: null before the first catalogue.
@riverpod
AvailabilityList? availabilityList(Ref ref) {
  final catalog = ref.watch(catalogProvider).value;
  if (catalog == null) return null;
  final state = ref.watch(availabilityControllerProvider);
  return AvailabilityList.of(
    catalog,
    filters: state.filters,
    changed: state.changed,
    saving: state.saving.keys.toSet(),
    kept: state.kept,
    channels: ref.watch(saleChannelsProvider),
  );
}

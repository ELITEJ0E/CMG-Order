import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/domain/table_orders.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'floor.g.dart';

/// A table's state on the floor (slice T9 call 3), derived, never stored:
/// free with no open order at it; billed ("Bill") when every open order at
/// it has its bill printed; seated otherwise.
enum TableState { free, seated, billed }

/// How long a table has been seated, as the dining-time ring colours it
/// (slice T9 call 16): under 30 minutes, 30 to 59, an hour or more (crimson,
/// "1h+").
enum DiningBand {
  fresh,
  mid,
  over;

  factory of(Duration dining) => switch (dining.inMinutes) {
    < 30 => fresh,
    < 60 => mid,
    _ => over,
  };

  /// How full the ring is, in percent: `max(18, round(min / 75 × 100))`,
  /// full from an hour (the prototype's `tbar30`).
  static int ringPercent(Duration dining) {
    final minutes = dining.isNegative ? 0 : dining.inMinutes;
    if (minutes >= 60) return 100;
    // round(minutes × 100 / 75), half up, in whole numbers.
    final percent = (minutes * 200 + 75) ~/ 150;
    return percent < 18 ? 18 : percent;
  }
}

/// One table as the floor shows it: its place from the catalogue, its
/// state and the order it shows from the store.
@immutable
final class FloorTableView {
  const new({
    required this.id,
    required this.name,
    required this.seats,
    required this.shape,
    required this.x,
    required this.y,
    required this.rotation,
    required this.areaId,
    required this.state,
    required this.order,
  });

  final String id;
  final String name;
  final int seats;

  /// A shape this app does not know is drawn square.
  final api.TableShapeValue shape;

  /// The top-left corner on the board (1600 × 1100, 24 px grid).
  final int x;
  final int y;

  /// 0, or 90 for a long table stood on end.
  final int rotation;
  final String areaId;
  final TableState state;

  /// The open order the table shows (the earliest seated, if two); null
  /// while it is free.
  final OrderDocument? order;

  /// The order's guests; 0 while free.
  int get guests => order?.guests ?? 0;

  DateTime? get seatedAt => order?.seatedAt;

  /// The order's bill total; zero while free.
  Money get amount => order?.bill.total ?? Money.zero;

  bool get isFree => state == TableState.free;

  /// Whether a payment is on its order (a part-paid table, B10): it can be
  /// neither moved nor merged.
  bool get holdsPayment => order?.holdsPayment ?? false;

  /// How long it has been seated at [now]; zero while free.
  Duration diningTime(DateTime now) => switch (seatedAt) {
    final at? when now.isAfter(at) => now.difference(at),
    _ => Duration.zero,
  };

  DiningBand band(DateTime now) => DiningBand.of(diningTime(now));
}

/// An area of the floor, its tables in the catalogue's order.
@immutable
final class FloorArea {
  new({
    required this.id,
    required this.name,
    required List<FloorTableView> tables,
  }) : tables = List.unmodifiable(tables);

  final String id;
  final String name;
  final List<FloorTableView> tables;

  /// Its tables seated or billed (the area switch's count).
  int get occupied => tables.where((table) => !table.isFree).length;
}

/// The outlet's floor: the catalogue's areas and tables with the store's
/// open orders on them (slice T9 call 3).
@immutable
final class FloorView {
  new(List<FloorArea> areas) : areas = List.unmodifiable(areas);

  /// The floor [catalog] draws with the [open] orders (any status: only the
  /// open ones take a table).
  factory of(Catalog catalog, List<OrderDocument> open) => FloorView([
    for (final area in catalog.areas)
      FloorArea(
        id: area.id,
        name: area.name,
        tables: [
          for (final table in area.tables) _tableView(area, table, open),
        ],
      ),
  ]);

  final List<FloorArea> areas;

  /// The table [id], or null when the floor has none.
  FloorTableView? table(String id) {
    for (final area in areas) {
      for (final table in area.tables) {
        if (table.id == id) return table;
      }
    }
    return null;
  }

  /// Every table, area by area.
  Iterable<FloorTableView> get tables => areas.expand((area) => area.tables);

  /// The tables seated or billed (the lock screen's "Occupied tables").
  int get occupied => areas.fold(0, (sum, area) => sum + area.occupied);

  static FloorTableView _tableView(
    api.CatalogAreaResource area,
    api.CatalogTableResource table,
    List<OrderDocument> open,
  ) {
    final order = tableOrderOf(open, table.id);
    final state = order == null
        ? TableState.free
        : open
              .where((each) => isAtTable(each, table.id))
              .every((each) => each.billPrintedAt != null)
        ? TableState.billed
        : TableState.seated;
    return FloorTableView(
      id: table.id,
      name: table.name,
      seats: table.seats,
      shape: switch (table.shape) {
        api.TableShapeKnown(:final value) => value,
        _ => api.TableShapeValue.square,
      },
      x: table.x,
      y: table.y,
      rotation: table.rotation,
      areaId: area.id,
      state: state,
      order: order,
    );
  }
}

/// The floor as the store has it; null while no catalogue is loaded (T9c's
/// no-tables state draws then too).
@Riverpod(keepAlive: true)
FloorView? floorView(Ref ref) {
  final catalog = ref.watch(catalogProvider).value;
  if (catalog == null) return null;
  return FloorView.of(catalog, ref.watch(openOrdersProvider).value ?? const []);
}

/// Now, for the tiles' dining time: again at the start of every minute (the
/// wall clock). Dining time is a duration, so the outlet's zone does not
/// change it.
@Riverpod(keepAlive: true)
DateTime diningClock(Ref ref) =>
    ref.watch(wallClockProvider).value ?? ref.watch(clockProvider)();

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';

/// The floor's view of the catalogue's tables and the store's open orders
/// (slice T9 calls 1–4, 16).
void main() {
  final catalog = hungryHouseCatalog();
  final seated = DateTime.utc(2026, 12, 10, 12);

  OrderDocument at(
    String table, {
    required String id,
    Duration after = Duration.zero,
    DateTime? billPrintedAt,
    int? guests,
  }) => openTableOrder(
    id: id,
    tableName: table,
    seatedAt: seated.add(after),
    lines: [tableLine('$id-l1', 'BUR-001')],
    billPrintedAt: billPrintedAt,
    guests: guests,
  );

  group('FloorView.of', () {
    test("lays out every area's tables from the catalogue, all free with no "
        'orders', () {
      final floor = FloorView.of(catalog, const []);

      expect(
        [for (final area in floor.areas) area.name],
        ['Main Hall', 'Outdoor', 'Private Room'],
      );
      expect([for (final t in floor.areas.first.tables) t.name].take(3), [
        'T1',
        'T2',
        'T3',
      ]);
      expect(floor.tables, hasLength(18));
      expect(floor.tables.every((t) => t.isFree), isTrue);
      expect(floor.occupied, 0);
      final t3 = floor.table(tableIdOf('T3'))!;
      expect(t3.seats, 4);
      expect(t3.shape, api.TableShapeValue.circle);
      expect(t3.areaId, floor.areas.first.id);
      expect(t3.guests, 0);
      expect(t3.amount, Money.zero);
      expect(t3.diningTime(seated), Duration.zero);
    });

    test('a table with an open order is seated, and shows its guests, '
        'amount and seating time', () {
      final order = at('T3', id: 'a', guests: 3);
      final t3 = FloorView.of(catalog, [order]).table(tableIdOf('T3'))!;

      expect(t3.state, TableState.seated);
      expect(t3.order, order);
      expect(t3.guests, 3);
      expect(t3.amount, order.bill.total);
      expect(t3.amount.isPositive, isTrue);
      expect(t3.seatedAt, seated);
      expect(
        t3.diningTime(seated.add(const Duration(minutes: 42))),
        const Duration(minutes: 42),
      );
      expect(t3.band(seated.add(const Duration(minutes: 42))), DiningBand.mid);
    });

    test('a table whose bill was printed is billed', () {
      final floor = FloorView.of(catalog, [
        at('T3', id: 'a', billPrintedAt: seated),
      ]);
      expect(floor.table(tableIdOf('T3'))!.state, TableState.billed);
    });

    test('two orders on one table show the earliest seated; billed only '
        'when both are', () {
      final early = at('T3', id: 'early');
      final late = at(
        'T3',
        id: 'late',
        after: const Duration(minutes: 5),
        billPrintedAt: seated,
      );

      final t3 = FloorView.of(catalog, [late, early]).table(tableIdOf('T3'))!;

      expect(t3.order!.id, 'early');
      expect(t3.state, TableState.seated);
    });

    test('occupied counts per area and on the whole floor', () {
      final floor = FloorView.of(catalog, [
        at('T1', id: 'a'),
        at('T3', id: 'b', billPrintedAt: seated),
        at('O2', id: 'c'),
      ]);

      expect([for (final area in floor.areas) area.occupied], [2, 1, 0]);
      expect(floor.occupied, 3);
    });

    for (final status in [
      OrderStatus.merged,
      OrderStatus.completed,
      OrderStatus.cancelled,
      OrderStatus.voided,
    ]) {
      test('a ${status.value} order frees its table', () {
        final order = at('T3', id: 'a').copyWith(status: status);
        final t3 = FloorView.of(catalog, [order]).table(tableIdOf('T3'))!;
        expect(t3.state, TableState.free);
        expect(t3.order, isNull);
      });
    }

    test('a takeaway order shows on no table', () {
      final order = at('T3', id: 'a').copyWith(tableId: null);
      expect(FloorView.of(catalog, [order]).occupied, 0);
    });

    test('an unknown table ID finds nothing', () {
      expect(FloorView.of(catalog, const []).table('nope'), isNull);
    });
  });

  group('DiningBand', () {
    for (final (minutes, band, ring) in [
      (0, DiningBand.fresh, 18),
      (17, DiningBand.fresh, 23),
      (29, DiningBand.fresh, 39),
      (30, DiningBand.mid, 40),
      (59, DiningBand.mid, 79),
      (60, DiningBand.over, 100),
      (90, DiningBand.over, 100),
    ]) {
      test('$minutes minutes: $band, the ring $ring%', () {
        final dining = Duration(minutes: minutes, seconds: 30);
        expect(DiningBand.of(dining), band);
        expect(DiningBand.ringPercent(dining), ring);
      });
    }

    test('a seating time ahead of the clock reads as no time', () {
      expect(DiningBand.ringPercent(const Duration(minutes: -3)), 18);
    });
  });

  group('TableDisplayChoice', () {
    test('is Amount and Dining time by default', () {
      expect(TableDisplayChoice.standard.shown, [
        TableDisplay.amount,
        TableDisplay.diningTime,
      ]);
      expect(const DeviceSettings().tableDisplay, TableDisplayChoice.standard);
    });

    test('a third switched on drops the older of the two', () {
      final choice = TableDisplayChoice.standard.toggle(TableDisplay.guests);
      expect(choice.shown, [TableDisplay.diningTime, TableDisplay.guests]);
    });

    test('one switched off leaves the other; the last one stays', () {
      final one = TableDisplayChoice.standard.toggle(TableDisplay.amount);
      expect(one.shown, [TableDisplay.diningTime]);
      expect(one.toggle(TableDisplay.diningTime), one);
      expect(one.toggle(TableDisplay.guests).shown, [
        TableDisplay.diningTime,
        TableDisplay.guests,
      ]);
    });

    test('read back keeps each once and the newest two; none is the '
        'default', () {
      expect(
        TableDisplayChoice.of(const [
          TableDisplay.amount,
          TableDisplay.amount,
          TableDisplay.guests,
          TableDisplay.diningTime,
        ]).shown,
        [TableDisplay.guests, TableDisplay.diningTime],
      );
      expect(TableDisplayChoice.of(const []), TableDisplayChoice.standard);
    });
  });
}

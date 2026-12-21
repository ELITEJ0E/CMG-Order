import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer_history.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';

import '../../helpers/cash_fixtures.dart';
import '../../helpers/staff_fixtures.dart';

DrawerSessionDocument _session(Map<String, Object?> json) =>
    RecordDocument.fromJson(RecordType.drawerSession, json)
        as DrawerSessionDocument;

CounterDrawer _drawer(
  List<Map<String, Object?>> sessions, {
  bool dayClosed = false,
  bool training = false,
}) => CounterDrawer(
  counterId: 'c1',
  counterName: 'Counter 1',
  businessDate: '2026-12-10',
  sessions: [for (final json in sessions) _session(json)],
  dayClosed: dayClosed,
  training: training,
  staffNames: {aisyah.id: 'Aisyah R.', faizal.id: 'Faizal R.'},
  timezone: 'Asia/Kuala_Lumpur',
);

DateTime _utc(int hour, int minute) =>
    DateTime.utc(2026, 12, 10, hour - 8, minute);

void main() {
  group('Current drawer', () {
    test("f06's figures: the float, sales, refunds, one pickup and the "
        'expected cash', () {
      final drawer = _drawer([drawerSessionJson(floatsAdded: 5000)]);
      expect(drawer.isOpen, isTrue);
      expect(
        drawer.figures,
        const DrawerFigures(
          // The float and the floats added since, in one row.
          openingFloat: Money.sen(25000),
          cashSales: Money.sen(211525),
          cashRefunds: Money.sen(2780),
          pickups: Money.sen(80000),
          expected: Money.sen(153745),
        ),
      );
      expect(_drawer([drawerSessionJson()]).figures.expected.sen, 148745);
    });

    test('one pickup names its time on the outlet clock and who took it', () {
      final note = _drawer([drawerSessionJson()]).pickupNote;
      expect(note, isA<OnePickup>());
      final one = note! as OnePickup;
      expect((one.at.hour, one.at.minute), (13, 15));
      expect(one.staffName, 'Faizal R.');
    });

    test('more pickups give their count; none, no note', () {
      final three = _drawer([
        drawerSessionJson(
          movements: [
            for (final hour in [11, 13, 15])
              movementJson(
                kind: MovementKind.cashPickup,
                amount: 10000,
                staffId: faizal.id,
                at: _utc(hour, 0),
              ),
          ],
        ),
      ]);
      expect(three.pickupNote, const SeveralPickups(3));
      expect(
        _drawer([drawerSessionJson(movements: const [])]).pickupNote,
        isNull,
      );
    });

    test('the subtitle: opened 10:02 am by Aisyah R.', () {
      final drawer = _drawer([drawerSessionJson()]);
      expect((drawer.openedAt!.hour, drawer.openedAt!.minute), (10, 2));
      expect(drawer.openedByName, 'Aisyah R.');
    });

    test('with no session: zeros, closed, only Add float', () {
      final drawer = _drawer(const []);
      expect(drawer.session, isNull);
      expect(drawer.isOpen, isFalse);
      expect(drawer.figures, DrawerFigures.none);
      expect(drawer.canAddFloat, isTrue);
      expect(drawer.canUseOpenDrawer, isFalse);
      expect(drawer.openedByName, isNull);
    });

    test('the open session wins over a counted one; with none open, the '
        "day's latest, counted", () {
      final counted = drawerSessionJson(id: 'a', counted: 148745);
      final open = drawerSessionJson(id: 'b');
      expect(_drawer([open, counted]).session!.id, 'b');
      final closed = _drawer([counted]);
      expect(closed.session!.id, 'a');
      expect(closed.isOpen, isFalse);
      expect(closed.canUseOpenDrawer, isFalse);
    });

    test('the actions are off while the day is closed or in training', () {
      for (final drawer in [
        _drawer([drawerSessionJson()], dayClosed: true),
        _drawer([drawerSessionJson()], training: true),
      ]) {
        expect(drawer.canAddFloat, isFalse);
        expect(drawer.canUseOpenDrawer, isFalse);
      }
    });

    test('a count: short, over or matching; a pickup over the drawer', () {
      final figures = _drawer([drawerSessionJson()]).figures;
      expect(figures.differenceFrom(const Money.sen(129000)).sen, -19745);
      expect(figures.differenceFrom(const Money.sen(150000)).sen, 1255);
      expect(figures.differenceFrom(const Money.sen(148745)).isZero, isTrue);
      expect(figures.covers(const Money.sen(148745)), isTrue);
      expect(figures.covers(const Money.sen(148746)), isFalse);
    });

    test('the sessions shown are the open day, else the day last closed', () {
      expect(
        drawerBusinessDate(BusinessDayOpen(DateTime(2026, 11, 30))),
        '2026-11-30',
      );
      expect(
        drawerBusinessDate(PreviousDayOpen(DateTime(2026, 11, 29))),
        '2026-11-29',
      );
      expect(
        drawerBusinessDate(
          BusinessDayClosed(
            closed: DateTime(2026, 11, 30),
            next: DateTime(2026, 12),
          ),
        ),
        '2026-11-30',
      );
      expect(
        drawerBusinessDate(BusinessDayClosed(next: DateTime(2026, 12))),
        '2026-12-01',
      );
      // Dated commands take the next day once closed (call 21).
      expect(
        commandBusinessDate(
          BusinessDayClosed(
            closed: DateTime(2026, 11, 30),
            next: DateTime(2026, 12),
          ),
        ),
        '2026-12-01',
      );
    });
  });

  group('Drawer history', () {
    test("g13's rows, newest first, with their signed amounts and lines", () {
      final drawer = _drawer([
        drawerSessionJson(
          movements: [
            movementJson(
              kind: MovementKind.openingFloat,
              amount: 20000,
              staffId: aisyah.id,
              approvedBy: faizal.id,
              at: _utc(10, 2),
            ),
            movementJson(
              kind: MovementKind.noSale,
              amount: 0,
              reason: 'change money',
              staffId: aisyah.id,
              at: _utc(12, 40),
            ),
            movementJson(
              kind: MovementKind.cashPickup,
              amount: 80000,
              reason: 'Scheduled pickup',
              staffId: faizal.id,
              at: _utc(13, 15),
            ),
          ],
        ),
      ]);
      final rows = drawerHistory(drawer);
      expect(
        [for (final row in rows) row.kind],
        [
          MovementKind.cashPickup,
          MovementKind.noSale,
          MovementKind.openingFloat,
        ],
      );
      expect([for (final row in rows) row.change?.sen], [-80000, null, 20000]);
      expect(
        [for (final row in rows) row.staffName],
        ['Faizal R.', 'Aisyah R.', 'Aisyah R.'],
      );
      expect(
        [for (final row in rows) row.reason],
        [
          'Scheduled pickup',
          // Capitalised.
          'Change money',
          null,
        ],
      );
      expect((rows.last.at.hour, rows.last.at.minute), (10, 2));
    });

    test('a count: no change, "(Counted, exact)" when it matched, else its '
        'reason', () {
      Map<String, Object?> countedAt(int counted, String? reason) =>
          drawerSessionJson(
            counted: counted,
            varianceReason: reason,
            movements: [
              movementJson(
                kind: MovementKind.openingFloat,
                amount: 20000,
                staffId: aisyah.id,
                at: _utc(10, 2),
              ),
              movementJson(
                kind: MovementKind.count,
                amount: counted,
                reason: reason,
                staffId: aisyah.id,
                at: _utc(22, 30),
              ),
            ],
          );
      // 200.00 + 2,115.25 − 27.80 with no pickups.
      final exact = drawerHistory(_drawer([countedAt(228745, null)])).first;
      expect(exact.kind, MovementKind.count);
      expect(exact.change, isNull);
      expect(exact.countedExact, isTrue);
      expect(exact.reason, isNull);
      final short = drawerHistory(
        _drawer([countedAt(209000, 'change given wrongly')]),
      ).first;
      expect(short.countedExact, isFalse);
      expect(short.reason, 'Change given wrongly');
    });

    test("every session of the day's movements, and someone not known has "
        'no name', () {
      final rows = drawerHistory(
        _drawer([
          drawerSessionJson(id: 'a', counted: 148745, openedBy: 'x'),
          drawerSessionJson(id: 'b'),
        ]),
      );
      expect(rows, hasLength(4));
      expect(rows.where((row) => row.staffName == null), hasLength(1));
    });
  });
}

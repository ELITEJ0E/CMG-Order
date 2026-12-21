import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/move_merge.dart';
import 'package:pos_terminal/features/tables/domain/move_merge_session.dart';
import 'package:pos_terminal/features/tables/domain/table_actions.dart';

import '../../helpers/floor_fixtures.dart';
import '../../helpers/staff_fixtures.dart';

/// The floor's Move or Merge mode (slice T9f) over b01's floor: T3, T4, T6
/// (billed), T7, T8, T9 and T12 seated; T1, T2 (2 seats), T5, T11 (4) and
/// T10 (6) free.
void main() {
  final catalog = floorCatalog();
  final orders = b01FloorOrderJson(catalog);
  final b01 = FloorView.of(catalog, [for (final o in orders) _order(o)]);
  String id(String name) => tableIdOf(name);
  String orderAt(String name) => b01.table(id(name))!.order!.id;

  PickedTable picked(String name) => (
    id: id(name),
    orderId: b01.table(id(name))!.order?.id,
  );

  late ProviderContainer container;
  late _Log actions;

  MoveMergeSession session() =>
      container.read(moveMergeSessionProvider.notifier);
  MoveMergeState? state() => container.read(moveMergeSessionProvider);
  MoveMerge picks() => state()!.picks;

  /// Main Hall's tables showing [pick].
  Set<String> showing(TilePick pick, {FloorView? floor}) => {
    for (final table in (floor ?? b01).areas.first.tables)
      if (state()!.pickOf(table, floor ?? b01) == pick) table.name,
  };

  void start(MoveMergeMode mode, [List<String> taps = const []]) {
    session().start(mode);
    for (final name in taps) {
      session().tap(id(name));
    }
  }

  setUp(() {
    actions = _Log();
    container = ProviderContainer(
      overrides: [
        floorViewProvider.overrideWith((ref) => ref.watch(_floor)),
        tableActionsProvider.overrideWith(() => _Actions(actions)),
        signedInStaffProvider.overrideWithBuild((ref, _) => aisyah),
      ],
    );
    addTearDown(container.dispose);
    container.read(_floor.notifier).set(b01);
  });

  group('the tiles', () {
    const seated = {'T3', 'T4', 'T6', 'T7', 'T8', 'T9', 'T12'};
    const free = {'T1', 'T2', 'T5', 'T10', 'T11'};

    for (final mode in MoveMergeMode.values) {
      test('$mode, nothing picked: the seated ones (b03, b08)', () {
        start(mode);
        expect(showing(TilePick.pick), seated);
        expect(showing(TilePick.dim), free);
        expect(showing(TilePick.picked), isEmpty);
      });
    }

    test('move, T3 picked: the free ones with 4 seats (b04)', () {
      start(MoveMergeMode.move, ['T3']);
      expect(showing(TilePick.picked), {'T3'});
      expect(showing(TilePick.pick), {'T5', 'T10', 'T11'});
      expect(showing(TilePick.dim), {
        'T1',
        'T2',
        ...seated.difference({'T3'}),
      });
    });

    test('move, T3 and T5 picked: the others stay on offer (b05)', () {
      start(MoveMergeMode.move, ['T3', 'T5']);
      expect(showing(TilePick.picked), {'T3', 'T5'});
      expect(showing(TilePick.pick), {'T10', 'T11'});
    });

    test('merge, T3 picked: the other seated ones (b09)', () {
      start(MoveMergeMode.merge, ['T3']);
      expect(showing(TilePick.picked), {'T3'});
      expect(showing(TilePick.pick), seated.difference({'T3'}));
      expect(showing(TilePick.dim), free);
    });

    test('merge, T3 and T8 picked (b10)', () {
      start(MoveMergeMode.merge, ['T3', 'T8']);
      expect(showing(TilePick.picked), {'T3', 'T8'});
      expect(showing(TilePick.pick), seated.difference({'T3', 'T8'}));
      expect(showing(TilePick.dim), free);
    });

    test("a part-paid order's table is off in both steps", () {
      final floor = FloorView.of(catalog, [
        for (final o in orders)
          _order(o['table_id'] == id('T8') ? withCardPayment(o) : o),
      ]);
      container.read(_floor.notifier).set(floor);
      start(MoveMergeMode.move);
      expect(showing(TilePick.dim, floor: floor), contains('T8'));
      start(MoveMergeMode.merge, ['T3']);
      expect(showing(TilePick.dim, floor: floor), contains('T8'));
      session().tap(id('T8'));
      expect(picks(), MoveMerge(MoveMergeMode.merge, from: picked('T3')));
    });
  });

  group('picking', () {
    test('a third table in the ready state replaces the second', () {
      start(MoveMergeMode.move, ['T3', 'T5', 'T10']);
      expect(
        picks(),
        MoveMerge(MoveMergeMode.move, from: picked('T3'), to: picked('T10')),
      );
    });

    test('the second tapped again is taken back; the first takes both', () {
      start(MoveMergeMode.move, ['T3', 'T5', 'T5']);
      expect(picks(), MoveMerge(MoveMergeMode.move, from: picked('T3')));
      session().tap(id('T5'));
      session().tap(id('T3'));
      expect(picks(), const MoveMerge(MoveMergeMode.move));
    });

    test('a faded table, or one not on the floor, is left alone', () {
      start(MoveMergeMode.move, ['T1']);
      session().tap('elsewhere');
      expect(picks(), const MoveMerge(MoveMergeMode.move));
    });

    test("the chips' x: the second alone, the first with the second", () {
      start(MoveMergeMode.merge, ['T3', 'T8']);
      session().unpickSecond();
      expect(picks(), MoveMerge(MoveMergeMode.merge, from: picked('T3')));
      session().tap(id('T8'));
      session().unpickFirst();
      expect(picks(), const MoveMerge(MoveMergeMode.merge));
    });

    test('from a ticket, the table is picked already (b07)', () {
      session().start(MoveMergeMode.move, from: b01.table(id('T3')));
      expect(picks().step, MoveMergeStep.pickSecond);
    });

    test('out of the mode a tap does nothing', () {
      session()
        ..tap(id('T3'))
        ..unpickFirst()
        ..unpickSecond();
      expect(state(), isNull);
    });
  });

  group('ending', () {
    test('end drops the picks', () {
      start(MoveMergeMode.move, ['T3', 'T5']);
      session().end();
      expect(state(), isNull);
      expect(actions.calls, isEmpty);
    });

    test('signing out ends it', () async {
      start(MoveMergeMode.move, ['T3']);
      container.listen(moveMergeSessionProvider, (_, _) {});
      container.read(signedInStaffProvider.notifier).lock();
      await container.pump();
      expect(state(), isNull);
    });
  });

  group('confirm', () {
    test("move takes T3's order to T5", () async {
      start(MoveMergeMode.move, ['T3', 'T5']);
      final outcome = await session().confirm();
      expect(actions.calls, ['move ${orderAt('T3')} to ${id('T5')}']);
      expect(outcome, _done(MoveMergeMode.move, 'T3', 'T5'));
      expect(state(), isNull);
    });

    test("merge takes T3's order onto T8's", () async {
      start(MoveMergeMode.merge, ['T3', 'T8']);
      final outcome = await session().confirm();
      expect(actions.calls, ['merge ${orderAt('T3')} into ${orderAt('T8')}']);
      expect(outcome, _done(MoveMergeMode.merge, 'T3', 'T8'));
      expect(state(), isNull);
    });

    test('T5 seated since: changed, no command', () async {
      start(MoveMergeMode.move, ['T3', 'T5']);
      container
          .read(_floor.notifier)
          .set(
            FloorView.of(catalog, [
              for (final o in orders) _order(o),
              openTableOrder(
                id: 'elsewhere',
                tableName: 'T5',
                seatedAt: DateTime(2026, 12, 10, 14, 30),
              ),
            ]),
          );
      expect(await session().confirm(), isA<MoveMergeChanged>());
      expect(actions.calls, isEmpty);
      expect(state(), isNull);
    });

    for (final (mode, second, again) in [
      (MoveMergeMode.move, 'T5', 'T3'),
      (MoveMergeMode.merge, 'T8', 'T3'),
      (MoveMergeMode.merge, 'T8', 'T8'),
    ]) {
      test('$mode, $again paid and seated again since: changed, no '
          'command', () async {
        start(mode, ['T3', second]);
        container
            .read(_floor.notifier)
            .set(
              FloorView.of(catalog, [
                for (final o in orders)
                  if (_order(o).tableId == id(again))
                    _order({...o, 'id': 'the-next-party'})
                  else
                    _order(o),
              ]),
            );
        expect(await session().confirm(), isA<MoveMergeChanged>());
        expect(actions.calls, isEmpty);
        expect(state(), isNull);
      });
    }

    for (final code in [
      RejectionCode.oneBillDiscountPerOrder,
      RejectionCode.discountAppliedTwice,
      RejectionCode.trainingMode,
    ]) {
      test('refused with ${code.value}: the mode ends', () async {
        actions.refusal = CommandRejected(code);
        start(MoveMergeMode.merge, ['T3', 'T8']);
        expect(
          await session().confirm(),
          isA<MoveMergeRefused>()
              .having((r) => r.code, 'code', code.value)
              .having((r) => (r.from, r.to), 'tables', ('T3', 'T8')),
        );
        expect(state(), isNull);
      });
    }

    test('nothing happens until both are picked', () async {
      start(MoveMergeMode.move, ['T3']);
      expect(await session().confirm(), isNull);
      expect(picks(), MoveMerge(MoveMergeMode.move, from: picked('T3')));
    });

    test('while it runs, a tap, a chip and a second confirm do '
        'nothing', () async {
      final gate = actions.gate = Completer<void>();
      start(MoveMergeMode.move, ['T3', 'T5']);
      final before = picks();
      final first = session().confirm();
      expect(state()!.busy, isTrue);
      session()
        ..tap(id('T10'))
        ..unpickFirst()
        ..unpickSecond();
      expect(await session().confirm(), isNull);
      expect(picks(), before);
      gate.complete();
      expect(await first, isA<MoveMergeDone>());
      expect(actions.calls, hasLength(1));
    });

    test('one started again while the last still runs is kept', () async {
      final gate = actions.gate = Completer<void>();
      start(MoveMergeMode.move, ['T3', 'T5']);
      final first = session().confirm();
      session()
        ..end()
        ..start(MoveMergeMode.merge);
      gate.complete();
      await first;
      expect(picks(), const MoveMerge(MoveMergeMode.merge));
    });
  });
}

OrderDocument _order(Map<String, Object?> json) =>
    RecordDocument.fromJson(RecordType.order, json) as OrderDocument;

Matcher _done(MoveMergeMode mode, String from, String to) =>
    isA<MoveMergeDone>()
        .having((d) => d.mode, 'mode', mode)
        .having((d) => (d.from, d.to), 'tables', (from, to));

final _floor = NotifierProvider<_Floor, FloorView?>(_Floor.new);

/// A floor the test changes.
class _Floor extends Notifier<FloorView?> {
  @override
  FloorView? build() => null;

  // ignore: use_setters_to_change_properties, changed by the test.
  void set(FloorView floor) => state = floor;
}

/// The commands asked for, and what the next does: waits for [gate], then
/// throws [refusal].
class _Log {
  final List<String> calls = [];
  Completer<void>? gate;
  CommandRejected? refusal;
}

/// Notes each command in [_log] instead of submitting it.
class _Actions extends TableActions {
  new(this._log);

  final _Log _log;

  @override
  Future<OrderDocument> move({
    required String orderId,
    required String tableId,
  }) => _run('move $orderId to $tableId');

  @override
  Future<OrderDocument> merge({
    required String sourceOrderId,
    required String targetOrderId,
  }) => _run('merge $sourceOrderId into $targetOrderId');

  Future<OrderDocument> _run(String call) async {
    _log.calls.add(call);
    await _log.gate?.future;
    if (_log.refusal case final refused?) throw refused;
    return openTableOrder(
      id: 'answer',
      tableName: 'T5',
      seatedAt: DateTime(2026, 12, 10, 13, 35),
    );
  }
}

import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/order/domain/held_orders.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/data/sync_state_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/sync/domain/sync_outbox.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';
import '../../helpers/training.dart';

const _takeaway = TakeawayTicket();

/// The outbox, answering an order's commands only once [gate] opens: they
/// are stored by then.
class _LateOutbox extends SyncOutbox {
  new({
    required super.database,
    required super.outbox,
    required super.records,
    required super.state,
    required super.now,
  }) : super(nudge: () {});

  Completer<void>? gate;

  @override
  Future<List<RecordDocument>> submit(
    List<SyncCommand> commands, {
    required String staffId,
    CommandApproval? approval,
  }) async {
    final answers = await super.submit(
      commands,
      staffId: staffId,
      approval: approval,
    );
    if (commands.first is OrderCommand) await gate?.future;
    return answers;
  }
}

/// Training started and ended around real work (guard 4, and the two stores
/// kept apart through it).
void main() {
  final catalog = hungryHouseCatalog();
  late Till till;
  late List<TicketEvent> events;

  TicketController ticket() =>
      till.container.read(ticketControllerProvider(_takeaway).notifier);

  Future<UndoAdd> add([String code = 'BUR-001']) =>
      ticket().quickAdd(itemByCode(catalog, code));

  Future<T> shows<T extends Ticket>([bool Function(T ticket)? done]) async {
    for (var i = 0; i < 200; i++) {
      await pumpEventQueue();
      final now = till.container.read(ticketControllerProvider(_takeaway));
      if (now is T && (done == null || done(now))) return now;
    }
    throw StateError(
      'Never $T: ${till.container.read(ticketControllerProvider(_takeaway))}.',
    );
  }

  Future<void> signIn() async {
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
    await pumpEventQueue();
  }

  Future<void> pump(Till on) async {
    till = on;
    events = [];
    till.container
      ..listen(ticketControllerProvider(_takeaway), (_, _) {})
      ..listen(heldTakeawayOrdersProvider, (_, _) {})
      ..listen(ticketEventsProvider, (_, event) => events.add(event!));
    await till.pairAndSync();
    await signIn();
  }

  FakeSyncServer server() =>
      FakeSyncServer()..catalog = hungryHouseCatalogJson();

  setUp(() => pump(Till(server: server())));

  Future<Map<String, Object?>> documents() async => {
    for (final row in await outletRows(till.db)) row.id: row.document,
  };

  Future<void> practise() async {
    await shows<DraftTicket>((t) => t.displayNumber == 'TR-T1-0001');
    final undo = await add();
    await till.practiseTable('T3');
    final order = (await shows<OrderTicket>()).order;
    expect(order.id, undo.orderId);
    expect(order.displayNumber, 'TR-T1-0001');
  }

  for (final offline in [false, true]) {
    test('real work is as it was after training'
        '${offline ? ', synced only after it' : ''}', () async {
      // A drawer, an order held, a table with a round sent, an order on the
      // ticket: part of it unsent.
      await till.outbox.submit(
        [
          DrawerOpened(
            drawerSessionId: newId(),
            businessDate: '2026-12-10',
            openingFloat: const Money.sen(20000),
          ),
        ],
        staffId: cashierId,
        approval: const CommandApproval(managerId, Permission.addFloat),
      );
      final held = (await add()).orderId;
      await ticket().hold();
      final seated = await till.seatTable('T7');
      await till.sendRound(seated);
      if (!offline) await till.sync();
      till.goOffline();
      final onTicket = (await add('DES-003')).orderId;
      final before = await documents();

      final session = await till.startTraining();
      await practise();
      if (!offline) {
        till.goOnline();
        await till.sync();
      }
      expect(await documents(), before);
      expect(till.container.read(heldTakeawayOrdersProvider), isEmpty);

      await till.endTraining(session);
      final back = await shows<OrderTicket>();
      expect(back.order.id, onTicket);
      expect(
        [for (final o in till.container.read(heldTakeawayOrdersProvider)) o.id],
        [held],
      );
      expect(events, isEmpty, reason: 'no order left the till');

      till.goOnline();
      await till.sync();
      expect(await till.pending(), isEmpty);
      expect(till.server.orders.keys.toSet(), {held, seated, onTicket});
      expect((await documents()).keys.toSet(), {held, seated, onTicket});
      for (final MapEntry(:key, :value) in till.server.orders.entries) {
        expect(await till.orderDocument(key), value);
        expect(value['flags'], isEmpty);
      }
    });
  }

  test('a restart in training takes the practice order back', () async {
    await add();
    await till.startTraining();
    await practise();
    final practice = (await shows<OrderTicket>()).order;

    final again = till.api.restart()
      ..listen(orderBookProvider, (_, _) {})
      ..listen(ticketControllerProvider(_takeaway), (_, _) {});
    again
        .read(signedInStaffProvider.notifier)
        .signIn(till.container.read(signedInStaffProvider)!);
    for (var i = 0; i < 200; i++) {
      if (again.read(ticketControllerProvider(_takeaway)) is OrderTicket) break;
      await pumpEventQueue();
    }
    final restored =
        again.read(ticketControllerProvider(_takeaway)) as OrderTicket;
    expect(restored.order.id, practice.id);
    expect(again.read(trainingModeProvider), isTrue);
  });

  test('started and ended by the mode, with the approval', () async {
    final mode = till.container.read(trainingModeProvider.notifier);
    await mode.end(staffId: cashierId);
    expect(await till.outboxRows(), isEmpty, reason: 'nothing to end');

    await mode.start(const Approval(approverId: managerId));
    await pumpEventQueue();
    expect(till.container.read(trainingModeProvider), isTrue);
    await mode.end(staffId: cashierId);
    await pumpEventQueue();
    expect(till.container.read(trainingModeProvider), isFalse);

    await till.sync();
    expect(await till.pending(), isEmpty);
    final session = till.server.records.entries
        .singleWhere((e) => e.key.$1 == RecordType.trainingSession)
        .value;
    expect(
      (session['started_by'], session['approved_by'], session['ended_by']),
      (cashierId, managerId, cashierId),
    );
    expect(session['flags'], isEmpty);
  });

  group('an action begun in the other mode', () {
    test('is refused by the book it took, into training', () async {
      final book = till.book;
      await till.startTraining();
      await expectLater(
        book.submit([
          OrderOpened(
            orderId: newId(),
            orderType: OrderType.takeaway,
            number: 1,
            businessDate: '2026-12-10',
          ),
        ], staffId: cashierId),
        refused(RejectionCode.trainingMode),
      );
      expect(await outletRows(till.db), isEmpty);
      expect(await practiceRows(till.db), isEmpty);
    });

    test('is refused by the book it took, out of training', () async {
      final session = await till.startTraining();
      await pumpEventQueue();
      final book = till.book;
      await till.endTraining(session);
      await expectLater(
        book.submit([
          OrderOpened(
            orderId: newId(),
            orderType: OrderType.takeaway,
            number: 1,
            businessDate: '2026-12-10',
            trainingSessionId: session,
          ),
        ], staffId: cashierId),
        refused(RejectionCode.trainingMode),
      );
      expect(await outletRows(till.db), isEmpty);
      expect(await practiceRows(till.db), isEmpty);
    });

    test('taps waiting in the queue land in neither store', () async {
      // Nothing is read or written until the gate opens: the start first,
      // then the taps made just before anyone could see it.
      final gate = Completer<void>();
      final busy = till.db.transaction(() => gate.future);
      await pumpEventQueue();
      final started = till.startTraining();
      final taps = [for (var i = 0; i < 3; i++) add()];
      final answers = [
        for (final tap in taps)
          expectLater(tap, refused(RejectionCode.trainingMode)),
      ];
      gate.complete();
      await busy;
      await started;
      await Future.wait(answers);

      expect(await outletRows(till.db), isEmpty);
      expect(await practiceRows(till.db), isEmpty);
      expect((await shows<DraftTicket>()).displayNumber, 'TR-T1-0001');
    });

    test('a tap behind one that is still saving is refused once the mode '
        'has changed', () async {
      late _LateOutbox outbox;
      await pump(
        Till(
          server: server(),
          // Not the Till's outbox: the one below, which does not nudge.
          nudges: true,
          overrides: [
            syncOutboxProvider.overrideWith(
              (ref) => outbox = _LateOutbox(
                database: ref.watch(appDatabaseProvider),
                outbox: ref.watch(outboxStoreProvider),
                records: ref.watch(recordStoreProvider),
                state: ref.watch(syncStateStoreProvider),
                now: () => till.now,
              ),
            ),
          ],
        ),
      );
      till.outbox;
      outbox.gate = Completer<void>();
      final first = add();
      final second = expectLater(add(), refused(RejectionCode.trainingMode));
      while ((await outletRows(till.db)).isEmpty) {
        await pumpEventQueue();
      }
      final session = await till.startTraining();
      await pumpEventQueue();
      expect(till.book.trainingSessionId, session);
      outbox.gate!.complete();
      final undo = await first;
      await second;

      // The first is a real order, and not on the practice ticket.
      final draft = await shows<DraftTicket>();
      expect(draft.displayNumber, 'TR-T1-0001');
      expect(events, isEmpty, reason: 'its order did not leave this ticket');
      expect((await outletRows(till.db)).single.id, undo.orderId);
      expect(await practiceRows(till.db), isEmpty);

      // Nor does its Undo touch the practice.
      await expectLater(
        ticket().undo(undo),
        refused(RejectionCode.orderNotFound),
      );
      await till.endTraining(session);
      await shows<OrderTicket>((t) => t.order.id == undo.orderId);
      await ticket().undo(undo);
      expect((await shows<OrderTicket>()).order.lines, isEmpty);
    });
  });

  test("a draft's note is not carried into training, nor out of it", () async {
    await ticket().setNote('For Mr Tan');
    final session = await till.startTraining();
    expect((await shows<DraftTicket>((t) => t.note.isEmpty)).member, isNull);
    await ticket().setNote('Practice note');
    await till.endTraining(session);
    final draft = await shows<DraftTicket>(
      (t) => !t.displayNumber.startsWith('TR-'),
    );
    expect(draft.note, isEmpty);
  });

  test('the server refuses the start: the mode is off, and the real order is '
      'back on the ticket', () async {
    final real = (await add()).orderId;
    await till.sync();
    // A session of this till's the server still has open.
    till.server.records[(RecordType.trainingSession, newId())] = {
      'id': newId(),
      'outlet_id': syncOutletId,
      'counter_id': FakeSyncServer.counterId,
      'device_id': till.server.deviceId,
      'started_at': '2026-12-09T06:00:00.000Z',
      'started_by': cashierId,
      'approved_by': null,
      'ended_at': null,
      'ended_by': null,
      'flags': const <Object?>[],
      'changed_at': '2026-12-09T06:00:00.000Z',
      'revision': 1,
    };
    await till.startTraining();
    await practise();
    await till.sync();
    await pumpEventQueue();

    expect(till.container.read(trainingModeProvider), isFalse);
    expect(till.book, isA<OutletOrders>());
    expect((await shows<OrderTicket>()).order.id, real);
    expect(till.server.orders.keys, [real]);
    expect((await documents()).keys, [real]);
  });

  test('unpaired in training and paired again: the unsent sale is sent, no '
      'practice is left, and the till is out of training', () async {
    till.goOffline();
    final real = (await add()).orderId;
    await till.startTraining();
    await practise();

    await till.container.read(deviceSessionProvider.notifier).unpair();
    await pumpEventQueue();
    expect(await practiceRows(till.db), isEmpty);
    expect(
      {for (final row in await till.outboxRows()) row.type},
      {'OrderOpened', 'LinesAdded'},
    );

    till.goOnline();
    await till.pairAndSync();
    await signIn();
    expect(till.container.read(trainingModeProvider), isFalse);
    expect(await till.pending(), isEmpty);
    expect(till.server.orders.keys, [real]);
    expect([
      for (final key in till.server.records.keys)
        if (key.$1 == RecordType.trainingSession) key,
    ], isEmpty);
  });
}

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/order_day.dart';
import '../../helpers/till.dart';
import '../../helpers/training.dart';

const _takeaway = TakeawayTicket();

/// The one choice between the outlet's orders and practice (guards 1 and 5).
void main() {
  late Till till;

  Future<void> signIn() async {
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
    await pumpEventQueue();
  }

  setUp(() async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    till.container
      ..listen(kitchenQueueProvider, (_, _) {})
      ..listen(ticketControllerProvider(_takeaway), (_, _) {});
    await till.pairAndSync();
    await signIn();
  });

  /// Puts a burger on the takeaway ticket; answers its order's ID.
  Future<String> sellBurger() async =>
      (await till.container
              .read(ticketControllerProvider(_takeaway).notifier)
              .quickAdd(itemByCode(hungryHouseCatalog(), 'BUR-001')))
          .orderId;

  Set<String> ordersOnServer() => till.server.orders.keys.toSet();

  test('in training every order action stays in the practice store', () async {
    await till.sendRound(await till.seatTable('T9'));
    await sellBurger();
    await till.sync();
    final session = await till.startTraining();
    await till.sync();
    await pumpEventQueue();
    final orders = await outletRows(till.db);
    final commands = await till.outboxRows();
    final (known, batches) = (ordersOnServer(), till.server.batches.length);

    expect(till.book.trainingSessionId, session);
    await till.everyOrderAction();

    expect(await practiceRows(till.db), hasLength(6));
    expect(await outletRows(till.db), orders);
    expect(await till.outboxRows(), commands);
    await till.sync();
    expect(await outletRows(till.db), orders);
    expect(till.server.batches.length, batches);
    expect(ordersOnServer(), known);
  });

  test('out of training every one is real, and the practice store is as it '
      'was', () async {
    final session = await till.startTraining();
    await till.practiseTable('T3');
    await till.endTraining(session);
    await pumpEventQueue();
    final practice = await practiceRows(till.db);

    expect(till.book, isA<OutletOrders>());
    await till.everyOrderAction();

    expect(await practiceRows(till.db), practice);
    final types = {for (final row in await till.outboxRows()) row.type};
    expect(
      types.difference({'TrainingStarted', 'TrainingEnded'}),
      everyOrderCommand,
      reason: 'the day above has every order command a screen sends',
    );
    await till.sync();
    expect(await till.pending(), isEmpty);
    expect(await outletRows(till.db), hasLength(6));
  });

  test("a switch never shows the other mode's orders", () async {
    final real = await sellBurger();
    await till.seatTable('T3');
    await till.sendRound(await till.seatTable('T5'));
    await till.sync();

    final shown = <String>[];
    void check(String what, Iterable<OrderDocument>? orders) {
      final session = till.container.read(orderBookProvider)?.trainingSessionId;
      for (final order in orders ?? const <OrderDocument>[]) {
        if (order.trainingSessionId != session) {
          shown.add('$what: ${order.displayNumber} in $session');
        }
      }
    }

    till.container
      ..listen(
        openOrdersProvider,
        (_, now) => check('open', now.value),
        fireImmediately: true,
      )
      ..listen(
        kitchenOrdersProvider,
        (_, now) => check('kitchen', now.value),
        fireImmediately: true,
      )
      ..listen(bookOrderProvider(real), (_, now) {
        check('order', [?now.value]);
      }, fireImmediately: true)
      ..listen(ticketControllerProvider(_takeaway), (_, now) {
        if (now case OrderTicket(:final order)) check('ticket', [order]);
      }, fireImmediately: true);

    final session = await till.startTraining();
    await pumpEventQueue();
    expect(till.container.read(openOrdersProvider).value, isEmpty);
    expect(till.container.read(bookOrderProvider(real)).value, isNull);
    await till.practiseTable('T3');
    await pumpEventQueue();
    expect(till.container.read(openOrdersProvider).value, hasLength(1));
    expect(till.container.read(kitchenOrdersProvider).value, hasLength(1));

    await till.endTraining(session);
    await pumpEventQueue();
    expect(till.container.read(openOrdersProvider).value, hasLength(3));
    expect(shown, isEmpty);
  });

  test("in training the server's order is not taken in to refund", () async {
    final id = await sellBurger();
    final order = (await till.book.read(id))!;
    final json = await till.orderDocument(id);
    await till.startTraining();
    await pumpEventQueue();
    final before = await outletRows(till.db);
    await expectLater(
      till.container
          .read(refundActionsProvider.notifier)
          .refundWhole(
            order: order,
            serverJson: json,
            reason: const ReasonChoice(id: 'r1', label: 'Wrong item'),
            approval: const Approval(approverId: managerId),
          ),
      refused(RejectionCode.orderNotFound),
    );
    expect(await outletRows(till.db), before);
    expect(await practiceRows(till.db), isEmpty);
  });

  test('a sync that brings the session again keeps the same book', () async {
    await till.startTraining();
    await pumpEventQueue();
    final book = till.book;
    await till.sync();
    await pumpEventQueue();
    expect(till.book, same(book));
  });

  test('started again in training: no book until the session is read, and '
      "never the outlet's", () async {
    final session = await till.startTraining();
    final again = till.api.restart();
    final books = <OrderBook?>[];
    again
      ..listen(
        orderBookProvider,
        (_, now) => books.add(now),
        fireImmediately: true,
      )
      ..listen(ticketControllerProvider(_takeaway), (_, _) {});
    again
        .read(signedInStaffProvider.notifier)
        .signIn(till.container.read(signedInStaffProvider)!);

    expect(books, [null]);
    await expectLater(
      again
          .read(ticketControllerProvider(_takeaway).notifier)
          .quickAdd(itemByCode(hungryHouseCatalog(), 'BUR-001')),
      throwsStateError,
      reason: 'nothing sells before the mode is known',
    );
    for (var i = 0; i < 100 && again.read(orderBookProvider) == null; i++) {
      await pumpEventQueue();
    }
    expect(books.last, isA<PracticeOrderBook>());
    expect(books.last!.trainingSessionId, session);
    expect(books.whereType<OutletOrders>(), isEmpty);
    expect(again.read(trainingModeProvider), isTrue);
    expect(await outletRows(till.db), isEmpty);
    expect(await practiceRows(till.db), isEmpty);
  });
}

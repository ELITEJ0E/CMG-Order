import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/order/domain/held_orders.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/shell/domain/pending_sync.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/order_numbers.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';

const _takeaway = TakeawayTicket();

/// The ticket on a till against the fake server, with Hungry House's menu:
/// every action is a command applied here at once and sent on sync.
void main() {
  final catalog = hungryHouseCatalog();
  api.CatalogItemResource item(String code) => itemByCode(catalog, code);

  late Till till;
  late List<TicketEvent> events;

  TicketController ticket() =>
      till.container.read(ticketControllerProvider(_takeaway).notifier);
  Ticket shown() => till.container.read(ticketControllerProvider(_takeaway));

  Future<T> settled<T extends Ticket>([bool Function(T)? done]) async {
    // What was just done reaches the ticket through the store's streams.
    await pumpEventQueue();
    for (var i = 0; i < 200; i++) {
      final state = shown();
      if (state is T && (done == null || done(state))) return state;
      await pumpEventQueue();
    }
    throw StateError('The ticket never settled on $T: ${shown()}.');
  }

  /// The envelopes sent from this till, in order, from the [from]th.
  Future<List<Map<String, Object?>>> sent({int from = 0}) async => [
    for (final row in (await till.outboxRows()).skip(from))
      jsonDecode(row.envelope) as Map<String, Object?>,
  ];

  Future<List<String>> types({int from = 0}) async => [
    for (final envelope in await sent(from: from)) envelope['type']! as String,
  ];

  Future<OrderDocument> order(String id) async =>
      (await till.records.read(RecordRef(RecordType.order, id)))!
          as OrderDocument;

  OrderDocument current() => (shown() as OrderTicket).order;

  Future<void> start(Till t) async {
    till = t;
    events = [];
    till.container
      ..listen(ticketControllerProvider(_takeaway), (_, _) {})
      ..listen(heldTakeawayOrdersProvider, (_, _) {})
      ..listen(ticketEventsProvider, (_, event) {
        if (event != null) events.add(event);
      });
    await till.pairAndSync();
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
    await settled<DraftTicket>();
  }

  setUp(() async {
    await start(
      Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson()),
    );
  });

  group('the first add', () {
    test("opens the order and adds the line in one submit, with the draft's "
        'number', () async {
      final draft = await settled<DraftTicket>();
      expect(draft.number, 1);
      expect(draft.displayNumber, 'T1-0001');
      expect(draft.isEmpty, isTrue);

      await ticket().quickAdd(item('BUR-001'));

      expect(await types(), ['OrderOpened', 'LinesAdded']);
      final [opened, _] = await sent();
      expect(opened['sequence'], 1);
      expect((opened['payload']! as Map)['number'], 1);
      final order = current();
      expect(order.displayNumber, 'T1-0001');
      expect(order.type, OrderType.takeaway);
      expect(order.lines.single.name, 'Classic Beef Burger');
      expect(order.lines.single.takeaway, isFalse);
    });

    test("sends a draft's note in the same batch", () async {
      await ticket().setNote('  Allergy: peanuts ');
      expect((await settled<DraftTicket>()).note, 'Allergy: peanuts');
      expect(await types(), isEmpty);

      await ticket().quickAdd(item('BUR-001'));

      expect(await types(), ['OrderOpened', 'LinesAdded', 'OrderNoteSet']);
      expect(current().note, 'Allergy: peanuts');
    });

    test('reads the number again: one taken meanwhile is skipped', () async {
      // An order on this counter from elsewhere, after the draft was drawn.
      await _orderOf(till, catalog, hold: false);
      await ticket().quickAdd(item('BUR-001'));
      expect(current().number, 2);
    });
  });

  group('merging', () {
    test('a quick add twice gives one line of 2', () async {
      await ticket().quickAdd(item('BUR-001'));
      final undo = await ticket().quickAdd(item('BUR-001'));
      expect(current().lines.single.quantity, 2);
      expect(undo.merged, isTrue);
      expect(undo.previousQuantity, 1);
    });

    test('an add with a note beside one without gives two lines', () async {
      final burger = item('BUR-001');
      await ticket().quickAdd(burger);
      await ticket().addLine(
        burger,
        ItemOptionsDraft.forNew(catalog, burger).withNote('No onions'),
      );
      expect([for (final l in current().lines) l.note], ['', 'No onions']);
    });

    test('an edit that matches another line leaves two lines', () async {
      final burger = item('BUR-001');
      await ticket().quickAdd(burger);
      await ticket().addLine(
        burger,
        ItemOptionsDraft.forNew(catalog, burger).withNote('No onions'),
      );
      final second = current().lines.last;
      await ticket().replaceLine(
        second.id,
        ItemOptionsDraft.forLine(catalog, second)!.withNote(''),
      );
      expect(current().lines, hasLength(2));
      expect([for (final l in current().lines) l.note], ['', '']);
    });
  });

  test(
    'three quick steps from 1 give 2, 3 and 4: one LineChanged each',
    () async {
      await ticket().quickAdd(item('BUR-001'));
      final line = current().lines.single;
      final before = (await till.outboxRows()).length;

      await Future.wait([
        ticket().setQuantity(line.id, 2),
        ticket().setQuantity(line.id, 3),
        ticket().setQuantity(line.id, 4),
      ]);

      final changes = await sent(from: before);
      expect(
        [for (final e in changes) e['type']],
        ['LineChanged', 'LineChanged', 'LineChanged'],
      );
      expect(
        [for (final e in changes) (e['payload']! as Map)['quantity']],
        [2, 3, 4],
      );
      expect(current().lines.single.quantity, 4);
    },
  );

  group('undo of an add', () {
    test('of a new line takes it off', () async {
      await ticket().quickAdd(item('BUR-001'));
      final undo = await ticket().quickAdd(item('DES-003'));
      await ticket().undo(undo);
      expect([for (final l in current().lines) l.itemCode], ['BUR-001']);
      expect((await types()).last, 'LinesRemoved');
    });

    test('of a merged add puts the quantity back', () async {
      await ticket().quickAdd(item('BUR-001'));
      final undo = await ticket().quickAdd(item('BUR-001'));
      await ticket().undo(undo);
      expect(current().lines.single.quantity, 1);
      expect((await types()).last, 'LineChanged');
    });

    test('of the first add leaves the order open and empty, and the next '
        'add goes into it', () async {
      final undo = await ticket().quickAdd(item('BUR-001'));
      await ticket().undo(undo);
      final empty = current();
      expect(empty.lines, isEmpty);
      expect(empty.status, OrderStatus.open);

      await ticket().quickAdd(item('DES-003'));
      expect(current().id, empty.id);
      expect((await types()).where((t) => t == 'OrderOpened'), hasLength(1));
    });
  });

  test(
    'undo of a remove puts the line back at the end, with a new ID',
    () async {
      await ticket().quickAdd(item('BUR-001'));
      await ticket().quickAdd(item('DES-003'));
      final burger = current().lines.first;
      final undo = (await ticket().removeLine(burger.id))!;
      expect([for (final l in current().lines) l.itemCode], ['DES-003']);

      await ticket().undo(undo);

      final lines = current().lines;
      expect([for (final l in lines) l.itemCode], ['DES-003', 'BUR-001']);
      expect(lines.last.id, isNot(burger.id));
      expect(lines.last.quantity, burger.quantity);
      expect(lines.last.options, burger.options);
    },
  );

  test('the note is trimmed, and an empty one removes it', () async {
    await ticket().quickAdd(item('BUR-001'));
    await ticket().setNote('  pack sauces separately  ');
    expect(current().note, 'pack sauces separately');
    await ticket().setNote('   ');
    expect(current().note, '');
    expect((await types()).where((t) => t == 'OrderNoteSet'), hasLength(2));
  });

  test('hold: OrderHeld, then a draft with the next number', () async {
    await ticket().quickAdd(item('BUR-001'));
    final held = current();

    final number = await ticket().hold();

    expect(number, 'T1-0001');
    expect((await types()).last, 'OrderHeld');
    expect((await order(held.id)).status, OrderStatus.held);
    final draft = await settled<DraftTicket>();
    expect(draft.number, 2);
    await settled<DraftTicket>();
    expect(
      [for (final o in till.container.read(heldTakeawayOrdersProvider)) o.id],
      [held.id],
    );
    expect(events, isEmpty);
  });

  group('an order part-paid stays on the ticket', () {
    /// The order on the ticket, RM 1.00 of it paid by card.
    Future<OrderDocument> partPaid() async {
      await ticket().quickAdd(item('DES-003'));
      final split = await ticket().setSplit(
        current().id,
        SplitMode.amount,
        const [],
      );
      return await ticket().payPart(
        split.id,
        const RecordedDraft(tender: Tender.card),
        splitId: split.split!.id,
        partId: null,
        amount: const Money.sen(100),
      );
    }

    Matcher refused() => throwsA(
      isA<CommandRejected>().having(
        (refusal) => refusal.code,
        'code',
        RejectionCode.orderHasPayment.value,
      ),
    );

    test('hold is refused, and nothing is sent', () async {
      final paid = await partPaid();
      final before = (await till.outboxRows()).length;

      await expectLater(ticket().hold(), refused());

      expect(await sent(from: before), isEmpty);
      expect(current().id, paid.id);
      expect((await order(paid.id)).status, OrderStatus.open);
    });

    test('so is resuming another, which would hold it', () async {
      await ticket().quickAdd(item('BUR-001'));
      final held = current();
      await ticket().hold();
      await settled<DraftTicket>();
      final paid = await partPaid();
      final before = (await till.outboxRows()).length;

      await expectLater(ticket().resume(held.id), refused());

      expect(await sent(from: before), isEmpty);
      expect(current().id, paid.id);
      expect((await order(paid.id)).status, OrderStatus.open);
      expect((await order(held.id)).status, OrderStatus.held);
    });
  });

  group('resume', () {
    test("with lines: the ticket's order is held in the same batch", () async {
      await ticket().quickAdd(item('BUR-001'));
      final first = current();
      await ticket().hold();
      await settled<DraftTicket>();
      await ticket().quickAdd(item('DES-003'));
      final second = current();
      final before = (await till.outboxRows()).length;

      final number = await ticket().resume(first.id);

      expect(number, first.displayNumber);
      final batch = await sent(from: before);
      expect([for (final e in batch) e['type']], ['OrderHeld', 'OrderResumed']);
      expect((batch.first['payload']! as Map)['order_id'], second.id);
      expect(current().id, first.id);
      expect((await order(second.id)).status, OrderStatus.held);
      expect(events, isEmpty);
    });

    test('from a draft: only OrderResumed', () async {
      await ticket().quickAdd(item('BUR-001'));
      final first = current();
      await ticket().hold();
      await settled<DraftTicket>();
      final before = (await till.outboxRows()).length;

      await ticket().resume(first.id);

      expect(await types(from: before), ['OrderResumed']);
      expect(current().id, first.id);
    });
  });

  test('cancel: OrderCancelled with the reason and the day, then the ticket '
      'moves on', () async {
    await ticket().quickAdd(item('BUR-001'));
    final cancelled = current();

    await ticket().cancel('Duplicate order');

    final envelope = (await sent()).last;
    expect(envelope['type'], 'OrderCancelled');
    expect(envelope['payload'], {
      'order_id': cancelled.id,
      'reason': 'Duplicate order',
      'business_date': '2026-12-10',
    });
    expect(envelope['approval'], isNull);
    expect((await order(cancelled.id)).status, OrderStatus.cancelled);
    expect((await settled<DraftTicket>()).number, 2);
    expect(events, isEmpty);
  });

  test('clear: one LinesRemoved of every line; the emptied order is the '
      'next ticket after a hold', () async {
    await ticket().quickAdd(item('BUR-001'));
    await ticket().quickAdd(item('DES-003'));
    final emptied = current();
    final before = (await till.outboxRows()).length;

    await ticket().clearNew();

    final [removed] = await sent(from: before);
    expect(removed['type'], 'LinesRemoved');
    expect((removed['payload']! as Map)['line_ids'], hasLength(2));
    expect(current().lines, isEmpty);

    // Another order goes on and is held: the ticket moves back to the
    // emptied one, the till's spare.
    await ticket().resume(await _orderOf(till, catalog));
    await ticket().hold();
    final next = await settled<OrderTicket>((t) => t.order.id == emptied.id);
    expect(next.order.lines, isEmpty);
    expect(next.displayNumber, emptied.displayNumber);
  });

  test('every line command carries billAfter, and no document carries '
      'bill_differs, here or on the server', () async {
    final combo = item('COM-002');
    final side = groupByCode(catalog, 'MOD-003');
    final sauces = groupByCode(catalog, 'MOD-008');
    final truffle = sauces.options.firstWhere((o) => o.name == 'Truffle Mayo');
    await ticket().addLine(
      combo,
      ItemOptionsDraft.forNew(catalog, combo)
          .tap(side.id, side.options[1].id)
          .tap(sauces.id, truffle.id)
          .step(sauces.id, truffle.id, 1)
          .withNote('Sauce on the side, extra napkins'),
    );
    await ticket().quickAdd(item('BUR-001'));
    await ticket().quickAdd(item('BUR-001'));
    await ticket().quickAdd(item('DES-003'));
    final latte = item('DRK-002');
    await ticket().addLine(latte, ItemOptionsDraft.forNew(catalog, latte));
    await ticket().setQuantity(current().lines.last.id, 2);
    await ticket().removeLine(current().lines.last.id);

    final local = current();
    expect(
      local.bill,
      billAfter(catalog, local.type, local.lines, local.discounts),
    );
    expect(local.bill, local.serverBill);
    expect(local.flags, isEmpty);
    // The last line command's bill is the order's as it stands.
    final last = (await sent()).last;
    expect(last['type'], 'LinesRemoved');
    expect((last['payload']! as Map)['bill'], local.bill.toJson());

    await till.sync();
    final server = OrderDocument.fromJson(
      till.server.records[(RecordType.order, local.id)],
    );
    expect(server.flags, isEmpty);
    expect(server.bill, server.serverBill);
    expect(server.lines.length, local.lines.length);
    expect(server.bill, local.bill);
    expect((await order(local.id)).revision, server.revision);
  });

  test('offline: everything works here, and the orders wait to sync', () async {
    till
      ..container.listen(pendingSyncCountProvider, (_, _) {})
      ..goOffline();
    await ticket().quickAdd(item('BUR-001'));
    await ticket().hold();
    await settled<DraftTicket>();
    await ticket().quickAdd(item('DES-003'));
    await ticket().cancel('Customer changed mind');
    await settled<DraftTicket>();
    await ticket().quickAdd(item('COM-001'));

    await pumpEventQueue();
    expect(till.container.read(pendingSyncCountProvider), 3);
    expect(current().displayNumber, 'T1-0003');
    expect(till.server.batches, isEmpty);
  });

  test("a restart takes this till's open order back", () async {
    await ticket().quickAdd(item('BUR-001'));
    final open = current();

    // A new app over the same store.
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    final container = till.api.restart()
      ..listen(ticketControllerProvider(_takeaway), (_, _) {})
      ..read(signedInStaffProvider.notifier).signIn(cashier);
    for (var i = 0; i < 200; i++) {
      final ticket = container.read(ticketControllerProvider(_takeaway));
      if (ticket is OrderTicket) break;
      await pumpEventQueue();
    }
    final restored = container.read(ticketControllerProvider(_takeaway));
    expect(restored, isA<OrderTicket>());
    expect((restored as OrderTicket).order.id, open.id);
  });

  test(
    'cancelled on another till: the ticket moves on, with the news',
    () async {
      await ticket().quickAdd(item('BUR-001'));
      final gone = current();
      await till.sync();

      till.server.applyFromOtherDevice([
        OrderCancelled(
          orderId: gone.id,
          reason: 'Duplicate order',
          businessDate: '2026-12-10',
        ),
      ]);
      await till.sync();

      await settled<DraftTicket>();
      expect(events.single, isA<OrderGone>());
      expect((events.single as OrderGone).displayNumber, gone.displayNumber);
    },
  );

  test('a refused change stores nothing', () async {
    final undo = await ticket().quickAdd(item('BUR-001'));
    final open = current();
    await ticket().hold();
    await settled<DraftTicket>();
    final held = await order(open.id);
    final before = (await till.outboxRows()).length;

    // Undo after the hold: a line taken off a held order.
    await expectLater(
      ticket().undo(undo),
      throwsA(
        isA<CommandRejected>().having((r) => r.code, 'code', 'order_not_open'),
      ),
    );

    expect(await till.outboxRows(), hasLength(before));
    final after = await order(open.id);
    expect(after.revision, held.revision);
    expect(after.lines, hasLength(1));
    // The queue goes on after a refusal.
    await ticket().quickAdd(item('DES-003'));
    expect(current().lines.single.itemCode, 'DES-003');
  });
}

/// Opens an order of one Classic Beef Burger on this till, off the ticket,
/// holds it unless not [hold] (as another till could have), and gives its
/// ID.
Future<String> _orderOf(Till till, Catalog catalog, {bool hold = true}) async {
  final orderId = newId();
  final burger = itemByCode(catalog, 'BUR-001');
  final line = NewLine(
    lineId: newId(),
    itemId: burger.id,
    itemCode: burger.code,
    categoryId: burger.categoryId,
    name: burger.name,
    itemPrice: Money.sen(burger.price),
    quantity: 1,
  );
  await till.outbox.submit([
    OrderOpened(
      orderId: orderId,
      orderType: OrderType.takeaway,
      number: await nextOrderNumber(till.db, '2026-12-10'),
      businessDate: '2026-12-10',
    ),
    LinesAdded(
      orderId: orderId,
      lines: [line],
      bill: billAfter(catalog, OrderType.takeaway, [
        line.toOrderLine(),
      ], const []),
    ),
    if (hold) OrderHeld(orderId: orderId),
  ], staffId: cashierId);
  return orderId;
}

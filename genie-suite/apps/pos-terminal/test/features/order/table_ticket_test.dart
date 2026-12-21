import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/till.dart';

/// A table's ticket (slice T9 calls 5–14) on a till against the fake
/// server, with Hungry House's menu and floor: every action is a command
/// applied here at once, and the server agrees once synced.
void main() {
  final catalog = hungryHouseCatalog();
  api.CatalogItemResource item(String code) => itemByCode(catalog, code);
  const takeaway = TakeawayTicket();
  final t3 = TableTicket(tableIdOf('T3'));
  final t5 = TableTicket(tableIdOf('T5'));
  const manager = Approval(approverId: managerId);
  const wrongItem = ReasonChoice(id: 'wrong', label: 'Wrong item entered');

  late Till till;

  TicketController ticket(TicketSource source) =>
      till.container.read(ticketControllerProvider(source).notifier);
  Ticket shown(TicketSource source) =>
      till.container.read(ticketControllerProvider(source));

  Future<T> settled<T extends Ticket>(
    TicketSource source, [
    bool Function(T)? done,
  ]) async {
    for (var i = 0; i < 200; i++) {
      final state = shown(source);
      if (state is T && (done == null || done(state))) return state;
      await pumpEventQueue();
    }
    throw StateError('The ticket never settled on $T: ${shown(source)}.');
  }

  OrderDocument current(TicketSource source) =>
      (shown(source) as OrderTicket).order;

  Future<OrderDocument> order(String id) async =>
      (await till.records.read(RecordRef(RecordType.order, id)))!
          as OrderDocument;

  Future<FloorTableView> floorTable(String name) async {
    await pumpEventQueue();
    return till.container.read(floorViewProvider)!.table(tableIdOf(name))!;
  }

  /// Syncs, and checks the server took every command as the tablet applied
  /// it: no flags, the same document on both.
  Future<void> agrees(String orderId) async {
    await till.sync();
    expect(await till.pending(), isEmpty);
    final local = await till.orderDocument(orderId);
    final server = till.server.records[(RecordType.order, orderId)];
    expect(local, server);
    expect(local!['flags'], isEmpty);
  }

  setUp(() async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    till.container
      ..listen(ticketControllerProvider(takeaway), (_, _) {})
      ..listen(ticketControllerProvider(t3), (_, _) {})
      ..listen(ticketControllerProvider(t5), (_, _) {})
      ..listen(floorViewProvider, (_, _) {});
    await till.pairAndSync();
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
    await settled<DraftTicket>(takeaway);
    await settled<DraftTicket>(t3);
  });

  tearDown(() => till.container.dispose());

  test("a free table's draft names the table", () async {
    final draft = await settled<DraftTicket>(t3);
    expect(draft.tableId, t3.tableId);
    expect(draft.isEmpty, isTrue);
    expect((await floorTable('T3')).state, TableState.free);
  });

  test("a free table's first item opens a dine-in order at the table, its "
      'seats the guests, the service charge on the bill', () async {
    await ticket(t3).quickAdd(item('BUR-001'));

    final opened = current(t3);
    expect(opened.type, OrderType.dineIn);
    expect(opened.tableId, t3.tableId);
    expect(opened.guests, seatsOf('T3'));
    expect(opened.seatedAt, isNotNull);
    expect(opened.bill.serviceCharge.isPositive, isTrue);
    expect(shown(t3).tableId, t3.tableId);
    expect(await settled<DraftTicket>(takeaway), isA<DraftTicket>());
    expect((await floorTable('T3')).state, TableState.seated);
    await agrees(opened.id);
  });

  test('send makes one round of every unsent line', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await ticket(t3).quickAdd(item('BUR-001'));
    await ticket(t3).quickAdd(item('COM-002'));

    expect(await ticket(t3).send(), 3);

    final sent = current(t3);
    expect(sent.rounds, hasLength(1));
    expect(sent.rounds.single.sentAt.isAtSameMomentAs(till.now), isTrue);
    expect(
      [for (final l in sent.lines) l.status],
      [LineStatus.sent, LineStatus.sent],
    );
    expect({for (final l in sent.lines) l.roundId}, {sent.rounds.single.id});
    expect(shown(t3).unsent, isEmpty);
    expect(shown(t3).anySent, isTrue);
    expect(await ticket(t3).send(), 0);
    expect(current(t3).rounds, hasLength(1));
    await agrees(sent.id);
  });

  test('an item added after a send is a new unsent line', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await ticket(t3).send();
    await ticket(t3).quickAdd(item('BUR-001'));

    final after = current(t3);
    expect(
      [for (final l in after.lines) (l.status, l.quantity)],
      [(LineStatus.sent, 1), (LineStatus.unsent, 1)],
    );
    expect(shown(t3).unsent, hasLength(1));
    await agrees(after.id);
  });

  test('a takeaway flag on a sent and an unsent line drops their service '
      'charge', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await ticket(t3).send();
    await ticket(t3).quickAdd(item('COM-002'));
    final before = current(t3);

    await ticket(t3)
        .setTakeaway([for (final l in before.lines) l.id], takeaway: true);

    final after = current(t3);
    expect([for (final l in after.lines) l.takeaway], [true, true]);
    expect(after.bill.serviceCharge, Money.zero);
    expect(after.bill.total < before.bill.total, isTrue);
    await agrees(after.id);

    await ticket(t3).setAllTakeaway(takeaway: false);
    expect([for (final l in current(t3).lines) l.takeaway], [false, false]);
    expect(current(t3).bill, before.bill);
    await agrees(after.id);
  });

  test('a sent line voided with a manager approval leaves the ticket and the '
      'bill', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await ticket(t3).quickAdd(item('COM-002'));
    await ticket(t3).send();
    final sent = current(t3);
    final voided = sent.lines.first;

    await ticket(t3).voidLine(voided.id, wrongItem, manager);

    final after = current(t3);
    expect(after.line(voided.id)!.status, LineStatus.voided);
    expect(after.line(voided.id)!.voidReason, 'Wrong item entered');
    expect([for (final l in shown(t3).lines) l.id], [sent.lines.last.id]);
    expect(shown(t3).itemCount, 1);
    expect(after.bill.total < sent.bill.total, isTrue);
    await agrees(after.id);
  });

  test('an unsent line cannot be voided: it is removed', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    final line = current(t3).lines.single;
    await expectLater(
      ticket(t3).voidLine(line.id, wrongItem, manager),
      throwsA(
        isA<CommandRejected>().having(
          (r) => r.code,
          'code',
          RejectionCode.lineNotSent.value,
        ),
      ),
    );
  });

  test('a printed bill shows Bill until an item is added', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await ticket(t3).send();
    await ticket(t3).printBill();

    expect(current(t3).billPrintedAt, isNotNull);
    expect((await floorTable('T3')).state, TableState.billed);

    await ticket(t3).quickAdd(item('COM-002'));
    expect(current(t3).billPrintedAt, isNull);
    expect((await floorTable('T3')).state, TableState.seated);
    await agrees(current(t3).id);
  });

  test('voiding the order with a manager approval frees the table', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await ticket(t3).send();
    final orderId = current(t3).id;

    await ticket(t3).voidOrder(wrongItem, manager);

    expect((await order(orderId)).status, OrderStatus.voided);
    expect(await settled<DraftTicket>(t3), isA<DraftTicket>());
    expect((await floorTable('T3')).state, TableState.free);
    await agrees(orderId);
  });

  test('cancelling with nothing sent frees the table', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    final orderId = current(t3).id;
    expect(shown(t3).anySent, isFalse);

    await ticket(t3).cancel('Customer changed mind');

    expect((await order(orderId)).status, OrderStatus.cancelled);
    expect(await settled<DraftTicket>(t3), isA<DraftTicket>());
    expect((await floorTable('T3')).state, TableState.free);
    await agrees(orderId);
  });

  test('clearing the last new item of a table that sent nothing cancels the '
      'order', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await ticket(t3).quickAdd(item('COM-002'));
    final orderId = current(t3).id;

    await ticket(t3).clearNew();

    final cleared = await order(orderId);
    expect(cleared.status, OrderStatus.cancelled);
    expect(cleared.cancelReason, TicketController.clearedBeforeSending);
    expect(cleared.cancelReason, 'Cleared before sending');
    expect(await settled<DraftTicket>(t3), isA<DraftTicket>());
    expect((await floorTable('T3')).state, TableState.free);
    await agrees(orderId);
  });

  test('removing the last line of a table that sent nothing cancels the '
      'order, with no Undo', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    final order0 = current(t3);

    final undo = await ticket(t3).removeLine(order0.lines.single.id);

    expect(undo, isNull);
    expect((await order(order0.id)).status, OrderStatus.cancelled);
    expect(await settled<DraftTicket>(t3), isA<DraftTicket>());
  });

  test('clearing new items after a send keeps the order', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await ticket(t3).send();
    await ticket(t3).quickAdd(item('COM-002'));

    await ticket(t3).clearNew();

    expect(current(t3).status, OrderStatus.open);
    expect(shown(t3).lines, hasLength(1));
    await agrees(current(t3).id);
  });

  test('a table order is not held', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await expectLater(
      ticket(t3).hold(),
      throwsA(
        isA<CommandRejected>().having(
          (r) => r.code,
          'code',
          RejectionCode.orderAtTable.value,
        ),
      ),
    );
    expect(current(t3).status, OrderStatus.open);
  });

  test("a table's actions are refused on the takeaway ticket, and seatAt on "
      "a table's", () async {
    expect(ticket(takeaway).send, throwsStateError);
    expect(ticket(takeaway).printBill, throwsStateError);
    expect(() => ticket(t3).seatAt(t5.tableId), throwsStateError);
  });

  test("seating the takeaway ticket's order keeps its ID and number, and the "
      'takeaway ticket moves on to the next number', () async {
    await ticket(takeaway).quickAdd(item('BUR-001'));
    final before = current(takeaway);
    expect(before.displayNumber, 'T1-0001');

    final seated = await ticket(takeaway).seatAt(t5.tableId);

    expect(seated!.id, before.id);
    expect(seated.displayNumber, 'T1-0001');
    expect(seated.type, OrderType.dineIn);
    expect(seated.tableId, t5.tableId);
    expect(seated.guests, seatsOf('T5'));
    expect(seated.bill.serviceCharge.isPositive, isTrue);
    final next = await settled<DraftTicket>(takeaway);
    expect(next.displayNumber, 'T1-0002');
    expect((await settled<OrderTicket>(t5)).order.id, before.id);
    await agrees(before.id);
  });

  test('seatAt with nothing on the takeaway ticket sends nothing', () async {
    expect(await ticket(takeaway).seatAt(t5.tableId), isNull);
    expect(await till.pending(), isEmpty);
  });

  test("the takeaway ticket never shows a table's order", () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    await pumpEventQueue();
    final draft = await settled<DraftTicket>(takeaway);
    expect(draft.displayNumber, 'T1-0002');
    expect(current(t3).displayNumber, 'T1-0001');
  });

  test('paying the table bill frees the table', () async {
    await ticket(t3).quickAdd(item('BUR-001'));
    final orderId = current(t3).id;
    final paid = await ticket(t3)
        .pay(orderId, const RecordedDraft(tender: Tender.card));
    expect(paid.status, OrderStatus.completed);
    expect(paid.lines.single.status, LineStatus.sent);
    expect(await settled<DraftTicket>(t3), isA<DraftTicket>());
    expect((await floorTable('T3')).state, TableState.free);
    await agrees(orderId);
  });
}

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/table_actions.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_members.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/till.dart';

const _farah = LinkMember(farahId);
const _other = LinkMember(namelessId);
const _saved = CaptureMember(
  MemberDetails(
    phone: '+60171112222',
    firstName: 'Kamal',
    email: 'kamal@example.test',
    sms: true,
    emailConsent: false,
    whatsapp: true,
  ),
);

/// The order's member (slice T11 calls 12–18) on a till against the fake
/// server: a command applied here at once, and the server agrees once
/// synced.
void main() {
  final catalog = hungryHouseCatalog();
  api.CatalogItemResource item(String code) => itemByCode(catalog, code);
  const takeaway = TakeawayTicket();
  final t3 = TableTicket(tableIdOf('T3'));
  final t5 = TableTicket(tableIdOf('T5'));

  late Till till;

  TicketController ticket(TicketSource source) =>
      till.container.read(ticketControllerProvider(source).notifier);
  Ticket shown(TicketSource source) =>
      till.container.read(ticketControllerProvider(source));

  Future<T> settled<T extends Ticket>(
    TicketSource source, [
    bool Function(T)? done,
  ]) async {
    // What was just done reaches the ticket through the store's streams.
    await pumpEventQueue();
    for (var i = 0; i < 200; i++) {
      final state = shown(source);
      if (state is T && (done == null || done(state))) return state;
      await pumpEventQueue();
    }
    throw StateError('The ticket never settled on $T: ${shown(source)}.');
  }

  OrderDocument current(TicketSource source) =>
      (shown(source) as OrderTicket).order;

  Future<List<Map<String, Object?>>> sent() async => [
    for (final row in await till.outboxRows())
      jsonDecode(row.envelope) as Map<String, Object?>,
  ];
  Future<List<String>> types() async => [
    for (final envelope in await sent()) envelope['type']! as String,
  ];
  Future<List<String>> memberTypes() async => [
    for (final type in await types())
      if (type.startsWith('Member')) type,
  ];

  Future<Map<String, Object?>> agrees(String orderId) async {
    await till.sync();
    expect(await till.pending(), isEmpty);
    final local = await till.orderDocument(orderId);
    expect(local, till.server.records[(RecordType.order, orderId)]);
    expect(local!['flags'], isEmpty);
    return local;
  }

  Object? memberIdIn(Map<String, Object?> document) =>
      (document['member'] as Map?)?['member_id'];

  Future<void> signIn() async {
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
  }

  setUp(() async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    till.container
      ..listen(ticketControllerProvider(takeaway), (_, _) {})
      ..listen(ticketControllerProvider(t3), (_, _) {})
      ..listen(ticketControllerProvider(t5), (_, _) {})
      ..listen(floorViewProvider, (_, _) {});
    await till.pairAndSync();
    await signIn();
    await settled<DraftTicket>(takeaway);
    await settled<DraftTicket>(t3);
  });

  group("a draft's member", () {
    for (final (name, source) in [('takeaway', takeaway), ('a table', t3)]) {
      test('on $name is sent last with the first item', () async {
        await ticket(source).setNote('No ice');
        await ticket(source).setMember(_farah);
        expect(
          (await settled<DraftTicket>(source)).member,
          const LinkedTicketMember(farahId),
        );
        expect(await types(), isEmpty);

        await ticket(source).quickAdd(item('BUR-001'));

        expect(await types(), [
          'OrderOpened',
          'LinesAdded',
          'OrderNoteSet',
          'MemberLinked',
        ]);
        expect(current(source).member!.memberId, farahId);
        expect(memberIdIn(await agrees(current(source).id)), farahId);
      });
    }

    test('is not carried to the next order', () async {
      await ticket(takeaway).setMember(_farah);
      await ticket(takeaway).quickAdd(item('BUR-001'));
      await ticket(takeaway).hold();
      expect((await settled<DraftTicket>(takeaway)).member, isNull);
      await ticket(takeaway).quickAdd(item('BUR-001'));
      expect(current(takeaway).member, isNull);
    });

    test('can be a saved number', () async {
      await ticket(takeaway).setMember(_saved);
      expect(
        (await settled<DraftTicket>(takeaway)).member,
        const SavedNumber(),
      );
      await ticket(takeaway).quickAdd(item('BUR-001'));
      expect(await memberTypes(), ['MemberCaptured']);
      expect(current(takeaway).member!.captured, isTrue);
    });

    test('is removed and undone, also once the first item is on', () async {
      await ticket(takeaway).setMember(_farah);
      var undo = await ticket(takeaway).removeMember();
      expect((await settled<DraftTicket>(takeaway)).member, isNull);
      await ticket(takeaway).undo(undo!);
      expect(
        (await settled<DraftTicket>(takeaway)).member,
        const LinkedTicketMember(farahId),
      );

      undo = await ticket(takeaway).removeMember();
      await ticket(takeaway).quickAdd(item('BUR-001'));
      expect(await memberTypes(), isEmpty);
      await ticket(takeaway).undo(undo!);
      expect(current(takeaway).member!.memberId, farahId);
    });

    test('goes when another till opens the table first', () async {
      await ticket(t3).setMember(_farah);
      final theirs = newId();
      final burger = item('BUR-001');
      final line = NewLine(
        lineId: newId(),
        itemId: burger.id,
        itemCode: burger.code,
        categoryId: burger.categoryId,
        name: burger.name,
        itemPrice: Money.sen(burger.price),
        quantity: 1,
      );
      till.server.applyFromOtherDevice([
        OrderOpened(
          orderId: theirs,
          orderType: OrderType.dineIn,
          number: 9,
          businessDate: '2026-12-10',
          tableId: t3.tableId,
          guests: 2,
        ),
        LinesAdded(
          orderId: theirs,
          lines: [line],
          bill: billAfter(catalog, OrderType.dineIn, [
            line.toOrderLine(),
          ], const []),
        ),
      ]);
      await till.sync();
      expect((await settled<OrderTicket>(t3)).order.member, isNull);

      till.server.applyFromOtherDevice([
        OrderCancelled(
          orderId: theirs,
          reason: 'Left',
          businessDate: '2026-12-10',
        ),
      ]);
      await till.sync();
      expect((await settled<DraftTicket>(t3)).member, isNull);
    });

    test('goes, with the names known, when the tablet is unpaired', () async {
      till.container
          .read(knownMembersProvider.notifier)
          .remember(
            const MemberProfile(
              memberId: farahId,
              firstName: 'Farah Z.',
              tier: 'Gold',
              points: 1,
              pointsOne: 'pt',
              pointsMany: 'pts',
            ),
          );
      await ticket(takeaway).setMember(_farah);
      expect(till.container.read(knownMembersProvider), hasLength(1));

      await till.container.read(deviceSessionProvider.notifier).unpair();
      for (var i = 0; i < 20; i++) {
        await pumpEventQueue();
      }

      expect(till.container.read(knownMembersProvider), isEmpty);
      await till.pair();
      await till.sync();
      await signIn();
      expect((await settled<DraftTicket>(takeaway)).member, isNull);
    });

    test('goes, with the names known, when the business day closes', () async {
      till.container
          .read(knownMembersProvider.notifier)
          .remember(
            const MemberProfile(
              memberId: farahId,
              firstName: 'Farah Z.',
              tier: 'Gold',
              points: 1,
              pointsOne: 'pt',
              pointsMany: 'pts',
            ),
          );
      await ticket(takeaway).setMember(_farah);
      await till.sync();
      expect(till.container.read(knownMembersProvider), hasLength(1));
      expect(shown(takeaway).member, isNotNull);

      Future<void> day(String status) async {
        till.server.edit(
          RecordType.businessDay,
          businessDayId(syncOutletId, '2026-12-10'),
          (day) => {...day, 'status': status},
        );
        await till.sync();
      }

      await day('closed');
      await settled<NoTicket>(takeaway);
      expect(till.container.read(knownMembersProvider), isEmpty);

      await day('open');
      expect((await settled<DraftTicket>(takeaway)).member, isNull);
    });
  });

  group("an open order's member", () {
    late String id;

    setUp(() async {
      await ticket(takeaway).quickAdd(item('BUR-001'));
      id = current(takeaway).id;
    });

    test('is linked, changed and removed, the bill the same', () async {
      final bill = current(takeaway).bill;
      await ticket(takeaway).setMember(_farah, orderId: id);
      expect(current(takeaway).member!.memberId, farahId);
      await ticket(takeaway).setMember(_other, orderId: id);
      expect(current(takeaway).member!.memberId, namelessId);
      final undo = await ticket(takeaway).removeMember(orderId: id);
      expect(current(takeaway).member, isNull);
      expect(current(takeaway).bill, bill);
      await ticket(takeaway).undo(undo!);
      expect(await memberTypes(), [
        'MemberLinked',
        'MemberLinked',
        'MemberUnlinked',
        'MemberLinked',
      ]);
      expect(memberIdIn(await agrees(id)), namelessId);
    });

    test('linked again sends nothing', () async {
      await ticket(takeaway).setMember(_farah);
      await ticket(takeaway).setMember(_farah);
      expect(await memberTypes(), ['MemberLinked']);
    });

    test('an Undo leaves the member another took meanwhile', () async {
      await ticket(takeaway).setMember(_farah);
      final undo = await ticket(takeaway).removeMember();
      await ticket(takeaway).setMember(_other);
      await ticket(takeaway).undo(undo!);
      expect(current(takeaway).member!.memberId, namelessId);
    });

    test(
      'a saved number has no Undo, and a found member replaces it',
      () async {
        await ticket(takeaway).setMember(_saved);
        expect(await ticket(takeaway).removeMember(), isNull);
        expect(current(takeaway).member, isNull);

        await ticket(takeaway).setMember(_saved);
        await ticket(takeaway).setMember(_farah);
        expect(current(takeaway).member!.captured, isFalse);
        expect(memberIdIn(await agrees(id)), farahId);
      },
    );

    test('removing none is done, and sends nothing', () async {
      expect(await ticket(takeaway).removeMember(), isNull);
      expect(await memberTypes(), isEmpty);
    });

    test('is kept while held', () async {
      await ticket(takeaway).setMember(_farah);
      await ticket(takeaway).hold();
      await settled<DraftTicket>(takeaway);
      await ticket(takeaway).resume(id);
      expect(current(takeaway).member!.memberId, farahId);
      await ticket(takeaway).removeMember();
      expect(memberIdIn(await agrees(id)), isNull);
    });

    test('changes on a split bill with a part paid', () async {
      await ticket(takeaway).setMember(_farah);
      final order = current(takeaway);
      final split = await ticket(takeaway).setSplit(id, SplitMode.equal, [
        for (final amount in SplitCalculator.equally(order.bill.total, 2))
          SplitPart(id: newId(), amount: amount, lines: const [], bill: null),
      ]);
      await ticket(takeaway).payPart(
        id,
        const RecordedDraft(tender: Tender.card, approvalCode: 'A10422'),
        splitId: split.split!.id,
        partId: split.split!.parts.first.id,
        amount: split.split!.parts.first.amount,
      );
      await ticket(takeaway).setMember(_other, orderId: id);

      final document = await agrees(id);
      expect(memberIdIn(document), namelessId);
      expect(document['split'], isNotNull);
      expect(document['payments'], hasLength(1));
    });

    test("follows another till's link, and the last command wins", () async {
      await till.sync();
      till.server.applyFromOtherDevice([
        MemberLinked(orderId: id, memberId: farahId),
      ]);
      await till.sync();
      final ticketNow = await settled<OrderTicket>(
        takeaway,
        (t) => t.order.member != null,
      );
      expect(ticketNow.member, const LinkedTicketMember(farahId));

      await ticket(takeaway).setMember(_other);
      expect(memberIdIn(await agrees(id)), namelessId);
    });

    test('removed here after another till removed it counts as done', () async {
      await ticket(takeaway).setMember(_farah);
      await till.sync();
      till.server.applyFromOtherDevice([MemberUnlinked(orderId: id)]);
      await ticket(takeaway).removeMember();
      await till.sync();
      expect(await till.pending(), isEmpty);
      expect((await settled<OrderTicket>(takeaway)).order.member, isNull);
      expect(memberIdIn(till.server.records[(RecordType.order, id)]!), isNull);
    });

    test('is there after a restart, with the name forgotten', () async {
      await ticket(takeaway).setMember(_farah);
      final cashier = till.container.read(signedInStaffProvider)!;
      final again = till.api.restart()
        ..listen(ticketControllerProvider(takeaway), (_, _) {})
        ..read(signedInStaffProvider.notifier).signIn(cashier);
      for (var i = 0; i < 200; i++) {
        if (again.read(ticketControllerProvider(takeaway)) is OrderTicket) {
          break;
        }
        await pumpEventQueue();
      }
      expect(
        again.read(ticketControllerProvider(takeaway)).member,
        const LinkedTicketMember(farahId),
      );
      expect(again.read(knownMembersProvider), isEmpty);
    });
  });

  group('at a table', () {
    Future<String> seat(TicketSource source) async {
      await ticket(source).quickAdd(item('BUR-001'));
      return current(source).id;
    }

    TableActions actions() =>
        till.container.read(tableActionsProvider.notifier);

    test('the member moves with the order', () async {
      final id = await seat(t3);
      await ticket(t3).setMember(_farah);
      await actions().move(orderId: id, tableId: t5.tableId);
      await settled<OrderTicket>(t5);
      expect(current(t5).member!.memberId, farahId);
      expect(memberIdIn(await agrees(id)), farahId);
    });

    for (final (what, target, source, left) in [
      ("the target's member stays", _farah, _other, farahId),
      ("the source's comes to a target with none", null, _other, namelessId),
    ]) {
      test('merged: $what', () async {
        final into = await seat(t3);
        final from = await seat(t5);
        if (target != null) await ticket(t3).setMember(target);
        await ticket(t5).setMember(source);
        await actions().merge(sourceOrderId: from, targetOrderId: into);

        expect(memberIdIn(await agrees(into)), left);
        expect(memberIdIn((await till.orderDocument(from))!), isNull);
      });
    }
  });

  group("a saved number's details", () {
    /// Every envelope still on the tablet, sent or not.
    Future<String> stored() async =>
        (await till.outboxRows()).map((row) => row.envelope).join();

    const private = ['171112222', 'Kamal', 'kamal@example.test'];

    setUp(() async {
      await ticket(takeaway).quickAdd(item('BUR-001'));
      await ticket(takeaway).setMember(_saved);
      expect(await stored(), allOf(private.map(contains).toList()));
      expect(
        jsonEncode(await till.orderDocument(current(takeaway).id)),
        allOf([for (final p in private) isNot(contains(p))]),
      );
    });

    test('leave the tablet once the server has them', () async {
      await till.sync();
      expect(
        till.server.batches.last.toString(),
        allOf(private.map(contains).toList()),
      );
      expect(
        await stored(),
        allOf([for (final p in private) isNot(contains(p))]),
      );
    });

    test('leave it once refused', () async {
      till.server.membersOffered = false;
      await till.sync();
      expect(
        await stored(),
        allOf([for (final p in private) isNot(contains(p))]),
      );
    });
  });

  group('a Tenant without the CDP', () {
    setUp(() async {
      till.server.membersOffered = false;
      await till.container.read(deviceRepositoryProvider).refresh();
      await pumpEventQueue();
    });

    test('has no members', () {
      expect(till.container.read(membersOnProvider), isFalse);
    });

    test("leaves a draft's member out, and keeps the item", () async {
      await ticket(takeaway).setMember(_farah);
      await ticket(takeaway).quickAdd(item('BUR-001'));
      expect(await types(), ['OrderOpened', 'LinesAdded']);
      await agrees(current(takeaway).id);
    });

    test("refuses an order's", () async {
      await ticket(takeaway).quickAdd(item('BUR-001'));
      await expectLater(
        ticket(takeaway).setMember(_farah),
        throwsA(
          isA<CommandRejected>().having(
            (r) => r.reason,
            'reason',
            RejectionCode.membersNotOffered,
          ),
        ),
      );
    });
  });
}

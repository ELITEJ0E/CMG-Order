import 'dart:async';
import 'dart:convert';

import 'package:flutter/rendering.dart' show RenderParagraph;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/approval_card.dart';
import 'package:pos_terminal/core/widgets/pin_pad.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_bill.dart';
import 'package:pos_terminal/features/checkout/ui/discounts_sheet.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/members/ui/find_member_dialog.dart';
import 'package:pos_terminal/features/members/ui/member_row.dart';
import 'package:pos_terminal/features/members/ui/member_sign_up.dart';
import 'package:pos_terminal/features/members/ui/member_words.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_http.dart';
import '../../helpers/fake_members.dart';
import '../../helpers/member_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/training.dart';

const _takeaway = TakeawayTicket();

/// A number with no member.
const _newDigits = '171112222';

MemberProfile _profile({
  String? name = 'Farah Z.',
  String? tier = 'Gold',
  int points = 2480,
  String many = 'pts',
}) => MemberProfile(
  memberId: farahId,
  firstName: name,
  tier: tier,
  points: points,
  pointsOne: 'pt',
  pointsMany: many,
);

/// [line] shows all its text.
void _expectWhole(WidgetTester tester, Finder line) {
  final paragraph = tester.renderObject<RenderParagraph>(
    find.descendant(of: line, matching: find.byType(RichText)),
  );
  expect(paragraph.didExceedMaxLines, isFalse);
}

void main() {
  late FakeMembers members;

  setUp(() => members = FakeMembers());

  Ticket ticket(ProviderContainer container) =>
      container.read(ticketControllerProvider(_takeaway));

  Future<List<Map<String, Object?>>> memberCommands(
    ProviderContainer container,
  ) async => [
    for (final row in await container.read(outboxStoreProvider).pending())
      if (jsonDecode(row.envelope) case final Map<String, Object?> envelope
          when (envelope['type']! as String).startsWith('Member'))
        envelope,
  ];

  PosButton button(WidgetTester tester, String label) =>
      tester.widget(find.widgetWithText(PosButton, label).last);

  Future<void> consent(WidgetTester tester, String channel) async {
    await tester.tap(inFinder(channel).last);
    await tester.pumpAndSettle();
  }

  Finder field(int index) => find
      .descendant(
        of: find.byType(MemberSignUp),
        matching: find.byType(EditableText),
      )
      .at(index);

  /// Find member at the sign-up of [_newDigits].
  Future<void> openSignUp(WidgetTester tester) async {
    await searchMember(tester, _newDigits);
    await tapInFinder(tester, 'Create and link member');
    expect(find.byType(MemberSignUp), findsOne);
  }

  group('found', () {
    testWidgets('shown first, then linked', (tester) async {
      final container = await pumpMemberOrder(tester, members);
      expect(inMemberRow('Add member'), findsOne);

      await openFindMember(tester);
      expect(inFinder('12 345 6789'), findsOne, reason: 'the placeholder');
      await typeNumber(tester, '0$farahDigits');
      expect(inFinder('12 318 4417'), findsOne);
      await tapInFinder(tester, 'Find member');

      expect(members.lookups.single.uri.queryParameters['phone'], farahPhone);
      expect(inFinder('Farah Z.'), findsOne);
      expect(inFinder('FZ'), findsOne);
      expect(inFinder('Gold'), findsOne);
      expect(inFinder('+60 12 318 4417, 2,480 pts'), findsOne);
      expect(ticket(container).member, isNull, reason: 'not linked yet');

      await tapInFinder(tester, 'Link member');
      expect(find.byType(FindMemberDialog), findsNothing);
      expect(find.text('Farah Z. added (Gold)'), findsOne);
      expect(inMemberRow('Farah Z.'), findsOne);
      expect(inMemberRow('Gold'), findsOne);
      expect(inMemberRow('2,480 pts'), findsOne);
      expect(ticket(container).member, const LinkedTicketMember(farahId));
    });

    testWidgets('a member with no name or tier', (tester) async {
      await pumpMemberOrder(tester, members);
      await linkMember(tester, '199998888');
      expect(find.text('Member added'), findsOne);
      expect(inMemberRow('Member'), findsOne);
      expect(inMemberRow('2,480 pts'), findsOne);
    });

    testWidgets('no points when the programme is not at the till', (
      tester,
    ) async {
      members.programme = programmeJson(channels: ['mini_program']);
      await pumpMemberOrder(tester, members);
      await searchMember(tester, farahDigits);
      expect(inFinder('+60 12 318 4417'), findsOne);
      await tapInFinder(tester, 'Link member');
      expect(inMemberRow('Change'), findsOne);
      expect(find.textContaining('pts'), findsNothing);
    });

    testWidgets('a key press takes the member away', (tester) async {
      await pumpMemberOrder(tester, members);
      await searchMember(tester, farahDigits);
      await tester.tap(find.byIcon(LucideIcons.delete));
      await tester.pumpAndSettle();
      expect(inFinder('Farah Z.'), findsNothing);
      expect(inFinder('12 318 441'), findsOne);
      expect(inFinder('Link member'), findsNothing);
    });

    testWidgets('on an empty ticket: sent with the first item', (tester) async {
      final container = await pumpMemberOrder(tester, members, filled: false);
      await linkMember(tester, farahDigits);
      expect(inMemberRow('Farah Z.'), findsOne);
      expect(ticket(container), isA<DraftTicket>());
      expect(await memberCommands(container), isEmpty);
    });
  });

  group('not searched', () {
    for (final (what, digits, said) in [
      ('none', '', 'Enter the full mobile number'),
      ('a short number', '12345', 'Enter the full mobile number'),
      ('a landline', '323456789', "That isn't a Malaysian mobile number"),
    ]) {
      testWidgets(what, (tester) async {
        await pumpMemberOrder(tester, members);
        await searchMember(tester, digits);
        expect(inFinder(said), findsOne);
        expect(members.lookups, isEmpty);
        expect(button(tester, 'Find member').onPressed, isNotNull);

        await typeNumber(tester, '1');
        expect(inFinder(said), findsNothing);
      });
    }

    testWidgets('offline: the number is saved, with its consent', (
      tester,
    ) async {
      final container = await pumpMemberOrder(
        tester,
        members,
        connection: ConnectionOffline(since: testNow),
      );
      await searchMember(tester, _newDigits);
      expect(members.lookups, isEmpty);
      expect(inFinder("Can't look up members now"), findsOne);
      expect(inFinder('Cancel'), findsNothing);

      await tapInFinder(tester, 'Save number');
      expect(inFinder('The member is added once the order is paid'), findsOne);
      await tester.enterText(field(0), ' Kamal ');
      await consent(tester, 'SMS');
      await tapInFinder(tester, 'Save to order');

      expect(find.byType(FindMemberDialog), findsNothing);
      expect(members.signUps, isEmpty);
      expect(find.text('Number saved on the order'), findsOne);
      expect(inMemberRow('Number saved'), findsOne);
      expect(inMemberRow('Added once paid'), findsOne);
      expect(inMemberRow('Change'), findsOne);
      final [captured] = await memberCommands(container);
      expect(captured['type'], 'MemberCaptured');
      expect(captured['payload'], containsPair('phone', '+60$_newDigits'));
      expect(captured['payload'], containsPair('first_name', 'Kamal'));
      expect(captured['payload'], containsPair('email', null));
      expect(
        captured['payload'],
        containsPair('consent', {
          'sms': false,
          'email': true,
          'whatsapp': true,
        }),
      );
    });
  });

  group('not answered', () {
    testWidgets('503: Try again finds them', (tester) async {
      members.instead.add((_) => problemBody(503, 'cdp_unavailable'));
      await pumpMemberOrder(tester, members);
      await searchMember(tester, farahDigits);
      expect(inFinder('Save number'), findsOne);

      await tapInFinder(tester, 'Try again');
      expect(inFinder('Farah Z.'), findsOne);
      expect(inFinder('Cancel'), findsOne);
      expect(members.lookups, hasLength(2));
    });

    testWidgets('429', (tester) async {
      members.instead.add((_) => problemBody(429, 'too_many_requests'));
      await pumpMemberOrder(tester, members);
      await searchMember(tester, farahDigits);
      expect(inFinder('Too many searches. Wait a moment.'), findsOne);
    });

    testWidgets("422: the CDP's own refusal", (tester) async {
      members.instead.add((_) => problemBody(422, 'invalid_phone'));
      await pumpMemberOrder(tester, members);
      await searchMember(tester, farahDigits);
      expect(inFinder("That isn't a Malaysian mobile number"), findsOne);
    });

    testWidgets('closed mid-search: at once, the call dropped', (tester) async {
      final gate = members.gate = Completer<void>();
      final container = await pumpMemberOrder(tester, members);
      await searchMember(tester, farahDigits);
      expect(inFinder('Finding…'), findsOne);
      expect(button(tester, 'Finding…').onPressed, isNull);
      expect(tester.widget<PinKeypad>(find.byType(PinKeypad)).enabled, isFalse);

      await tapInFinder(tester, 'Cancel');
      expect(find.byType(FindMemberDialog), findsNothing);
      expect(members.cancelled, greaterThanOrEqualTo(1));
      gate.complete();
      await settleCall(tester);
      expect(ticket(container).member, isNull);
      expect(tester.takeException(), isNull);
    });

    testWidgets('403: the Tenant has no members', (tester) async {
      members.instead.add((_) => problemBody(403, 'cdp_not_entitled'));
      await pumpMemberOrder(tester, members);
      await searchMember(tester, farahDigits);
      expect(find.byType(FindMemberDialog), findsNothing);
      expect(find.text("Members aren't available here"), findsOne);
    });

    testWidgets('409: the counter turned out to be in training', (
      tester,
    ) async {
      members.instead.add((_) => problemBody(409, 'training_mode'));
      await pumpMemberOrder(tester, members);
      await searchMember(tester, farahDigits);
      expect(find.byType(FindMemberDialog), findsNothing);
      // The till is not in training: the server hasn't had its end (T16b).
      expect(find.text('Training has just ended. Try again.'), findsOne);
    });
  });

  group('sign-up', () {
    testWidgets('a new member, one channel unticked', (tester) async {
      final container = await pumpMemberOrder(tester, members);
      await searchMember(tester, _newDigits);
      expect(inFinder('No member found'), findsOne);
      expect(inFinder('Create one to earn points'), findsOne);
      await tapInFinder(tester, 'Create and link member');

      expect(inFinder('New member'), findsOne);
      expect(
        inFinder(
          'We use this number for offers and news. The customer can opt out '
          'at any time.',
        ),
        findsOne,
      );
      await tester.enterText(field(0), 'Kamal');
      await tester.enterText(field(1), 'kamal@example.test');
      await consent(tester, 'WhatsApp');
      await tapInFinder(tester, 'Create and link member');

      final body = members.signUps.single.data as Map<String, Object?>;
      expect(body, {
        'phone': '+60$_newDigits',
        'first_name': 'Kamal',
        'email': 'kamal@example.test',
        'consent': {'sms': true, 'email': true, 'whatsapp': false},
        'staff_id': aisyah.id,
      });
      expect(find.text('Kamal added (Silver)'), findsOne);
      expect(inMemberRow('Kamal'), findsOne);
      expect(inMemberRow('0 pts'), findsOne);
      expect(
        ticket(container).member,
        const LinkedTicketMember(FakeMembers.newMemberId),
      );
    });

    testWidgets('without a name or an address', (tester) async {
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      await tapInFinder(tester, 'Create and link member');
      final body = members.signUps.single.data as Map<String, Object?>;
      expect(body['first_name'], isNull);
      expect(body['email'], isNull);
      expect(inMemberRow('Member'), findsOne);
    });

    testWidgets('a number that became a member meanwhile is linked', (
      tester,
    ) async {
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      members.byPhone['+60$_newDigits'] = memberJson();
      await tapInFinder(tester, 'Create and link member');
      expect(find.text('Already a member, now linked'), findsOne);
      expect(inMemberRow('Farah Z.'), findsOne);
    });

    testWidgets('a bad address holds the button, and says so once left', (
      tester,
    ) async {
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      await tester.enterText(field(1), 'kamal@');
      await tester.pumpAndSettle();
      expect(button(tester, 'Create and link member').onPressed, isNull);
      expect(inFinder('Enter a full email address'), findsNothing);
      await tester.tap(field(0));
      await tester.pumpAndSettle();
      expect(inFinder('Enter a full email address'), findsOne);

      await tester.enterText(field(1), 'kamal@example.test');
      await tester.pumpAndSettle();
      expect(inFinder('Enter a full email address'), findsNothing);
      expect(button(tester, 'Create and link member').onPressed, isNotNull);
    });

    testWidgets('an address the server refuses', (tester) async {
      members.instead.addAll([
        (_) => problemBody(404, 'member_not_found'),
        (_) => problemBody(
          422,
          'validation_failed',
          extra: {
            'errors': {
              'email': ['Not an address.'],
            },
          },
        ),
      ]);
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      await tester.enterText(field(1), 'kamal@example.test');
      await tester.pumpAndSettle();
      await tapInFinder(tester, 'Create and link member');
      expect(inFinder('Enter a full email address'), findsOne);
      await tester.enterText(field(1), 'kamal@example.com');
      await tester.pumpAndSettle();
      await tapInFinder(tester, 'Create and link member');
      expect(find.byType(FindMemberDialog), findsNothing);
      final keys = {
        for (final r in members.signUps) r.headers['Idempotency-Key'],
      };
      expect(keys, hasLength(2), reason: 'a changed body, a new key');
    });

    testWidgets('a number the server refuses goes back to the keypad', (
      tester,
    ) async {
      members.instead.addAll([
        (_) => problemBody(404, 'member_not_found'),
        (_) => problemBody(422, 'invalid_phone'),
      ]);
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      await tapInFinder(tester, 'Create and link member');
      expect(find.byType(PinKeypad), findsOne);
      expect(inFinder("That isn't a Malaysian mobile number"), findsOne);
    });

    testWidgets('unanswered: what was typed stays, and it is saved', (
      tester,
    ) async {
      members.instead.addAll([
        (_) => problemBody(404, 'member_not_found'),
        unreachable,
      ]);
      final container = await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      await tester.enterText(field(0), 'Kamal');
      await tester.pumpAndSettle();
      await tapInFinder(tester, 'Create and link member');

      expect(inFinder("Can't look up members now"), findsOne);
      expect(inFinder('Kamal'), findsOne);
      await tapInFinder(tester, 'Save to order');
      expect(members.signUps, hasLength(1));
      final [captured] = await memberCommands(container);
      expect(captured['type'], 'MemberCaptured');
      expect(captured['payload'], containsPair('first_name', 'Kamal'));
    });

    testWidgets('Back keeps the form for the number, not for another', (
      tester,
    ) async {
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      await tester.enterText(field(0), 'Kamal');
      await consent(tester, 'SMS');
      // The number box goes back too.
      await tester.tap(find.byType(MemberNumberBox));
      await tester.pumpAndSettle();
      expect(inFinder('No member found'), findsOne);
      await tapInFinder(tester, 'Create and link member');
      expect(inFinder('Kamal'), findsOne);

      await tapInFinder(tester, 'Back');
      await tester.tap(inFinder('Clear'));
      await tester.pumpAndSettle();
      await typeNumber(tester, '171112223');
      await tapInFinder(tester, 'Find member');
      await tapInFinder(tester, 'Create and link member');
      expect(inFinder('Kamal'), findsNothing);
      await tapInFinder(tester, 'Create and link member');
      final body = members.signUps.single.data as Map<String, Object?>;
      expect(body['consent'], {'sms': true, 'email': true, 'whatsapp': true});
    });
  });

  group("Android's back", () {
    testWidgets('on the step goes to the keypad, the form kept', (
      tester,
    ) async {
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      await tester.enterText(field(0), 'Kamal');
      await tester.enterText(field(1), 'kamal@example.test');
      await consent(tester, 'SMS');

      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(find.byType(MemberSignUp), findsNothing);
      expect(inFinder('No member found'), findsOne);

      await tapInFinder(tester, 'Create and link member');
      expect(inFinder('Kamal'), findsOne);
      expect(inFinder('kamal@example.test'), findsOne);
      await tapInFinder(tester, 'Create and link member');
      final body = members.signUps.single.data as Map<String, Object?>;
      expect(body['consent'], {'sms': false, 'email': true, 'whatsapp': true});
    });

    testWidgets('on the keypad closes the dialog', (tester) async {
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(find.byType(FindMemberDialog), findsNothing);
      expect(find.byType(MemberRow), findsOne);
    });

    testWidgets('waits for a sign-up in flight, as Back does', (tester) async {
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      members.instead.add((_) => problemBody(503, 'cdp_unavailable'));
      final gate = members.gate = Completer<void>();
      await tester.tap(inFinder('Create and link member'));
      await tester.pump();
      await tester.binding.handlePopRoute();
      await tester.pump();
      expect(find.byType(MemberSignUp), findsOne);
      gate.complete();
      await settleCall(tester);
      expect(inFinder('Save to order'), findsOne);
    });

    testWidgets('is not the ×, which closes the dialog from the step', (
      tester,
    ) async {
      await pumpMemberOrder(tester, members);
      await openSignUp(tester);
      await tester.tap(
        find.descendant(
          of: find.byType(FindMemberDialog),
          matching: find.byType(DialogCloseButton),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.byType(FindMemberDialog), findsNothing);
    });
  });

  testWidgets('the keyboard closed over a bad address says why the button '
      'is held', (tester) async {
    await pumpMemberOrder(tester, members);
    await openSignUp(tester);
    await tester.showKeyboard(field(1));
    tester.view.viewInsets = const FakeViewPadding(bottom: 377);
    await tester.pumpAndSettle();
    await tester.enterText(field(1), 'kamal@');
    await tester.pumpAndSettle();
    expect(inFinder('Enter a full email address'), findsNothing);

    // Android's back, which the app sees only as the keyboard going.
    tester.view.viewInsets = FakeViewPadding.zero;
    await tester.pumpAndSettle();
    expect(button(tester, 'Create and link member').onPressed, isNull);
    expect(inFinder('Enter a full email address'), findsOne);
  });

  testWidgets('the field in use stays above the keyboard', (tester) async {
    await pumpMemberOrder(tester, members);
    await openSignUp(tester);
    const keyboard = 380.0;
    tester.view.viewInsets = const FakeViewPadding(bottom: keyboard);
    await tester.showKeyboard(field(1));
    await tester.pumpAndSettle();
    expect(tester.getRect(field(1)).bottom, lessThanOrEqualTo(800 - keyboard));
    expect(tester.getRect(field(1)).top, greaterThan(0));
    expect(
      tester.getRect(find.byType(FindMemberLayout)).bottom,
      lessThanOrEqualTo(800 - keyboard),
    );
  });

  group("the order's member", () {
    testWidgets('is shown, changed, then removed and put back', (tester) async {
      final container = await pumpMemberOrder(tester, members);
      await linkMember(tester, farahDigits);

      await openFindMember(tester);
      expect(inFinder('Farah Z.'), findsOne);
      expect(inFinder('Linked to this order, 2,480 pts'), findsOne);
      expect(inFinder('Remove member'), findsOne);
      await typeNumber(tester, '199998888');
      await tapInFinder(tester, 'Find member');
      await tapInFinder(tester, 'Link member');
      expect(ticket(container).member, const LinkedTicketMember(namelessId));

      await openFindMember(tester);
      await tapInFinder(tester, 'Remove member');
      expect(find.text('Member removed'), findsOne);
      expect(inMemberRow('Add member'), findsOne);
      await tester.tap(find.text('Undo'));
      await settleCall(tester);
      expect(ticket(container).member, const LinkedTicketMember(namelessId));
    });

    testWidgets("another till's member has no name here", (tester) async {
      final container = await pumpMemberOrder(tester, members);
      await onTicket(
        tester,
        container,
        (t) => t.setMember(const LinkMember(farahId)),
      );
      expect(inMemberRow('Member linked'), findsOne);
      expect(inMemberRow('Change'), findsOne);
      await openFindMember(tester);
      expect(inFinder('Member'), findsOne);
      expect(inFinder('Linked to this order'), findsOne);
    });
  });

  testWidgets('training: a toast, and no dialog', (tester) async {
    final container = await pumpMemberOrder(tester, members);
    await startTraining(tester, container);
    await tester.tap(find.byType(MemberRow));
    await tester.pumpAndSettle();
    expect(find.byType(FindMemberDialog), findsNothing);
    expect(find.text('End training first.'), findsOne);
  });

  group('at Checkout', () {
    Finder inBill(String text) => find.descendant(
      of: find.byType(CheckoutBill),
      matching: find.text(text),
    );
    Finder inSheet(String text) => find.descendant(
      of: find.byType(DiscountsSheet),
      matching: find.text(text),
    );

    Future<void> checkout(WidgetTester tester) async {
      await tester.tap(find.text('Pay RM 107.27'));
      await tester.pumpAndSettle();
      expect(find.byType(CheckoutBill), findsOne);
    }

    testWidgets("the bill's header and the sheet name the member", (
      tester,
    ) async {
      final container = await pumpMemberOrder(tester, members);
      await linkMember(tester, farahDigits);
      await checkout(tester);
      expect(inBill('Takeaway, Farah Z. (Gold)'), findsOne);

      await tester.tap(inBill('Discounts & vouchers'));
      await tester.pumpAndSettle();
      expect(inSheet('Farah Z.'), findsOne);
      expect(inSheet('Gold'), findsOne);
      expect(inSheet('2,480 pts'), findsOne);
      expect(inSheet('No member'), findsNothing);

      // Switch closes the sheet for Find member, and it comes back after.
      await tester.tap(inSheet('Switch'));
      await tester.pumpAndSettle();
      expect(find.byType(DiscountsSheet), findsNothing);
      await tapInFinder(tester, 'Remove member');
      expect(inSheet('No member'), findsOne);
      expect(find.text('Member removed'), findsOne);
      expect(ticket(container).member, isNull);

      await tester.tap(inSheet('Find member'));
      await tester.pumpAndSettle();
      await tapInFinder(tester, 'Cancel');
      expect(inSheet('No member'), findsOne);
      await tester.tap(inSheet('Find member'));
      await tester.pumpAndSettle();
      await typeNumber(tester, farahDigits);
      await tapInFinder(tester, 'Find member');
      await tapInFinder(tester, 'Link member');
      expect(inSheet('Farah Z.'), findsOne);
      expect(ticket(container).member, const LinkedTicketMember(farahId));
    });

    testWidgets('a saved number, and one unknown here', (tester) async {
      final container = await pumpMemberOrder(tester, members);
      await checkout(tester);
      expect(inBill('Takeaway'), findsOne);
      await onTicket(
        tester,
        container,
        (t) => t.setMember(const LinkMember(farahId)),
      );
      expect(inBill('Takeaway, Member linked'), findsOne);
      await onTicket(
        tester,
        container,
        (t) => t.setMember(
          const CaptureMember(
            MemberDetails(
              phone: '+60171112222',
              firstName: null,
              email: null,
              sms: true,
              emailConsent: true,
              whatsapp: true,
            ),
          ),
        ),
      );
      expect(inBill('Takeaway, Number saved'), findsOne);
      await tester.tap(inBill('Discounts & vouchers'));
      await tester.pumpAndSettle();
      expect(inSheet('Number saved'), findsOne);
      expect(inSheet('Added once paid'), findsOne);
    });

    testWidgets('in training the sheet stays, with a toast', (tester) async {
      final container = await pumpMemberOrder(tester, members, filled: false);
      await startTraining(tester, container);
      await settleTicket(tester, container);
      await fillDemoTicket(tester, container, hungryHouseCatalog());
      await checkout(tester);
      await tester.tap(inBill('Discounts & vouchers'));
      await tester.pumpAndSettle();
      await tester.tap(inSheet('Find member'));
      await tester.pumpAndSettle();
      expect(find.byType(FindMemberDialog), findsNothing);
      expect(find.byType(DiscountsSheet), findsOne);
      expect(find.text('End training first.'), findsOne);
    });

    testWidgets("without the CDP, the sheet's title alone", (tester) async {
      await pumpMemberOrder(
        tester,
        members,
        overrides: [membersOnProvider.overrideWithValue(false)],
      );
      await checkout(tester);
      await tester.tap(inBill('Discounts & vouchers'));
      await tester.pumpAndSettle();
      expect(inSheet('Discounts & vouchers'), findsOne);
      expect(inSheet('No member'), findsNothing);
      expect(inSheet('Find member'), findsNothing);
      expect(
        find.descendant(
          of: find.byType(DiscountsSheet),
          matching: find.textContaining('member'),
        ),
        findsNothing,
      );
    });
  });

  // A language's longest words, and the CDP's: nothing overflows (a
  // RenderFlex that does fails the test), and every line of the dialog's own
  // words shows whole.
  for (final language in AppLanguage.values) {
    group('in ${language.name}', () {
      void whole(WidgetTester tester, Type within) {
        for (final paragraph in tester.renderObjectList<RenderParagraph>(
          find.descendant(
            of: find.byType(within),
            matching: find.byType(RichText),
          ),
        )) {
          expect(
            paragraph.didExceedMaxLines,
            isFalse,
            reason: paragraph.text.toPlainText(),
          );
        }
      }

      /// The dialog's main button, or the one before it.
      Future<void> press(WidgetTester tester, {bool main = true}) async {
        final buttons = find.descendant(
          of: find.byType(FindMemberDialog),
          matching: find.byType(PosButton),
        );
        final count = buttons.evaluate().length;
        await tester.tap(buttons.at(main ? count - 1 : count - 2));
        await settleCall(tester);
      }

      testWidgets("the dialog's states", (tester) async {
        await pumpMemberOrder(tester, members, language: language);
        await openFindMember(tester);
        final size = tester.getSize(find.byType(FindMemberLayout));
        for (final (digits, status) in [
          ('', null),
          ('323456789', null),
          (_newDigits, null),
          (farahDigits, 429),
          (farahDigits, 503),
          (farahDigits, null),
        ]) {
          tester.widget<PinKeypad>(find.byType(PinKeypad)).onClear();
          await tester.pumpAndSettle();
          await typeNumber(tester, digits);
          if (status != null) {
            members.instead.add((_) => problemBody(status, 'refused'));
          }
          await press(tester);
          whole(tester, FindMemberDialog);
          expect(tester.getSize(find.byType(FindMemberLayout)), size);
        }
      });

      testWidgets('saving, and signing up', (tester) async {
        members.instead.add((_) => problemBody(503, 'cdp_unavailable'));
        await pumpMemberOrder(tester, members, language: language);
        await openFindMember(tester);
        await typeNumber(tester, _newDigits);
        await press(tester);
        await press(tester);
        expect(find.byType(MemberSignUp), findsOne);
        whole(tester, FindMemberDialog);

        // Back, then Try again: no member this time.
        await press(tester, main: false);
        await press(tester, main: false);
        await press(tester);
        expect(find.byType(MemberSignUp), findsOne);
        whole(tester, FindMemberDialog);
        await tester.enterText(field(1), 'kamal@');
        await tester.tap(field(0));
        await tester.pumpAndSettle();
        whole(tester, FindMemberDialog);
        await tester.enterText(field(1), 'kamal@example.test');
        await tester.pumpAndSettle();
        members.instead.add(unreachable);
        await press(tester);
        whole(tester, FindMemberDialog);
      });

      testWidgets('a bad address is explained above the keyboard', (
        tester,
      ) async {
        await pumpMemberOrder(tester, members, language: language);
        await openFindMember(tester);
        await typeNumber(tester, _newDigits);
        await press(tester);
        await press(tester);
        await tester.enterText(field(1), 'kamal@');
        // Gboard's height on the tablet.
        tester.view.viewInsets = const FakeViewPadding(bottom: 377);
        await tester.showKeyboard(field(0));
        await tester.pumpAndSettle();

        final words = lookupAppLocalizations(Locale(language.name));
        final message = inFinder(words.memberEmailRefused);
        final rect = tester.getRect(message);
        final card = tester.getRect(find.byType(FindMemberLayout));
        final footer = tester.getRect(
          find.descendant(
            of: find.byType(FindMemberDialog),
            matching: find.byType(ApprovalFooter),
          ),
        );
        expect(rect.top, greaterThanOrEqualTo(card.top));
        expect(rect.bottom, lessThanOrEqualTo(footer.top));
        expect(footer.bottom, lessThanOrEqualTo(800 - 377));
        // One line: the fields stay where they were.
        expect(rect.height, lessThan(30));
      });

      testWidgets("Checkout's header names a saved number in full", (
        tester,
      ) async {
        final container = await pumpMemberOrder(
          tester,
          members,
          language: language,
        );
        await container
            .read(ticketControllerProvider(_takeaway).notifier)
            .setMember(
              const CaptureMember(
                MemberDetails(
                  phone: '+60$_newDigits',
                  firstName: null,
                  email: null,
                  sms: true,
                  emailConsent: true,
                  whatsapp: true,
                ),
              ),
            );
        await tester.pumpAndSettle();
        await tester.tap(find.textContaining('RM 107.27').last);
        await tester.pumpAndSettle();
        final words = lookupAppLocalizations(Locale(language.name));
        final line = find.descendant(
          of: find.byType(CheckoutBill),
          matching: find.text(
            words.memberCheckout(
              words.checkoutTakeaway,
              words.memberNumberSaved,
            ),
          ),
        );
        expect(line, findsOne);
        _expectWhole(tester, line);
      });

      for (final (what, profile) in [
        ('an 11-letter name', _profile(name: 'Test Aminah', tier: 'Bronze')),
        ('a 100-letter name', _profile(name: 'Wan ${'Nurul' * 19}x')),
        ('no name', _profile(name: null)),
        ('no tier, 0 points', _profile(tier: null, points: 0)),
        (
          'a 20-letter points name, 1,234,567 points',
          _profile(points: 1234567, many: 'Hungry House Bintang'),
        ),
        ('a long tier', _profile(tier: 'Platinum Signature Circle')),
        ('1 point', _profile(points: 1)),
        ('-20 points', _profile(points: -20)),
        (
          'all of them',
          _profile(
            name: 'Nurul' * 20,
            tier: 'Platinum Signature Circle',
            points: 1234567,
            many: 'Hungry House Bintang',
          ),
        ),
      ]) {
        testWidgets(what, (tester) async {
          members.byPhone[farahPhone] = memberJson(
            firstName: profile.firstName,
            tier: profile.tier,
            points: profile.points,
            many: profile.pointsMany,
          );
          await pumpMemberOrder(tester, members, language: language);
          await openFindMember(tester);
          await typeNumber(tester, farahDigits);
          await press(tester);
          await press(tester);
          expect(find.byType(FindMemberDialog), findsNothing);

          final row = tester.getRect(find.byType(MemberRow));
          expect(row.height, 43);
          final points = find.descendant(
            of: find.byType(MemberRow),
            matching: find.textContaining(profile.pointsName),
          );
          expect(points, findsOne);
          expect(
            tester.getSize(points).width,
            lessThanOrEqualTo(row.width / 2),
          );

          await openFindMember(tester);
          Navigator.of(tester.element(find.byType(FindMemberDialog))).pop();
          await tester.pumpAndSettle();

          await tester.tap(find.textContaining('RM 107.27').last);
          await tester.pumpAndSettle();
          expect(find.byType(CheckoutBill), findsOne);
          final words = lookupAppLocalizations(Locale(language.name));
          final name = profile.firstName ?? words.memberUnnamed;
          final header = find.descendant(
            of: find.byType(CheckoutBill),
            matching: find.textContaining(words.checkoutTakeaway),
          );
          _expectWhole(tester, header);
          final line = tester.widget<Text>(header).data!;
          final most = words.memberCheckout(
            words.checkoutTakeaway,
            words.memberTitle(name, profile.tier),
          );
          // The name is cut, and only a long one; its tier never.
          expect(line.contains('…'), name.length > 20);
          if (name.length <= 20) expect(line, most);
          if (profile.tier case final tier?) expect(line, contains(tier));
          await tester.tap(
            find.descendant(
              of: find.byType(CheckoutBill),
              matching: find.text(
                lookupAppLocalizations(Locale(language.name)).checkoutDiscounts,
              ),
            ),
          );
          await tester.pumpAndSettle();
          expect(find.byType(DiscountsSheet), findsOne);
        });
      }
    });
  }

  testWidgets('a Tenant without the CDP has no member row', (tester) async {
    await pumpPosApp(
      tester,
      device: testDevice().copyWith(members: false),
      overrides: [members.asServer],
    );
    await openTakeaway(tester);
    expect(find.byType(MemberRow), findsOne);
    expect(tester.getSize(find.byType(MemberRow)).height, 0);
    expect(find.text('Add member'), findsNothing);
  });
}

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pin_pad.dart';
import 'package:pos_terminal/features/members/ui/find_member_dialog.dart';
import 'package:pos_terminal/features/members/ui/member_row.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';

import 'catalog_fixtures.dart';
import 'fake_members.dart';
import 'order_screen.dart';

/// The Order screen over [members], the demo ticket on it when [filled].
Future<ProviderContainer> pumpMemberOrder(
  WidgetTester tester,
  FakeMembers members, {
  bool filled = true,
  bool photos = false,
  AppLanguage language = AppLanguage.en,
  ConnectionStatus? connection,
  List<Override> overrides = const [],
}) async {
  final catalog = hungryHouseCatalog();
  final container = await pumpOrderScreen(
    tester,
    catalog: catalog,
    photos: photos,
    language: language,
    connection: connection,
    overrides: [members.asServer, ...overrides],
  );
  if (filled) await fillDemoTicket(tester, container, catalog);
  return container;
}

/// [text] in Find member.
Finder inFinder(String text) => find.descendant(
  of: find.byType(FindMemberDialog),
  matching: find.text(text),
);

/// [text] in the ticket's member row.
Finder inMemberRow(String text) =>
    find.descendant(of: find.byType(MemberRow), matching: find.text(text));

/// Opens Find member from the ticket's row.
Future<void> openFindMember(WidgetTester tester) async {
  await tester.tap(find.byType(MemberRow));
  await tester.pumpAndSettle();
  expect(find.byType(FindMemberDialog), findsOne);
}

/// Types [digits] on Find member's keypad.
Future<void> typeNumber(WidgetTester tester, String digits) async {
  for (final digit in digits.split('')) {
    await tester.tap(
      find.descendant(of: find.byType(PinKeypad), matching: find.text(digit)),
    );
    await tester.pump();
  }
  await tester.pumpAndSettle();
}

/// Taps the dialog's [button] and waits for its answer.
Future<void> tapInFinder(WidgetTester tester, String button) async {
  await tester.tap(inFinder(button).last);
  await settleCall(tester);
}

/// Pumps until a call answered, and what it did to the store, show.
Future<void> settleCall(WidgetTester tester) async {
  for (var i = 0; i < 12; i++) {
    await tester.pump(const Duration(milliseconds: 10));
  }
  await tester.pumpAndSettle();
}

/// Opens Find member, types [digits] and searches.
Future<void> searchMember(WidgetTester tester, String digits) async {
  await openFindMember(tester);
  await typeNumber(tester, digits);
  await tapInFinder(tester, 'Find member');
}

/// Searches [digits] and links the member found.
Future<void> linkMember(WidgetTester tester, String digits) async {
  await searchMember(tester, digits);
  await tapInFinder(tester, 'Link member');
  expect(find.byType(FindMemberDialog), findsNothing);
}

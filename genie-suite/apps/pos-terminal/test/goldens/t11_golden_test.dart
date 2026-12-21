// Members drawn at the prototype's 1280×800, to compare with its screens
// `d01`–`d03` and b27's head; `t11_*` are ours. The demo ticket (RM 107.27)
// at testNow (Thursday 10 December 2026, 2:31 pm).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/members/ui/member_sign_up.dart';

import '../helpers/fake_http.dart';
import '../helpers/fake_members.dart';
import '../helpers/goldens.dart';
import '../helpers/member_screen.dart';

const _newDigits = '171112222';

Future<(ProviderContainer, FakeMembers)> _order(WidgetTester tester) async {
  final members = FakeMembers();
  return (await pumpMemberOrder(tester, members, photos: true), members);
}

/// The order with Farah on it, her toast gone.
Future<void> _linked(WidgetTester tester) async {
  await _order(tester);
  await linkMember(tester, farahDigits);
  await _toastGone(tester);
}

Future<void> _toastGone(WidgetTester tester) async {
  await tester.pump(const Duration(seconds: 10));
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

void main() {
  golden('d01 find member', (tester) async {
    await _order(tester);
    await openFindMember(tester);
    await matchesApp('d01_find_member');
  });

  golden('d02 member not found', (tester) async {
    await _order(tester);
    await searchMember(tester, _newDigits);
    await matchesApp('d02_member_not_found');
  });

  golden('d03 member linked', (tester) async {
    await _linked(tester);
    await matchesApp('d03_member_linked');
  });

  golden('t11 member found', (tester) async {
    await _order(tester);
    await searchMember(tester, farahDigits);
    await matchesApp('t11_member_found');
  });

  golden('t11 sign up', (tester) async {
    await _order(tester);
    await searchMember(tester, _newDigits);
    await tapInFinder(tester, 'Create and link member');
    expect(find.byType(MemberSignUp), findsOne);
    await matchesApp('t11_sign_up');
  });

  golden('t11 unavailable', (tester) async {
    final (_, members) = await _order(tester);
    members.instead.add((_) => problemBody(503, 'cdp_unavailable'));
    await searchMember(tester, farahDigits);
    await matchesApp('t11_unavailable');
  });

  golden("t11 the order's member", (tester) async {
    await _linked(tester);
    await openFindMember(tester);
    await matchesApp('t11_on_order');
  });

  golden('t11 number saved', (tester) async {
    final (_, members) = await _order(tester);
    members.instead.add((_) => problemBody(503, 'cdp_unavailable'));
    await searchMember(tester, _newDigits);
    await tapInFinder(tester, 'Save number');
    await tapInFinder(tester, 'Save to order');
    await _toastGone(tester);
    await matchesApp('t11_number_saved');
  });

  golden('t11 the member at Checkout', (tester) async {
    await _linked(tester);
    await _tap(tester, find.text('Pay RM 107.27'));
    await matchesApp('t11_checkout_member');
  });

  golden('t11 the member in Discounts & vouchers', (tester) async {
    await _linked(tester);
    await _tap(tester, find.text('Pay RM 107.27'));
    await _tap(tester, find.text('Discounts & vouchers'));
    await matchesApp('t11_sheet_member');
  });
}

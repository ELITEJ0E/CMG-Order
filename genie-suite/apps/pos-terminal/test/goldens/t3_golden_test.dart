// Pairing, the lock screen and manager approval drawn at the prototype's
// 1280×800, to compare with its screens: `a01`, `a03`, `a04`, `a06`,
// `g15`, `g16`, `g17`; pairing is our own design.
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_setup_page.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';

import '../helpers/goldens.dart';
import '../helpers/pump_app.dart';

/// The prototype's end-of-day approval (g16).
const _endOfDayReasons = [
  ApprovalReason(
    id: 'clock_out_later',
    label: 'Staff will clock out after cleaning',
  ),
  ApprovalReason(id: 'written_off', label: 'Unpaid order written off'),
  ApprovalReason(id: 'other', label: 'Other'),
];

const _sixReasons = [
  ApprovalReason(id: 'wrong_item', label: 'Wrong item entered'),
  ApprovalReason(id: 'customer_cancelled', label: 'Customer cancelled'),
  ApprovalReason(id: 'out_of_stock', label: 'Item out of stock'),
  ApprovalReason(id: 'prepared_wrongly', label: 'Order prepared wrongly'),
  ApprovalReason(id: 'payment_issue', label: 'Payment issue'),
  ApprovalReason(id: 'other', label: 'Other'),
];

/// Cash & Setup behind, as the prototype's g15, g16 and g18 have it.
Future<void> _openCashSetup(WidgetTester tester) async {
  await tester.tap(
    find.descendant(
      of: find.byType(TopBar),
      matching: find.text('Cash & Setup'),
    ),
  );
  await tester.pumpAndSettle();
}

void _ask(
  WidgetTester tester,
  Type page,
  Permission permission, {
  required String what,
  List<ApprovalReason> reasons = const [],
  String? approveLabel,
}) => unawaited(
  requestApproval(
    tester.element(find.byType(page)),
    permission,
    what: what,
    reasons: reasons,
    approveLabel: approveLabel,
  ),
);

void main() {
  golden('pairing', (tester) async {
    await pumpPosApp(tester, device: null, signedIn: null);
    await matchesApp('pairing');
  });

  golden('a01 lock screen', (tester) async {
    await pumpPosApp(tester, signedIn: null);
    await matchesApp('a01_lock');
  });

  golden('a03 staff sign-in', (tester) async {
    await pumpPosApp(tester, signedIn: null);
    await tester.tap(find.text('Switch'));
    await tester.pumpAndSettle();
    await matchesApp('a03_staff_picker');
  });

  golden('a04 wrong PIN', (tester) async {
    await pumpPosApp(tester, signedIn: null);
    await enterPin(tester, '000000');
    await matchesApp('a04_wrong_pin');
  });

  golden('a06 lock offline', (tester) async {
    await pumpPosApp(
      tester,
      signedIn: null,
      connection: ConnectionOffline(since: DateTime(2026, 12, 10, 14, 28)),
      pendingSync: 3,
    );
    await matchesApp('a06_lock_offline');
  });

  golden('g15 staff chip menu', (tester) async {
    await pumpPosApp(tester);
    await _openCashSetup(tester);
    await tester.tap(find.text('Aisyah R.'));
    await tester.pumpAndSettle();
    await matchesApp('g15_staff_menu');
  });

  golden('g16 approval, three reasons', (tester) async {
    await pumpPosApp(tester);
    await _openCashSetup(tester);
    _ask(
      tester,
      CashSetupPage,
      Permission.closeBusinessDay,
      what: 'Close Mon 30 Nov with open checks',
      reasons: _endOfDayReasons,
      approveLabel: 'Approve end of day',
    );
    await tester.pumpAndSettle();
    await matchesApp('g16_approval_three_reasons');
  });

  golden('g17 approval, six reasons, PIN half entered', (tester) async {
    await pumpPosApp(tester);
    _ask(
      tester,
      TablesPage,
      Permission.voidSentLine,
      what: 'Void 1× Cheesy Potato Wedges (RM 11.80)',
      reasons: _sixReasons,
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Customer cancelled'));
    await tester.pumpAndSettle();
    await enterPin(tester, '0980', within: find.byType(ManagerApprovalDialog));
    await matchesApp('g17_approval_six_reasons');
  });

  golden('g18 approval, no reason step', (tester) async {
    await pumpPosApp(tester);
    await _openCashSetup(tester);
    _ask(
      tester,
      CashSetupPage,
      Permission.addFloat,
      what: 'Add float RM 100.00 (Change money)',
    );
    await tester.pumpAndSettle();
    await matchesApp('g18_approval_solo');
  });
}

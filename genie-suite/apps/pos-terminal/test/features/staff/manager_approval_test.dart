import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';

import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

const _reasons = [
  ApprovalReason(id: 'customer_changed_mind', label: 'Customer changed mind'),
  ApprovalReason(id: 'wrong_item', label: 'Wrong item keyed'),
  ApprovalReason(id: 'kitchen_issue', label: 'Kitchen issue'),
];

/// Opens an approval over the shell, and gives its answer once it closes.
Future<Future<Approval?>> _ask(
  WidgetTester tester, {
  Permission permission = Permission.voidSentLine,
  List<ApprovalReason> reasons = const [],
}) async {
  final answer = requestApproval(
    tester.element(find.byType(TablesPage)),
    permission,
    what: 'Void 1 × Nasi Lemak.',
    reasons: reasons,
    approveLabel: 'Approve void',
  );
  await tester.pumpAndSettle();
  // The approval's answer is wanted unresolved, so it's returned, not awaited.
  // ignore: async_return_with_no_await
  return answer;
}

final Finder _dialog = find.byType(ManagerApprovalDialog);

Finder _inDialog(String text) =>
    find.descendant(of: _dialog, matching: find.text(text));

Future<void> _approve(WidgetTester tester) async {
  await tester.tap(_inDialog('Approve void'));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'with no reasons: the PIN pad alone; the first manager approves',
    (tester) async {
      await pumpPosApp(tester);
      final answer = await _ask(tester);

      expect(_inDialog('Manager approval'), findsOneWidget);
      expect(_inDialog('Void 1 × Nasi Lemak.'), findsOneWidget);
      expect(_inDialog('Reason'), findsNothing);
      await enterPin(tester, faizalPin, within: _dialog);
      await _approve(tester);

      expect(_dialog, findsNothing);
      expect(await answer, Approval(approverId: faizal.id));
    },
  );

  testWidgets('only staff who hold the permission are offered', (tester) async {
    await pumpPosApp(tester);
    await _ask(tester);
    expect(_inDialog('Faizal R.'), findsOneWidget);
    expect(_inDialog('Mei Ling W.'), findsOneWidget);
    for (final other in [aisyah, hafiz, ken, priya]) {
      expect(_inDialog(other.shortName), findsNothing);
    }
  });

  testWidgets("a cashier's own PIN does not approve", (tester) async {
    await pumpPosApp(tester);
    final answer = await _ask(tester);
    await enterPin(tester, aisyahPin, within: _dialog);
    await _approve(tester);
    expect(_inDialog('Wrong PIN, 2 tries left'), findsOneWidget);

    await tester.tap(_inDialog('Cancel'));
    await tester.pumpAndSettle();
    expect(await answer, isNull);
  });

  testWidgets('with reasons: a reason first, then the PIN of the manager '
      'picked', (tester) async {
    await pumpPosApp(tester);
    final answer = await _ask(tester, reasons: _reasons);

    expect(_inDialog('Reason'), findsOneWidget);
    expect(_inDialog('Required'), findsOneWidget);
    await tester.tap(_inDialog('Mei Ling W.'));
    await tester.pumpAndSettle();
    await enterPin(tester, meiLingPin, within: _dialog);
    // No reason yet: the PIN alone does not approve.
    await _approve(tester);
    expect(_dialog, findsOneWidget);

    await tester.tap(_inDialog('Wrong item keyed'));
    await tester.pumpAndSettle();
    expect(_inDialog('Selected'), findsOneWidget);
    await _approve(tester);

    expect(
      await answer,
      Approval(approverId: meiLing.id, reasonId: 'wrong_item'),
    );
  });

  testWidgets('three wrong PINs lock out that manager, not the other', (
    tester,
  ) async {
    await pumpPosApp(tester);
    final answer = await _ask(tester);
    for (var i = 0; i < 3; i++) {
      await enterPin(tester, '000000', within: _dialog);
      await _approve(tester);
    }
    expect(_inDialog('Too many tries. Pick another manager.'), findsOneWidget);
    await enterPin(tester, faizalPin, within: _dialog);
    await _approve(tester);
    expect(_dialog, findsOneWidget);

    await tester.tap(_inDialog('Mei Ling W.'));
    await tester.pumpAndSettle();
    await enterPin(tester, meiLingPin, within: _dialog);
    await _approve(tester);
    expect(await answer, Approval(approverId: meiLing.id));
  });

  testWidgets('no one able to approve says so', (tester) async {
    await pumpPosApp(tester, staff: [aisyah, priya]);
    await _ask(tester);
    expect(
      _inDialog("No one on this tablet's staff list can approve this."),
      findsOneWidget,
    );
  });
}

import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';

import '../../helpers/pump_app.dart';

Future<void> _open(
  WidgetTester tester, {
  PosDialogWidth width = PosDialogWidth.regular,
  bool showClose = false,
  bool dismissible = true,
}) async {
  unawaited(
    showPosDialog<void>(
      context: tester.element(find.byType(TablesPage)),
      dismissible: dismissible,
      builder: (context) => PosDialog(
        title: 'Table note',
        width: width,
        showClose: showClose,
        body: const SizedBox(height: 200, child: Text('Window seat')),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

/// The dialog's white card.
Rect _card(WidgetTester tester) => tester.getRect(
  find
      .descendant(of: find.byType(PosDialog), matching: find.byType(ClipRRect))
      .first,
);

void main() {
  testWidgets("each width is the prototype's", (tester) async {
    await pumpPosApp(tester);
    for (final (width, px) in [
      (PosDialogWidth.narrow, 440.0),
      (PosDialogWidth.regular, 560.0),
      (PosDialogWidth.wide, 680.0),
      (PosDialogWidth.approval, 848.0),
    ]) {
      await _open(tester, width: width);
      expect(_card(tester).width, px);
      await tester.tapAt(const Offset(8, 8));
      await tester.pumpAndSettle();
      expect(find.byType(PosDialog), findsNothing);
    }
  });

  testWidgets('the keyboard lifts the dialog clear of it', (tester) async {
    await pumpPosApp(tester);
    await _open(tester);
    final centred = _card(tester);
    expect(centred.center.dy, closeTo(400, 1));

    tester.view.viewInsets = const FakeViewPadding(bottom: 360);
    addTearDown(tester.view.resetViewInsets);
    await tester.pumpAndSettle();

    final lifted = _card(tester);
    expect(lifted.bottom, lessThanOrEqualTo(800 - 360));
    expect(lifted.top, greaterThanOrEqualTo(0));
  });

  testWidgets('the close × closes it', (tester) async {
    await pumpPosApp(tester);
    await _open(tester, showClose: true);
    await tester.tap(find.byType(DialogCloseButton));
    await tester.pumpAndSettle();
    expect(find.byType(PosDialog), findsNothing);
  });

  testWidgets('a dialog that must be answered ignores the scrim', (
    tester,
  ) async {
    await pumpPosApp(tester);
    await _open(tester, dismissible: false);
    await tester.tapAt(const Offset(8, 8));
    await tester.pumpAndSettle();
    expect(find.byType(PosDialog), findsOneWidget);
  });
}

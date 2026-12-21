import 'dart:async';

import 'package:drift/drift.dart' show DatabaseConnection;
import 'package:drift/native.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/theme/pos_theme.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';

import '../../helpers/pump_app.dart';
import '../../helpers/training.dart';

void main() {
  testWidgets('a toast goes after 2.6s', (tester) async {
    final container = await pumpPosApp(tester);
    container.read(toastsProvider.notifier).show('Sent to kitchen');
    await tester.pump();
    expect(find.text('Sent to kitchen'), findsOneWidget);

    await tester.pump(const Duration(milliseconds: 2500));
    expect(find.text('Sent to kitchen'), findsOneWidget);
    await tester.pump(const Duration(milliseconds: 100));
    await tester.pumpAndSettle();
    expect(find.text('Sent to kitchen'), findsNothing);
  });

  testWidgets('Undo runs its action, closes the toast', (tester) async {
    final container = await pumpPosApp(tester);
    var undone = 0;
    container
        .read(toastsProvider.notifier)
        .show(
          'Table 12 cleared',
          action: ToastAction.undo(
            tester.element(find.byType(TablesPage)),
            () => undone++,
          ),
        );
    await tester.pumpAndSettle();

    await tester.tap(find.text('Undo'));
    await tester.pumpAndSettle();
    expect(undone, 1);
    expect(find.text('Table 12 cleared'), findsNothing);
  });

  testWidgets('a toast with an action stays 5s', (tester) async {
    final container = await pumpPosApp(tester);
    container
        .read(toastsProvider.notifier)
        .show(
          'Item voided',
          action: ToastAction(label: 'Undo', onPressed: () {}),
        );
    await tester.pump(const Duration(milliseconds: 4900));
    expect(find.text('Item voided'), findsOneWidget);
    await tester.pump(const Duration(milliseconds: 100));
    await tester.pumpAndSettle();
    expect(find.text('Item voided'), findsNothing);
  });

  testWidgets('a new toast replaces the one showing', (tester) async {
    final container = await pumpPosApp(tester);
    final toasts = container.read(toastsProvider.notifier)..show('First');
    await tester.pump(const Duration(seconds: 2));
    toasts.show('Second');
    await tester.pumpAndSettle();
    expect(find.text('First'), findsNothing);
    expect(find.text('Second'), findsOneWidget);

    // The first toast's timer must not close the second one early.
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('Second'), findsOneWidget);
    await tester.pump(const Duration(seconds: 2));
    await tester.pumpAndSettle();
    expect(find.text('Second'), findsNothing);
  });

  testWidgets(
    'a toast is in view with the keyboard up (at the top); else no move',
    (tester) async {
      final container = await pumpPosApp(tester);
      final toasts = container.read(toastsProvider.notifier)..show('Saved');
      await tester.pumpAndSettle();
      final bottom = tester.getRect(find.byType(PosToast)).bottom;
      final screen =
          tester.view.physicalSize.height / tester.view.devicePixelRatio;
      expect(screen - bottom, 24);

      tester.view.viewInsets = const FakeViewPadding(bottom: 380);
      addTearDown(tester.view.resetViewInsets);
      toasts.show('Saved again');
      await tester.pumpAndSettle();
      final raised = tester.getRect(find.byType(PosToast));
      expect(raised.top, 24);
      expect(raised.bottom, lessThan(screen - 380));
    },
  );

  testWidgets('no toast of the mode being left stays once the mode switches', (
    tester,
  ) async {
    final container = await pumpPosApp(tester);
    final toasts = container.read(toastsProvider.notifier)..show('Real added');
    await tester.pump();
    expect(find.text('Real added'), findsOneWidget);

    // Into training: the first frame after the switch has no old toast.
    container
        .read(trainingModeProvider.notifier)
        .startedHereForTest(trainingSession);
    await storeTraining(container.read(appDatabaseProvider));
    await tester.pumpAndSettle();
    expect(container.read(toastsProvider), isNull);

    toasts.show('Practice added');
    await tester.pump();
    expect(find.text('Practice added'), findsOneWidget);

    // Out of it.
    await storeTrainingEnded(container.read(appDatabaseProvider));
    await tester.pumpAndSettle();
    expect(container.read(toastsProvider), isNull);
    expect(find.text('Practice added'), findsNothing);
  });

  // The frames between the switch and the end of any animation: what the
  // ticket shows ([orderBookProvider]'s mode) never has the other mode's
  // toast over it, not even a fading copy.
  for (final (name, from, to, switchToast) in [
    ('into training', null, 'session', 'Training mode on'),
    ('out of training', 'session', null, 'Training mode off'),
  ]) {
    testWidgets('no frame shows the old toast over the new mode: $name', (
      tester,
    ) async {
      final session = StreamController<String?>();
      addTearDown(session.close);
      final db = AppDatabase(
        DatabaseConnection(
          NativeDatabase.memory(),
          closeStreamsSynchronously: true,
        ),
      );
      addTearDown(db.close);
      final container = ProviderContainer(
        overrides: [
          appDatabaseProvider.overrideWithValue(db),
          trainingSessionIdProvider.overrideWith((ref) => session.stream),
        ],
      );
      addTearDown(container.dispose);
      await tester.pumpWidget(
        UncontrolledProviderScope(
          container: container,
          child: MaterialApp(
            theme: buildPosTheme(),
            home: ToastHost(
              child: Consumer(
                builder: (context, ref, _) =>
                    Text(switch (ref.watch(orderBookProvider)) {
                      null => 'no book',
                      final book => book.trainingSessionId ?? 'real',
                    }),
              ),
            ),
          ),
        ),
      );
      session.add(from);
      await tester.pumpAndSettle();
      final toasts = container.read(toastsProvider.notifier)
        ..show(
          'Added',
          action: ToastAction(label: 'Undo', onPressed: () {}),
        );
      await tester.pumpAndSettle();
      expect(find.text('Added'), findsOneWidget);

      session.add(to);
      var switched = 0;
      for (var frame = 0; frame < 25; frame++) {
        await tester.pump(const Duration(milliseconds: 16));
        if (find.text(to ?? 'real').evaluate().isEmpty) continue;
        switched++;
        expect(find.text('Added'), findsNothing, reason: 'frame $frame');
        // The switch's own toast, shown once the switch is made.
        if (switched == 1) {
          toasts.show(switchToast, aboutModeSwitch: true);
        }
      }
      expect(switched, greaterThan(1));
      expect(find.text(switchToast), findsOneWidget);
      expect(container.read(toastsProvider)?.text, switchToast);

      await tester.pump(const Duration(seconds: 3));
      await tester.pumpAndSettle();
      expect(find.text(switchToast), findsNothing);
    });
  }

  testWidgets("the switch's toast, shown just before the mode follows, stays", (
    tester,
  ) async {
    final container = await pumpPosApp(tester);
    container
        .read(toastsProvider.notifier)
        .show('Training mode on', aboutModeSwitch: true);
    await tester.pump();

    container
        .read(trainingModeProvider.notifier)
        .startedHereForTest(trainingSession);
    await storeTraining(container.read(appDatabaseProvider));
    await tester.pumpAndSettle();
    expect(find.text('Training mode on'), findsOneWidget);
  });
}

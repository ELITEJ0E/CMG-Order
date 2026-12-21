import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_theme.dart';
import 'package:pos_terminal/core/widgets/pos_stepper.dart';

/// PosStepper's panel style (the floor editor's Seats, slice T9g); the
/// quantity style is covered where the ticket and the item sheet use it.
void main() {
  Future<List<int>> pump(WidgetTester tester, {required int value}) async {
    final changes = <int>[];
    await tester.pumpWidget(
      Theme(
        data: buildPosTheme(),
        child: Localizations(
          locale: const Locale('en'),
          delegates: AppLocalizations.localizationsDelegates,
          child: Center(
            child: SizedBox(
              width: 153,
              child: PosStepper(
                style: PosStepperStyle.panel,
                value: value,
                max: 20,
                label: 'seat',
                onChanged: changes.add,
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    return changes;
  }

  testWidgets('fills its width, 51 tall, its count in the middle', (
    tester,
  ) async {
    await pump(tester, value: 4);
    final box = tester.getRect(find.byType(PosStepper));
    expect(box.size, const Size(153, 51));
    expect(tester.getCenter(find.text('4')).dx, closeTo(box.center.dx, .5));
  });

  testWidgets('steps by one', (tester) async {
    final changes = await pump(tester, value: 4);
    final box = tester.getRect(find.byType(PosStepper));
    await tester.tapAt(box.centerRight - const Offset(25, 0));
    await tester.tapAt(box.centerLeft + const Offset(25, 0));
    expect(changes, [5, 3]);
  });

  testWidgets('stops at 1 and at 20', (tester) async {
    for (final (value, at) in [(1, -50.0), (20, 50.0)]) {
      final changes = await pump(tester, value: value);
      await tester.tapAt(
        tester.getCenter(find.byType(PosStepper)) + Offset(at, 0),
      );
      expect(changes, isEmpty);
    }
  });
}

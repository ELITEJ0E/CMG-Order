import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/theme/pos_theme.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';

/// A button's release spring overshoots 1 (the face's travel); its shadows and
/// colours must never follow it past a valid value.
void main() {
  Widget host({
    required bool keycap,
    PosButtonVariant variant = PosButtonVariant.primary,
  }) => Theme(
    data: buildPosTheme(),
    child: Directionality(
      textDirection: TextDirection.ltr,
      child: Align(
        alignment: Alignment.topLeft,
        child: PosButton(
          label: 'Add area',
          variant: variant,
          keycap: keycap,
          onPressed: () {},
        ),
      ),
    ),
  );

  for (final variant in [PosButtonVariant.primary, PosButtonVariant.tonal]) {
    testWidgets('$variant: keycap to flat and back, frame by frame', (
      tester,
    ) async {
      await tester.pumpWidget(host(keycap: true, variant: variant));
      for (final keycap in [false, true, false]) {
        await tester.pumpWidget(host(keycap: keycap, variant: variant));
        for (var i = 0; i < 20; i++) {
          await tester.pump(const Duration(milliseconds: 8));
          expect(tester.takeException(), isNull);
          final box = tester
              .widget<AnimatedContainer>(find.byType(AnimatedContainer))
              .decoration;
          expect(box, isNotNull);
        }
        await tester.pumpAndSettle();
      }
    });
  }
}

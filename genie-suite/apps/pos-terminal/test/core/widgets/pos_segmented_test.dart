import 'package:flutter_test/flutter_test.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/theme/pos_theme.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_segmented.dart';

/// The mode switch, over the app's theme.
void main() {
  late List<bool> taps;

  Future<PosPalette> pump(WidgetTester tester, {required bool value}) async {
    taps = [];
    await tester.pumpWidget(
      Theme(
        data: buildPosTheme(),
        child: Directionality(
          textDirection: TextDirection.ltr,
          child: Align(
            alignment: Alignment.topLeft,
            child: SizedBox(
              width: 300,
              child: PosSegmented<bool>(
                segments: const [
                  PosSegment(value: false, label: 'Dine-in'),
                  PosSegment(
                    value: true,
                    label: 'Takeaway',
                    icon: LucideIcons.shoppingBag,
                    accented: true,
                  ),
                ],
                value: value,
                onChanged: taps.add,
              ),
            ),
          ),
        ),
      ),
    );
    return PosTokens.light.colors;
  }

  Color? inkOf(WidgetTester tester, String label) =>
      tester.widget<Text>(find.text(label)).style?.color;

  testWidgets('the option on is in ink, the accented one in indigo', (
    tester,
  ) async {
    var c = await pump(tester, value: false);
    expect(inkOf(tester, 'Dine-in'), c.ink);
    expect(inkOf(tester, 'Takeaway'), c.inkMuted);

    c = await pump(tester, value: true);
    expect(inkOf(tester, 'Dine-in'), c.inkMuted);
    expect(inkOf(tester, 'Takeaway'), c.accentInk);
    expect(tester.widget<Icon>(find.byType(Icon)).color, c.accent);
  });

  testWidgets('a tap answers its value; the options share the width', (
    tester,
  ) async {
    await pump(tester, value: false);
    await tester.tap(find.text('Takeaway'));
    await tester.tap(find.text('Dine-in'));
    expect(taps, [true, false]);
    expect(
      tester.getSize(find.byType(PosSegmented<bool>)),
      const Size(300, 48),
    );
  });
}

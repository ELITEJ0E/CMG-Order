import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_setup_rail.dart';
import 'package:pos_terminal/features/order/ui/category_rail.dart';
import 'package:pos_terminal/features/shell/domain/mode_banner_shown.dart';

import '../../helpers/cash_setup_screen.dart';
import '../../helpers/order_screen.dart';

List<Rect> _rows(WidgetTester tester, Type rail) => [
  for (final row
      in find
          .descendant(
            of: find.byType(rail),
            matching: find.byType(GestureDetector),
          )
          .evaluate())
    tester.getRect(find.byWidget(row.widget)),
];

void main() {
  for (final banner in [false, true]) {
    final label = banner ? 'with a banner' : 'without a banner';

    testWidgets('the Order category rail $label', (tester) async {
      await pumpOrderScreen(
        tester,
        overrides: [modeBannerShownProvider.overrideWithValue(banner)],
      );
      final rows = _rows(tester, CategoryRail);
      expect(rows[0].height, 48);
      expect(rows[1].top - rows[0].top, banner ? 48 : 52);
    });

    testWidgets('the Cash & Setup rail $label', (tester) async {
      await pumpCashSetup(
        tester,
        overrides: [modeBannerShownProvider.overrideWithValue(banner)],
      );
      final rows = _rows(tester, CashSetupRail);
      expect(rows[0].height, banner ? 40 : 48);
      expect(rows[1].top - rows[0].top, banner ? 44 : 52);
    });
  }
}

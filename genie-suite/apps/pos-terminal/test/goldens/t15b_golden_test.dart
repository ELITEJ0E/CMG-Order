// Item availability (86), drawn at the prototype's 1280×800, to compare with
// its screen `f14`; `t15b_*` are states it has no capture of. Thu 10 Dec
// 2026, 2:31 pm.
//
// Remake after an intended change: fvm flutter test --update-goldens
// test/goldens/t15b_golden_test.dart
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';
import 'package:pos_terminal/features/availability/ui/availability_dialog.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';

import '../helpers/availability_screen.dart';
import '../helpers/goldens.dart';
import '../helpers/pump_app.dart';

void main() {
  golden('f14 every item, with its channels', (tester) async {
    await pumpAvailability(tester, AvailabilityServer(), photos: true);
    await matchesApp('f14_item_availability');
  });

  golden('t15b only what is sold out', (tester) async {
    await pumpAvailability(tester, AvailabilityServer(), photos: true);
    await tester.tap(find.bySemanticsLabel('Sold out 2'));
    await tester.pumpAndSettle();
    await matchesApp('t15b_sold_out');
  });

  golden('t15b a search that finds nothing', (tester) async {
    await pumpAvailability(tester, AvailabilityServer(), photos: true);
    await tester.enterText(
      find.descendant(
        of: find.byType(AvailabilityDialog),
        matching: find.byType(PosTextField),
      ),
      'zzz',
    );
    await tester.pumpAndSettle();
    await matchesApp('t15b_no_match');
  });

  golden('t15b offline', (tester) async {
    await pumpAvailability(
      tester,
      AvailabilityServer(),
      photos: true,
      connection: ConnectionOffline(
        since: testNow.subtract(const Duration(minutes: 4)),
      ),
    );
    await matchesApp('t15b_offline');
  });
}

// Tables, the floor board, drawn at the prototype's 1280×800, to compare
// with its screens: `b01`, `b28`, `b23`, `b36`, `b21`, `b24`; `t9c_*` are
// ours. Thu 10 Dec 2026, 2:31 pm; b01's seven seated tables (the shared
// floor fixture, `floor_fixtures.dart`).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/table_display.dart';

import '../helpers/floor_fixtures.dart';
import '../helpers/floor_screen.dart';
import '../helpers/goldens.dart';
import '../helpers/pump_app.dart';
import '../helpers/staff_fixtures.dart';

void main() {
  golden('b01 Tables: Main Hall at Fit', (tester) async {
    await pumpFloor(tester);
    await matchesApp('b01_tables_floor');
  });

  golden('b28 signing in lands on Tables', (tester) async {
    await pumpFloor(tester, signedOut: true);
    await enterPin(tester, aisyahPin);
    await matchesApp('b28_sign_in_tables');
  });

  golden('b23 the Key open', (tester) async {
    await pumpFloor(tester);
    await tester.tap(find.text('Key'));
    await tester.pumpAndSettle();
    await matchesApp('b23_tables_key');
  });

  golden('b36 ⋯: Table display, Amount and Dining time', (tester) async {
    await pumpFloor(tester);
    await tester.tap(find.bySemanticsLabel('Table options'));
    await tester.pumpAndSettle();
    await matchesApp('b36_tables_more');
  });

  golden('b21 the Banquet Hall at Fit (70%)', (tester) async {
    final container = await pumpFloor(
      tester,
      catalog: floorCatalog(banquet: true),
    );
    container.read(floorAreaProvider.notifier).select(banquetHallId);
    await tester.pumpAndSettle();
    await matchesApp('b21_banquet_hall');
  });

  golden('b24 the Banquet Hall at 35%: names only', (tester) async {
    final container = await pumpFloor(
      tester,
      catalog: floorCatalog(banquet: true),
    );
    container.read(floorAreaProvider.notifier).select(banquetHallId);
    await tester.pumpAndSettle();
    final key = serviceViewKey(banquetHallId);
    final views = container.read(floorCamerasProvider.notifier);
    final fit = container.read(floorCamerasProvider)[key]!;
    // The floor's viewport: 1246 × 619, the safe area above its foot.
    final safe = FloorCameraMath.safe(const Size(1246, 619));
    final tables = [
      for (final table in container.read(floorViewProvider)!.areas.last.tables)
        FloorBoard.tableRect(table),
    ];
    views.put(
      key,
      FloorCameraMath.zoomTo(
        fit,
        .35,
        safe,
        FloorCameraMath.content(tables),
      ),
    );
    await tester.pumpAndSettle();
    await matchesApp('b24_banquet_far');
  });

  golden('t9c ⋯ offline: Edit floor plan off', (tester) async {
    await pumpFloor(
      tester,
      connection: ConnectionOffline(since: testNow),
    );
    await tester.tap(find.bySemanticsLabel('Table options'));
    await tester.pumpAndSettle();
    await matchesApp('t9c_more_offline');
  });

  golden('t9c Dining time and Guests', (tester) async {
    final container = await pumpFloor(tester);
    final display = container.read(tableDisplayProvider.notifier);
    await display.toggle(TableDisplay.amount);
    await display.toggle(TableDisplay.guests);
    await tester.pumpAndSettle();
    await matchesApp('t9c_display_guests');
  });

  golden('t9c Outdoor at Fit', (tester) async {
    await pumpFloor(tester);
    await tester.tap(find.text('Outdoor'));
    await tester.pumpAndSettle();
    await matchesApp('t9c_outdoor');
  });

  golden('t9c the lock screen: 7 / 18 tables occupied', (tester) async {
    await pumpFloor(tester, signedOut: true);
    await matchesApp('t9c_lock_occupied');
  });
}

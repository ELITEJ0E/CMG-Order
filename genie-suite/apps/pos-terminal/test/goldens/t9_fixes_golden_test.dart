// The floor with words longer than the prototype's (slice T9's fixes): no
// reference, all ours. Table names of 7 to 20 characters on every shape,
// free and seated; Main Hall and its neighbours with names that don't fit
// the area switch.
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';

import '../helpers/floor_editor_screen.dart';
import '../helpers/floor_fixtures.dart';
import '../helpers/floor_screen.dart';
import '../helpers/goldens.dart';

void main() {
  const names = {
    'T1': 'Terrace 12',
    'T2': 'Patio 1',
    'T7': 'Patio 2',
    'T3': 'Private Room Table 3',
    'T6': 'Terrace 14',
    'T5': 'Riverside Garden 105',
    'T10': 'Wine Cellar Table 10',
    'T11': 'Roof Terrace Left 11',
    'T12': 'Function Hall Top 12',
    'Outdoor': 'The Covered Terrace beside the Old Garden Gate',
    'Private Room': 'The Private Dining Rooms on the Second Floor',
  };

  golden('long names on the floor', (tester) async {
    await pumpFloor(tester, catalog: renamedFloor(names));
    await matchesApp('t9_fixes_long_names');
  });

  golden('long names in the far view', (tester) async {
    await pumpFloor(tester, catalog: renamedFloor(names));
    for (var i = 0; i < 3; i++) {
      await tester.tap(find.bySemanticsLabel('Zoom out'));
      await tester.pumpAndSettle();
    }
    await matchesApp('t9_fixes_long_names_far');
  });

  golden('long names in the editor', (tester) async {
    await pumpFloorEditor(tester, catalog: renamedFloor(names));
    await matchesApp('t9_fixes_long_names_editor');
  });

  golden('the floor in Malay', (tester) async {
    await pumpFloor(tester, language: AppLanguage.ms);
    await matchesApp('t9_fixes_floor_ms');
  });
}

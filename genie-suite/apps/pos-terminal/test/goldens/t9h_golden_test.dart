// The floor plan editor's areas, the banquet floor and saving, drawn at the
// prototype's 1280×800, to compare with its screens b16, b17 and b22;
// `t9h_*` is ours. Thu 10 Dec 2026, 2:31 pm; b12's seven tables seated
// (`floor_editor_screen.dart`).
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'dart:async';

import 'package:flutter/widgets.dart' show FocusManager;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show TextField;
import 'package:pos_terminal/features/tables/data/floor_repository.dart';

import '../helpers/floor_editor_screen.dart';
import '../helpers/floor_fixtures.dart';
import '../helpers/goldens.dart';
import '../helpers/order_screen.dart';

void main() {
  golden('b16 Add area', (tester) async {
    await pumpFloorEditor(tester);
    await _tap(tester, find.text('Area'));
    await matchesApp('b16_add_area');
  });

  golden('b17 Terrace added', (tester) async {
    await pumpFloorEditor(tester);
    await _addTerrace(tester);
    await matchesApp('b17_area_added');
  });

  golden('b22 the Banquet Hall', (tester) async {
    await pumpFloorEditor(
      tester,
      catalog: floorCatalog(banquet: true),
      seated: const [],
      areaId: banquetHallId,
    );
    await matchesApp('b22_edit_banquet');
  });

  golden('t9h an area name typed', (tester) async {
    await pumpFloorEditor(tester);
    await _tap(tester, find.text('Area'));
    await tester.enterText(find.byType(TextField), 'Terrace');
    // Not focused, so no caret.
    FocusManager.instance.primaryFocus?.unfocus();
    await tester.pumpAndSettle();
    await matchesApp('t9h_area_name_typed');
  });

  golden('t9h saving', (tester) async {
    final server = FakeFloorServer()..hold = Completer<void>();
    await pumpFloorEditor(tester, overrides: server.overrides);
    await _addTerrace(tester);
    await tester.tap(find.text('Save layout'));
    await tester.pump();
    // The spinner part way round; the button let go.
    await tester.pump(const Duration(milliseconds: 500));
    expect(find.text('Saving…'), findsOne);
    await matchesApp('t9h_saving');
    server.hold!.complete();
    await tester.pumpAndSettle();
  });

  golden('t9h a save offline', (tester) async {
    final server = FakeFloorServer()..failures.add(const FloorOffline());
    await pumpFloorEditor(tester, overrides: server.overrides);
    await _addTerrace(tester);
    await _tap(tester, find.text('Save layout'));
    final toast = find.text('Saving the floor plan needs a connection.');
    await pumpUntil(tester, () => toast.evaluate().isNotEmpty);
    expect(toast, findsOne);
    await matchesApp('t9h_save_offline');
  });

  golden('t9h a name the server refused', (tester) async {
    final server = FakeFloorServer()
      ..failures.add(FloorInvalid(const {'areas.0.tables.4.name': []}));
    await pumpFloorEditor(tester, overrides: server.overrides);
    await _tap(tester, tileFinder('T5'));
    await tester.enterText(find.byType(TextField), 'X9');
    FocusManager.instance.primaryFocus?.unfocus();
    await tester.pumpAndSettle();
    await _tap(tester, find.text('Save layout'));
    final toast = find.textContaining('the table name X9');
    await pumpUntil(tester, () => toast.evaluate().isNotEmpty);
    expect(toast, findsOne);
    await matchesApp('t9h_save_name_refused');
  });
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Future<void> _addTerrace(WidgetTester tester) async {
  await _tap(tester, find.text('Area'));
  await tester.enterText(find.byType(TextField), 'Terrace');
  await tester.pumpAndSettle();
  await _tap(tester, find.text('Add area').last);
}

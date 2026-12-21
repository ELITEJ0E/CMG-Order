import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/app/pos_app.dart';

/// Compares the whole app with `test/goldens/<name>.png`.
Future<void> matchesApp(String name) =>
    expectLater(find.byType(PosApp), matchesGoldenFile('$name.png'));

/// A golden test drawn with real shadows: flutter_test draws them hard by
/// default, which the shell's soft top bar, dialog and toast shadows are not.
void golden(String description, Future<void> Function(WidgetTester) body) {
  testWidgets(description, (tester) async {
    debugDisableShadows = false;
    try {
      await body(tester);
    } finally {
      debugDisableShadows = true;
    }
  });
}

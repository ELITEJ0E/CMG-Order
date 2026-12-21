import 'dart:io';

import 'package:test/test.dart';

import 'support/rule_cases.dart';

/// Every shared case file has its test here (`test/cases/<file>_test.dart`),
/// as the backend's `RuleFixturesTest` checks for its own: a case file added
/// to the backend fails this until the app's rules pass it too.
void main() {
  final caseFiles = {
    for (final entity in rulesDirectory.listSync())
      if (entity is File && entity.path.endsWith('.json'))
        entity.uri.pathSegments.last.replaceAll('.json', ''),
  };
  final testFiles = {
    for (final entity in Directory('test/cases').listSync())
      if (entity is File && entity.path.endsWith('_test.dart'))
        entity.uri.pathSegments.last.replaceAll('_test.dart', ''),
  };

  test('finds the shared cases in the backend', () {
    expect(caseFiles, isNotEmpty, reason: rulesDirectory.absolute.path);
  });

  test('has a test for every case file, and none for a file not there', () {
    expect(testFiles, unorderedEquals(caseFiles));
  });

  test('reads every case file the README lists', () {
    final readme = File('${rulesDirectory.path}/README.md').readAsStringSync();
    for (final file in caseFiles) {
      expect(readme, contains('`$file.json`'));
    }
  });
}

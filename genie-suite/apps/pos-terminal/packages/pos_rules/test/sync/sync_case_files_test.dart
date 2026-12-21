import 'dart:io';

import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import 'support/sync_cases.dart';

/// Every shared sync case file is run here (`test/sync/cases/<file>_test.dart`,
/// hyphens as underscores)
/// or deferred to the slice that ports its reducer: a case file added to the
/// backend fails this until it is one or the other, and a command type added
/// fails it until the app parses it or defers it.
void main() {
  final caseFiles = {
    for (final entity in Directory('${syncDirectory.path}/cases').listSync())
      if (entity is File && entity.path.endsWith('.json'))
        entity.uri.pathSegments.last.replaceAll('.json', ''),
  };
  // A Dart file's name has underscores where its case file's has hyphens
  // (`tax_invoices_test.dart` runs `tax-invoices.json`).
  final testFiles = {
    for (final entity in Directory('test/sync/cases').listSync())
      if (entity is File && entity.path.endsWith('_test.dart'))
        entity.uri.pathSegments.last
            .replaceAll('_test.dart', '')
            .replaceAll('_', '-'),
  };
  final schemaTypes = {
    for (final entity in Directory('${syncDirectory.path}/commands').listSync())
      if (entity is File && entity.path.endsWith('.schema.json'))
        entity.uri.pathSegments.last.replaceAll('.schema.json', ''),
  };

  test('finds the shared sync cases in the backend', () {
    expect(caseFiles, isNotEmpty, reason: syncDirectory.absolute.path);
  });

  test('lists every case file, as the backend does', () {
    expect(caseFileNames, unorderedEquals(caseFiles));
  });

  test('runs or defers every case file, never both', () {
    expect({...runFiles, ...deferredFiles.keys}, unorderedEquals(caseFiles));
    expect(runFiles.toSet().intersection(deferredFiles.keys.toSet()), isEmpty);
  });

  test('has a test for each file it runs, and none for another', () {
    expect(testFiles, unorderedEquals(runFiles));
  });

  test('reads every case file the README lists', () {
    final readme = File('${syncDirectory.path}/README.md').readAsStringSync();
    for (final file in caseFiles) {
      expect(readme, contains('`cases/$file.json`'));
    }
  });

  test('knows every command type the contracts have', () {
    expect(CommandTypes.known, unorderedEquals(schemaTypes));
  });

  test('parses or defers every command type, never both', () {
    final parsed = CommandTypes.known.where(
      (type) => !deferredCommands.containsKey(type),
    );
    expect({...parsed, ...deferredCommands.keys}, unorderedEquals(schemaTypes));
    for (final type in deferredCommands.keys) {
      expect(CommandTypes.known, contains(type));
    }
  });

  group("the README's tables", () {
    final readme = File('${syncDirectory.path}/README.md').readAsStringSync();
    final section = readme
        .split('## Refused, or applied and flagged')[1]
        .split('## Shared cases')[0];
    final tables = section.split(
      RegExp(r'^\| (?:Code|Flag) \|', multiLine: true),
    );
    List<String> codesOf(String table) => [
      for (final match in RegExp(
        r'^\| `([a-z_]+)` \|',
        multiLine: true,
      ).allMatches(table))
        match.group(1)!,
    ];

    test('are the refusals and the flags', () => expect(tables, hasLength(3)));

    test('list the rejection codes', () {
      expect(
        RejectionCode.values.map((code) => code.value),
        unorderedEquals(codesOf(tables[1])),
      );
    });

    test('list the flag codes', () {
      expect(
        FlagCode.values.map((code) => code.value),
        unorderedEquals(codesOf(tables[2])),
      );
    });
  });

  test('skips no case in a file it runs', () {
    final skipped = [
      for (final file in runFiles)
        for (final syncCase in readCases(file))
          if (syncCase.deferredTo != null) '$file: ${syncCase.name}',
    ];
    expect(
      skipped,
      isEmpty,
      reason:
          'a file is run once the app applies every command of its cases '
          '(T8 brought the last of them: voids and refunds)',
    );
  });
}

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:json_schema/json_schema.dart';
import 'package:pos_rules/pos_rules.dart';

import 'placeholders.dart';
import 'release_scenarios.dart';
import 'scenario_run.dart';

const _save = bool.fromEnvironment('SAVE_RELEASE');
const _check = bool.fromEnvironment('CHECK_RELEASE');
const _build = String.fromEnvironment('RELEASE_BUILD');
const _capturedOn = String.fromEnvironment('RELEASE_DATE');

const _releases = '../pos/resources/contracts/terminal/releases';
const _contracts = '../pos/resources/contracts/sync';
const _schemaId = 'https://pos.genie.test/contracts/sync/';

typedef Files = Map<String, String>;

String _version() {
  final match = RegExp(
    r'^version:\s*(\d+\.\d+\.\d+)',
    multiLine: true,
  ).firstMatch(File('pubspec.yaml').readAsStringSync());
  return match!.group(1)!;
}

String _pretty(Object? json) =>
    '${const JsonEncoder.withIndent('  ').convert(json)}\n';

String _fileName(int index, ScenarioRun run) =>
    'runs/${(index + 1).toString().padLeft(2, '0')}-${run.name}.json';

List<String> _typesOf(List<ScenarioRun> runs) => ({
  for (final run in runs)
    for (final command in run.commands) command['type']! as String,
}.toList()..sort());

Files capture({String build = '', String capturedOn = ''}) {
  final runs = releaseScenarios();
  final ids = idPlaceholders();
  return {
    'manifest.json': _pretty({
      'version': _version(),
      'build': build,
      'captured_on': capturedOn,
      'runs': [for (final (i, run) in runs.indexed) _fileName(i, run)],
      'types': _typesOf(runs),
    }),
    for (final (i, run) in runs.indexed)
      _fileName(i, run): _pretty({
        'description': run.description,
        'commands': withPlaceholders(run.commands, ids),
        'flags': run.flags,
      }),
  };
}

Files readSaved(String version) {
  final directory = Directory('$_releases/$version');
  if (!directory.existsSync()) return {};
  return {
    for (final file in directory.listSync(recursive: true).whereType<File>())
      file.path.substring(directory.path.length + 1): file.readAsStringSync(),
  };
}

List<String> differences(Files captured, Files saved) {
  Object? stable(String text) {
    final json = jsonDecode(text);
    return json is Map<String, Object?>
        ? ({...json}
            ..remove('build')
            ..remove('captured_on'))
        : json;
  }

  return [
    for (final path in {...captured.keys, ...saved.keys}.toList()..sort())
      if (!captured.containsKey(path))
        '$path is saved but no longer captured'
      else if (!saved.containsKey(path))
        '$path is captured but not saved'
      else if (jsonEncode(stable(captured[path]!)) !=
          jsonEncode(stable(saved[path]!)))
        '$path differs',
  ];
}

void main() {
  final schemas = <String, JsonSchema>{};
  Map<String, dynamic> read(String path) =>
      jsonDecode(File('$_contracts/$path').readAsStringSync())
          as Map<String, dynamic>;
  JsonSchema schema(String path) => schemas.putIfAbsent(
    path,
    () => JsonSchema.create(
      read(path),
      schemaVersion: SchemaVersion.draft2020_12,
      refProvider: RefProvider.sync((ref) {
        final url = Uri.parse(ref).removeFragment().toString();
        return url.startsWith(_schemaId)
            ? read(url.substring(_schemaId.length))
            : null;
      }),
    ),
  );
  List<String> errors(JsonSchema schema, Object? instance) => [
    for (final error in schema.validate(instance).errors) error.toString(),
  ];

  test('the scenarios send every command type the app sends', () {
    final types = _typesOf(releaseScenarios());
    expect(
      CommandTypes.known.toSet().difference(types.toSet()),
      isEmpty,
      reason: 'a command type no scenario sends',
    );
    expect(types.toSet().difference(CommandTypes.known.toSet()), isEmpty);
  });

  test('every run applies cleanly: no command is rejected', () {
    expect(releaseScenarios, returnsNormally);
  });

  test('every command parses, and is its type\'s schema', () {
    final envelope = schema('envelope.schema.json');
    for (final run in releaseScenarios()) {
      for (final command in run.commands) {
        final type = command['type']! as String;
        expect(
          errors(envelope, command),
          isEmpty,
          reason: '${run.name} $type: envelope',
        );
        expect(
          errors(schema('commands/$type.schema.json'), command['payload']),
          isEmpty,
          reason: '${run.name} $type: payload',
        );
        expect(
          () => SyncCommand.parse(CommandEnvelope.fromJson(command)),
          returnsNormally,
          reason: '${run.name} $type: parse',
        );
      }
    }
  });

  test('capturing twice writes the same bytes', () {
    expect(capture(), capture());
  });

  test('a changed command under the same version is not the saved release', () {
    final saved = capture();
    final path = saved.keys.firstWhere((path) => path.startsWith('runs/'));
    final changed = {
      ...saved,
      path: saved[path]!.replaceFirst('"type"', '"kind"'),
    };
    expect(differences(saved, changed), ['$path differs']);
    expect(differences(saved, saved), isEmpty);
    expect(differences(saved, {...saved, 'manifest.json': '{}'}), isNotEmpty);
  });

  test('a placeholder stands for every id the scenarios hold', () {
    final text = capture().entries
        .where((entry) => entry.key.startsWith('runs/'))
        .map((entry) => entry.value)
        .join();
    for (final id in idPlaceholders().keys) {
      expect(text, isNot(contains(id)));
    }
  });

  if (_save) {
    test('save the release', () {
      final captured = capture(build: _build, capturedOn: _capturedOn);
      final version = _version();
      final saved = readSaved(version);
      if (saved.isNotEmpty) {
        final changed = differences(captured, saved);
        if (changed.isNotEmpty) {
          fail(
            'Release $version is saved and differs: ${changed.join(', ')}. '
            'A saved release never changes: bump the version in pubspec.yaml.',
          );
        }
        return;
      }
      for (final MapEntry(:key, :value) in captured.entries) {
        File('$_releases/$version/$key')
          ..createSync(recursive: true)
          ..writeAsStringSync(value);
      }
    });
  } else {
    test(
      'the saved release is the one the app sends',
      skip: _check ? false : 'checked by tool/install staging',
      () {
        final version = _version();
        final saved = readSaved(version);
        expect(
          saved,
          isNotEmpty,
          reason: 'Release $version is not saved: run tool/save-release.',
        );
        expect(
          differences(capture(), saved),
          isEmpty,
          reason:
              'Release $version differs from what the app sends: bump the '
              'version in pubspec.yaml, then run tool/save-release.',
        );
      },
    );
  }
}

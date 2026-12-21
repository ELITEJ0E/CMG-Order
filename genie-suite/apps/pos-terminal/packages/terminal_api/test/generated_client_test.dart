import 'dart:io';

import 'package:test/test.dart';

void main() {
  test(
    'the generated client is what the pinned openapi.json gives',
    () async {
      // swagger_parser regenerates in memory and compares every file: a
      // changed document, an edited generated file or a new generator
      // version all fail here until `tool/client.sh update` is run.
      final result = await Process.run(Platform.resolvedExecutable, [
        'run',
        'swagger_parser',
        '--check',
      ]);
      expect(
        result.exitCode,
        0,
        reason: '${result.stdout}\n${result.stderr}\n'
            'Regenerate with tool/client.sh update (packages/terminal_api).',
      );
    },
    timeout: const Timeout(Duration(minutes: 3)),
  );
}

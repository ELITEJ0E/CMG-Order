import 'dart:io';

import 'package:test/test.dart';

/// Money is whole sen and rates basis points: no figure may pass through a
/// floating-point number, as none does in the backend. This reads the
/// package's code (strings and comments left out) for anything that makes or
/// takes one.
void main() {
  final floatingPoint = <RegExp, String>{
    RegExp(r'\bdouble\b'): 'the double type',
    RegExp(r'\bnum\b'): 'the num type (an int or a double)',
    RegExp(r'\.toDouble\('): 'toDouble()',
    RegExp(r'\.(round|floor|ceil|truncate)\('): 'rounding a double',
    RegExp('(?<![~/])/(?!/)'): 'division with /, which gives a double',
    RegExp(r'\b\d+\.\d+|\b\d+[eE][+-]?\d+\b'): 'a double literal',
  };

  String codeOf(String line) => line
      .replaceAll(RegExp("r'[^']*'"), "''")
      .replaceAll(RegExp(r"'(?:[^'\\]|\\.)*'"), "''")
      .replaceAll(RegExp(r'"(?:[^"\\]|\\.)*"'), '""')
      .replaceFirst(RegExp('//.*'), '');

  final sources = Directory('lib')
      .listSync(recursive: true)
      .whereType<File>()
      .where((file) => file.path.endsWith('.dart'));

  test('reads the package', () => expect(sources, isNotEmpty));

  for (final file in sources) {
    test('${file.path} uses no floating-point number', () {
      final found = <String>[];
      final lines = file.readAsLinesSync();
      for (var number = 1; number <= lines.length; number++) {
        final code = codeOf(lines[number - 1]);
        for (final MapEntry(key: pattern, value: what)
            in floatingPoint.entries) {
          if (pattern.hasMatch(code)) found.add('line $number: $what');
        }
      }
      expect(found, isEmpty);
    });
  }

  test('finds each kind, and nothing in strings or comments', () {
    bool flags(String line) =>
        floatingPoint.keys.any((pattern) => pattern.hasMatch(codeOf(line)));

    for (final line in [
      'double x = 0;',
      'num y = 0;',
      'a.toDouble()',
      'x.round()',
      'final x = a / b;',
      'x /= 2;',
      'final rate = 1.5;',
      'final big = 1e3;',
    ]) {
      expect(flags(line), isTrue, reason: line);
    }
    for (final line in [
      'final q = a ~/ b;',
      "final p = RegExp(r'[./a-z]');",
      "final s = 'a / b, 1.5 double';",
      'final x = a; // a / b, 1.5',
      '/// A double is never used.',
    ]) {
      expect(flags(line), isFalse, reason: line);
    }
  });
}

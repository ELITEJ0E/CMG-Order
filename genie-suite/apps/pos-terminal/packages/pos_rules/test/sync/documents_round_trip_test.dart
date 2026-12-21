import 'dart:convert';

import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import 'support/sync_cases.dart';

/// Every document in the shared cases (each case's state and expected
/// record, in every file, run here or not) reads and writes back as the same
/// JSON, key order aside: the four documents are modelled whole.
void main() {
  for (final file in caseFileNames) {
    group('$file.json', () {
      for (final syncCase in readCases(file)) {
        for (final (which, document) in [
          ('state', syncCase.state),
          ('expected', syncCase.expected),
        ]) {
          if (document == null) continue;
          test('${syncCase.name}: $which', () {
            // An order_merge case's record is {into, from}: two orders, or
            // null for one not found.
            final orders = syncCase.isMerge
                ? [
                    for (final side in ['into', 'from'])
                      if (document[side] != null) document[side]!,
                  ]
                : [document];
            for (final order in orders) {
              final read = RecordDocument.fromJson(syncCase.record, order);
              expect(read.recordType, syncCase.record);
              expect(read.toJson(), order);
              // Through text too, as the app stores and the server sends it.
              expect(jsonDecode(jsonEncode(read.toJson())), order);
            }
          });
        }
      }
    });
  }

  test('refuses a document that is not one, naming the member', () {
    expect(
      () => RecordDocument.fromJson(RecordType.businessDay, {'id': 1}),
      throwsA(
        isA<FormatException>().having(
          (error) => error.message,
          'message',
          contains('business_day.id'),
        ),
      ),
    );
  });
}

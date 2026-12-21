import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// Screens reach orders through `orderBookProvider` alone, which follows the
/// till's mode (T16). One that named a store or the outbox itself could ring
/// practice as a sale, or show real orders in training: it fails here.
void main() {
  /// The files outside `features/sync` whose commands and records are always
  /// the outlet's, in training or not.
  const outletOnly = {
    'lib/features/cash_setup/domain/drawer.dart',
    'lib/features/lock/domain/business_day.dart',
    'lib/features/orders/domain/order_history.dart',
    'lib/features/shell/domain/training_mode.dart',
    'lib/features/shell/domain/training_notice.dart',
    'lib/features/staff/domain/clock.dart',
  };

  /// The files whose orders are always practice ones, in training or not
  /// (T16b): practice history, read only with the practice book, and the
  /// clearing, refused by the store while a session is open.
  const practiceOnly = {
    'lib/features/orders/data/practice_history.dart',
    'lib/features/shell/ui/training_flows.dart',
  };
  final allowed = {...outletOnly, ...practiceOnly};
  final doors = RegExp(
    r'\b(recordStoreProvider|syncOutboxProvider|practiceStoreProvider|'
    'outletOrdersProvider|outletOpenOrdersProvider|'
    'outletKitchenOrdersProvider|practiceOpenOrdersProvider|'
    'practiceKitchenOrdersProvider|loadReducerContext|loadPracticeContext|'
    r'nextOrderNumber|storedOrders|practiceOrders)\b',
  );

  final sources = [
    for (final file in Directory('lib').listSync(recursive: true))
      if (file is File &&
          file.path.endsWith('.dart') &&
          !file.path.endsWith('.g.dart') &&
          !file.path.startsWith('lib/features/sync/') &&
          !file.path.startsWith('lib/core/database/'))
        file,
  ];

  test('only the order book opens a door to orders', () {
    expect(sources.length, greaterThan(100), reason: 'run from the app');
    final naming = {
      for (final file in sources)
        if (doors.hasMatch(file.readAsStringSync())) file.path,
    };
    expect(naming.difference(allowed), isEmpty);
    expect(allowed.difference(naming), isEmpty, reason: 'no longer needed');
  });
}

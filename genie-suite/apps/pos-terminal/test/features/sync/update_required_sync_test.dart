import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/network/update_required.dart';

import '../../helpers/till.dart';

void main() {
  late Till till;

  setUp(() async {
    till = Till();
    await till.pairAndSync();
  });

  test('every call carries the version, pairing included', () async {
    await till.sync();

    expect(till.server.appVersions, isNotEmpty);
    expect(till.server.appVersions.toSet(), {'0.1.0+1'});
  });

  test('a 426 on the pull is its own answer: the outbox drains, nothing is '
      'blocked or failed', () async {
    final id = await till.openOrder();
    till.server.minimumVersion = '1.2.0';

    await till.sync();

    expect(till.server.orders.keys, contains(id));
    expect(await till.pending(), isEmpty);
    expect(till.status.blocked, isFalse);
    expect(till.status.failure, isNull);
    expect(till.status.retryAt, isNull);
    expect(await till.state(), isNotNull);
    expect(till.container.read(appUpdateRequiredProvider), (
      minimumVersion: '1.2.0',
    ));
  });

  test('the cursor stays where it was', () async {
    final before = (await till.state())!.cursor;
    till.server.minimumVersion = '1.2.0';

    await till.sync();

    expect((await till.state())!.cursor, before);
  });

  test('orders made after the 426 are still sent', () async {
    till.server.minimumVersion = '1.2.0';
    await till.sync();

    final id = await till.openOrder();
    await till.sync();

    expect(till.server.orders.keys, contains(id));
    expect(await till.pending(), isEmpty);
    expect(till.container.read(appUpdateRequiredProvider), isNotNull);
  });

  test('a later pull that succeeds clears it', () async {
    till.server.minimumVersion = '1.2.0';
    await till.sync();
    expect(till.container.read(appUpdateRequiredProvider), isNotNull);

    till.server.minimumVersion = null;
    await till.sync();

    expect(till.container.read(appUpdateRequiredProvider), isNull);
  });
}

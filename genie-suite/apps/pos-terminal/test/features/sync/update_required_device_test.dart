import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/network/update_required.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/staff/domain/staff_sync.dart';

import '../../helpers/till.dart';

void main() {
  late Till till;

  setUp(() async {
    till = Till();
    await till.pairAndSync();
  });

  test('a 426 on GET /device at app start leaves the tablet paired, with its '
      'token and data, and sets the banner', () async {
    final deviceBefore = (await till.container
        .read(deviceRepositoryProvider)
        .current())!;
    final cursorBefore = (await till.state())!.cursor;
    final catalogBefore = await till.catalog();
    till.server.minimumVersion = '1.2.0';

    till.container.read(staffSyncProvider);
    await till.container.read(staffSyncProvider.notifier).refresh();
    await pumpEventQueue();

    expect(till.container.read(appUpdateRequiredProvider), (
      minimumVersion: '1.2.0',
    ));
    expect(
      till.container.read(deviceSessionProvider).value?.id,
      deviceBefore.id,
    );
    expect(
      (await till.container.read(deviceRepositoryProvider).current())?.id,
      deviceBefore.id,
    );
    expect(await till.api.credentials.readToken(), isNotNull);
    expect((await till.state())!.cursor, cursorBefore);
    expect(
      [for (final item in (await till.catalog())!.items) item.code],
      [for (final item in catalogBefore!.items) item.code],
    );
  });
}

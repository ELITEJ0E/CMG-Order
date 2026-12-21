import 'package:dio/dio.dart';
import 'package:drift/drift.dart' show driftRuntimeOptions;
import 'package:drift/native.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/config/app_config.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/app_version.dart';
import 'package:pos_terminal/core/network/device_credentials.dart';
import 'package:pos_terminal/core/network/device_token.dart';
import 'package:pos_terminal/core/network/update_required.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/pairing/data/device_description.dart';

import 'fake_http.dart';
import 'fakes.dart';
import 'photos.dart';

/// The data layer for real (the generated client, the interceptors, the
/// local store in memory, the device session) over [adapter]. The clock is
/// `now`, or `clock` when it must move; `overrides` come last.
class ApiHarness {
  new({
    ResponseBody Function(RequestOptions)? respond,
    DateTime? now,
    DateTime Function()? clock,
    List<Override> overrides = const [],
  }) : adapter = FakeAdapter(respond ?? (o) => jsonBody(200, {})),
       database = AppDatabase(NativeDatabase.memory()),
       credentials = MemoryDeviceCredentials() {
    driftRuntimeOptions.dontWarnAboutMultipleDatabases = true;
    final at = now ?? DateTime(2026, 12, 10, 14, 31);
    _overrides = [
      appConfigProvider.overrideWithValue(_config),
      appDatabaseProvider.overrideWithValue(database),
      deviceCredentialsProvider.overrideWithValue(credentials),
      clockProvider.overrideWithValue(clock ?? () => at),
      deviceDescriptionProvider.overrideWith(
        (ref) async => const DeviceDescription(
          name: 'Samsung SM-X200',
          platform: 'android',
          appVersion: '0.1.0+1',
        ),
      ),
      appVersionProvider.overrideWith((ref) async => '0.1.0+1'),
      terminalDioProvider.overrideWith(
        (ref) => createTerminalDio(
          _config,
          adapter: adapter,
          deviceToken: DeviceTokenInterceptor(
            credentials: credentials,
            onRevoked: () =>
                ref.read(deviceRevocationsProvider.notifier).report(),
          ),
          appVersion: AppVersionInterceptor(
            version: () => ref.read(appVersionProvider.future),
          ),
          updateRequired: UpdateRequiredInterceptor(
            onRequired: (minimum) =>
                ref.read(appUpdateRequiredProvider.notifier).report(minimum),
            onCurrent: () {
              if (ref.read(appUpdateRequiredProvider) != null) {
                ref.read(appUpdateRequiredProvider.notifier).clear();
              }
            },
          ),
        ),
      ),
      // The photo store neither downloads nor touches a folder unless a
      // test gives its own.
      if (!overrides.any((o) => o.origin == catalogPhotosProvider))
        catalogPhotosProvider.overrideWith(FixedCatalogPhotos.new),
      // Unpairing empties the photo folder: a folder of the test's own.
      if (!overrides.any((o) => o.origin == catalogPhotoDirectoryProvider))
        catalogPhotoDirectoryProvider.overrideWith(
          (ref) async => photoFolder(),
        ),
      ...overrides,
    ];
    container = ProviderContainer(overrides: _overrides);
    addTearDown(() async {
      container.dispose();
      await database.close();
    });
  }

  late final List<Override> _overrides;

  /// The app started again over the same store, credentials and server: a
  /// new container with none of the first one's memory. Disposed after the
  /// test, before the store closes.
  ProviderContainer restart() {
    final again = ProviderContainer(overrides: _overrides);
    addTearDown(again.dispose);
    return again;
  }

  static final _config = AppConfig.parse(
    flavor: 'dev',
    apiBaseUrl: 'http://10.0.2.2:8004',
    debugBuild: true,
  );

  final FakeAdapter adapter;
  final AppDatabase database;
  final MemoryDeviceCredentials credentials;
  late final ProviderContainer container;
}

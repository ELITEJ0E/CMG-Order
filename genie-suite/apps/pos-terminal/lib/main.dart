import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/app/pos_app.dart';
import 'package:pos_terminal/core/config/app_config.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final config = AppConfig.fromEnvironment();

  await SystemChrome.setPreferredOrientations(const [
    DeviceOrientation.landscapeLeft,
    DeviceOrientation.landscapeRight,
  ]);
  // A counter tablet shows the POS only: the system bars come back with a
  // swipe from the edge, and hide again.
  await SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);

  final settingsStore = await DeviceSettingsStore.open();
  final database = AppDatabase.open();

  runApp(
    ProviderScope(
      overrides: [
        appConfigProvider.overrideWithValue(config),
        deviceSettingsStoreProvider.overrideWithValue(settingsStore),
        appDatabaseProvider.overrideWithValue(database),
      ],
      child: const PosApp(),
    ),
  );
}

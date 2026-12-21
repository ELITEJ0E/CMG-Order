import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:shared_preferences_platform_interface/in_memory_shared_preferences_async.dart';
import 'package:shared_preferences_platform_interface/shared_preferences_async_platform_interface.dart';

void main() {
  setUp(() {
    SharedPreferencesAsyncPlatform.instance =
        InMemorySharedPreferencesAsync.empty();
  });

  test('a new device has English and the top bar', () async {
    final store = await DeviceSettingsStore.open();
    expect(store.read(), const DeviceSettings());
    expect(store.read().language, AppLanguage.en);
    expect(store.read().layout, NavLayout.topBar);
    expect(store.read().tableDisplay.shown, [
      TableDisplay.amount,
      TableDisplay.diningTime,
    ]);
  });

  test('settings are kept across restarts', () async {
    const settings = DeviceSettings(
      language: AppLanguage.zh,
      layout: NavLayout.sideRail,
      tableDisplay: TableDisplayChoice([TableDisplay.guests]),
    );
    await (await DeviceSettingsStore.open()).write(settings);
    expect((await DeviceSettingsStore.open()).read(), settings);
  });

  test('an unknown stored value reads as the default', () async {
    SharedPreferencesAsyncPlatform.instance =
        InMemorySharedPreferencesAsync.withData({
          DeviceSettingsStore.languageKey: 'tl',
          DeviceSettingsStore.layoutKey: 'bottomBar',
          DeviceSettingsStore.tableDisplayKey: <String>['covers'],
        });
    expect((await DeviceSettingsStore.open()).read(), const DeviceSettings());
  });
}

import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:shared_preferences/shared_preferences.dart';

part 'device_settings_store.g.dart';

/// Keeps [DeviceSettings] in Android's shared preferences.
///
/// An unknown stored value (from a newer or older build) reads as the
/// default, never as an error.
class DeviceSettingsStore {
  new(this._prefs);

  static const languageKey = 'device.language';
  static const layoutKey = 'device.navLayout';
  static const tableDisplayKey = 'device.tableDisplay';
  static const Set<String> keys = {languageKey, layoutKey, tableDisplayKey};

  final SharedPreferencesWithCache _prefs;

  static Future<DeviceSettingsStore> open() async => DeviceSettingsStore(
    await SharedPreferencesWithCache.create(
      cacheOptions: const SharedPreferencesWithCacheOptions(allowList: keys),
    ),
  );

  DeviceSettings read() {
    const defaults = DeviceSettings();
    return DeviceSettings(
      language:
          AppLanguage.values.asNameMap()[_prefs.getString(languageKey)] ??
          defaults.language,
      layout:
          NavLayout.values.asNameMap()[_prefs.getString(layoutKey)] ??
          defaults.layout,
      tableDisplay: TableDisplayChoice.of([
        for (final name
            in _prefs.getStringList(tableDisplayKey) ?? const <String>[])
          ?TableDisplay.values.asNameMap()[name],
      ]),
    );
  }

  Future<void> write(DeviceSettings settings) async {
    await _prefs.setString(languageKey, settings.language.name);
    await _prefs.setString(layoutKey, settings.layout.name);
    await _prefs.setStringList(tableDisplayKey, [
      for (final display in settings.tableDisplay.shown) display.name,
    ]);
  }
}

/// The opened store. `main()` opens it before the first frame and overrides
/// this, so the first frame is already in the right language and layout.
@Riverpod(keepAlive: true)
DeviceSettingsStore deviceSettingsStore(Ref ref) => throw StateError(
  'deviceSettingsStoreProvider is set by main() (or a test).',
);

/// This device's settings; changing one saves it.
@Riverpod(keepAlive: true)
class DeviceSettingsController extends _$DeviceSettingsController {
  @override
  DeviceSettings build() => ref.watch(deviceSettingsStoreProvider).read();

  Future<void> setLanguage(AppLanguage language) =>
      _save(state.copyWith(language: language));

  Future<void> setLayout(NavLayout layout) =>
      _save(state.copyWith(layout: layout));

  Future<void> setTableDisplay(TableDisplayChoice choice) =>
      _save(state.copyWith(tableDisplay: choice));

  Future<void> _save(DeviceSettings next) async {
    state = next;
    await ref.read(deviceSettingsStoreProvider).write(next);
  }
}

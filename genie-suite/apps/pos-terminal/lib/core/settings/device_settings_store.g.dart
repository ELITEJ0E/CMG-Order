// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'device_settings_store.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The opened store. `main()` opens it before the first frame and overrides
/// this, so the first frame is already in the right language and layout.

@ProviderFor(deviceSettingsStore)
final deviceSettingsStoreProvider = DeviceSettingsStoreProvider._();

/// The opened store. `main()` opens it before the first frame and overrides
/// this, so the first frame is already in the right language and layout.

final class DeviceSettingsStoreProvider
    extends
        $FunctionalProvider<
          DeviceSettingsStore,
          DeviceSettingsStore,
          DeviceSettingsStore
        >
    with $Provider<DeviceSettingsStore> {
  /// The opened store. `main()` opens it before the first frame and overrides
  /// this, so the first frame is already in the right language and layout.
  DeviceSettingsStoreProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'deviceSettingsStoreProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$deviceSettingsStoreHash();

  @$internal
  @override
  $ProviderElement<DeviceSettingsStore> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  DeviceSettingsStore create(Ref ref) {
    return deviceSettingsStore(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(DeviceSettingsStore value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<DeviceSettingsStore>(value),
    );
  }
}

String _$deviceSettingsStoreHash() =>
    r'38b69010a98efb46cca6722faf32563f59f0c2e5';

/// This device's settings; changing one saves it.

@ProviderFor(DeviceSettingsController)
final deviceSettingsControllerProvider = DeviceSettingsControllerProvider._();

/// This device's settings; changing one saves it.
final class DeviceSettingsControllerProvider
    extends $NotifierProvider<DeviceSettingsController, DeviceSettings> {
  /// This device's settings; changing one saves it.
  DeviceSettingsControllerProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'deviceSettingsControllerProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$deviceSettingsControllerHash();

  @$internal
  @override
  DeviceSettingsController create() => DeviceSettingsController();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(DeviceSettings value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<DeviceSettings>(value),
    );
  }
}

String _$deviceSettingsControllerHash() =>
    r'896fb916c4e463c1204a82c5d2988b6e113ce80a';

/// This device's settings; changing one saves it.

abstract class _$DeviceSettingsController extends $Notifier<DeviceSettings> {
  DeviceSettings build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<DeviceSettings, DeviceSettings>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<DeviceSettings, DeviceSettings>,
              DeviceSettings,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

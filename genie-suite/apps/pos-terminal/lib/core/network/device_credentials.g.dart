// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'device_credentials.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The device's secrets. `main()` uses [SecureDeviceCredentials]; tests
/// override it with an in-memory one.

@ProviderFor(deviceCredentials)
final deviceCredentialsProvider = DeviceCredentialsProvider._();

/// The device's secrets. `main()` uses [SecureDeviceCredentials]; tests
/// override it with an in-memory one.

final class DeviceCredentialsProvider
    extends
        $FunctionalProvider<
          DeviceCredentials,
          DeviceCredentials,
          DeviceCredentials
        >
    with $Provider<DeviceCredentials> {
  /// The device's secrets. `main()` uses [SecureDeviceCredentials]; tests
  /// override it with an in-memory one.
  DeviceCredentialsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'deviceCredentialsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$deviceCredentialsHash();

  @$internal
  @override
  $ProviderElement<DeviceCredentials> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  DeviceCredentials create(Ref ref) {
    return deviceCredentials(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(DeviceCredentials value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<DeviceCredentials>(value),
    );
  }
}

String _$deviceCredentialsHash() => r'49e6204d8b926222574c4c94df673fad52bd3b4d';

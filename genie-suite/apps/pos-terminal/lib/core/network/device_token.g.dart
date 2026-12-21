// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'device_token.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Counts the backend's answers that this device's token is revoked. The
/// device session listens, and unpairs the device on the first.

@ProviderFor(DeviceRevocations)
final deviceRevocationsProvider = DeviceRevocationsProvider._();

/// Counts the backend's answers that this device's token is revoked. The
/// device session listens, and unpairs the device on the first.
final class DeviceRevocationsProvider
    extends $NotifierProvider<DeviceRevocations, int> {
  /// Counts the backend's answers that this device's token is revoked. The
  /// device session listens, and unpairs the device on the first.
  DeviceRevocationsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'deviceRevocationsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$deviceRevocationsHash();

  @$internal
  @override
  DeviceRevocations create() => DeviceRevocations();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(int value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<int>(value),
    );
  }
}

String _$deviceRevocationsHash() => r'84146d7e8d080534341ad0234e1ef42b97b5ab40';

/// Counts the backend's answers that this device's token is revoked. The
/// device session listens, and unpairs the device on the first.

abstract class _$DeviceRevocations extends $Notifier<int> {
  int build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<int, int>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<int, int>,
              int,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

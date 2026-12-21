// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'device_status.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The counter's devices (call 17). None until T12 wires the tablet's own
/// (printers, scanner, drawer kick): Devices then shows "No devices set up
/// on this counter yet." The g06 golden overrides it with the prototype's.

@ProviderFor(DeviceStatusList)
final deviceStatusListProvider = DeviceStatusListProvider._();

/// The counter's devices (call 17). None until T12 wires the tablet's own
/// (printers, scanner, drawer kick): Devices then shows "No devices set up
/// on this counter yet." The g06 golden overrides it with the prototype's.
final class DeviceStatusListProvider
    extends $NotifierProvider<DeviceStatusList, List<DeviceStatus>> {
  /// The counter's devices (call 17). None until T12 wires the tablet's own
  /// (printers, scanner, drawer kick): Devices then shows "No devices set up
  /// on this counter yet." The g06 golden overrides it with the prototype's.
  DeviceStatusListProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'deviceStatusListProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$deviceStatusListHash();

  @$internal
  @override
  DeviceStatusList create() => DeviceStatusList();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(List<DeviceStatus> value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<List<DeviceStatus>>(value),
    );
  }
}

String _$deviceStatusListHash() => r'c7b17a4f25b0aa57684425fae98a480723fd37fb';

/// The counter's devices (call 17). None until T12 wires the tablet's own
/// (printers, scanner, drawer kick): Devices then shows "No devices set up
/// on this counter yet." The g06 golden overrides it with the prototype's.

abstract class _$DeviceStatusList extends $Notifier<List<DeviceStatus>> {
  List<DeviceStatus> build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<List<DeviceStatus>, List<DeviceStatus>>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<List<DeviceStatus>, List<DeviceStatus>>,
              List<DeviceStatus>,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

/// The rail's Devices badge: how many are not ready ("1 issue"), none at 0.

@ProviderFor(deviceIssues)
final deviceIssuesProvider = DeviceIssuesProvider._();

/// The rail's Devices badge: how many are not ready ("1 issue"), none at 0.

final class DeviceIssuesProvider extends $FunctionalProvider<int, int, int>
    with $Provider<int> {
  /// The rail's Devices badge: how many are not ready ("1 issue"), none at 0.
  DeviceIssuesProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'deviceIssuesProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$deviceIssuesHash();

  @$internal
  @override
  $ProviderElement<int> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  int create(Ref ref) {
    return deviceIssues(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(int value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<int>(value),
    );
  }
}

String _$deviceIssuesHash() => r'50e1b67537f7bacadc6c18db8098e96a5439c15b';

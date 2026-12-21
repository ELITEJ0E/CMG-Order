// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'device_description.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Reads this tablet's [DeviceDescription]. Tests override it.

@ProviderFor(deviceDescription)
final deviceDescriptionProvider = DeviceDescriptionProvider._();

/// Reads this tablet's [DeviceDescription]. Tests override it.

final class DeviceDescriptionProvider
    extends
        $FunctionalProvider<
          AsyncValue<DeviceDescription>,
          DeviceDescription,
          FutureOr<DeviceDescription>
        >
    with
        $FutureModifier<DeviceDescription>,
        $FutureProvider<DeviceDescription> {
  /// Reads this tablet's [DeviceDescription]. Tests override it.
  DeviceDescriptionProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'deviceDescriptionProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$deviceDescriptionHash();

  @$internal
  @override
  $FutureProviderElement<DeviceDescription> $createElement(
    $ProviderPointer pointer,
  ) => $FutureProviderElement(pointer);

  @override
  FutureOr<DeviceDescription> create(Ref ref) {
    return deviceDescription(ref);
  }
}

String _$deviceDescriptionHash() => r'9c7f7e9121b0636d6fd10e2305d283de87700ddf';

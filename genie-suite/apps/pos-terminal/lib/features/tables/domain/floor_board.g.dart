// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'floor_board.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The floor's selected area, kept while the app runs (slice T9c call C2):
/// null until one is picked, which reads as the catalogue's first. The
/// floor editor sets it on leaving, Move from a ticket before opening the
/// floor.

@ProviderFor(FloorAreaNotifier)
final floorAreaProvider = FloorAreaNotifierProvider._();

/// The floor's selected area, kept while the app runs (slice T9c call C2):
/// null until one is picked, which reads as the catalogue's first. The
/// floor editor sets it on leaving, Move from a ticket before opening the
/// floor.
final class FloorAreaNotifierProvider
    extends $NotifierProvider<FloorAreaNotifier, String?> {
  /// The floor's selected area, kept while the app runs (slice T9c call C2):
  /// null until one is picked, which reads as the catalogue's first. The
  /// floor editor sets it on leaving, Move from a ticket before opening the
  /// floor.
  FloorAreaNotifierProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'floorAreaProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$floorAreaNotifierHash();

  @$internal
  @override
  FloorAreaNotifier create() => FloorAreaNotifier();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(String? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<String?>(value),
    );
  }
}

String _$floorAreaNotifierHash() => r'99a922e178dc04a6c5d177c8f6f39e2c5abae37b';

/// The floor's selected area, kept while the app runs (slice T9c call C2):
/// null until one is picked, which reads as the catalogue's first. The
/// floor editor sets it on leaving, Move from a ticket before opening the
/// floor.

abstract class _$FloorAreaNotifier extends $Notifier<String?> {
  String? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<String?, String?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<String?, String?>,
              String?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

/// The floor's views (zoom and pan), by view key (`s:<areaId>` on the
/// service floor, `e:<areaId>` in the editor), kept while the app runs; a
/// view with none opens at its Fit.

@ProviderFor(FloorCamerasNotifier)
final floorCamerasProvider = FloorCamerasNotifierProvider._();

/// The floor's views (zoom and pan), by view key (`s:<areaId>` on the
/// service floor, `e:<areaId>` in the editor), kept while the app runs; a
/// view with none opens at its Fit.
final class FloorCamerasNotifierProvider
    extends $NotifierProvider<FloorCamerasNotifier, Map<String, FloorCamera>> {
  /// The floor's views (zoom and pan), by view key (`s:<areaId>` on the
  /// service floor, `e:<areaId>` in the editor), kept while the app runs; a
  /// view with none opens at its Fit.
  FloorCamerasNotifierProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'floorCamerasProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$floorCamerasNotifierHash();

  @$internal
  @override
  FloorCamerasNotifier create() => FloorCamerasNotifier();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(Map<String, FloorCamera> value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<Map<String, FloorCamera>>(value),
    );
  }
}

String _$floorCamerasNotifierHash() =>
    r'b50870191bf0f7c73f2718e54b709d231e3241b6';

/// The floor's views (zoom and pan), by view key (`s:<areaId>` on the
/// service floor, `e:<areaId>` in the editor), kept while the app runs; a
/// view with none opens at its Fit.

abstract class _$FloorCamerasNotifier
    extends $Notifier<Map<String, FloorCamera>> {
  Map<String, FloorCamera> build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref =
        this.ref as $Ref<Map<String, FloorCamera>, Map<String, FloorCamera>>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<Map<String, FloorCamera>, Map<String, FloorCamera>>,
              Map<String, FloorCamera>,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

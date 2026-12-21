// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'item_availability.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Marks items sold out and available (slice T15b), and keeps the dialog's
/// filters while the app runs.
///
/// A change shows at once and is taken back if the server doesn't take it.
/// Once taken, the menu is read again, so the Order screen follows without
/// waiting for the next pull.

@ProviderFor(AvailabilityController)
final availabilityControllerProvider = AvailabilityControllerProvider._();

/// Marks items sold out and available (slice T15b), and keeps the dialog's
/// filters while the app runs.
///
/// A change shows at once and is taken back if the server doesn't take it.
/// Once taken, the menu is read again, so the Order screen follows without
/// waiting for the next pull.
final class AvailabilityControllerProvider
    extends $NotifierProvider<AvailabilityController, AvailabilityState> {
  /// Marks items sold out and available (slice T15b), and keeps the dialog's
  /// filters while the app runs.
  ///
  /// A change shows at once and is taken back if the server doesn't take it.
  /// Once taken, the menu is read again, so the Order screen follows without
  /// waiting for the next pull.
  AvailabilityControllerProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'availabilityControllerProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$availabilityControllerHash();

  @$internal
  @override
  AvailabilityController create() => AvailabilityController();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(AvailabilityState value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<AvailabilityState>(value),
    );
  }
}

String _$availabilityControllerHash() =>
    r'cff7e6bfe2d9edcb9e0ff3ec2570230d5c30bfad';

/// Marks items sold out and available (slice T15b), and keeps the dialog's
/// filters while the app runs.
///
/// A change shows at once and is taken back if the server doesn't take it.
/// Once taken, the menu is read again, so the Order screen follows without
/// waiting for the next pull.

abstract class _$AvailabilityController extends $Notifier<AvailabilityState> {
  AvailabilityState build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<AvailabilityState, AvailabilityState>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<AvailabilityState, AvailabilityState>,
              AvailabilityState,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

/// The dialog's table: null before the first catalogue.

@ProviderFor(availabilityList)
final availabilityListProvider = AvailabilityListProvider._();

/// The dialog's table: null before the first catalogue.

final class AvailabilityListProvider
    extends
        $FunctionalProvider<
          AvailabilityList?,
          AvailabilityList?,
          AvailabilityList?
        >
    with $Provider<AvailabilityList?> {
  /// The dialog's table: null before the first catalogue.
  AvailabilityListProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'availabilityListProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$availabilityListHash();

  @$internal
  @override
  $ProviderElement<AvailabilityList?> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  AvailabilityList? create(Ref ref) {
    return availabilityList(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(AvailabilityList? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<AvailabilityList?>(value),
    );
  }
}

String _$availabilityListHash() => r'453b39841c73b561cbcf3f741dc3f3a5995b7ae0';

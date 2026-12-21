// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'kitchen_queue.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The Queue from this tablet's store (its practice orders in training); null
/// while there is no catalogue, or the store is not read yet.

@ProviderFor(kitchenQueue)
final kitchenQueueProvider = KitchenQueueProvider._();

/// The Queue from this tablet's store (its practice orders in training); null
/// while there is no catalogue, or the store is not read yet.

final class KitchenQueueProvider
    extends $FunctionalProvider<KitchenQueue?, KitchenQueue?, KitchenQueue?>
    with $Provider<KitchenQueue?> {
  /// The Queue from this tablet's store (its practice orders in training); null
  /// while there is no catalogue, or the store is not read yet.
  KitchenQueueProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'kitchenQueueProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$kitchenQueueHash();

  @$internal
  @override
  $ProviderElement<KitchenQueue?> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  KitchenQueue? create(Ref ref) {
    return kitchenQueue(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(KitchenQueue? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<KitchenQueue?>(value),
    );
  }
}

String _$kitchenQueueHash() => r'33228ebc0432aa3774606a0d00ba5bd892b6efb1';

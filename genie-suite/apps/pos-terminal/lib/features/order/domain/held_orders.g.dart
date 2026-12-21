// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'held_orders.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The outlet's held takeaway orders as this tablet knows them, the oldest
/// hold first: any till may resume one.

@ProviderFor(heldTakeawayOrders)
final heldTakeawayOrdersProvider = HeldTakeawayOrdersProvider._();

/// The outlet's held takeaway orders as this tablet knows them, the oldest
/// hold first: any till may resume one.

final class HeldTakeawayOrdersProvider
    extends
        $FunctionalProvider<
          List<OrderDocument>,
          List<OrderDocument>,
          List<OrderDocument>
        >
    with $Provider<List<OrderDocument>> {
  /// The outlet's held takeaway orders as this tablet knows them, the oldest
  /// hold first: any till may resume one.
  HeldTakeawayOrdersProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'heldTakeawayOrdersProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$heldTakeawayOrdersHash();

  @$internal
  @override
  $ProviderElement<List<OrderDocument>> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  List<OrderDocument> create(Ref ref) {
    return heldTakeawayOrders(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(List<OrderDocument> value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<List<OrderDocument>>(value),
    );
  }
}

String _$heldTakeawayOrdersHash() =>
    r'47c9781b430ca7fea67d85121cf0e848abf73c5d';

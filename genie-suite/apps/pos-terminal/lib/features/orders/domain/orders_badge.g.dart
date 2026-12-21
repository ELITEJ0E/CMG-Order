// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'orders_badge.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The count on the Orders tab: new incoming online orders (the prototype's
/// `NAV02`). Zero until the orders hub exists (T15), which feeds it.

@ProviderFor(ordersBadgeCount)
final ordersBadgeCountProvider = OrdersBadgeCountProvider._();

/// The count on the Orders tab: new incoming online orders (the prototype's
/// `NAV02`). Zero until the orders hub exists (T15), which feeds it.

final class OrdersBadgeCountProvider extends $FunctionalProvider<int, int, int>
    with $Provider<int> {
  /// The count on the Orders tab: new incoming online orders (the prototype's
  /// `NAV02`). Zero until the orders hub exists (T15), which feeds it.
  OrdersBadgeCountProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'ordersBadgeCountProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$ordersBadgeCountHash();

  @$internal
  @override
  $ProviderElement<int> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  int create(Ref ref) {
    return ordersBadgeCount(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(int value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<int>(value),
    );
  }
}

String _$ordersBadgeCountHash() => r'ef19a8ea8600cd4eb1e006c333c38a0b3ac79466';

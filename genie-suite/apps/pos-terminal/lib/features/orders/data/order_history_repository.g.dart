// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order_history_repository.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(orderHistoryRepository)
final orderHistoryRepositoryProvider = OrderHistoryRepositoryProvider._();

final class OrderHistoryRepositoryProvider
    extends
        $FunctionalProvider<
          OrderHistoryRepository,
          OrderHistoryRepository,
          OrderHistoryRepository
        >
    with $Provider<OrderHistoryRepository> {
  OrderHistoryRepositoryProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'orderHistoryRepositoryProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$orderHistoryRepositoryHash();

  @$internal
  @override
  $ProviderElement<OrderHistoryRepository> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  OrderHistoryRepository create(Ref ref) {
    return orderHistoryRepository(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(OrderHistoryRepository value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<OrderHistoryRepository>(value),
    );
  }
}

String _$orderHistoryRepositoryHash() =>
    r'f224415dcf86a30ce690756e48fd993187b3be69';

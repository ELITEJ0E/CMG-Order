// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order_book.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The outlet's real orders, in training or not. For [orderBook] alone (and
/// a test of a screen the mode changed under).

@ProviderFor(outletOrders)
final outletOrdersProvider = OutletOrdersProvider._();

/// The outlet's real orders, in training or not. For [orderBook] alone (and
/// a test of a screen the mode changed under).

final class OutletOrdersProvider
    extends $FunctionalProvider<OutletOrders, OutletOrders, OutletOrders>
    with $Provider<OutletOrders> {
  /// The outlet's real orders, in training or not. For [orderBook] alone (and
  /// a test of a screen the mode changed under).
  OutletOrdersProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'outletOrdersProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$outletOrdersHash();

  @$internal
  @override
  $ProviderElement<OutletOrders> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  OutletOrders create(Ref ref) {
    return outletOrders(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(OutletOrders value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<OutletOrders>(value),
    );
  }
}

String _$outletOrdersHash() => r'e94f61407ff0861d75b613d834ceddf14915e33e';

/// The orders the till works on now, by its open training session in the
/// store and nothing else. Null until that has been read, and then nothing
/// sells: taking the outlet's meanwhile could ring practice as a sale.
///
/// A new book only when the session is another one, so that a sync which
/// brings the session again leaves the ticket alone.

@ProviderFor(orderBook)
final orderBookProvider = OrderBookProvider._();

/// The orders the till works on now, by its open training session in the
/// store and nothing else. Null until that has been read, and then nothing
/// sells: taking the outlet's meanwhile could ring practice as a sale.
///
/// A new book only when the session is another one, so that a sync which
/// brings the session again leaves the ticket alone.

final class OrderBookProvider
    extends $FunctionalProvider<OrderBook?, OrderBook?, OrderBook?>
    with $Provider<OrderBook?> {
  /// The orders the till works on now, by its open training session in the
  /// store and nothing else. Null until that has been read, and then nothing
  /// sells: taking the outlet's meanwhile could ring practice as a sale.
  ///
  /// A new book only when the session is another one, so that a sync which
  /// brings the session again leaves the ticket alone.
  OrderBookProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'orderBookProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$orderBookHash();

  @$internal
  @override
  $ProviderElement<OrderBook?> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  OrderBook? create(Ref ref) {
    return orderBook(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(OrderBook? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<OrderBook?>(value),
    );
  }
}

String _$orderBookHash() => r'62abbb3ef592860def22977e94118d42be9ab95d';

/// The book's open and held orders, as the screens show them.

@ProviderFor(openOrders)
final openOrdersProvider = OpenOrdersProvider._();

/// The book's open and held orders, as the screens show them.

final class OpenOrdersProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<OrderDocument>>,
          AsyncValue<List<OrderDocument>>,
          AsyncValue<List<OrderDocument>>
        >
    with $Provider<AsyncValue<List<OrderDocument>>> {
  /// The book's open and held orders, as the screens show them.
  OpenOrdersProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'openOrdersProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$openOrdersHash();

  @$internal
  @override
  $ProviderElement<AsyncValue<List<OrderDocument>>> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  AsyncValue<List<OrderDocument>> create(Ref ref) {
    return openOrders(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(AsyncValue<List<OrderDocument>> value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<AsyncValue<List<OrderDocument>>>(
        value,
      ),
    );
  }
}

String _$openOrdersHash() => r'd47d52e2f9de5c833160e00f7e481cc97d9356ee';

/// The book's orders with a round the kitchen has not handed over (T15a's
/// Queue): the outlet's are from any till.

@ProviderFor(kitchenOrders)
final kitchenOrdersProvider = KitchenOrdersProvider._();

/// The book's orders with a round the kitchen has not handed over (T15a's
/// Queue): the outlet's are from any till.

final class KitchenOrdersProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<OrderDocument>>,
          AsyncValue<List<OrderDocument>>,
          AsyncValue<List<OrderDocument>>
        >
    with $Provider<AsyncValue<List<OrderDocument>>> {
  /// The book's orders with a round the kitchen has not handed over (T15a's
  /// Queue): the outlet's are from any till.
  KitchenOrdersProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'kitchenOrdersProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$kitchenOrdersHash();

  @$internal
  @override
  $ProviderElement<AsyncValue<List<OrderDocument>>> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  AsyncValue<List<OrderDocument>> create(Ref ref) {
    return kitchenOrders(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(AsyncValue<List<OrderDocument>> value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<AsyncValue<List<OrderDocument>>>(
        value,
      ),
    );
  }
}

String _$kitchenOrdersHash() => r'a5dab0193efafbd2d65087ed8d7dbc1551ed3544';

/// Order [orderId] of the book, as it changes (any status): Checkout's.

@ProviderFor(bookOrder)
final bookOrderProvider = BookOrderFamily._();

/// Order [orderId] of the book, as it changes (any status): Checkout's.

final class BookOrderProvider
    extends
        $FunctionalProvider<
          AsyncValue<OrderDocument?>,
          AsyncValue<OrderDocument?>,
          AsyncValue<OrderDocument?>
        >
    with $Provider<AsyncValue<OrderDocument?>> {
  /// Order [orderId] of the book, as it changes (any status): Checkout's.
  BookOrderProvider._({
    required BookOrderFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'bookOrderProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$bookOrderHash();

  @override
  String toString() {
    return r'bookOrderProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $ProviderElement<AsyncValue<OrderDocument?>> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  AsyncValue<OrderDocument?> create(Ref ref) {
    final argument = this.argument as String;
    return bookOrder(ref, argument);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(AsyncValue<OrderDocument?> value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<AsyncValue<OrderDocument?>>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is BookOrderProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$bookOrderHash() => r'a82f8f8f705911352abbc0e3a8b67c1670e9ad94';

/// Order [orderId] of the book, as it changes (any status): Checkout's.

final class BookOrderFamily extends $Family
    with $FunctionalFamilyOverride<AsyncValue<OrderDocument?>, String> {
  BookOrderFamily._()
    : super(
        retry: null,
        name: r'bookOrderProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// Order [orderId] of the book, as it changes (any status): Checkout's.

  BookOrderProvider call(String orderId) =>
      BookOrderProvider._(argument: orderId, from: this);

  @override
  String toString() => r'bookOrderProvider';
}

/// Order [orderId] of the outlet's, or of [session]'s book: a provider of
/// its own for each, as above.

@ProviderFor(_orderOf)
final _orderOfProvider = _OrderOfFamily._();

/// Order [orderId] of the outlet's, or of [session]'s book: a provider of
/// its own for each, as above.

final class _OrderOfProvider
    extends
        $FunctionalProvider<
          AsyncValue<OrderDocument?>,
          OrderDocument?,
          Stream<OrderDocument?>
        >
    with $FutureModifier<OrderDocument?>, $StreamProvider<OrderDocument?> {
  /// Order [orderId] of the outlet's, or of [session]'s book: a provider of
  /// its own for each, as above.
  _OrderOfProvider._({
    required _OrderOfFamily super.from,
    required (String, String?) super.argument,
  }) : super(
         retry: null,
         name: r'_orderOfProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$_orderOfHash();

  @override
  String toString() {
    return r'_orderOfProvider'
        ''
        '$argument';
  }

  @$internal
  @override
  $StreamProviderElement<OrderDocument?> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<OrderDocument?> create(Ref ref) {
    final argument = this.argument as (String, String?);
    return _orderOf(ref, argument.$1, argument.$2);
  }

  @override
  bool operator ==(Object other) {
    return other is _OrderOfProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$_orderOfHash() => r'b0d43321e5da05daef813bd938e02068cb90a7f1';

/// Order [orderId] of the outlet's, or of [session]'s book: a provider of
/// its own for each, as above.

final class _OrderOfFamily extends $Family
    with $FunctionalFamilyOverride<Stream<OrderDocument?>, (String, String?)> {
  _OrderOfFamily._()
    : super(
        retry: null,
        name: r'_orderOfProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// Order [orderId] of the outlet's, or of [session]'s book: a provider of
  /// its own for each, as above.

  _OrderOfProvider call(String orderId, String? session) =>
      _OrderOfProvider._(argument: (orderId, session), from: this);

  @override
  String toString() => r'_orderOfProvider';
}

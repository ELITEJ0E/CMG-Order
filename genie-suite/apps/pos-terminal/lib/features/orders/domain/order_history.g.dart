// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order_history.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The Orders hub's Order history (calls 1, 3 and 4): the server's orders of
/// the business day, read a page at a time, with the filters the screen
/// sets. Online only: offline or failed, [HistoryView.failure] says why.
///
/// The first page loads when it is first read, and again on [load] (Try
/// again, after a refund): each sends the outbox first, so a sale just paid
/// here lists. A filter change starts again from the first page; an answer
/// to an earlier filter is dropped (a generation counter). Last hour stops
/// paging at the first row opened over an hour ago. Oldest first loads every
/// remaining page and reverses; back to newest reverses again.
///
/// A row whose order this device changed (a command waiting to be sent, or
/// sent since the page was read) shows the store's document: a refund made
/// a moment ago reads Refunded before it syncs.
///
/// In training it lists the tablet's practice orders instead (T16b call
/// 11), offline too, all in one page: nothing is sent first and no command
/// waits for them. It follows the order book, so a change of mode starts
/// again with no row or filter of the other.

@ProviderFor(OrderHistory)
final orderHistoryProvider = OrderHistoryProvider._();

/// The Orders hub's Order history (calls 1, 3 and 4): the server's orders of
/// the business day, read a page at a time, with the filters the screen
/// sets. Online only: offline or failed, [HistoryView.failure] says why.
///
/// The first page loads when it is first read, and again on [load] (Try
/// again, after a refund): each sends the outbox first, so a sale just paid
/// here lists. A filter change starts again from the first page; an answer
/// to an earlier filter is dropped (a generation counter). Last hour stops
/// paging at the first row opened over an hour ago. Oldest first loads every
/// remaining page and reverses; back to newest reverses again.
///
/// A row whose order this device changed (a command waiting to be sent, or
/// sent since the page was read) shows the store's document: a refund made
/// a moment ago reads Refunded before it syncs.
///
/// In training it lists the tablet's practice orders instead (T16b call
/// 11), offline too, all in one page: nothing is sent first and no command
/// waits for them. It follows the order book, so a change of mode starts
/// again with no row or filter of the other.
final class OrderHistoryProvider
    extends $NotifierProvider<OrderHistory, HistoryView> {
  /// The Orders hub's Order history (calls 1, 3 and 4): the server's orders of
  /// the business day, read a page at a time, with the filters the screen
  /// sets. Online only: offline or failed, [HistoryView.failure] says why.
  ///
  /// The first page loads when it is first read, and again on [load] (Try
  /// again, after a refund): each sends the outbox first, so a sale just paid
  /// here lists. A filter change starts again from the first page; an answer
  /// to an earlier filter is dropped (a generation counter). Last hour stops
  /// paging at the first row opened over an hour ago. Oldest first loads every
  /// remaining page and reverses; back to newest reverses again.
  ///
  /// A row whose order this device changed (a command waiting to be sent, or
  /// sent since the page was read) shows the store's document: a refund made
  /// a moment ago reads Refunded before it syncs.
  ///
  /// In training it lists the tablet's practice orders instead (T16b call
  /// 11), offline too, all in one page: nothing is sent first and no command
  /// waits for them. It follows the order book, so a change of mode starts
  /// again with no row or filter of the other.
  OrderHistoryProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'orderHistoryProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$orderHistoryHash();

  @$internal
  @override
  OrderHistory create() => OrderHistory();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(HistoryView value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<HistoryView>(value),
    );
  }
}

String _$orderHistoryHash() => r'c517dd6b2f403ef3310aa08a06e520c87208d649';

/// The Orders hub's Order history (calls 1, 3 and 4): the server's orders of
/// the business day, read a page at a time, with the filters the screen
/// sets. Online only: offline or failed, [HistoryView.failure] says why.
///
/// The first page loads when it is first read, and again on [load] (Try
/// again, after a refund): each sends the outbox first, so a sale just paid
/// here lists. A filter change starts again from the first page; an answer
/// to an earlier filter is dropped (a generation counter). Last hour stops
/// paging at the first row opened over an hour ago. Oldest first loads every
/// remaining page and reverses; back to newest reverses again.
///
/// A row whose order this device changed (a command waiting to be sent, or
/// sent since the page was read) shows the store's document: a refund made
/// a moment ago reads Refunded before it syncs.
///
/// In training it lists the tablet's practice orders instead (T16b call
/// 11), offline too, all in one page: nothing is sent first and no command
/// waits for them. It follows the order book, so a change of mode starts
/// again with no row or filter of the other.

abstract class _$OrderHistory extends $Notifier<HistoryView> {
  HistoryView build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<HistoryView, HistoryView>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<HistoryView, HistoryView>,
              HistoryView,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

/// The order [orderId] for its detail (call 5): the store's document while
/// a command for it waits to be sent (a refund made a moment ago), else the
/// server's (`GET orders/{id}`). Throws a [HistoryFailure].
///
/// In training, the practice order as the tablet has it, as it changes
/// (T16b): a refund shows at once.

@ProviderFor(orderDetail)
final orderDetailProvider = OrderDetailFamily._();

/// The order [orderId] for its detail (call 5): the store's document while
/// a command for it waits to be sent (a refund made a moment ago), else the
/// server's (`GET orders/{id}`). Throws a [HistoryFailure].
///
/// In training, the practice order as the tablet has it, as it changes
/// (T16b): a refund shows at once.

final class OrderDetailProvider
    extends
        $FunctionalProvider<
          AsyncValue<OrderDetail>,
          OrderDetail,
          FutureOr<OrderDetail>
        >
    with $FutureModifier<OrderDetail>, $FutureProvider<OrderDetail> {
  /// The order [orderId] for its detail (call 5): the store's document while
  /// a command for it waits to be sent (a refund made a moment ago), else the
  /// server's (`GET orders/{id}`). Throws a [HistoryFailure].
  ///
  /// In training, the practice order as the tablet has it, as it changes
  /// (T16b): a refund shows at once.
  OrderDetailProvider._({
    required OrderDetailFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'orderDetailProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$orderDetailHash();

  @override
  String toString() {
    return r'orderDetailProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $FutureProviderElement<OrderDetail> $createElement(
    $ProviderPointer pointer,
  ) => $FutureProviderElement(pointer);

  @override
  FutureOr<OrderDetail> create(Ref ref) {
    final argument = this.argument as String;
    return orderDetail(ref, argument);
  }

  @override
  bool operator ==(Object other) {
    return other is OrderDetailProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$orderDetailHash() => r'e3b0ca7f147500cf9e38f019bf4c5a03c9b5af97';

/// The order [orderId] for its detail (call 5): the store's document while
/// a command for it waits to be sent (a refund made a moment ago), else the
/// server's (`GET orders/{id}`). Throws a [HistoryFailure].
///
/// In training, the practice order as the tablet has it, as it changes
/// (T16b): a refund shows at once.

final class OrderDetailFamily extends $Family
    with $FunctionalFamilyOverride<FutureOr<OrderDetail>, String> {
  OrderDetailFamily._()
    : super(
        retry: null,
        name: r'orderDetailProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// The order [orderId] for its detail (call 5): the store's document while
  /// a command for it waits to be sent (a refund made a moment ago), else the
  /// server's (`GET orders/{id}`). Throws a [HistoryFailure].
  ///
  /// In training, the practice order as the tablet has it, as it changes
  /// (T16b): a refund shows at once.

  OrderDetailProvider call(String orderId) =>
      OrderDetailProvider._(argument: orderId, from: this);

  @override
  String toString() => r'orderDetailProvider';
}

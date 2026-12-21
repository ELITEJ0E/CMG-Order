// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checkout_controller.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Checkout's console for order [orderId]: the tab, the cash received, the
/// record forms, the offline form and a split being set up, which are not
/// commands yet. The payment and the split themselves are the ticket's
/// actions ([TicketController.pay], [TicketController.payPart],
/// [TicketController.setSplit]), on its queue.

@ProviderFor(CheckoutController)
final checkoutControllerProvider = CheckoutControllerFamily._();

/// Checkout's console for order [orderId]: the tab, the cash received, the
/// record forms, the offline form and a split being set up, which are not
/// commands yet. The payment and the split themselves are the ticket's
/// actions ([TicketController.pay], [TicketController.payPart],
/// [TicketController.setSplit]), on its queue.
final class CheckoutControllerProvider
    extends $NotifierProvider<CheckoutController, CheckoutState> {
  /// Checkout's console for order [orderId]: the tab, the cash received, the
  /// record forms, the offline form and a split being set up, which are not
  /// commands yet. The payment and the split themselves are the ticket's
  /// actions ([TicketController.pay], [TicketController.payPart],
  /// [TicketController.setSplit]), on its queue.
  CheckoutControllerProvider._({
    required CheckoutControllerFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'checkoutControllerProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$checkoutControllerHash();

  @override
  String toString() {
    return r'checkoutControllerProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  CheckoutController create() => CheckoutController();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(CheckoutState value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<CheckoutState>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is CheckoutControllerProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$checkoutControllerHash() =>
    r'4b7320ccd283db6431beea47264ae19bed796286';

/// Checkout's console for order [orderId]: the tab, the cash received, the
/// record forms, the offline form and a split being set up, which are not
/// commands yet. The payment and the split themselves are the ticket's
/// actions ([TicketController.pay], [TicketController.payPart],
/// [TicketController.setSplit]), on its queue.

final class CheckoutControllerFamily extends $Family
    with
        $ClassFamilyOverride<
          CheckoutController,
          CheckoutState,
          CheckoutState,
          CheckoutState,
          String
        > {
  CheckoutControllerFamily._()
    : super(
        retry: null,
        name: r'checkoutControllerProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// Checkout's console for order [orderId]: the tab, the cash received, the
  /// record forms, the offline form and a split being set up, which are not
  /// commands yet. The payment and the split themselves are the ticket's
  /// actions ([TicketController.pay], [TicketController.payPart],
  /// [TicketController.setSplit]), on its queue.

  CheckoutControllerProvider call(String orderId) =>
      CheckoutControllerProvider._(argument: orderId, from: this);

  @override
  String toString() => r'checkoutControllerProvider';
}

/// Checkout's console for order [orderId]: the tab, the cash received, the
/// record forms, the offline form and a split being set up, which are not
/// commands yet. The payment and the split themselves are the ticket's
/// actions ([TicketController.pay], [TicketController.payPart],
/// [TicketController.setSplit]), on its queue.

abstract class _$CheckoutController extends $Notifier<CheckoutState> {
  late final _$args = ref.$arg as String;
  String get orderId => _$args;

  CheckoutState build(String orderId);
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<CheckoutState, CheckoutState>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<CheckoutState, CheckoutState>,
              CheckoutState,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, () => build(_$args));
  }
}

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tax_invoice_store.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(taxInvoiceStore)
final taxInvoiceStoreProvider = TaxInvoiceStoreProvider._();

final class TaxInvoiceStoreProvider
    extends
        $FunctionalProvider<TaxInvoiceStore, TaxInvoiceStore, TaxInvoiceStore>
    with $Provider<TaxInvoiceStore> {
  TaxInvoiceStoreProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'taxInvoiceStoreProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$taxInvoiceStoreHash();

  @$internal
  @override
  $ProviderElement<TaxInvoiceStore> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  TaxInvoiceStore create(Ref ref) {
    return taxInvoiceStore(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(TaxInvoiceStore value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<TaxInvoiceStore>(value),
    );
  }
}

String _$taxInvoiceStoreHash() => r'02887ac485fe9ee2846553953bc27d33eade6e11';

/// The order's tax invoices and notes, as the feed last sent them.

@ProviderFor(orderTaxInvoices)
final orderTaxInvoicesProvider = OrderTaxInvoicesFamily._();

/// The order's tax invoices and notes, as the feed last sent them.

final class OrderTaxInvoicesProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<TaxInvoiceDocument>>,
          List<TaxInvoiceDocument>,
          Stream<List<TaxInvoiceDocument>>
        >
    with
        $FutureModifier<List<TaxInvoiceDocument>>,
        $StreamProvider<List<TaxInvoiceDocument>> {
  /// The order's tax invoices and notes, as the feed last sent them.
  OrderTaxInvoicesProvider._({
    required OrderTaxInvoicesFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'orderTaxInvoicesProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$orderTaxInvoicesHash();

  @override
  String toString() {
    return r'orderTaxInvoicesProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $StreamProviderElement<List<TaxInvoiceDocument>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<TaxInvoiceDocument>> create(Ref ref) {
    final argument = this.argument as String;
    return orderTaxInvoices(ref, argument);
  }

  @override
  bool operator ==(Object other) {
    return other is OrderTaxInvoicesProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$orderTaxInvoicesHash() => r'84fd7ff556783171a5c870d09994122717797a91';

/// The order's tax invoices and notes, as the feed last sent them.

final class OrderTaxInvoicesFamily extends $Family
    with $FunctionalFamilyOverride<Stream<List<TaxInvoiceDocument>>, String> {
  OrderTaxInvoicesFamily._()
    : super(
        retry: null,
        name: r'orderTaxInvoicesProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// The order's tax invoices and notes, as the feed last sent them.

  OrderTaxInvoicesProvider call(String orderId) =>
      OrderTaxInvoicesProvider._(argument: orderId, from: this);

  @override
  String toString() => r'orderTaxInvoicesProvider';
}

/// The order's invoice to show (T17): the newest neither cancelled nor
/// credited, or null.

@ProviderFor(orderCurrentTaxInvoice)
final orderCurrentTaxInvoiceProvider = OrderCurrentTaxInvoiceFamily._();

/// The order's invoice to show (T17): the newest neither cancelled nor
/// credited, or null.

final class OrderCurrentTaxInvoiceProvider
    extends
        $FunctionalProvider<
          AsyncValue<TaxInvoiceDocument?>,
          TaxInvoiceDocument?,
          Stream<TaxInvoiceDocument?>
        >
    with
        $FutureModifier<TaxInvoiceDocument?>,
        $StreamProvider<TaxInvoiceDocument?> {
  /// The order's invoice to show (T17): the newest neither cancelled nor
  /// credited, or null.
  OrderCurrentTaxInvoiceProvider._({
    required OrderCurrentTaxInvoiceFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'orderCurrentTaxInvoiceProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$orderCurrentTaxInvoiceHash();

  @override
  String toString() {
    return r'orderCurrentTaxInvoiceProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $StreamProviderElement<TaxInvoiceDocument?> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<TaxInvoiceDocument?> create(Ref ref) {
    final argument = this.argument as String;
    return orderCurrentTaxInvoice(ref, argument);
  }

  @override
  bool operator ==(Object other) {
    return other is OrderCurrentTaxInvoiceProvider &&
        other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$orderCurrentTaxInvoiceHash() =>
    r'b1b7745c2301487546f249d376167ce6feb5b91f';

/// The order's invoice to show (T17): the newest neither cancelled nor
/// credited, or null.

final class OrderCurrentTaxInvoiceFamily extends $Family
    with $FunctionalFamilyOverride<Stream<TaxInvoiceDocument?>, String> {
  OrderCurrentTaxInvoiceFamily._()
    : super(
        retry: null,
        name: r'orderCurrentTaxInvoiceProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// The order's invoice to show (T17): the newest neither cancelled nor
  /// credited, or null.

  OrderCurrentTaxInvoiceProvider call(String orderId) =>
      OrderCurrentTaxInvoiceProvider._(argument: orderId, from: this);

  @override
  String toString() => r'orderCurrentTaxInvoiceProvider';
}

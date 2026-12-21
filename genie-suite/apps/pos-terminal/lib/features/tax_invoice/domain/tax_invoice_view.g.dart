// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tax_invoice_view.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Whether the outlet issues tax invoices (`GET /device`'s `tax_invoices`;
/// read again when the server refuses one for it).

@ProviderFor(taxInvoicesOn)
final taxInvoicesOnProvider = TaxInvoicesOnProvider._();

/// Whether the outlet issues tax invoices (`GET /device`'s `tax_invoices`;
/// read again when the server refuses one for it).

final class TaxInvoicesOnProvider extends $FunctionalProvider<bool, bool, bool>
    with $Provider<bool> {
  /// Whether the outlet issues tax invoices (`GET /device`'s `tax_invoices`;
  /// read again when the server refuses one for it).
  TaxInvoicesOnProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'taxInvoicesOnProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$taxInvoicesOnHash();

  @$internal
  @override
  $ProviderElement<bool> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  bool create(Ref ref) {
    return taxInvoicesOn(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(bool value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<bool>(value),
    );
  }
}

String _$taxInvoicesOnHash() => r'6bf077e2d163398107bdecc2a647ea2e8cad696b';

/// The newest request of order [orderId] the server refused, as it
/// changes.

@ProviderFor(refusedTaxInvoice)
final refusedTaxInvoiceProvider = RefusedTaxInvoiceFamily._();

/// The newest request of order [orderId] the server refused, as it
/// changes.

final class RefusedTaxInvoiceProvider
    extends
        $FunctionalProvider<
          AsyncValue<RefusedTaxInvoice?>,
          RefusedTaxInvoice?,
          Stream<RefusedTaxInvoice?>
        >
    with
        $FutureModifier<RefusedTaxInvoice?>,
        $StreamProvider<RefusedTaxInvoice?> {
  /// The newest request of order [orderId] the server refused, as it
  /// changes.
  RefusedTaxInvoiceProvider._({
    required RefusedTaxInvoiceFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'refusedTaxInvoiceProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$refusedTaxInvoiceHash();

  @override
  String toString() {
    return r'refusedTaxInvoiceProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $StreamProviderElement<RefusedTaxInvoice?> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<RefusedTaxInvoice?> create(Ref ref) {
    final argument = this.argument as String;
    return refusedTaxInvoice(ref, argument);
  }

  @override
  bool operator ==(Object other) {
    return other is RefusedTaxInvoiceProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$refusedTaxInvoiceHash() => r'fb8e77191b4c97575196e7d67a4d950898f3020e';

/// The newest request of order [orderId] the server refused, as it
/// changes.

final class RefusedTaxInvoiceFamily extends $Family
    with $FunctionalFamilyOverride<Stream<RefusedTaxInvoice?>, String> {
  RefusedTaxInvoiceFamily._()
    : super(
        retry: null,
        name: r'refusedTaxInvoiceProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// The newest request of order [orderId] the server refused, as it
  /// changes.

  RefusedTaxInvoiceProvider call(String orderId) =>
      RefusedTaxInvoiceProvider._(argument: orderId, from: this);

  @override
  String toString() => r'refusedTaxInvoiceProvider';
}

/// Whether a request of order [orderId] waits in the outbox.

@ProviderFor(taxInvoicePending)
final taxInvoicePendingProvider = TaxInvoicePendingFamily._();

/// Whether a request of order [orderId] waits in the outbox.

final class TaxInvoicePendingProvider
    extends $FunctionalProvider<bool, bool, bool>
    with $Provider<bool> {
  /// Whether a request of order [orderId] waits in the outbox.
  TaxInvoicePendingProvider._({
    required TaxInvoicePendingFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'taxInvoicePendingProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$taxInvoicePendingHash();

  @override
  String toString() {
    return r'taxInvoicePendingProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $ProviderElement<bool> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  bool create(Ref ref) {
    final argument = this.argument as String;
    return taxInvoicePending(ref, argument);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(bool value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<bool>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is TaxInvoicePendingProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$taxInvoicePendingHash() => r'a8f02549ba49bc6aace394b3b60c56fb7ba5eef2';

/// Whether a request of order [orderId] waits in the outbox.

final class TaxInvoicePendingFamily extends $Family
    with $FunctionalFamilyOverride<bool, String> {
  TaxInvoicePendingFamily._()
    : super(
        retry: null,
        name: r'taxInvoicePendingProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// Whether a request of order [orderId] waits in the outbox.

  TaxInvoicePendingProvider call(String orderId) =>
      TaxInvoicePendingProvider._(argument: orderId, from: this);

  @override
  String toString() => r'taxInvoicePendingProvider';
}

/// What the view of order [orderId]'s tax invoice reads, from this tablet:
/// the book's order, the store's records, the refused and waiting requests,
/// the connection and the outlet's flag. Null until the order and records
/// have loaded.

@ProviderFor(taxInvoiceInputs)
final taxInvoiceInputsProvider = TaxInvoiceInputsFamily._();

/// What the view of order [orderId]'s tax invoice reads, from this tablet:
/// the book's order, the store's records, the refused and waiting requests,
/// the connection and the outlet's flag. Null until the order and records
/// have loaded.

final class TaxInvoiceInputsProvider
    extends
        $FunctionalProvider<
          TaxInvoiceInputs?,
          TaxInvoiceInputs?,
          TaxInvoiceInputs?
        >
    with $Provider<TaxInvoiceInputs?> {
  /// What the view of order [orderId]'s tax invoice reads, from this tablet:
  /// the book's order, the store's records, the refused and waiting requests,
  /// the connection and the outlet's flag. Null until the order and records
  /// have loaded.
  TaxInvoiceInputsProvider._({
    required TaxInvoiceInputsFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'taxInvoiceInputsProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$taxInvoiceInputsHash();

  @override
  String toString() {
    return r'taxInvoiceInputsProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $ProviderElement<TaxInvoiceInputs?> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  TaxInvoiceInputs? create(Ref ref) {
    final argument = this.argument as String;
    return taxInvoiceInputs(ref, argument);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(TaxInvoiceInputs? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<TaxInvoiceInputs?>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is TaxInvoiceInputsProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$taxInvoiceInputsHash() => r'6e3f99081072e3d452807b9e9c85388de4529745';

/// What the view of order [orderId]'s tax invoice reads, from this tablet:
/// the book's order, the store's records, the refused and waiting requests,
/// the connection and the outlet's flag. Null until the order and records
/// have loaded.

final class TaxInvoiceInputsFamily extends $Family
    with $FunctionalFamilyOverride<TaxInvoiceInputs?, String> {
  TaxInvoiceInputsFamily._()
    : super(
        retry: null,
        name: r'taxInvoiceInputsProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// What the view of order [orderId]'s tax invoice reads, from this tablet:
  /// the book's order, the store's records, the refused and waiting requests,
  /// the connection and the outlet's flag. Null until the order and records
  /// have loaded.

  TaxInvoiceInputsProvider call(String orderId) =>
      TaxInvoiceInputsProvider._(argument: orderId, from: this);

  @override
  String toString() => r'taxInvoiceInputsProvider';
}

/// Order [orderId]'s tax invoice as this tablet has it (Checkout's and the
/// Paid card's tick and sheet); null when none was asked for, or while it
/// loads.

@ProviderFor(taxInvoiceView)
final taxInvoiceViewProvider = TaxInvoiceViewFamily._();

/// Order [orderId]'s tax invoice as this tablet has it (Checkout's and the
/// Paid card's tick and sheet); null when none was asked for, or while it
/// loads.

final class TaxInvoiceViewProvider
    extends
        $FunctionalProvider<TaxInvoiceView?, TaxInvoiceView?, TaxInvoiceView?>
    with $Provider<TaxInvoiceView?> {
  /// Order [orderId]'s tax invoice as this tablet has it (Checkout's and the
  /// Paid card's tick and sheet); null when none was asked for, or while it
  /// loads.
  TaxInvoiceViewProvider._({
    required TaxInvoiceViewFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'taxInvoiceViewProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$taxInvoiceViewHash();

  @override
  String toString() {
    return r'taxInvoiceViewProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $ProviderElement<TaxInvoiceView?> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  TaxInvoiceView? create(Ref ref) {
    final argument = this.argument as String;
    return taxInvoiceView(ref, argument);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(TaxInvoiceView? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<TaxInvoiceView?>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is TaxInvoiceViewProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$taxInvoiceViewHash() => r'b7ca75188bb6c964b10c9cf518cdc0039f4c5d49';

/// Order [orderId]'s tax invoice as this tablet has it (Checkout's and the
/// Paid card's tick and sheet); null when none was asked for, or while it
/// loads.

final class TaxInvoiceViewFamily extends $Family
    with $FunctionalFamilyOverride<TaxInvoiceView?, String> {
  TaxInvoiceViewFamily._()
    : super(
        retry: null,
        name: r'taxInvoiceViewProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// Order [orderId]'s tax invoice as this tablet has it (Checkout's and the
  /// Paid card's tick and sheet); null when none was asked for, or while it
  /// loads.

  TaxInvoiceViewProvider call(String orderId) =>
      TaxInvoiceViewProvider._(argument: orderId, from: this);

  @override
  String toString() => r'taxInvoiceViewProvider';
}

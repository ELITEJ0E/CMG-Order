// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tax_invoice_actions.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Asks for a full tax invoice (call 11).

@ProviderFor(TaxInvoiceActions)
final taxInvoiceActionsProvider = TaxInvoiceActionsProvider._();

/// Asks for a full tax invoice (call 11).
final class TaxInvoiceActionsProvider
    extends $NotifierProvider<TaxInvoiceActions, void> {
  /// Asks for a full tax invoice (call 11).
  TaxInvoiceActionsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'taxInvoiceActionsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$taxInvoiceActionsHash();

  @$internal
  @override
  TaxInvoiceActions create() => TaxInvoiceActions();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(void value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<void>(value),
    );
  }
}

String _$taxInvoiceActionsHash() => r'c9d3b6ce6f849f70a78b46edcc32b7a10f1c6063';

/// Asks for a full tax invoice (call 11).

abstract class _$TaxInvoiceActions extends $Notifier<void> {
  void build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<void, void>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<void, void>,
              void,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

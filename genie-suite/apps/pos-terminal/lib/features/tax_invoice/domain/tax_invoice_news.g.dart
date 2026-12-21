// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tax_invoice_news.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The tax invoices this tablet asked for since it started, until each has
/// its news (call 15). Kept in memory alone: after a restart only the
/// status sheet says what became of one. Emptied when the tablet is
/// unpaired.
///
/// Its state is the latest news, a new object each time, so a listener
/// hears every one; null at the start.

@ProviderFor(TaxInvoiceNewsDesk)
final taxInvoiceNewsDeskProvider = TaxInvoiceNewsDeskProvider._();

/// The tax invoices this tablet asked for since it started, until each has
/// its news (call 15). Kept in memory alone: after a restart only the
/// status sheet says what became of one. Emptied when the tablet is
/// unpaired.
///
/// Its state is the latest news, a new object each time, so a listener
/// hears every one; null at the start.
final class TaxInvoiceNewsDeskProvider
    extends $NotifierProvider<TaxInvoiceNewsDesk, TaxInvoiceNews?> {
  /// The tax invoices this tablet asked for since it started, until each has
  /// its news (call 15). Kept in memory alone: after a restart only the
  /// status sheet says what became of one. Emptied when the tablet is
  /// unpaired.
  ///
  /// Its state is the latest news, a new object each time, so a listener
  /// hears every one; null at the start.
  TaxInvoiceNewsDeskProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'taxInvoiceNewsDeskProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$taxInvoiceNewsDeskHash();

  @$internal
  @override
  TaxInvoiceNewsDesk create() => TaxInvoiceNewsDesk();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(TaxInvoiceNews? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<TaxInvoiceNews?>(value),
    );
  }
}

String _$taxInvoiceNewsDeskHash() =>
    r'c7df72a9e799a0f3959003a68013b18b4aa6d617';

/// The tax invoices this tablet asked for since it started, until each has
/// its news (call 15). Kept in memory alone: after a restart only the
/// status sheet says what became of one. Emptied when the tablet is
/// unpaired.
///
/// Its state is the latest news, a new object each time, so a listener
/// hears every one; null at the start.

abstract class _$TaxInvoiceNewsDesk extends $Notifier<TaxInvoiceNews?> {
  TaxInvoiceNews? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<TaxInvoiceNews?, TaxInvoiceNews?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<TaxInvoiceNews?, TaxInvoiceNews?>,
              TaxInvoiceNews?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

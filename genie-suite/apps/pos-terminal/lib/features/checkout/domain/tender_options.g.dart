// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tender_options.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The card types and e-wallet providers the Card, E-wallet and Offline
/// tabs offer: the stored catalogue's (`tender_options`, B4b), so offline
/// too; none while there is no catalogue (the Back Office owns the lists).

@ProviderFor(tenderOptions)
final tenderOptionsProvider = TenderOptionsProvider._();

/// The card types and e-wallet providers the Card, E-wallet and Offline
/// tabs offer: the stored catalogue's (`tender_options`, B4b), so offline
/// too; none while there is no catalogue (the Back Office owns the lists).

final class TenderOptionsProvider
    extends $FunctionalProvider<TenderOptions, TenderOptions, TenderOptions>
    with $Provider<TenderOptions> {
  /// The card types and e-wallet providers the Card, E-wallet and Offline
  /// tabs offer: the stored catalogue's (`tender_options`, B4b), so offline
  /// too; none while there is no catalogue (the Back Office owns the lists).
  TenderOptionsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'tenderOptionsProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$tenderOptionsHash();

  @$internal
  @override
  $ProviderElement<TenderOptions> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  TenderOptions create(Ref ref) {
    return tenderOptions(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(TenderOptions value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<TenderOptions>(value),
    );
  }
}

String _$tenderOptionsHash() => r'5ea744b8fba17dd77bfac9ddd8d271e3b89d37bb';

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'app_version.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// This build's version and build number, e.g. "0.1.0+1": the one place that
/// formats it, for the header and for pairing. Tests override it.

@ProviderFor(appVersion)
final appVersionProvider = AppVersionProvider._();

/// This build's version and build number, e.g. "0.1.0+1": the one place that
/// formats it, for the header and for pairing. Tests override it.

final class AppVersionProvider
    extends $FunctionalProvider<AsyncValue<String>, String, FutureOr<String>>
    with $FutureModifier<String>, $FutureProvider<String> {
  /// This build's version and build number, e.g. "0.1.0+1": the one place that
  /// formats it, for the header and for pairing. Tests override it.
  AppVersionProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'appVersionProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$appVersionHash();

  @$internal
  @override
  $FutureProviderElement<String> $createElement($ProviderPointer pointer) =>
      $FutureProviderElement(pointer);

  @override
  FutureOr<String> create(Ref ref) {
    return appVersion(ref);
  }
}

String _$appVersionHash() => r'06bca8d870e2f20e6a3658f1d32ab9e877299e18';

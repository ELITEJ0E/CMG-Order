// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'api_client.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(terminalDio)
final terminalDioProvider = TerminalDioProvider._();

final class TerminalDioProvider extends $FunctionalProvider<Dio, Dio, Dio>
    with $Provider<Dio> {
  TerminalDioProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'terminalDioProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$terminalDioHash();

  @$internal
  @override
  $ProviderElement<Dio> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  Dio create(Ref ref) {
    return terminalDio(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(Dio value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<Dio>(value),
    );
  }
}

String _$terminalDioHash() => r'a5a3ed5e5bac88fbcfa209a1d1f8aa584a9a4878';

/// The generated client over [terminalDioProvider]'s [Dio].

@ProviderFor(terminalApi)
final terminalApiProvider = TerminalApiProvider._();

/// The generated client over [terminalDioProvider]'s [Dio].

final class TerminalApiProvider
    extends $FunctionalProvider<TerminalApi, TerminalApi, TerminalApi>
    with $Provider<TerminalApi> {
  /// The generated client over [terminalDioProvider]'s [Dio].
  TerminalApiProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'terminalApiProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$terminalApiHash();

  @$internal
  @override
  $ProviderElement<TerminalApi> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  TerminalApi create(Ref ref) {
    return terminalApi(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(TerminalApi value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<TerminalApi>(value),
    );
  }
}

String _$terminalApiHash() => r'b6fcd8811fab995f66b0c73907ed44924374e4bc';

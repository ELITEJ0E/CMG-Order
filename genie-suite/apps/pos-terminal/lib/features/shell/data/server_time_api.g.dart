// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'server_time_api.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(serverTimeApi)
final serverTimeApiProvider = ServerTimeApiProvider._();

final class ServerTimeApiProvider
    extends $FunctionalProvider<ServerTimeApi, ServerTimeApi, ServerTimeApi>
    with $Provider<ServerTimeApi> {
  ServerTimeApiProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'serverTimeApiProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$serverTimeApiHash();

  @$internal
  @override
  $ProviderElement<ServerTimeApi> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  ServerTimeApi create(Ref ref) {
    return serverTimeApi(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(ServerTimeApi value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<ServerTimeApi>(value),
    );
  }
}

String _$serverTimeApiHash() => r'b08c8808b108e3474e1e5d5260022bd55b74a3bb';

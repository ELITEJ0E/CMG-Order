// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sync_api.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(syncApi)
final syncApiProvider = SyncApiProvider._();

final class SyncApiProvider
    extends $FunctionalProvider<SyncApi, SyncApi, SyncApi>
    with $Provider<SyncApi> {
  SyncApiProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'syncApiProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$syncApiHash();

  @$internal
  @override
  $ProviderElement<SyncApi> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  SyncApi create(Ref ref) {
    return syncApi(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(SyncApi value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<SyncApi>(value),
    );
  }
}

String _$syncApiHash() => r'33280ab731fdfa3fa730695d9edac1538f071a92';

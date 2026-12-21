// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sync_state_store.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(syncStateStore)
final syncStateStoreProvider = SyncStateStoreProvider._();

final class SyncStateStoreProvider
    extends $FunctionalProvider<SyncStateStore, SyncStateStore, SyncStateStore>
    with $Provider<SyncStateStore> {
  SyncStateStoreProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'syncStateStoreProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$syncStateStoreHash();

  @$internal
  @override
  $ProviderElement<SyncStateStore> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  SyncStateStore create(Ref ref) {
    return syncStateStore(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(SyncStateStore value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<SyncStateStore>(value),
    );
  }
}

String _$syncStateStoreHash() => r'92e0ce856cb2167050d4c7443aa4fb618ba9230b';

/// The sync state row, as it changes.

@ProviderFor(syncStateRow)
final syncStateRowProvider = SyncStateRowProvider._();

/// The sync state row, as it changes.

final class SyncStateRowProvider
    extends
        $FunctionalProvider<
          AsyncValue<SyncStateRow?>,
          SyncStateRow?,
          Stream<SyncStateRow?>
        >
    with $FutureModifier<SyncStateRow?>, $StreamProvider<SyncStateRow?> {
  /// The sync state row, as it changes.
  SyncStateRowProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'syncStateRowProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$syncStateRowHash();

  @$internal
  @override
  $StreamProviderElement<SyncStateRow?> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<SyncStateRow?> create(Ref ref) {
    return syncStateRow(ref);
  }
}

String _$syncStateRowHash() => r'23a37a47f686dda2da05145ad324c9a054a8739a';

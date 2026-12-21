// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sync_outbox.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(syncOutbox)
final syncOutboxProvider = SyncOutboxProvider._();

final class SyncOutboxProvider
    extends $FunctionalProvider<SyncOutbox, SyncOutbox, SyncOutbox>
    with $Provider<SyncOutbox> {
  SyncOutboxProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'syncOutboxProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$syncOutboxHash();

  @$internal
  @override
  $ProviderElement<SyncOutbox> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  SyncOutbox create(Ref ref) {
    return syncOutbox(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(SyncOutbox value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<SyncOutbox>(value),
    );
  }
}

String _$syncOutboxHash() => r'8710f99533e9ef034f4eccd1431aed8c13dbd683';

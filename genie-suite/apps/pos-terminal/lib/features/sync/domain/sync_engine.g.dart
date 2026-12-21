// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sync_engine.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Sends the outbox and reads the outlet's change feed (ADR-050), while the
/// tablet is paired.
///
/// One run pushes first, in batches of [SyncApi.maxBatch], until every
/// pending command is answered; then pulls from the stored cursor until the
/// feed has no more. It never pulls over a push without an answer: a feed
/// document holds this device's accepted commands, and folding the pending
/// ones onto it is right only once the device knows which it sent.
///
/// It runs on each submit, when the connection comes back, when the app
/// comes to the front, on Sync now, and every [interval] while the app is in
/// front, paired and not offline. A failure backs off ([backOff]); while the
/// connection monitor says offline, only a reconnect or Sync now starts it.

@ProviderFor(SyncEngine)
final syncEngineProvider = SyncEngineProvider._();

/// Sends the outbox and reads the outlet's change feed (ADR-050), while the
/// tablet is paired.
///
/// One run pushes first, in batches of [SyncApi.maxBatch], until every
/// pending command is answered; then pulls from the stored cursor until the
/// feed has no more. It never pulls over a push without an answer: a feed
/// document holds this device's accepted commands, and folding the pending
/// ones onto it is right only once the device knows which it sent.
///
/// It runs on each submit, when the connection comes back, when the app
/// comes to the front, on Sync now, and every [interval] while the app is in
/// front, paired and not offline. A failure backs off ([backOff]); while the
/// connection monitor says offline, only a reconnect or Sync now starts it.
final class SyncEngineProvider
    extends $NotifierProvider<SyncEngine, SyncStatus> {
  /// Sends the outbox and reads the outlet's change feed (ADR-050), while the
  /// tablet is paired.
  ///
  /// One run pushes first, in batches of [SyncApi.maxBatch], until every
  /// pending command is answered; then pulls from the stored cursor until the
  /// feed has no more. It never pulls over a push without an answer: a feed
  /// document holds this device's accepted commands, and folding the pending
  /// ones onto it is right only once the device knows which it sent.
  ///
  /// It runs on each submit, when the connection comes back, when the app
  /// comes to the front, on Sync now, and every [interval] while the app is in
  /// front, paired and not offline. A failure backs off ([backOff]); while the
  /// connection monitor says offline, only a reconnect or Sync now starts it.
  SyncEngineProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'syncEngineProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$syncEngineHash();

  @$internal
  @override
  SyncEngine create() => SyncEngine();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(SyncStatus value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<SyncStatus>(value),
    );
  }
}

String _$syncEngineHash() => r'fae927aa5e99c4a306de7b0acd10c21dc4d54019';

/// Sends the outbox and reads the outlet's change feed (ADR-050), while the
/// tablet is paired.
///
/// One run pushes first, in batches of [SyncApi.maxBatch], until every
/// pending command is answered; then pulls from the stored cursor until the
/// feed has no more. It never pulls over a push without an answer: a feed
/// document holds this device's accepted commands, and folding the pending
/// ones onto it is right only once the device knows which it sent.
///
/// It runs on each submit, when the connection comes back, when the app
/// comes to the front, on Sync now, and every [interval] while the app is in
/// front, paired and not offline. A failure backs off ([backOff]); while the
/// connection monitor says offline, only a reconnect or Sync now starts it.

abstract class _$SyncEngine extends $Notifier<SyncStatus> {
  SyncStatus build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<SyncStatus, SyncStatus>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<SyncStatus, SyncStatus>,
              SyncStatus,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

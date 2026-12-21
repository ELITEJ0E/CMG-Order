// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'connection_monitor.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(connectionPolicy)
final connectionPolicyProvider = ConnectionPolicyProvider._();

final class ConnectionPolicyProvider
    extends
        $FunctionalProvider<
          ConnectionPolicy,
          ConnectionPolicy,
          ConnectionPolicy
        >
    with $Provider<ConnectionPolicy> {
  ConnectionPolicyProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'connectionPolicyProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$connectionPolicyHash();

  @$internal
  @override
  $ProviderElement<ConnectionPolicy> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  ConnectionPolicy create(Ref ref) {
    return connectionPolicy(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(ConnectionPolicy value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<ConnectionPolicy>(value),
    );
  }
}

String _$connectionPolicyHash() => r'6d466ea48da9adefbbb1645e5ec2e4e93258a8b6';

/// Online or offline: the POS asks `GET /time` every
/// [ConnectionPolicy.pollEvery] while the app is in front, and is online
/// while its last answer is under [ConnectionPolicy.staleAfter] old.
///
/// [resume] and [pause] follow the app's lifecycle (`ConnectionPoller`). The
/// real sync status (the outbox, the last push) comes with sync (T4).

@ProviderFor(ConnectionMonitor)
final connectionMonitorProvider = ConnectionMonitorProvider._();

/// Online or offline: the POS asks `GET /time` every
/// [ConnectionPolicy.pollEvery] while the app is in front, and is online
/// while its last answer is under [ConnectionPolicy.staleAfter] old.
///
/// [resume] and [pause] follow the app's lifecycle (`ConnectionPoller`). The
/// real sync status (the outbox, the last push) comes with sync (T4).
final class ConnectionMonitorProvider
    extends $NotifierProvider<ConnectionMonitor, ConnectionStatus> {
  /// Online or offline: the POS asks `GET /time` every
  /// [ConnectionPolicy.pollEvery] while the app is in front, and is online
  /// while its last answer is under [ConnectionPolicy.staleAfter] old.
  ///
  /// [resume] and [pause] follow the app's lifecycle (`ConnectionPoller`). The
  /// real sync status (the outbox, the last push) comes with sync (T4).
  ConnectionMonitorProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'connectionMonitorProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$connectionMonitorHash();

  @$internal
  @override
  ConnectionMonitor create() => ConnectionMonitor();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(ConnectionStatus value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<ConnectionStatus>(value),
    );
  }
}

String _$connectionMonitorHash() => r'086496ab48157b45e67645baac190d979d1469bf';

/// Online or offline: the POS asks `GET /time` every
/// [ConnectionPolicy.pollEvery] while the app is in front, and is online
/// while its last answer is under [ConnectionPolicy.staleAfter] old.
///
/// [resume] and [pause] follow the app's lifecycle (`ConnectionPoller`). The
/// real sync status (the outbox, the last push) comes with sync (T4).

abstract class _$ConnectionMonitor extends $Notifier<ConnectionStatus> {
  ConnectionStatus build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<ConnectionStatus, ConnectionStatus>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<ConnectionStatus, ConnectionStatus>,
              ConnectionStatus,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

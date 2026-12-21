// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'device_session.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The device this tablet is paired as, or null while it is not paired.
///
/// It follows the local store, so pairing (which stores the device) and a
/// `GET /device` refresh show here. The backend answering that the token is
/// revoked ([DeviceRevocations]) unpairs it: the router then shows pairing.

@ProviderFor(DeviceSession)
final deviceSessionProvider = DeviceSessionProvider._();

/// The device this tablet is paired as, or null while it is not paired.
///
/// It follows the local store, so pairing (which stores the device) and a
/// `GET /device` refresh show here. The backend answering that the token is
/// revoked ([DeviceRevocations]) unpairs it: the router then shows pairing.
final class DeviceSessionProvider
    extends $StreamNotifierProvider<DeviceSession, PairedDevice?> {
  /// The device this tablet is paired as, or null while it is not paired.
  ///
  /// It follows the local store, so pairing (which stores the device) and a
  /// `GET /device` refresh show here. The backend answering that the token is
  /// revoked ([DeviceRevocations]) unpairs it: the router then shows pairing.
  DeviceSessionProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'deviceSessionProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$deviceSessionHash();

  @$internal
  @override
  DeviceSession create() => DeviceSession();
}

String _$deviceSessionHash() => r'a062281ede5e539be127bf06ca0c6eddac5aebe2';

/// The device this tablet is paired as, or null while it is not paired.
///
/// It follows the local store, so pairing (which stores the device) and a
/// `GET /device` refresh show here. The backend answering that the token is
/// revoked ([DeviceRevocations]) unpairs it: the router then shows pairing.

abstract class _$DeviceSession extends $StreamNotifier<PairedDevice?> {
  Stream<PairedDevice?> build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<AsyncValue<PairedDevice?>, PairedDevice?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<AsyncValue<PairedDevice?>, PairedDevice?>,
              AsyncValue<PairedDevice?>,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

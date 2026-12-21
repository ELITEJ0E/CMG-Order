// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'staff_sync.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Keeps the device and its staff list fresh while the tablet is paired: at
/// start, every [interval], when the app comes back to the front
/// ([refresh], from `ConnectionPoller`), and when the connection comes back.
///
/// Its state is when the staff list was last checked. A failed refresh is
/// left for the next: the store keeps what it had, and sign-in works on it.
/// A revoked token unpairs through the device token interceptor.

@ProviderFor(StaffSync)
final staffSyncProvider = StaffSyncProvider._();

/// Keeps the device and its staff list fresh while the tablet is paired: at
/// start, every [interval], when the app comes back to the front
/// ([refresh], from `ConnectionPoller`), and when the connection comes back.
///
/// Its state is when the staff list was last checked. A failed refresh is
/// left for the next: the store keeps what it had, and sign-in works on it.
/// A revoked token unpairs through the device token interceptor.
final class StaffSyncProvider extends $NotifierProvider<StaffSync, DateTime?> {
  /// Keeps the device and its staff list fresh while the tablet is paired: at
  /// start, every [interval], when the app comes back to the front
  /// ([refresh], from `ConnectionPoller`), and when the connection comes back.
  ///
  /// Its state is when the staff list was last checked. A failed refresh is
  /// left for the next: the store keeps what it had, and sign-in works on it.
  /// A revoked token unpairs through the device token interceptor.
  StaffSyncProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'staffSyncProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$staffSyncHash();

  @$internal
  @override
  StaffSync create() => StaffSync();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(DateTime? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<DateTime?>(value),
    );
  }
}

String _$staffSyncHash() => r'52f4fbf85258a1217c7229b42bd926ef0bc0bf45';

/// Keeps the device and its staff list fresh while the tablet is paired: at
/// start, every [interval], when the app comes back to the front
/// ([refresh], from `ConnectionPoller`), and when the connection comes back.
///
/// Its state is when the staff list was last checked. A failed refresh is
/// left for the next: the store keeps what it had, and sign-in works on it.
/// A revoked token unpairs through the device token interceptor.

abstract class _$StaffSync extends $Notifier<DateTime?> {
  DateTime? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<DateTime?, DateTime?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<DateTime?, DateTime?>,
              DateTime?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'update_required.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Whether the backend has asked for a newer build, and the minimum it
/// named. The banner and the lock screen show it; selling goes on.

@ProviderFor(AppUpdateRequired)
final appUpdateRequiredProvider = AppUpdateRequiredProvider._();

/// Whether the backend has asked for a newer build, and the minimum it
/// named. The banner and the lock screen show it; selling goes on.
final class AppUpdateRequiredProvider
    extends $NotifierProvider<AppUpdateRequired, ({String? minimumVersion})?> {
  /// Whether the backend has asked for a newer build, and the minimum it
  /// named. The banner and the lock screen show it; selling goes on.
  AppUpdateRequiredProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'appUpdateRequiredProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$appUpdateRequiredHash();

  @$internal
  @override
  AppUpdateRequired create() => AppUpdateRequired();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(({String? minimumVersion})? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<({String? minimumVersion})?>(value),
    );
  }
}

String _$appUpdateRequiredHash() => r'60883ae122da8abdd1463e62733ee39b29875fe4';

/// Whether the backend has asked for a newer build, and the minimum it
/// named. The banner and the lock screen show it; selling goes on.

abstract class _$AppUpdateRequired
    extends $Notifier<({String? minimumVersion})?> {
  ({String? minimumVersion})? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref =
        this.ref
            as $Ref<({String? minimumVersion})?, ({String? minimumVersion})?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<
                ({String? minimumVersion})?,
                ({String? minimumVersion})?
              >,
              ({String? minimumVersion})?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

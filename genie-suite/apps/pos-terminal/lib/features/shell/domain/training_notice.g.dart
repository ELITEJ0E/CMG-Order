// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'training_notice.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The notice waiting to be shown; null for none. `AppShell` shows it and
/// dismisses it, so one that comes on the lock waits for the sign-in.

@ProviderFor(TrainingNotices)
final trainingNoticesProvider = TrainingNoticesProvider._();

/// The notice waiting to be shown; null for none. `AppShell` shows it and
/// dismisses it, so one that comes on the lock waits for the sign-in.
final class TrainingNoticesProvider
    extends $NotifierProvider<TrainingNotices, TrainingNotice?> {
  /// The notice waiting to be shown; null for none. `AppShell` shows it and
  /// dismisses it, so one that comes on the lock waits for the sign-in.
  TrainingNoticesProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'trainingNoticesProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$trainingNoticesHash();

  @$internal
  @override
  TrainingNotices create() => TrainingNotices();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(TrainingNotice? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<TrainingNotice?>(value),
    );
  }
}

String _$trainingNoticesHash() => r'eb7d9727c4ff26dcb79b8db480dbb4d65b032e1a';

/// The notice waiting to be shown; null for none. `AppShell` shows it and
/// dismisses it, so one that comes on the lock waits for the sign-in.

abstract class _$TrainingNotices extends $Notifier<TrainingNotice?> {
  TrainingNotice? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<TrainingNotice?, TrainingNotice?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<TrainingNotice?, TrainingNotice?>,
              TrainingNotice?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

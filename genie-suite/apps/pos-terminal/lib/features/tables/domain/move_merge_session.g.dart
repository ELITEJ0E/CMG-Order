// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'move_merge_session.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The floor's Move or Merge mode (slice T9 call 15), null out of it. It
/// outlives the floor page's widgets, as a table's ticket starts it from
/// another route; leaving Tables ends it (the router), and so do signing out
/// and training starting or ending.

@ProviderFor(MoveMergeSession)
final moveMergeSessionProvider = MoveMergeSessionProvider._();

/// The floor's Move or Merge mode (slice T9 call 15), null out of it. It
/// outlives the floor page's widgets, as a table's ticket starts it from
/// another route; leaving Tables ends it (the router), and so do signing out
/// and training starting or ending.
final class MoveMergeSessionProvider
    extends $NotifierProvider<MoveMergeSession, MoveMergeState?> {
  /// The floor's Move or Merge mode (slice T9 call 15), null out of it. It
  /// outlives the floor page's widgets, as a table's ticket starts it from
  /// another route; leaving Tables ends it (the router), and so do signing out
  /// and training starting or ending.
  MoveMergeSessionProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'moveMergeSessionProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$moveMergeSessionHash();

  @$internal
  @override
  MoveMergeSession create() => MoveMergeSession();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(MoveMergeState? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<MoveMergeState?>(value),
    );
  }
}

String _$moveMergeSessionHash() => r'e853b0e5979e9669d774935dcb606f6cb9394a4e';

/// The floor's Move or Merge mode (slice T9 call 15), null out of it. It
/// outlives the floor page's widgets, as a table's ticket starts it from
/// another route; leaving Tables ends it (the router), and so do signing out
/// and training starting or ending.

abstract class _$MoveMergeSession extends $Notifier<MoveMergeState?> {
  MoveMergeState? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<MoveMergeState?, MoveMergeState?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<MoveMergeState?, MoveMergeState?>,
              MoveMergeState?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

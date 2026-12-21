// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'training_mode.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The ID of this counter's open training session, from the store: so the
/// till is still in training after a restart, offline and after a sync. Null
/// while it is in none, and while the tablet is not paired.
///
/// Loading until the paired device and its session have been read: not yet
/// known is not "no session" (`orderBookProvider` gives no book then).

@ProviderFor(trainingSessionId)
final trainingSessionIdProvider = TrainingSessionIdProvider._();

/// The ID of this counter's open training session, from the store: so the
/// till is still in training after a restart, offline and after a sync. Null
/// while it is in none, and while the tablet is not paired.
///
/// Loading until the paired device and its session have been read: not yet
/// known is not "no session" (`orderBookProvider` gives no book then).

final class TrainingSessionIdProvider
    extends $FunctionalProvider<AsyncValue<String?>, String?, Stream<String?>>
    with $FutureModifier<String?>, $StreamProvider<String?> {
  /// The ID of this counter's open training session, from the store: so the
  /// till is still in training after a restart, offline and after a sync. Null
  /// while it is in none, and while the tablet is not paired.
  ///
  /// Loading until the paired device and its session have been read: not yet
  /// known is not "no session" (`orderBookProvider` gives no book then).
  TrainingSessionIdProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'trainingSessionIdProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$trainingSessionIdHash();

  @$internal
  @override
  $StreamProviderElement<String?> $createElement($ProviderPointer pointer) =>
      $StreamProviderElement(pointer);

  @override
  Stream<String?> create(Ref ref) {
    return trainingSessionId(ref);
  }
}

String _$trainingSessionIdHash() => r'cd1d89f6681de3b0cb2b4b3ce557a6d8d5b5ea2f';

/// Whether the counter is in training mode, which shows its banner: its own
/// training session is open. Which orders the screens work on is
/// `orderBookProvider`'s, from the same session.
///
/// It remembers the session it started and the one it ended, so that a
/// change of mode nobody here asked for can be told apart
/// (`trainingNoticesProvider`).

@ProviderFor(TrainingMode)
final trainingModeProvider = TrainingModeProvider._();

/// Whether the counter is in training mode, which shows its banner: its own
/// training session is open. Which orders the screens work on is
/// `orderBookProvider`'s, from the same session.
///
/// It remembers the session it started and the one it ended, so that a
/// change of mode nobody here asked for can be told apart
/// (`trainingNoticesProvider`).
final class TrainingModeProvider extends $NotifierProvider<TrainingMode, bool> {
  /// Whether the counter is in training mode, which shows its banner: its own
  /// training session is open. Which orders the screens work on is
  /// `orderBookProvider`'s, from the same session.
  ///
  /// It remembers the session it started and the one it ended, so that a
  /// change of mode nobody here asked for can be told apart
  /// (`trainingNoticesProvider`).
  TrainingModeProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'trainingModeProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$trainingModeHash();

  @$internal
  @override
  TrainingMode create() => TrainingMode();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(bool value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<bool>(value),
    );
  }
}

String _$trainingModeHash() => r'4bba29fbd7f49e94ce86617b5ea6a512eb13a4b9';

/// Whether the counter is in training mode, which shows its banner: its own
/// training session is open. Which orders the screens work on is
/// `orderBookProvider`'s, from the same session.
///
/// It remembers the session it started and the one it ended, so that a
/// change of mode nobody here asked for can be told apart
/// (`trainingNoticesProvider`).

abstract class _$TrainingMode extends $Notifier<bool> {
  bool build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<bool, bool>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<bool, bool>,
              bool,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

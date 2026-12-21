// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'clock.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Clocking in and out (call 10: explicit; signing in clocks no one in).
/// Each is one command through [SyncOutbox.submit], applied here first so
/// it works offline, and real in training mode too. Each answers the entry
/// as it now stands, and throws the reducers' [CommandRejected]
/// (`already_clocked_in`, …) or a [StateError] while not paired.

@ProviderFor(ClockActions)
final clockActionsProvider = ClockActionsProvider._();

/// Clocking in and out (call 10: explicit; signing in clocks no one in).
/// Each is one command through [SyncOutbox.submit], applied here first so
/// it works offline, and real in training mode too. Each answers the entry
/// as it now stands, and throws the reducers' [CommandRejected]
/// (`already_clocked_in`, …) or a [StateError] while not paired.
final class ClockActionsProvider extends $NotifierProvider<ClockActions, void> {
  /// Clocking in and out (call 10: explicit; signing in clocks no one in).
  /// Each is one command through [SyncOutbox.submit], applied here first so
  /// it works offline, and real in training mode too. Each answers the entry
  /// as it now stands, and throws the reducers' [CommandRejected]
  /// (`already_clocked_in`, …) or a [StateError] while not paired.
  ClockActionsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'clockActionsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$clockActionsHash();

  @$internal
  @override
  ClockActions create() => ClockActions();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(void value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<void>(value),
    );
  }
}

String _$clockActionsHash() => r'045604303c29096f6f4ee0c829a768d4285771a1';

/// Clocking in and out (call 10: explicit; signing in clocks no one in).
/// Each is one command through [SyncOutbox.submit], applied here first so
/// it works offline, and real in training mode too. Each answers the entry
/// as it now stands, and throws the reducers' [CommandRejected]
/// (`already_clocked_in`, …) or a [StateError] while not paired.

abstract class _$ClockActions extends $Notifier<void> {
  void build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<void, void>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<void, void>,
              void,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

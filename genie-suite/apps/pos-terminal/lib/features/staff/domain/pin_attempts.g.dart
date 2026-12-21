// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pin_attempts.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Counts wrong PINs for whoever is picked on a [PinPad]. Kept outside the
/// screen, so leaving and coming back does not reset a locked pad: only
/// picking someone else, or a right PIN, does.

@ProviderFor(PinAttempts)
final pinAttemptsProvider = PinAttemptsFamily._();

/// Counts wrong PINs for whoever is picked on a [PinPad]. Kept outside the
/// screen, so leaving and coming back does not reset a locked pad: only
/// picking someone else, or a right PIN, does.
final class PinAttemptsProvider
    extends $NotifierProvider<PinAttempts, PinAttemptsState> {
  /// Counts wrong PINs for whoever is picked on a [PinPad]. Kept outside the
  /// screen, so leaving and coming back does not reset a locked pad: only
  /// picking someone else, or a right PIN, does.
  PinAttemptsProvider._({
    required PinAttemptsFamily super.from,
    required PinPad super.argument,
  }) : super(
         retry: null,
         name: r'pinAttemptsProvider',
         isAutoDispose: false,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$pinAttemptsHash();

  @override
  String toString() {
    return r'pinAttemptsProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  PinAttempts create() => PinAttempts();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(PinAttemptsState value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<PinAttemptsState>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is PinAttemptsProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$pinAttemptsHash() => r'c63a89159788ee56a1ffb0a16ecf99edcf1d3a51';

/// Counts wrong PINs for whoever is picked on a [PinPad]. Kept outside the
/// screen, so leaving and coming back does not reset a locked pad: only
/// picking someone else, or a right PIN, does.

final class PinAttemptsFamily extends $Family
    with
        $ClassFamilyOverride<
          PinAttempts,
          PinAttemptsState,
          PinAttemptsState,
          PinAttemptsState,
          PinPad
        > {
  PinAttemptsFamily._()
    : super(
        retry: null,
        name: r'pinAttemptsProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: false,
      );

  /// Counts wrong PINs for whoever is picked on a [PinPad]. Kept outside the
  /// screen, so leaving and coming back does not reset a locked pad: only
  /// picking someone else, or a right PIN, does.

  PinAttemptsProvider call(PinPad pad) =>
      PinAttemptsProvider._(argument: pad, from: this);

  @override
  String toString() => r'pinAttemptsProvider';
}

/// Counts wrong PINs for whoever is picked on a [PinPad]. Kept outside the
/// screen, so leaving and coming back does not reset a locked pad: only
/// picking someone else, or a right PIN, does.

abstract class _$PinAttempts extends $Notifier<PinAttemptsState> {
  late final _$args = ref.$arg as PinPad;
  PinPad get pad => _$args;

  PinAttemptsState build(PinPad pad);
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<PinAttemptsState, PinAttemptsState>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<PinAttemptsState, PinAttemptsState>,
              PinAttemptsState,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, () => build(_$args));
  }
}

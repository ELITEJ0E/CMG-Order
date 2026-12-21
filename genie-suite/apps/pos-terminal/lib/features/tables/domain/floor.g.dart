// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'floor.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The floor as the store has it; null while no catalogue is loaded (T9c's
/// no-tables state draws then too).

@ProviderFor(floorView)
final floorViewProvider = FloorViewProvider._();

/// The floor as the store has it; null while no catalogue is loaded (T9c's
/// no-tables state draws then too).

final class FloorViewProvider
    extends $FunctionalProvider<FloorView?, FloorView?, FloorView?>
    with $Provider<FloorView?> {
  /// The floor as the store has it; null while no catalogue is loaded (T9c's
  /// no-tables state draws then too).
  FloorViewProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'floorViewProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$floorViewHash();

  @$internal
  @override
  $ProviderElement<FloorView?> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  FloorView? create(Ref ref) {
    return floorView(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(FloorView? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<FloorView?>(value),
    );
  }
}

String _$floorViewHash() => r'93ff084d6b983d5438b6212204b9ceb1efce21a1';

/// Now, for the tiles' dining time: again at the start of every minute (the
/// wall clock). Dining time is a duration, so the outlet's zone does not
/// change it.

@ProviderFor(diningClock)
final diningClockProvider = DiningClockProvider._();

/// Now, for the tiles' dining time: again at the start of every minute (the
/// wall clock). Dining time is a duration, so the outlet's zone does not
/// change it.

final class DiningClockProvider
    extends $FunctionalProvider<DateTime, DateTime, DateTime>
    with $Provider<DateTime> {
  /// Now, for the tiles' dining time: again at the start of every minute (the
  /// wall clock). Dining time is a duration, so the outlet's zone does not
  /// change it.
  DiningClockProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'diningClockProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$diningClockHash();

  @$internal
  @override
  $ProviderElement<DateTime> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  DateTime create(Ref ref) {
    return diningClock(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(DateTime value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<DateTime>(value),
    );
  }
}

String _$diningClockHash() => r'2eb7a571cda6a0934bdcfd88d42739e4cd3d5928';

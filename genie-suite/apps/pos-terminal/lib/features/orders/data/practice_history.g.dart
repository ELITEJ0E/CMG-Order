// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'practice_history.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The practice history, from the practice store.

@ProviderFor(practiceHistory)
final practiceHistoryProvider = PracticeHistoryProvider._();

/// The practice history, from the practice store.

final class PracticeHistoryProvider
    extends
        $FunctionalProvider<PracticeHistory, PracticeHistory, PracticeHistory>
    with $Provider<PracticeHistory> {
  /// The practice history, from the practice store.
  PracticeHistoryProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'practiceHistoryProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$practiceHistoryHash();

  @$internal
  @override
  $ProviderElement<PracticeHistory> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  PracticeHistory create(Ref ref) {
    return practiceHistory(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(PracticeHistory value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<PracticeHistory>(value),
    );
  }
}

String _$practiceHistoryHash() => r'6045de0a154328d9d46506cc4e306635ff65ec75';

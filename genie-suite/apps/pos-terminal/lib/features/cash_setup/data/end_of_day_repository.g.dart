// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'end_of_day_repository.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(endOfDayRepository)
final endOfDayRepositoryProvider = EndOfDayRepositoryProvider._();

final class EndOfDayRepositoryProvider
    extends
        $FunctionalProvider<
          EndOfDayRepository,
          EndOfDayRepository,
          EndOfDayRepository
        >
    with $Provider<EndOfDayRepository> {
  EndOfDayRepositoryProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'endOfDayRepositoryProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$endOfDayRepositoryHash();

  @$internal
  @override
  $ProviderElement<EndOfDayRepository> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  EndOfDayRepository create(Ref ref) {
    return endOfDayRepository(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(EndOfDayRepository value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<EndOfDayRepository>(value),
    );
  }
}

String _$endOfDayRepositoryHash() =>
    r'b10042761dd48dd13074d226f3292ffbd0b45dbc';

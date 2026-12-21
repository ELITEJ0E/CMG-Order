// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'end_of_day_flows.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// End of day's Count drawer asked Current drawer to open its count dialog
/// once it shows this counter's drawer (call 11). Current drawer [take]s
/// the request when it opens.

@ProviderFor(CountDrawerRequest)
final countDrawerRequestProvider = CountDrawerRequestProvider._();

/// End of day's Count drawer asked Current drawer to open its count dialog
/// once it shows this counter's drawer (call 11). Current drawer [take]s
/// the request when it opens.
final class CountDrawerRequestProvider
    extends $NotifierProvider<CountDrawerRequest, bool> {
  /// End of day's Count drawer asked Current drawer to open its count dialog
  /// once it shows this counter's drawer (call 11). Current drawer [take]s
  /// the request when it opens.
  CountDrawerRequestProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'countDrawerRequestProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$countDrawerRequestHash();

  @$internal
  @override
  CountDrawerRequest create() => CountDrawerRequest();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(bool value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<bool>(value),
    );
  }
}

String _$countDrawerRequestHash() =>
    r'5e4647d5963a155c4269bc69374c6ce6bb470344';

/// End of day's Count drawer asked Current drawer to open its count dialog
/// once it shows this counter's drawer (call 11). Current drawer [take]s
/// the request when it opens.

abstract class _$CountDrawerRequest extends $Notifier<bool> {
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

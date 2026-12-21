// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'table_display.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The floor's Table display (slice T9 call 16): what the tiles show, kept
/// in the device's settings (default Amount and Dining time).

@ProviderFor(TableDisplayNotifier)
final tableDisplayProvider = TableDisplayNotifierProvider._();

/// The floor's Table display (slice T9 call 16): what the tiles show, kept
/// in the device's settings (default Amount and Dining time).
final class TableDisplayNotifierProvider
    extends $NotifierProvider<TableDisplayNotifier, TableDisplayChoice> {
  /// The floor's Table display (slice T9 call 16): what the tiles show, kept
  /// in the device's settings (default Amount and Dining time).
  TableDisplayNotifierProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'tableDisplayProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$tableDisplayNotifierHash();

  @$internal
  @override
  TableDisplayNotifier create() => TableDisplayNotifier();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(TableDisplayChoice value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<TableDisplayChoice>(value),
    );
  }
}

String _$tableDisplayNotifierHash() =>
    r'7750b21852bb2691139d7ef5f0367b9187e87e31';

/// The floor's Table display (slice T9 call 16): what the tiles show, kept
/// in the device's settings (default Amount and Dining time).

abstract class _$TableDisplayNotifier extends $Notifier<TableDisplayChoice> {
  TableDisplayChoice build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<TableDisplayChoice, TableDisplayChoice>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<TableDisplayChoice, TableDisplayChoice>,
              TableDisplayChoice,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'drawer_history.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Drawer history's rows (and the rail badge's count); empty while the
/// drawer is not read yet.

@ProviderFor(drawerHistoryRows)
final drawerHistoryRowsProvider = DrawerHistoryRowsProvider._();

/// Drawer history's rows (and the rail badge's count); empty while the
/// drawer is not read yet.

final class DrawerHistoryRowsProvider
    extends
        $FunctionalProvider<
          List<DrawerHistoryRow>,
          List<DrawerHistoryRow>,
          List<DrawerHistoryRow>
        >
    with $Provider<List<DrawerHistoryRow>> {
  /// Drawer history's rows (and the rail badge's count); empty while the
  /// drawer is not read yet.
  DrawerHistoryRowsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'drawerHistoryRowsProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$drawerHistoryRowsHash();

  @$internal
  @override
  $ProviderElement<List<DrawerHistoryRow>> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  List<DrawerHistoryRow> create(Ref ref) {
    return drawerHistoryRows(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(List<DrawerHistoryRow> value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<List<DrawerHistoryRow>>(value),
    );
  }
}

String _$drawerHistoryRowsHash() => r'a119192f39f97b50c42119163478e73350bb7bdb';

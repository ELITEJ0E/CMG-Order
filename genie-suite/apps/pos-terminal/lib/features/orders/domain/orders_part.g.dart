// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'orders_part.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The part of the Orders hub on screen (slice T15a call 11): the Queue
/// first, then the part last seen. Kept in memory only.

@ProviderFor(ShownOrdersPart)
final shownOrdersPartProvider = ShownOrdersPartProvider._();

/// The part of the Orders hub on screen (slice T15a call 11): the Queue
/// first, then the part last seen. Kept in memory only.
final class ShownOrdersPartProvider
    extends $NotifierProvider<ShownOrdersPart, OrdersPart> {
  /// The part of the Orders hub on screen (slice T15a call 11): the Queue
  /// first, then the part last seen. Kept in memory only.
  ShownOrdersPartProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'shownOrdersPartProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$shownOrdersPartHash();

  @$internal
  @override
  ShownOrdersPart create() => ShownOrdersPart();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(OrdersPart value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<OrdersPart>(value),
    );
  }
}

String _$shownOrdersPartHash() => r'53e952da2446a3604881e0adcc7d7f1800e2123a';

/// The part of the Orders hub on screen (slice T15a call 11): the Queue
/// first, then the part last seen. Kept in memory only.

abstract class _$ShownOrdersPart extends $Notifier<OrdersPart> {
  OrdersPart build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<OrdersPart, OrdersPart>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<OrdersPart, OrdersPart>,
              OrdersPart,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

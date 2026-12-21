// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'record_store.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(recordStore)
final recordStoreProvider = RecordStoreProvider._();

final class RecordStoreProvider
    extends $FunctionalProvider<RecordStore, RecordStore, RecordStore>
    with $Provider<RecordStore> {
  RecordStoreProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'recordStoreProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$recordStoreHash();

  @$internal
  @override
  $ProviderElement<RecordStore> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  RecordStore create(Ref ref) {
    return recordStore(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(RecordStore value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<RecordStore>(value),
    );
  }
}

String _$recordStoreHash() => r'f2900f0a91b883c15839a1aa50792c21d90029dc';

/// The outlet's open and held orders. The screens read `openOrdersProvider`
/// (`order_book.dart`), which is these out of training only.

@ProviderFor(outletOpenOrders)
final outletOpenOrdersProvider = OutletOpenOrdersProvider._();

/// The outlet's open and held orders. The screens read `openOrdersProvider`
/// (`order_book.dart`), which is these out of training only.

final class OutletOpenOrdersProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<OrderDocument>>,
          List<OrderDocument>,
          Stream<List<OrderDocument>>
        >
    with
        $FutureModifier<List<OrderDocument>>,
        $StreamProvider<List<OrderDocument>> {
  /// The outlet's open and held orders. The screens read `openOrdersProvider`
  /// (`order_book.dart`), which is these out of training only.
  OutletOpenOrdersProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'outletOpenOrdersProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$outletOpenOrdersHash();

  @$internal
  @override
  $StreamProviderElement<List<OrderDocument>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<OrderDocument>> create(Ref ref) {
    return outletOpenOrders(ref);
  }
}

String _$outletOpenOrdersHash() => r'1ddf40ebbf255fc14d34079551fe96b490eab22f';

/// The outlet's orders with a round the kitchen has not handed over, from
/// any till. The Queue reads `kitchenOrdersProvider` (`order_book.dart`).

@ProviderFor(outletKitchenOrders)
final outletKitchenOrdersProvider = OutletKitchenOrdersProvider._();

/// The outlet's orders with a round the kitchen has not handed over, from
/// any till. The Queue reads `kitchenOrdersProvider` (`order_book.dart`).

final class OutletKitchenOrdersProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<OrderDocument>>,
          List<OrderDocument>,
          Stream<List<OrderDocument>>
        >
    with
        $FutureModifier<List<OrderDocument>>,
        $StreamProvider<List<OrderDocument>> {
  /// The outlet's orders with a round the kitchen has not handed over, from
  /// any till. The Queue reads `kitchenOrdersProvider` (`order_book.dart`).
  OutletKitchenOrdersProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'outletKitchenOrdersProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$outletKitchenOrdersHash();

  @$internal
  @override
  $StreamProviderElement<List<OrderDocument>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<OrderDocument>> create(Ref ref) {
    return outletKitchenOrders(ref);
  }
}

String _$outletKitchenOrdersHash() =>
    r'a9307f0a4f8ae847d9a1857a300a77dc60fc6817';

/// The outlet's business days as this device has them.

@ProviderFor(storedBusinessDays)
final storedBusinessDaysProvider = StoredBusinessDaysProvider._();

/// The outlet's business days as this device has them.

final class StoredBusinessDaysProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<BusinessDayDocument>>,
          List<BusinessDayDocument>,
          Stream<List<BusinessDayDocument>>
        >
    with
        $FutureModifier<List<BusinessDayDocument>>,
        $StreamProvider<List<BusinessDayDocument>> {
  /// The outlet's business days as this device has them.
  StoredBusinessDaysProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'storedBusinessDaysProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$storedBusinessDaysHash();

  @$internal
  @override
  $StreamProviderElement<List<BusinessDayDocument>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<BusinessDayDocument>> create(Ref ref) {
    return storedBusinessDays(ref);
  }
}

String _$storedBusinessDaysHash() =>
    r'fa8681bc033af13f31f7863dfe70b1cffe624749';

/// The counter's drawer sessions of the business day, oldest opened first.

@ProviderFor(drawerSessions)
final drawerSessionsProvider = DrawerSessionsFamily._();

/// The counter's drawer sessions of the business day, oldest opened first.

final class DrawerSessionsProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<DrawerSessionDocument>>,
          List<DrawerSessionDocument>,
          Stream<List<DrawerSessionDocument>>
        >
    with
        $FutureModifier<List<DrawerSessionDocument>>,
        $StreamProvider<List<DrawerSessionDocument>> {
  /// The counter's drawer sessions of the business day, oldest opened first.
  DrawerSessionsProvider._({
    required DrawerSessionsFamily super.from,
    required (String, String) super.argument,
  }) : super(
         retry: null,
         name: r'drawerSessionsProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$drawerSessionsHash();

  @override
  String toString() {
    return r'drawerSessionsProvider'
        ''
        '$argument';
  }

  @$internal
  @override
  $StreamProviderElement<List<DrawerSessionDocument>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<DrawerSessionDocument>> create(Ref ref) {
    final argument = this.argument as (String, String);
    return drawerSessions(ref, argument.$1, argument.$2);
  }

  @override
  bool operator ==(Object other) {
    return other is DrawerSessionsProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$drawerSessionsHash() => r'34c122fd160798d14c5cd37f392614784d773056';

/// The counter's drawer sessions of the business day, oldest opened first.

final class DrawerSessionsFamily extends $Family
    with
        $FunctionalFamilyOverride<
          Stream<List<DrawerSessionDocument>>,
          (String, String)
        > {
  DrawerSessionsFamily._()
    : super(
        retry: null,
        name: r'drawerSessionsProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// The counter's drawer sessions of the business day, oldest opened first.

  DrawerSessionsProvider call(String counterId, String businessDate) =>
      DrawerSessionsProvider._(argument: (counterId, businessDate), from: this);

  @override
  String toString() => r'drawerSessionsProvider';
}

/// The outlet's open clock entries, earliest in first.

@ProviderFor(openClockEntries)
final openClockEntriesProvider = OpenClockEntriesProvider._();

/// The outlet's open clock entries, earliest in first.

final class OpenClockEntriesProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<ClockEntryDocument>>,
          List<ClockEntryDocument>,
          Stream<List<ClockEntryDocument>>
        >
    with
        $FutureModifier<List<ClockEntryDocument>>,
        $StreamProvider<List<ClockEntryDocument>> {
  /// The outlet's open clock entries, earliest in first.
  OpenClockEntriesProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'openClockEntriesProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$openClockEntriesHash();

  @$internal
  @override
  $StreamProviderElement<List<ClockEntryDocument>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<ClockEntryDocument>> create(Ref ref) {
    return openClockEntries(ref);
  }
}

String _$openClockEntriesHash() => r'8dc97b2380ea2678c92b7afdfbf9841d61f0d123';

/// The staff member's open clock entry; null while not clocked in.

@ProviderFor(openClockEntry)
final openClockEntryProvider = OpenClockEntryFamily._();

/// The staff member's open clock entry; null while not clocked in.

final class OpenClockEntryProvider
    extends
        $FunctionalProvider<
          AsyncValue<ClockEntryDocument?>,
          ClockEntryDocument?,
          Stream<ClockEntryDocument?>
        >
    with
        $FutureModifier<ClockEntryDocument?>,
        $StreamProvider<ClockEntryDocument?> {
  /// The staff member's open clock entry; null while not clocked in.
  OpenClockEntryProvider._({
    required OpenClockEntryFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'openClockEntryProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$openClockEntryHash();

  @override
  String toString() {
    return r'openClockEntryProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $StreamProviderElement<ClockEntryDocument?> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<ClockEntryDocument?> create(Ref ref) {
    final argument = this.argument as String;
    return openClockEntry(ref, argument);
  }

  @override
  bool operator ==(Object other) {
    return other is OpenClockEntryProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$openClockEntryHash() => r'39ecff87b049adfb7e555b7166332bf92a42a725';

/// The staff member's open clock entry; null while not clocked in.

final class OpenClockEntryFamily extends $Family
    with $FunctionalFamilyOverride<Stream<ClockEntryDocument?>, String> {
  OpenClockEntryFamily._()
    : super(
        retry: null,
        name: r'openClockEntryProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// The staff member's open clock entry; null while not clocked in.

  OpenClockEntryProvider call(String staffId) =>
      OpenClockEntryProvider._(argument: staffId, from: this);

  @override
  String toString() => r'openClockEntryProvider';
}

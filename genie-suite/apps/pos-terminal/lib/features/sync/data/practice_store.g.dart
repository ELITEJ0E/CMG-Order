// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'practice_store.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(practiceStore)
final practiceStoreProvider = PracticeStoreProvider._();

final class PracticeStoreProvider
    extends $FunctionalProvider<PracticeStore, PracticeStore, PracticeStore>
    with $Provider<PracticeStore> {
  PracticeStoreProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'practiceStoreProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$practiceStoreHash();

  @$internal
  @override
  $ProviderElement<PracticeStore> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  PracticeStore create(Ref ref) {
    return practiceStore(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(PracticeStore value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<PracticeStore>(value),
    );
  }
}

String _$practiceStoreHash() => r'cc029ddc1c7f7c4a6bf21f2fa80d604ec513bc3c';

/// The open and held practice orders of training session [sessionId].

@ProviderFor(practiceOpenOrders)
final practiceOpenOrdersProvider = PracticeOpenOrdersFamily._();

/// The open and held practice orders of training session [sessionId].

final class PracticeOpenOrdersProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<OrderDocument>>,
          List<OrderDocument>,
          Stream<List<OrderDocument>>
        >
    with
        $FutureModifier<List<OrderDocument>>,
        $StreamProvider<List<OrderDocument>> {
  /// The open and held practice orders of training session [sessionId].
  PracticeOpenOrdersProvider._({
    required PracticeOpenOrdersFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'practiceOpenOrdersProvider',
         isAutoDispose: false,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$practiceOpenOrdersHash();

  @override
  String toString() {
    return r'practiceOpenOrdersProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $StreamProviderElement<List<OrderDocument>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<OrderDocument>> create(Ref ref) {
    final argument = this.argument as String;
    return practiceOpenOrders(ref, argument);
  }

  @override
  bool operator ==(Object other) {
    return other is PracticeOpenOrdersProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$practiceOpenOrdersHash() =>
    r'1fae253f217dab5afd11ae2650fd96c8e145e797';

/// The open and held practice orders of training session [sessionId].

final class PracticeOpenOrdersFamily extends $Family
    with $FunctionalFamilyOverride<Stream<List<OrderDocument>>, String> {
  PracticeOpenOrdersFamily._()
    : super(
        retry: null,
        name: r'practiceOpenOrdersProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: false,
      );

  /// The open and held practice orders of training session [sessionId].

  PracticeOpenOrdersProvider call(String sessionId) =>
      PracticeOpenOrdersProvider._(argument: sessionId, from: this);

  @override
  String toString() => r'practiceOpenOrdersProvider';
}

/// The practice orders of training session [sessionId] with a round not
/// handed over.

@ProviderFor(practiceKitchenOrders)
final practiceKitchenOrdersProvider = PracticeKitchenOrdersFamily._();

/// The practice orders of training session [sessionId] with a round not
/// handed over.

final class PracticeKitchenOrdersProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<OrderDocument>>,
          List<OrderDocument>,
          Stream<List<OrderDocument>>
        >
    with
        $FutureModifier<List<OrderDocument>>,
        $StreamProvider<List<OrderDocument>> {
  /// The practice orders of training session [sessionId] with a round not
  /// handed over.
  PracticeKitchenOrdersProvider._({
    required PracticeKitchenOrdersFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'practiceKitchenOrdersProvider',
         isAutoDispose: false,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$practiceKitchenOrdersHash();

  @override
  String toString() {
    return r'practiceKitchenOrdersProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  $StreamProviderElement<List<OrderDocument>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<OrderDocument>> create(Ref ref) {
    final argument = this.argument as String;
    return practiceKitchenOrders(ref, argument);
  }

  @override
  bool operator ==(Object other) {
    return other is PracticeKitchenOrdersProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$practiceKitchenOrdersHash() =>
    r'd6363ffdac4c7967f709360549c0465b043ba0e1';

/// The practice orders of training session [sessionId] with a round not
/// handed over.

final class PracticeKitchenOrdersFamily extends $Family
    with $FunctionalFamilyOverride<Stream<List<OrderDocument>>, String> {
  PracticeKitchenOrdersFamily._()
    : super(
        retry: null,
        name: r'practiceKitchenOrdersProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: false,
      );

  /// The practice orders of training session [sessionId] with a round not
  /// handed over.

  PracticeKitchenOrdersProvider call(String sessionId) =>
      PracticeKitchenOrdersProvider._(argument: sessionId, from: this);

  @override
  String toString() => r'practiceKitchenOrdersProvider';
}

/// How many practice orders the tablet keeps (Counter & modes' clearing
/// row).

@ProviderFor(practiceCount)
final practiceCountProvider = PracticeCountProvider._();

/// How many practice orders the tablet keeps (Counter & modes' clearing
/// row).

final class PracticeCountProvider
    extends $FunctionalProvider<AsyncValue<int>, int, Stream<int>>
    with $FutureModifier<int>, $StreamProvider<int> {
  /// How many practice orders the tablet keeps (Counter & modes' clearing
  /// row).
  PracticeCountProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'practiceCountProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$practiceCountHash();

  @$internal
  @override
  $StreamProviderElement<int> $createElement($ProviderPointer pointer) =>
      $StreamProviderElement(pointer);

  @override
  Stream<int> create(Ref ref) {
    return practiceCount(ref);
  }
}

String _$practiceCountHash() => r'4837f96322a826a3a172d4ec170dae167ce78dd1';

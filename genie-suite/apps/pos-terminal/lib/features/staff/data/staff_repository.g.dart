// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'staff_repository.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(staffRepository)
final staffRepositoryProvider = StaffRepositoryProvider._();

final class StaffRepositoryProvider
    extends
        $FunctionalProvider<StaffRepository, StaffRepository, StaffRepository>
    with $Provider<StaffRepository> {
  StaffRepositoryProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'staffRepositoryProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$staffRepositoryHash();

  @$internal
  @override
  $ProviderElement<StaffRepository> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  StaffRepository create(Ref ref) {
    return staffRepository(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(StaffRepository value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<StaffRepository>(value),
    );
  }
}

String _$staffRepositoryHash() => r'fff23c799fd01a98fed80d7586ab91f3085279ac';

/// The outlet's staff from the local store, in the backend's order.

@ProviderFor(staffList)
final staffListProvider = StaffListProvider._();

/// The outlet's staff from the local store, in the backend's order.

final class StaffListProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<StaffMember>>,
          List<StaffMember>,
          Stream<List<StaffMember>>
        >
    with
        $FutureModifier<List<StaffMember>>,
        $StreamProvider<List<StaffMember>> {
  /// The outlet's staff from the local store, in the backend's order.
  StaffListProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'staffListProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$staffListHash();

  @$internal
  @override
  $StreamProviderElement<List<StaffMember>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<StaffMember>> create(Ref ref) {
    return staffList(ref);
  }
}

String _$staffListHash() => r'e776ce910ca288cec019face96de00af689a9dfd';

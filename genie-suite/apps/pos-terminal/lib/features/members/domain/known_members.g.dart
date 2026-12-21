// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'known_members.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Whether orders here take a member: the Tenant has the CDP.

@ProviderFor(membersOn)
final membersOnProvider = MembersOnProvider._();

/// Whether orders here take a member: the Tenant has the CDP.

final class MembersOnProvider extends $FunctionalProvider<bool, bool, bool>
    with $Provider<bool> {
  /// Whether orders here take a member: the Tenant has the CDP.
  MembersOnProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'membersOnProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$membersOnHash();

  @$internal
  @override
  $ProviderElement<bool> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  bool create(Ref ref) {
    return membersOn(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(bool value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<bool>(value),
    );
  }
}

String _$membersOnHash() => r'e181a06a838c09a8910a84598696269bc3593ae9';

/// The members found or signed up on this tablet today, by ID. An order
/// holds the ID alone and the CDP has no lookup by it, so a name is known
/// only while it is here: in memory, until the tablet is unpaired, the
/// business date changes or the app restarts.

@ProviderFor(KnownMembers)
final knownMembersProvider = KnownMembersProvider._();

/// The members found or signed up on this tablet today, by ID. An order
/// holds the ID alone and the CDP has no lookup by it, so a name is known
/// only while it is here: in memory, until the tablet is unpaired, the
/// business date changes or the app restarts.
final class KnownMembersProvider
    extends $NotifierProvider<KnownMembers, Map<String, MemberProfile>> {
  /// The members found or signed up on this tablet today, by ID. An order
  /// holds the ID alone and the CDP has no lookup by it, so a name is known
  /// only while it is here: in memory, until the tablet is unpaired, the
  /// business date changes or the app restarts.
  KnownMembersProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'knownMembersProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$knownMembersHash();

  @$internal
  @override
  KnownMembers create() => KnownMembers();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(Map<String, MemberProfile> value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<Map<String, MemberProfile>>(value),
    );
  }
}

String _$knownMembersHash() => r'a081ca6a717f794dda064517c4bf9fa637a7c84f';

/// The members found or signed up on this tablet today, by ID. An order
/// holds the ID alone and the CDP has no lookup by it, so a name is known
/// only while it is here: in memory, until the tablet is unpaired, the
/// business date changes or the app restarts.

abstract class _$KnownMembers extends $Notifier<Map<String, MemberProfile>> {
  Map<String, MemberProfile> build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref =
        this.ref
            as $Ref<Map<String, MemberProfile>, Map<String, MemberProfile>>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<
                Map<String, MemberProfile>,
                Map<String, MemberProfile>
              >,
              Map<String, MemberProfile>,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

/// The paired device's ID; null while there is none.

@ProviderFor(pairedDeviceId)
final pairedDeviceIdProvider = PairedDeviceIdProvider._();

/// The paired device's ID; null while there is none.

final class PairedDeviceIdProvider
    extends $FunctionalProvider<String?, String?, String?>
    with $Provider<String?> {
  /// The paired device's ID; null while there is none.
  PairedDeviceIdProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'pairedDeviceIdProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$pairedDeviceIdHash();

  @$internal
  @override
  $ProviderElement<String?> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  String? create(Ref ref) {
    return pairedDeviceId(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(String? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<String?>(value),
    );
  }
}

String _$pairedDeviceIdHash() => r'4a699fc96c4b371c69dfbb6b741c89f5511ac70b';

/// The date of the business day sales are filed under; null while none is
/// open.

@ProviderFor(businessDateNow)
final businessDateNowProvider = BusinessDateNowProvider._();

/// The date of the business day sales are filed under; null while none is
/// open.

final class BusinessDateNowProvider
    extends $FunctionalProvider<DateTime?, DateTime?, DateTime?>
    with $Provider<DateTime?> {
  /// The date of the business day sales are filed under; null while none is
  /// open.
  BusinessDateNowProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'businessDateNowProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$businessDateNowHash();

  @$internal
  @override
  $ProviderElement<DateTime?> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  DateTime? create(Ref ref) {
    return businessDateNow(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(DateTime? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<DateTime?>(value),
    );
  }
}

String _$businessDateNowHash() => r'0e8d8beaabe5aeee3ba36883bcee76ac6406eefa';

/// Whether the till shows points: the loyalty programme is running and is
/// earned at the till. Read with a search, again once an hour old, and kept
/// in memory; false until read, and when it cannot be.

@ProviderFor(PointsShown)
final pointsShownProvider = PointsShownProvider._();

/// Whether the till shows points: the loyalty programme is running and is
/// earned at the till. Read with a search, again once an hour old, and kept
/// in memory; false until read, and when it cannot be.
final class PointsShownProvider extends $NotifierProvider<PointsShown, bool> {
  /// Whether the till shows points: the loyalty programme is running and is
  /// earned at the till. Read with a search, again once an hour old, and kept
  /// in memory; false until read, and when it cannot be.
  PointsShownProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'pointsShownProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$pointsShownHash();

  @$internal
  @override
  PointsShown create() => PointsShown();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(bool value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<bool>(value),
    );
  }
}

String _$pointsShownHash() => r'd51ae8003f9fc55f112fd81810986bc471726f5f';

/// Whether the till shows points: the loyalty programme is running and is
/// earned at the till. Read with a search, again once an hour old, and kept
/// in memory; false until read, and when it cannot be.

abstract class _$PointsShown extends $Notifier<bool> {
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

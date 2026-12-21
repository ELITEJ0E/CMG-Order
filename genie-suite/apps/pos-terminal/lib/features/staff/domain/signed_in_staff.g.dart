// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'signed_in_staff.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The staff member signed in at this counter, or null while the lock screen
/// is up.
///
/// It follows the staff list: a refresh gives the fresh record (a new PIN
/// hash, a new role), and someone the list no longer has (made inactive in
/// the Back Office, or the device unpaired) is signed out.

@ProviderFor(SignedInStaff)
final signedInStaffProvider = SignedInStaffProvider._();

/// The staff member signed in at this counter, or null while the lock screen
/// is up.
///
/// It follows the staff list: a refresh gives the fresh record (a new PIN
/// hash, a new role), and someone the list no longer has (made inactive in
/// the Back Office, or the device unpaired) is signed out.
final class SignedInStaffProvider
    extends $NotifierProvider<SignedInStaff, StaffMember?> {
  /// The staff member signed in at this counter, or null while the lock screen
  /// is up.
  ///
  /// It follows the staff list: a refresh gives the fresh record (a new PIN
  /// hash, a new role), and someone the list no longer has (made inactive in
  /// the Back Office, or the device unpaired) is signed out.
  SignedInStaffProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'signedInStaffProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$signedInStaffHash();

  @$internal
  @override
  SignedInStaff create() => SignedInStaff();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(StaffMember? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<StaffMember?>(value),
    );
  }
}

String _$signedInStaffHash() => r'8b669a8a8cab02365a0fe83b933bfad4753abf11';

/// The staff member signed in at this counter, or null while the lock screen
/// is up.
///
/// It follows the staff list: a refresh gives the fresh record (a new PIN
/// hash, a new role), and someone the list no longer has (made inactive in
/// the Back Office, or the device unpaired) is signed out.

abstract class _$SignedInStaff extends $Notifier<StaffMember?> {
  StaffMember? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<StaffMember?, StaffMember?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<StaffMember?, StaffMember?>,
              StaffMember?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

/// Who signed in last, by staff ID: the lock screen picks them first. Kept
/// in memory; after a restart the lock screen picks the first in the list.

@ProviderFor(LastSignedInStaff)
final lastSignedInStaffProvider = LastSignedInStaffProvider._();

/// Who signed in last, by staff ID: the lock screen picks them first. Kept
/// in memory; after a restart the lock screen picks the first in the list.
final class LastSignedInStaffProvider
    extends $NotifierProvider<LastSignedInStaff, String?> {
  /// Who signed in last, by staff ID: the lock screen picks them first. Kept
  /// in memory; after a restart the lock screen picks the first in the list.
  LastSignedInStaffProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'lastSignedInStaffProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$lastSignedInStaffHash();

  @$internal
  @override
  LastSignedInStaff create() => LastSignedInStaff();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(String? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<String?>(value),
    );
  }
}

String _$lastSignedInStaffHash() => r'a46ee798a71b89896ff70510540d4bf84853a980';

/// Who signed in last, by staff ID: the lock screen picks them first. Kept
/// in memory; after a restart the lock screen picks the first in the list.

abstract class _$LastSignedInStaff extends $Notifier<String?> {
  String? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<String?, String?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<String?, String?>,
              String?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}

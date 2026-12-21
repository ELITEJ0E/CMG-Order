import 'package:collection/collection.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'signed_in_staff.g.dart';

/// The staff member signed in at this counter, or null while the lock screen
/// is up.
///
/// It follows the staff list: a refresh gives the fresh record (a new PIN
/// hash, a new role), and someone the list no longer has (made inactive in
/// the Back Office, or the device unpaired) is signed out.
@Riverpod(keepAlive: true)
class SignedInStaff extends _$SignedInStaff {
  @override
  StaffMember? build() {
    ref.listen(staffListProvider, (_, next) {
      final current = state;
      final staff = next.value;
      if (current == null || staff == null) return;
      state = staff.firstWhereOrNull((s) => s.id == current.id);
    });
    return null;
  }

  void signIn(StaffMember staff) {
    ref.read(lastSignedInStaffProvider.notifier).remember(staff.id);
    state = staff;
  }

  /// Signs out: the lock screen.
  void lock() => state = null;
}

/// Who signed in last, by staff ID: the lock screen picks them first. Kept
/// in memory; after a restart the lock screen picks the first in the list.
@Riverpod(keepAlive: true)
class LastSignedInStaff extends _$LastSignedInStaff {
  @override
  String? build() => null;

  // A notifier's API is methods, not setters.
  // ignore: use_setters_to_change_properties
  void remember(String staffId) => state = staffId;
}

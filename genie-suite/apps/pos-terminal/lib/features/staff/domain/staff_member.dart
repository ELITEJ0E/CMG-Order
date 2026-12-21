import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';

export 'package:pos_terminal/core/database/app_database.dart' show StaffMember;

/// What the screens read off a [StaffMember] (a row of the local store).
extension StaffMemberX on StaffMember {
  /// "AR": the first letters of the first two names.
  String get initials => name
      .split(' ')
      .where((part) => part.isNotEmpty)
      .take(2)
      .map((part) => part.characters.first.toUpperCase())
      .join();

  /// "Aisyah": the side rail, which has room for one word.
  String get firstName => name.split(' ').first;

  /// The role, or null for one this version of the app does not know.
  Role? get knownRole => Role.values.tryByValue(role);

  /// Whether the server says this person may approve [permission]. The
  /// server's list, not [Role.can], decides: the Back Office may grant
  /// permissions by person or add roles before the app knows them.
  bool holds(Permission permission) => permissions.contains(permission.value);
}

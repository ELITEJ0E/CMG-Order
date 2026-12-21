import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/members/domain/my_phone.dart';

/// How the screens write a member.
extension MemberWords on AppLocalizations {
  /// "Farah Z."; "Member" for one who gave no name.
  String memberName(MemberProfile member) => member.firstName ?? memberUnnamed;

  /// "Farah Z. (Gold)", for a [name] as [memberName] has it or cut short.
  String memberTitle(String name, String? tier) =>
      tier == null ? name : memberNameTier(name, tier);

  /// "2,480 pts".
  String memberPointsOf(MemberProfile member) =>
      memberPoints(formatCount(member.points), member.pointsName);

  String memberAddedText(MemberProfile member) => switch (member.tier) {
    null => memberAdded(memberName(member)),
    final tier => memberAddedTier(memberName(member), tier),
  };

  /// "+60 12 318 4417, 2,480 pts", from [MyPhone]'s digits; the points only
  /// when [points].
  String memberFoundLine(
    MemberProfile member,
    String digits, {
    required bool points,
  }) {
    final number = '+60 ${MyPhone.format(digits)}';
    return points ? memberNumberPoints(number, memberPointsOf(member)) : number;
  }
}

/// "FZ" for "Farah Z."; null for a member with no name.
String? memberInitials(MemberProfile? member) {
  final name = member?.firstName;
  if (name == null) return null;
  return name
      .split(RegExp(r'\s+'))
      .where((part) => part.isNotEmpty)
      .take(2)
      .map((part) => part.characters.first.toUpperCase())
      .join();
}

/// The profile of [member], from the members this tablet knows.
MemberProfile? profileOf(
  TicketMember? member,
  Map<String, MemberProfile> known,
) => switch (member) {
  LinkedTicketMember(:final memberId) => known[memberId],
  SavedNumber() || null => null,
};

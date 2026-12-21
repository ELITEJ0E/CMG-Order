import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';

/// A member as the CDP describes them, for the screen: in memory only, never
/// stored, logged or printed (PDPA). The order keeps [memberId] alone.
@immutable
final class MemberProfile {
  const new({
    required this.memberId,
    required this.firstName,
    required this.tier,
    required this.points,
    required this.pointsOne,
    required this.pointsMany,
  });

  final String memberId;

  /// Null when the CDP has none: the screen reads "Member".
  final String? firstName;

  /// The tier's name; null for a member in none.
  final String? tier;

  /// The points they can use now (`points_available`).
  final int points;

  /// What the Tenant calls one point, and any other number of them.
  final String pointsOne;
  final String pointsMany;

  String get pointsName => points == 1 ? pointsOne : pointsMany;

  /// Leaves out the name: personal data.
  @override
  String toString() => 'MemberProfile($memberId)';
}

/// What the cashier chose for an order: a member of the CDP's, or a number
/// to save for it.
@immutable
sealed class MemberChoice {
  const new();

  MemberCommand commandFor(String orderId);

  /// How the order's ticket shows it.
  TicketMember get onTicket;
}

final class LinkMember extends MemberChoice {
  const new(this.memberId);

  final String memberId;

  @override
  MemberCommand commandFor(String orderId) =>
      MemberLinked(orderId: orderId, memberId: memberId);

  @override
  TicketMember get onTicket => LinkedTicketMember(memberId);
}

/// A customer's details, as typed at the till: personal data.
@immutable
final class MemberDetails {
  const new({
    required this.phone,
    required this.firstName,
    required this.email,
    required this.sms,
    required this.emailConsent,
    required this.whatsapp,
  });

  /// E.164.
  final String phone;
  final String? firstName;
  final String? email;
  final bool sms;
  final bool emailConsent;
  final bool whatsapp;

  /// Whether a sign-up with these is the same request as one with [other].
  @override
  bool operator ==(Object other) =>
      other is MemberDetails &&
      other.phone == phone &&
      other.firstName == firstName &&
      other.email == email &&
      other.sms == sms &&
      other.emailConsent == emailConsent &&
      other.whatsapp == whatsapp;

  @override
  int get hashCode =>
      Object.hash(phone, firstName, email, sms, emailConsent, whatsapp);

  /// Says nothing of the customer.
  @override
  String toString() => 'MemberDetails';
}

/// A number saved on the order for the CDP to make the member from once it
/// is paid.
final class CaptureMember extends MemberChoice {
  const new(this.details);

  final MemberDetails details;

  @override
  MemberCommand commandFor(String orderId) => MemberCaptured(
    orderId: orderId,
    phone: details.phone,
    firstName: details.firstName,
    email: details.email,
    smsConsent: details.sms,
    emailConsent: details.emailConsent,
    whatsappConsent: details.whatsapp,
  );

  @override
  TicketMember get onTicket => const SavedNumber();

  @override
  String toString() => 'CaptureMember';
}

/// An order's member as its record (or a draft) has it: an ID, or the fact
/// of a saved number. The name comes from `knownMembersProvider`.
@immutable
sealed class TicketMember {
  const new();

  static TicketMember? of(OrderMember? member) => switch (member) {
    null => null,
    OrderMember(:final memberId?) => LinkedTicketMember(memberId),
    OrderMember() => const SavedNumber(),
  };
}

final class LinkedTicketMember extends TicketMember {
  const new(this.memberId);

  final String memberId;

  @override
  bool operator ==(Object other) =>
      other is LinkedTicketMember && other.memberId == memberId;

  @override
  int get hashCode => memberId.hashCode;
}

final class SavedNumber extends TicketMember {
  const new();

  @override
  bool operator ==(Object other) => other is SavedNumber;

  @override
  int get hashCode => 0;
}

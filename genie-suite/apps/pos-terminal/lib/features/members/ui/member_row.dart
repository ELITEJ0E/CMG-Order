import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/members/ui/find_member_flow.dart';
import 'package:pos_terminal/features/members/ui/member_parts.dart';
import 'package:pos_terminal/features/members/ui/member_words.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';

/// The ticket's member row (c01, d03): Add member, or the order's member
/// with their tier and points, or the number saved for the CDP. A tap opens
/// Find member. Not there for a Tenant without the CDP.
class MemberRow extends ConsumerWidget {
  const new({required this.source, required this.ticket, super.key});

  final TicketSource source;
  final Ticket ticket;

  static const _line = Color(0xFFEAEEF5);

  /// Under the name (`.k-mb-name`).
  static const _underline = Color(0xFFCBD5E1);

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(membersOnProvider)) return const SizedBox.shrink();
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final ticket = this.ticket;
    final member = ticket.member;
    final profile = ref.watch(
      knownMembersProvider.select((known) => profileOf(member, known)),
    );
    final pointsShown = ref.watch(pointsShownProvider);

    Text hint(String text, {Color? color}) => Text(
      text,
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
      style: tokens.text.xs.copyWith(
        color: color ?? c.inkSubtle,
        fontWeight: FontWeight.w600,
      ),
    );
    Text name(String text, {Color? color}) => Text(
      text,
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
      style: tokens.text.sm.bold.copyWith(color: color ?? c.ink),
    );

    final (Widget what, String action) = switch (member) {
      null => (
        Row(
          children: [
            name(l10n.orderAddMember, color: c.accentInk),
            const SizedBox(width: 8),
            Expanded(child: hint(l10n.orderMemberHint)),
          ],
        ),
        l10n.orderMemberFind,
      ),
      SavedNumber() => (
        NameAndTag(
          name: name(l10n.memberNumberSaved),
          tag: hint(l10n.memberAddedOncePaid),
        ),
        l10n.memberChange,
      ),
      LinkedTicketMember() when profile == null => (
        name(l10n.memberLinked),
        l10n.memberChange,
      ),
      LinkedTicketMember() => (
        NameAndTag(
          name: DecoratedBox(
            decoration: const BoxDecoration(
              border: Border(bottom: BorderSide(color: _underline)),
            ),
            child: name(l10n.memberName(profile!)),
          ),
          tag: profile.tier == null ? null : hint(profile.tier!),
        ),
        pointsShown ? l10n.memberPointsOf(profile) : l10n.memberChange,
      ),
    };

    return Semantics(
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () {
          // Not before the till knows its menu and day.
          if (ticket is NoTicket) return;
          unawaited(
            showFindMember(
              context,
              source: source,
              orderId: ticket is OrderTicket ? ticket.order.id : null,
              member: member,
            ),
          );
        },
        child: Container(
          // 8 + a 24 line + 10, and the hairline.
          constraints: const BoxConstraints(minHeight: 43),
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 10),
          decoration: const BoxDecoration(
            border: Border(bottom: BorderSide(color: _line)),
          ),
          child: LayoutBuilder(
            builder: (context, constraints) => Row(
              children: [
                Icon(LucideIcons.user, size: 16, color: c.inkSubtle),
                const SizedBox(width: 8),
                Expanded(child: what),
                const SizedBox(width: 8),
                ConstrainedBox(
                  constraints: BoxConstraints(
                    maxWidth: constraints.maxWidth / 2,
                  ),
                  child: Text(
                    action,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.xs.bold.copyWith(color: c.accentInk),
                  ),
                ),
                const SizedBox(width: 4),
                Icon(LucideIcons.chevronRight, size: 16, color: c.accentInk),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

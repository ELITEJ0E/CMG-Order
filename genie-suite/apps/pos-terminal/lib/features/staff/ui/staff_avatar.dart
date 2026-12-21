import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';

/// A staff member's initials in a round avatar.
class StaffAvatar extends StatelessWidget {
  const new({
    required this.staff,
    super.key,
    this.size = 36,
    this.color = const Color(0xFF0F172A),
    this.ring = 0,
  });

  final StaffMember staff;

  /// The whole avatar, [ring] included.
  final double size;
  final Color color;

  /// A white ring inside [size], as the lock screen's avatars have
  /// (`.k-lk-av.sm`: 36 across, a 2px white border, so 32 of colour).
  final double ring;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: color,
        shape: BoxShape.circle,
        border: ring > 0
            ? Border.all(color: tokens.colors.surface, width: ring)
            : null,
      ),
      child: Text(
        staff.initials,
        style: tokens.text.xs.bold.copyWith(
          color: tokens.colors.surface,
          height: 1,
          fontSize: size < 34 ? 12 : 14,
        ),
      ),
    );
  }
}

extension StaffRoleLabel on StaffMember {
  /// The role as staff read it, in title case as the prototype has it:
  /// "Cashier", "Outlet Manager". A role the app does not know yet shows as
  /// the server sent it.
  String roleLabel(AppLocalizations l10n) => switch (knownRole) {
    Role.cashier => l10n.roleCashier,
    Role.kitchenCrew => l10n.roleKitchenCrew,
    Role.assistantManager => l10n.roleAssistantManager,
    Role.outletManager => l10n.roleOutletManager,
    null => role,
  };
}

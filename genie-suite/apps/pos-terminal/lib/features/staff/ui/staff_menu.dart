import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_menu.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/change_pin_dialog.dart';
import 'package:pos_terminal/features/staff/ui/clock_dialog.dart';
import 'package:pos_terminal/features/staff/ui/staff_avatar.dart';

/// The staff chip's menu (g15): change my PIN, clock in or out, lock. It
/// opens as a 440 wide card under the chip, right edges lined up (the top
/// bar), or beside it, bottoms lined up (the side rail). [context] is the
/// chip's.
///
/// Clock in / out opens the clock dialog for the signed-in person (call
/// 10), its Switch staff locking as Lock does. Switching staff is Lock: the
/// lock screen picks the next person.
Future<void> showStaffMenu(
  BuildContext context, {
  required VoidCallback onLock,
}) {
  return showAnchoredMenu<void>(
    context,
    builder: (_) => StaffMenu(
      onLock: onLock,
      // From the chip's context: the menu's own is gone once it closes.
      onChangePin: () => showChangePinDialog(context),
      onClock: (staff) =>
          showClockDialog(context, staff, onSwitchStaff: onLock),
    ),
  );
}

class StaffMenu extends ConsumerWidget {
  const new({
    required this.onLock,
    required this.onChangePin,
    required this.onClock,
    super.key,
  });

  final VoidCallback onLock;
  final VoidCallback onChangePin;

  /// Opens Clock in / out for the signed-in person, once the menu closed.
  final ValueChanged<StaffMember> onClock;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final staff = ref.watch(signedInStaffProvider);
    if (staff == null) return const SizedBox.shrink();

    return PosMenuCard(
      title: staff.name,
      subtitle: staff.roleLabel(l10n),
      rows: [
        PosMenuRow(
          icon: LucideIcons.keyRound,
          label: l10n.staffMenuChangePin,
          onTap: () {
            Navigator.of(context).pop();
            onChangePin();
          },
        ),
        PosMenuRow(
          icon: LucideIcons.clock,
          label: l10n.staffMenuClock,
          onTap: () {
            Navigator.of(context).pop();
            onClock(staff);
          },
        ),
        PosMenuRow(
          icon: LucideIcons.lock,
          label: l10n.navLock,
          onTap: () {
            Navigator.of(context).pop();
            onLock();
          },
        ),
      ],
    );
  }
}

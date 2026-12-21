import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/orders/domain/orders_badge.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/pending_sync.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/shell/ui/count_badge.dart';
import 'package:pos_terminal/features/shell/ui/nav_destination.dart';
import 'package:pos_terminal/features/shell/ui/shell_status.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/staff_menu.dart';

/// Tier 1, the top bar (the default layout, `j06`): the four pages on the
/// left; the connection, the clock, the staff chip and Lock on the right.
class TopBar extends ConsumerWidget {
  const new({
    required this.current,
    required this.onSelect,
    required this.onLock,
    super.key,
  });

  final ShellTab current;
  final ValueChanged<ShellTab> onSelect;
  final VoidCallback onLock;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final staff = ref.watch(signedInStaffProvider);
    final ordersBadge = ref.watch(ordersBadgeCountProvider);
    const edge = 1.5;

    return Semantics(
      container: true,
      explicitChildNodes: true,
      label: context.l10n.navPages,
      child: Container(
        height: tokens.sizes.topBar,
        decoration: BoxDecoration(
          color: c.surface,
          boxShadow: tokens.shadows.topBar,
        ),
        child: Stack(
          children: [
            Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              height: edge,
              child: ColoredBox(color: c.barEdge),
            ),
            Padding(
              padding: EdgeInsets.symmetric(horizontal: tokens.space.x4),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // `.k-dock-tabs { margin-right: 8px }` and the dock's own
                  // 8px gap: 16 between the tabs and the right-hand group.
                  Expanded(
                    child: Padding(
                      padding: EdgeInsets.only(right: tokens.space.x4),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          for (final tab in ShellTab.values)
                            Expanded(
                              child: _TopTab(
                                tab: tab,
                                selected: tab == current,
                                badge: tab == ShellTab.orders ? ordersBadge : 0,
                                onTap: () => onSelect(tab),
                              ),
                            ),
                        ],
                      ),
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.only(bottom: edge),
                    child: Row(
                      children: [
                        Container(
                          width: 1,
                          height: 26,
                          margin: EdgeInsets.symmetric(
                            horizontal: tokens.space.x1,
                          ),
                          color: c.line,
                        ),
                        SizedBox(width: tokens.space.x2),
                        const _TopStatus(),
                        SizedBox(width: tokens.space.x2),
                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 2),
                          child: Text(
                            shellClockText(context, ref),
                            style: tokens.text.sm.bold.tabular.copyWith(
                              color: c.ink,
                            ),
                          ),
                        ),
                        if (staff != null) ...[
                          SizedBox(width: tokens.space.x2),
                          Builder(
                            builder: (chip) => _StaffChip(
                              staff: staff,
                              onTap: () => showStaffMenu(chip, onLock: onLock),
                            ),
                          ),
                        ],
                        SizedBox(width: tokens.space.x2),
                        _LockButton(onTap: onLock),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _TopTab extends StatelessWidget {
  const new({
    required this.tab,
    required this.selected,
    required this.badge,
    required this.onTap,
  });

  final ShellTab tab;
  final bool selected;
  final int badge;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final color = selected ? c.accent : c.inkMuted;
    final label = tab.label(l10n);

    return Semantics(
      button: true,
      selected: selected,
      label: label,
      excludeSemantics: badge == 0,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Stack(
          children: [
            Center(
              child: Padding(
                padding: EdgeInsets.symmetric(horizontal: tokens.space.x2),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(tab.icon, size: tokens.sizes.icon, color: color),
                    SizedBox(width: tokens.space.x2),
                    Flexible(
                      child: Text(
                        label,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        // 700 selected too, as the prototype's late override
                        // ("tabs are 14/700 when selected too"): colour and the
                        // underline mark the tab, not the weight.
                        style: tokens.text.sm.bold.copyWith(color: color),
                      ),
                    ),
                    if (badge > 0) ...[
                      SizedBox(width: tokens.space.x2),
                      Semantics(
                        label: l10n.navOrdersBadge(badge),
                        excludeSemantics: true,
                        child: CountBadge(
                          count: badge,
                          size: 22,
                          color: c.dangerFill,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ),
            if (selected)
              Positioned(
                left: tokens.space.x3,
                right: tokens.space.x3,
                bottom: 0,
                height: 3,
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    color: c.accent,
                    borderRadius: const BorderRadius.vertical(
                      top: Radius.circular(3),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _TopStatus extends ConsumerWidget {
  const new();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final pending = ref.watch(pendingSyncCountProvider);
    final (dot, text, label) = switch (ref.watch(connectionMonitorProvider)) {
      ConnectionOnline() => (c.positiveFill, c.inkSubtle, l10n.statusOnline),
      ConnectionOffline() => (
        c.dangerDot,
        c.dangerInk,
        pending > 0 ? l10n.statusOfflinePending(pending) : l10n.statusOffline,
      ),
      ConnectionChecking() => (
        c.lineStrong,
        c.inkSubtle,
        l10n.statusConnecting,
      ),
    };
    return Semantics(
      liveRegion: true,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 8,
            height: 8,
            decoration: BoxDecoration(color: dot, shape: BoxShape.circle),
          ),
          SizedBox(width: tokens.space.x2),
          Text(label, style: tokens.text.xs.bold.copyWith(color: text)),
        ],
      ),
    );
  }
}

/// The signed-in staff member; tapping it opens the staff menu (g15).
class _StaffChip extends StatelessWidget {
  const new({required this.staff, required this.onTap});

  final StaffMember staff;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final avatar = tokens.sizes.avatar;
    final chip = Container(
      height: tokens.sizes.buttonSm,
      padding: EdgeInsets.only(left: 5, right: tokens.space.x3),
      decoration: BoxDecoration(
        color: c.surfaceTonal,
        borderRadius: BorderRadius.circular(tokens.sizes.buttonSm / 2),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: avatar,
            height: avatar,
            alignment: Alignment.center,
            decoration: BoxDecoration(color: c.navy, shape: BoxShape.circle),
            child: Text(
              staff.initials,
              style: tokens.text.xs.bold.copyWith(color: c.surface, height: 1),
            ),
          ),
          SizedBox(width: tokens.space.x2),
          Text(
            staff.shortName,
            style: tokens.text.sm.bold.copyWith(color: c.ink),
          ),
        ],
      ),
    );
    return Semantics(
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: chip,
      ),
    );
  }
}

class _LockButton extends StatelessWidget {
  const new({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: tokens.sizes.buttonSm,
          padding: EdgeInsets.symmetric(horizontal: tokens.space.x3),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                LucideIcons.lock,
                size: tokens.sizes.icon,
                color: c.inkMuted,
              ),
              SizedBox(width: tokens.space.x2),
              Text(
                context.l10n.navLock,
                style: tokens.text.sm.bold.copyWith(color: c.inkMuted),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

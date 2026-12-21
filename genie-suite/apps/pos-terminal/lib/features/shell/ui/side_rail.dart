import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/orders/domain/orders_badge.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/shell/ui/count_badge.dart';
import 'package:pos_terminal/features/shell/ui/nav_destination.dart';
import 'package:pos_terminal/features/shell/ui/shell_status.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/staff_menu.dart';

/// Tier 1, the side rail (the alternate layout, `j01`–`j05`): a dark 88px
/// card on the left with the four pages, then the clock, the connection,
/// the staff member and Lock at the bottom.
class SideRail extends ConsumerWidget {
  const new({
    required this.current,
    required this.onSelect,
    required this.onLock,
    super.key,
    this.docked = false,
  });

  final ShellTab current;
  final ValueChanged<ShellTab> onSelect;
  final VoidCallback onLock;

  /// In the dual rail beside a page's sub-rail (Cash & Setup): the rail
  /// draws no card of its own, the dual rail's `#0E1322` shows through.
  final bool docked;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final staff = ref.watch(signedInStaffProvider);
    final ordersBadge = ref.watch(ordersBadgeCountProvider);

    return Semantics(
      container: true,
      explicitChildNodes: true,
      label: l10n.navPages,
      child: Container(
        width: tokens.sizes.rail,
        padding: EdgeInsets.symmetric(
          vertical: tokens.space.x3,
          horizontal: tokens.space.x2,
        ),
        decoration: docked
            ? null
            : BoxDecoration(
                color: c.navy,
                borderRadius: BorderRadius.circular(tokens.radii.rail),
              ),
        child: Column(
          children: [
            for (final tab in ShellTab.values) ...[
              if (tab.index > 0) SizedBox(height: tokens.space.x1),
              _RailButton(
                icon: tab.icon,
                label: tab.railLabel(l10n),
                selected: tab == current,
                badge: tab == ShellTab.orders ? ordersBadge : 0,
                onTap: () => onSelect(tab),
              ),
            ],
            const Spacer(),
            Text(
              shellClockText(context, ref),
              // The prototype's spans inherit the body's line-height 1.45.
              style: tokens.text.xs.bold.tabular.copyWith(
                color: c.onNavyBright,
                height: 1.45,
              ),
            ),
            SizedBox(height: tokens.space.x1),
            const _RailStatus(),
            if (staff != null) ...[
              SizedBox(height: tokens.space.x2),
              Builder(
                builder: (chip) => _RailButton(
                  avatar: staff.initials,
                  label: staff.firstName,
                  selected: false,
                  onTap: () => showStaffMenu(chip, onLock: onLock),
                ),
              ),
            ],
            SizedBox(height: tokens.space.x1),
            _RailButton(
              icon: LucideIcons.lock,
              label: l10n.navLock,
              selected: false,
              onTap: onLock,
            ),
          ],
        ),
      ),
    );
  }
}

class _RailButton extends StatelessWidget {
  const new({
    required this.label,
    required this.selected,
    this.icon,
    this.avatar,
    this.badge = 0,
    this.onTap,
  });

  final IconData? icon;

  /// Initials in a round avatar, instead of an icon.
  final String? avatar;
  final String label;
  final bool selected;
  final int badge;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final color = selected ? c.surface : c.onNavyMuted;

    final Widget glyph;
    if (avatar != null) {
      glyph = Container(
        width: tokens.sizes.avatar,
        height: tokens.sizes.avatar,
        alignment: Alignment.center,
        decoration: const BoxDecoration(
          color: Color(0x1FFFFFFF),
          shape: BoxShape.circle,
        ),
        child: Text(
          avatar!,
          style: tokens.text.xs.bold.copyWith(color: c.surface, height: 1),
        ),
      );
    } else {
      glyph = Icon(icon, size: tokens.sizes.railIcon, color: color);
    }

    final body = Container(
      width: double.infinity,
      constraints: BoxConstraints(minHeight: tokens.sizes.buttonLg),
      padding: EdgeInsets.symmetric(
        vertical: tokens.space.x2,
        horizontal: tokens.space.x1,
      ),
      decoration: BoxDecoration(
        color: selected ? c.accent : null,
        borderRadius: BorderRadius.circular(tokens.radii.card),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          glyph,
          SizedBox(height: tokens.space.x1),
          // A label a little wider than the button ("Takeaway") shrinks to
          // fit, where the prototype lets it overflow.
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              label,
              maxLines: 1,
              textAlign: TextAlign.center,
              style: (selected ? tokens.text.xs.heavy : tokens.text.xs.bold)
                  .copyWith(color: color, height: 1.15),
            ),
          ),
        ],
      ),
    );

    final withBadge = badge == 0
        ? body
        : Stack(
            clipBehavior: Clip.none,
            children: [
              body,
              Positioned(
                top: tokens.space.x1,
                right: tokens.space.x2,
                child: Semantics(
                  label: context.l10n.navOrdersBadge(badge),
                  excludeSemantics: true,
                  child: CountBadge(count: badge, size: 20, color: c.dangerDot),
                ),
              ),
            ],
          );

    if (onTap == null) {
      return Semantics(label: label, excludeSemantics: true, child: withBadge);
    }
    return Semantics(
      button: true,
      selected: selected,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: withBadge,
      ),
    );
  }
}

class _RailStatus extends ConsumerWidget {
  const new();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final (dot, text, label) = switch (ref.watch(connectionMonitorProvider)) {
      ConnectionOnline() => (
        c.positiveDot,
        c.onNavyPositive,
        l10n.statusOnline,
      ),
      ConnectionOffline() => (c.dangerDot, c.onNavyDanger, l10n.statusOffline),
      ConnectionChecking() => (
        c.onNavyMuted,
        c.onNavyMuted,
        l10n.statusConnecting,
      ),
    };
    return Semantics(
      liveRegion: true,
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Container(
            width: 8,
            height: 8,
            decoration: BoxDecoration(color: dot, shape: BoxShape.circle),
          ),
          SizedBox(width: tokens.space.x1),
          Flexible(
            child: Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: tokens.text.xs.bold.copyWith(color: text, height: 1.45),
            ),
          ),
        ],
      ),
    );
  }
}

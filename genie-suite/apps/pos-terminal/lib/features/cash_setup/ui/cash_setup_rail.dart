import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/domain/device_status.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer_history.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';
import 'package:pos_terminal/features/cash_setup/ui/hub_parts.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/shell/domain/mode_banner_shown.dart';

/// Cash & Setup's dark sub-rail (`.k-dark-rail.k45-sub`, call 2): the
/// sections in two groups, Cash management and Manager settings, with
/// their badges (call 20). Tapping a row goes to its section's route.
///
/// Drawn by the hub beside its page card with the top bar, and [docked] in
/// the side rail layout's dual rail (`.k88-dual`), which `AppShell` draws.
class CashSetupRail extends StatelessWidget {
  const new({required this.current, super.key, this.docked = false});

  /// The section shown.
  final CashSetupSection? current;

  /// In the dual rail: `#1C253B`, a `rgba(255,255,255,.09)` edge, radius 12
  /// and no shadow, where alone it is `#161C30`, `.08`, 18 and a shadow.
  final bool docked;

  /// The rail's width.
  static const width = 232.0;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final radius = BorderRadius.circular(docked ? 12 : tokens.radii.dialog);

    Widget group(String label, {required bool first}) => Padding(
      padding: EdgeInsets.fromLTRB(12, first ? 2 : 8, 12, 4),
      child: Text(
        label,
        style: tokens.text.xs.bold.body.copyWith(color: _Ink.group),
      ),
    );

    return Semantics(
      container: true,
      explicitChildNodes: true,
      label: l10n.cashSetupSections,
      child: Container(
        width: width,
        padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 8),
        decoration: BoxDecoration(
          color: docked ? c.navyRaised : c.navy,
          borderRadius: radius,
          border: Border.all(
            color: docked ? const Color(0x17FFFFFF) : const Color(0x14FFFFFF),
          ),
          boxShadow: docked
              ? null
              : const [
                  BoxShadow(
                    color: Color(0x5C0F172A),
                    offset: Offset(0, 12),
                    blurRadius: 28,
                    spreadRadius: -10,
                  ),
                ],
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final section in CashSetupSection.values) ...[
              if (section == CashSetupSection.drawer)
                group(l10n.cashSetupGroupCash, first: true)
              else if (section == CashSetupSection.devices) ...[
                const SizedBox(height: 4),
                group(l10n.cashSetupGroupManager, first: false),
              ],
              const SizedBox(height: 4),
              _RailRow(
                section: section,
                selected: section == current,
                onTap: () => context.go(section.path),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// The rail's inks.
abstract final class _Ink {
  /// The group labels (`#8290AD`).
  static const group = Color(0xFF8290AD);

  /// A row's badge on the dark rail: `rgba(255,255,255,.12)`.
  static const badge = Color(0x1FFFFFFF);
}

extension on CashSetupSection {
  IconData get icon => switch (this) {
    CashSetupSection.drawer => LucideIcons.banknote,
    CashSetupSection.history => LucideIcons.history,
    CashSetupSection.endOfDay => LucideIcons.moon,
    CashSetupSection.devices => LucideIcons.monitor,
    CashSetupSection.counter => LucideIcons.users,
  };

  String label(AppLocalizations l10n) => switch (this) {
    CashSetupSection.drawer => l10n.cashSetupDrawer,
    CashSetupSection.history => l10n.cashSetupHistory,
    CashSetupSection.endOfDay => l10n.cashSetupEndOfDay,
    CashSetupSection.devices => l10n.cashSetupDevices,
    CashSetupSection.counter => l10n.settingsCounterModes,
  };
}

/// A row's badge: its text, and whether it is End of day's green "Closed".
typedef _Badge = ({String text, bool closed});

/// The badge [section]'s row carries (call 20); null for none.
_Badge? _badgeOf(
  WidgetRef ref,
  AppLocalizations l10n,
  CashSetupSection section,
) {
  switch (section) {
    case CashSetupSection.history:
      final rows = ref.watch(drawerHistoryRowsProvider).length;
      return rows == 0 ? null : (text: '$rows', closed: false);
    case CashSetupSection.endOfDay:
      final day = ref.watch(businessDayProvider);
      final date = switch (day) {
        BusinessDayOpen(:final date) || PreviousDayOpen(:final date) => date,
        BusinessDayClosed() => null,
      };
      if (date == null) return (text: l10n.cashSetupBadgeClosed, closed: true);
      final failing =
          ref.watch(endOfDayProvider(businessDateOf(date))).view?.failing ?? 0;
      return failing == 0
          ? null
          : (text: l10n.cashSetupBadgeOpen(failing), closed: false);
    case CashSetupSection.devices:
      final issues = ref.watch(deviceIssuesProvider);
      return issues == 0
          ? null
          : (text: l10n.cashSetupBadgeIssues(issues), closed: false);
    case CashSetupSection.drawer || CashSetupSection.counter:
      return null;
  }
}

/// A section's row (`.k-dr-item`): 48 tall, radius 12, padding 0 12, a 20
/// icon 8 before the label 16/700; selected, white with ink 800 and a soft
/// shadow. Its badge is pushed right.
class _RailRow extends ConsumerWidget {
  const new({
    required this.section,
    required this.selected,
    required this.onTap,
  });

  final CashSetupSection section;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final ink = selected ? c.ink : c.onNavy;
    final badge = _badgeOf(ref, l10n, section);
    final label = section.label(l10n);

    return Semantics(
      button: true,
      selected: selected,
      label: badge == null ? label : '$label, ${badge.text}',
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: ref.watch(modeBannerShownProvider) ? 40 : 48,
          // 12, inside the row's transparent 1px border.
          padding: const EdgeInsets.symmetric(horizontal: 13),
          decoration: BoxDecoration(
            color: selected ? c.surface : null,
            borderRadius: BorderRadius.circular(tokens.radii.card),
            boxShadow: selected
                ? const [
                    BoxShadow(
                      color: Color(0x38000000),
                      offset: Offset(0, 2),
                      blurRadius: 8,
                    ),
                  ]
                : null,
          ),
          child: Row(
            children: [
              Icon(section.icon, size: tokens.sizes.icon, color: ink),
              SizedBox(width: tokens.space.x2),
              Expanded(
                child: Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: (selected ? tokens.text.sm.heavy : tokens.text.sm.bold)
                      .body
                      .copyWith(color: ink),
                ),
              ),
              if (badge != null) ...[
                SizedBox(width: tokens.space.x2),
                _RailBadge(badge: badge, onSelected: selected),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// A row's badge (`.k-dr-badge`): padding 4 8, a pill, 14/700; on the dark
/// rail `rgba(255,255,255,.12)` on `#CBD5E1`, on the selected row
/// `#EEF1F6` on ink2; "Closed" green on either.
class _RailBadge extends StatelessWidget {
  const new({required this.badge, required this.onSelected});

  final _Badge badge;
  final bool onSelected;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final (fill, ink) = badge.closed
        ? (c.positiveSoft, c.positive)
        : onSelected
        ? (HubColors.plain, c.inkMuted)
        : (_Ink.badge, c.onNavy);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        badge.text,
        maxLines: 1,
        style: tokens.text.xs.bold.body.copyWith(color: ink),
      ),
    );
  }
}

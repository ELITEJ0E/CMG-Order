import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/ledger_card.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/cash_setup/ui/drawer_action_flows.dart';
import 'package:pos_terminal/features/cash_setup/ui/end_of_day_flows.dart';
import 'package:pos_terminal/features/cash_setup/ui/hub_parts.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';

/// Current drawer (f06 = g11, call 3): the counter's drawer session, its
/// figures in a ledger and, beside it, the actions (hidden in training,
/// call 24). With no session yet, zeros and "Drawer closed".
///
/// Opened from End of day's Count drawer ([CountDrawerRequest]), it opens
/// the count dialog once the drawer is read.
class CurrentDrawerSection extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<CurrentDrawerSection> createState() =>
      _CurrentDrawerSectionState();
}

class _CurrentDrawerSectionState extends ConsumerState<CurrentDrawerSection> {
  @override
  void initState() {
    super.initState();
    // Current drawer is the Cash & Setup branch's root, so it stays mounted
    // under the other sections: End of day's request can come while it is
    // already built, as well as before it reads the drawer.
    ref
      ..listenManual(
        currentDrawerProvider,
        (_, _) => _countIfAsked(),
        fireImmediately: true,
      )
      ..listenManual(countDrawerRequestProvider, (_, _) => _countIfAsked());
  }

  /// Opens Count & close after the frame when End of day asked for it and
  /// the drawer is read; the request is then spent, and the dialog opens
  /// only on a drawer that can be counted.
  void _countIfAsked() {
    if (!ref.read(countDrawerRequestProvider)) return;
    WidgetsBinding.instance
      ..addPostFrameCallback((_) {
        if (!mounted) return;
        final drawer = ref.read(currentDrawerProvider);
        if (drawer == null) return;
        if (!ref.read(countDrawerRequestProvider.notifier).take()) return;
        if (!drawer.canUseOpenDrawer) return;
        unawaited(
          startDrawerAction(context, ref, DrawerAction.countAndClose, drawer),
        );
      })
      ..ensureVisualUpdate();
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final locale = Localizations.localeOf(context);
    final drawer = ref.watch(currentDrawerProvider);
    final counter =
        drawer?.counterName ??
        ref.watch(deviceSessionProvider).value?.counterName ??
        '';

    final openedAt = drawer?.openedAt;
    final openedBy = drawer?.openedByName;
    final subtitle = switch (drawer) {
      CounterDrawer(dayClosed: true) => l10n.drawerSubtitleDayClosed(counter),
      _ when openedAt != null && openedBy != null => l10n.drawerSubtitleOpened(
        counter,
        formatClockTime(openedAt, locale),
        openedBy,
      ),
      _ when openedAt != null => l10n.drawerSubtitleOpenedAt(
        counter,
        formatClockTime(openedAt, locale),
      ),
      _ => counter,
    };
    final open = drawer?.isOpen ?? false;
    final figures = drawer?.figures ?? DrawerFigures.none;

    String out(Money amount) =>
        amount.isZero ? formatRinggit(amount) : '−${formatRinggit(amount)}';
    Color? outInk(Money amount) => amount.isZero ? null : c.dangerInk;

    final pickups = switch (drawer?.pickupNote) {
      OnePickup(:final at, :final staffName?) => l10n.drawerCashPickupsOne(
        formatClockTime(at, locale),
        staffName,
      ),
      OnePickup(:final at) => l10n.drawerCashPickupsOneAt(
        formatClockTime(at, locale),
      ),
      SeveralPickups(:final count) => l10n.drawerCashPickupsSeveral(count),
      null => l10n.drawerCashPickups,
    };

    final ledger = LedgerCard(
      rows: [
        LedgerRow(
          label: l10n.drawerOpeningFloat,
          amount: formatRinggit(figures.openingFloat),
        ),
        LedgerRow(
          label: l10n.drawerCashSales,
          amount: formatRinggit(figures.cashSales),
        ),
        LedgerRow(
          label: l10n.drawerCashRefunds,
          amount: out(figures.cashRefunds),
          amountColor: outInk(figures.cashRefunds),
        ),
        LedgerRow(
          label: pickups,
          amount: out(figures.pickups),
          amountColor: outInk(figures.pickups),
        ),
      ],
      total: LedgerTotalRow(
        label: l10n.drawerExpected,
        amount: formatRinggit(figures.expected),
      ),
    );

    final training = drawer?.training ?? false;
    return HubPage(
      head: HubHead(
        title: l10n.cashSetupDrawer,
        pill: open
            ? HubPill(label: l10n.drawerPillOpen, tone: HubPillTone.ok)
            : HubPill(label: l10n.drawerPillClosed),
        subtitle: subtitle,
      ),
      children: [
        // `.k-hub-split`: minmax(0, 540px) | 280px, 20 apart, top-aligned,
        // at most 840 wide.
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: HubWidth.regular),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: ledger),
              if (!training) ...[
                SizedBox(width: tokens.space.x5),
                SizedBox(width: 280, child: _DrawerActions(drawer: drawer)),
              ] else
                const SizedBox(width: 300),
            ],
          ),
        ),
      ],
    );
  }
}

/// The actions card: Add float, Cash pickup and Open drawer (secondary,
/// 48), the divider, then Count & close drawer (primary). Each starts its
/// flow through [startDrawerAction] (T7c's).
class _DrawerActions extends ConsumerWidget {
  const new({required this.drawer});

  final CounterDrawer? drawer;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final drawer = this.drawer;
    VoidCallback? start(DrawerAction action, {required bool allowed}) =>
        drawer == null || !allowed
        ? null
        : () => startDrawerAction(context, ref, action, drawer);
    final canAdd = drawer?.canAddFloat ?? false;
    final canUse = drawer?.canUseOpenDrawer ?? false;

    return HubActionsCard(
      children: [
        PosButton(
          label: l10n.drawerAddFloat,
          icon: LucideIcons.plus,
          expand: true,
          onPressed: start(DrawerAction.addFloat, allowed: canAdd),
        ),
        PosButton(
          label: l10n.drawerCashPickup,
          icon: LucideIcons.minus,
          expand: true,
          onPressed: start(DrawerAction.cashPickup, allowed: canUse),
        ),
        PosButton(
          label: l10n.drawerOpenDrawer,
          icon: LucideIcons.banknote,
          expand: true,
          onPressed: start(DrawerAction.openDrawer, allowed: canUse),
        ),
        const HubActionsDivider(),
        PosButton(
          label: l10n.drawerCountClose,
          variant: PosButtonVariant.primary,
          expand: true,
          onPressed: start(DrawerAction.countAndClose, allowed: canUse),
        ),
      ],
    );
  }
}

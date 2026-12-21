import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_amount_dialog.dart';
import 'package:pos_terminal/features/cash_setup/ui/count_drawer_dialog.dart';
import 'package:pos_terminal/features/cash_setup/ui/open_drawer_dialog.dart';
import 'package:pos_terminal/features/catalog/data/loaded_catalog.dart';
import 'package:pos_terminal/features/staff/ui/approve_and_run.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// Current drawer's four actions (its actions card's buttons).
enum DrawerAction {
  /// Add float (f07's twin): opens the drawer with its float when none is
  /// open (`DrawerOpened`), else `FloatAdded`.
  addFloat,

  /// Cash pickup (f07): `CashPickedUp`.
  cashPickup,

  /// Open drawer with no sale (f08): `DrawerOpenedWithoutSale`.
  openDrawer,

  /// Count & close drawer (g12): `DrawerCounted`.
  countAndClose,
}

/// What a tap on [action] in Current drawer starts, for [drawer] as it
/// stands: the action's dialog (the keypad card, or Open drawer's reasons);
/// once it closes with a draft, the manager's approval (call 5, through
/// [approveAndRun]); then the command through `drawerActionsProvider`, and
/// its toast. Cancel or × on the dialog, or Cancel on the approval, records
/// nothing and reopens nothing.
Future<void> startDrawerAction(
  BuildContext context,
  WidgetRef ref,
  DrawerAction action,
  CounterDrawer drawer,
) async {
  final l10n = context.l10n;
  final catalog = await ref.loadedCatalog();
  if (!context.mounted) return;
  List<ReasonChoice> reasons(api.ReasonKind kind) => [
    for (final reason
        in catalog?.reasons(kind) ?? const <api.CatalogReasonResource>[])
      ReasonChoice(id: reason.id, label: reason.text),
  ];
  final actions = ref.read(drawerActionsProvider.notifier);
  String failed(String code) => l10n.drawerActionFailed(code);

  switch (action) {
    case DrawerAction.addFloat || DrawerAction.cashPickup:
      final pickup = action == DrawerAction.cashPickup;
      final draft = await showPosDialog<CashDraft>(
        context: context,
        dismissible: false,
        builder: (_) => CashAmountDialog(
          move: pickup ? CashMove.pickup : CashMove.addFloat,
          drawer: drawer,
          reasons: reasons(
            pickup ? api.ReasonKind.cashPickup : api.ReasonKind.addFloat,
          ),
        ),
      );
      if (draft == null || !context.mounted) return;
      final amount = formatRinggit(draft.amount);
      final reason = draft.reason.label;
      await approveAndRun(
        context,
        ref,
        pickup ? Permission.cashPickup : Permission.addFloat,
        what: pickup
            ? l10n.drawerWhatPickup(amount, reason)
            : l10n.drawerWhatAddFloat(amount, reason),
        run: (approval) => pickup
            ? actions.pickUp(draft.amount, reason: reason, approval: approval)
            : actions.addFloat(
                draft.amount,
                reason: reason,
                approval: approval,
              ),
        done: (_) =>
            pickup ? l10n.drawerToastPickup : l10n.drawerToastFloatAdded,
        refused: failed,
      );

    case DrawerAction.openDrawer:
      final reason = await showPosDialog<ReasonChoice>(
        context: context,
        dismissible: false,
        builder: (_) =>
            OpenDrawerDialog(reasons: reasons(api.ReasonKind.openDrawer)),
      );
      if (reason == null || !context.mounted) return;
      await approveAndRun(
        context,
        ref,
        Permission.openDrawer,
        what: l10n.drawerWhatOpen(reason.label),
        run: (approval) =>
            actions.openWithoutSale(reason: reason.label, approval: approval),
        done: (_) => l10n.drawerToastOpened,
        refused: failed,
      );

    case DrawerAction.countAndClose:
      final draft = await showPosDialog<CountDraft>(
        context: context,
        dismissible: false,
        builder: (_) => CountDrawerDialog(
          drawer: drawer,
          reasons: reasons(api.ReasonKind.variance),
        ),
      );
      if (draft == null || !context.mounted) return;
      final countedText = formatRinggit(draft.counted);
      final gap = formatRinggit(Money.sen(draft.difference.sen.abs()));
      final reason = draft.reason?.label;
      final counted = await approveAndRun(
        context,
        ref,
        Permission.closeDrawer,
        what: switch (reason) {
          null => l10n.drawerWhatCount(countedText),
          _ when draft.difference.isNegative => l10n.drawerWhatCountShort(
            countedText,
            gap,
            reason.toLowerCase(),
          ),
          _ => l10n.drawerWhatCountOver(countedText, gap, reason.toLowerCase()),
        },
        run: (approval) =>
            actions.count(draft.counted, reason: reason, approval: approval),
        done: (_) => draft.difference.isZero
            ? l10n.drawerToastCounted
            : draft.difference.isNegative
            ? l10n.drawerToastShort(gap)
            : l10n.drawerToastOver(gap),
        refused: failed,
      );
      // End of day's drawers check changed (call 11): read it again, if it
      // was read before.
      final endOfDay = endOfDayProvider(drawer.businessDate);
      if (counted != null && ref.read(endOfDay.exists)) {
        await ref.read(endOfDay.notifier).load();
      }
  }
}

import 'package:collection/collection.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';
import 'package:pos_terminal/features/cash_setup/ui/clock_out_staff_dialog.dart';
import 'package:pos_terminal/features/catalog/data/loaded_catalog.dart';
import 'package:pos_terminal/features/orders/domain/orders_part.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/staff/ui/approve_and_run.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'end_of_day_flows.g.dart';

/// Closes business day [day] (call 12) from End of day as [view] shows it:
/// the manager's approval, asked with the catalogue's close reasons while
/// a pre-close check fails ("Close with manager PIN", g16) and with none
/// once all passed ("Close day"); then `EndOfDay.close`. The Day closed
/// card follows from the closed `business_day` the close syncs in, so a
/// success needs no toast; each [CloseFailure] toasts its line.
///
/// [offline] (the last load had no connection) toasts "Closing the day
/// needs a connection." and asks nothing.
Future<void> closeBusinessDay(
  BuildContext context,
  WidgetRef ref, {
  required DateTime day,
  required EndOfDayView view,
  required bool offline,
}) async {
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  if (offline) {
    toasts.show(l10n.endOfDayToastOffline, tone: ToastTone.failure);
    return;
  }
  final openChecks = !view.readyToClose;
  final catalog = openChecks ? await ref.loadedCatalog() : null;
  if (!context.mounted) return;
  final reasons = openChecks
      ? [
          for (final reason
              in catalog?.reasons(api.ReasonKind.closeBusinessDay) ??
                  const <api.CatalogReasonResource>[])
            ReasonChoice(id: reason.id, label: reason.text),
        ]
      : const <ReasonChoice>[];
  final shortDay = formatShortDay(day, Localizations.localeOf(context));
  final endOfDay = ref.read(endOfDayProvider(view.businessDate).notifier);
  try {
    await approveAndRun<ZReport>(
      context,
      ref,
      Permission.closeBusinessDay,
      what: openChecks
          ? l10n.endOfDayWhatOpenChecks(shortDay)
          : l10n.endOfDayWhat(shortDay),
      reasons: reasons,
      approveLabel: l10n.approveEndOfDay,
      run: (approval) => endOfDay.close(
        approval: approval,
        reason: reasons
            .firstWhereOrNull((reason) => reason.id == approval.reasonId)
            ?.label,
      ),
      done: (_) => null,
      refused: l10n.drawerActionFailed,
    );
  } on CloseFailure catch (failure) {
    toasts.show(switch (failure) {
      CloseBlocked() => l10n.endOfDayToastBlocked,
      CloseOffline() => l10n.endOfDayToastOffline,
      CloseNotOpen() => l10n.endOfDayToastNotOpen,
      CloseNotAllowed() => l10n.endOfDayToastNotAllowed,
      // Hidden in training: the server hasn't had the end yet.
      CloseInTraining() => l10n.trainingJustEnded,
      CloseAlreadyClosed() => l10n.endOfDayToastAlreadyClosed,
      CloseFailed() => l10n.endOfDayToastFailed,
    }, tone: ToastTone.failure);
  }
}

/// What a failing End of day row's button does (call 11): View orders goes
/// to the Orders tab, on the Queue for the kitchen's row and Order history
/// for the unpaid orders'; Count drawer to Current drawer, its count dialog
/// opened there when [row] names this counter ([CountDrawerRequest]); Clock
/// out opens Clock out staff over End of day ([openClockOutStaff]) and
/// reads the day again once it closes.
Future<void> startEndOfDayAction(
  BuildContext context,
  WidgetRef ref,
  EndOfDayRow row,
  String businessDate,
) async {
  switch (row.action) {
    case EndOfDayAction.viewOrders:
      ref
          .read(shownOrdersPartProvider.notifier)
          .show(
            row.known == EndOfDayCheckCode.kitchenCleared
                ? OrdersPart.queue
                : OrdersPart.history,
          );
      context.go(ShellTab.orders.path);
    case EndOfDayAction.countDrawer:
      final counterId = ref.read(deviceSessionProvider).value?.counterId;
      if (row.counterIds.contains(counterId)) {
        ref.read(countDrawerRequestProvider.notifier).ask();
      }
      context.go(CashSetupSection.drawer.path);
    case EndOfDayAction.clockOut:
      await openClockOutStaff(context);
      if (!context.mounted) return;
      await ref.read(endOfDayProvider(businessDate).notifier).load();
    case null:
      return;
  }
}

/// Clock out staff (g09), over End of day: the dialog of the open clock
/// entries; it returns once the dialog closes, and End of day then reads
/// the day again.
Future<void> openClockOutStaff(BuildContext context) =>
    showClockOutStaff(context);

/// End of day's Count drawer asked Current drawer to open its count dialog
/// once it shows this counter's drawer (call 11). Current drawer [take]s
/// the request when it opens.
@Riverpod(keepAlive: true)
class CountDrawerRequest extends _$CountDrawerRequest {
  @override
  bool build() => false;

  void ask() => state = true;

  /// Whether a count was asked for; the request is then spent.
  bool take() {
    final asked = state;
    if (asked) state = false;
    return asked;
  }
}

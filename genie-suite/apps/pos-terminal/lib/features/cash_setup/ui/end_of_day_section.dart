import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';
import 'package:pos_terminal/features/cash_setup/ui/day_closed_card.dart';
import 'package:pos_terminal/features/cash_setup/ui/end_of_day_flows.dart';
import 'package:pos_terminal/features/cash_setup/ui/hub_parts.dart';
import 'package:pos_terminal/features/cash_setup/ui/summary_report_dialog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';

/// End of day (g01, g07, g08; calls 11–13): the server's checks of the day
/// being closed beside its Day summary, and the close. With the day closed,
/// the Day closed card (g02, g10) in its place.
///
/// The day is the open one, or an earlier day still open (g08). Opening the
/// section reads it again (sync first, then the server); so does a change
/// of day.
class EndOfDaySection extends ConsumerWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final day = switch (ref.watch(businessDayProvider)) {
      BusinessDayOpen(:final date) || PreviousDayOpen(:final date) => date,
      BusinessDayClosed() => null,
    };
    if (day == null) return const DayClosedSection();
    return _OpenDay(key: ValueKey(day), day: day);
  }
}

/// End of day of the open [day]: read when it first shows, and again when it
/// comes back on screen (another tab or section was over it, where its orders
/// may have been cleared), the checks staying until the new ones land.
class _OpenDay extends ConsumerStatefulWidget {
  const new({required this.day, super.key});

  final DateTime day;

  @override
  ConsumerState<_OpenDay> createState() => _OpenDayState();
}

class _OpenDayState extends ConsumerState<_OpenDay> {
  String get _date => businessDateOf(widget.day);

  bool _shown = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final shown = TickerMode.valuesOf(context).enabled;
    if (shown && !_shown) {
      // Not while building: the load changes End of day's state at once.
      unawaited(
        Future.microtask(() async {
          if (mounted) await ref.read(endOfDayProvider(_date).notifier).load();
        }),
      );
    }
    _shown = shown;
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final state = ref.watch(endOfDayProvider(_date));
    final view = state.view;
    final date = formatShortDate(widget.day, Localizations.localeOf(context));

    final Widget body;
    if (view == null) {
      final message = switch (state.problem) {
        _ when state.loading => l10n.endOfDayChecking,
        EndOfDayProblem.offline => l10n.endOfDayNeedsConnection,
        EndOfDayProblem.failed => l10n.endOfDayCheckFailed,
        null => l10n.endOfDayChecking,
      };
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            message,
            style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
          ),
          if (state.problem != null && !state.loading) ...[
            SizedBox(height: tokens.space.x3),
            PosButton(
              label: l10n.endOfDayRetry,
              size: PosButtonSize.sm,
              onPressed: () =>
                  ref.read(endOfDayProvider(_date).notifier).load(),
            ),
          ],
        ],
      );
    } else {
      // `.k-eod-split`: minmax(0, 560px) | 304px, 20 apart, top-aligned,
      // at most 884 wide.
      body = ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: HubWidth.endOfDay),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(child: _Checks(view: view)),
            SizedBox(width: tokens.space.x5),
            SizedBox(
              width: 304,
              child: _DaySummaryCard(
                day: widget.day,
                view: view,
                offline: state.offline,
              ),
            ),
          ],
        ),
      );
    }

    return HubPage(
      head: HubHead(
        title: l10n.cashSetupEndOfDay,
        pill: switch (view) {
          null => null,
          _ when view.readyToClose => HubPill(
            label: l10n.endOfDayPillReady,
            tone: HubPillTone.ok,
          ),
          _ => HubPill(
            label: l10n.endOfDayPillAttention(view.failing),
            tone: HubPillTone.warn,
          ),
        },
        subtitle: l10n.endOfDaySubtitle(date),
        maxWidth: HubWidth.endOfDay,
      ),
      children: [body],
    );
  }
}

/// The two groups of checks: "Pre-close checks" (the blocking ones) and
/// "Ready & automatic", 16 apart.
class _Checks extends ConsumerWidget {
  const new({required this.view});

  final EndOfDayView view;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final training = ref.watch(trainingModeProvider);
    Widget group(String label, List<EndOfDayRow> rows) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _GroupLabel(label),
        _CheckCard(
          rows: [
            for (final row in rows)
              _CheckRow(
                row: row,
                businessDate: view.businessDate,
                training: training,
              ),
          ],
        ),
      ],
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (view.preClose.isNotEmpty)
          group(l10n.endOfDayPreClose, view.preClose),
        if (view.preClose.isNotEmpty && view.automatic.isNotEmpty)
          SizedBox(height: PosTokens.of(context).space.x4),
        if (view.automatic.isNotEmpty)
          group(l10n.endOfDayAutomatic, view.automatic),
      ],
    );
  }
}

/// A group's label (`.k-eod-grp-lbl`): 14/700 muted, 8 above its card.
class _GroupLabel extends StatelessWidget {
  const new(this.label);

  final String label;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Padding(
      padding: EdgeInsets.only(bottom: tokens.space.x2),
      child: Text(
        label,
        style: tokens.text.xs.bold.body.copyWith(
          color: tokens.colors.inkSubtle,
        ),
      ),
    );
  }
}

/// A card of check rows: the ledger card's edge and radius, each row but
/// the last with a 1px line under it.
class _CheckCard extends StatelessWidget {
  const new({required this.rows});

  final List<_CheckRow> rows;

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: c.line),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, row) in rows.indexed)
            Container(
              constraints: const BoxConstraints(minHeight: 56),
              decoration: BoxDecoration(
                color: row.row.state == EndOfDayRowState.failing
                    ? _failingFill
                    : null,
                border: i < rows.length - 1
                    ? Border(bottom: BorderSide(color: c.lineSoft))
                    : null,
              ),
              child: row,
            ),
        ],
      ),
    );
  }

  /// A failing row's warm white (`#FFFDF7`).
  static const _failingFill = Color(0xFFFFFDF7);
}

/// One check (`.k-eod-row`): padding 8 16, the 32 round icon, the title
/// over its line, and at the right the action, "Done" or "Auto".
class _CheckRow extends ConsumerWidget {
  const new({
    required this.row,
    required this.businessDate,
    required this.training,
  });

  final EndOfDayRow row;
  final String businessDate;
  final bool training;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final state = row.state;
    final (iconFill, iconInk, icon) = switch (state) {
      EndOfDayRowState.failing => (
        HubColors.warn,
        c.attentionInk,
        LucideIcons.triangleAlert,
      ),
      EndOfDayRowState.done => (c.positiveSoft, c.positive, LucideIcons.check),
      EndOfDayRowState.automatic => switch (row.known) {
        EndOfDayCheckCode.cardSettlement ||
        null => (HubColors.plain, c.inkSubtle, LucideIcons.clock),
        _ => (c.positiveSoft, c.positive, LucideIcons.check),
      },
    };
    final line = _line(l10n, row);
    final action = row.action;

    final trailing = switch (state) {
      EndOfDayRowState.failing
          when action != null &&
              // In training, counting is the drawer's and the orders are
              // real ones (T16b): neither is offered.
              !(training &&
                  (action == EndOfDayAction.countDrawer ||
                      action == EndOfDayAction.viewOrders)) =>
        PosButton(
          label: switch (action) {
            EndOfDayAction.viewOrders => l10n.endOfDayViewOrders,
            EndOfDayAction.countDrawer => l10n.endOfDayCountDrawer,
            EndOfDayAction.clockOut => l10n.endOfDayClockOut,
          },
          size: PosButtonSize.sm,
          // `.k-eod-row .k-btn`: 12 a side (R's 112 for "View orders").
          padding: 12,
          onPressed: () => startEndOfDayAction(context, ref, row, businessDate),
        ),
      EndOfDayRowState.failing => null,
      EndOfDayRowState.automatic
          when row.known == EndOfDayCheckCode.cardSettlement =>
        Text(
          l10n.endOfDayAuto,
          style: tokens.text.xs.bold.body.copyWith(color: c.inkSubtle),
        ),
      _ => Text(
        l10n.endOfDayDone,
        style: tokens.text.xs.bold.body.copyWith(color: c.positive),
      ),
    };

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      child: Row(
        children: [
          Container(
            width: 32,
            height: 32,
            decoration: BoxDecoration(color: iconFill, shape: BoxShape.circle),
            child: Icon(icon, size: 16, color: iconInk),
          ),
          SizedBox(width: tokens.space.x3),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  _title(l10n, row),
                  style: tokens.text.sm.bold.body.copyWith(color: c.ink),
                ),
                if (line != null) ...[
                  SizedBox(height: tokens.space.x1),
                  Text(
                    line,
                    style: state == EndOfDayRowState.failing
                        ? tokens.text.xs.bold.body.copyWith(
                            color: c.attentionInk,
                          )
                        : tokens.text.xs.body.copyWith(color: c.inkSubtle),
                  ),
                ],
              ],
            ),
          ),
          if (trailing != null) ...[SizedBox(width: tokens.space.x3), trailing],
        ],
      ),
    );
  }

  static String _title(AppLocalizations l10n, EndOfDayRow row) =>
      switch (row.known) {
        EndOfDayCheckCode.kitchenCleared => l10n.endOfDayKitchen,
        EndOfDayCheckCode.ordersCleared => l10n.endOfDayOrders,
        EndOfDayCheckCode.drawersCounted => l10n.endOfDayDrawers,
        EndOfDayCheckCode.staffClockedOut => l10n.endOfDayStaff,
        EndOfDayCheckCode.cashPickups => l10n.endOfDayPickups,
        EndOfDayCheckCode.cardSettlement => l10n.endOfDayCard,
        null => row.code,
      };

  /// The line under the title: a failing row's (call 11's table), the cash
  /// pickups' figures, an unknown check's note; none for a row that passed
  /// or card settlement.
  static String? _line(AppLocalizations l10n, EndOfDayRow row) {
    if (row.known == null) return row.note;
    if (row.state == EndOfDayRowState.done) return null;
    return switch (row.known!) {
      EndOfDayCheckCode.kitchenCleared => l10n.endOfDayKitchenOpen(row.count),
      EndOfDayCheckCode.ordersCleared => l10n.endOfDayOrdersOpen(row.count),
      EndOfDayCheckCode.drawersCounted => l10n.endOfDayDrawersOpen(
        row.names.join(', '),
      ),
      EndOfDayCheckCode.staffClockedOut => l10n.endOfDayStaffOpen(
        row.count,
        row.names.join(', '),
      ),
      EndOfDayCheckCode.cashPickups =>
        row.count == 0
            ? l10n.endOfDayPickupsNone
            : l10n.endOfDayPickupsLine(
                row.count,
                formatRinggit(row.total ?? Money.zero),
              ),
      EndOfDayCheckCode.cardSettlement => null,
    };
  }
}

/// The Day summary card (`.k-hub-actions.k45-sum`): its title (with
/// "Offline" when the last load had no connection), the four figures, the
/// divider, the close button (hidden in training, call 24) and Print
/// summary, which opens the summary report (call 15).
class _DaySummaryCard extends ConsumerWidget {
  const new({required this.day, required this.view, required this.offline});

  final DateTime day;
  final EndOfDayView view;
  final bool offline;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final summary = view.summary;
    final training = ref.watch(trainingModeProvider);
    void close() =>
        closeBusinessDay(context, ref, day: day, view: view, offline: offline);

    return HubActionsCard(
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          children: [
            Expanded(
              child: Text(
                l10n.endOfDaySummary,
                style: tokens.text.md.bold.body.copyWith(color: c.ink),
              ),
            ),
            if (offline)
              Text(
                l10n.endOfDayOffline,
                style: tokens.text.xs.bold.body.copyWith(color: c.dangerInk),
              ),
          ],
        ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final (i, (label, value)) in [
              (l10n.endOfDayGross, formatRinggit(summary.sales.gross)),
              (l10n.endOfDayCashExpected, formatRinggit(summary.cash.expected)),
              (l10n.endOfDayNonCash, formatRinggit(summary.nonCashCollected)),
              (l10n.endOfDayOrdersCompleted, '${summary.orders.completed}'),
            ].indexed) ...[
              if (i > 0) SizedBox(height: tokens.space.x1),
              HubSumRow(label: label, value: value),
            ],
          ],
        ),
        const HubActionsDivider(),
        if (!training)
          if (view.readyToClose)
            // Laid out at its face's 56: the keycap's lip hangs into the gap
            // under it, as CSS's shadow does.
            SizedBox(
              height: tokens.sizes.buttonLg,
              child: OverflowBox(
                maxHeight: tokens.sizes.buttonLg + PosButton.keycapTravel,
                alignment: Alignment.topCenter,
                child: PosButton(
                  label: l10n.endOfDayCloseDay,
                  variant: PosButtonVariant.primary,
                  size: PosButtonSize.lg,
                  keycap: true,
                  expand: true,
                  onPressed: close,
                ),
              ),
            )
          else
            PosButton(
              label: l10n.endOfDayCloseWithPin,
              size: PosButtonSize.lg,
              expand: true,
              onPressed: close,
            ),
        PosButton(
          label: l10n.endOfDayPrintSummary,
          icon: LucideIcons.printer,
          variant: PosButtonVariant.tonal,
          size: PosButtonSize.sm,
          expand: true,
          onPressed: () => showSummaryReport(context),
        ),
      ],
    );
  }
}

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/time/outlet_clock.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';
import 'package:pos_terminal/features/cash_setup/ui/hub_parts.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';

/// End of day once the day is closed (call 13): the Day closed card centred
/// in the page card, with the last Z-report's figures ([LastZReport]).
class DayClosedSection extends ConsumerWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final closed = switch (ref.watch(businessDayProvider)) {
      BusinessDayClosed(:final closed) => closed,
      _ => null,
    };
    return HubCentredPage(
      child: DayClosedCard(
        closed: closed,
        report: ref.watch(lastZReportProvider).value,
      ),
    );
  }
}

/// The Day closed card (g02, g10; call 14): the check, "Business day
/// closed", who settled the day [closed] and when, the Z-report's figures
/// ([report]; "The Z-report shows when back online." without one), Print
/// Z-report, Back to Cash & Setup, and Lock POS for night.
class DayClosedCard extends ConsumerWidget {
  const new({required this.closed, required this.report, super.key});

  final DateTime? closed;
  final ZReport? report;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final locale = Localizations.localeOf(context);
    final report = this.report;
    final toasts = ref.read(toastsProvider.notifier);
    final online = ref.watch(connectionMonitorProvider) is! ConnectionOffline;

    String? line;
    if (report != null) {
      final date = formatShortDate(DateTime.parse(report.businessDate), locale);
      final time = formatClockTime(_outletTime(ref, report.issuedAt), locale);
      final name = switch (report.settledBy) {
        final id? => _shortName(ref, id),
        null => null,
      };
      line = name == null
          ? l10n.dayClosedSettledAt(date, time)
          : l10n.dayClosedSettled(date, name, time);
    } else if (closed case final closed?) {
      line = formatShortDate(closed, locale);
    }

    final Widget figures;
    if (report == null) {
      figures = Text(
        l10n.dayClosedNoReport,
        style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
      );
    } else {
      final summary = report.summary;
      final variance = summary.cash.variance;
      final gap = formatRinggit(Money.sen(variance.sen.abs()));
      figures = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, row) in [
            HubSumRow(label: l10n.dayClosedZReport, value: report.number),
            HubSumRow(
              label: l10n.dayClosedGross(summary.orders.completed),
              value: formatRinggit(summary.sales.gross),
            ),
            HubSumRow(
              label: l10n.dayClosedVariance,
              value: variance.isZero
                  ? l10n.dayClosedExact(gap)
                  : variance.isNegative
                  ? l10n.dayClosedShort(gap)
                  : l10n.dayClosedOver(gap),
              valueColor: variance.isZero ? c.positive : c.attentionInk,
            ),
            HubSumRow(
              label: l10n.dayClosedBatch,
              value: online
                  ? l10n.dayClosedBatchSettled(
                      formatRinggit(summary.nonCashCollected),
                    )
                  : l10n.dayClosedBatchOffline,
              valueColor: online ? c.positive : c.inkSubtle,
            ),
          ].indexed) ...[if (i > 0) SizedBox(height: tokens.space.x2), row],
        ],
      );
    }

    return Container(
      constraints: const BoxConstraints(maxWidth: 540),
      padding: const EdgeInsets.symmetric(horizontal: 32, vertical: 24),
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: c.line),
        boxShadow: const [
          BoxShadow(
            color: Color(0x290F172A),
            offset: Offset(0, 16),
            blurRadius: 36,
            spreadRadius: -18,
          ),
        ],
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Center(
            child: Container(
              width: 64,
              height: 64,
              decoration: BoxDecoration(
                color: c.positiveSoft,
                shape: BoxShape.circle,
              ),
              child: Icon(LucideIcons.check, size: 32, color: c.positive),
            ),
          ),
          SizedBox(height: tokens.space.x4),
          Text(
            l10n.dayClosedTitle,
            textAlign: TextAlign.center,
            style: tokens.text.lg.heavy.lineHeight(1.2).copyWith(color: c.ink),
          ),
          if (line != null)
            Text(
              line,
              textAlign: TextAlign.center,
              style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
            ),
          SizedBox(height: tokens.space.x4),
          // `.k-eod-zcard`.
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: HubColors.actions,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: c.line),
            ),
            child: figures,
          ),
          SizedBox(height: tokens.space.x4),
          Row(
            children: [
              Expanded(
                child: PosButton(
                  label: l10n.dayClosedPrint,
                  icon: LucideIcons.printer,
                  expand: true,
                  onPressed: report == null
                      ? null
                      : () => toasts.show(
                          l10n.dayClosedToastPrint(report.number),
                        ),
                ),
              ),
              SizedBox(width: tokens.space.x2),
              Expanded(
                child: PosButton(
                  label: l10n.dayClosedBack,
                  variant: PosButtonVariant.tonal,
                  expand: true,
                  onPressed: () => context.go(CashSetupSection.drawer.path),
                ),
              ),
            ],
          ),
          SizedBox(height: tokens.space.x4),
          PosButton(
            label: l10n.dayClosedLock,
            icon: LucideIcons.lock,
            variant: PosButtonVariant.primary,
            size: PosButtonSize.lg,
            keycap: true,
            expand: true,
            onPressed: () {
              ref.read(signedInStaffProvider.notifier).lock();
              toasts.show(l10n.dayClosedToastLocked, tone: ToastTone.success);
            },
          ),
          // 16 under the face: the keycap's lip takes 4 of it.
          SizedBox(height: tokens.space.x4 - PosButton.keycapTravel),
          Text(
            l10n.dayClosedReopen,
            textAlign: TextAlign.center,
            style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
          ),
        ],
      ),
    );
  }

  /// [time] on the outlet's clock; the tablet's when the zone is unknown.
  static DateTime _outletTime(WidgetRef ref, DateTime time) =>
      outletClock(time, ref.read(deviceSessionProvider).value?.outletTimezone);

  static String? _shortName(WidgetRef ref, String staffId) {
    final staff = ref.watch(staffListProvider).value;
    if (staff == null) return null;
    for (final member in staff) {
      if (member.id == staffId) return member.shortName;
    }
    return null;
  }
}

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
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/pos_menu.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/cash_setup/data/end_of_day_repository.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';

/// Opens the summary report (g03, call 15) over the screen of [context]:
/// End of day's Print summary, and the lock's footer (T7e calls this).
Future<void> showSummaryReport(BuildContext context) => showPosDialog<void>(
  context: context,
  builder: (_) => const SummaryReportDialog(),
);

/// The summary report (g03, call 15): a counter ("All counters" or this
/// one) and a business day (the open or last closed day and the six before
/// it), the server's summary of them, Done and Print. Read online only:
/// offline or failed, "The summary needs a connection." and Print off.
class SummaryReportDialog extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<SummaryReportDialog> createState() =>
      _SummaryReportDialogState();
}

class _SummaryReportDialogState extends ConsumerState<SummaryReportDialog> {
  /// This counter's ID, or null for all counters.
  String? _counterId;
  late DateTime _day = _days.first;
  late Future<DaySummary> _summary = _load();

  /// The open or last closed day, then the six before it, newest first.
  List<DateTime> get _days {
    final latest = switch (ref.read(businessDayProvider)) {
      BusinessDayOpen(:final date) || PreviousDayOpen(:final date) => date,
      BusinessDayClosed(:final closed, :final next) => closed ?? next,
    };
    return [
      for (var i = 0; i < 7; i++)
        DateTime(latest.year, latest.month, latest.day - i),
    ];
  }

  Future<DaySummary> _load() => ref
      .read(endOfDayRepositoryProvider)
      .summary(date: businessDateOf(_day), counterId: _counterId);

  void _pick({String? counterId, DateTime? day, bool allCounters = false}) =>
      setState(() {
        if (allCounters) _counterId = null;
        if (counterId != null) _counterId = counterId;
        if (day != null) _day = day;
        _summary = _load();
      });

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final locale = Localizations.localeOf(context);
    final device = ref.watch(deviceSessionProvider).value;
    final counterName = _counterId == null || device == null
        ? l10n.summaryReportAllCounters
        : device.counterName;
    final dayName = formatShortDate(_day, locale);

    return FutureBuilder<DaySummary>(
      future: _summary,
      builder: (context, snapshot) {
        final summary = snapshot.data;
        // `summary` throws an ApiFailure: offline, or a failed read.
        final failed = snapshot.hasError;
        return PosDialog(
          title: l10n.summaryReportTitle,
          body: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Expanded(
                    child: _SelectField(
                      label: l10n.summaryReportCounter,
                      value: counterName,
                      options: [
                        _Option(
                          l10n.summaryReportAllCounters,
                          selected: _counterId == null,
                          onPick: () => _pick(allCounters: true),
                        ),
                        if (device != null)
                          _Option(
                            device.counterName,
                            selected: _counterId == device.counterId,
                            onPick: () => _pick(counterId: device.counterId),
                          ),
                      ],
                    ),
                  ),
                  SizedBox(width: tokens.space.x4),
                  Expanded(
                    child: _SelectField(
                      label: l10n.summaryReportDay,
                      value: dayName,
                      options: [
                        for (final day in _days)
                          _Option(
                            formatShortDate(day, locale),
                            selected: day == _day,
                            onPick: () => _pick(day: day),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
              SizedBox(height: tokens.space.x4),
              if (summary != null)
                _Figures(summary: summary)
              else if (failed)
                _Message(l10n.summaryReportOffline)
              else
                const SizedBox(height: 6 * 44 + 2),
            ],
          ),
          actions: [
            PosButton(
              label: l10n.summaryReportDone,
              variant: PosButtonVariant.tonal,
              onPressed: () => Navigator.of(context).pop(),
            ),
            PosButton(
              label: l10n.summaryReportPrint,
              icon: LucideIcons.printer,
              variant: PosButtonVariant.primary,
              onPressed: summary == null
                  ? null
                  : () => ref
                        .read(toastsProvider.notifier)
                        .show(
                          l10n.summaryReportToastPrint(counterName, dayName),
                        ),
            ),
          ],
        );
      },
    );
  }
}

/// The six figures of call 15 in a ledger card of 44 rows.
class _Figures extends StatelessWidget {
  const new({required this.summary});

  final DaySummary summary;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final cash = Money.sum([
      for (final each in summary.tenders)
        if (each.tender.isCash) each.collected,
    ]);
    LedgerRow row(String label, String amount) =>
        LedgerRow(label: label, amount: amount, vertical: 8);
    return LedgerCard(
      rowMinHeight: 44,
      rows: [
        row(l10n.summaryReportNet, formatRinggit(summary.sales.net)),
        row(l10n.summaryReportBills, '${summary.orders.completed}'),
        row(l10n.summaryReportCash, formatRinggit(cash)),
        row(l10n.summaryReportCards, formatRinggit(summary.nonCashCollected)),
        row(l10n.summaryReportDiscounts, formatRinggit(summary.sales.discount)),
        row(
          l10n.summaryReportVoids,
          l10n.summaryReportVoidsValue(
            summary.orders.voided + summary.orders.refunded,
            formatRinggit(summary.refunds.total),
          ),
        ),
      ],
    );
  }
}

/// What shows in the figures' place when the summary can't be read.
class _Message extends StatelessWidget {
  const new(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      height: 6 * 44 + 2,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: tokens.colors.line),
      ),
      child: Text(
        text,
        style: tokens.text.sm.body.copyWith(color: tokens.colors.inkSubtle),
      ),
    );
  }
}

/// A choice in a [_SelectField]'s list.
class _Option {
  const new(this.label, {required this.selected, required this.onPick});

  final String label;
  final bool selected;
  final VoidCallback onPick;
}

/// A labelled select: the label 14/700 ink2, 8 above a 48 box (radius 12,
/// 1.5px `#C5CDDF`, the value 18/700, a chevron at the right) that opens
/// its [options] under it.
class _SelectField extends StatelessWidget {
  const new({required this.label, required this.value, required this.options});

  final String label;
  final String value;
  final List<_Option> options;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          label,
          style: tokens.text.xs.bold.body.copyWith(color: c.inkMuted),
        ),
        SizedBox(height: tokens.space.x2),
        Semantics(
          button: true,
          label: label,
          value: value,
          child: Builder(
            builder: (field) => GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTap: () => showAnchoredMenu<void>(
                field,
                builder: (menu) => PosMenuCard(
                  title: label,
                  rows: [
                    for (final option in options)
                      PosMenuRow(
                        label: option.label,
                        selected: option.selected,
                        dense: true,
                        onTap: () {
                          Navigator.of(menu).pop();
                          if (!option.selected) option.onPick();
                        },
                      ),
                  ],
                ),
              ),
              child: Container(
                height: 48,
                // R's chevron sits 10 in from the right edge.
                padding: const EdgeInsets.only(left: 12, right: 10),
                decoration: BoxDecoration(
                  color: c.surface,
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: c.lineStrong, width: 1.5),
                ),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        value,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: tokens.text.md.bold.copyWith(color: c.ink),
                      ),
                    ),
                    SizedBox(width: tokens.space.x2),
                    Icon(LucideIcons.chevronDown, size: 16, color: c.inkMuted),
                  ],
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}

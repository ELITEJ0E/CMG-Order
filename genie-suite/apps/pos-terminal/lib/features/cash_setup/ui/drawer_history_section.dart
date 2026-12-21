import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/ledger_card.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer_history.dart';
import 'package:pos_terminal/features/cash_setup/ui/hub_parts.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';

/// Drawer history (g13): the movements of the counter's sessions of the
/// day, newest first, in a ledger card at most 600 wide.
class DrawerHistorySection extends ConsumerWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final locale = Localizations.localeOf(context);
    final drawer = ref.watch(currentDrawerProvider);
    final rows = ref.watch(drawerHistoryRowsProvider);
    final counter =
        drawer?.counterName ??
        ref.watch(deviceSessionProvider).value?.counterName ??
        '';
    final date = DateTime.tryParse(drawer?.businessDate ?? '');

    return HubPage(
      head: HubHead(
        title: l10n.cashSetupHistory,
        subtitle: date == null
            ? counter
            : l10n.drawerHistorySubtitle(counter, formatShortDay(date, locale)),
        maxWidth: HubWidth.narrow,
      ),
      children: [
        // `.k-hub-measure`: at most 600 wide.
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: HubWidth.narrow),
          child: LedgerCard(
            rows: [
              if (rows.isEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 16,
                    vertical: 12,
                  ),
                  child: Align(
                    alignment: Alignment.centerLeft,
                    child: Text(
                      l10n.drawerHistoryEmpty,
                      style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
                    ),
                  ),
                ),
              for (final row in rows) _HistoryRow(row: row),
            ],
          ),
        ),
      ],
    );
  }
}

/// One movement: its title 18/700 ink over "{time}, {name}" and the reason
/// 14 muted; the amount at the right, "+RM 200.00" green, "−RM 800.00"
/// crimson, or "No change" 16/700 muted.
class _HistoryRow extends StatelessWidget {
  const new({required this.row});

  final DrawerHistoryRow row;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final time = formatClockTime(row.at, Localizations.localeOf(context));

    final title = switch (row.kind) {
      MovementKind.openingFloat => l10n.drawerOpeningFloat,
      MovementKind.floatAdded => l10n.drawerHistoryFloatAdded,
      MovementKind.cashPickup => l10n.drawerCashPickup,
      MovementKind.noSale => l10n.drawerHistoryOpened,
      MovementKind.count => l10n.drawerHistoryClosed,
    };
    final name = row.staffName;
    final reason = row.reason;
    final line = [
      if (name == null) time else l10n.drawerHistoryLine(time, name),
      if (reason != null) l10n.drawerHistoryReason(reason),
      if (row.countedExact) l10n.drawerHistoryCountedExact,
    ].join(' ');

    final change = row.change;
    final Widget amount;
    if (change == null) {
      amount = Text(
        l10n.drawerHistoryNoChange,
        style: tokens.text.sm.bold.body.copyWith(color: c.inkSubtle),
      );
    } else {
      final negative = change.sen < 0;
      final text = negative
          ? '−${formatRinggit(-change)}'
          : '+${formatRinggit(change)}';
      amount = Text(
        text,
        maxLines: 1,
        softWrap: false,
        style: tokens.text.md.heavy.body.tabular.copyWith(
          color: negative ? c.dangerInk : c.positive,
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                // 18/700: the screenshot's (the map's 16 is an earlier
                // layer's).
                Text(
                  title,
                  style: tokens.text.md.bold.body.copyWith(color: c.ink),
                ),
                Text(
                  line,
                  style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
                ),
              ],
            ),
          ),
          SizedBox(width: tokens.space.x4),
          amount,
        ],
      ),
    );
  }
}

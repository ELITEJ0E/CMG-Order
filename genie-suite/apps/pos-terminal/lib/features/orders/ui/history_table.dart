import 'dart:async';
import 'dart:math' as math;

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/time/outlet_clock.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/ui/history_filter_bar.dart';
import 'package:pos_terminal/features/orders/ui/history_words.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/staff/ui/clock_dialog.dart';

/// What a row's Reprint and Details (or a tap on the row) do.
typedef HistoryRowAction = void Function(HistoryRow row);

/// Order history's table (`.o08-tw`, slice T8 calls 3, 4 and 16): white, a
/// 1px `#E2E7F2` edge, radius 14, filling the panel's rest. The header
/// stays while the rows scroll; the next page loads as the list nears its
/// end; with more rows below, the last fades. The first load, an empty
/// history and a failed read show in the table's place.
class HistoryTable extends ConsumerStatefulWidget {
  const new({required this.onReprint, required this.onDetails, super.key});

  final HistoryRowAction onReprint;
  final HistoryRowAction onDetails;

  /// A row's height with its line: 40 buttons, 8 above and below, 1px.
  static const rowHeight = 57.0;

  /// The next page loads when the list scrolls within this many rows of
  /// its end (call 3).
  static const loadAhead = 5;

  static const edge = Color(0xFFE2E7F2);

  @override
  ConsumerState<HistoryTable> createState() => _HistoryTableState();
}

class _HistoryTableState extends ConsumerState<HistoryTable> {
  bool _moreBelow = false;

  bool _onMetrics(ScrollMetrics metrics) {
    if (metrics.axis != Axis.vertical) return false;
    final moreBelow = metrics.extentAfter > 0.5;
    if (moreBelow != _moreBelow) setState(() => _moreBelow = moreBelow);
    final view = ref.read(orderHistoryProvider);
    if (view.more &&
        !view.loadingMore &&
        view.failure == null &&
        metrics.extentAfter < HistoryTable.loadAhead * HistoryTable.rowHeight) {
      unawaited(ref.read(orderHistoryProvider.notifier).loadMore());
    }
    return false;
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final view = ref.watch(orderHistoryProvider);
    final radius = BorderRadius.circular(14);

    final Widget content;
    // A read again keeps the rows until it lands.
    if (view.loading && view.rows.isEmpty) {
      content = const _StateBox(child: HistorySpinner());
    } else if (view.rows.isEmpty && view.failure != null) {
      content = _StateBox(child: _FailedState(failure: view.failure!));
    } else if (view.rows.isEmpty) {
      content = _StateBox(
        child: _EmptyState(filters: view.filters, practice: view.practice),
      );
    } else {
      content = LayoutBuilder(
        builder: (context, box) {
          final widths = _HistoryColumns.of(
            context,
            ref,
            box.maxWidth,
            view.rows,
          );
          final footer = view.loadingMore || view.failure != null;
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _HeaderRow(widths: widths, sort: view.filters.sort),
              Expanded(
                child: Stack(
                  children: [
                    NotificationListener<ScrollMetricsNotification>(
                      onNotification: (n) => _onMetrics(n.metrics),
                      child: NotificationListener<ScrollUpdateNotification>(
                        onNotification: (n) => _onMetrics(n.metrics),
                        child: ListView.builder(
                          itemCount: view.rows.length + (footer ? 1 : 0),
                          itemBuilder: (context, i) => i == view.rows.length
                              ? _FooterRow(failed: !view.loadingMore)
                              : _HistoryRowView(
                                  row: view.rows[i],
                                  widths: widths,
                                  last: i == view.rows.length - 1 && !footer,
                                  onReprint: widget.onReprint,
                                  onDetails: widget.onDetails,
                                ),
                        ),
                      ),
                    ),
                    if (_moreBelow)
                      const Positioned(
                        left: 0,
                        right: 0,
                        bottom: 0,
                        height: 24,
                        child: IgnorePointer(child: _BottomFade()),
                      ),
                  ],
                ),
              ),
            ],
          );
        },
      );
    }

    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: radius,
        border: Border.all(color: HistoryTable.edge),
      ),
      child: content,
    );
  }
}

/// The fade over the last row while more rows sit below (`.o08-tw`'s
/// shadow, pixel-rules 8): 24 tall, clear to `rgba(15,23,42,.10)`.
class _BottomFade extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) => const DecoratedBox(
    decoration: BoxDecoration(
      gradient: LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [Color(0x000F172A), Color(0x1A0F172A)],
      ),
    ),
  );
}

/// The table's columns.
enum _Column { order, time, channel, items, total, status, actions }

/// The columns' widths, as the prototype's auto table layout gives them:
/// Items takes 38% of the width, each other column its content's width
/// (its header's or its widest cell's, padding 12 a side), and what is
/// left goes to those others in proportion to their widths.
extension type const _HistoryColumns(List<double> widths) {
  factory of(
    BuildContext context,
    WidgetRef ref,
    double width,
    List<HistoryRow> rows,
  ) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final scaler = MediaQuery.textScalerOf(context);
    double measure(String text, TextStyle style) {
      final painter = TextPainter(
        text: TextSpan(text: text, style: style),
        textDirection: TextDirection.ltr,
        textScaler: scaler,
        maxLines: 1,
      )..layout();
      final width = painter.width;
      painter.dispose();
      return width;
    }

    final header = _HeaderRow.text(tokens);
    final tag = _Tag.text(tokens);
    final number = _HistoryRowView.number(tokens);
    final time = _HistoryRowView.time(tokens);
    final button = tokens.text.sm.bold;

    double column(String title, Iterable<double> cells, {double extra = 0}) =>
        [measure(title, header) + extra, ...cells].fold<double>(0, math.max) +
        pad;

    final reprint = math.max(
      minButton,
      reprintPad +
          3 +
          tokens.sizes.icon +
          tokens.space.x2 +
          measure(l10n.historyReprint, button),
    );
    final details = math.max(
      minButton,
      buttonPad + 3 + measure(l10n.historyDetails, button),
    );

    final content = {
      _Column.order: column(l10n.historyColOrder, [
        for (final row in rows) measure(row.displayNumber, number),
      ]),
      _Column.time: column(l10n.historyColTime, [
        for (final row in rows) measure(_rowTime(context, ref, row), time),
      ], extra: _HeaderRow.chevronGap + _HeaderRow.chevron),
      _Column.channel: column(l10n.historyColChannel, [
        measure(l10n.historyChannelPos, tag) + _Tag.pad,
      ]),
      _Column.total: column(l10n.historyColTotal, [
        for (final row in rows) measure(formatRinggit(row.total), number),
      ]),
      _Column.status: column(l10n.historyColStatus, [
        for (final status in {for (final row in rows) row.tag})
          if (status != null) measure(l10n.historyTag(status), tag) + _Tag.pad,
      ]),
      _Column.actions: column(l10n.historyColActions, [
        reprint + tokens.space.x2 + details,
      ]),
    };
    final items = width * 0.38;
    final others = content.values.fold<double>(0, (a, b) => a + b);
    final left = width - items - others;
    return _HistoryColumns([
      for (final column in _Column.values)
        if (column == _Column.items)
          // Too narrow for every column's content: Items gives way.
          math.max<double>(0, items + math.min(0, left))
        else if (left > 0)
          content[column]! + left * content[column]! / others
        else
          content[column]!,
    ]);
  }

  /// A cell's padding, both sides.
  static const pad = 24.0;

  /// A Reprint and a Details button: Reprint pads 12 a side, Details 14,
  /// each inside a 1.5px edge; Reprint's printer 20 and 8 before its
  /// label, each at least 84; 8 apart.
  static const reprintPad = 24.0;
  static const buttonPad = 28.0;
  static const minButton = 84.0;

  double operator [](_Column column) => widths[column.index];
}

/// The header row (`.o08-tbl th`): 44 tall and white over a line (the
/// CSS's 1.5px `#DCE2EE`, which Chrome draws as 1px [rule]: pixel rule 7); cells padding 8 12, 14/700 ink3; a 1px divider 20 tall,
/// 12 from the top, at each cell's left but the first. Time flips the
/// sort, its chevron turned for oldest first.
class _HeaderRow extends ConsumerWidget {
  const new({required this.widths, required this.sort});

  final _HistoryColumns widths;
  final HistorySort sort;

  static const rule = Color(0xFFE5E9F2);

  static const chevron = 16.0;
  static const chevronGap = 4.0;

  static TextStyle text(PosTokens tokens) => tokens.text.xs.bold.body;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final style = text(tokens).copyWith(color: c.inkSubtle);
    Widget cell(_Column column, Widget child) => Container(
      width: widths[column],
      height: 44,
      padding: const EdgeInsets.symmetric(horizontal: 12),
      alignment: Alignment.centerLeft,
      child: child,
    );
    Widget label(String text) =>
        Text(text, maxLines: 1, softWrap: false, style: style);

    final cells = [
      cell(_Column.order, label(l10n.historyColOrder)),
      cell(
        _Column.time,
        Semantics(
          button: true,
          label: sort == HistorySort.newest
              ? l10n.historySortNewest
              : l10n.historySortOldest,
          child: GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: () {
              final history = ref.read(orderHistoryProvider.notifier);
              final filters = ref.read(orderHistoryProvider).filters;
              unawaited(
                history.setFilters(
                  filters.copyWith(
                    sort: sort == HistorySort.newest
                        ? HistorySort.oldest
                        : HistorySort.newest,
                  ),
                ),
              );
            },
            child: ExcludeSemantics(
              child: Row(
                mainAxisSize: MainAxisSize.min,
                spacing: chevronGap,
                children: [
                  label(l10n.historyColTime),
                  RotatedBox(
                    quarterTurns: sort == HistorySort.oldest ? 2 : 0,
                    child: Icon(
                      LucideIcons.chevronDown,
                      size: chevron,
                      color: c.inkSubtle,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
      cell(_Column.channel, label(l10n.historyColChannel)),
      cell(_Column.items, label(l10n.historyColItems)),
      cell(_Column.total, label(l10n.historyColTotal)),
      cell(_Column.status, label(l10n.historyColStatus)),
      cell(_Column.actions, label(l10n.historyColActions)),
    ];
    return Container(
      decoration: BoxDecoration(
        color: c.surface,
        border: const Border(bottom: BorderSide(color: rule)),
      ),
      child: Stack(
        children: [
          Row(children: cells),
          // The dividers, at each cell's left but the first.
          for (
            var i = 1, x = widths.widths[0];
            i < widths.widths.length;
            x += widths.widths[i], i++
          )
            Positioned(
              left: x,
              top: 12,
              width: 1,
              height: 20,
              child: ColoredBox(color: c.line),
            ),
        ],
      ),
    );
  }
}

/// A row of the table (`.o08-tbl td`): cells padding 8 12, 16/600, one
/// line; a 1px `#EDF0F6` line under it but the [last]. A tap opens the
/// order's detail, as Details does.
class _HistoryRowView extends ConsumerWidget {
  const new({
    required this.row,
    required this.widths,
    required this.last,
    required this.onReprint,
    required this.onDetails,
  });

  final HistoryRow row;
  final _HistoryColumns widths;
  final bool last;
  final HistoryRowAction onReprint;
  final HistoryRowAction onDetails;

  /// The Order and Total cells: 16/700 ink, tabular.
  static TextStyle number(PosTokens tokens) => tokens.text.sm.bold.body.tabular;

  /// The Time cell: 16/600 ink3.
  static TextStyle time(PosTokens tokens) =>
      tokens.text.sm.copyWith(fontWeight: FontWeight.w600).body;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final tag = row.tag;
    Widget cell(_Column column, Widget child) => Container(
      width: widths[column],
      padding: const EdgeInsets.symmetric(horizontal: 12),
      alignment: Alignment.centerLeft,
      child: child,
    );
    Widget text(String text, TextStyle style) => Text(
      text,
      maxLines: 1,
      softWrap: false,
      overflow: TextOverflow.ellipsis,
      style: style,
    );

    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => onDetails(row),
      child: Container(
        height: last ? HistoryTable.rowHeight - 1 : HistoryTable.rowHeight,
        decoration: last
            ? null
            : BoxDecoration(
                border: Border(bottom: BorderSide(color: c.lineSoft)),
              ),
        child: Row(
          children: [
            cell(
              _Column.order,
              text(row.displayNumber, number(tokens).copyWith(color: c.ink)),
            ),
            cell(
              _Column.time,
              text(
                _rowTime(context, ref, row),
                time(tokens).copyWith(color: c.inkSubtle),
              ),
            ),
            cell(_Column.channel, _Tag(label: l10n.historyChannelPos)),
            cell(
              _Column.items,
              text(
                row.itemsLine(
                  (item) => l10n.historyItem(item.quantity, item.name),
                ),
                time(tokens).copyWith(color: c.ink),
              ),
            ),
            cell(
              _Column.total,
              text(
                formatRinggit(row.total),
                number(tokens).copyWith(color: c.ink),
              ),
            ),
            cell(
              _Column.status,
              tag == null
                  ? const SizedBox.shrink()
                  : _Tag(
                      label: l10n.historyTag(tag),
                      tone: tag.isOk
                          ? _TagTone.ok
                          : tag.isPlain
                          ? _TagTone.plain
                          : _TagTone.crimson,
                    ),
            ),
            cell(
              _Column.actions,
              Row(
                spacing: tokens.space.x2,
                children: [
                  ConstrainedBox(
                    constraints: const BoxConstraints(
                      minWidth: _HistoryColumns.minButton,
                    ),
                    child: PosButton(
                      label: l10n.historyReprint,
                      icon: LucideIcons.printer,
                      size: PosButtonSize.sm,
                      variant: PosButtonVariant.tonal,
                      onPressed: () => onReprint(row),
                    ),
                  ),
                  ConstrainedBox(
                    constraints: const BoxConstraints(
                      minWidth: _HistoryColumns.minButton,
                    ),
                    child: PosButton(
                      label: l10n.historyDetails,
                      size: PosButtonSize.sm,
                      onPressed: () => onDetails(row),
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

enum _TagTone { plain, ok, crimson }

/// A tag (`.k-oh-tag`): padding 4 12, a pill, 14/700; plain `#EEF1F6` /
/// ink2 (Channel), ok (Paid), crimson `#FFE4EA` / `#BE123C` (Voided,
/// Cancelled, Refunded, Part refunded).
class _Tag extends StatelessWidget {
  const new({required this.label, this.tone = _TagTone.plain});

  final String label;
  final _TagTone tone;

  /// Its padding, both sides.
  static const pad = 24.0;

  static TextStyle text(PosTokens tokens) =>
      tokens.text.xs.bold.lineHeight(18 / 14);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final (fill, ink) = switch (tone) {
      _TagTone.plain => (const Color(0xFFEEF1F6), c.inkMuted),
      _TagTone.ok => (c.positiveSoft, c.positive),
      _TagTone.crimson => (const Color(0xFFFFE4EA), c.danger),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        label,
        maxLines: 1,
        softWrap: false,
        style: text(tokens).copyWith(color: ink),
      ),
    );
  }
}

/// Under the last row while the next page loads: a 48 row with the
/// spinner; or, when it failed, Try again.
class _FooterRow extends ConsumerWidget {
  const new({required this.failed});

  final bool failed;

  @override
  Widget build(BuildContext context, WidgetRef ref) => SizedBox(
    height: 48,
    child: Center(
      child: failed
          ? PosButton(
              label: context.l10n.historyRetry,
              size: PosButtonSize.sm,
              variant: PosButtonVariant.tonal,
              onPressed: () =>
                  ref.read(orderHistoryProvider.notifier).loadMore(),
            )
          : const HistorySpinner(),
    ),
  );
}

/// The history's 20 spinner, ink3.
class HistorySpinner extends StatelessWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: 20,
    child: CircularProgressIndicator(
      strokeWidth: 2.5,
      color: PosTokens.of(context).colors.inkSubtle,
    ),
  );
}

/// The table's place while it shows a state (`.k-emp`): centred, a column,
/// padding 24, at least 240 tall.
class _StateBox extends StatelessWidget {
  const new({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) => SingleChildScrollView(
      child: ConstrainedBox(
        // Centred in the table's place (f12), at least 240 tall.
        constraints: BoxConstraints(
          minHeight: math.max(240, constraints.maxHeight),
        ),
        child: Padding(
          padding: EdgeInsets.all(PosTokens.of(context).space.x6),
          child: Center(child: child),
        ),
      ),
    ),
  );
}

/// A state's message (`.k-emp`): a 48 round tonal disc with a 24 ink3
/// [icon], the [title] 18/800 ink, the [line] 16/600 ink3 (at most 320
/// wide), 8 apart, then the [action] 20 below (the gap and its 12).
class _Message extends StatelessWidget {
  const new({required this.icon, required this.title, this.line, this.action});

  final IconData icon;
  final String title;
  final String? line;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final line = this.line;
    final action = this.action;
    return Column(
      mainAxisSize: MainAxisSize.min,
      spacing: tokens.space.x2,
      children: [
        Container(
          width: 48,
          height: 48,
          decoration: BoxDecoration(
            color: c.surfaceTonal,
            shape: BoxShape.circle,
          ),
          child: Icon(icon, size: 24, color: c.inkSubtle),
        ),
        Text(
          title,
          textAlign: TextAlign.center,
          style: tokens.text.md.heavy.body.copyWith(color: c.ink),
        ),
        if (line != null)
          ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 320),
            child: Text(
              line,
              textAlign: TextAlign.center,
              style: tokens.text.sm
                  .copyWith(fontWeight: FontWeight.w600)
                  .body
                  .copyWith(color: c.inkSubtle),
            ),
          ),
        if (action != null)
          // A Row, so the button keeps its own width.
          Padding(
            padding: EdgeInsets.only(top: tokens.space.x3),
            child: Row(mainAxisSize: MainAxisSize.min, children: [action]),
          ),
      ],
    );
  }
}

/// No rows (call 16): with a search, "No orders match “pasta”"; with
/// another filter on, "No orders match these filters"; both with Clear
/// filters. With no filter on, "No orders yet today". In training, of
/// practice orders (T16b call 11).
class _EmptyState extends ConsumerWidget {
  const new({required this.filters, required this.practice});

  final HistoryFilters filters;
  final bool practice;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final query = filters.query.trim();
    if (!filters.active) {
      return _Message(
        icon: LucideIcons.history,
        title: practice ? l10n.trainingHistoryNone : l10n.historyNoneYet,
        line: practice ? l10n.trainingHistoryHint : l10n.historyNoneHint,
      );
    }
    return _Message(
      icon: query.isEmpty ? LucideIcons.history : LucideIcons.search,
      title: query.isEmpty
          ? l10n.historyNoMatchFilters
          : l10n.historyNoMatch(query),
      line: practice ? l10n.trainingClearHint : l10n.historyClearHint,
      action: ClearFiltersButton(
        onPressed: () => ref.read(orderHistoryProvider.notifier).clearFilters(),
      ),
    );
  }
}

/// A row's Time: when it was opened, in outlet time; a practice row from an
/// earlier day with its date before (T16b call 11: "Thu 10 Dec 2:31 pm").
/// The server's rows are of one business day: the time alone.
String _rowTime(BuildContext context, WidgetRef ref, HistoryRow row) {
  final time = formatOutletClockTime(context, ref, row.time);
  if (!ref.read(orderHistoryProvider).practice) return time;
  final zone = ref.read(deviceSessionProvider).value?.outletTimezone;
  final opened = outletClock(row.time, zone);
  final today = outletClock(ref.read(clockProvider)(), zone);
  if (DateUtils.isSameDay(opened, today)) return time;
  return '${formatShortDay(opened, Localizations.localeOf(context))} $time';
}

/// A failed read (call 1, decision 3): offline, "Order history needs a
/// connection."; any other failure, "Order history didn't load."; both
/// with Try again.
class _FailedState extends ConsumerWidget {
  const new({required this.failure});

  final HistoryFailure failure;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final offline = failure is HistoryOffline;
    return _Message(
      icon: LucideIcons.wifiOff,
      title: offline ? l10n.historyOffline : l10n.historyFailed,
      line: offline ? l10n.historyOfflineHint : null,
      action: PosButton(
        label: l10n.historyRetry,
        size: PosButtonSize.sm,
        variant: PosButtonVariant.tonal,
        onPressed: () => ref.read(orderHistoryProvider.notifier).load(),
      ),
    );
  }
}

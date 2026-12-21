import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/time/outlet_clock.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/line_flash.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/order/ui/ticket_line.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';

/// The ticket's scrolling lines, in sections: "New, not sent" with the lines
/// as they can still be changed, then at a table each kitchen round, newest
/// first, "Sent to kitchen 2:05 pm" or "Served 1:38 pm" (b02). A section's
/// band stays at the top while its lines scroll, until the next pushes it
/// off.
class TicketLines extends ConsumerWidget {
  const new({
    required this.source,
    required this.ticket,
    required this.onSentLine,
    super.key,
  });

  final TicketSource source;
  final Ticket ticket;
  final ValueChanged<OrderLine> onSentLine;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final atTable = source is TableTicket;
    final unsent = ticket.unsent;
    final count = unsent.fold(0, (sum, line) => sum + line.quantity);
    final zone = ref.watch(
      deviceSessionProvider.select((device) => device.value?.outletTimezone),
    );
    return CustomScrollView(
      slivers: [
        if (unsent.isNotEmpty)
          SliverMainAxisGroup(
            slivers: [
              SliverPersistentHeader(
                pinned: true,
                delegate: _Band(
                  label: l10n.orderNewNotSent,
                  trailing: l10n.orderItems(count),
                  look: _BandLook.live,
                  tokens: tokens,
                ),
              ),
              SliverList.list(
                children: [
                  for (final (index, line) in unsent.indexed)
                    _unsentLine(
                      context,
                      ref,
                      line,
                      // `.k-trow:last-child`: a band's edge follows it.
                      rule: !atTable || index < unsent.length - 1,
                    ),
                ],
              ),
            ],
          ),
        if (atTable)
          for (final section in ticket.sentRounds)
            SliverMainAxisGroup(
              key: ValueKey('round-${section.round.id}'),
              slivers: [
                SliverPersistentHeader(
                  pinned: true,
                  delegate: _Band(
                    label: section.served
                        ? l10n.tableTicketServedBand
                        : l10n.tableTicketSentBand,
                    trailing: formatClockTime(
                      outletClock(section.round.sentAt, zone),
                      Localizations.localeOf(context),
                    ),
                    look: section.served ? _BandLook.served : _BandLook.sent,
                    tokens: tokens,
                  ),
                ),
                SliverList.list(
                  children: [
                    for (final (index, line) in section.lines.indexed)
                      SentTicketLine(
                        key: ValueKey('line-${line.id}'),
                        line: line,
                        served: section.isServed(line),
                        rule: index < section.lines.length - 1,
                        onTap: () => onSentLine(line),
                      ),
                  ],
                ),
              ],
            ),
      ],
    );
  }

  Widget _unsentLine(
    BuildContext context,
    WidgetRef ref,
    OrderLine line, {
    required bool rule,
  }) {
    final flashed = ref.watch(lineFlashProvider);
    return TicketLine(
      key: ValueKey('line-${line.id}'),
      line: line,
      rule: rule,
      locked: ticket.holdsPayment,
      flash: flashed?.lineId == line.id ? flashed?.seq : null,
      onFlashed: () {
        if (flashed case final shown?) {
          ref.read(lineFlashProvider.notifier).shown(shown.seq);
        }
      },
      onEdit: () => editTicketLine(context, ref, line, source: source),
      onQuantity: (quantity) => runTicketAction(
        context,
        (controller) => controller.setQuantity(line.id, quantity),
        source: source,
      ),
      onTakeaway: source is TableTicket
          ? (takeaway) => runTicketAction(
              context,
              (controller) =>
                  controller.setTakeaway([line.id], takeaway: takeaway),
              source: source,
            )
          : null,
      onRemove: () => removeTicketLine(context, line.id, source: source),
    );
  }
}

/// A band's colours: the new lines' in indigo (`.live`), a round's in slate
/// with a green dot once served.
enum _BandLook { live, sent, served }

/// A section's band (`.k-tsec-h`), sticky at the list's top: 8 above and
/// below a 14 bold line, an 8px dot, a hairline below; "New, not sent" has
/// one above too.
class _Band extends SliverPersistentHeaderDelegate {
  new({
    required this.label,
    required this.trailing,
    required this.look,
    required this.tokens,
  });

  final String label;
  final String trailing;
  final _BandLook look;
  final PosTokens tokens;

  static const _line = BorderSide(color: Color(0xFFEAEEF5));

  bool get _live => look == _BandLook.live;

  // A 20 line, as measured off R (36 between the hairlines).
  double get _extent => (_live ? 1 : 0) + 8 + 20 + 8 + 1;

  @override
  double get minExtent => _extent;

  @override
  double get maxExtent => _extent;

  @override
  bool shouldRebuild(_Band old) =>
      old.label != label ||
      old.trailing != trailing ||
      old.look != look ||
      old.tokens != tokens;

  @override
  Widget build(BuildContext context, double shrinkOffset, bool overlaps) {
    final c = tokens.colors;
    final ink = _live ? c.accentInk : const Color(0xFF5B6476);
    final style = tokens.text.xs.bold.copyWith(color: ink, height: 20 / 14);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      decoration: BoxDecoration(
        color: _live ? const Color(0xFFF4F5FF) : const Color(0xFFF6F7FB),
        border: Border(top: _live ? _line : BorderSide.none, bottom: _line),
      ),
      child: Semantics(
        header: true,
        child: Row(
          children: [
            Container(
              width: 8,
              height: 8,
              decoration: BoxDecoration(
                color: look == _BandLook.served ? c.positive : ink,
                shape: BoxShape.circle,
              ),
            ),
            const SizedBox(width: 8),
            Expanded(child: Text(label, maxLines: 1, style: style)),
            Text(trailing, style: style.tabular),
          ],
        ),
      ),
    );
  }
}

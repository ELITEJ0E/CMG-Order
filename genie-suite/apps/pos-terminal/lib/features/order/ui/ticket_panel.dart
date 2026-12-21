import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/members/ui/member_row.dart';
import 'package:pos_terminal/features/order/domain/held_orders.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/dining_option_dialog.dart';
import 'package:pos_terminal/features/order/ui/order_menu.dart';
import 'package:pos_terminal/features/order/ui/order_note_dialog.dart';
import 'package:pos_terminal/features/order/ui/ticket_footer.dart';
import 'package:pos_terminal/features/order/ui/ticket_lines.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';

/// The ticket (c01, c02): the header (number, the dining option pill, ⋯),
/// the member and order note rows, the band of new lines and the lines,
/// and the footer (count, charges, total, Hold and Pay).
///
/// A table's (b02, [source] a [TableTicket]): the header names the table and
/// goes back to the floor, the lines add a band per kitchen round, and the
/// footer sends, prints the bill and pays.
class TicketPanel extends ConsumerStatefulWidget {
  const new({
    required this.source,
    required this.ticket,
    required this.catalog,
    required this.onSentLine,
    required this.onPrintBill,
    super.key,
  });

  /// Whose ticket [ticket] is: what its controls act on.
  final TicketSource source;
  final Ticket ticket;

  /// Null before the menu has loaded: the ticket still shows.
  final Catalog? catalog;

  /// A tap on a line already sent to the kitchen (a table's).
  final ValueChanged<OrderLine> onSentLine;

  /// A table's Print bill, in the footer once nothing is new.
  final VoidCallback onPrintBill;

  @override
  ConsumerState<TicketPanel> createState() => _TicketPanelState();
}

class _TicketPanelState extends ConsumerState<TicketPanel> {
  /// The "+SST 6%" breakdown, open or not.
  bool _breakdown = false;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final ticket = widget.ticket;
    final source = widget.source;
    final held = source is TableTicket
        ? 0
        : ref.watch(heldTakeawayOrdersProvider).length;
    final hasMenu = OrderMenu.hasRows(ticket, heldCount: held);

    // `.k-bask`: a hairline edge, 18 corners and a soft shadow.
    return DecoratedBox(
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(_radius),
        border: Border.all(color: const Color(0x1F0F172A)),
        boxShadow: const [
          BoxShadow(
            color: Color(0x1F0F172A),
            offset: Offset(0, 6),
            blurRadius: 20,
            spreadRadius: -10,
          ),
        ],
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(_radius - 1),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _Header(source: source, ticket: ticket, showMenu: hasMenu),
            MemberRow(source: source, ticket: ticket),
            _NoteRow(source: source, ticket: ticket),
            Expanded(
              child: ticket.isEmpty
                  ? const _Empty()
                  : ScrollFade(
                      child: TicketLines(
                        source: source,
                        ticket: ticket,
                        onSentLine: widget.onSentLine,
                      ),
                    ),
            ),
            TicketFooter(
              source: source,
              ticket: ticket,
              charges: widget.catalog?.charges,
              breakdown: _breakdown,
              onBreakdown: () => setState(() => _breakdown = !_breakdown),
              onPrintBill: widget.onPrintBill,
            ),
          ],
        ),
      ),
    );
  }
}

const _radius = 18.0;

/// The ticket's hairlines (`#EAEEF5`) under the rows.
const _rowLine = Color(0xFFEAEEF5);

class _Header extends ConsumerWidget {
  const new({
    required this.source,
    required this.ticket,
    required this.showMenu,
  });

  final TicketSource source;
  final Ticket ticket;
  final bool showMenu;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final source = this.source;
    final title = switch (source) {
      TableTicket(:final tableId) => l10n.tableTitle(
        ref.watch(floorViewProvider),
        tableId,
      ),
      TakeawayTicket() =>
        ticket is NoTicket ? '' : l10n.orderTitle(ticket.displayNumber),
    };
    // A table's pill reads Takeaway once every item is to go.
    final takeaway = source is TakeawayTicket || ticket.allTakeaway;
    // `.k-bh`: 64 tall, padded 12 above and 8 below.
    return Container(
      height: 64,
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
      child: Row(
        children: [
          if (source is TableTicket) ...[
            _RoundButton(
              icon: LucideIcons.chevronLeft,
              label: l10n.tableTicketBack,
              onTap: () => context.goNamed('tables'),
            ),
            SizedBox(width: tokens.space.x2),
          ],
          Expanded(
            child: Semantics(
              header: true,
              child: Text(
                title,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: tokens.text.md.heavy.copyWith(color: c.ink),
              ),
            ),
          ),
          Builder(
            builder: (anchor) => _DiningPill(
              icon: takeaway ? LucideIcons.shoppingBag : LucideIcons.utensils,
              label: takeaway ? l10n.orderTakeaway : l10n.orderDineIn,
              onTap: () => switch (source) {
                TableTicket() => showTableDiningMenu(anchor, ref, source),
                TakeawayTicket() => showDiningOptionMenu(anchor, ref),
              },
            ),
          ),
          if (showMenu) ...[
            SizedBox(width: tokens.space.x2),
            Builder(
              builder: (anchor) => _RoundButton(
                icon: LucideIcons.ellipsis,
                label: l10n.orderMoreActions,
                onTap: () => showOrderMenu(anchor, ref, source: source),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// The header's round buttons (`.k-btn.ic-sm`): a table's back arrow, and ⋯.
class _RoundButton extends StatelessWidget {
  const new({required this.icon, required this.label, required this.onTap});

  final IconData icon;

  /// For a screen reader.
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      label: label,
      child: GestureDetector(
        onTap: onTap,
        child: Container(
          width: 40,
          height: 40,
          decoration: BoxDecoration(
            color: c.surfaceTonal,
            shape: BoxShape.circle,
          ),
          child: Icon(icon, size: tokens.sizes.icon, color: c.inkMuted),
        ),
      ),
    );
  }
}

/// "Takeaway ⌄" (c01), "Dine-in ⌄" (b02): the order's dining option.
class _DiningPill extends StatelessWidget {
  const new({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      child: GestureDetector(
        onTap: onTap,
        // `.k-otype-pill`: 40 tall, a pale fill and a 1.5 border.
        child: Container(
          height: 40,
          padding: const EdgeInsets.symmetric(horizontal: 12),
          decoration: BoxDecoration(
            color: const Color(0xFFF4F6FA),
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: const Color(0xFFD5DCEB), width: 1.5),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: 16, color: c.accent),
              const SizedBox(width: 8),
              Text(label, style: tokens.text.xs.bold.copyWith(color: c.ink)),
              const SizedBox(width: 8),
              Icon(LucideIcons.chevronDown, size: 16, color: c.inkMuted),
            ],
          ),
        ),
      ),
    );
  }
}

class _NoteRow extends ConsumerWidget {
  const new({required this.source, required this.ticket});

  final TicketSource source;
  final Ticket ticket;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final note = ticket.note;
    return Semantics(
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: ticket is NoTicket
            ? null
            : () => showOrderNoteDialog(context, ref, note, source: source),
        child: Container(
          constraints: const BoxConstraints(minHeight: 40),
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          decoration: const BoxDecoration(
            border: Border(bottom: BorderSide(color: _rowLine)),
          ),
          child: Row(
            children: [
              Icon(
                LucideIcons.pencil,
                size: 16,
                color: note.isEmpty ? c.inkSubtle : c.attention,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  note.isEmpty ? context.l10n.orderAddNote : note,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: tokens.text.sm.bold.copyWith(
                    color: note.isEmpty ? c.inkMuted : c.attentionInk,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Empty extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          // `.k52-empty`: a 76 circle, then the title and the hint 8 apart.
          Container(
            width: 76,
            height: 76,
            decoration: const BoxDecoration(
              color: Color(0xFFEEF1F6),
              shape: BoxShape.circle,
            ),
            child: Icon(LucideIcons.receiptText, size: 38, color: c.inkMuted),
          ),
          const SizedBox(height: 12),
          Text(
            l10n.orderEmptyTitle,
            textAlign: TextAlign.center,
            style: tokens.text.md.bold.copyWith(color: c.ink),
          ),
          SizedBox(height: tokens.space.x2),
          Text(
            l10n.orderEmptyBody,
            textAlign: TextAlign.center,
            style: tokens.text.sm.copyWith(
              color: c.inkSubtle,
              fontWeight: FontWeight.w600,
              height: 1.45,
            ),
          ),
        ],
      ),
    );
  }
}

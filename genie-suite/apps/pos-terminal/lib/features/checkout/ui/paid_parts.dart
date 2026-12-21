import 'package:collection/collection.dart';
import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';

/// The frame of the Paid card and of a split part's (`.sheet.k60-paid`): 560
/// wide, [head] over the [tiles], the [rows] and the [receipts], and
/// [footer] under a rule. Four receipts stand two by two. More than 8 rows (a
/// bill paid by amount many times over), or than the screen has room for,
/// scroll.
class PaidFrame extends StatelessWidget {
  const new({
    required this.head,
    required this.tiles,
    required this.rows,
    required this.receipts,
    required this.footer,
    super.key,
    this.part = false,
    this.tag,
    this.note,
  });

  static const width = 560.0;
  static const double _rowsHeight = 8 * PaidRow.height;

  final Widget head;
  final List<Widget> tiles;
  final List<Widget> rows;
  final List<Widget> receipts;
  final List<Widget> footer;

  /// A split part's card, measured on e23 and e26: 20 under the footer, and
  /// the labels' lighter greys. The Paid card keeps slice T6's.
  final bool part;

  /// Under the payment rows, 16 below them: a practice order's
  /// `TrainingTag` (T16b call 9).
  final Widget? tag;

  /// A muted line under the receipt buttons: why some are off.
  final String? note;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final tag = this.tag;
    final note = this.note;
    return KeyboardLift(
      margin: const EdgeInsets.all(24),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: width),
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: c.surface,
              borderRadius: BorderRadius.circular(tokens.radii.dialog),
              boxShadow: tokens.shadows.modal,
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(24, 24, 24, 0),
                  child: head,
                ),
                Flexible(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(24, 16, 24, 16),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          children: [
                            for (final (index, tile) in tiles.indexed) ...[
                              if (index > 0) const SizedBox(width: 12),
                              Expanded(child: tile),
                            ],
                          ],
                        ),
                        const SizedBox(height: 16),
                        Flexible(
                          child: ConstrainedBox(
                            constraints: const BoxConstraints(
                              maxHeight: _rowsHeight,
                            ),
                            child: SingleChildScrollView(
                              child: Column(
                                children: [
                                  for (final (index, row) in rows.indexed)
                                    DecoratedBox(
                                      decoration: BoxDecoration(
                                        border: index == rows.length - 1
                                            ? null
                                            : const Border(
                                                bottom: BorderSide(
                                                  color: Color(0xFFF2F2F6),
                                                ),
                                              ),
                                      ),
                                      child: row,
                                    ),
                                ],
                              ),
                            ),
                          ),
                        ),
                        if (tag != null) ...[
                          const SizedBox(height: 16),
                          Align(alignment: Alignment.centerLeft, child: tag),
                        ],
                        const SizedBox(height: 16),
                        Text(
                          context.l10n.paidReceipt,
                          style: tokens.text.xs.bold.body.copyWith(
                            color: c.inkMuted,
                          ),
                        ),
                        const SizedBox(height: 8),
                        for (final (index, row)
                            in receipts
                                .slices(receipts.length == 4 ? 2 : 3)
                                .indexed) ...[
                          if (index > 0) const SizedBox(height: 8),
                          Row(
                            children: [
                              for (final (index, button) in row.indexed) ...[
                                if (index > 0) const SizedBox(width: 8),
                                Expanded(child: button),
                              ],
                            ],
                          ),
                        ],
                        if (note != null) ...[
                          const SizedBox(height: 8),
                          Text(
                            note,
                            style: tokens.text.xs.body.copyWith(
                              color: c.inkMuted,
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ),
                Container(
                  padding: EdgeInsets.fromLTRB(24, 16, 24, part ? 20 : 24),
                  decoration: BoxDecoration(
                    border: Border(top: BorderSide(color: c.lineDialog)),
                  ),
                  child: Row(children: footer),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// The green check, [title] and [subtitle] at the card's head.
class PaidHead extends StatelessWidget {
  const new({required this.title, required this.subtitle, super.key});

  final String title;
  final String subtitle;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Row(
      children: [
        Container(
          width: 48,
          height: 48,
          decoration: BoxDecoration(
            color: c.positiveFill,
            shape: BoxShape.circle,
          ),
          child: Icon(LucideIcons.check, size: 24, color: c.surface),
        ),
        const SizedBox(width: 16),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Semantics(
                header: true,
                child: Text(
                  title,
                  style: tokens.text.lg.heavy
                      .lineHeight(1.2)
                      .copyWith(color: c.ink),
                ),
              ),
              const SizedBox(height: 4),
              Text(
                subtitle,
                style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// A figure of the card: "Amount paid", or the change due in green. One too
/// wide for its tile is drawn smaller, never cut.
class PaidTile extends StatelessWidget {
  const new({
    required this.label,
    required this.amount,
    super.key,
    this.positive = false,
  });

  final String label;
  final Money amount;
  final bool positive;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      decoration: BoxDecoration(
        color: positive ? c.positiveSoft : const Color(0xFFF1F5F9),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: tokens.text.xs.bold.body.copyWith(
              color: positive ? c.positive : c.inkMuted,
            ),
          ),
          const SizedBox(height: 4),
          // A smaller amount keeps the line's height: both tiles stay level.
          IntrinsicHeight(
            child: FittedBox(
              fit: BoxFit.scaleDown,
              alignment: Alignment.centerLeft,
              child: Text(
                formatRinggit(amount),
                maxLines: 1,
                style: tokens.text.xl
                    .copyWith(fontWeight: FontWeight.w900)
                    .lineHeight(1.1)
                    .tabular
                    .copyWith(color: positive ? c.positive : c.ink),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// A row of the card: its label, and the value at the right.
class PaidRow extends StatelessWidget {
  const new({
    required this.label,
    required this.value,
    super.key,
    this.part = false,
  });

  final String label;
  final String value;

  /// On a split part's card ([PaidFrame.part]).
  final bool part;

  static const height = 40.0;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final text = tokens.text.sm.body;
    return Container(
      constraints: const BoxConstraints(minHeight: height),
      alignment: Alignment.centerLeft,
      child: Row(
        children: [
          Expanded(
            child: Text(label, style: text.copyWith(color: c.inkSubtle)),
          ),
          Text(value, style: text.bold.tabular.copyWith(color: c.ink)),
        ],
      ),
    );
  }
}

/// A receipt choice: Print, Email, QR e-receipt or Copy per payer. [done], it
/// has a green check and its label says so.
class PaidReceiptButton extends StatelessWidget {
  const new({
    required this.label,
    required this.icon,
    required this.onPressed,
    super.key,
    this.done = false,
  });

  final String label;
  final IconData icon;

  /// Null: drawn off (a practice order's Email and QR, T16b).
  final VoidCallback? onPressed;
  final bool done;

  @override
  Widget build(BuildContext context) => PosButton(
    label: label,
    padding: 8,
    expand: true,
    onPressed: onPressed,
    child: Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Icon(
          done ? LucideIcons.check : icon,
          size: 20,
          color: done ? PosTokens.of(context).colors.positive : null,
        ),
        const SizedBox(width: 6),
        Flexible(
          child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis),
        ),
      ],
    ),
  );
}

/// What a cash [payment] gave back: received less what it collected.
Money paidChangeOf(Payment payment) {
  final received = payment.received;
  if (received == null) return Money.zero;
  return (received - payment.collected).max(Money.zero);
}

/// "Cash", "Card · Visa", "DuitNow QR", "E-wallet · GrabPay", "Offline
/// card", "Offline e-wallet". The provider is the payment's name as sold
/// (`provider_name`, B4b), never looked up: an option the catalogue has
/// since dropped still shows. A payment from before B4b has none.
String paidMethodOf(AppLocalizations l10n, Payment payment) {
  final named = payment.providerName;
  return switch (payment.tender) {
    Tender.cash => l10n.paidMethodCash,
    Tender.card when payment.offline => l10n.paidMethodOfflineCard,
    Tender.eWallet when payment.offline => l10n.paidMethodOfflineEWallet,
    Tender.card when named != null => l10n.paidMethodCardOf(named),
    Tender.card => l10n.paidMethodCard,
    Tender.duitNow => l10n.paidMethodDuitNow,
    Tender.eWallet when named != null => l10n.paidMethodEWalletOf(named),
    Tender.eWallet => l10n.paidMethodEWallet,
  };
}

/// What the cards say under their title: the order, and "Takeaway" or its
/// table ([table], its title).
String paidSubtitleOf(
  AppLocalizations l10n,
  OrderDocument order, {
  required String? table,
}) => table == null
    ? l10n.paidSubtitle(order.displayNumber)
    : l10n.paidSubtitleTable(order.displayNumber, table);

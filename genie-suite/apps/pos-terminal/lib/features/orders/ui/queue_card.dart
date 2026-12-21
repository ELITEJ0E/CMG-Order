import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/order/ui/ticket_line.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';
import 'package:pos_terminal/features/orders/ui/queue_words.dart';

/// A card on the Queue (the prototype's orders-queue.md "Card"): the order's
/// number, its source and its wait; the round's items with their options and
/// notes; the order's note; and one button that moves it on. White with a
/// hairline, radius 14, padding 12, its parts 8 apart; a late one has a 2px
/// crimson edge on a faint crimson. The card itself does nothing when tapped.
class QueueCardView extends StatelessWidget {
  const new({
    required this.card,
    required this.now,
    required this.main,
    required this.onMove,
    super.key,
  });

  final QueueCard card;
  final DateTime now;

  /// Its button is filled: the late card that has waited longest.
  final bool main;

  /// Moves the card to the status its button names.
  final ValueChanged<RoundStatus> onMove;

  static const _edge = Color(0x120F172A);
  static const _lateFill = Color(0xFFFFFBFB);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final late = card.isLate(now);
    final (label, to, filled) = switch (card.status) {
      _ when card.allVoided => (l10n.queueClear, RoundStatus.collected, false),
      RoundStatus.newRound => (l10n.queueStart, RoundStatus.preparing, main),
      RoundStatus.preparing => (l10n.queueMarkReady, RoundStatus.ready, main),
      RoundStatus.ready ||
      RoundStatus.collected => (l10n.queueCollect, RoundStatus.collected, true),
    };
    return Container(
      padding: EdgeInsets.all(tokens.space.x3),
      decoration: BoxDecoration(
        color: late ? _lateFill : c.surface,
        borderRadius: BorderRadius.circular(14),
        border: late
            ? Border.all(color: c.dangerFill, width: 2)
            : Border.all(color: _edge),
        boxShadow: const [
          BoxShadow(
            color: Color(0x0F0F172A),
            offset: Offset(0, 2),
            blurRadius: 6,
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: tokens.space.x2,
        children: [
          _Head(card: card, now: now),
          if (card.refunded)
            Text(
              l10n.historyRefunded,
              style: tokens.text.xs.bold.body.copyWith(color: c.dangerInk),
            ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: tokens.space.x1,
            children: [
              for (final line in card.lines)
                _Line(line: line, packed: card.isDineIn && line.takeaway),
              if (card.orderNote.isNotEmpty) _OrderNote(note: card.orderNote),
            ],
          ),
          PosButton(
            label: label,
            size: PosButtonSize.sm,
            variant: filled ? PosButtonVariant.primary : PosButtonVariant.tonal,
            expand: true,
            onPressed: () => onMove(to),
          ),
        ],
      ),
    );
  }
}

/// The number, the source on grey and, at the right, the wait in its colour.
/// The source shortens first.
class _Head extends StatelessWidget {
  const new({required this.card, required this.now});

  final QueueCard card;
  final DateTime now;

  static const _grey = Color(0xFFEEF1F6);
  static const _waitFill = Color(0xFFF1F4F9);
  static const _slowFill = Color(0xFFFEF0CE);
  static const _slowInk = Color(0xFF8A4A00);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final (fill, ink) = switch (card.status) {
      RoundStatus.ready => (c.positiveSoft, c.positive),
      _ when card.isLate(now) => (c.dangerSoft, c.dangerInk),
      _ when card.minutes(now) >= QueueCard.amberMinutes => (
        _slowFill,
        _slowInk,
      ),
      _ => (_waitFill, c.inkSubtle),
    };
    return Row(
      spacing: tokens.space.x2,
      children: [
        Text(
          card.number,
          style: tokens.text.md.heavy.body.copyWith(color: c.ink),
        ),
        Expanded(
          child: Align(
            alignment: Alignment.centerLeft,
            child: _Tag(
              text: queueSource(l10n, card),
              fill: _grey,
              ink: c.inkMuted,
            ),
          ),
        ),
        _Tag(text: queueAge(l10n, card, now), fill: fill, ink: ink),
      ],
    );
  }
}

class _Tag extends StatelessWidget {
  const new({required this.text, required this.fill, required this.ink});

  final String text;
  final Color fill;
  final Color ink;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: tokens.space.x2,
        vertical: tokens.space.x1,
      ),
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(6),
      ),
      child: Text(
        text,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: tokens.text.xs.bold.body.copyWith(color: ink),
      ),
    );
  }
}

/// "1× Classic Burger Combo", its options one per line (Takeaway first for a
/// table's line [packed] to go), then its note. A voided line is struck
/// through, so the kitchen sees it was taken off.
class _Line extends StatelessWidget {
  const new({required this.line, required this.packed});

  final OrderLine line;
  final bool packed;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final voided = line.status == LineStatus.voided;
    final struck = voided ? TextDecoration.lineThrough : null;
    final details = [
      if (packed) context.l10n.orderTakeaway,
      for (final option in line.options) optionNameText(option),
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.only(top: 3),
          child: Text(
            '${line.quantity}× ${line.name}',
            style: tokens.text.sm.bold.body.copyWith(
              color: voided ? c.inkSubtle : c.ink,
              decoration: struck,
            ),
          ),
        ),
        for (final (index, detail) in details.indexed)
          Padding(
            padding: EdgeInsets.only(top: index == 0 ? 5 : 2),
            child: Text(
              detail,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: tokens.text.xs
                  .copyWith(fontWeight: FontWeight.w600)
                  .lineHeight(18 / 14)
                  .copyWith(color: c.inkSubtle, decoration: struck),
            ),
          ),
        if (line.note.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 3),
            child: _Note(line.note, decoration: struck),
          ),
      ],
    );
  }
}

/// The order's note, on each of its cards: "Order note" as a last line, with
/// the note under it.
class _OrderNote extends StatelessWidget {
  const new({required this.note});

  final String note;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        Text(
          context.l10n.noteTitle,
          style: tokens.text.sm.bold.body.copyWith(color: tokens.colors.ink),
        ),
        _Note(note),
      ],
    );
  }
}

/// A note in amber with a pencil, in full: the kitchen must read all of it.
class _Note extends StatelessWidget {
  const new(this.note, {this.decoration});

  final String note;
  final TextDecoration? decoration;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Row(
      spacing: 4,
      children: [
        Icon(LucideIcons.pencil, size: 13, color: c.attentionInk),
        Expanded(
          child: Text(
            note,
            style: tokens.text.xs.bold.body.copyWith(
              color: c.attentionInk,
              decoration: decoration,
            ),
          ),
        ),
      ],
    );
  }
}

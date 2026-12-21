import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';

/// Where [card]'s order comes from: "POS", or "Dine-in, T7", with ", round 2"
/// when the order was sent in several rounds. A table no longer on the floor
/// plan is "Dine-in".
String queueSource(AppLocalizations l10n, QueueCard card) {
  final source = switch ((card.isDineIn, card.tableName)) {
    (true, final table?) => l10n.queueSourceTable(table),
    (true, null) => l10n.orderDineIn,
    (false, _) => l10n.historyChannelPos,
  };
  return switch (card.roundNumber) {
    final number? => l10n.queueSourceRound(source, number),
    null => source,
  };
}

/// [card]'s wait at [now]: "6 min", "12 min late" (the whole wait), or
/// "Ready 3 min".
String queueAge(AppLocalizations l10n, QueueCard card, DateTime now) {
  final minutes = card.minutes(now);
  if (card.status == RoundStatus.ready) return l10n.queueReadyMinutes(minutes);
  return card.isLate(now)
      ? l10n.queueMinutesLate(minutes)
      : l10n.queueMinutes(minutes);
}

/// Why a move of [card] was refused: its order was voided, cancelled or
/// merged on another till, or else what any ticket says.
String queueRefused(
  AppLocalizations l10n,
  QueueCard card,
  CommandRejected refused, {
  required bool training,
}) => switch (refused.reason) {
  RejectionCode.orderClosed ||
  RejectionCode.roundNotFound => l10n.queueToastGone(card.number),
  _ => ticketRefused(l10n, refused.code, training: training),
};

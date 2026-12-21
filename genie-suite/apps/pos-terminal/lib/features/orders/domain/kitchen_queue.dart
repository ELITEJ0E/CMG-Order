import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'kitchen_queue.g.dart';

/// The kitchen's Queue (slice T15a): a card for every round the kitchen has
/// not handed over, of every till's orders, in three columns.
@immutable
final class KitchenQueue {
  new _({
    required List<QueueCard> newCards,
    required List<QueueCard> preparing,
    required List<QueueCard> ready,
  }) : newCards = List.unmodifiable(newCards),
       preparing = List.unmodifiable(preparing),
       ready = List.unmodifiable(ready);

  /// The cards of [orders], their tables named by [catalog].
  ///
  /// A sold order shows only if its business date is not before [from], the
  /// open business day's (else the next day's): a manager who closed a day
  /// with orders still on the board has answered for them (call 6). Open and
  /// held orders always show. Only orders of [trainingSessionId] show; null
  /// is outside training.
  factory of(
    Catalog catalog,
    List<OrderDocument> orders, {
    required DateTime from,
    String? trainingSessionId,
  }) {
    final fromDate = businessDateOf(from);
    final cards = [
      for (final order in orders)
        if (order.status.hasKitchenRounds &&
            order.trainingSessionId == trainingSessionId &&
            (!order.status.isSold ||
                (order.closedBusinessDate ?? order.businessDate).compareTo(
                      fromDate,
                    ) >=
                    0))
          for (final (index, round) in order.rounds.indexed)
            if (round.inKitchen) QueueCard._of(catalog, order, round, index),
    ];
    List<QueueCard> column(RoundStatus status) =>
        cards.where((card) => card.status == status).toList()
          ..sort(_longestFirst);
    return KitchenQueue._(
      newCards: column(RoundStatus.newRound),
      preparing: column(RoundStatus.preparing),
      ready: column(RoundStatus.ready),
    );
  }

  static int _longestFirst(QueueCard a, QueueCard b) {
    final bySince = a.since.compareTo(b.since);
    return bySince != 0 ? bySince : a.roundId.compareTo(b.roundId);
  }

  /// Each column's cards, the longest wait first.
  final List<QueueCard> newCards;
  final List<QueueCard> preparing;
  final List<QueueCard> ready;

  /// Every card on the board: the Queue button's count.
  int get count => inKitchen + ready.length;

  /// The cards still being made (New and Preparing): the lock's figure.
  int get inKitchen => newCards.length + preparing.length;

  /// The round whose button is filled: the late card that has waited
  /// longest, over New and Preparing together. Null when none is late. A
  /// card with nothing left to make does not call for attention.
  String? mainRoundId(DateTime now) {
    final late = [
      for (final card in [...newCards, ...preparing])
        if (card.isLate(now) && !card.allVoided) card,
    ]..sort(_longestFirst);
    return late.firstOrNull?.roundId;
  }
}

/// One round of one order on the Queue.
@immutable
final class QueueCard {
  new _({
    required this.orderId,
    required this.roundId,
    required this.number,
    required this.isDineIn,
    required this.tableName,
    required this.roundNumber,
    required this.refunded,
    required List<OrderLine> lines,
    required this.orderNote,
    required this.status,
    required this.since,
  }) : lines = List.unmodifiable(lines);

  factory _of(Catalog catalog, OrderDocument order, Round round, int index) =>
      QueueCard._(
        orderId: order.id,
        roundId: round.id,
        number: order.displayNumber,
        isDineIn: order.type == OrderType.dineIn,
        tableName: switch (order.tableId) {
          final id? => catalog.table(id)?.table.name,
          null => null,
        },
        roundNumber: order.rounds.length > 1 ? index + 1 : null,
        refunded: order.status == OrderStatus.refunded,
        lines: [
          for (final line in order.lines)
            if (line.roundId == round.id) line,
        ],
        orderNote: order.note,
        status: round.status,
        since: round.status == RoundStatus.ready
            ? round.statusAt
            : round.sentAt,
      );

  /// A card waiting this many minutes in New or Preparing turns amber.
  static const amberMinutes = 5;

  /// And this many, late.
  static const lateMinutes = 10;

  final String orderId;
  final String roundId;

  /// The order's number, as shown ("T1-0418").
  final String number;

  final bool isDineIn;

  /// The order's table now; null for a takeaway, or a table no longer on the
  /// floor plan.
  final String? tableName;

  /// The round's place among the order's, from 1; null when it has one only.
  final int? roundNumber;

  /// The order was refunded in whole; the kitchen may still have it.
  final bool refunded;

  /// The round's lines, voided ones with them.
  final List<OrderLine> lines;

  /// The order's note; empty when there is none.
  final String orderNote;

  final RoundStatus status;

  /// When its wait began: sent to the kitchen, or made ready.
  final DateTime since;

  /// Whole minutes waited at [now]; 0 when this tablet's clock is behind the
  /// till's that sent it.
  int minutes(DateTime now) {
    final waited = now.difference(since).inMinutes;
    return waited < 0 ? 0 : waited;
  }

  bool isLate(DateTime now) =>
      status != RoundStatus.ready && minutes(now) >= lateMinutes;

  /// Every line of the round was voided: nothing left to make, only to clear
  /// off the board.
  bool get allVoided => lines.every((line) => line.status == LineStatus.voided);
}

/// The Queue from this tablet's store (its practice orders in training); null
/// while there is no catalogue, or the store is not read yet.
@Riverpod(keepAlive: true)
KitchenQueue? kitchenQueue(Ref ref) {
  final catalog = ref.watch(catalogProvider).value;
  final book = ref.watch(orderBookProvider);
  final orders = ref.watch(kitchenOrdersProvider).value;
  if (catalog == null || book == null || orders == null) return null;
  return KitchenQueue.of(
    catalog,
    orders,
    trainingSessionId: book.trainingSessionId,
    from: switch (ref.watch(businessDayProvider)) {
      BusinessDayOpen(:final date) || PreviousDayOpen(:final date) => date,
      BusinessDayClosed(:final next) => next,
    },
  );
}

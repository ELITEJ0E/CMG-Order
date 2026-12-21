import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/gen/app_localizations.dart';
import 'package:pos_terminal/features/orders/domain/order_detail.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';

/// The words of Order history and an order's detail (slice T8 calls 4, 6,
/// 8 and 18): the domain names what to say, these say it.
extension HistoryWords on AppLocalizations {
  /// A row's Status tag.
  String historyTag(HistoryStatus status) => switch (status) {
    HistoryStatus.paid => historyPaid,
    HistoryStatus.partRefunded => historyPartRefunded,
    HistoryStatus.refunded => historyRefunded,
    HistoryStatus.voided => historyVoided,
    HistoryStatus.cancelled => historyCancelled,
    HistoryStatus.notFinished => trainingNotFinished,
  };

  /// The Status pill's value and its menu's options.
  String historyStatusOption(HistoryStatusFilter status) => switch (status) {
    HistoryStatusFilter.all => historyAll,
    HistoryStatusFilter.paid => historyPaid,
    HistoryStatusFilter.voided => historyVoided,
    HistoryStatusFilter.cancelled => historyCancelled,
    HistoryStatusFilter.refunded => historyRefunded,
  };

  /// The Channel pill's value and its menu's options.
  String historyChannelOption(HistoryChannel channel) => switch (channel) {
    HistoryChannel.all => historyAll,
    HistoryChannel.pos => historyChannelPos,
  };

  /// The Period pill's value and its menu's options (no label).
  String historyPeriodOption(HistoryPeriod period) => switch (period) {
    HistoryPeriod.today => historyToday,
    HistoryPeriod.lastHour => historyLastHour,
    HistoryPeriod.last30Days => trainingLast30Days,
  };

  /// A tender, as the detail's line says it: "card", "DuitNow QR".
  String historyTender(Tender tender) => switch (tender) {
    Tender.cash => orderDetailCash,
    Tender.card => orderDetailCard,
    Tender.duitNow => orderDetailDuitNow,
    Tender.eWallet => orderDetailEWallet,
  };

  /// [tenders] joined: "card", "card and cash", "card, cash and e-wallet".
  String historyTenders(List<Tender> tenders) {
    final words = tenders.map(historyTender).toList();
    if (words.length < 2) return words.join();
    return orderDetailAnd(
      words.sublist(0, words.length - 1).join(', '),
      words.last,
    );
  }

  /// An order's type: "Dine-in T7", "Dine-in", "Takeaway", "Delivery".
  String historyOrderType(OrderType type, String? tableName) => switch (type) {
    OrderType.dineIn when tableName != null => orderDetailDineInTable(
      tableName,
    ),
    OrderType.dineIn => orderDetailDineIn,
    OrderType.takeaway => orderDetailTakeaway,
    OrderType.delivery => orderDetailDelivery,
  };

  /// The line under a detail's title (call 6), [time] being [order]'s
  /// `at` in outlet time: "Paid by card at 2:24 pm, Dine-in T7".
  String historyContextLine(OrderContext order, String time) {
    final tenders = historyTenders(order.tenders);
    final type = historyOrderType(order.type, order.tableName);
    return switch (order.status) {
      OrderStatus.refunded => orderDetailRefunded(tenders, time, type),
      OrderStatus.partiallyRefunded => orderDetailPartRefunded(
        tenders,
        time,
        type,
      ),
      OrderStatus.voided => orderDetailVoided(time, type),
      OrderStatus.cancelled => orderDetailCancelled(time, type),
      OrderStatus.completed ||
      OrderStatus.open ||
      OrderStatus.held ||
      OrderStatus.merged => orderDetailPaid(tenders, time, type),
    };
  }

  /// Where a refund's money goes (call 18), [counter] this device's
  /// counter ("Counter 1").
  String historyRefundNote(RefundNote note, String counter) => switch (note) {
    RefundNote.cash => refundNoteCash(counter),
    RefundNote.card => refundNoteCard,
    RefundNote.duitNow => refundNoteDuitNow,
    RefundNote.eWallet => refundNoteEWallet,
    RefundNote.mixedWithCash => refundNoteMixedCash(counter),
    RefundNote.mixedWithoutCash => refundNoteMixed,
    RefundNote.practice => trainingRefundNote,
  };

  /// A refused refund's toast (call 8), by the refusal's [code].
  String historyRefundRefused(String code) => switch (code) {
    'refund_exceeds_paid' => refundNothingLeft,
    'order_not_completed' => refundNotPaid,
    // Hidden in training for a real order; a practice one's session has
    // just ended.
    'training_mode' => trainingJustEnded,
    _ => refundFailed(code),
  };
}

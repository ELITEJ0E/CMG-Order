import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';

/// What the Order screen's ticket shows.
@immutable
sealed class Ticket {
  const new();

  /// "T1-0421".
  String get displayNumber;

  /// The order note: a draft's, kept until its first item.
  String get note;

  /// The order's member or saved number; a draft's, kept until its first
  /// item.
  TicketMember? get member;

  /// The order's lines but the voided ones (off the bill; a table's ticket
  /// leaves them out).
  List<OrderLine> get lines;

  /// A table's kitchen rounds, in the order sent; none on a draft or a
  /// takeaway order.
  List<Round> get rounds;

  /// The table the ticket is for; null on the takeaway ticket.
  String? get tableId;

  /// Whether any line went to the kitchen (sent or served): a table's order
  /// is then voided, not cancelled.
  bool get anySent => lines.any(
    (line) =>
        line.status == LineStatus.sent || line.status == LineStatus.served,
  );

  /// The lines not yet sent to the kitchen (every takeaway line, in T5).
  List<OrderLine> get unsent => [
    for (final line in lines)
      if (line.status == LineStatus.unsent) line,
  ];

  /// Whether every line is to go (a table's Dining option then reads
  /// Takeaway); false while there is none.
  bool get allTakeaway => lines.isNotEmpty && lines.every((l) => l.takeaway);

  /// What went to the kitchen, a section per round, the newest first (slice
  /// T9 call 7); a round whose every line was voided is left out.
  List<SentRound> get sentRounds {
    final sections = [
      for (final round in rounds)
        if ([
              for (final line in lines)
                if (line.roundId == round.id) line,
            ]
            case final sent when sent.isNotEmpty)
          SentRound(round, sent),
    ];
    return sections..sort((a, b) => b.round.sentAt.compareTo(a.round.sentAt));
  }

  /// The items on the ticket, counting quantities.
  int get itemCount => lines.fold(0, (sum, line) => sum + line.quantity);

  /// The unsent quantity of [itemId] (a menu tile's badge).
  int unsentQuantityOf(String itemId) => unsent
      .where((line) => line.itemId == itemId)
      .fold(0, (sum, line) => sum + line.quantity);

  bool get isEmpty => lines.isEmpty;

  BillTotals get bill;

  /// Whether it holds a payment: its items, discounts and split are then
  /// fixed.
  bool get holdsPayment;

  /// What is left to pay: the whole bill until it holds a payment.
  Money get leftToPay => bill.total;
}

/// A kitchen round on a table's ticket with its lines, in the ticket's
/// order.
@immutable
final class SentRound {
  const new(this.round, this.lines);

  final Round round;
  final List<OrderLine> lines;

  /// Whether [line] reads Served: it is marked so, or the kitchen finished
  /// the round.
  bool isServed(OrderLine line) =>
      line.status == LineStatus.served ||
      round.status == RoundStatus.ready ||
      round.status == RoundStatus.collected;

  /// The band reads Served once every line does.
  bool get served => lines.every(isServed);
}

/// An empty ticket with no order yet: it shows the number the first item
/// will take (its book's next, not reserved) and sends nothing.
final class DraftTicket extends Ticket {
  const new({
    required this.number,
    required this.displayNumber,
    this.note = '',
    this.member,
    this.tableId,
  });

  final int number;

  /// The number the first item will take (a table's ticket does not show
  /// it).
  @override
  final String displayNumber;

  @override
  final String note;

  @override
  final TicketMember? member;

  @override
  final String? tableId;

  @override
  List<OrderLine> get lines => const [];

  @override
  List<Round> get rounds => const [];

  @override
  BillTotals get bill => BillTotals.zero;

  @override
  bool get holdsPayment => false;

  @override
  bool operator ==(Object other) =>
      other is DraftTicket &&
      other.number == number &&
      other.displayNumber == displayNumber &&
      other.note == note &&
      other.member == member &&
      other.tableId == tableId;

  @override
  int get hashCode => Object.hash(number, displayNumber, note, member, tableId);
}

/// An order on the ticket, as its record stands.
final class OrderTicket extends Ticket {
  const new(this.order);

  final OrderDocument order;

  @override
  String get displayNumber => order.displayNumber;

  @override
  String get note => order.note;

  @override
  TicketMember? get member => TicketMember.of(order.member);

  @override
  List<OrderLine> get lines => [
    for (final line in order.lines)
      if (line.status != LineStatus.voided) line,
  ];

  @override
  List<Round> get rounds => order.rounds;

  @override
  String? get tableId => order.tableId;

  @override
  BillTotals get bill => order.bill;

  @override
  bool get holdsPayment => order.holdsPayment;

  @override
  Money get leftToPay => PaymentDraft.leftOf(order).max(Money.zero);
}

/// The ticket before the tablet knows enough to show one: no catalogue,
/// not paired, or no business day.
final class NoTicket extends Ticket {
  const new();

  @override
  String get displayNumber => '';

  @override
  String get note => '';

  @override
  TicketMember? get member => null;

  @override
  List<OrderLine> get lines => const [];

  @override
  List<Round> get rounds => const [];

  @override
  String? get tableId => null;

  @override
  BillTotals get bill => BillTotals.zero;

  @override
  bool get holdsPayment => false;
}

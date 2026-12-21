import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/value_enum.dart';

/// A status machine: [transitionTo] checks the enum's own [canTransitionTo],
/// so each machine states its rules in one switch and every machine refuses a
/// move the same way (an [IllegalTransition], `illegal_transition`).
mixin Transitions<T extends ValueEnum> on Enum implements ValueEnum {
  /// Whether this status may move to [to]. Staying put is a move too, and only
  /// a machine that lists it allows it.
  bool canTransitionTo(T to);

  /// [to], or an [IllegalTransition] when this status may not move there.
  T transitionTo(T to) {
    if (!canTransitionTo(to)) throw IllegalTransition(this, to);
    return to;
  }
}

/// An order's life. Open orders are being taken (or eaten, at a table); a
/// walk-in order can be held and resumed. Cancelled is an open order dropped
/// at the counter (no PIN); voided is an unpaid order written off after it
/// reached the kitchen (a manager's approval). A completed order is paid;
/// refunds move it on, a partial refund any number of times. Merged is a
/// table's order whose lines went to another table's order (B9): it has no
/// sale of its own.
enum OrderStatus with Transitions<OrderStatus> {
  open('open'),
  held('held'),
  completed('completed'),
  cancelled('cancelled'),
  voided('voided'),
  partiallyRefunded('partially_refunded'),
  refunded('refunded'),
  merged('merged');

  new(this.value);

  @override
  final String value;

  @override
  bool canTransitionTo(OrderStatus to) => switch (this) {
    open => const {held, completed, cancelled, voided, merged}.contains(to),
    // A held order is resumed before it is paid; one never resumed can still
    // be cancelled.
    held => const {open, cancelled}.contains(to),
    completed => const {partiallyRefunded, refunded}.contains(to),
    partiallyRefunded => const {partiallyRefunded, refunded}.contains(to),
    cancelled || voided || refunded || merged => false,
  };

  /// Whether nothing more happens to the order.
  bool get isFinal => switch (this) {
    cancelled || voided || refunded || merged => true,
    open || held || completed || partiallyRefunded => false,
  };

  /// Whether the order was paid: completed, refunded in part or whole.
  bool get isSold =>
      this == completed || this == partiallyRefunded || this == refunded;

  /// Whether the kitchen's moves apply to the order's rounds (B12a): open,
  /// held or sold. A cancelled, voided or merged order's are off the Queue.
  bool get hasKitchenRounds =>
      this != cancelled && this != voided && this != merged;
}

/// A line's life. An unsent line is deleted, not voided: it never reached the
/// kitchen. Send moves it to sent; a sent or served line is voided with a
/// reason and a manager's approval.
enum LineStatus with Transitions<LineStatus> {
  unsent('unsent'),
  sent('sent'),
  served('served'),
  voided('voided');

  new(this.value);

  @override
  final String value;

  @override
  bool canTransitionTo(LineStatus to) => switch (this) {
    unsent => to == sent,
    sent => to == served || to == voided,
    served => to == voided,
    voided => false,
  };

  /// Whether the line is on the bill: a voided line charges nothing.
  bool get isCharged => this != voided;
}

/// A table's life on the floor plan. Seated has guests and an open bill;
/// billed is the bill printed. Paying, or moving or merging the table away,
/// frees it.
enum TableStatus with Transitions<TableStatus> {
  free('free'),
  seated('seated'),
  billed('billed');

  new(this.value);

  @override
  final String value;

  @override
  bool canTransitionTo(TableStatus to) => switch (this) {
    free => to == seated,
    seated => to == billed || to == free,
    // More items after the bill was printed seat the table again.
    billed => to == seated || to == free,
  };
}

/// An outlet's business day. Closing is the end of day under way with its
/// pre-close checks passed; it goes back to open if something reopens. Closed
/// is final: the next day is a new business day.
enum BusinessDayStatus with Transitions<BusinessDayStatus> {
  notOpened('not_opened'),
  open('open'),
  closing('closing'),
  closed('closed');

  new(this.value);

  @override
  final String value;

  @override
  bool canTransitionTo(BusinessDayStatus to) => switch (this) {
    notOpened => to == open,
    open => to == closing,
    closing => to == open || to == closed,
    closed => false,
  };
}

/// A card payment on the terminal: waiting for the card, then approved, or
/// declined and retried (or another tender).
enum CardPaymentStatus with Transitions<CardPaymentStatus> {
  waiting('waiting'),
  approved('approved'),
  declined('declined');

  new(this.value);

  @override
  final String value;

  @override
  bool canTransitionTo(CardPaymentStatus to) => switch (this) {
    waiting => to == approved || to == declined,
    declined => to == waiting,
    approved => false,
  };
}

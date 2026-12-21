import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';

/// A check's part of a line as its bill says it: [weight] of the line's
/// [total] weight, over its [quantity] units. "2×", "1/2", or "1 1/2" for
/// one unit and half of another.
String shareText({
  required int quantity,
  required int weight,
  required int total,
}) {
  final whole = quantity * weight ~/ total;
  final rest = quantity * weight % total;
  if (rest == 0) return '$whole×';
  final divisor = rest.gcd(total);
  final fraction = '${rest ~/ divisor}/${total ~/ divisor}';
  return whole == 0 ? fraction : '$whole $fraction';
}

/// Where [payment] stands among the payments of [order] that still hold
/// money, from 1: the number the till calls it by.
int paymentNumberOf(OrderDocument order, Payment payment) =>
    order.payments
        .where((paid) => order.leftToRefund(paid).isPositive)
        .takeWhile((paid) => paid.id != payment.id)
        .length +
    1;

/// A split bill's display text (slice T10 call 16): the domain has none.
extension SplitWords on AppLocalizations {
  /// Part [number] of a split by [mode]: "Guest 1", "Check 2", "Payment 3".
  String partName(SplitMode mode, int number) => switch (mode) {
    SplitMode.equal => splitGuest(number),
    SplitMode.item => splitCheck(number),
    SplitMode.amount => paidPaymentNumber(number),
  };

  /// What [payment] of [order] paid: its part of the split, else
  /// "Payment 2" by its place among the payments that still hold money.
  String paymentName(OrderDocument order, Payment payment) {
    final view = SplitView.of(order);
    final part = view?.parts
        .where((part) => part.payments.any((paid) => paid.id == payment.id))
        .firstOrNull;
    if (view != null && part != null) {
      return partName(view.split.mode, part.number);
    }
    return paidPaymentNumber(paymentNumberOf(order, payment));
  }

  /// The bill's tag while [order]'s bill is split or being split; null for
  /// a whole bill.
  String? splitTag(OrderDocument order, CheckoutState state) {
    if (CheckoutStage.of(order, state) case SetUp(:final setup)) {
      return switch (setup.mode) {
        SplitMode.equal => splitTagGuests(setup.guests),
        SplitMode.item => splitTagItem,
        SplitMode.amount => splitTagAmount,
      };
    }
    return switch (order.split) {
      null => null,
      OrderSplit(mode: SplitMode.equal, :final parts) => splitTagGuests(
        parts.length,
      ),
      OrderSplit(mode: SplitMode.item, :final parts) => splitTagChecks(
        parts.length,
      ),
      OrderSplit(mode: SplitMode.amount) => splitTagAmount,
    };
  }

  /// A part's chip in the strip, for a screen reader: what it is, where it
  /// stands and its [amount]. [pick] for a due one a tap takes next.
  String partSemantics(
    String part,
    Money amount, {
    bool paid = false,
    bool now = false,
    bool pick = false,
  }) {
    final figure = formatRinggit(amount);
    if (paid) return splitPartPaid(part, figure);
    if (now) return splitPartNow(part, figure);
    if (pick) return splitPayPartNow(part, figure);
    return splitPartDue(part, figure);
  }
}

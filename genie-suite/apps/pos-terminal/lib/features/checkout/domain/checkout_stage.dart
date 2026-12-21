import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/cash_setup/domain/money_entry.dart';
import 'package:pos_terminal/features/checkout/domain/check_draft.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';

/// A split being set up and not yet sent: what each way of splitting has so
/// far. Switching ways keeps all of it.
@immutable
final class SplitSetup {
  const new({
    this.mode = SplitMode.equal,
    this.guests = minGuests,
    this.typed = const MoneyEntry.empty(),
    this.checks = const CheckDraft(),
    this.picked = const {},
  });

  static const int minGuests = SplitCalculator.minParts;
  static const int maxGuests = SplitCalculator.maxEqualParts;

  final SplitMode mode;

  /// Equally: how many guests.
  final int guests;

  /// By amount: the payment as typed so far.
  final MoneyEntry typed;

  /// By item: the checks, and the units ticked to move.
  final CheckDraft checks;
  final Set<UnitId> picked;

  SplitSetup copyWith({
    SplitMode? mode,
    int? guests,
    MoneyEntry? typed,
    CheckDraft? checks,
    Set<UnitId>? picked,
  }) => SplitSetup(
    mode: mode ?? this.mode,
    guests: guests ?? this.guests,
    typed: typed ?? this.typed,
    checks: checks ?? this.checks,
    picked: picked ?? this.picked,
  );
}

/// What the console is taking now: part `number` of `count`, or with a null
/// `number` the rest as one payment. By amount `count` is 0, its parts
/// being the payments, and `partId` null.
typedef PayTarget = ({
  SplitMode mode,
  int? number,
  int count,
  String? partId,
  Money amount,
});

/// What Checkout's console shows (slice T10 call 2). The stored split and
/// its payments decide, with what the controller has typed on top: so
/// leaving, a restart and another till's change all open the same stage.
@immutable
sealed class CheckoutStage {
  const new();

  static CheckoutStage of(OrderDocument order, CheckoutState state) {
    final held = order.holdsPayment;
    final left = PaymentDraft.leftOf(order);
    if (held && order.status == OrderStatus.open && !left.isPositive) {
      return const Settled();
    }

    final view = SplitView.of(order);
    if (view != null && state.rest && view.canPayRest) {
      return PayPart((
        mode: view.split.mode,
        number: null,
        count: view.parts.length,
        partId: null,
        amount: view.left,
      ));
    }

    // A set-up gives way to a payment: the split is fixed then.
    if (state.setup case final setup? when !held) return SetUp(setup);
    if (view == null) return const WholeBill();

    if (view.split.mode == SplitMode.amount) {
      final number = view.parts.length + 1;
      // More than is left now (another till took some): typed again.
      if (state.amount case final amount? when amount <= view.left) {
        return PayPart((
          mode: SplitMode.amount,
          number: number,
          count: 0,
          partId: null,
          amount: amount,
        ));
      }
      return held
          ? EnterAmount(number: number, left: view.left)
          : const SetUp(SplitSetup(mode: SplitMode.amount));
    }

    final next = view.next(state.check);
    return next == null
        ? const WholeBill()
        : PayPart((
            mode: view.split.mode,
            number: next.number,
            count: view.parts.length,
            partId: next.partId,
            amount: next.left,
          ));
  }

  /// Who is paying, to tell whether two stages take the same one's money;
  /// null while none is being taken. By amount it is the same payer also when
  /// the payments before are renumbered.
  Object? get payer => switch (this) {
    WholeBill() => WholeBill,
    PayPart(:final target) => target.partId ?? target.mode,
    SetUp() || EnterAmount() || Settled() => null,
  };
}

/// The whole bill, or what is left of it, in one payment (T6).
final class WholeBill extends CheckoutStage {
  const new();
}

/// The split is being set up.
final class SetUp extends CheckoutStage {
  const new(this.setup);

  final SplitSetup setup;
}

/// [target] is being paid.
final class PayPart extends CheckoutStage {
  const new(this.target);

  final PayTarget target;
}

/// By amount, with money held: payment [number]'s amount is typed, at most
/// what is [left].
final class EnterAmount extends CheckoutStage {
  const new({required this.number, required this.left});

  final int number;
  final Money left;
}

/// Paid in full but still open: two tills each took a part, so neither
/// completed it.
final class Settled extends CheckoutStage {
  const new();
}

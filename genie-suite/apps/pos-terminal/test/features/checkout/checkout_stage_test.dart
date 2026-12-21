import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';

import 'support/orders.dart';

String _pay(int n) => '0193b000-0000-7000-8000-00000000d00$n';

/// What the console shows (slice T10 call 2's table), from the order and
/// what is typed.
void main() {
  OrderDocument order({
    List<int>? parts,
    String mode = 'equal',
    List<Map<String, Object?>> payments = const [],
    List<Map<String, Object?>> refunds = const [],
    String status = 'open',
  }) => orderOf(
    total: 10727,
    split: parts == null ? null : splitJson(parts, mode: mode),
    payments: payments,
    refunds: refunds,
    status: status,
  );

  const halves = [5363, 5364];
  final firstPaid = [
    paymentJson(id: _pay(1), amount: 5363, partId: partIdOf(1)),
  ];

  CheckoutStage stage(
    OrderDocument order, [
    CheckoutState state = const CheckoutState(),
  ]) => CheckoutStage.of(order, state);

  PayTarget target(CheckoutStage stage) => (stage as PayPart).target;

  group('WholeBill', () {
    test('no split and no set-up', () {
      expect(stage(order()), isA<WholeBill>());
    });

    test('money held with no split: the rest of the bill, as T6', () {
      expect(
        stage(order(payments: [paymentJson(id: _pay(1), amount: 1000)])),
        isA<WholeBill>(),
      );
    });

    test('"pay rest as one" and a picked check mean nothing with no split', () {
      expect(
        stage(
          order(payments: [paymentJson(id: _pay(1), amount: 1000)]),
          CheckoutState(rest: true, check: partIdOf(1)),
        ),
        isA<WholeBill>(),
      );
    });
  });

  group('SetUp', () {
    const open = CheckoutState(setup: SplitSetup(guests: 4));

    test('a set-up open, with a split stored or not', () {
      expect((stage(order(), open) as SetUp).setup.guests, 4);
      expect(stage(order(parts: halves), open), isA<SetUp>());
    });

    test('by amount with nothing paid and no amount chosen', () {
      final shown = stage(order(parts: const [], mode: 'amount'));
      expect((shown as SetUp).setup.mode, SplitMode.amount);
      expect(shown.setup.typed.isEmpty, isTrue);
    });

    test('not once money is held', () {
      expect(
        stage(order(parts: halves, payments: firstPaid), open),
        isA<PayPart>(),
      );
    });
  });

  group('PayPart', () {
    test('the first unpaid part, or the one picked', () {
      expect(target(stage(order(parts: halves))), (
        mode: SplitMode.equal,
        number: 1,
        count: 2,
        partId: partIdOf(1),
        amount: const Money.sen(5363),
      ));
      expect(
        target(stage(order(parts: halves), CheckoutState(check: partIdOf(2))))
            .number,
        2,
      );
    });

    test('the next one once the first is paid, and the first again once its '
        'payment is refunded', () {
      final paid = order(parts: halves, payments: firstPaid);
      expect(target(stage(paid)).number, 2);
      expect(target(stage(paid)).amount, const Money.sen(5364));
      final refunded = order(
        parts: halves,
        payments: firstPaid,
        refunds: [
          paymentRefundJson(
            id: '0193b000-0000-7000-8000-00000000e001',
            paymentId: _pay(1),
            amount: 5363,
          ),
        ],
      );
      expect(target(stage(refunded)).number, 1);
    });

    test('a check says it is one', () {
      final shown = stage(order(parts: halves, mode: 'item'));
      expect(target(shown).mode, SplitMode.item);
    });

    test('"pay rest as one": all that is left, with no part', () {
      const rest = CheckoutState(rest: true);
      expect(
        target(
          stage(
            order(
              parts: [3575, 3575, 3577],
              payments: [
                paymentJson(id: _pay(1), amount: 3575, partId: partIdOf(1)),
              ],
            ),
            rest,
          ),
        ),
        (
          mode: SplitMode.equal,
          number: null,
          count: 3,
          partId: null,
          amount: const Money.sen(7152),
        ),
      );
      // With nothing paid there is no rest: the parts are paid.
      expect(target(stage(order(parts: halves), rest)).number, 1);
      // Nor with one part left: that part is paid.
      expect(
        target(stage(order(parts: halves, payments: firstPaid), rest)).number,
        2,
      );
    });

    test('whose turn it is: another part, or the bill split, is another '
        'payer; by amount it stays the one who chose', () {
      final first = stage(order(parts: halves));
      final second = stage(order(parts: halves, payments: firstPaid));
      expect(first.payer, partIdOf(1));
      expect(second.payer, partIdOf(2));
      expect(stage(order()).payer, isNotNull);
      expect(stage(order()).payer, isNot(first.payer));

      const chosen = CheckoutState(amount: Money.sen(5000));
      OrderDocument byAmount(int paid) => order(
        parts: const [],
        mode: 'amount',
        payments: [
          for (var n = 1; n <= paid; n++)
            paymentJson(id: _pay(n), amount: 1000),
        ],
      );
      expect(
        stage(byAmount(1), chosen).payer,
        stage(byAmount(2), chosen).payer,
      );
      expect(stage(byAmount(1)).payer, isNull);
    });

    test('by amount with an amount chosen, numbered after those held', () {
      const chosen = CheckoutState(amount: Money.sen(5000));
      final none = order(parts: const [], mode: 'amount');
      expect(target(stage(none, chosen)), (
        mode: SplitMode.amount,
        number: 1,
        count: 0,
        partId: null,
        amount: const Money.sen(5000),
      ));
      final one = order(
        parts: const [],
        mode: 'amount',
        payments: [paymentJson(id: _pay(1), amount: 2000)],
      );
      expect(target(stage(one, chosen)).number, 2);
    });
  });

  group('EnterAmount', () {
    test('by amount with money held and no amount chosen', () {
      final shown = stage(
        order(
          parts: const [],
          mode: 'amount',
          payments: [paymentJson(id: _pay(1), amount: 2000)],
        ),
      );
      expect((shown as EnterAmount).number, 2);
      expect(shown.left, const Money.sen(8727));
    });

    test('an amount over what is left now is typed again', () {
      final shown = stage(
        order(
          parts: const [],
          mode: 'amount',
          payments: [paymentJson(id: _pay(1), amount: 8000)],
        ),
        const CheckoutState(amount: Money.sen(5000)),
      );
      expect(shown, isA<EnterAmount>());
    });
  });

  group('Settled', () {
    final both = [
      ...firstPaid,
      paymentJson(id: _pay(2), amount: 5364, partId: partIdOf(2)),
    ];

    test('every part paid and the order still open, whatever is typed', () {
      final paid = order(parts: halves, payments: both);
      expect(stage(paid), isA<Settled>());
      expect(
        stage(paid, const CheckoutState(rest: true, setup: SplitSetup())),
        isA<Settled>(),
      );
    });

    test('paid over, or with no split', () {
      expect(
        stage(order(payments: [paymentJson(id: _pay(1), amount: 12000)])),
        isA<Settled>(),
      );
    });

    test('not once the order is completed', () {
      expect(
        stage(order(parts: halves, payments: both, status: 'completed')),
        isA<WholeBill>(),
      );
    });
  });
}

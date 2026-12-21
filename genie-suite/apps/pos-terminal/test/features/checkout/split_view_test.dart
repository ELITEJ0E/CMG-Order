import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';

import 'support/orders.dart';

String _pay(int n) => '0193b000-0000-7000-8000-00000000d00$n';
String _refund(int n) => '0193b000-0000-7000-8000-00000000e00$n';

/// What the stored split's parts owe (slice T10 call 7).
void main() {
  OrderDocument order({
    List<int> parts = const [5363, 5364],
    String mode = 'equal',
    List<Map<String, Object?>> payments = const [],
    List<Map<String, Object?>> refunds = const [],
  }) => orderOf(
    total: 10727,
    split: splitJson(parts, mode: mode),
    payments: payments,
    refunds: refunds,
  );

  List<int> lefts(SplitView view) => [
    for (final part in view.parts) part.left.sen,
  ];

  test('an order with no split has no view', () {
    expect(SplitView.of(orderOf()), isNull);
  });

  test('nothing paid: each part owes its amount, the first is next', () {
    final view = SplitView.of(order())!;
    expect([for (final part in view.parts) part.number], [1, 2]);
    expect(lefts(view), [5363, 5364]);
    expect(view.left, const Money.sen(10727));
    expect(view.unpaid, 2);
    expect(view.next()!.number, 1);
    expect(view.next(partIdOf(2))!.number, 2);
    expect(view.next('gone')!.number, 1);
  });

  test('a paid part keeps its payment and the next is the unpaid one', () {
    final view = SplitView.of(
      order(
        payments: [paymentJson(id: _pay(1), amount: 5363, partId: partIdOf(1))],
      ),
    )!;
    final [first, second] = view.parts;
    expect(first.paid, isTrue);
    expect(first.payments.single.id, _pay(1));
    expect(second.paid, isFalse);
    expect(second.payments, isEmpty);
    expect(view.unpaid, 1);
    // Its own part picked, but it is paid.
    expect(view.next(partIdOf(1))!.number, 2);
    expect(view.part(partIdOf(2))!.left, const Money.sen(5364));
    expect(view.part('gone'), isNull);
  });

  test('a refunded part is unpaid again, its payment gone', () {
    final view = SplitView.of(
      order(
        payments: [paymentJson(id: _pay(1), amount: 5363, partId: partIdOf(1))],
        refunds: [
          paymentRefundJson(id: _refund(1), paymentId: _pay(1), amount: 5363),
        ],
      ),
    )!;
    expect(lefts(view), [5363, 5364]);
    expect(view.parts.first.payments, isEmpty);
    expect(view.next()!.number, 1);
  });

  test('the rest can be paid as one once a guest paid and two are left, of an '
      'equal split only', () {
    bool canPayRest(String mode, int paid, {bool refunded = false}) =>
        SplitView.of(
          order(
            parts: [3575, 3575, 3577],
            mode: mode,
            payments: [
              for (var n = 1; n <= paid; n++)
                paymentJson(id: _pay(n), amount: 3575, partId: partIdOf(n)),
            ],
            refunds: [
              if (refunded)
                paymentRefundJson(
                  id: _refund(1),
                  paymentId: _pay(1),
                  amount: 3575,
                ),
            ],
          ),
        )!.canPayRest;

    expect(canPayRest('equal', 0), isFalse);
    expect(canPayRest('equal', 1), isTrue);
    expect(canPayRest('equal', 2), isFalse);
    expect(canPayRest('equal', 1, refunded: true), isFalse);
    expect(canPayRest('equal', 2, refunded: true), isTrue);
    expect(canPayRest('item', 1), isFalse);
  });

  test('a payment with no part lowers what the next part owes', () {
    final view = SplitView.of(
      order(payments: [paymentJson(id: _pay(1), amount: 6000)]),
    )!;
    expect(view.left, const Money.sen(4727));
    expect(lefts(view), [4727, 4727]);
  });

  test('a part overpaid elsewhere owes nothing, never less', () {
    final view = SplitView.of(
      order(
        payments: [
          paymentJson(id: _pay(1), amount: 5363, partId: partIdOf(1)),
          paymentJson(id: _pay(2), amount: 5363, partId: partIdOf(1)),
        ],
      ),
    )!;
    expect(lefts(view), [0, 1]);
    expect(view.parts.first.payments, hasLength(2));
    expect(view.next()!.left, const Money.sen(1));
  });

  test('paid over the bill: nothing is left, never less than zero', () {
    final view = SplitView.of(
      order(payments: [paymentJson(id: _pay(1), amount: 12000)]),
    )!;
    expect(view.left, Money.zero);
    expect(view.unpaid, 0);
    expect(view.next(), isNull);
  });

  test('by amount, a part is each payment that still holds money', () {
    final view = SplitView.of(
      order(
        parts: const [],
        mode: 'amount',
        payments: [
          paymentJson(id: _pay(1), amount: 2000),
          paymentJson(id: _pay(2), amount: 3000),
          paymentJson(id: _pay(3), amount: 1000),
        ],
        refunds: [
          paymentRefundJson(id: _refund(1), paymentId: _pay(1), amount: 2000),
          paymentRefundJson(id: _refund(2), paymentId: _pay(2), amount: 500),
        ],
      ),
    )!;
    expect(
      [
        for (final part in view.parts)
          (part.number, part.partId, part.amount.sen, part.paid),
      ],
      [(1, null, 2500, true), (2, null, 1000, true)],
    );
    expect(view.left, const Money.sen(7227));
    expect(view.unpaid, 0);
    expect(view.next(), isNull);
  });
}

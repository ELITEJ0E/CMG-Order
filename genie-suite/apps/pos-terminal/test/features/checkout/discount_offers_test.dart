import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/discount_offers.dart';

import '../../helpers/catalog_fixtures.dart';
import 'support/orders.dart';

void main() {
  final catalog = hungryHouseCatalog();
  String categoryId(String name) =>
      catalog.resource.categories.firstWhere((c) => c.name == name).id;
  String discountId(String code) =>
      catalog.resource.discounts.firstWhere((d) => d.code == code).id;

  final combos = categoryId('Combo Meals');
  final burgers = categoryId('Burgers');
  // Thursday 10 December 2026, 14:31 in Kuala Lumpur.
  final thursday = DateTime.utc(2026, 12, 10, 6, 31);

  DiscountOffers offersOn(
    OrderDocument order, {
    DateTime? now,
    Set<Permission> holds = const {},
    Catalog? from,
  }) => DiscountOffers.of(
    catalog: from ?? catalog,
    order: order,
    now: now ?? thursday,
    timezone: 'Asia/Kuala_Lumpur',
    holds: holds.contains,
  );

  DiscountOffer offer(DiscountOffers offers, String code) =>
      offers.all.firstWhere((o) => o.discount.code == code);

  final comboLine = lineJson(
    id: '0193b000-0000-7000-8000-00000000b001',
    categoryId: combos,
  );

  test('bill and item discounts apart, in the catalogue order', () {
    final offers = offersOn(orderOf(lines: [comboLine]));
    expect(
      [for (final o in offers.bill) o.discount.code],
      ['SENIOR-10', 'MALL-TENANT-15', 'SERVICE-RECOVERY-5'],
    );
    expect(
      [for (final o in offers.item) o.discount.code],
      ['STUDENT-COMBO-5', 'BURGER-TUESDAY-20'],
    );
  });

  test('ready: a bill discount, and an item discount with a free line', () {
    final offers = offersOn(orderOf(lines: [comboLine]));
    expect(offer(offers, 'SENIOR-10').state, OfferState.ready);
    final student = offer(offers, 'STUDENT-COMBO-5');
    expect(student.state, OfferState.ready);
    expect(student.lineId, comboLine['id']);
  });

  test('not offered today in the outlet\'s zone: "Only on Tuesdays"', () {
    final order = orderOf(
      lines: [
        lineJson(
          id: '0193b000-0000-7000-8000-00000000b002',
          categoryId: burgers,
        ),
      ],
    );
    final burgerTuesday = offer(offersOn(order), 'BURGER-TUESDAY-20');
    expect(burgerTuesday.state, OfferState.lockedDay);
    expect(burgerTuesday.days, [2]);
    expect(burgerTuesday.canApply, isFalse);

    // 16:30 UTC Monday is Tuesday 00:30 in Kuala Lumpur.
    final tuesday = offersOn(order, now: DateTime.utc(2026, 12, 7, 16, 30));
    expect(offer(tuesday, 'BURGER-TUESDAY-20').state, OfferState.ready);
  });

  test('an item discount with no free line of its category is locked', () {
    final offers = offersOn(orderOf());
    final student = offer(offers, 'STUDENT-COMBO-5');
    expect(student.state, OfferState.lockedNoItem);
    expect(student.categoryName, 'Combo Meals');

    final taken = offersOn(
      orderOf(
        lines: [
          lineJson(
            id: '0193b000-0000-7000-8000-00000000b001',
            categoryId: combos,
            discountId: discountId('MALL-TENANT-15'),
          ),
        ],
      ),
    );
    expect(offer(taken, 'STUDENT-COMBO-5').state, OfferState.lockedNoItem);
  });

  test('applied: Remove, a chip, and the savings', () {
    final senior = discountId('SENIOR-10');
    final offers = offersOn(
      orderOf(
        lines: [comboLine],
        discount: 258,
        discounts: [
          {
            'discount_id': senior,
            'code': 'SENIOR-10',
            'name': 'Senior Citizen 10%',
            'level': 'bill',
            'percent_bp': 1000,
            'amount': null,
            'cap': 2000,
            'category_id': null,
            'taken': 258,
            'line_id': null,
          },
        ],
      ),
    );
    final applied = offer(offers, 'SENIOR-10');
    expect(applied.state, OfferState.applied);
    expect(applied.canRemove, isTrue);
    expect([for (final o in offers.applied) o.id], [senior]);
    expect(offers.savings, const Money.sen(258));
  });

  test('approval: needed by a cashier, not by a manager', () {
    final order = orderOf(lines: [comboLine]);
    final cashier = offer(offersOn(order), 'SERVICE-RECOVERY-5');
    expect(cashier.permission, Permission.applyManagerDiscount);
    expect(cashier.needsApproval, isTrue);
    final manager = offer(
      offersOn(order, holds: {Permission.applyManagerDiscount}),
      'SERVICE-RECOVERY-5',
    );
    expect(manager.needsApproval, isFalse);
    expect(offer(offersOn(order), 'SENIOR-10').needsApproval, isFalse);
  });

  test('after a payment the bill is fixed: nothing applies or comes off', () {
    final offers = offersOn(
      orderOf(
        lines: [comboLine],
        payments: [
          paymentJson(id: '0193b000-0000-7000-8000-00000000d009', amount: 1000),
        ],
      ),
    );
    expect(offers.all.every((o) => o.fixed), isTrue);
    expect(offer(offers, 'SENIOR-10').canApply, isFalse);
  });
}

import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// Where a discount stands on the order, for its row on the Discounts sheet.
enum OfferState {
  /// Can be applied now (Apply).
  ready,

  /// On the order (Remove, and a chip).
  applied,

  /// Not offered on the outlet's day today ("Only on Tuesdays").
  lockedDay,

  /// An item discount with no free line of its category on the order.
  lockedNoItem,
}

/// One catalogue discount as the sheet shows it.
@immutable
class DiscountOffer {
  const new({
    required this.discount,
    required this.state,
    required this.fixed,
    this.permission,
    this.needsApproval = false,
    this.categoryName,
    this.lineId,
  });

  final api.CatalogDiscountResource discount;
  final OfferState state;

  /// The bill holds a payment: Apply and Remove are off
  /// (`order_has_payment`).
  final bool fixed;

  /// The permission applying it needs, if any.
  final Permission? permission;

  /// Whether applying it asks a manager: it needs [permission] and the
  /// staff member signed in doesn't hold it.
  final bool needsApproval;

  /// For [OfferState.lockedNoItem]: the category's name.
  final String? categoryName;

  /// For a ready item discount: the line it takes, the first of its
  /// category with no discount, in ticket order.
  final String? lineId;

  String get id => discount.id;

  bool get isBill => discount.level.toJson() == DiscountLevel.bill.value;

  /// For [OfferState.lockedDay]: the ISO days it is offered (1 Monday).
  List<int> get days => discount.days ?? const [];

  bool get canApply => state == OfferState.ready && !fixed;

  bool get canRemove => state == OfferState.applied && !fixed;
}

/// The Discounts sheet's rows for an order: each catalogue discount in
/// catalogue order, bill discounts and item discounts apart.
@immutable
class DiscountOffers {
  const new({required this.bill, required this.item, required this.savings});

  /// Works out each discount's state on [order] at [now] in the outlet's
  /// [timezone] (the day a discount is offered on is the outlet's, as the
  /// reducer reads it), for a staff member holding the permissions [holds]
  /// says.
  factory of({
    required Catalog catalog,
    required OrderDocument order,
    required DateTime now,
    required String timezone,
    required bool Function(Permission permission) holds,
  }) {
    final day = OutletTime.weekday(now, timezone);
    final categories = {
      for (final category in catalog.resource.categories)
        category.id: category.name,
    };
    final fixed = order.holdsPayment;

    DiscountOffer offer(api.CatalogDiscountResource discount) {
      final permission = switch (discount.requiresPermission) {
        final api.Permission required => Permission.values.tryByValue(
          required.toJson(),
        ),
        null => null,
      };
      final needsApproval = permission != null && !holds(permission);
      DiscountOffer as(OfferState state, {String? lineId}) => DiscountOffer(
        discount: discount,
        state: state,
        fixed: fixed,
        permission: permission,
        needsApproval: needsApproval,
        categoryName: categories[discount.categoryId],
        lineId: lineId,
      );

      if (order.discount(discount.id) != null) return as(OfferState.applied);
      final days = discount.days ?? const <int>[];
      if (days.isNotEmpty && !days.contains(day)) {
        return as(OfferState.lockedDay);
      }
      if (discount.level.toJson() == DiscountLevel.bill.value) {
        return as(OfferState.ready);
      }
      final line = freeLineFor(order, discount.categoryId);
      return line == null
          ? as(OfferState.lockedNoItem)
          : as(OfferState.ready, lineId: line.id);
    }

    final offers = [
      for (final discount in catalog.resource.discounts) offer(discount),
    ];
    return DiscountOffers(
      bill: [
        for (final each in offers)
          if (each.isBill) each,
      ],
      item: [
        for (final each in offers)
          if (!each.isBill) each,
      ],
      savings: order.bill.discount,
    );
  }

  final List<DiscountOffer> bill;
  final List<DiscountOffer> item;

  /// What the discounts on the order take off its bill.
  final Money savings;

  List<DiscountOffer> get all => [...bill, ...item];

  /// The discounts on the order, in the sheet's order (the chips).
  List<DiscountOffer> get applied => [
    for (final each in all)
      if (each.state == OfferState.applied) each,
  ];

  /// The first line, in ticket order, of [categoryId] that no discount has
  /// and that is not voided: the one an item discount takes.
  static OrderLine? freeLineFor(OrderDocument order, String? categoryId) {
    for (final line in order.lines) {
      if (line.categoryId == categoryId &&
          line.discountId == null &&
          line.status != LineStatus.voided) {
        return line;
      }
    }
    return null;
  }
}

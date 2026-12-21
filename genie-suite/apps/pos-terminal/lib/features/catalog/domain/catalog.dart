import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/checkout/domain/tender_options.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// The outlet's catalogue as the device last fetched it (`GET /catalog`):
/// the served document ([resource]) and what the reducers and the screens
/// need of it. Read-only: the catalogue is replaced whole on each change.
@immutable
class Catalog {
  new({
    required this.resource,
    required this.fetchedAt,
    required this.checkedAt,
  }) : _items = {for (final item in resource.items) item.id: item},
       _groups = {for (final group in resource.modifierGroups) group.id: group},
       _discounts = {
         for (final discount in resource.discounts) discount.id: discount,
       };

  /// The stored catalogue, or null when its document cannot be read (one
  /// the pinned client does not know): the app then works as with none.
  static Catalog? tryFromRow(StoredCatalog row) {
    try {
      return Catalog(
        resource: api.CatalogResource.fromJson(
          jsonDecode(row.document) as Map<String, Object?>,
        ),
        fetchedAt: row.fetchedAt,
        checkedAt: row.checkedAt,
      );
      // The generated models throw TypeError and ArgumentError on JSON
      // outside the contract.
      // ignore: avoid_catching_errors
    } on TypeError {
      return null;
      // As above.
      // ignore: avoid_catching_errors
    } on ArgumentError {
      return null;
    } on FormatException {
      return null;
    }
  }

  final api.CatalogResource resource;

  /// When it was last fetched, and when the server last said it is current.
  final DateTime fetchedAt;
  final DateTime checkedAt;

  final Map<String, api.CatalogItemResource> _items;
  final Map<String, api.CatalogModifierGroupResource> _groups;
  final Map<String, api.CatalogDiscountResource> _discounts;

  /// The catalogue's version: the change feed's `catalog_version`.
  String get version => resource.version;

  /// When the menu was last known current: the later of [fetchedAt] and
  /// [checkedAt] (g14's "Synced 2:10 pm").
  DateTime get syncedAt => checkedAt.isAfter(fetchedAt) ? checkedAt : fetchedAt;

  api.CatalogSettingsResource get settings => resource.settings;

  /// The outlet's service charge and tax, for [BillCalculator].
  Charges get charges => Charges(
    serviceChargeRate: Rate.basisPoints(settings.serviceChargeBp),
    serviceChargeOnTakeaway: settings.serviceChargeOnTakeaway,
    taxRate: Rate.basisPoints(settings.taxBp),
    taxOnTakeaway: settings.taxOnTakeaway,
  );

  /// The settings the order reducer reads, in the outlet's [timezone].
  OutletSettings outletSettings(String timezone) => OutletSettings(
    charges: charges,
    orderNumberPrefix: settings.orderNumberPrefix,
    cashRounding: settings.cashRounding,
    timezone: timezone,
  );

  /// The items, in the catalogue's order.
  List<api.CatalogItemResource> get items => resource.items;

  api.CatalogItemResource? item(String id) => _items[id];

  api.CatalogModifierGroupResource? modifierGroup(String id) => _groups[id];

  /// [item]'s modifier groups as the rules read them, in the item's order:
  /// each required when the item's link says so. A link to a group the
  /// catalogue lacks is left out.
  List<ModifierGroup> modifierGroups(api.CatalogItemResource item) => [
    for (final link in item.modifierGroups)
      if (_groups[link.modifierGroupId] case final group?)
        ModifierGroup(
          id: group.id,
          min: group.min,
          max: group.max,
          isRequired: link.required2,
          options: [
            for (final option in group.options)
              ModifierOption(
                id: option.id,
                price: Money.sen(option.price),
                takesQuantity: option.takesQuantity,
              ),
          ],
        ),
  ];

  api.CatalogDiscountResource? discount(String id) => _discounts[id];

  /// The reasons of [kind] (voids, refunds, drawer actions…), in order.
  List<api.CatalogReasonResource> reasons(api.ReasonKind kind) => [
    for (final reason in resource.reasons)
      if (reason.kind == kind) reason,
  ];

  /// The card types and e-wallets the record forms offer as tiles, each
  /// list in the catalogue's order (`label` the option's `name`). An option
  /// of a tender this app does not know is left out.
  TenderOptions get tenderOptions => TenderOptions(
    cardTypes: _tenderOptionsOf(api.CatalogTenderOptionResourceTender.card),
    eWalletProviders: _tenderOptionsOf(
      api.CatalogTenderOptionResourceTender.ewallet,
    ),
  );

  List<TenderOption> _tenderOptionsOf(
    api.CatalogTenderOptionResourceTender tender,
  ) => [
    for (final option in resource.tenderOptions)
      if (option.tender == tender)
        TenderOption(code: option.code, label: option.name),
  ];

  /// The tender options as the reducers check a payment's provider from this
  /// copy: the catalogue lists only those the outlet offers, each active.
  List<CatalogTenderOption> reducerTenderOptions() => [
    for (final option in resource.tenderOptions)
      if (Tender.values.tryByValue(option.tender.toJson()) case final tender?)
        CatalogTenderOption(
          code: option.code,
          tender: tender,
          name: option.name,
        ),
  ];

  /// The items as the reducers check a line sold from this copy: each
  /// served item is active, and [CatalogItem.available] is whether the POS
  /// sells it.
  List<CatalogItem> reducerItems() => [
    for (final item in resource.items)
      CatalogItem(
        id: item.id,
        price: Money.sen(item.price),
        modifierGroups: modifierGroups(item),
        available: item.availability.pos,
      ),
  ];

  /// The floor plan: the outlet's areas in order, each with its active
  /// tables in order.
  List<api.CatalogAreaResource> get areas => resource.areas;

  /// The floor plan's version, which a floor save is checked against.
  String get floorVersion => resource.floorVersion;

  /// The table [id] and its area, or null when no area has it (taken off
  /// the floor, or deactivated).
  ({api.CatalogAreaResource area, api.CatalogTableResource table})? table(
    String id,
  ) {
    for (final area in resource.areas) {
      for (final table in area.tables) {
        if (table.id == id) return (area: area, table: table);
      }
    }
    return null;
  }

  /// The tables as the reducers check a seat or a move from this copy:
  /// every table of every area, each active (`GET catalog` lists active
  /// tables only).
  List<FloorTable> reducerTables() => [
    for (final area in resource.areas)
      for (final table in area.tables)
        FloorTable(
          id: table.id,
          name: table.name,
          seats: table.seats,
          active: true,
        ),
  ];

  /// Discount [id] as the reducers read it ([reducerDiscounts]), or null.
  CatalogDiscount? reducerDiscount(String id) =>
      reducerDiscounts().where((discount) => discount.id == id).firstOrNull;

  /// The discounts as the reducers check one applied from this copy.
  List<CatalogDiscount> reducerDiscounts() => [
    for (final discount in resource.discounts)
      if (DiscountLevel.values.tryByValue(discount.level.toJson())
          case final level?)
        CatalogDiscount(
          id: discount.id,
          terms: DiscountTerms(
            level: level,
            rate: discount.percentBp == null
                ? null
                : Rate.basisPoints(discount.percentBp!),
            amount: discount.amount == null
                ? null
                : Money.sen(discount.amount!),
            cap: discount.cap == null ? null : Money.sen(discount.cap!),
            categoryId: discount.categoryId,
          ),
          requiresPermission: switch (discount.requiresPermission) {
            final api.Permission permission => Permission.values.tryByValue(
              permission.toJson(),
            ),
            null => null,
          },
          days: discount.days ?? const [],
        ),
  ];
}

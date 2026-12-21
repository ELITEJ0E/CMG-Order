import 'dart:convert';
import 'dart:io';

import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import 'staff_fixtures.dart';

/// Staff with UUIDs, as the sync envelope wants (`staff_id` is a UUID): the
/// fixtures' `stf-…` ids are not.
const cashierId = '0193a5c0-0000-7000-8000-000000000001';
const managerId = '0193a5c0-0000-7000-8000-000000000002';

/// The sync tests' outlet staff, as `GET /staff` and the catalogue list it:
/// a cashier and an outlet manager (PIN 098098).
List<Map<String, Object?>> syncStaffJson() => [
  {
    'id': cashierId,
    'code': 'HH-0142',
    'name': 'Aisyah Rahman',
    'short_name': 'Aisyah R.',
    'role': 'cashier',
    'permissions': <String>[],
    'pin_hash': aisyah.pinHash,
    'pin_changed_at': '2026-11-01T00:00:00Z',
  },
  {
    'id': managerId,
    'code': 'HH-0098',
    'name': 'Faizal Rahman',
    'short_name': 'Faizal R.',
    'role': 'outlet_manager',
    'permissions': managerPermissions,
    'pin_hash': faizal.pinHash,
    'pin_changed_at': '2026-11-01T00:00:00Z',
  },
];

const nasiLemakId = '0193a5c0-0000-7000-8000-0000000000a1';
const tehTarikId = '0193a5c0-0000-7000-8000-0000000000a2';
const riceCategoryId = '0193a5c0-0000-7000-8000-0000000000c1';
const spiceGroupId = '0193a5c0-0000-7000-8000-0000000000d1';
const mildOptionId = '0193a5c0-0000-7000-8000-0000000000e1';
const hotOptionId = '0193a5c0-0000-7000-8000-0000000000e2';
const visaOptionId = '0193a5c0-0000-7000-8000-0000000000f1';
const grabPayOptionId = '0193a5c0-0000-7000-8000-0000000000f2';

/// A small catalogue of the dev outlet (`GET /catalog`): Nasi Lemak (RM
/// 12.90, spice level defaulting to mild) and Teh Tarik (RM 4.50), 10%
/// service charge on dine-in, 6% tax; Visa and GrabPay as tender options.
Map<String, Object?> catalogJson({String version = 'v1'}) => {
  'version': version,
  'outlet': {
    'id': '0193a5c0-0000-7000-8000-0000000000b1',
    'code': 'MVM',
    'name': 'Mid Valley Megamall',
    'timezone': 'Asia/Kuala_Lumpur',
  },
  'settings': {
    'service_charge_bp': 1000,
    'service_charge_on_takeaway': false,
    'tax_bp': 600,
    'tax_on_takeaway': true,
    'cash_rounding': true,
    'company_name': 'Hungry House Sdn Bhd',
    'sst_registration_no': null,
    'receipt_header': null,
    'receipt_footer': null,
    'customer_display_theme': 'hungry_house',
    'order_number_prefix': 'T',
  },
  'categories': [
    {'id': riceCategoryId, 'code': 'RICE', 'name': 'Rice', 'group': null},
  ],
  'items': [
    _item(
      nasiLemakId,
      'NL01',
      'Nasi Lemak',
      1290,
      groups: [
        {
          'modifier_group_id': spiceGroupId,
          'required': false,
          'defaults': [
            {'option_id': mildOptionId, 'quantity': 1},
          ],
        },
      ],
    ),
    _item(tehTarikId, 'TT01', 'Teh Tarik', 450),
  ],
  'modifier_groups': [
    {
      'id': spiceGroupId,
      'code': 'SPICE',
      'name': 'Spice',
      'full_name': 'Spice level',
      'min': 0,
      'max': 1,
      'slot': 1,
      'takeaway_only': false,
      'options': [
        _option(mildOptionId, 'MILD', 'Mild', 0, isDefault: true),
        _option(hotOptionId, 'HOT', 'Extra hot', 50),
      ],
    },
  ],
  'discounts': <Object?>[],
  'reasons': <Object?>[],
  'tender_options': [
    {'id': visaOptionId, 'code': 'visa', 'tender': 'card', 'name': 'Visa'},
    {
      'id': grabPayOptionId,
      'code': 'grabpay',
      'tender': 'ewallet',
      'name': 'GrabPay',
    },
  ],
  // The SHA-256 of `[]`, as the backend's `TerminalCatalog::floorVersion`.
  'floor_version':
      '4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945',
  'areas': <Object?>[],
  'staff': syncStaffJson(),
};

/// [catalogJson] as the app keeps it.
Catalog testCatalog({DateTime? syncedAt}) {
  final at = syncedAt ?? DateTime(2026, 12, 10, 14, 10);
  return Catalog(
    resource: api.CatalogResource.fromJson(catalogJson()),
    fetchedAt: at,
    checkedAt: at,
  );
}

Map<String, Object?> _item(
  String id,
  String code,
  String name,
  int price, {
  List<Map<String, Object?>> groups = const [],
}) => {
  'id': id,
  'code': code,
  'category_id': riceCategoryId,
  'name': name,
  'subcategory': null,
  'description': null,
  'image_url': null,
  'price': price,
  'size': null,
  'station': null,
  'daypart': {'name': 'All day', 'starts': '00:00', 'ends': '23:59'},
  'badge': null,
  'combo_contents': null,
  'modifier_groups': groups,
  'availability': {
    'pos': true,
    'kiosk': true,
    'mini_program': false,
    'mobile_app': false,
  },
};

Map<String, Object?> _option(
  String id,
  String code,
  String name,
  int price, {
  bool isDefault = false,
}) => {
  'id': id,
  'code': code,
  'name': name,
  'price': price,
  'is_default': isDefault,
  'takes_quantity': false,
};

/// Hungry House's real catalogue document (`GET /catalog` for MVM), as the
/// backend builds it: written by `apps/pos`'s `CatalogFixtureTest` (run it
/// with `POS_WRITE_FIXTURES=1` to remake it). Its IDs change when it is
/// remade, so tests find things by code ([itemByCode], [groupByCode]).
Map<String, Object?> hungryHouseCatalogJson() =>
    jsonDecode(File(_hungryHouseFile).readAsStringSync())
        as Map<String, Object?>;

/// [hungryHouseCatalogJson] as the app keeps it, with [change] applied to
/// the JSON first (a test's own copy: an item sold out).
Catalog hungryHouseCatalog({
  DateTime? syncedAt,
  void Function(Map<String, Object?> json)? change,
}) {
  final at = syncedAt ?? DateTime(2026, 12, 10, 14, 10);
  final json = hungryHouseCatalogJson();
  change?.call(json);
  return Catalog(
    resource: api.CatalogResource.fromJson(json),
    fetchedAt: at,
    checkedAt: at,
  );
}

/// The item with [code] in [catalog] (`COM-002`).
api.CatalogItemResource itemByCode(Catalog catalog, String code) =>
    catalog.items.firstWhere((item) => item.code == code);

/// The modifier group with [code] in [catalog] (`MOD-012`).
api.CatalogModifierGroupResource groupByCode(Catalog catalog, String code) =>
    catalog.resource.modifierGroups.firstWhere((group) => group.code == code);

/// The item with [code] in a catalogue's JSON, to change it in place.
Map<String, Object?> itemJsonByCode(Map<String, Object?> json, String code) =>
    (json['items']! as List<Object?>).cast<Map<String, Object?>>().firstWhere(
      (item) => item['code'] == code,
    );

/// Marks the item with [code] sold out at the POS, in a catalogue's JSON.
void soldOutAtPos(Map<String, Object?> json, String code) {
  final availability =
      itemJsonByCode(json, code)['availability']! as Map<String, Object?>;
  availability['pos'] = false;
}

const _hungryHouseFile = 'test/fixtures/hungry_house_catalog.json';

# Slice B4: the catalogue

*The map for B4's worker. The plan is [plan.md](./plan.md) (Sync "Catalogue down", "Who owns what", C2, C4). Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Read `notes-B2.md` (the domain types: `ModifierGroup`, `ModifierOption`, `Charges`, `OrderType`, `Discount`) and `notes-B3b.md` (models, tenancy, the API conventions, `AuthenticateDevice`, `CurrentDevice`, the ETag on `GET staff`) first. Keep notes in `notes-B4.md`.*

## Goal

Everything a device needs to sell with no network, kept by the POS backend (C2), edited through the admin API and imported in bulk, and served to a device as one versioned document: `GET /api/terminal/v1/catalog` with an ETag. The Android app (T4, T5) stores it and sells from it. Prototype sources:
- inventory §5 "Entities": Category, Item, Modifier group, Availability, Table, Floor position, Discount, Reason lists, Brand theme;
- §3 `item`, `avail86`, `disc`, `approve`;
- §4.6, §4.16;
- the prototype's data (`MENU`/items, `MOD-xxx` groups, `DISCOUNTS`, `REASONS`, `K10WHY`, `RSN45`, `FL30B`, the areas, the stations). Extract the script to the session scratchpad and read those constants.

## Model (schema `pos`, `tenant_id` and `BelongsToTenant` on everything, UUIDv7 IDs, money in sen, rates in basis points)

The menu is per Tenant. Its prices, availability and charges are per outlet only where the prototype or the suite needs it. Decide per field, and record each decision.

- **`categories`:** `id`, `code`, `name`, `group` (the rail's "Core menu" or "Drinks & extras"), `sort`, `active`.
- **`items`:** `id`, `code` ("BUR-001"), `category_id`, `name`, `short_name` (pc), `description`, `price` (sen), `size`, `station` (kitchen routing), `daypart` (nullable: breakfast-only and the like), `badge` (Core, New, Limited edition), `combo_contents` (for combos), `sort`, `active`.
  - Price tiers per outlet (the Mini Program has tier prices by store tier, repo-context §5) are **out**: record it as a follow-up.
- **`modifier_groups`:** `id`, `code` ("MOD-001"), `name`, `full_name`, `min`, `max`, `slot`, `takeaway_only` (MOD-015 Packaging).
- **`modifier_options`:** `id`, `group_id`, `name`, `price`, `is_default`, `takes_quantity`, `sort`.
- **`item_modifier_groups`:** `item_id`, `group_id`, `required` override, `sort`.
- **`item_availability`:** per outlet × item × own channel (`pos`, `kiosk`, `mini_program`, `mobile_app`: the prototype's `p20chan`), `available` (the 86 state). Changing it from a device is a B5 command; B4 serves it and lets the admin API set it.
- **`areas`** (per outlet): `id`, `name`, `sort`.
- **`tables`:** `id`, `area_id`, `name` ("T3", "B12"), `seats`, `shape` (square, circle, long), `x`, `y`, `rotation`, `active`. Floor positions sit on the 1600×1100 board on a 24px grid. Saving a layout from the floor editor is B9's; B4 stores it, serves it and lets the admin API set it.
- **`discounts`:** POS-owned only (C3), as B2's `Discount`: `code`, `name`, `level` (bill or item), `percent_bp` or `amount`, `cap`, `category_id` for item level, `requires_permission` (B3b's `Permission`, e.g. the service-recovery discount needs a manager), `schedule` (Burger Tuesday's "only on Tuesdays": the smallest model that expresses the prototype's case; record it), `active`.
- **`reasons`:** `kind` (void, cancel, drawer, offline_card, offline_ewallet, online_reject, refund, variance: take the prototype's lists) and `text`, `sort`, `active`. Seeded from the prototype; per Tenant.
- **`outlet_settings`** (one per outlet; columns, not JSON, so they are typed):
  - service charge bp and whether it applies to takeaway (C4);
  - SST bp and whether it applies to takeaway;
  - cash rounding on or off;
  - the receipt header and footer, the company name and SST registration number (the glossary: the company name goes on receipts and invoices);
  - the customer-screen theme (`hungry_house` or `beely`);
  - the order number prefix.
  
  These map onto B2's `Charges`.

## API

- **Admin:** CRUD for each of the above (the B3b conventions: `{data:[]}`, `Idempotency-Key` on POST, `PATCH` with `active`, `DELETE` deactivates).
- **`POST /api/admin/v1/catalog/import`:** a whole catalogue as one JSON document. It is idempotent by code (an upsert by `code`, never deleting; missing records are reported, not removed), validated as a whole, and applied in one transaction. It answers what it created, updated and left alone.
  - Its JSON shape is documented in `resources/contracts/catalog-import.schema.json` (JSON Schema).
  - CSV is out: a JSON file can be generated from a spreadsheet.
- **`GET /api/terminal/v1/catalog`:** for the device's outlet, one document: categories, items with their groups and availability, modifier groups and options, areas and tables, discounts, reasons, outlet settings, and the outlet's staff (fold in `GET staff`'s item shape from B3b, and keep `GET staff` for its own ETag).
  - It carries `version`, a stable hash of the content, and the `ETag` is that version. `If-None-Match` → 304.
  - Only active records are sent. Sort orders are kept.
  - The document is built once per change, not per request: cache it per outlet and drop the cache on any write that touches the outlet's catalogue. Pick the simplest correct way and record it.
- **Export both OpenAPI documents again** (the README says how).

## Seed

`php artisan pos:demo` (B3b) also imports the prototype's Hungry House catalogue: 11 categories, 65 items, 20 modifier groups, the discounts, the reasons, the Main Hall, Outdoor and Private Room areas with T1–T12 placed as `FL30B` places them, and outlet settings at 10 % service charge and 6 % SST (C4). It goes through the same import, from `apps/pos/database/seeders/catalogs/hungry-house.json`, which you write from the prototype's data. The Banquet Hall preset (B1–B32) is a second file the command can take with an option.

## Tests

- Admin CRUD and validation for each record.
- The import: a whole import, running it again changes nothing, a change to one item, an invalid document refused whole, and Tenant isolation.
- The catalogue: its shape, the ETag and 304, the version changing after a write and not otherwise, outlet isolation (outlet A's tables and availability never in outlet B's document), inactive records left out.
- That `hungry-house.json` imports and that its figures are B2's `Charges` (10 %, 6 %).
- A test that the catalogue's modifier groups build B2's `ModifierGroup` and validate a selection, so the API and the domain agree.

## Checks before handing back

- `composer test` in `apps/pos` passes; `vendor/bin/pint --test` is clean.
- `git status` lists only `apps/pos/**` and `docs/plans/pos/notes-B4.md`.

## Out of scope

Changing availability or the floor layout from a device (B5 and B9 commands), member benefits (C3), outlet price tiers, promotions beyond the prototype's discounts.

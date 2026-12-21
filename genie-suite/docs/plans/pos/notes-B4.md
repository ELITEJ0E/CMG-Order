# B4 notes: the catalogue

*Worker's notes for slice B4 ([slice-B4.md](./slice-B4.md)). What a later slice (B5, B9, B12, T4, T5) needs: class
names, the catalogue document's shape, the import's shape, and the decisions (each with why). After a compaction, read
this and the map before touching code.*

## Progress

- [x] Domain enums (Channel, ReasonKind, ItemBadge, TableShape/FloorBoard, CustomerDisplayTheme, DiscountSchedule, Daypart)
- [x] Migration, models, CatalogRevision
- [x] Admin CRUD
- [x] Catalogue document, cache, terminal endpoint
- [x] Import + JSON Schema
- [x] hungry-house.json, banquet-hall.json, pos:demo
- [x] Tests (690 in all, passing; pint clean)
- [x] Exports, README, notes

## Prototype facts read (scratchpad extract of v0.8's script)

- `DATA.cats` 11, `DATA.groups` 20 (MOD-001..020), `DATA.items` 65. The script adds **MOD-021** "4 drinks included"
  (min 4, max 4, MOD-004's options, quantities) for COM-005 Family Feast, with defaults 2× Coca-Cola, 2× Iced Lemon Tea,
  and links COM-005 to MOD-021 (req), MOD-008, MOD-015.
- Item fields: `code, name, cat, pc, price, size, station, daypart, status, mods[{g, req}], desc, img, contents, defs`.
  `pc` is a sub-category ("Pasta" inside "Pizza & Pasta", "Milkshake" inside "Cold Drinks"); it is never read by the
  script. `defs` are per-item default options (`{"MOD-004": "Iced Lemon Tea"}`); `optsOf()` adds a default that is
  not one of the group's options as a free option for that item only (COM-004 "Soup of the Day", COM-006 "Hash Brown"
  in MOD-003 Side).
- `groupsFor()`: required = link `req` or group `min > 0`; MOD-015 Packaging is hidden on dine-in, and its default is
  cleared (`G["MOD-015"].opts.forEach(o=>o.d=false)`).
- Dayparts: "All day" (57), "Breakfast 07:00–11:00" (7), "While stocks last" (1, the Limited edition item). The menu
  greys breakfast items with a "7–11 am" tag.
- Status: Core 62, "New (last 90 days)" 2, "Limited edition" 1; the tile shows "New" or "Limited time".
- Stations: Grill, Fryer, Pizza Oven, Pasta, Cold Kitchen, Prep, Griddle, Beverage, Dessert, Multi Station, Oven,
  Retail.
- Rail groups: "Core menu" = combos, burgers, pizza, grill, breakfast; "Drinks & extras" = sides, coffee, cold,
  desserts, addons, merch ("Add-ons & Merch" is one rail row over two categories). Popular is computed (`POPULAR`).
- `DISCOUNTS` d1..d5: Senior 10 % max RM 20 (bill, `elig` Senior citizen), Mall Tenant 15 % max RM 30 (bill), Student
  Combo RM 5 (item, combos), Burger Tuesday 20 % (item, burgers, `off: "Only on Tuesdays"`), Service Recovery RM 5
  (bill, `mgr`).
- Reasons: `REASONS.void` (6, also used for refund, part refund and changing a part-paid line), `drawer` (4, open
  drawer), `offline` (3, both offline card and offline e-wallet), `cancel` (4); `K10WHY` (online reject, 4); `RSN45`
  float (2), pickup-cash (2), p45-count (variance, 3); EOD close with open checks (3).
- Floor: `FL30B` = `[area, x, y]` (no shape or rot in the sample: the shape follows the seats, ≤2 square, ≤4 circle,
  else long); `TABLES` seats T1..T12 = 2,2,4,4,4,2,2,4,2,6,4,6; outdoor O1..O4 (2,2,4,4), private P1, P2 (6, 6);
  areas main "Main Hall", out "Outdoor", vip "Private Room". Board 1600×1100, grid 24, Square 104, Circle 136, Long
  176×104 (rot stands it up). Banquet preset (`big30`): area "Banquet Hall", B1..B32, 4 rows × 8, x = 48 + c·192,
  y = 48 + r·216, row 0 long (6), rows 1–2 circle (4), row 3 square (2).
- Availability: `p20chan` pos, kiosk, mp, ma; seeded PAS-003 off everywhere, DRK-013 off on the kiosk.
- `K70_BRANDS`: "Hungry House" (default in the prototype) and "Beely".

## Classes later slices use

| What | Class | Notes |
|---|---|---|
| Channels | `App\Domain\Menu\Channel` | `pos`, `kiosk`, `mini_program`, `mobile_app`; `Channel::values()` |
| Daypart | `App\Domain\Menu\Daypart(name, starts, ends)` | "HH:MM"; `includes(DateTimeInterface $localTime)`, past midnight when `ends < starts`; `Item::daypart(): ?Daypart` |
| Badge | `App\Domain\Menu\ItemBadge` | `new`, `limited_edition`; null = core |
| Discount days | `App\Domain\Order\DiscountSchedule(list<int> $days)` | ISO days, `[]` = every day; `isOfferedOn($localTime)`; `Discount::schedule()` |
| Reason kinds | `App\Domain\Reason\ReasonKind` | void, refund, cancel, open_drawer, add_float, cash_pickup, variance, offline_payment, online_reject, close_business_day |
| Table shape, board | `App\Domain\Table\TableShape`, `App\Domain\Table\FloorBoard` | `forSeats()`, `size($rotation)`, `canTurn()`; `FloorBoard::problems(shape, x, y, rotation)` (B9's move command checks with it) |
| Customer screen | `App\Domain\Outlet\CustomerDisplayTheme` | `hungry_house`, `beely` |
| Models | `App\Models\{Category, Item, ItemModifierGroup, ModifierGroup, ModifierOption, ItemAvailability, Area, Table, Discount, Reason, OutletSettings}` | all `BelongsToTenant`; `ModifierGroup::toDomain(bool $required)` → B2's group; `Discount::toDomain()` → B2's `Order\Discount`; `OutletSettings::of(Outlet)` (defaults when no row), `->charges()` → B2's `Bill\Charges`; `ItemAvailability::set(Outlet, Item, [channel => bool])`, `::at(Outlet)`, `::everywhere()`; `ItemModifierGroup::effectiveDefaults()`; `Item::linkModifierGroups(list)`; scope `Item::query()->inMenuOrder()` |
| Revision | `App\Catalog\CatalogRevision` (scoped) | `touchTenant(int)`, `touchOutlet(string)`, `batch(Closure)`, `of(outletId)`; models raise it through the `App\Catalog\ChangesCatalog` trait (`catalogOutletId()`, `changedCatalog()`) |
| Catalogue | `App\Catalog\TerminalCatalog` | `of(Outlet): {version, json}` (cached), `document(Outlet)` (built now), `contents(Outlet): CatalogContents`; resources in `App\Http\Terminal\Catalog\*Resource` |
| Import | `App\Catalog\CatalogImport` | `import(array $doc)` (checks, then writes in one transaction), `check(array $doc)`; `SECTIONS`; `App\Catalog\DefaultOptions::problems(group, defaults)` checks defaults with B2's `ModifierSelection` |
| Seeds | `App\Console\PosDemo::catalog($file)`, `::CATALOG`, `::BANQUET` | `database/seeders/catalogs/hungry-house.json`, `banquet-hall.json`; test helpers `hungryHouse()`, `importCatalog($doc, $tenantId)` in `tests/Pest.php` |

B5 or B9 changing availability or the floor from a device: write through `ItemAvailability::set()` or the `Table`
model, and the outlet's revision rises by itself (model events). Any write that goes around the model events (a pivot
`sync`, a query-builder `update`) must call `CatalogRevision::touchTenant()` / `touchOutlet()` itself, or devices keep
the old catalogue.

## The catalogue document (`GET /api/terminal/v1/catalog`)

```
{ version,                      sha256 hex of the rest; also the ETag ("…"), If-None-Match → 304
  outlet {id, code, name, timezone},
  settings {service_charge_bp, service_charge_on_takeaway, tax_bp, tax_on_takeaway, cash_rounding, company_name,
            sst_registration_no, receipt_header, receipt_footer, customer_display_theme, order_number_prefix},
  categories [{id, code, name, group}],                                  menu rail order
  items [{id, code, category_id, name, subcategory, description, price, size, station,
          daypart {name, starts, ends} | null, badge | null, combo_contents | null,
          modifier_groups [{modifier_group_id, required, defaults [{option_id, quantity}]}],
          availability {pos, kiosk, mini_program, mobile_app}}],         category order, then item order
  modifier_groups [{id, code, name, full_name, min, max, slot, takeaway_only,
                    options [{id, code, name, price, is_default, takes_quantity}]}],   by code; options in order
  discounts [{id, code, name, description, level, percent_bp, amount, cap, category_id, requires_permission, days}],
  reasons [{id, kind, text}],                                            by kind, then order
  areas [{id, name, tables [{id, name, seats, shape, x, y, rotation}]}],
  staff [GET /staff's item: {id, code, name, short_name, role, permissions, pin_hash, pin_changed_at}] }
```

- Active records only. An inactive category hides its items and its item discounts; an inactive group drops out of
  every item's links; an inactive option drops out of its group and of every item's defaults; an inactive area hides
  its tables.
- `required` is the effective one (the link's own say, or the group's `min > 0`), as the prototype's `groupsFor()`.
- `defaults` is the effective list: the item's own, else the group's `is_default` options. A device opens the popup
  with exactly this list; `is_default` is there only for display.
- Money in sen, rates in basis points; times are the outlet's (`timezone`).
- Headers as `GET /staff`: `Cache-Control: private, no-cache`, `ETag`.

## The import document (`POST /api/admin/v1/catalog/import`)

Schema: `apps/pos/resources/contracts/catalog-import.schema.json` (draft 2020-12; the seed files validate against
it). Sections, all optional: `categories`, `modifier_groups` (with `options`), `items` (with
`modifier_groups[{group, required, defaults[{option, quantity}]}]`), `discounts` (`category` by code, `days`),
`reasons` (`{kind: [text, …]}`), `outlets[{outlet, settings, areas[{name, tables[…]}], availability[{item, pos?, …}]}]`.
References are codes. The answer, per section present: `{created, updated, unchanged, missing}`, lists of keys
(`modifier_options` as `GROUP/OPTION`, `reasons` as `kind/text`, `settings` as the outlet code, `areas` / `tables` as
`OUTLET/name`, `availability` as `OUTLET/ITEM`). `missing` is sorted.

## Decisions (each with why)

**Per Tenant or per outlet**
- Per Tenant: categories, items (one price), modifier groups and options, an item's links and defaults, discounts,
  reasons. The prototype has one menu and one price list; outlet price tiers are out (map).
- Per outlet: availability (the 86 state is an outlet's stock), areas and tables (an outlet's floor), settings (charges
  and receipts differ by premises: a mall food court may charge no service charge). Staff stay per outlet as in B3b.

**Menu shape**
- `pc` is a **sub-category** ("Pasta" inside "Pizza & Pasta"), not a short name: stored as `items.subcategory`; there is
  no `short_name` column (the map read `pc` as one). The prototype never reads it; it is kept for reports and kiosks.
- **Daypart as three item columns** (`daypart_name`, `daypart_starts`, `daypart_ends`), not a table: one item, one
  window, and the prototype has one daypart. "All day" is null. "While stocks last" (DRK-013 only) is not a time
  window: dropped, the `limited_edition` badge says it.
- **Badge** nullable enum (`new`, `limited_edition`); Core is null. The prototype's "New (last 90 days)" is a label the
  Back Office sets, not a date the POS computes.
- **Station** a free string on the item, no stations table: the prototype has only names, and kitchen routing (B7)
  can map names to printers/KDS later.
- **Option codes** required and unique within the group (seeds `MOD-003-02`): the import matches options by code, so a
  rename never makes a new option.
- **Item defaults** on the link as jsonb `default_options [{option_id, quantity}]`, **null = the group's own defaults**
  (its `is_default` options): the prototype's `defs` override per item, and inheriting keeps a group's default change
  reaching every item that names none. jsonb reorders keys, so `ItemModifierGroup::defaultOptions` normalizes them.
  Defaults may be fewer than the group's min (the cashier picks the rest) but never more than its max, never an
  inactive option, never a quantity on an option that takes none: checked with B2's `ModifierSelection` (map: "the
  catalogue modifier groups build B2's ModifierGroup").
- **23 groups, not 20**: the script adds MOD-021 (Family Feast's 4 drinks, quantities), and the prototype's `optsOf()`
  adds an item-only free side for COM-004 ("Soup of the Day") and COM-006 ("Hash Brown"), which are not MOD-003
  options. Each became a group of its own (MOD-022, MOD-023: that side, then MOD-003's options) rather than an
  item-only option, which the model would otherwise need everywhere.
- **`takes_quantity`** on every option of a group with max > 1 (B2's convention from the prototype's steppers).
- The seed follows the script's overrides: MOD-008 slot 1, MOD-002 slot 2, MOD-015's default cleared and
  `takeaway_only`, STK-002's description, COM-005's links and defaults (2× Coca-Cola, 2× Iced Lemon Tea).

**Discounts**
- **Schedule: `days`, a jsonb list of ISO weekdays, null for every day** (`DiscountSchedule`). The smallest model that
  holds the prototype's one case (Burger Tuesday, "Only on Tuesdays"); a time window would be a new field. All seven
  days are stored as null, so one schedule has one form.
- Shape as B2's `Discount`: a percentage (`percent_bp`, optional `cap`) or an `amount`; bill, or item with its
  `category_id`; a DB CHECK holds it too. `requires_permission` is a `Permission` (Service Recovery:
  `apply_manager_discount`), so the device asks for a manager's PIN exactly as for any gated action.
- Codes invented from the names (`SENIOR-10`, `MALL-TENANT-15`, `STUDENT-COMBO-5`, `BURGER-TUESDAY-20`,
  `SERVICE-RECOVERY-5`): the prototype has `d1`..`d5`. The prototype's member eligibility (`elig: "Senior citizen"`)
  is left out (C3).

**Reasons**
- Kinds follow the prototype's lists, not the map's: `drawer` → `open_drawer` (the Permission's name);
  `offline_card` + `offline_ewallet` → one `offline_payment` (the prototype has one list for both); added `add_float`,
  `cash_pickup`, `close_business_day` (RSN45 and the EOD close have their own lists). `refund` is seeded with the void
  list, as the prototype uses it. Unique per kind and text; a record of an action keeps the text (no FK).

**Floor**
- Shapes `square`, `circle`, `long` (the map's names; the prototype says round/wide). `rotation` is 0 or 90, long
  only. A shape left out follows the seats as the prototype (≤2 square, ≤4 circle, else long). Tables get a `sort`.
- Outdoor O1–O4 and Private Room P1–P2 are seeded too (the prototype places them in `FL30B`).
- The Banquet preset is its own file adding a "Banquet Hall" area to MVM (B1–B32): an import never deletes, so it
  cannot replace the other areas; the prototype's preset swaps the board's layout, which is a device concern.
- Overlapping tables are allowed: the prototype's editor keeps them apart; the server checks grid and board only.

**Settings**
- One row per outlet, made on its first change; `OutletSettings::of()` answers the defaults before then (so a new
  outlet needs no seeding). Defaults are the prototype's: 10 % service charge on dine-in only, 6 % SST on all, cash
  rounding on, prefix `T`, theme `beely` (the seed sets `hungry_house` for MVM). `PATCH` answers 200 even when it
  makes the row.
- `company_name` "Hungry House" in the seed; no SST registration number or receipt lines (the prototype has none to
  copy).

**Cache and version**
- Each outlet has `outlets.catalog_revision`, raised **in the write's own transaction** by every change its devices
  see: model events via `ChangesCatalog` (a Tenant-wide record raises all the Tenant's outlets; an outlet's own record
  that outlet), explicit touches for writes around the events (`Item::linkModifierGroups`, `Staff::assignOutlets`,
  `pos:demo`'s pivot attach). The import runs in `CatalogRevision::batch()`, so each outlet's revision rises once per
  import, and not at all when nothing changed.
- `Staff::changedCatalog()` counts only what the catalogue shows (not wrong-PIN counts or locks); `Outlet` counts code,
  name, timezone, active.
- `TerminalCatalog` keeps one cache entry per outlet (`pos:catalog:v{SHAPE}:{outlet}` → revision, version, JSON) and
  serves it only while its revision is the outlet's now: never stale, no invalidation calls, no garbage. It reads the
  revision before the data, so a race leaves a newer document under an older revision (rebuilt next time), never the
  reverse. Bump `TerminalCatalog::SHAPE` when the document's shape changes or what it is built from changes outside
  the DB (a Role's permissions in code).
- `version` is the SHA-256 of the document without it: the same content gives the same version (a price changed and
  changed back comes back to the old version), so a device's `If-None-Match` stays good across revisions that change
  nothing it sees.

**API conventions**
- B3b's: `{data: […]}` lists, single objects unwrapped, `Idempotency-Key` on POST, PATCH takes `active`, DELETE
  deactivates. Codes are `^[A-Z0-9][A-Z0-9-]*$`. Lists: menu order (category, then item), groups by code.
- New controllers read the Tenant with `app(CurrentTenant::class)->id()` at call time, not a constructor-injected
  `CurrentTenant`: Laravel caches a controller instance on its route, so in a process serving several requests (tests
  that switch Tenants; Octane) the injected scoped instance is the first request's. B3a's `OutletController` and
  `StaffController` still inject it (see Left over).
- The import validates the whole document with Laravel's validator (structure, every error at its JSON path), then the
  cross-references by hand (codes resolved against the document, then the Tenant's records); Scramble documents its
  body from those rules (`CatalogImport` schema in the admin export).
- `GET /catalog`'s 200 is documented with `#[Response(200, type: CatalogResource::class)]`, since the controller serves
  cached JSON.

## Seed counts (hungry-house.json)

11 categories, 23 modifier groups with 92 options, 65 items (8 with their own defaults), 5 discounts, 37 reasons in 10
kinds, MVM's settings, 3 areas with 18 tables, 2 availability rows (PAS-003 off everywhere, DRK-013 off the kiosk).
banquet-hall.json: 1 area, 32 tables. The files were generated once from the prototype's script (scratchpad, not
kept); edit them by hand from now on.

## Left over

- Outlet price tiers (the Mini Program's store-tier prices): out of B4 by the map.
- Item images (`img` in the prototype), Popular (computed by the prototype from sales), member eligibility on
  discounts (C3), the prototype's brand list (`K70_BRANDS`) beyond the theme setting.
- Device-side 86 and floor edits (B5, B9): use `ItemAvailability::set()` and the `Table` model so the revision rises.
- B3a's `OutletController` and `StaffController` inject `CurrentTenant` in their constructors; their unique-code rules
  would read a stale Tenant if a process served two Tenants (Octane). Same fix as B4's controllers, one line each.
- No PHP JSON Schema validator in the app: the seed files were checked against the schema with Python's `jsonschema`
  once; a test checks the schema's section, kind, channel and settings names against the code.

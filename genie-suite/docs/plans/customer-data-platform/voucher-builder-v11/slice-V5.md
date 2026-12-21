# Slice V5 map: Eligible Items and Outlets as v1.1's pickers, with Bonus Points' Applies To and V3's leftovers

Worktree `/Users/bx.chiew/dev/work/genie-suite-voucher-builder`, branch `feature/cdp-voucher-builder-v11`. Paths are under `apps/cdp/` unless they start with `docs/`. P/ is `docs/plans/customer-data-platform/reference/CDP Prototype v1.1/` (read-only symlink). Read `plan.md`, `notes-V3.md` first. V7 (header, Distribution) and V4 (When It Can Be Used) land before this and edit `Edit.vue` too: **find each place by its anchor** (quoted), the line numbers are as of `1db083af`.

## Requirement

Eligible Items and Outlets become v1.1's pickers over the item and outlet IDs the Tenant's orders carry. The stored terms stay `menu_item_ids` and `outlet_ids` (lists of strings, null = all): no migration. No names exist: `OrderNames::of` (`app/Customer/Orders/OrderNames.php:18-21`) returns `['outlets' => [], 'items' => [], 'categories' => []]`, so every option is labelled by its ID until the POS sends names. Use the name when `OrderNames` has one, so nothing changes when it does.

## v1.1 (P/voucher-builder.html unless named)

- `:270` Eligible Items: `tsec('Eligible Items','', renderItemPicker({mode:'single', allowAll:true, allowCategory:true}))`, hidden for the item-led types (`:101-102` `ITEM_TYPES`). Picker in `kit-fields.js:543-575`: trigger shows the choice or "Choose an item"; menu search "Search items or categories"; rows "All menu items" (sub "N items"), then per category heading (`dd-grp`) "All {cat}" and the items, each with its price. Multi mode (`:567-574`, Bundle's "Items Included" `:226-227`): button "Add Items" / "Add Item", "N selected", tags with ×, foot "N of M selected" + Done.
- `:255-258` Outlets: tabs **All Outlets / Choose Outlets**; Choose shows `renderOutletPicker` (`kit-fields.js:354-374`): a pill trigger (store icon) reading `outletSummaryLabel` (`:263-275`): "No outlets selected" / "All outlets (N)" / "N of M outlets selected"; popover: "Select All" checkbox, "Reset" (clears to none, `:340`), search "Search for outlet or region", list grouped by region, foot "N of M selected" + "Grouped by Region". Empty list text "No outlets or regions match."
- `:167` and `kit-fields.js:351,371`: "Choose at least one outlet, or switch to All outlets."
- Texts: Summary (`:407-408`, `voucher-model.js:102-103`) Items = "All menu items" or the item's label; Outlets = "All outlets" / "N of M outlets" / Not set when none chosen. Review row Outlets (`:309`, `outletText` `:106-111`): "All outlets"; one outlet → its name; else "N outlets"; "None" when Choose has none. Builder rail's Eligibility line (`:460`): "All outlets" / "N of M outlets" / "No outlets chosen".
- `:221-224` Bonus points: "Applies To", an item picker (single, all or category or item) under Points Multiplier on the Offer step; Offer text "×2 points on {items | the order}" (`:124`).

## Ours today (Edit.vue, 1140 lines)

- props `:90-97` (`maxOutlets`, `maxMenuItems`, `audience`); form `:120` `menu_items` and `:127` `outlets` as comma text; `ids()` / `outletIds` / `menuItemIds` `:176-184`.
- `preview` `:350-375` (`outlet_ids` `:366`, `menu_item_ids` `:371`); `summary` `:402-438` (Items `:414`, Outlets `:419`); `outletsText` `:441`.
- `missing()` `:499-530`, anchor `if (index === ELIGIBILITY)`; `reviewRows` Outlets `:646` (anchor `key: __('Outlets')`); save payload `:699`, `:704` (anchor `menu_item_ids: data.kind === 'cash'`).
- Template: Bonus Points' Voucher Details `:818-836` (anchor `v-else-if="bonus"`); Who Can Use It `:877-895` (anchor `:title="__('Who Can Use It')"`); Eligible Items `:897-910` (anchor `:title="__('Eligible Items')"`, `data-test="menu-items"`); Outlets `:912-916` (anchor `:title="__('Outlets')"`, `data-test="outlets"`).
- `components/vouchers/BuilderSummary.vue:55-80` `eligibilityRow` ("1 outlet" / ":count outlets").
- `components/form/TagCombobox.vue` (V3): multi, search, "N selected", tags, foot ":count of :total selected" + Done; unknown values still show as tags by value. No group headings yet (`DropdownOption.group` exists in `components/form/types.ts`; `Dropdown.vue:71` groups with it).
- `components/analytics/OutletFilter.vue` (99 lines): v1.1's outlet popover already (Select All, Reset/Clear, search, `FilterCheck` list, "N of M selected", Done; CSS `filter-pop filter-dim outlet-pick`), but as an analytics filter pill writing the URL.
- `components/campaigns/builder/OutletsSection.vue`: All Outlets / Choose Outlets as `SegmentedSwitch` + `Dropdown multiple searchable` (the Campaign pattern).
- Server: `Http/VouchersController.php` `create` `:107-126`, `edit` `:213-229`, `audience()` `:395-414`; `Http/SaveVoucherRequest.php:44-46` (ids trimmed), `:85-92` (max 200 items, 50 outlets, `string|max:100|distinct`). `KnownOutlets::all()` (`app/Customer/Orders/KnownOutlets.php`) = every `pos_orders.outlet_id` and Member `joined_outlet_id`, with names from `OrderNames`.

## What to build

1. **Choices, server.** New `App\Customer\Orders\KnownItems::all(): list<array{id: string, name: string, category: string|null}>`: distinct `pos_order_lines.item_id` of the Tenant, category = `min(category_id)` (as `MemberRecord.php:218`), names and category names from `OrderNames::of([], $items, $categories)`, else the ID; sorted by category then name. Builder props on create and on edit before the first issue (null once issued, as `audience`): `choices: {items: [...], outlets: list<{id, name}>}`, outlets from `KnownOutlets::all()` (name ?? id). Add the stored Voucher's IDs that are not in the lists (as V3 adds an archived Segment), so they show and can be taken off. Type `VoucherChoices` in `resources/js/types/cdp.ts` beside `VoucherAudience` (`:746`). `pos_order_lines` has no `item_id` index; one tenant-wide `group by` per page load is fine at today's volumes; note it in your notes.
2. **Eligible Items** (`!cash && !bonus`): `TagCombobox` (v1.1's multi item picker), button "Add Items", search "Search items", options grouped under category headings (extend `TagCombobox` with `group` headings as `Dropdown` does; flat when no option has a group). No price line (the CDP has no menu prices). Under it, when none: hint "All menu items." The model is `form.menu_item_ids: string[]` (replace the comma text and `ids()` for items).
3. **Outlets:** `SegmentedSwitch` All Outlets / Choose Outlets (mode is not stored: Choose when the stored list is non-empty; All saves null and forgets the picks, as `OutletsSection.vue`). Choose shows a new `components/form/OutletPicker.vue` (v-model `string[]`): v1.1's pill trigger and `outletSummaryLabel` texts, and the popover body of `OutletFilter.vue`. Extract that body (head with Select All + Reset, search, `FilterCheck` list, foot with Done) into one component both use rather than copying it; the builder's Reset clears to none (v1.1 `resetOutlets`), the filter keeps its Reset/Clear. Search placeholder "Search for outlet" (no regions), flat list A to Z. Error in `missing(ELIGIBILITY)`: `outlet_ids` "Choose at least one outlet, or switch to All outlets."
4. **Texts:** Summary Items = names joined or "All menu items"; Summary Outlets = "All outlets" / ":count of :total outlets" / null when Choose has none; Review Outlets = "All outlets" / the one outlet's name / ":count outlets" / "None"; `BuilderSummary` sub = "All outlets" / ":count of :total outlets" / "No outlets chosen" (give it the total as a prop). Offer text (`vouchers.ts:235,240`) takes names: pass a name lookup or keep IDs (they are the names today); Show.vue `:452-454` stays.
5. **Bonus Points' Applies To** (open item; v1.1 `:224`): in the bonus "Voucher Details" section, after Points Multiplier, `FormField` "Applies To" with the same item picker on `form.menu_item_ids`; Eligible Items hides for Bonus Points (one item term: the bonus is on those lines' share). Hint when none: "All menu items."
6. **A Segment that hasn't run** (V3's open item): `audience.segments[]` gains `archived: bool`; `members` null means never run. Archived ones carry their last run's count (add it through `SegmentMembers`, the only way in per `tests/Arch/CustomerApiTest.php:156-162`). Option sub: "Not run yet" / "Archived" / ":count members". Under the hint (anchor `data-test="who-count"`), when a chosen Segment has never run: `form-note form-note--warn` ":names hasn't run yet, so no one in it can use the Voucher until it runs." While in `app/Segments/SegmentMembers.php`, fix `in()`'s docblock (`:77-80`): an archived Segment's memberships close on its next run (`EvaluateSegment`), not "stay those of its last run"; check before writing.
7. **Already done in V3 (`c673aed7`), only check:** Voucher Name has no placeholder (v1.1 `:262`); Valid For reads "Counted from the day a member gets it, or fixed dates." (no "Malaysian time."); the two test gaps are covered (`tests/Feature/Vouchers/WhoCanUseTest.php:232`, `tests/ui/specs/journeys/vouchers.spec.ts:157-170`). Seven Valid For tabs: `.seg-switch` wraps by design (`resources/css/components.css:524`, as v1.1's `.tabs`); the verifier checks a stored 45-day Voucher's Schedule step is one line at 1440 and wraps cleanly at 390. Nothing to build unless it doesn't.

## Tests to extend

- Pest `tests/Feature/Vouchers/` new `EligibilityChoicesTest.php`: `deliver(orderCompleted([...lines with item_id, category_id]))` (`tests/Pest.php:247-275`) and a Member with `joined_outlet_id`; assert `choices.items` / `choices.outlets` on `/vouchers/create`, a stored unknown ID added on edit, `choices` null once issued (use `whoCopy`-style issue, `WhoCanUseTest.php:92`). Save round trip of `menu_item_ids` / `outlet_ids` stays in `VouchersTest.php:159-181`.
- `WhoCanUseTest.php:143-165`: archived flag and count, a never-run Segment's `members` null.
- Journey `tests/ui/specs/journeys/vouchers.spec.ts`: `:382` `menu-items` fill → pick through Applies To (Bonus Points is that test); a new test: Eligible Items pick a seeded item (any ID from `tests/ui/database.php:1283`'s lines), Choose Outlets with none → the error, pick one → Review's Outlets row, save, Terms tab lists it. A not-run Segment's "Not run yet" if a seeded Segment has no run (else Pest + a Vitest of `TagCombobox` is enough).

## deviations.md

- Row 78 "Voucher builder: Eligibility": Eligible Items and Outlets are v1.1's pickers over the IDs orders carry, named by ID until the POS sends names; several items, not one; no categories (no category term, `voucher-types.md` F1) and no prices; outlets are a flat list (no regions: the CDP knows no outlet states). Keep Usable at's part. Plus the answer to Q1.
- Row 91 "Bonus Points' Applies To": now on the Offer step as v1.1; what stays is several items and no category, and no Eligible Items beside it (one item term).

## Calls made (the coordinator's; change one only with a reason in your notes)

- Several items, not v1.1's one: stored Vouchers have lists (`MAX_MENU_ITEMS` 200), and the server already applies a list.
- Outlets from `KnownOutlets` (the CDP's own orders and joins, Customer namespace), not `CampaignOutlets` (warehouse facts, can fail).
- No outlet mode column: Choose with none never saves (missing() blocks it), so null still means all.

## Open question for the user

- **Q1 An ID no order carries yet** (a new outlet, a new item, today typed by hand). Options: (a) only IDs orders and joins carry, plus stored ones; (b) also offer "Use “X”" in the search when it matches nothing, as today's typing allows. **Recommendation: (b)**, so a launch Voucher for a new outlet or item is still possible. **If no answer:** build (b), with a deviation row.

## Checks

Pint; `pnpm types:check`, `pnpm lint:check`, `pnpm test`; `composer test` (2 `CheckDemoTenant` arch failures, as on main); `pnpm test:ui --project=journeys --no-deps specs/journeys/vouchers.spec.ts`. No migration; don't touch the dev servers or database. Keep `notes-V5.md` beside this file; re-read it and this map after a compaction. Don't commit.

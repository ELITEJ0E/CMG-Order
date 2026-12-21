# Slice 8a notes: the extractor and Hungry House's catalogue

Map: [slice-8a-map.md](slice-8a-map.md). Files: `data-pipeline/eios_hh/archetype.py` (pure logic),
`data-pipeline/scripts/hh_eios_archetype.py` (the script), `data-pipeline/tests/test_eios_hh_archetype.py`,
`tools/tenant-generator/core/resources/{catalogues,archetypes}/hungry-house.yaml`, the snapshot
`core/tests/snapshots/hungry-house-42-2026-11-30-7.manifest.json` and its test in `core/tests/SnapshotTest.php`.

Queries by hand: `docker compose -f infra/docker/docker-compose.dev.yml exec -T postgres psql -U postgres -d genie_analytics -At -c "<sql>"`
(zsh doesn't word-split a `$P` variable: a wrapper script at /tmp/hh8a/q was used).

## Measured (2026-12-15, raw_hh_eios loaded 2026-11-30)

Window: orders with `created_at < '2026-09-01'` (leaves out the stand-in's October demo orders). "Food orders": completed
orders in the window with at least one line of a catalogue item.

| Figure | Value | Query (abridged) |
|---|---|---|
| Orders in window | 92,352; VOID 962 (1.04%) → `void_rate: 0.01` | `select order_status, count(*) from txn_order where created_at < '2026-09-01' group by 1` |
| Completed in window | 91,390; 6,456 have no line but the gift card; 84,093 have a food or drink line | per-order `sum(line_total) filter (where item_id not in (...))` |
| Ticket, all lines | RM 98.61 (the map's) | `avg(grand_total)` over completed in window |
| Ticket, without gift card | RM 83.82 (84,934 orders) | `avg(grand_total * food / taxable_amount)`, food = lines but item 65 |
| Ticket, food and drink only | **RM 82.13** (84,093 orders) → `average_ticket` | same, food = lines but Merchandise (items 62–65) |
| Lines, quantity per food order | 2.587 lines, 4.052 items (quantity sum) | same CTE |
| Service type (completed in window) | DINE_IN 49,004, DELIVERY 30,060, TAKEAWAY 12,326 | `group by service_type_id` |
| Channel (completed in window) | POS 36,404, GRABFOOD 12,092, QR 12,061, SHOPEEFOOD 11,512, FOODPANDA 6,456, MOBILE 6,437, KIOSK 6,428 | `group by channel_id` |
| Payment (completed in window, by line count) | EWALLET 54,545, CARD 24,557, CASH 12,288 | `txn_payment_line` join `txn_payment` join `txn_order` |
| Service charge / taxable, by type | DINE_IN 10.00% (9.88–10.13), DELIVERY 0, TAKEAWAY 0 | `avg(service_charge/taxable_amount)` by `service_type_id` |
| Tax / taxable | 8.00% on every type (7.84–8.15) | same |
| Customers | 500 | `select count(*) from mst_customer` |

The extractor's own figures (over food orders) are in "Results" below; they replace the table's where they differ.

Arithmetic checked: `sum(line_total)` = `taxable_amount` on every completed order; `taxable = subtotal − promo_discount`;
`grand_total = taxable + tax + service_charge + rounding_adj`. EIOS taxes `taxable_amount` only, not the service
charge; the generator taxes net + service charge (a 0.8% difference on dine-in; the basket is solved from the ticket,
so the mean ticket holds).

Profiles: `mst_service_charge_profile` 1 "Dine-in Service Charge (10%)" 10.00, 2 "No Service Charge" 0.00;
`mst_tax_profile` 1 "Standard SST (8%)" 8.00 SST, 2 "Zero-rated" 0, 4 "Exempt" 0 (all active, none inclusive).

Reference: `mst_service_type` has CATERING, CURBSIDE, DELIVERY, DINE_IN, DRIVE_THRU, TAKEAWAY (orders use only three).
`mst_channel`: MOBILE is named **"Mini Program"** (channel_type instore); BEEP, CALL_CENTRE, DRIVE_THRU, WEB unused.

## Menu

65 items, all active and sellable, every price active since 2026-08-06, none needing rounding (all multiples of 10 sen).
Left out: the whole **Merchandise** category: Gift Card RM50 (22,804 lines), Reusable Tumbler (1,377), Canvas Tote Bag
(1,070), Baseball Cap (1,194). 61 items in 18 top-level categories remain. Item order within a category: `item_id`.

## Calls where the map left room

- `average_ticket` over food and drink lines only (Merchandise out, not only the gift card), so the ticket matches the
  menu it is drawn from; each order's food lines take their share of its grand total (`grand_total × food / taxable`).
  Gift-card-only orders are not food orders and are left out of the mean.
- Every mix is measured over the same food orders; the void rate over all orders in the window.
- `channel_mix`: MOBILE → `mini_program`, not `app` as the map says: EIOS names MOBILE "Mini Program". Provisional either
  way (one constant in `archetype.py`, `CHANNELS`).
- The header's date is the load date of `raw_hh_eios` (`max(ingested_at)`), not the run's, so reruns on unchanged data
  are byte-identical.
- `monthly_revenue_per_outlet` = 150 × ticket × 365 / 12 rounded to RM 1,000.
- Charges: the generator's order types that carry the service charge are those whose every EIOS service type carries it
  (takeaway = TAKEAWAY + DELIVERY, both 0%); each rate must be near a whole percent and one an active profile holds,
  else the script stops.
- Item order within a category: `item_id` (mst_item has no display order of its own).
- Peaks by hand: 08:45 (45 min, 0.30), 12:30 (60, 1.00), 19:00 (75, 1.20); base, weekday weights as family-restaurant's.
- Known limit (map): popularity ranks are shuffled per seed, so Classic Beef Burger is not guaranteed the best seller.

## Results (the extractor's run, 2026-12-15)

Over food orders (84,093), so the mixes differ by a point from the by-hand table above (all completed orders):

| Field | Counts | Written |
|---|---|---|
| `average_ticket` | food-and-drink ticket 82.1338 (every line: 98.6074) | 82.13 |
| `monthly_revenue_per_outlet` | 150 × 82.13 × 365 / 12 = 374,718 | 375000 (provisional) |
| `order_type_mix` | DINE_IN 44,440, DELIVERY 28,316, TAKEAWAY 11,337 | dine_in 0.53, takeaway 0.47 (provisional) |
| `channel_mix` | POS 35,972, SHOPEEFOOD 11,512, GRABFOOD 10,873, QR 9,382, MOBILE 5,997, FOODPANDA 5,931, KIOSK 4,426 | pos 0.93, mini_program 0.07 (provisional) |
| `payment_mix` | EWALLET 50,553, CARD 22,344, CASH 11,196 | card 0.27, ewallet 0.60, cash 0.13 |
| `void_rate` | 962 / 92,352 | 0.01 |
| `charges` | DINE_IN 10.00% / 8.00%, DELIVERY 0 / 8.00%, TAKEAWAY 0 / 8.00% | 10% on dine_in; tax 8 |
| `customers` | 500 | count 500, order_share 0.30 (provisional) |
| menu | 61 items, 18 categories; none rounded | items 61 |

Two runs wrote byte-identical files (shasum).

The generated Demo (`generate --archetype=hungry-house --seed=42 --anchor=2026-11-30 --days=7`, then `verify`: valid):
8,427 orders (8,345 completed, 82 voided), **1,204 orders a day** (149 completed an outlet-day), **mean ticket RM 81.05**
(target 82.13), **3.32 lines and 4.56 items per completed order** (EIOS: 2.59 lines, 4.05 items: the generator's quantities
average 1.21 against EIOS's 1.57, so it draws more lines for the same ticket). Customer orders 30.1% of completed.

## Tests

- Pipeline: before 459 passed, 7 failed (none of them this slice's: test_eios_fake_source, test_eios_source,
  test_reshape_hh_order_members ×3, test_tenant_indexes ×2; the map said 5 on main); after 478 passed (+19,
  `test_eios_hh_archetype.py`), the same 7 failed. A full run rewrites three `data-pipeline/docs/dlt_raw_*_handoff.json`
  files (a timestamp); restored with `git checkout`, not part of this slice.
- Core: 250 passed (230 before: +12 BundledArchetypesTest cases, +1 snapshot test, +1 ArchetypeTest case, and the other
  per-Archetype datasets). Three existing tests listed the bundled Archetypes and needed hungry-house added:
  `ArchetypeTest` (the unknown-name message; the naming rule, which now lets a company Archetype take its company's name),
  `GenieIdsTest` (`BRAND_IDS` gains Hungry House), and the CLI's `ArchetypesCommandTest`. `BundledArchetypesTest`
  unchanged, all 12 hungry-house cases pass.
- CLI: 23 passed (23 before, one test's list extended). `php tenant-generator archetypes` shows hungry-house
  (~152 orders an outlet a day).
- README (`tools/tenant-generator/README.md`): "Seven are bundled", and where hungry-house's files come from.

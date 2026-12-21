# Slices 8c and 8d map: delivery and Hungry House's channels

Plan: [plan.md](plan.md), "Hungry House Demo (slices 8a–8g)", rows 8c and 8d. Read also [hh-eios-map.md](hh-eios-map.md)
and [notes-slice-7h.md](notes-slice-7h.md), the last channel change. Branch `feature/hungry-house-demo`. Notes go in
`notes-slice-8c.md` and `notes-slice-8d.md` beside this file.

Line numbers are HEAD `6b6f5a7e`. **8b edits `Archetype.php`, `Generator.php`'s callers and `archetype.py` first: find the
code by name if a line has moved.** `core/` is `tools/tenant-generator/core/`, `dbt/` is `data-pipeline/dbt/dashboard/`.
Figures marked "queried" were read from dev on 2026-12-16, read-only. "Inferred" marks what was not read or run.

**Added after this map (2026-12-16):** `customers.count` is 40,000, set in 8b, not decision B's 26,000. 8d also gives the
Demo's stores Tenant 3's regions: [slice-8b-map.md](slice-8b-map.md), section 2, "Region is the visible gap".

## Goal

The Hungry House Demo (Tenant 9003, `genie` source) has Tenant 3's seven channels and three order types, tied together as
Tenant 3's are, and each Dashboard chart gives a channel the same key and label for both Tenants. Every other bundled
Archetype generates byte-identical files.

**What must change is small:** the generator and its Archetype, five lines of one dbt macro, five labels in the CDP, and
tests. No API, database, PHP service or chart needs a change.

## The split: re-cut by layer

Build two slices, not "delivery" then "channels":

| Slice | What | Files |
|---|---|---|
| **8c: generator** | `delivery` and the five new channels together, the channel drawn by order type, no customer on platform orders, the extractor, the regenerated `hungry-house.yaml` and snapshot | `tools/tenant-generator/**`, `data-pipeline/eios_hh/archetype.py`, its script and test |
| **8d: what reads it** | the genie map and dbt tests, the CDP's labels and tests | `dbt/**`, `apps/cdp/**` |

Why: both features edit the same lines of `Archetype.php`, `archetype.py`, the YAML and the snapshot, and a delivery
platform is only valid once `delivery` exists, so the planned cut does that work twice. By layer the two share no file. 8d
is small enough that separate CDP and Dashboard slices aren't worth it. Order: 8b, 8c, 8d (8d's CDP seeder test needs
8c's Archetype format). **Both land before 8e loads Tenant 9003**: a channel the map lacks is built as `unknown`.

## 1. The target

Queried: `core.fct_orders`, `staging.seed_eios_hh_value_maps`, `staging.seed_eios_value_displays`, `raw_hh_eios.mst_channel`.

| EIOS `channel_id` | EIOS name (`source_channel`) | Canonical `channel` | Label | Genie value | Orders |
|---|---|---|---|---|---|
| `POS` | POS | `pos` | POS | `pos` (exists) | 42,320 |
| `QR` | BYOD | `qr` | BYOD | **`qr`** | 13,736 |
| `KIOSK` | Kiosk | `kiosk` | Kiosk | **`kiosk`** | 8,062 |
| `MOBILE` | Mini Program | `mobile_web` | Mini Program | `mini_program` (exists) | 8,032 |
| `GRABFOOD` | GrabFood | `grabfood` | GrabFood | **`grabfood`** | 13,721 |
| `SHOPEEFOOD` | ShopeeFood | `shopeefood` | ShopeeFood | **`shopeefood`** | 12,373 |
| `FOODPANDA` | FoodPanda | `foodpanda` | FoodPanda | **`foodpanda`** | 8,116 |

| EIOS `service_type_id` | Canonical `order_type` | Label | Genie value |
|---|---|---|---|
| `DINE_IN` | `dinein` | Dine-in | `dine_in` (exists) |
| `TAKEAWAY` | `takeaway` | Takeaway | `takeaway` (exists) |
| `DELIVERY` | `delivery` | Delivery | **`delivery`** (the macro already maps it) |

- The path: `stg_eios_hh_orders.sql` takes the channel's and service type's *names*; `int_orders_canonical.sql` maps them
  with `map_eios_hh_value` (`seeds/seed_eios_hh_value_maps.csv`) and labels them after the union with
  `eios_channel_display` (`seeds/seed_eios_value_displays.csv`). Genie orders join the same union, so **the same alias
  gives the same label.** All seven aliases already have a label.
- Trap: `grab` is also labelled "GrabFood" (EIOS's MK Tenant). Map to `grabfood`, or charts group it apart.
- The proposed names are the ones the CDP's tests already use: `kiosk` (`EarnAndSpendTest.php:78`), `grabfood`
  (`MemberProfileTest.php:251`).

## 2. The generator (8c)

### The joint mix EIOS has

Queried over 8a's food orders (completed, before 2026-09-01, with a food or drink line: 84,093), which is the population
every other measured field uses:

| | pos | qr | mini_program | kiosk | grabfood | shopeefood | foodpanda | Order type's share |
|---|---|---|---|---|---|---|---|---|
| `DINE_IN` (44,440) | 28,694 | 7,449 | 4,764 | 3,533 | 0 | 0 | 0 | 52.85% |
| `TAKEAWAY` (11,337) | 7,278 | 1,933 | 1,233 | 893 | 0 | 0 | 0 | 13.48% |
| `DELIVERY` (28,316) | 0 | 0 | 0 | 0 | 10,873 | 11,512 | 5,931 | 33.67% |

The tie is exact in all 106,360 orders: **every platform order is `DELIVERY`, and every `DELIVERY` order is a platform's.**
In whole percents (8a's largest-remainder rule), which the extractor should write:

```yaml
  channel_mix:                         # by order type: a delivery platform only delivers
    dine_in: { pos: 0.64, mini_program: 0.11, qr: 0.17, kiosk: 0.08 }
    takeaway: { pos: 0.64, mini_program: 0.11, qr: 0.17, kiosk: 0.08 }
    delivery: { grabfood: 0.38, shopeefood: 0.41, foodpanda: 0.21 }
  order_type_mix: { dine_in: 0.53, takeaway: 0.13, delivery: 0.34 }
```

### The design: the channel is drawn given the order type

`DayOrders::order()` draws the order type first, in the `orders:` stream (`core/src/Generation/DayOrders.php:70`), and
the basket, completion time and service charge follow from it. `Channels::assign()` draws later, from its own `channels:`
stream (`Channels.php:37-45`). So make the channel's mix depend on the order type already on the order. Drawing the
channel first would reorder the `orders:` stream and change every Archetype's files.

**`core/src/Archetype/Archetype.php`**
- `CHANNELS` (:26) gains `qr`, `kiosk`, `grabfood`, `shopeefood`, `foodpanda`, after the existing three.
- New `public const ORDER_TYPES = ['dine_in', 'takeaway', 'delivery'];`, used at :126 in place of the literal list.
- New `public const DELIVERY_PLATFORMS = ['grabfood', 'shopeefood', 'foodpanda'];`
- `channel_mix` (:209) takes either form, told apart by its keys:
  - **flat**, as now: `$business->mix('channel_mix', <CHANNELS without DELIVERY_PLATFORMS>)`, the same for each order type;
  - **by order type**: one mix for each order type in `order_type_mix`, no more and no fewer. `dine_in` and `takeaway`
    allow the channels without the platforms; `delivery` allows all (a restaurant's own riders are plausible).

  `Node::mix()` (`Node.php:160`) then refuses a platform anywhere but under `delivery` by itself:
  "business.channel_mix.dine_in.grabfood is an unknown key". Put it in
  `private static function channelMixes(Node $business, array $orderTypeMix): array` (order type => channel => share).
- `channelMixOf(string $orderType): array` is new, for `Channels`. `channelMix(): array` (:281) stays as the overall mix:
  a flat mix returned as it is (the tests compare with `toBe`), else Σ order type share × channel share. Its readers are
  `ArchetypesCommand.php:69` and the tests.

**`core/src/Generation/Channels.php`**
- The constructor keeps one filtered mix (shares above 0) per order type; `assign(array $orders, Faker $faker): array`
  keeps its signature and uses `$order['order_type']`'s. One `Draw::weighted` per order, none when that order type's mix
  has one channel. A flat mix therefore draws exactly what it draws today.
- The existing `ChannelsTest` rows have no `order_type` (:33, :49): add one.

**`core/src/Generation/DayOrders.php`**
- `COMPLETION` (:23) gains `'delivery' => [20 * 60, 45 * 60]`, by hand. EIOS's times are 15 to 26 minutes for every type
  (queried), so mock. Nothing charts it: the Dashboard's Delivery Time is synthetic, from the order's ID
  (`dbt/macros/mart_rows/order_lifecycle_rows.sql`, `synthetic_delivery_seconds`). It decides only when a late order is
  complete enough to load.

**Service charge:** no change. `serviceChargeOrderTypes` (:130-137) names `dine_in` only, as EIOS does (0 on every
`DELIVERY` and `TAKEAWAY` order, queried), and `Basket::solve` (`Basket.php:31-35`) reads that share, still 0.53.

**Customers: platform orders carry none.** Tenant 3 (queried): all 34,210 platform orders have `customer_id` 0, the
Walk-in, which is not in `mst_customer`; 70,846 of 72,150 other orders (98%) name a customer. hh-eios-map.md's "every order
has a `customer_id` (mock)" misses this: correct that line, and the "EIOS's 100% is mock" comments.
- `Generator.php:59-65`: assign channels before customers. Each stream is reseeded before it is drawn, `Channels` reads
  only `order_type` and `Customers` only `status` and (now) `channel`, so the swap changes no byte elsewhere. Prove it with
  the hashes below.
- `Customers::assign()` (`Customers.php:98`): skip an order whose channel is in `DELIVERY_PLATFORMS`, as a voided one is
  skipped, before any draw.
- `customers.order_share` becomes the share of completed orders *that can carry a customer*. With no platforms that is the
  same number. For Hungry House 0.30 becomes about 20% of all completed orders.

**Format:** no change. `Schema::ORDER` has both fields, and `Verification.php:293` asks only for non-empty strings. Keep
it so: the format doesn't own the vocabulary, the Archetype does. `FormatVersion` stays 0.1.

**`Generator::VERSION` stays `0.2.0`.** The README's rule is to bump it "when existing Demo Tenants change"; none does, and a
bump would rewrite every manifest. `hungry-house` is in no Registry yet, and its Archetype hash changes anyway.

**Don't edit another Archetype's YAML, comments included.** The manifest holds the hash of the file's bytes, so a comment
fix makes Kopi Lane's files stale and asks for a reset. Their `order_share` comment stays as it is.

### Proof of byte-identity

As in notes-slice-7h.md: before any edit, generate bubble-tea, cafe, family-restaurant, kopitiam, kopitiam-chain and mamak
at seeds 42 and 7, anchor 2026-11-30, 28 days, and hash every file. After the change the hashes must be equal.
`kopitiam-chain` has no committed snapshot, so only this covers it.

### The extractor: `data-pipeline/eios_hh/archetype.py`

- `ORDER_TYPES` (:34): `DELIVERY` → `delivery`. `CHANNELS` (:35): the table in section 1. `ORDER_TYPE_KEYS` and
  `CHANNEL_KEYS` (:53-54) gain the new values. Drop the "Provisional" comment above them.
- `Measures.channels` (:120) becomes service type → channel → food orders. The script's query
  (`scripts/hh_eios_archetype.py:118`) becomes
  `select service_type_id, channel_id, count(*) from food_orders group by 1, 2`; its summary (:177) follows.
- A pure function, `channel_mixes(measures) -> dict[str, dict[str, Decimal]]`: group by the generator's order type, then
  `mapped()` and `whole_percents()` per group. Stop if a platform has orders outside `delivery`.
- `render_archetype` (:297-326): write the nested block above; drop `channel_mix` and `order_type_mix` from the
  PROVISIONAL header and their comment; reword `order_share`'s comment.
- Rerun the script to write the YAML. Never edit it by hand. `average_ticket`, charges and menu must not move.

### Known differences from Tenant 3 (for the notes)

The Demo has one average ticket. EIOS's differs by channel (food ticket RM 98 on GrabFood and ShopeeFood, RM 42 to 44 on
FoodPanda, Mini Program and Kiosk), so **shares of orders will match Tenant 3's and shares of net sales won't**: Tenant 3's
POS is 39.8% of orders and 35.6% of net sales, BYOD 12.9% and 19.6%.

## 3. The CDP (8d)

**Does the real POS API need to accept the new values? It already does. Don't change the contract.**
`OrderCompleted.v1.schema.json:14-15` has `channel` and `order_type` as free strings of 1 to 30 characters, with
`delivery` among the examples. The only refusal is `Producer::owns()` (`Producer.php:20`): Genie POS may not send
`mini_program`. The seeder writes rows directly, so that rule doesn't touch it.

| Place | Verdict |
|---|---|
| `pos_orders.channel`, `order_type` (`2026_10_21_000001_create_pos_tables.php:63-64`) | `string(30)`; no check constraint names either (queried) |
| `DemoTenantSeeder.php:333-339` | copies both; a null `customer_ref` gives a null `member_id` |
| `ApplyPosEvent.php:88-89` | copies both |
| `LoyaltyChannel::ofOrder()` | any channel it doesn't know is the till's, on purpose. A platform order has no Member, so it earns nothing |
| `App\Customer\Vouchers\OrderType` | a Voucher's terms, not an order's type; has `delivery` |
| CDP dbt (`stg_cdp__pos_orders`, `cdp_orders_daily`, `cdp_member_daily`, `cdp_member_profile`, `cdp_points_channels_daily`) | text, grouped; no `accepted_values` on an order's channel or type |
| Filters and Segment choices (`OrderLedger.php:108`, `SegmentFacts.php:450-464`) | read from the Tenant's own orders |
| `orderTypeLabel` (`resources/js/members.ts:91`) | has Delivery |
| CSV exports | write the raw value, as they do for `mini_program`; leave |
| **`salesChannelLabel` (`resources/js/segments.ts:120`)** | **mislabels: shows `grabfood`, `qr` and the rest as raw codes. The one fix** |

**The change:** add to `salesChannelLabel`: `qr` "BYOD", `kiosk` "Kiosk", `grabfood` "GrabFood", `shopeefood`
"ShopeeFood", `foodpanda` "FoodPanda". `orderChannelLabel` (`loyalty.ts:55`) falls back to it, so every screen follows. Add
"Kiosk" and "BYOD" to `lang/ms.json` and `lang/zh_CN.json`. Leave "Mini program" and "App" worded as they are.

**`qr` differs from the prototype.** `CDP Prototype v1.1/products.js:28-29` rolls `MOBILE` and `QR` into one "Mini
Program" channel. Labelling it "BYOD" needs a row in `docs/plans/customer-data-platform/deviations.md` (decision A).

## 4. The Dashboard (8d)

**The change:** `dbt/macros/map_genie_value.sql`, `genie_value_maps()['channel']` gains five identity entries: `qr`,
`kiosk`, `grabfood`, `shopeefood`, `foodpanda`. Update its comment. Both layers read the macro, so the speed layer follows.

| Place | Verdict |
|---|---|
| `stg_genie_orders.sql:55-56` | uses the macro; no change |
| `accepted_values` | none on an order's channel or order type |
| `tests/assert_channel_aliases.sql` | its loop checks each genie alias has a label; extend (below) |
| `tests/assert_hh_channel_lists_name_hh_channels.sql`, the `seed_eios_hh_*` campaign, reward and tier lists | Tenant 3's synthetic data only: `int_hh_synthetic_campaign_attribution` reads `stg_eios_hh_orders` |
| `dim_product_list_prices.sql:42-53` | reads EIOS price tables only; the Demo has no rows there |
| `MemberFunnel::MINI_PROGRAM_CHANNELS` (`MemberFunnel.php:31`) | unchanged: Tenant 3's BYOD doesn't count as App Users either. Genie orders carry no customer (`stg_genie_orders.sql:69`), so the Demo's is 0, as Kopi Lane's |
| `DashboardFilterOptions.php:58, 128` | options from the alias seed, kept to the Tenant's own values |
| AI API | `Channel` and `OrderType` are enums built per Tenant (`DocumentAiCards.php:70-72, 135`, `CardFilters.php:67`); no list |
| Vue | no channel list, colour or icon keyed by channel found |

**New on the Demo:** the Delivery Time cards fill in, since `delivery` orders exist (`order_lifecycle_rows.sql`). Kopi
Lane's stay empty.

## 5. Demo data tests and `bin/demo-tenant`

Nothing assumes three channels or two order types: `tests/demo/*.sql`, `bin/demo-tenant`, both `CheckDemoTenant.php` and
`core/src/Check` count orders and money by date or hour and never name a channel. `genie/source.py:115-116` copies both.

That is also a gap: an unmapped channel still reconciles, and shows as "Unknown". Add
`dbt/tests/demo/assert_demo_orders_have_known_channels.sql`: one row per Demo Tenant, source channel and source order type
in `fct_orders` whose `channel` or `order_type` is `unknown`. The folder is already tagged `demo`.

## 6. Tests

**8c, core** (`cd tools/tenant-generator/core && vendor/bin/pest | tail -n 25`)
- `ArchetypeTest`: the nested mix loads; `channelMixOf` and the overall `channelMix`; refuses a platform under `dine_in`, a
  platform in a flat mix, a missing order type, one not in `order_type_mix`, and a mix not summing to 1. Its "unknown
  channel" case (:39) uses `kiosk`, now valid: use `beep`.
- `ChannelsTest`: a nested mix over 20,000 orders, each share within ±0.01 of its order type's; no platform outside
  `delivery`; a one-channel order type draws nothing; the nested twin of a flat mix gives the same bytes but for the
  manifest's Archetype hash.
- Customers: no platform order has a `customer_ref`.
- `BundledArchetypesTest`: the `order_share` test (:92) divides by completed orders not on a platform; new: each order
  type within ±0.02 of its share, and no platform order that isn't `delivery`.
- `SnapshotTest`: only `hungry-house`'s manifest is regenerated; the other six don't change.

**8c, CLI and pipeline**
- `cd tools/tenant-generator && vendor/bin/pest | tail -n 15`.
- `cd data-pipeline && uv run pytest tests/test_eios_hh_archetype.py tests/test_genie_source.py -q | tail -n 15`: the
  nested `Measures`, the mixes by order type, a platform outside `DELIVERY` stopping the script. The script run twice
  writes the same bytes.

**8d, dbt** (how 7h ran them, and on which database: notes-slice-7h.md, "dbt")
- `genie_orders_channels` (`models/staging/genie.yml:107`): the five new channels, and an order type of `delivery`.
- `assert_channel_aliases.sql`: **the parity check.** For each of the seven pairs (EIOS name, genie value) and the three
  order types, `seed_eios_hh_value_maps`'s alias must equal `genie_value_maps()`'s. Extend the label loop to order types.

**8d, CDP**
- `DemoTenantSeederTest`: a fixture from the kopitiam with a nested mix (same `str_replace` as `demoTenantFixture`, :41);
  its platform orders are stored with their channel, `delivery` and no Member.
- `ProcessPosEventTest`: Genie POS reports a `grabfood` `delivery` order with no member, and it is accepted as sent. It
  pins that the contract needs no change.
- Vitest: `salesChannelLabel` for each new channel, and an unknown one still as itself. There is no `segments.test.ts` yet.
- `composer test` in apps/cdp, after telling the user (main checkout). The Dashboard has no PHP change.

## 7. Docs

- 8c: `tools/tenant-generator/README.md` (:230-237: a platform order never carries a customer, so a channel can now decide
  one other field); plan.md's Archetype example (:131-137), "Channels", "Customers" and the 8c and 8d rows; hh-eios-map.md's
  Customers row.
- 8d: the CDP deviations row; the plan's log.

## 8. Decisions

**For the user. Neither blocks the build.**

**A. QR orders' name in the CDP**
- **Decision:** what the CDP calls Hungry House's QR orders.
- **Options:** (a) "BYOD", its own channel, as the Dashboard shows it; (b) part of "Mini Program", as the CDP prototype does.
- **Recommendation:** (a), so both apps agree.
- **If you don't answer:** (a), with a row in deviations.md.
- **Details:** section 3.

**B. How many customers the Demo has (8b or 8e)**
- **Decision:** whether the Demo keeps EIOS's 500 customers at 10,000 orders a day.
- **Options:** (a) about 26,000; (b) 500, as Tenant 3.
- **Recommendation:** (a): with 500, each would order about four times a day.
- **If you don't answer:** (a), set by hand in the extractor.
- **Details:** 9,900 completed × 66% not on a platform × 30% ≈ 1,960 customer orders a day. 26,000 gives each about one
  order every 13 days, `kopitiam-chain`'s rhythm (40,000 customers).

**Calls made here, for the notes:**
1. The channel is drawn given the order type; `channel_mix` takes a flat or a nested form. No new Archetype key.
2. Platform orders carry no customer, as Tenant 3's; `order_share` is of the orders that can.
3. `delivery` completes in 20 to 45 minutes, by hand.
4. One average ticket for every channel. A ticket per channel would need a basket solved per channel: later, if a demo needs it.
5. The POS contract, the format version and `Generator::VERSION` don't change.

**Left alone:** the Mini Program contract's `pickup` order type isn't in the genie map, so it would show as Unknown. No Demo
writes it; a real `genie` loader will need it.

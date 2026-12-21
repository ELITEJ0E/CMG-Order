# Slice 8d notes: what reads Hungry House's channels, and its regions

Plan: [plan.md](plan.md), row 8d. Maps: [slice-8cd-map.md](slice-8cd-map.md) (the 8d parts) and
[slice-8b-map.md](slice-8b-map.md), section 2. `dbt/` is `data-pipeline/dbt/dashboard/`.

**State (2026-12-16): built, not committed.** Regions by option A. Results are in "Build log" at the end, their output in
[notes-slice-8d-output.txt](notes-slice-8d-output.txt). The sections before it are the plan; "Trial" in them is the planned
dbt edit made in a scratch copy of the project and read on dev over a read-only connection.

## Regions

**Where:** a third branch in `dbt/models/intermediate/int_outlet_display_aliases.sql`, which already holds Tenant 3's
join. `int_outlets_canonical` takes `seed_region_name` from it, so no other model changes.

```sql
union all

select
    cast(null as text) as display_name,
    cast(null as text) as override_region,
    nullif(btrim(seed.region_name), '') as seed_region_name,
    cast(null as text) as seed_postcode,
    cast(null as date) as seed_start_operation_date,
    outlets.source_outlet_id,
    outlets.data_source_id,
    outlets.outlet_name
from {{ ref('seed_eios_hh_outlets') }} as seed
inner join {{ ref('stg_genie_outlets') }} as outlets
    on upper(btrim(outlets.outlet_name)) = upper(btrim(seed.outlet_name))
where outlets.tenant_id >= {{ shared.first_demo_tenant_id() }}
```

- **Only the region is taken.** The Demo's files carry its names, postcodes and opening dates; Tenant 3's branch also
  supplies a postcode and an assumed opening date of 2020-01-01, which the Demo must not get.
- **Real `genie` Tenants never match:** `first_demo_tenant_id()` (9001) is the rule the Demo data tests already use.
- **Between Demos a shared name is harmless:** the names are places, so a Demo's "Cyberjaya" is Central whoever it copies.
- **Kopi Lane (9001) and Thong Kee (9002):** no name matches, so both stay without a region, as today.
- **A store with no match** has a null region and shows as "Unassigned" (or "Other" in the outlet filter). For a Demo
  with named stores that is a mistake, and the demo data test below reports it.

**The choice**

| | Option | For | Against |
|---|---|---|---|
| **A** | The branch above | One model, no new data; a second Demo of Hungry House's stores needs nothing | Joined by name. A Demo of another company's stores needs a `seed_demo_outlet_regions` (name, region) unioned into the branch's seed: one line of SQL |
| B | The region in the data: Archetype store, `outlets.jsonl`, `genie` payload, staging | No join by name; a second Demo writes its regions in its own Archetype | Changes the format, whose keys are checked exactly (`Verification::hasKeys`), so the key must be optional or every Demo's files change; also the extractor, the Archetype and its snapshot, all 8c's files |
| C | From the outlet's state | No list at all: Tenant 3's region is a function of its state, for all 12 states | Gives Kopi Lane and Thong Kee a region, so existing Tenants change |

**Recommended: A.** Take B if Genie POS itself comes to send a region: the Demo should then send it the same way.

## Order of edits

Tests first in each step; see them fail, then edit.

1. **Channels, dbt.** `macros/map_genie_value.sql`: `qr`, `kiosk`, `grabfood`, `shopeefood`, `foodpanda`, each to
   itself, and the comment. Docs in `models/staging/genie.yml`.
2. **Regions, dbt.** The branch above and the model's comment; `seeds/properties.yml` (`seed_eios_hh_outlets`);
   `data-pipeline/docs/HH_EIOS_SEED_SUBSTITUTES.md` ("Outlet display name + region").
3. **Demo data tests**, and their line in `data-pipeline/dbt/README.md`.
4. **CDP.** `resources/js/segments.ts`, `salesChannelLabel`: "BYOD", "Kiosk", "GrabFood", "ShopeeFood", "FoodPanda".
   Kiosk and BYOD through `__()`, with entries in `lang/ms.json` and `lang/zh_CN.json`; the platforms are brand names,
   plain strings. A row in `docs/plans/customer-data-platform/deviations.md` for BYOD.
5. **The proof** again, on the real edits. Then plan.md's log.

## Tests to write first

| Test | Checks |
|---|---|
| `genie_orders_channels` (unit, `genie.yml`), extended | the five new channels, and `delivery` |
| `tests/assert_channel_aliases.sql`, extended | for the seven channels and three order types, the alias the genie map gives equals the one `seed_eios_hh_value_maps` gives Tenant 3; every genie order type has a label |
| `demo_outlets_take_hungry_house_regions` (unit, new, on `int_outlet_display_aliases`) | a Demo store with Tenant 3's name gets its region and null for the rest; the same name on a real `genie` Tenant (42) gives no row; nor does a Kopi Lane store; Tenant 3's own row is unchanged |
| `tests/demo/assert_demo_orders_have_known_channels.sql` (new) | no Demo order in `fct_orders` has channel or order type `unknown`; a row per Tenant and source value |
| `tests/demo/assert_demo_outlets_have_regions.sql` (new) | a Demo Tenant with a region on any outlet has one on every outlet; a row per outlet without. Passes for Kopi Lane, which has none |
| `data-pipeline/tests/test_demo_outlet_regions.py` (new) | each store in `hungry-house.yaml` is in the seed with a region. Covers what the demo test can't see: no store matching at all |
| `DemoTenantSeederTest` (CDP) | a fixture with 8c's nested mix: platform orders stored with their channel, `delivery` and no Member |
| `ProcessPosEventTest` (CDP) | a `grabfood` `delivery` order from Genie POS with no member is accepted as sent |
| `resources/js/segments.test.ts` (CDP, new) | each label, through `orderChannelLabel` too; an unknown channel still shows as itself |

Both demo tests need `tenant_id` and `problem` columns, which the runner's message reads. `test_demo_data_tests.py` asks for
at least two Demo tests and one freshness test, so it needs no edit.

## Proof that no existing Tenant changes

**Method:** compile all models before and after, and compare the SQL: a model whose SQL and inputs are the same builds the
same table. Then run the changed models' selects, before and after, in one read-only transaction on dev, and compare row
counts and a sum of row hashes per Tenant. It builds nothing, and covers every row rather than a sample.

**Trial result:** the method works and the planned edits pass.
- Nine models' SQL differs, by added lines only. Four are built: `fct_orders`, `fct_speed_orders`, `dim_outlets` and the
  view `dim_outlet_geo`. The other five are inlined in them: `stg_genie_orders`, `int_orders_canonical`,
  `int_outlet_display_aliases`, `int_outlets_canonical`, `int_outlet_location_normalized`.
- Counts and hashes are equal for every Tenant, in 69 s:

| | Tenant 1 | 3 | 9001 | 9002 |
|---|---|---|---|---|
| Orders (`int_orders_canonical`) | 2,187,266 | 106,360 | 26,066 | 915,402 |
| Outlets (`int_outlets_canonical`, `int_outlet_location_normalized`) | 26 | 78 | 1 | 25 |

- With simulated outlets added to the query, Tenant 9003 gets Tenant 3's split (Central 45, South 12, East Malaysia 10,
  North 8, East Coast 3) and keeps its own opening dates; a made-up store gets none; Tenant 42 with the same 78 names
  gets none.

**In step 2:** the same on the real edits. The unit tests, the seeds and `assert_channel_aliases` write, so they run in a
scratch database of my own on dev's Postgres, `genie_scratch_8d`, dropped afterwards. It also takes copies of the small
outlet tables and a few generated days of the Demo, to build `dim_outlets` and check the channels of real files.

**CDP:** its warehouse holds only `pos`, `mini_program` and `app` today, for all three Tenants, so no existing label changes.

## Every place that shows a channel or a region

**Dashboard: no PHP or Vue change.** Labels and regions are data.

| Place | Shows | Change |
|---|---|---|
| Channel and order type filters (`DashboardFilterOptions`) | the Tenant's own values, labelled from the display seed | none |
| Sales by channel, the Sales Mix pages, measure breakdowns (Sales, Operations), outlet and item details | labels from the marts | none |
| Delivery Time cards | fill in for the Demo: it has `delivery` orders | none |
| Members: App Users, joined-through | empty for the Demo: `stg_genie_orders` carries no customer, as for Kopi Lane | none |
| AI data API | channels and order types listed per Tenant | none |
| Outlet filter and picker (`outlet-regions.ts`), filter pill | `region_name`, else "Other" | none |
| Same-store growth, sales per outlet, all outlets, Mix by region, item and outlet details, outlet operations | `DimOutlet::region()`, else "Unassigned" | none |
| Outlet map, Members by region | the postcode's state, not the region | none |
| Languages | channel labels and regions are shown as stored in en, ms and zh_CN, for Tenant 3 too | none |
| Tests | use their own fixtures; none lists all channels or regions | none |

**CDP: one function.** It has no regions ("The CDP knows no regions", `campaignBuilder.ts:432`).

| Place | Label from | Change |
|---|---|---|
| All Orders (column, filter), an Order, a Member's Orders, Members and a Member (preferred channel), Segment conditions and contribution, Lifecycle (Recency, Funnel, Measure), Ordering Habits, Vouchers, Referrals | `salesChannelLabel` | **the five labels** |
| Points tab, Points Issued, Cash Uses, Recency band drawer, Segments list | `orderChannelLabel`, which falls back to it | follows |
| Order types | `orderTypeLabel`: has Delivery | none |
| Loyalty Rules, Loyalty API | the programme's own three channels, not an order's | none |
| CSV and Member exports | the raw value, as for `mini_program` | none |
| Languages | ms and zh_CN lack Kiosk and BYOD | **add both** |

## Problems with the maps

1. **8b map, "a third branch joining the same seed":** copying Tenant 3's branch would also bring its display name,
   postcode and assumed opening date. Take the region only.
2. **8b map doesn't say what stops a real `genie` Tenant matching.** The Demo Tenant condition does.
3. **Neither map says `dim_outlets` is incremental:** it rewrites an outlet only when it is loaded again. If 9003 were
   loaded before 8d, its regions would wait for its next load. 8d before 8e, as planned, avoids this.
4. **8cd map, the languages:** the CDP's test that every string is translated is skipped ("Translations are paused"), so
   nothing fails if the two entries are missing. Check them by eye.
5. **"As Tenant 3's do" has limits:** Dashboard Members pages stay empty for the Demo, and its shares of net sales by
   channel differ (one average ticket). Both are known and outside this slice.

Checked and right: all 78 Archetype store names are in the seed; the display seed has all seven channels and three order
types; Tenant 3's region counts; only `stg_genie_orders` and `assert_channel_aliases` use the genie map.

## Build log

Each new test of a change failed before its edit. The two CDP PHP tests passed from the start: they pin that storing the
new channels needs no change.

- **Proof on the real edits:** the trial's result again: the same nine models differ, by added lines only, and the counts
  and hashes are equal for Tenants 1, 3, 9001 and 9002. Both new demo tests find nothing on dev's marts as built.
- **On real files:** two generated days of the Demo (21,169 orders) in `genie_scratch_8d`. All seven channels and three
  order types are labelled as Tenant 3's, and each of the 78 stores has the region and postcode of Tenant 3's store of
  that name. With one store renamed and an unknown channel and order type put in, both demo tests fail.
- **Languages:** the strings `salesChannelLabel` translates were looked up in `ms.json` and `zh_CN.json` by a script: none
  is missing. Kiosk is "Kiosk" and "自助点餐机"; BYOD stays "BYOD" in both.
- **`genie_scratch_8d` is dropped.**

**Different from the plan:**
- `fct_orders` doesn't keep the source's order type, so for an unknown one the demo test names the source channel only.
- The unit test for regions is in a new file, `models/intermediate/int_outlet_display_aliases.yml`.

**Not run:** Python lint (ruff isn't installed in the pipeline's environment); the apps' whole PHP suites; a real load of
Tenant 9003 through the runner, which is 8e's.

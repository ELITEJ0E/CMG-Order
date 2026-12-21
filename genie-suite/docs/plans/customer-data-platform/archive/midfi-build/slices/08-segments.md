# Slice 8 — Segments

**Outcome:**
- Staff with `segments.build` build a Segment from rules over Member facts: every line must match, and a line can be a group where any one condition is enough.
- While they edit, the builder shows a live count of matching Members and how many of them can be reached on each channel. Staff who may see personal data also see a sample of the Members.
- Saving creates a new, unchangeable version of the Segment. Campaigns (slice 10) will name the version they used.
- Rules run against the warehouse member-profile marts, which dbt refreshes nightly (D1, revised 2026-10-22; D12).
- Genie's prebuilt Segments are ready for every Tenant (D7), and each Segment's membership is recorded daily (D8).
- Built as 8a, 8a2 (tier and points, D14), 8b and 8c (D9).

## Decisions (with the user, 2026-10-21)

| # | Question | Decision |
|---|---|---|
| D1 | Where Segment rules run | **In the warehouse, as approved at Gate 2** (revised by the user, 2026-10-22, reversing the 2026-10-21 answer "CDP database"). dbt builds the member-profile mart from `raw_cdp`, and the CDP compiles rules to SQL against it.<ul><li>**The live preview still works:** a rule change runs a new query against the mart, so the count and the Member list change as staff edit. Only the facts underneath are as old as the last refresh (daily, as the user decided on 2026-10-22, replacing hourly; to be discussed further).</li><li>**The mart holds no personal data** (`raw_cdp` carries IDs and events only). The preview takes the matching Member IDs from the mart and reads names from the CDP database.</li><li>**This slice builds the missing path:** the `raw_cdp` load from the CDP database, the dbt models and mart, a daily refresh (the pipeline has no scheduler yet; ADR-003's checklist is unbuilt), and a read-only warehouse connection for the CDP.</li><li>No new ADR is needed: Gate 2's architecture stands.</li></ul> |
| D2 | Facts in v1 (S1) | **Visits and spend, where and how, Lifecycle Stage, and profile and consent** (the catalogue is under *Pieces*).<ul><li>**Items and categories ordered wait.** They need order lines, which the CDP does not keep. `OrderCompleted` carries the lines, so the CDP could keep the item and category IDs of each order later.</li><li>**Tier and points balance** wait for slice 6.</li></ul> |
| D3 | Lifecycle Stage (revised 2026-10-27) | **Judged against each Member's own rhythm,** as in the user's Segments prototype (kept outside the repo), on the mart's as-of date. *Usual gap* is the median number of days between a Member's own Visits, up to their last one.<ul><li>**Stages:** *Never visited* (no Visit); *Active* (quiet for up to 2× their usual gap); *Lapsing* (more than 2×, up to 3×); *At risk* (more than 3×, up to 4×); *Dormant* (more than 4×, or quiet for more than 180 days).</li><li>**Guardrails:** with fewer than 3 Visits there is no rhythm yet, so a fixed 14 days stands in (the prototype's calibrated value): Active up to 28 days quiet, Lapsing to 42, At risk to 56. The same for every Tenant, so S4 holds and a stage never moves because other Members changed (the user, 2026-10-27, rejecting the Tenant's own typical gap). The gap is held between 7 and 45 days.</li><li>The multiples, the stand-in, the clamp and the 180 days are fixed (S4) and the same for every Tenant. They are defined once in dbt.</li><li>**The Dashboard moves to the same definition in a later slice,** so the two products agree. Until then the Dashboard's fixed churn bands (30 and 60 days) differ from the CDP's.</li><li>Replaces the 2026-10-21 decision (the Dashboard's fixed bands, including a *New* stage). New Members are a prebuilt Segment instead (D7).</li></ul> |
| D4 | Rule shape | **Every line must match (AND), and a line can be a group where one condition is enough (OR).** One level of groups only, so `A AND (B OR C)` can be built but `(A AND B) OR (C AND D)` cannot. |
| D5 | Versions (S3) | **Each save that changes the rules creates a new version.** Versions never change, so a Campaign that names one always means the same rules. Renaming a Segment does not create a version. A Segment is archived, never deleted, because a Campaign may name one of its versions. |
| D6 | Window facts (2026-10-27) | **One path.** `visits`, `spend`, `average_spend` and `visited_outlet` over the last N days are summed from a per-Member-per-day mart when the query runs, for every N. Presets (28, 63, 91, 182, 364 days) are shortcuts in the builder only.<ul><li>Facts with one value per Member (first and last Visit, joined, birth month, consent, favourite outlet, main channel and order type, Lifecycle Stage, usual gap, top outlet share, totals ever) are columns of the member-profile mart.</li><li>**Every window counts back from the mart's as-of date** (its last refresh), not from today, so a missed refresh never shrinks a window.</li><li>Measured against the 50,000-Member, 1,000,000-order target. If a window misses it, it is precomputed into a column behind the same compiler; the rule format and the meaning do not change. Option rejected: preset columns plus the daily table for a custom N (`CDP_HANDOFF.md` §10, removed on 2026-10-30; in git at `65049c3`), because the same fact would have two compile paths that must agree.</li></ul> |
| D7 | Prebuilt Segments (2026-10-27) | **Prebuilt Segments are data, not code, and only Genie changes them.** Their rules use the same format as a Tenant's own Segments (`CDP_HANDOFF.md` §10).<ul><li>Genie keeps their definitions in the repo. A release syncs them, and a changed definition becomes a new version for every CDP Tenant, so a Campaign that names an older version still means the same rules.</li><li>Tenants use them as they are. To change one, staff duplicate it into a Segment of their own.</li><li>**The first set** (the user, 2026-10-27, a few general ones from the prototype): <em>Weekly Regulars</em> (usual gap ≤ 7 days), <em>Fortnightly Regulars</em> (8–14), <em>Monthly Regulars</em> (15–30), <em>Occasional Visitors</em> (> 30), <em>New Joiners</em> (joined in the last 90 days AND ≤ 3 Visits ever), <em>Lapsing</em> and <em>Dormant</em> (Lifecycle Stage, D3), <em>Single Outlet Loyalists</em> (≥ 90% of Visits in the last 364 days at one outlet), <em>Birthday This Month</em>.</li><li>This adds two facts with one value per Member: `usual_gap_days` (the median gap between a Member's Visits; none under 3 Visits) and `top_outlet_share` (the share of Visits in the last 364 days at their most-visited outlet).</li><li>The prototype's other Segments wait for data v1 lacks (items and categories, time of day, baskets, loyalty, promotions). Its value Segments wait too: a fixed RM amount does not suit every Tenant. RFM is not in the first set.</li></ul> |
| D8 | Membership history (2026-10-27) | **Recorded daily.** After each refresh, a job runs the latest version of every Segment that is not archived and records when each Member entered and left it, with the version that matched (`CDP_HANDOFF.md` §10).<ul><li>Stored in `genie_cdp` with Member IDs only, and loaded into the warehouse through `raw_cdp`, so Campaign ROI (slice 11) and customer analytics (slice 12) can use it in dbt. The CDP's warehouse connection stays read-only.</li></ul> |
| D9 | Split (2026-10-27) | **Three slices:**<ul><li>**8a, the warehouse path:** the `raw_cdp` load, the dbt member-profile and daily marts, the daily refresh, and a read-only warehouse connection.</li><li>**8b, the builder:** the fact catalogue, the rules and their compiler, the live count, versions, and prebuilt Segments.</li><li>**8c, membership history:** the daily run of every Segment (D8).</li></ul>PDPA deletion is a slice of its own after slice 8 (slice 14), and must reach the warehouse and the membership history. |
| D10 | What the live count shows (P1, 2026-10-27) | **The matching Members, and how many of them have consent on each channel** (SMS, email, WhatsApp). Counts are worked out on each request and never stored. With `members.view_personal`, a sample of 20 matching Members (name and last Visit), linking to their profiles. The Marketer role has no personal data, so it sees counts only. |
| D11 | Outlet, channel and order type values (P2, 2026-10-27) | **The values found in the Tenant's POS Orders,** offered as choices. They are opaque POS IDs (e.g. `OUT-12`). Names come with the menu and outlet read from POS (contract §5, slice 7); stored rules keep the IDs, so nothing migrates then. |
| D12 | Refresh (2026-10-27) | **Daily, early in the morning Malaysia time, the same for every Tenant, set in config.** It runs as the CDP's step of the Dashboard's nightly batch build, at `SYNC_DAILY_AT` (03:00); the user's 04:00 became this while designing (see *Refinements*). The builder shows when the facts were last refreshed. A failed run leaves the last good marts in place, and the next night's run catches up. Refreshing per Tenant after its business day closes was rejected for now: the pipeline has no per-Tenant scheduling. |
| D13 | The Compare view (2026-10-27) | **Slice 12.** The prototype's Segments page also compares Segments: a value map, side-by-side cards and figures for each Segment (visits per month, average order value, day part). It comes with customer analytics, when charts and KPI cards move to `@genie/ui`, and draws on 8c's membership history. Slice 8 builds the Segment list, the builder and versions. |
| D14 | Tier and points (2026-10-27, after 8a) | **Built before the builder, as 8a2.** Slice 6 is built, so the facts D2 held back join v1: **the current tier** (and when it was reached), **the points balance**, **points earned and redeemed in the last N days**, and **points expiring soon**.<ul><li>**As of the last Closed Day,** like every other fact (the user chose this over the live values at load time). The tier and balance are rebuilt from the tier changes and the points ledger up to the as-of date, so a Segment never mixes yesterday's Visits with today's balance.</li><li>**Except points expiring soon:** a lot's remaining points are not kept as history, so they are the lots' remaining points when loaded, counted from the as-of date.</li><li>Revises D2 and S1's 2026-10-27 note.</li></ul> |

## Refinements found while designing (2026-10-27)

- **Where the facts come from.** `02-architecture.md` builds the member-profile mart from `raw_cdp` and `raw_genie_pos`. POS does not exist yet, so slice 8 reads the CDP's POS Orders, which `raw_cdp` carries: outlet, channel, order type, business date, amount collected, version and void, with no lines and no personal data (ADR-018, slice 5's D7). These are the same records the Member profile shows. Items and categories (D2, later) come from `raw_genie_pos` when it exists.
- **When the refresh runs (D12).** The Dashboard's nightly `sync:tenants` (`SYNC_DAILY_AT`, 03:00 Malaysia time) already runs every dbt build, and only one at a time, because dbt is not yet scoped per Tenant (ADR-003). A CDP job at 04:00 calling dbt on its own would break that rule. So the CDP's step runs inside the nightly batch build, right after the Dashboard's, and its time is that setting. It is still daily, early morning and set in config.
- **The as-of date.** The marts are built as of the last Closed Day: the day before the business date on which the build started (`current_business_date()`, ADR-003). Every window (D6) and every "days quiet" (D3) counts back from it. The open day's orders count from the next build.
- **Personal data in `raw_cdp` (refines ADR-022 decision 3).** `raw_cdp` holds the full birthday (decided 2026-10-22), but never names, phone, email, gender or notes. The marts expose birth month only. **Gender is not a fact in v1** (the user, 2026-10-27): it stays in the CDP.

## Pieces

### 8a — The warehouse path

| Piece | What |
|---|---|
| `cdp` dlt source (`data-pipeline/cdp/`) | <ul><li>`sql_table` resources over `genie_cdp_customer`: `members`, `member_consents` and `pos_orders`. 8c adds `segment_runs` and `segment_memberships` from `genie_cdp`.</li><li>**Every column is listed explicitly.** `members` brings `id`, `tenant_id`, `join_source`, `joined_outlet_id`, `birthday`, `created_at` and `updated_at`. A pipeline test fails if any other column (`phone`, `first_name`, `last_name`, `email`, `gender`, `notes`, or one added later) is selected.</li><li>Loading is incremental: `members` and `pos_orders` merge on `id` with `updated_at` as the cursor, with a lookback, as other sources do. `member_consents` appends on `id`, since it is never updated.</li><li>Everything lands in one dataset, `raw_cdp`, for every Tenant at once; each row carries `tenant_id`. The CDP's databases hold every Tenant, and CDP Tenants are not Dashboard data sources, so the load is not one entry in each `tenants/<slug>.toml`.</li><li>Connection details live in `.dlt/secrets.toml`, through a read-only database role on the CDP's databases.</li></ul> |
| Orchestration (`sync/`) | <ul><li>**`python -m sync.batch` gets a second step:** after the Dashboard's batch layer, `build_cdp_layer()` loads `raw_cdp`, then runs `dbt build --select tag:cdp`. The Dashboard's step runs `--exclude tag:cdp`, so a CDP failure never holds back the Dashboard's watermark, and the reverse.</li><li>Each step runs even when the other failed, and the process exits with 1 if either did, naming the step in the log. `BuildBatchLayer` stays as it is.</li><li>The CDP step is skipped, with a log line, when no `cdp` credentials are configured. A self-hosted Dashboard has none.</li><li>`python -m sync.cdp` runs the CDP step alone, for development and tests.</li></ul> |
| dbt models (`models/cdp/`, tag `cdp`, schema `cdp`) | <ul><li>**Staging views:** `stg_cdp__members`, `stg_cdp__member_consents`, `stg_cdp__pos_orders` (the latest `order_version` of each order).</li><li>**Intermediate:** `int_cdp_visits` (POS Orders with a Member and no void), `int_cdp_member_gaps` (a Member's own usual gap).</li><li>**`cdp_member_daily`:** one row per Tenant, Member, business date, outlet, channel and order type, with `visits` and `collected`. Window facts are summed from it (D6).</li><li>**`cdp_member_profile`:** one row per Member, including Members who never visited. Columns: `joined_on`, `joined_outlet_id`, `birth_month`, consent per channel (latest row; no row means no), `first_visit_on`, `last_visit_on`, `visits_total`, `collected_total`, `usual_gap_days`, `lifecycle_stage`, `favourite_outlet_id`, `top_outlet_share`, `main_channel` and `main_order_type` (the last four over the 364 days to the as-of date; a tie goes to the more recent Visit).</li><li>**`cdp_refresh`:** one row, with `as_of_date` and `built_at`.</li><li>**The marts are tables, rebuilt in full each night.** They are small next to the Dashboard's marts and need no incremental logic, so they rebuild from `raw_cdp` alone. dbt swaps each table in one transaction, so a reader never sees half a build.</li><li>**Model contracts are enforced** on the three marts: their columns and types are the CDP's contract. Renaming a column means changing the CDP too.</li><li>dbt `grants` give `cdp_reader` `select` on them, reapplied at each build.</li></ul> |
| dbt tests | <ul><li>**Unit tests on hand-built rows:** a voided order and an older `order_version` never count; a Member with no Visit; the usual gap with 2 and 3 Visits; the gap clamped to 7 and 45 days; each Lifecycle Stage at the 2×, 3× and 4× boundaries, with the 14-day stand-in under 3 Visits, and at 180 days; a tie for favourite outlet; consent from the latest row, and no row meaning no.</li><li>**Data tests:** keys unique per Tenant; every `cdp_member_daily` row has a profile row; `cdp_refresh` has one row.</li></ul> |
| The CDP's warehouse connection | <ul><li>A new `warehouse` connection, signed in as the role `cdp_reader`, which can only `select` from schema `cdp`. It is set read-only by default (`default_transaction_read_only`) and has a 5-second `statement_timeout`.</li><li>`bin/setup` creates the role and its grants on the dev warehouse, and writes the `WAREHOUSE_*` variables to `apps/cdp/.env`.</li><li>**Tenant scoping:** the warehouse has no `BelongsToTenant`, so every query goes through one class (`App\Segments\Warehouse\MemberFacts`) that adds `tenant_id = ` the current Tenant and throws `TenantNotSet` without one, like every Member query.</li><li>**`FactsAsOf`** reads `cdp_refresh`: the date the builder shows, and the trigger for 8c.</li></ul> |
| Testing the CDP against the marts | <ul><li>A `warehouse` test database (`genie_cdp_warehouse_testing`), created by `bin/setup`.</li><li>`Tests\Support\WarehouseMarts` creates the three tables from the dbt contract (`data-pipeline/dbt/models/cdp/marts/_cdp__models.yml`), so the CDP's tests and dbt cannot disagree on columns. It fills them through factories for hand-built Members.</li></ul> |

### 8a2 — Tier and points facts (D14)

| Piece | What |
|---|---|
| `cdp` dlt source | Three more tables from `genie_cdp_customer`, every column listed, and granted to `cdp_loader` column by column:<ul><li>`point_entries`: `id`, `tenant_id`, `member_id`, `kind`, `points`, `balance_after`, `pos_order_id`, `recorded_at`. Appended on `id` (the table refuses updates). Not `note`, `user_id`, `earn_rate` or `reservation_id`.</li><li>`member_tier_changes`: `id`, `tenant_id`, `member_id`, `from_tier`, `to_tier`, `reason`, `recorded_at`. Appended on `id` (only ever inserted).</li><li>`point_lots`: `id`, `tenant_id`, `member_id`, `remaining`, `expires_on`, only the lots with points left (`remaining > 0`), replaced in full at each load. They have no `updated_at` to load changes by, and only the open ones count.</li></ul> |
| dbt | <ul><li>**Staging:** `stg_cdp__point_entries` (with `business_date`, the Malaysian date of `recorded_at`), `stg_cdp__member_tier_changes` (the same), `stg_cdp__open_point_lots`.</li><li>**`cdp_member_profile` gains** `tier` (the `to_tier` of the Member's latest change on or before the as-of date; null with none), `tier_reached_on` (that change's business date) and `points_balance` (the `balance_after` of the Member's latest ledger entry on or before the as-of date, by `id`; 0 with none).</li><li>**`cdp_member_points_daily`:** per Tenant, Member and business date up to the as-of date, `points_earned` (`earn` and `order_change` entries, net) and `points_redeemed` (`redeem` entries, as a positive number). Expiry and staff adjustments are not window facts. Window facts sum it, like `cdp_member_daily` (D6).</li><li>**`cdp_member_points_expiring`:** per Tenant, Member and `expires_on` after the as-of date, the points left to expire then.</li><li>Contracts, grants and tests as for 8a's marts. Unit tests: the tier and balance on the as-of date ignore a later change and entry; a Member with no entry has 0 and no tier; an `order_change` reduces the points earned; a lot that expired on or before the as-of date is not expiring.</li></ul> |
| The CDP | `MemberFacts::pointsDaily()` and `pointsExpiring()`, scoped as the others. `WarehouseMarts` gains a writer for each. |

**For 8b's catalogue:** `tier` (*is any of* the programme's tiers; a Member with no tier recorded is at the programme's lowest tier, as the CDP shows them, so the compiler matches null for it), `tier_reached` (within the last N days, more than N days ago), `points_balance`, `points_earned` and `points_redeemed` (in the last N days, or ever), and `points_expiring` (points expiring in the next N days, 1 to 365).

### 8b — The builder and prebuilt Segments

| Piece | What |
|---|---|
| Fact catalogue (`app/Segments`) | Each fact has a stable key, a value type and its operators. **Keys are a contract:** saved versions refer to them, so renaming or removing a fact needs a data migration of stored rules. Voided orders never count.<ul><li>**Visits and spend:** `last_visit` and `first_visit` (within the last N days, more than N days ago, or never); `visits` (number of Visits in the last N days, or ever); `spend` (amount collected in the last N days, or ever, in RM); `average_spend` (amount collected per Visit in the last N days). Numbers compare with ≥, ≤, = or between. **N is a preset (28, 63, 91, 182 or 364 days) or any number from 1 to 730** (D6).</li><li>**Rhythm:** `usual_gap_days` (a number, or *not known yet* under 3 Visits); `lifecycle_stage`, *is any of* (D3: Never visited, Active, Lapsing, At risk, Dormant).</li><li>**Where and how:** `favourite_outlet`, `main_channel` and `main_order_type`, *is any of*; `visited_outlet` (any of these outlets in the last N days); `top_outlet_share` (a percentage). Values are POS IDs (D11).</li><li>**Loyalty (D14, built in 8a2):** `tier`, `tier_reached`, `points_balance`, `points_earned`, `points_redeemed` and `points_expiring` (see 8a2).</li><li>**Profile and consent:** `birthday_month` (any of the months, or *the current month*: the month of the business day after the as-of date); `joined` (within the last N days, more than N days ago); `joined_outlet` (any of); `consent` per channel (yes or no).</li></ul> |
| Rules | A value object parsed and validated against the catalogue: `{ "all": [ condition \| { "any": [condition, …] } ] }`, where a condition is `{ "fact", "operator", "value", "days"? }`. An unknown fact or operator, a bad value, an empty group or a group inside a group is a validation error, both when saving and when previewing. |
| `SegmentFacts` | Compiles `Rules` into one query on the `warehouse` connection, through `MemberFacts` (8a).<ul><li>Profile facts become conditions on `cdp_member_profile`.</li><li>Each distinct window the rules use becomes one aggregate over `cdp_member_daily`, between `as_of - N + 1` and `as_of`, joined on the Member. A window no rule uses is never computed.</li><li>`count(Rules)`, `reachable(Rules)` (per channel, D10), `sample(Rules, 20)` (Member IDs and last Visit, the most recent first) and `memberIds(Rules)` (for 8c and slice 10's Audience Snapshot).</li></ul> |
| Names for the sample | The Customer API's first read class for the rest of the CDP, `App\Customer\Members\MemberDirectory::summaries(array $ids)`. It returns each Member's ID and name for the current Tenant. `tests/Arch` allows exactly this class outside `App\Customer`. No query spans the CDP database and the warehouse: IDs go from one to the other in PHP. |
| Tables (`genie_cdp`) | <ul><li>`segments`: `tenant_id`, name (unique per Tenant among Segments that are not archived), description, `prebuilt_key` (null for a Tenant's own; unique per Tenant), `archived_at`, and the creating user (null for prebuilt). Timestamps.</li><li>`segment_versions`: `tenant_id`, `segment_id`, `version` (1, 2, …; unique per Segment), `rules` (jsonb), the user who saved it (null for prebuilt), and when. Never updated.</li><li>Both are Tenant-scoped (`BelongsToTenant`).</li></ul> |
| Prebuilt Segments (D7) | <ul><li>**The definitions:** `resources/segments/prebuilt.json`, a list of `{ key, rules }` in the same format. Names and descriptions are translations keyed by `prebuilt_key`, with MS and ZH entries.</li><li>**`segments:sync-prebuilt`** brings every CDP Tenant into line with the file: a missing one is created with version 1, changed rules add a version, a key removed from the file archives its Segment. Running it twice changes nothing. It runs on deploy, after migrations (`composer run migrate` calls it), and for a Tenant when the CDP first sees it.</li><li>**Staff cannot rename, edit or archive a prebuilt Segment.** They can duplicate any Segment into one of their own, starting at version 1 with the same rules.</li><li>The first set is in D7.</li></ul> |
| Staff UI | <ul><li>**Segments** in the sidebar (`CdpLayout`'s `navItems`), shown with `segments.build`.</li><li>**List:** name, description, *Prebuilt* or *Custom*, latest version, last saved and who saved it (Genie for prebuilt). Archived Segments sit behind a filter.</li><li>**Builder** (create and edit): name, description, the rule lines and their groups, and the live panel (D10). The panel waits 400 ms after the last change before asking for a count, and shows "Facts as of" with the as-of date. Saving with changed rules creates a version; the page shows the version number and its history. A prebuilt Segment opens read-only, with *Duplicate*.</li><li>Archive, restore and duplicate.</li><li>Every page uses `CdpLayout` and marks its controls with `data-test`. New strings get MS and ZH entries.</li></ul> |
| Routes | `segments.index`, `create`, `store`, `edit`, `update` (a new version when the rules changed), `archive`, `restore`, `duplicate`, and `POST segments/preview` (validates rules, returns the count, reachable counts, the as-of date and the sample when allowed). All need `segments.build`. `update`, `archive` and `restore` refuse a prebuilt Segment (403). |
| Dev data | `MemberSeeder`'s 200 Hungry House Members already have Visits at three outlets and consent histories. Running `python -m sync.cdp` builds the marts from them. The seeder also runs `segments:sync-prebuilt` for Tenant 3. |

### 8c — Membership history

| Piece | What |
|---|---|
| Tables (`genie_cdp`) | <ul><li>`segment_runs`: `tenant_id`, `segment_id`, `segment_version_id`, `as_of_date`, `members` (the count), `ran_at`. Unique on `(segment_id, as_of_date)`, which is what makes a run happen once.</li><li>`segment_memberships`: `tenant_id`, `segment_id`, `member_id`, `entered_on`, `entered_version_id`, `exited_on` (null while in). At most one open row per Segment and Member (a partial unique index). Member IDs only.</li></ul> |
| `segments:evaluate` | <ul><li>Scheduled every 15 minutes. When `FactsAsOf` is newer than a Segment's last run, it queues `EvaluateSegment` for each Segment, of every CDP Tenant, that is not archived.</li><li>**`EvaluateSegment`** takes the latest version's `memberIds`, writes them to a temporary table, and in one transaction opens a row for each new Member, closes the rows of Members who no longer match (`exited_on` = the as-of date), and inserts the `segment_runs` row. A second run for the same date finds the row and stops.</li><li>An archived Segment's open rows are closed by the next evaluation.</li></ul> |
| To the warehouse | `segment_runs` and `segment_memberships` join the `cdp` source (8a) and get staging views. They reach the warehouse the night after they are written. Slices 11 and 12 build on them. |

## Docs

- `02-architecture.md`: the *Segments* and member-profile mart bullets (the marts' names, facts from `raw_cdp`'s POS Orders, the as-of date), the refresh inside the nightly batch build, the `warehouse` connection, and *Shared definitions*: Lifecycle Stage differs from the Dashboard's churn bands until the Dashboard follows (D3).
- ADR-003: the CDP step of the nightly batch build. ADR-022: the refinement on the birthday in `raw_cdp`.
- `01-product.md`: notes on S1 (D2, D6) and S3 (D5, D7).
- `apps/cdp/CONTEXT.md`: *Segment* updated, plus *Segment Version*, *Prebuilt Segment*, *Lifecycle Stage*, *Usual Gap* and *Segment Membership*.
- `data-pipeline/README.md`: the `cdp` source, `python -m sync.cdp`, and the batch build's second step.

## Verification

**8a**
- **dbt:** `dbt build --select tag:cdp` passes, unit and data tests included.
- **Pipeline (pytest):** the personal-column guard, and both batch steps: one failing still runs the other and exits with 1. The CDP step is skipped without credentials.
- **End to end:** `MemberSeeder` for Hungry House, `python -m sync.cdp`, then a check that `cdp_member_profile` has its 200 Members with the expected stages, and that `cdp_reader` cannot read any other schema or write anything.
- **CDP (Pest):** `MemberFacts` refuses to run without a Tenant and never returns another Tenant's rows; `FactsAsOf` reads the date.

**8b**
- **Rules:** a valid tree parses; an unknown fact, a wrong operator, a bad value, a window outside 1 to 730, an empty group and a group inside a group are refused.
- **Each fact** against hand-built mart rows: a window boundary (exactly N days back from the as-of date); a Member with no Visit; *the current month* for birthdays at a month's end; no consent; each Lifecycle Stage; *not known yet* for the usual gap.
- **Combining:** `A AND (B OR C)` matches exactly the expected Members, and two windows in one Segment are each computed once.
- **Tenancy:** another Tenant's mart rows never match or count.
- **Versions:** saving changed rules adds version 2 and leaves version 1 unchanged; renaming adds no version; an archived Segment's name can be reused; duplicating starts at version 1.
- **Prebuilt:** `segments:sync-prebuilt` creates the first set, adds a version when a definition changes, archives a removed key, and changes nothing on a second run. Staff get a 403 on editing or archiving one.
- **HTTP:** every route needs `segments.build` (403 without it). The sample appears only with `members.view_personal`, with names from `MemberDirectory`. Invalid rules are a 422 with errors per line. `tests/Arch` allows `MemberDirectory` and nothing else from `App\Customer`.
- `AppTest`'s MS and ZH check covers the new strings, the prebuilt names included.
- **Performance (manual, recorded in the Result):** a scratch Tenant in the warehouse with 50,000 Members and 1,000,000 orders, built through dbt. Time `count` for the prebuilt Segments and for one with a custom 45-day window, and check the plans with `EXPLAIN ANALYZE`. The target is under 1 s. A window that misses it is precomputed into a column behind the same compiler (D6).
- **Browser (Playwright, Tenant 3):** the list shows the prebuilt Segments; build "Lapsed regulars" (Lifecycle Stage is Lapsing or At risk AND (Visits ever ≥ 3 OR spend ever ≥ RM200)); watch the count change while editing; save, edit to version 2, then archive and restore. Open a prebuilt Segment and duplicate it. Check it in English and one other language.

**8c**
- **Pest:** a first run opens a row for each match; the next day's run closes the rows of those who left and opens new ones; a second run for the same date changes nothing; a new version is recorded on the run and on new entries; archiving closes the open rows at the next run; Tenants never mix.
- **Scheduler:** nothing is queued until the as-of date moves.
- **End to end:** two days of `python -m sync.cdp` with fake POS orders in between, and a Member moving into Lapsing shows up as an exit and an entry.

**Every slice:** every count in the handoff's baseline is unchanged or better, plus the new `dbt build --select tag:cdp`.

## Not in this slice

- Using a Segment: Campaigns, Automations and the Audience Snapshot (slice 10). Consent is checked again at send (slice 9).
- The Compare view (slice 12, D13). The Dashboard's churn bands following the CDP's Lifecycle Stage (slice 12, or sooner).
- Items and categories ordered (D2, with `raw_genie_pos`), tier and points (slice 6), RFM.
- Outlet, channel and order-type names (D11, with slice 7's read from POS).
- Lifecycle thresholds per Tenant (D3).
- PDPA deletion reaching `raw_cdp`, the marts and the membership history (slice 14).
- dbt scoped per Tenant, and a refresh time per Tenant (ADR-003's checklist).

## Result — 8a (2026-10-27)

**Built on `feature/cdp`.** The user agreed on 2026-10-27 that 8a may change `data-pipeline/` ("Slice 8, and data-pipeline/ may change"); the first attempt had been reverted for that reason.

### What was built

- **`data-pipeline/cdp/`:** the `cdp` dlt source (`source.py`; every column listed, `PERSONAL_COLUMNS` never), `load_cdp()` into `raw_cdp` (`pipeline.py`, pipeline `cdp_pipeline`), and the roles' SQL (`sql/loader_role.sql`, `sql/reader_role.sql`).
- **`data-pipeline/sync/`:** `cdp.py` (`build_cdp_layer()`, and `python -m sync.cdp`); `batch.py` runs the `dashboard` and `cdp` steps through `run_steps()`; `transform.py`'s batch layer excludes `tag:cdp`.
- **dbt (`models/cdp/`, tag `cdp`):** the `cdp` source, three staging views, `int_cdp_visits` and `int_cdp_member_gaps`, and the marts `cdp_member_daily`, `cdp_member_profile` and `cdp_refresh` with enforced contracts, `grants` and indexes. Macros `cdp_as_of_date()` and `cdp_top_by_visits()` (`macros/cdp.sql`). Five unit tests (`_cdp__unit_tests.yml`) and two singular tests (`tests/cdp/`).
- **`bin/setup`:** creates `genie_cdp_warehouse_testing`, runs both roles' SQL with dev passwords (`cdp_reader` only when `genie_analytics` exists), and adds the CDP's credentials to `data-pipeline/.dlt/secrets.toml`. `apps/cdp/.env` gets `WAREHOUSE_*` from `.env.example`, like any new setting.
- **`apps/cdp`:** the `warehouse` connection (search path `cdp`); `App\Segments\Warehouse\WarehouseDatabase`, `MemberFacts` and `FactsAsOf`; `Tests\Support\WarehouseMarts`; `symfony/yaml` (dev) to read the contract.
- **Docs:** ADR-003 ("The CDP's step"), ADR-022 (*Refinement*), `data-pipeline/README.md`, `handoff.md`, `00-status.md`.

### Refinements found while building

1. **The usual gap counts days, not orders.** Gaps are taken between distinct days visited, so two orders on one day are one day visited, and "under 3 Visits" (D3, S4) means under 3 days visited.
2. **Members who joined after the as-of date are in the profile,** as never visited until their first Visit is a Closed Day. The profile is every Member in `raw_cdp`.
3. **Spend is `collected`.** `refunded`, `currency` and `captured_offline` are loaded but not used yet. <br>• *Changed 2026-11-04 (slice 15, the user):* spend is `collected` less `refunded`, per order, in `int_cdp_visits`, so `collected` in `cdp_member_daily` and `collected_total` in `cdp_member_profile` are net of refunds. A refund counts on its order's day, whenever it came, as a void does. This had been left as a gap here, not decided.
4. **Intermediate models are views** in schema `staging`, next to the staging views, not ephemeral, so the unit tests and a developer can read them. Only the three marts are in schema `cdp`, which is all `cdp_reader` can read.
5. **The loader's grants are per column.** `cdp_loader` has `select` on the listed columns only, so the source's list is enforced by the database too, and a column the CDP adds later is unreadable until it is granted. A pytest checks that the grants in `loader_role.sql` match `CDP_TABLES`.
6. **The `cdp` source is tagged `cdp`,** so the Dashboard's step does not run its tests: on a Dashboard without the CDP, `raw_cdp` does not exist.
7. **The contract file** is `models/cdp/marts/_cdp__models.yml`, next to the marts.
8. **The CDP guards the connection itself.** `WarehouseDatabase` makes every session read-only, with a 5-second `statement_timeout`, when the connection is established or re-established (`ConnectionEstablished`), whatever the role allows. The CDP's tests sign in to the test warehouse as the test database's own user, so they prove this guard; `cdp_reader`'s grants were checked end to end (below).
9. **`MemberFacts` scopes with a subquery.** `profiles()` and `daily()` read the mart limited to the current Tenant, as a subquery under the mart's own name, so no `orWhere` or join added by a caller can reach another Tenant's rows. `tests/Arch` allows `WarehouseDatabase` only in `App\Segments\Warehouse`, so 8b's `SegmentFacts` reaches the marts through `MemberFacts`.
10. **`FactsAsOf` is not scoped to a Tenant:** `cdp_refresh` has one row for all of them, and 8c's scheduler reads it before choosing Tenants. `FactsAsOf::latest()` returns the as-of date and the build time, or null when the table has no row.
11. **The test marts are committed rows.** The warehouse is a third connection that `RefreshDatabases` does not wrap, so `WarehouseMarts::fresh()` creates the tables once per test process from the contract and empties them before each test. `profile()`, `daily()` and `refresh()` write hand-built rows with defaults for the contract's required columns.

### Verification

| Check | Result |
|---|---|
| `dbt build --select tag:cdp` | PASS=25: 8 models, 5 unit tests, 6 source tests and 6 data tests |
| `dbt ls --exclude batch_watermark tag:cdp` | No CDP node: the Dashboard's step never builds or tests the CDP's |
| `data-pipeline`: `pytest` | 217 pass, the same 5 failures as before (`test_eios_fake_source`, `test_eios_source`, 3 × `test_reshape_hh_order_members`); `test_cdp_source.py` 10 pass |
| `apps/cdp`: `php artisan test` | 306 pass (300 after 13b, plus 5 in `Feature/Segments/WarehouseTest.php` and 1 in `Arch/WarehouseTest.php`); Pint clean |
| Arch | A probe class in `App\Http` using `WarehouseDatabase` fails the rule |
| End to end (dev) | `python -m sync.cdp` exits 0. `raw_cdp` has Hungry House's 211 Members (the seeder's 200 and 11 from the fake POS and mini program runs), 1,626 POS Orders and 633 consent rows, with only the listed columns. `cdp_member_profile`: 120 active, 22 lapsing, 14 at risk, 43 dormant, 12 never visited, as of 2026-10-26 |
| Roles | `cdp_loader` is refused `select phone`. `cdp_reader` reads schema `cdp`, is refused `raw_cdp` and the Dashboard's marts, cannot create a table, and `pg_sleep(6)` is cancelled at 5 s. The CDP, as `cdp_reader`, reads Tenant 3's stages and `FactsAsOf` through `MemberFacts` |

### For 8b

- **Tier and points facts** were deferred to slice 6 (D2), which is now built. Ask the user at 8b's start whether they join the v1 catalogue; they would need `raw_cdp` to load the points ledger and tier history.
- The performance check (50,000 Members, 1,000,000 orders) is 8b's, against `SegmentFacts`.

## Result — 8a2 (2026-10-27)

**Built on `feature/cdp`,** as designed in *8a2* (D14).

### What was built

- **`cdp` source:** `point_entries` and `member_tier_changes` (appended on `id`) and `point_lots` (the lots with `remaining > 0`, replaced at each load, through `CdpTable.where`). `loader_role.sql` grants exactly their listed columns; pytest checks it, that `note` and `user_id` are never read, and the lots' filter.
- **dbt:** `stg_cdp__point_entries`, `stg_cdp__member_tier_changes`, `stg_cdp__open_point_lots`; `int_cdp_member_loyalty` (tier and balance on the as-of date); `cdp_member_profile` gains `tier`, `tier_reached_on` and `points_balance`; the marts `cdp_member_points_daily` and `cdp_member_points_expiring`, with contracts and grants. Four new unit tests, the two profile tests given loyalty rows, and a singular test that every Member in the points marts has a profile.
- **`apps/cdp`:** `MemberFacts::pointsDaily()` and `pointsExpiring()`; `WarehouseMarts::pointsDaily()` and `pointsExpiring()`, and `points_balance` in the profile's defaults.

### Refinements found while building

1. **The tier and balance live in `int_cdp_member_loyalty`,** an intermediate view, so the as-of rules have their own unit test and the profile only joins them.
2. **Fixed: the schema grant raced.** 8a's marts each ran `grant usage on schema cdp` as a post-hook, and with five marts built in parallel two collided ("tuple concurrently updated"). `reader_role.sql` now creates schema `cdp` and grants `usage` once; dbt still grants `select` on each mart at every build. Run it as the user dbt builds with, so that user owns the schema. Three builds in a row then passed.
3. **Sums over `bigint` columns come back as strings** from Postgres (`numeric`), so 8b casts them.
4. **Dev has little loyalty data:** every ledger entry and tier change was written on 2026-10-27, after the as-of date, so the nightly build gives every Member no tier and 0 points until tomorrow's. Built as of 2026-10-27 (`--vars '{cdp_as_of_date: "2026-10-27"}'`), the tier and balance match `member_points` for all three Members with points (BRONZE; 135, 42 and 31 points), and the points earned and redeemed match the ledger (235 earned and 100 redeemed by one Member).

### Verification

| Check | Result |
|---|---|
| `dbt build --select tag:cdp` | PASS=44, three times in a row: 14 models, 9 unit tests, 12 source tests and 9 data tests |
| `dbt ls --exclude batch_watermark tag:cdp` | No CDP node |
| `data-pipeline`: `pytest` | 219 pass, the same 5 failures as before; `test_cdp_source.py` 12 pass |
| `apps/cdp`: `php artisan test` | 309 pass (3 new: the points marts refuse without a Tenant, and never return another Tenant's points); Pint clean |
| End to end (dev) | `python -m sync.cdp` exits 0: `raw_cdp` has 9 ledger entries, 3 tier changes and the 4 open lots of 7. As `cdp_reader`, the CDP reads Tenant 3's 3 expiring rows (208 points) through `MemberFacts` |

## Result — 8b (2026-10-27)

**Built on `feature/cdp`,** as designed in *8b*, with the loyalty facts of 8a2 in the catalogue. On 2026-10-27 the user also moved slice 9, Broadcasting, up: it comes next, before 8c ("let's bring up broadcasting feature asap").

### What was built

- **The catalogue and rules (`app/Segments`):** `Fact` (22 facts, with their operators, windows and limits), `Operator`, `Window`, `Condition`, `Rules` (at most 30 lines and 10 conditions a group) and `InvalidRules`, whose errors are keyed by path (`all.1.any.0.value`), so the builder shows each on its line.
- **`SegmentFacts`:** compiles `Rules` into one query through `MemberFacts`: `count()`, `tally()` (the count and the reach on each channel), `sample()`, `memberIds()` (for 8c) and `choices()` (the outlets, channels and order types in the Tenant's facts).
- **Tables:** `segments` and `segment_versions` in `genie_cdp`, with a trigger that refuses any update or delete of a version. Models `Segment` and `SegmentVersion`; `SaveSegment` creates, updates (a version only when the rules changed) and duplicates.
- **Prebuilt Segments:** the 9 definitions in `resources/segments/prebuilt.json`, names and descriptions in `PrebuiltSegments` (EN, MS, ZH), and `segments:sync-prebuilt {--tenant=}`. The sync runs at the end of `composer run migrate`, when a Tenant new to the CDP first signs in (`ProvisionCdpUser`), and in `MemberSeeder` for Hungry House.
- **The Customer API's read classes:** `MemberDirectory::summaries()` (names for the sample) and `ProgrammeTiers::current()` (the tiers the builder offers). `tests/Arch` allows these two, and nothing else from `App\Customer`, in `App\Segments`.
- **HTTP:** `SegmentsController` and the routes of the design, behind `can:segments.build`; `PreviewSegmentRequest` and `SaveSegmentRequest` share the rules' validation (`TakesRules`).
- **Staff UI:** *Segments* in the sidebar; `Segments/Index` (the list, with archived ones behind a toggle) and `Segments/Edit` (details, rule lines and groups, the live panel, versions). `components/segments/ConditionEditor.vue` edits one condition; `segments.ts` holds the labels and value kinds. `http.ts` now holds `xsrfToken()`, which `Members/Show.vue` used to define itself.

### Refinements found while building

1. **The usual gap is compared in whole days** (rounded), so the first set's bands tile with no gaps: Weekly ≤ 7, Fortnightly 8–14, Monthly 15–30, Occasional ≥ 31. The mart's median can be a half day.
2. **A Tenant's own Segment may share a Prebuilt Segment's name.** The unique-name index covers a Tenant's own Segments that are not archived; Prebuilt ones are unique by key, and their names are translated.
3. **A second read class, `ProgrammeTiers`,** for the tier choices and the compiler's lowest tier (a Member with no tier recorded matches it). The design named `MemberDirectory` only.
4. **The count and the reach are one query** (`count(*) filter (where …)`), so the live panel costs one warehouse query, plus one for the sample.
5. **An empty rule set is valid and matches every Member,** so a new Segment's panel starts at the Tenant's total and narrows as lines are added.
6. **"Not in the last N days" is the complement of "in the last N days"** among Members who have visited; *never* is its own operator. `average_spend` always takes a window.
7. **Stored rules are normalised:** "is any of" values are made unique and sorted, and absent fields are left out. jsonb reorders keys, so rules are compared through `Rules::parse(...)->toArray()`, never as stored JSON.
8. **`top_outlet_share` rules hold a percentage** (0–100), as staff type it; the compiler compares the mart's fraction times 100.
9. **Inertia 3 keeps a page's state on `post` and `put` by default.** Saving keeps it only when the server refuses the input (`preserveState: 'errors'`), so the page starts again from the saved, normalised rules; *Duplicate* opens the copy afresh. Found in the browser: the copy's page showed the original's name.
10. **A version can never be deleted, even by hand:** the trigger refuses it. Removing test Segments from a dev database means disabling `segment_versions_never_change` for that transaction. Slice 14 (PDPA deletion) is unaffected, since versions hold no Member data.

### Verification

| Check | Result |
|---|---|
| `apps/cdp`: `php artisan test` | 379 pass (70 new: `RulesTest` 28, `SegmentFactsTest` 21, `SegmentsTest`, `PrebuiltSegmentsTest`, and the arch rule); Pint, `types:check`, `lint:check` and the build clean |
| Arch | A probe class in `App\Segments` using `App\Customer\Members\Member` fails the first rule, and one in `App\Http` using `MemberDirectory` fails the second; the real uses pass |
| `AppTest` | Every new string has an MS and a ZH entry (138 added) |
| `dbt build --select tag:cdp` | PASS=44, with and without the scratch Tenant below |
| `data-pipeline` | Not changed in 8b, so pytest was not re-run |
| Dev | `composer run migrate` creates the tables and syncs 9 Prebuilt Segments for each of the 2 dev Tenants (18 changes); a second sync changes nothing |

**Performance.** A scratch Tenant (999) was written to `raw_cdp` with 50,000 Members, 1,000,000 POS Orders over two years (Visits skewed so some Members come weekly and many rarely), 150,000 consent rows, 200,000 ledger entries, 30,000 open lots and 20,000 tier changes, and built with `dbt build --select tag:cdp` (6 s). Timed through the CDP's `warehouse` connection as `cdp_reader`, five runs each after a warm-up:

| Segment | Members | `tally()` median | Sample |
|---|---|---|---|
| Each of the 9 Prebuilt Segments | 8 to 26,950 | 2.7–6.2 ms | 3.4–8.9 ms |
| Visits ≥ 2 in a custom 45-day window | 14,400 | 23 ms | 23 ms |
| Lapsed regulars (Lifecycle Stage AND (Visits ≥ 3 OR spend ≥ RM200)) | 9,411 | 4.6 ms | 4.8 ms |
| Four windows: spend 45 days, Visits 182 days, visited an outlet in 91 days, points earned in 364 days | 1,461 | 110 ms | 110 ms |

`EXPLAIN ANALYZE` shows each window read through the `(tenant_id, business_date)` index of `cdp_member_daily` and hashed once, the outlet test as an index scan per Member, no sort spilling to disk: 27 ms for the 45-day window and 126 ms for the four. Every case is far under the 1 s target, so no window needs a precomputed column (D6). The scratch rows were deleted and the marts rebuilt: Hungry House's 211 Members and stages are as before (120 active, 22 lapsing, 14 at risk, 43 dormant, 12 never visited).

**Browser (Playwright, Tenant 3, `owner@genie.test`):**
- The list shows the 9 Prebuilt Segments, each by Genie at version 1.
- Building *Lapsed regulars*: the count moved with each edit, 211 with no rules, 199 (Visits ≥ 1), 22 (Lapsing), 36 (Lapsing or At risk, matching the mart's 22 + 14), 33 once the group was added and Visits raised to 3. Reach SMS 30, email 17, WhatsApp 30; a sample of 20 with names.
- Saved as version 1; raising the spend to RM300 saved version 2; renaming kept version 2. Archived (gone from the list, shown under *Show archived*, read-only), then restored.
- The Prebuilt *Lapsing* (22) is read-only with Genie's notice and no *Archive*; *Duplicate* opened *Lapsing (copy)*, editable, at version 1.
- In Malay, the builder, the panel, the dates and the Prebuilt names are translated.
- The console shows only the expected statuses: a 422 while a Lifecycle Stage line had no stage picked ("Finish the highlighted rules…"), and the language switch's 409 full reloads.

The browser run's Segments were removed from the dev database afterwards; Tenant 3 has its 9 Prebuilt Segments.

## Result — 8c (2026-10-27)

**Built on `feature/cdp`,** as designed in *8c*, after slice 9 (the user: "go ahead with 8c").

### What was built

- **Tables (`genie_cdp`):** `segment_runs` (one per Segment and as-of date, with the version, the Members matching, and how many entered and left; a trigger refuses any update or delete) and `segment_memberships` (Member IDs only, no foreign key across databases; at most one open period per Segment and Member, by a partial unique index). Models `SegmentRun` and `SegmentMembership`.
- **`MembershipHistory::record()`:** in one transaction, locks the Segment, stops if it has run for this date or a later one, writes the matching IDs to a temporary table, closes the periods of Members no longer in it (`exited_on` = the as-of date), opens one for each newcomer with the version that matched, and inserts the run.
- **`EvaluateSegment`** (default queue, unique per Segment for an hour, 5 tries): runs the latest version through `SegmentFacts::memberIds()` as of `FactsAsOf`, as the Segment's Tenant, then records it. An archived Segment matches no one.
- **`segments:evaluate`**, every 15 minutes: queues each Segment, of every Tenant, that has no run for the latest as-of date, archived ones only while they have open periods.
- **To the warehouse:** the `cdp` source reads both tables from `genie_cdp` (`segment_runs` appended on `id`, `segment_memberships` merged on `updated_at`), as `cdp_loader`, granted by the new `cdp/sql/loader_role_cdp.sql`. dbt has `stg_cdp__segment_runs` and `stg_cdp__segment_memberships`, tested in `_cdp__staging.yml`. `bin/setup` runs both grant files and writes both credentials.

### Refinements found while building

1. **Runs also count who entered and left,** next to the Members matching, so slice 12 and a check by hand need no query over the periods.
2. **A run that read the marts across a rebuild waits.** dbt rebuilds the marts in place, so the job reads `FactsAsOf` again after reading the Members and, when it moved, is released for a minute and runs on the new facts. Without this, one date's Members could be recorded under another.
3. **An archived Segment's run records 0 Members,** closing its periods with the run's as-of date; after that it is not run. A restored Segment opens new periods at its next run.
4. **dlt creates no table without rows,** and the history has none until a Segment has run, which needs the marts built first. A staging view over a missing table would fail the first night's CDP build, and with it every later one. The macro `cdp_optional_source` reads the `raw_cdp` table when it exists and is an empty, typed subquery until then; the two tables have no source tests, and their staging models are tested instead.
5. **The CDP's databases come as a pair.** With credentials for only one of them, the CDP step now fails (`CdpCredentialsIncomplete`, exit 1) instead of skipping the CDP's marts as if the CDP were not deployed.
6. **The grants are a second file,** `loader_role_cdp.sql`, for the same `cdp_loader` role: Postgres grants are per database, and `bin/setup` pipes each file to `psql`, so one cannot include the other.
7. **`composer run dev` has no scheduler,** so in dev `php artisan segments:evaluate` runs the Segments by hand after `python -m sync.cdp`.

### Verification

| Check | Result |
|---|---|
| `apps/cdp`: `php artisan test` | 424 pass (7 new in `MembershipHistoryTest`: entries and exits over three days with a Member coming back, the same date twice, a new version, archiving, two Tenants, a rebuild mid-run, and the database's guards); Pint clean |
| `data-pipeline`: `pytest` | 222 pass (3 new: the grants per database, credentials for one database only, the history's tables), the same 5 failures as before |
| `dbt build --select tag:cdp` | PASS=53 (2 views and 7 tests new), both before `raw_cdp` had the history's tables and after |
| Dev | `composer run migrate` creates both tables; `loader_role_cdp.sql` runs on `genie_cdp` |

**End to end (dev, Hungry House):** `segments:evaluate` queued the 18 Segments (two Tenants) as of 2026-10-26; Hungry House's runs matched 8b's counts (Lapsing 22, Dormant 43, Birthday This Month 7), 326 open periods. `python -m sync.cdp`'s load brought 18 runs and 326 periods into `raw_cdp`, and the staging view showed them. After a fake POS run, the marts were built as of 2026-10-27 (`cdp_as_of_date`) and the Segments run again: 3 Members left Lapsing (now At risk), 1 entered Dormant, the 2 new Members entered New Joiners, and Single Outlet Loyalists gained 12. Another `segments:evaluate` queued nothing. The simulated day was then removed and the marts rebuilt as of 2026-10-26, so dev holds the 2026-10-26 runs only.

### Follow-ups

- **Slice 14** (PDPA deletion) must delete a Member's `segment_memberships` in `genie_cdp` and `raw_cdp`; runs hold counts only.
- Slices 11 and 12 build on `stg_cdp__segment_runs` and `stg_cdp__segment_memberships`.

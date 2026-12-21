# Slice 12 — Customer analytics

**Outcome:**
- Staff see where their Members stand and how that is changing: each Lifecycle Stage, its trend and the moves between stages, the Recency Distribution, and how each month's joiners keep coming back.
- Staff see their loyalty programme's points and tiers: what is outstanding and what it is worth, what is earned, spent and expired, and how Members move between tiers.
- Staff compare Segments side by side: size, visits per month, spend per Visit and when their Members come.
- Any stage, Rhythm or tier shown becomes a Segment in one action (A3).
- The charts and KPI cards are shared through `@genie/ui`, and the Dashboard uses them from there.

*Status: approved 2026-10-29: D1–D4 decided with the user, D5–D16 as proposed (the user: "go ahead").*

## Decisions (with the user, 2026-10-29)

| # | Question | Decision |
|---|---|---|
| D1 | What slice 12 builds | **The user's prototype pages, on the CDP's own marts:** a *Lifecycle* page (stages, moves between them, the Recency Distribution, join cohorts), a *Loyalty* page, and the Segments page's *Compare* view (slice 8, D13). **No RFM.**<ul><li>The plan said to move the Dashboard's Customers tabs (Overview, Behaviour, RFM, Lifecycle) and Loyalty tabs (Tiers, Rewards, Points). The Dashboard retired them in its IA v0.3 layout (`1e38ccd`). Their queries are deleted, and their components are in a local, git-ignored `archive/`. Nothing is left to move.</li><li>The CDP couldn't read their data anyway. `cdp_reader` reads only schema `cdp`, a test keeps the two products' dbt models apart, and the Dashboard's Members come from HH EIOS and MK loyalty, not from the CDP.</li></ul> |
| D2 | Loyalty analytics | **Points and tiers.** Outstanding, earned, spent (points-to-cash) and expired points, their liability, points expiring soon, Members by tier and the moves between tiers. **No Rewards:** the reward shop was deferred (slice 6, D4), so there is nothing to report. |
| D3 | Sharing charts and KPI cards | **The generic ones move to `@genie/ui`, and the Dashboard uses them from there** (moved, not copied). They carry no copy: callers pass every label. The Dashboard's registry-bound `MetricTabs` and `MetricCard` stay in the Dashboard, built on the shared pieces. |
| D4 | The Dashboard's churn bands | **Not changed.** The Dashboard will remove its customer and loyalty pages (P3), so it won't move to the CDP's Lifecycle Stage. That item leaves the plan.<br>*Changed 2026-11-12 (the user): the Dashboard keeps its Members and Loyalty pages. They are neither removed nor moved to the CDP: a Tenant sees them when its subscribed plan includes them, through an entitlement (today the Dashboard checks the CDP entitlement, `CdpAccess`).* *Whether its churn bands follow the CDP's Lifecycle Stage is open again.* |

## Decisions on the design (approved 2026-10-29)

| # | Question | Proposal |
|---|---|---|
| D5 | One slice or several | **Three parts, each designed here, built, verified against the baseline and committed on its own:**<ul><li>**12a:** the shared charts, the stage history, and the Lifecycle page with the Recency Distribution and cohorts.</li><li>**12b:** Loyalty.</li><li>**12c:** Compare.</li></ul>12a goes first because it moves the charts that 12b and 12c use. |
| D6 | Stages in the past | **Replayed in dbt from each Member's days visited.** The profile mart knows only today's stage, but trends, deltas and moves need the stage on every past day. Between two days visited, a Member's stage is fixed by the days quiet and the Usual Gap as of the earlier day: Active up to 2× it, Lapsing to 3×, At risk to 4×, then Dormant (or after 180 days). So each day visited gives at most four stage periods, cut short by the next Visit. *Never visited* runs from joining to the first Visit. **`cdp_member_stages`** keeps them, one row per Member per period: `started_on`, and `ended_on` (null while it lasts). A data test checks that the period open on the as-of date gives `cdp_member_profile.lifecycle_stage`, so the two cannot drift. |
| D7 | Period and comparison | **The last 28, 91 or 364 days to the as-of date (default 91), compared with the same number of days before.** Stage counts are as of the period's last day, and a delta compares them with the count on the day before the period. Moves and trends cover the period. The same presets as the Segment builder's windows (slice 8, D6), so a period and a Segment rule mean the same days. No *Month to date* or custom range in this slice. |
| D8 | Outlet and channel filters | **None in this slice.** A Member isn't at one outlet. Their stage, points and tier are the Tenant's, so a Member-level outlet filter would have to pick one rule (favourite outlet? joined at?) that the pages can't make obvious. Staff who need an outlet view build a Segment with `favourite_outlet` or `visited_outlet` and compare it (12c). |
| D9 | Rhythm | **The Usual Gap in the Prebuilt Segments' bands:** *Weekly* (up to 7 days), *Fortnightly* (8–14), *Monthly* (15–30), *Occasional* (over 30) and *Not known yet* (under 2 days visited, slice 10, D3). It's a new glossary term. The bands are the Prebuilt Segments' rules, so a Rhythm on a page and its Segment are always the same Members. |
| D10 | Save as Segment (A3) | **The action opens the builder filled in with the bucket's rules and a suggested name** (e.g. *Lapsing · Weekly*). Staff save it there, so a mis-click leaves no Segment behind. When a Segment that isn't archived already has those rules in its latest version (`Rules::equals`), the action reads *Open Segment* and goes to it instead. For example, *Lapsing* opens the Prebuilt Segment. Rules: a stage is `lifecycle_stage in […]`, a Rhythm is `usual_gap_days` (`lte`, `between`, `gte` or `unknown`), a tier is `tier in […]`, and a cell of two is both lines. |
| D11 | Who sees it | **Everyone with `cdp.view`** (the Analyst role), as with Campaign results (slice 11, D10). The pages show totals only, never a Member's name or phone. *Save as Segment* and opening the builder need `segments.build`. **Compare is readable with `cdp.view`.** The Segments nav item shows to everyone, and the *Library* tab (the list and the builder) still needs `segments.build`. |
| D12 | How far back (A4) | **The pages start at the Tenant's first POS Order in the CDP,** and say so: *From 12 Sep 2026, when the CDP recorded its first order.* A period that reaches further back is cut there. Its delta reads *Not enough history* instead of comparing with days before the CDP existed. A Usual Gap needs only 2 days visited, so no stage waits longer than that. |
| D13 | Compare's figures | **Recorded by each Segment's daily run** (`EvaluateSegment`, slice 8c), which already reads its Members as of the as-of date. Over the 91 days to that date, the run adds:<ul><li>its Members' Visits;</li><li>the amount collected;</li><li>the Members who visited;</li><li>their Visits by Day Part (D14).</li></ul>The run never changes, so the figures always describe the version and the Members it recorded.<ul><li>**Visits per Member per month** = Visits ÷ Members × 30.4 ÷ 91, over every Member, so Lapsing and Dormant Segments are plotted too, near zero.</li><li>**Spend per Visit** = collected ÷ Visits, as the builder's `average_spend`; none without a Visit.</li><li>**Main Day Part** = the Day Part with most Visits.</li></ul>Basket size waits for order lines (POS). A Segment saved today shows figures after its next run. |
| D14 | Day Parts | **Breakfast** (before 11:00), **Lunch** (11:00–15:00), **Tea** (15:00–18:00), **Dinner** (18:00–22:00), **Supper** (22:00 onwards), by `completed_at` in Malaysian time. They're fixed and the same for every Tenant, like the Lifecycle multiples. `cdp_member_daily` gains `day_part` in its grain, so Day Part comes the same way as outlet, channel and order type (one path, slice 8, D6). It can be a Segment fact later. |
| D15 | Compare's value map | **Visits per Member per month (x) against spend per Visit (y), with bubbles sized by Members.** The quadrant lines are the same two figures for **all the Tenant's Members** over the same 91 days, so "above the line" means "more than your typical Member". Clicking a bubble adds its Segment to *Side by side* (up to 4). |
| D16 | Points liability | **Outstanding points × the programme's current redemption rate** (`redemption_unit` sen per `redemption_points`), named on the card: *at RM1.00 per 100 points*. It's the CDP's real rate, not a modelled cost per point as in the prototype. When points-to-cash is off, the card says Members can't spend points yet. **Members who can spend** hold at least the minimum (`minimum_units × redemption_points`). |

## Pieces

**12a — shared charts, stage history, Lifecycle**

| Piece | What |
|---|---|
| `@genie/ui/components/charts` (D3) | <ul><li>**Moved from the Dashboard:** `TrendLineChart`, `TrendBarsChart` and `Sparkline`, with the helpers they need (`chart-axis`, `midfi-tip`, `unovis-xy-tooltip`, `midfi-dataviz`, `css-var`). Their `__()` calls become label props.</li><li>**New, copy-free:** a 100% stacked bar (mixes), a stacked histogram (the Recency Distribution), and a cohort triangle, restored from `CohortHeatmap` at `1e38ccd^`. Compare's bubble chart is added in 12c.</li><li>The unovis tooltip and crosshair variables move from the Dashboard's `midfi-bridge.css` to `theme.css`.</li></ul> |
| `@genie/ui/components/kpi` (D3) | A KPI card: label, value, delta with its sentiment, an optional sparkline, an info tip, a note, and an optional link. It's the generic part of the Dashboard's `KpiSparkCard` family. The Dashboard's `MetricCard` renders it, keeping its registry, filters and Inertia link. The `.kpi-row` styles move with it. |
| The Dashboard | Imports the moved pieces from `@genie/ui`; nothing else changes. Its pages must look the same: recheck Sales, Members, Loyalty and My Dashboard. |
| dbt (D6, D12) | <ul><li>**`cdp_member_stages`** (contract): `tenant_id`, `member_id`, `stage`, `started_on`, `ended_on`. Replayed from `int_cdp_visits`' days visited with the Usual Gap as of each one (the same median, clamp and 14-day stand-in as `cdp_member_profile`; one macro serves both).</li><li>**`cdp_lifecycle_daily`** (contract): `tenant_id`, `business_date`, `stage`, `members`, from the Tenant's first order to the as-of date.</li><li>**`cdp_stage_moves`** (contract): `tenant_id`, `business_date`, `from_stage` (null on joining), `to_stage`, `members`.</li><li>**`cdp_join_cohorts`** (contract): `tenant_id`, `joined_month`, `months_after` (0–12), `members`, `visited` (Members with a Visit in that month).</li><li>**`cdp_member_profile` gains `stage_gap_days`**, the clamped gap the stage was judged on, for the Recency Distribution's × Usual Gap axis.</li><li>**`cdp_refresh` gains `first_order_on`** per Tenant, or a small `cdp_tenant_history` mart if a per-Tenant row in `cdp_refresh` reads oddly.</li></ul> |
| `App\Warehouse` | Tenant-scoped readers for the new marts, like `MemberFacts`. `tests/Arch` still keeps `WarehouseDatabase` inside it. |
| `App\Analytics` (new) | One query class per page section, reading only through `App\Warehouse`: `Lifecycle` (stage counts, trends, deltas, moves, tier and channel mix per stage), `RecencyDistribution` (days quiet or × Usual Gap, in 1-, 3- or 7-day bins up to 180+, stacked by stage, for one Rhythm or all), `JoinCohorts`. Also `BucketRules`, which turns a stage, Rhythm or tier into `Rules` (D10). |
| Staff UI | <ul><li>**Nav:** a new *Understand* group with *Lifecycle* (and *Loyalty* in 12b).</li><li>**Lifecycle page:**<ul><li>The period (D7) and *From …* (D12).</li><li>A stage table: stage, its rule, Members, share, a sparkline with its delta, a tier or channel mix, and *Save as Segment*. A row opens a drawer with the trend, the mix, the median days quiet and Usual Gap, Visits ever and spend per Visit.</li><li>Moves in the period: joined, first Visit, back to Active (from Lapsing, At risk or Dormant), and each step down, with gained, lost and net.</li><li>Join cohorts.</li></ul></li><li>**Recency Distribution** (`/lifecycle/recency`): the histogram, a Rhythm picker, a *Days* or *× Usual Gap* axis, the bin size, and *Save as Segment* for the chosen stage and Rhythm. A *How to read this* panel explains the rule.</li><li>All in English, Malay and Chinese.</li></ul> |

**12b — Loyalty**

| Piece | What |
|---|---|
| dbt | <ul><li>`stg_cdp__member_tier_changes` keeps `from_tier` and `reason` (loaded, but dropped today).</li><li>**`cdp_points_daily`** (contract): per Tenant and day, the points earned (with order changes), spent, expired and adjusted, and outstanding at the day's end.</li><li>**`cdp_tier_moves`** (contract): `tenant_id`, `business_date`, `from_tier`, `to_tier`, `reason`, `members`.</li></ul> |
| Reading the programme | Tier names and order, and the redemption rate and minimum, come from the Customer API's current programme version. `ProgrammeTiers` is allowed only in `App\Segments` today. `tests/Arch` allows it, or a sibling `ProgrammeTerms`, in `App\Analytics` too. |
| Staff UI | **Loyalty analytics** at `/loyalty/analytics`. `/loyalty` stays the programme's settings for `loyalty.configure`, which links to it.<ul><li>**KPIs:** points outstanding (of all ever earned), the liability (D16), Members who can spend, and points expiring in the next 3 months.</li><li>Points earned, spent and expired by week over the period, with the share spent.</li><li>Where every point earned went: held, spent, expired, adjusted.</li><li>Points expiring by month. *As of the last load*, since `cdp_member_points_expiring` isn't as of the as-of date.</li><li>Members by tier with multipliers, each with *Save as Segment*.</li><li>Tier moves in the period, by reason.</li><li>When the programme is off: *Loyalty is off for Hungry House*, with a link to settings for `loyalty.configure`.</li></ul> |

**12c — Compare**

| Piece | What |
|---|---|
| `cdp_member_daily` gains `day_part` (D14) | A contract change: the CDP's tests build the marts from the yml, and `SegmentFacts` sums over it as before. |
| Segment runs (D13) | `segment_runs` gains `visits`, `collected`, `visiting_members` and `day_part_visits` (jsonb), written with the run. `SegmentFacts` gains a `summary(rules, asOf)` read. Runs from before the slice leave them empty, and Compare shows *Figures after the next run*. |
| Staff UI | **Segments** gets two tabs, *Compare* (the default) and *Library*:<ul><li>**KPIs:** Segments, the largest, the median size, and memberships, which overlap and so are never summed as coverage.</li><li>**Value map** (D15).</li><li>**Side by side:** up to 4 Segments, with Members, visits per month, spend per Visit and main Day Part, each as a bar against the largest.</li><li>**Table:** every Segment that isn't archived, sortable, with a *Compare* button. A row opens the builder for `segments.build`.</li></ul>The bubble chart joins `@genie/ui/components/charts`. |

## Refinements found while designing

- **A1 and P3 are rewritten** (D1, D4). The CDP builds its own customer analytics from the prototype, and only the charts are shared. The Dashboard's *Members* and *Loyalty* pages, already shown only to CDP Tenants, are removed from the Dashboard later. The Ask Genie Page Snapshot `GET /customers` in `ai-gateway` goes with them. *Changed 2026-11-12 (the user): the Dashboard keeps its Members and Loyalty pages. They are neither removed nor moved to the CDP: a Tenant sees them when its subscribed plan includes them, through an entitlement (today the Dashboard checks the CDP entitlement, `CdpAccess`). Ask Genie reads them through the Dashboard's AI route ([ADR-042](../../../../../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md), proposed).*
- **`02-architecture.md`**:
  - The *Shared UI* bullet named the v0.2 components (`CohortHeatmap`, `MemberChurnTiles`, …) as moving into `apps/cdp`. Only the generic charts move, to `@genie/ui`.
  - The *Shared definitions* bullet loses "the Dashboard's churn bands move to it later" (D4).
- **The prototype's *Inactive* state** (24 months without an order, or opted out) isn't a Lifecycle Stage. Dormant already covers 180 days and more, and consent is a separate fact. Not in this slice.
- **Rewards and the prototype's *app adoption* grid** wait for a reward shop and for app sign-ins to be recorded (D2).

## Docs

- `01-product.md`: P3 and A1 (D1, D4), A3 (D10), A4 (D12).
- `02-architecture.md` (see *Refinements*).
- `04-slices.md` row 12, `00-status.md`, `handoff.md`.
- `apps/cdp/CONTEXT.md`: new *Rhythm* (D9), *Day Part* (D14), *Stage Move*. *Lifecycle Stage* now has a history.
- ADR-003, *The CDP's step*: the new marts.
- `data-pipeline/README.md`: the new marts.
- `docs/plans/dashboard/handoff-ia-v03.md`: the shared charts' new home (D3), and the Members and Loyalty pages' removal (D4).

## Verification

- **dbt unit tests (12a):**
  - A Member's stages over two Visits.
  - The 14-day stand-in, then a real gap.
  - The 7- and 45-day clamp.
  - 180 days quiet.
  - Back to Active on a Visit.
  - Never visited until the first Visit.
  - A deleted Member leaves every mart.
  - Moves count each change once.
  - Cohorts.
- **dbt data tests:** the open stage period matches the profile's stage on the as-of date; `cdp_lifecycle_daily` sums to the Tenant's Members each day; `cdp_points_daily`'s outstanding matches the profiles' balances (12b).
- **Pest:**
  - Each `App\Analytics` query is scoped to the current Tenant.
  - Periods are cut at the first order (D12).
  - `BucketRules` gives the Prebuilt Segments' rules for their buckets, and *Open Segment* is used when one matches.
  - The pages are read-only for `cdp.view` and have *Save as Segment* for `segments.build`.
  - Loyalty when the programme is off.
  - Runs record Compare's figures, and runs from before the slice are empty (12c).
- **Arch:** `WarehouseDatabase` only in `App\Warehouse`; the Customer API's allow-list for the programme's terms.
- **vitest / types / lint:** `@genie/ui`'s moved charts; the Dashboard's counts unchanged (15 type errors, 2 vitest failures, 42 lint errors).
- **Timing:** the stage replay on a scratch Tenant of 200,000 Members and 2 years of orders (handoff, *Segments*), and each page's queries within the warehouse's 5-second limit.
- **In the browser (Tenant 3):**
  - Lifecycle, the Recency Distribution and *Save as Segment*, as the owner and as the analyst.
  - Loyalty with the programme on.
  - Compare after `segments:evaluate`.
  - The Dashboard's Sales, Members, Loyalty and My Dashboard pages, looking the same as before.

## Not in this slice

- RFM (D1).
- Rewards and app adoption (D2).
- The Dashboard following the Lifecycle Stage (D4).
- Outlet and channel filters (D8).
- Month to date, quarter and custom periods (D7).
- Basket size and items or categories (order lines).
- The prototype's *All Transactions*, *Order Behaviour*, *Channels* and *Outlets* pages, and its Members page KPIs.
- Day Part as a Segment fact.
- Ask Genie for the CDP's pages.

## Result — 12a (2026-10-29)

Built as designed, in two commits (the move, `a851301`, then the rest), with these differences:

- **The first order is in `cdp_tenant_history`,** a small mart with `tenant_id` and `first_order_on`, not a column of `cdp_refresh`, which holds one row for every Tenant.
- **The days visited are a table.** `int_cdp_visit_days` is one row per Member per day visited, with the next day visited and the Usual Gap as of that day (a running median over an `array_agg` window). `int_cdp_member_gaps` and `cdp_member_stages` both read it. As views, the planner re-ran the median for every period, and the replay took 73 s for Hungry House; as a table with an index it takes 0.1 s.
- **The stage rule is three macros** (`cdp_stage_gap_days`, `cdp_stage_last_day`, `cdp_lifecycle_stage`), used by `cdp_member_profile` and the replay alike.
- **The changes compare with the day before the period only when that day has history.** A period starting on the first order has no day before it either, so it reads *Not enough history*, like a period cut short.
- **A Member who joined after the as-of date isn't counted yet,** on the stages, the mixes or *Never visited* in the Recency Distribution, as in the stage history.
- **Moves:** *Made a first Visit* is *Never visited* → *Active*. A Member who joins with a Visit enters *Active* on joining, so they count under *Joined* only.
- **`ProgrammeTiers` is allowed in `App\Analytics` already,** for the tier mix on the stage table (the design had it in 12b). `MemberDirectory` stays out of it, so the pages can't name a Member.
- **`WarehouseDatabase::forTenant()`** is the one place that scopes a mart to a Tenant. `MemberFacts`, `CampaignResults` and `LifecycleHistory` use it.
- **Save as Segment** links to `/segments/create?stage=…&rhythm=…`. The builder reads the two, fills in the rules and suggests the name.
- **Pages:**
  - The stage table's mix is *By tier* or *By main channel*. A Member with no Visit in 364 days has no main channel, shown in the never-visited grey.
  - The drawer shows the stage's trend, the medians, Visits ever and spend per Visit, both mixes and the Segment action.
  - *Moves* and *Join cohorts* take the full width, so the 13 cohort columns fit without a hidden scroll.
  - The Recency Distribution has the Rhythm, the axis (*Days quiet* or *× usual gap*) and, on days, the bar width (1, 3 or 7 days). Each visited stage has *Save as Segment* with the Rhythm, and the Rhythm on its own opens its Prebuilt Segment.
- **Stage colours** are CDP tokens (`--cdp-stage-*` in `apps/cdp/resources/css/app.css`): green, gold, orange and wine, with grey for *Never visited*. The dataviz validator passes them for normal vision (ΔE 17) and deuteranopia (8.6). The gold is under 3:1 on white, so a stage is always named beside its colour.
- **`@genie/ui`:** a `TrendLegend` item may carry a `color`, and `StackedHistogram`'s legend uses the `fill` swatch. The histogram sizes itself by aspect ratio, like the other trends.

Checked:
- **The CDP's suite:** 560 pass, serially (541 before, plus 19), including the analytics' Tenant scoping, the period's cut, `BucketRules` against the Prebuilt Segments, the pages for each role, the builder filled in, `LifecycleHistory`'s scoping and an arch rule keeping `App\Analytics` off the database. Pint, `types:check` and `lint:check` are clean, and the build passes.
- **dbt** `build --select tag:cdp`: PASS=115 (93 before), with the unit tests in *Verification* and both data tests.
- **The `data-pipeline` pytest:** 226 pass, with the same 5 failures, including `test_dashboard_cdp_separation`.
- **The Dashboard:** `types:check` and `lint:check` are clean (0 errors; the handoff's 15 and 42 were stale), and vitest has the same 2 `periodPicker` failures. `@genie/ui`'s lint is clean.
- **Timing:** a scratch Tenant (999) had 200,000 Members and 2,000,000 POS Orders over two years, skewed so some Members come often. `dbt build --select tag:cdp` took 28 s; `int_cdp_visit_days` (1.87M rows) took 9 s and `cdp_member_stages` (1.76M periods) 11 s. As `cdp_reader`, five runs each after a warm-up, the median times were:

| Query | Median |
|---|---|
| Stages, 91 days | 122 ms |
| Stages, 364 days | 131 ms |
| Moves, 364 days | 2.5 ms |
| Join cohorts | 1.6 ms |
| Recency, 7-day bins | 22 ms |
| Recency, 1-day bins | 22 ms |
| Recency, × usual gap, Weekly | 31 ms |

  Everything is far under the 5-second limit. The scratch rows were deleted and the marts rebuilt. Hungry House is as before: Active 141, Lapsing 21, At risk 19, Dormant 33, Never visited 4.
- **In the browser (Playwright, `owner@genie.test`, Hungry House):**
  - The Lifecycle page over 91 and 364 days, with both mixes and the Active drawer.
  - The Recency Distribution by days, then *Weekly* by × usual gap, with its tooltip.
  - *Save as Segment* on Lapsing · Weekly opened the builder named *Lapsing · Weekly*. Lapsing and Dormant read *Open Segment* (their Prebuilt Segments), as does the *Weekly* Rhythm.
  - No console errors.
  - `analyst@spaceburger.test` (Space Burger, no CDP orders) saw the Understand group and the *Nothing to show yet* state, with no *Save as Segment*.

## Result — 12b (2026-10-29)

Built as designed, in one commit, with these differences:

- **`ProgrammeTerms` carries the tiers too,** with their names, order and multipliers, beside the rate, the minimum and whether the programme and points-to-cash are on. It is a sibling of `ProgrammeTiers` in the Customer API, allowed only in `App\Customer`, `App\Analytics`, `App\Providers`, `Database` and `Tests`.
- **`cdp_points_daily` has a row only for a day with points entries.** `points_outstanding` is a running total over those days, so the outstanding on any date is the latest row up to it. A data test checks that each Tenant's latest outstanding equals the sum of its profiles' balances.
- **The as-of figures read the profiles the way the Lifecycle page does.** `MemberFacts::profilesOn()` (a Member who joined by the as-of date, or has visited) moved there from `Lifecycle`, and `Loyalty` uses it for *Members who can spend* and the tiers.
- **`AnalyticsPage`** holds what the Lifecycle and Loyalty controllers share: the period from the query string, the as-of date and first order, *not built yet*, and *unavailable* when the warehouse fails.
- **When the programme is off, the page is replaced,** not the KPIs alone: *Loyalty is off for Hungry House*, with *Programme settings* for `loyalty.configure`. When points-to-cash is off, the liability and *Members who can spend* say Members can't spend points yet.
- **A Member with no tier counts on the lowest,** in the tier table and in the moves: a first tier above the lowest is a move up. A tier the programme no longer has is listed last, under its code, in grey, and its moves are neither up nor down.
- **The minimum to spend is at least 1 point,** so *Members who can spend* never counts a Member with none.
- **Nav:** *Understand* › *Loyalty*. The settings' *Loyalty* stays, and its *Programme* panel links to the analytics (*See its points and tiers*).
- **`@genie/ui`:** `TrendBarsChart`'s legend takes each series' colour for the plain swatches (`solid`, `fill`), so its chips match the bars. The styled swatches (`prev`, `spark`, `fill-barc`, …) keep Midfi's. The Dashboard's two callers pass `--midfi-color-dataviz-bar` for their `solid` series, the swatch's own colour, so they look the same.
- **Colours:** earned, spent, expired and held are the Midfi dataviz `d1`–`d4`. The tiers use the tier mix's colours from 12a.

Checked:
- **The CDP's suite:** 576 pass, serially (560 before, plus 16): the off state for each role, the KPIs and liability, weekly flows and a period cut at the first order, expiring by month, the tiers, the tier moves, *Save as Segment* and *Open Segment* for a tier, the builder filled in from `?tier=`, *not built yet* and *unavailable*, `LoyaltyHistory`'s Tenant scoping, and the arch rule for `ProgrammeTerms`. Pint, `types:check` and `lint:check` are clean, and the build passes.
- **dbt** `build --select tag:cdp`: PASS=124 (115 before), with unit tests for both marts and the outstanding data test.
- **The `data-pipeline` pytest:** 226 pass, with the same 5 failures.
- **The Dashboard:** `types:check` and `lint:check` are clean, and vitest has the same 2 `periodPicker` failures. `@genie/ui`'s lint is clean.
- **Timing:** the scratch Tenant (999) of 12a, 200,000 Members and 2,000,000 POS Orders, with 2.18M points entries (an earn on each order, every 8th order spending and every 20th expiring), 234k tier changes and 874k open lots. `dbt build --select tag:cdp` took 36 s: `cdp_points_daily` 1.9 s, `cdp_tier_moves` 0.3 s, and `cdp_member_profile` 17.5 s now that it has a ledger to sum. As `cdp_reader`, five runs each after a warm-up, the median times were:

| Query | Median |
|---|---|
| Points (KPIs) | 98 ms |
| Flows, 28 days | 3.1 ms |
| Flows, 364 days | 9.6 ms |
| Expiring by month | 852 ms |
| Tiers | 32 ms |
| Tier moves, 364 days | 1.6 ms |

  All are under the 5-second limit. The slowest counts distinct Members per month over the 874k lots of `cdp_member_points_expiring`. The outstanding data test passed at that size. The scratch rows were deleted and the marts rebuilt.
- **In the browser (Playwright):**
  - **Hungry House's dev programme was off,** as the Customer database had been reset (no programme versions, 8 Members). It was turned on, with points-to-cash, in the settings as `owner@genie.test`.
  - **The page with the programme off,** then on.
  - **Demo data:** Hungry House has only a day of points, so for the look of the page, demo rows were written into the three marts for a moment, then rebuilt away. The page was checked over 28, 91 and 364 days, with the legend chips matching the bars.
  - **Save as Segment:** on Gold, it opened the builder named *Gold*, with `tier in [GOLD]`.
  - No console or HTTP errors.
  - `analyst@spaceburger.test` (Space Burger, programme off) saw the off state with no settings link.

## Result — 12c (2026-10-29)

Built as designed, in one commit, with these differences:

- **Supper runs past midnight, to 05:00, and Breakfast starts at 05:00.** D14 left orders after midnight open; a 01:00 order belongs with the night before it, not with breakfast. The rule is the dbt macro `cdp_day_part`, in `business_timezone`, and the CDP's `DayPart` enum names the five in order.
- **`/segments` is Compare, and the Library moved to `/segments/library`** (`segments.build`). Archiving a Segment and the builder's *All Segments* go back to the Library. The *Compare* and *Library* tabs and *New Segment* show only with `segments.build`, so an analyst sees Compare alone, with the names as plain text.
- **The baseline is read live.** All the Tenant's Members is `Rules::everyone()` (no rules), counted and summarised from the marts as of the last build when the page opens, so the quadrant lines and shares need no run of their own. When the warehouse can't be read, the page still lists every Segment with its run's figures, without the shares and lines, and says so.
- **An archived Segment's closing run records zeros.** It has no rules to read Members by, and its figures are never shown.
- **The main Day Part is the one with most Visits, the earlier in the day on a tie,** and none without a Visit. The table and *Side by side* name it with its hours.
- **Side by side starts with the three largest Segments that have figures and Members.** A fifth pick drops the oldest one, so the panel never refuses a click.
- **A Segment edited since its last run says so** (*Edited since…*): its figures are the earlier version's, as D13 intends.
- **The median Segment size is rounded** to a whole Member.
- **The value map plots the Segments with Members and both measures,** and counts the rest under it. When none can be plotted, it says why: no run has figures yet, or none of the Segments' Members visited in the 91 days.
- **`@genie/ui`'s `BubbleChart`:** one colour, a dark ring on the selected bubbles, which draw on top, and dashed quadrant lines. Its corner names are Unovis annotations, placed in the plot's own corners so they clear the axes whatever width the tick labels take. Their inset is a `calc()`, which Unovis evaluates though its `LengthUnit` type doesn't list it, so it is cast in one helper.
- **Every CDP table's scroll box is `relative`.** A table's `sr-only` header (the *Compare* column's, and Loyalty analytics' *Segment* column) was laid out against `<main>`, outside the box, so it widened the page at phone width (615 px at 390). All 16 wrappers changed, the earlier pages included.
- **The new `segment_runs` columns aren't loaded to `raw_cdp`.** The dlt source lists each column and the loader role is granted only those, and nothing in the warehouse reads the figures.
- **Translations paused** (the user, 2026-10-29): new strings need no Malay or Chinese entry, since a missing one shows in English. `AppTest`'s catalogue check is skipped. 12c's strings were translated before the pause.

Checked:
- **The CDP's suite:** 581 pass and 1 skipped (the catalogue check), serially (576 before, plus 6): the summary's 91-day window, Day Parts and Tenant scoping; a run recording the figures, and an archived Segment's zeros; the Compare page's figures, baseline and KPIs for the analyst, without archived Segments or another Tenant's; a run from before the slice; an edited Segment; *not built yet* and *unavailable*. `SegmentsTest` covers the routes and tabs for each role. Pint, `types:check` and `lint:check` are clean, and the build passes.
- **dbt** `build --select tag:cdp`: PASS=126 (124 before), with a unit test for the Day Part boundaries in Malaysian time and the accepted values of `day_part`.
- **The `data-pipeline` pytest:** 226 pass, with the same 5 failures.
- **The Dashboard:** `types:check` and `lint:check` are clean, and vitest has the same 2 `periodPicker` failures. `@genie/ui`'s lint is clean.
- **Timing:** a scratch Tenant (999) of 200,000 Members and 2,000,000 POS Orders over two years, as in 12a, but each order at a random time of day. `dbt build --select tag:cdp` took 31 s. As `cdp_reader`, five runs each after a warm-up, the median times were:

| Query | Median |
|---|---|
| All Members, counted | 13 ms |
| All Members, summarised | 1.75 s |
| A Prebuilt Segment, summarised (each run) | 0.33–1.25 s |
| The Compare page (`SegmentComparison::read`) | 1.04 s |

  All are under the 5-second limit. A summary sums 91 days of `cdp_member_daily` for the matching Members, so the broadest rules cost most; Weekly Regulars was the slowest Prebuilt Segment. The Day Parts' Visits followed their hours (Supper's 7 hours 225k, Tea's 3 hours 96k). The scratch rows were deleted and the marts rebuilt.
- **In the browser (Playwright):**
  - `segments:evaluate` gave Hungry House's 10 Segments runs with figures as of 28 Oct.
  - **`owner@genie.test`:** the tabs, the KPIs (10 Segments, the largest Occasional Visitors with 96, median 27, 377 memberships at 1.7 per Member), the value map with its four corners and tooltip, a bubble click taking a Segment out of *Side by side*, sorting, and the Library tab and back.
  - At 390 px wide: no page scroll on Compare and Loyalty analytics after the fix. *Campaigns* still scrolls (488 px): its header's buttons don't wrap. That is slice 10's page, left for later. Fixed on 2026-10-29: the header buttons wrap.
  - No console errors.
  - **`analyst@spaceburger.test`** (Space Burger, no CDP orders): no tabs, links or *New Segment*; 403 on `/segments/library`; the empty value map says no Members visited, and *Side by side* starts empty.

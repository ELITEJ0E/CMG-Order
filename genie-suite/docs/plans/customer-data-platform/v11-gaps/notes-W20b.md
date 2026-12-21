# W20b notes: the band drawer's reader, route and Pest

Map: slice-W20.md sections 1, 2, 3 "Server" / "Tests to extend", 4 "W20b", 5. Outputs: /Users/bx.chiew/.claude/jobs/b1e5275c/tmp/outputs/w20b-*.txt.
Pest only through `/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh <cmd>`. No pnpm test:ui, no migrate/seed/dbt/servers, no commit, no stash.

## Scope change (coordinator)
By Tier is W20a2 (tier-history mart). The response keeps the key `tiers` and returns **null** until W20a2 fills it.

## What exists (signatures)
- `AnalyticsPage::read(?Request, Closure(Period, FactsAsOf): array): array` -> `unavailable`, `asOf`, `firstOrderOn`, `period` (toArray) + read's keys; period null before the first build or first order.
- `Lifecycle::stages(Period)` -> `['stages' => [{key, members, share (of all five stages), previous, trend: list<int>}]]` from cdp_lifecycle_daily.
- `Period::start()`, `->end`, `->firstOrderOn`, `dayBefore()` (= the compare range's LAST day, not start-1!).
- `BucketRules::link(?Stage, ?Rhythm, ?tier): {href, existing}`; Prebuilt Segments first.
- `CampaignBuilderController::goals` (`/campaigns/create`, can:campaigns.manage): reads `voucher`, `segment` (-> redirect to builder + toast), `goal`, `change`. **No `stage`**: an unknown query key is ignored and the goals page renders, as v1.1's builder ignores `stage` and sends it to add-campaign.html (campaign-builder.html:36).
- All Members' stage filter: `/members?filter[stage]=<key>` (AllMembersTest :169).
- Channel values `pos`, `mini_program`, `app`; `LoyaltyChannel::App->needsMobileApp()`.
- Roles: admin + marketer have segments.build and campaigns.manage; support and analyst neither.

## Decisions
- Came From / Went day = the day before the period's first reported day (`start()->subDay()`), null when that is before the first order (v1.1 `d0 = r[0]-1`, `if(d0<0)`; MemberMeasures::moved uses start-1 too). Not `Period::dayBefore()`, which is the compare range's end and is a year back under Previous Year.
- Message for a band with no Segment of its own: `/campaigns/create?stage=<key>`. Add Campaign ignores `stage` and renders its goals (tested), as v1.1's builder ignores it; nothing invented. "Own Segment" = `BucketRules::segment($stage)` (new; `link()` now uses it): any active Segment with exactly `lifecycle_stage in [<key>]`, Prebuilt first, so Lapsing and Dormant; Active Members' Prebuilt has more rules, so Active has none.
- Share and trend from `Lifecycle::stages` (the row's own); `trend.all` = the four visited stages summed point by point.
- Days quiet: spans covering the last day, `percentile_disc(0.5 | 0.1 | 0.9)` of `last day - visited_on`; null with no Members.
- Came From: never_visited and no span on the day before both give `stage: null` ("No order yet"). Went: inner join (no Left).
- Channels: profile `main_channel` of the band's Members on the last day; `key: null` kept (no Visit in the year to the as-of date) for W20c to label or drop; `app` dropped without the Mobile App.
- Lists sorted most first; ties in Stage / LoyaltyChannel::EARNING order, other keys A-Z, null last.
- Before the first build: 200 with period null, members 0, trend empty, lists null/[] and the actions.
- Members link: `route('members.index', ['filter' => ['stage' => k]])` = `/members?filter%5Bstage%5D=<key>` (as LoyaltyController's tier link).

## Response (W20c's type)
{ period: {start, end, dayBefore: string|null} | null, stage, members: int, share: float|null,
  days: {median, low, high} | null, trend: {band: int[], all: int[]},
  cameFrom: [{stage: visited|null, members}] | null, wentTo: [{stage, members}] | null,
  tiers: null (W20a2 fills it), channels: [{key: string|null, members}],
  actions: {message: string|null, segment: {href, existing}|null, members: string} }

## Files
- app/Warehouse/LifecycleHistory.php (SPANS, spans())
- app/Analytics/BucketRules.php (segment())
- new app/Analytics/RecencyBand.php, app/Analytics/Http/RecencyBandController.php
- routes/web.php (lifecycle.recency.band, before /lifecycle/{measure})
- tests/Support/WarehouseMarts.php (stageSpan()), new tests/Feature/Analytics/RecencyBandTest.php
- tests/ui/database.php (spans in the replay: new span on a change of stage or of $last; inserted beside cdp_member_stages)

## Runs
- --filter RecencyBand: 12 passed (77 assertions). tests/Feature/Analytics: 137 passed.
- tests/Arch: 30 passed, 2 failed, both on app/DemoTenants/CheckDemoTenant.php (committed in 35162a27, not touched here): pre-existing.
- Pint: fixed import order in routes/web.php. No PHPStan in apps/cdp.
- Not run: pnpm test:ui (the UI seed's spans are untested until W20c's run).

## W20a2's CDP part: By Tier (after 8b3528ba)
- `LoyaltyHistory::TIER_SPANS` + `tierSpans()`; `WarehouseMarts::tierSpan()` beside `tierMove()`.
- `RecencyBand` injects `LoyaltyHistory` and `ProgrammeTerms`; `tiers(end, stage)`: band Members on the last day left-joined to the tier span covering it, grouped in SQL by `tiers.tier`, null merged into the lowest code in PHP (as `Loyalty::tiers`). Order: the programme's tiers lowest first, then codes it no longer has A-Z; rows with members > 0 only. Shape `[{key, members}]`.
- Null when `ProgrammeTerms::current()` is not enabled or has no tiers. v1.1 (`recency-band.js` `breakdown`) has no off case: it always draws Members by Tier, drops n = 0 rows, and leaves the section out when no rows are left; it sorts **most first** (`mixFor`), whereas the coordinator's brief says the programme's order: followed the brief, flagged.
- UI seed: `$tierChanges` (ordered recorded_at, id) feeds `cdp_tier_moves` as before and the new `cdp_member_tier_spans` (by KL day, the day's last to_tier, a span when it differs, ended_on = next start - 1, days to the as-of date). Logic checked in isolation (a script over sample changes); the seed itself is not run.
- Runs: --filter RecencyBand 14 passed (85); tests/Feature/Analytics 139 passed; tests/Feature/Loyalty 171 passed; Pint clean.
- Order changed (coordinator, following v1.1 `mixFor`): `tiers` most Members first through `ranked()` (as channels), ties in the programme's order lowest first, retired codes after A-Z. Test updated (1-20 Oct: SILVER 2, BRONZE 1, DIAMOND 1; 28 Oct all 1: BRONZE, SILVER, GOLD, DIAMOND). Runs: --filter RecencyBand 14 passed (85); tests/Feature/Analytics 139 passed; Pint clean.

# W14b notes (PV-24 to PV-36, Segments)

Slice map: slice-W14.md (Segments rows, lines ~56-73; DV-24 to DV-34 are deviations, keep). Reread it and this after a compaction.
W15 to keep: `SaveSegment::create` queues the first run; `SegmentsController::saved` toast. PV-34's Save must go through `create`.
Other worker (W14c) edits Vouchers/Loyalty/Rewards, also CdpLayout.vue, components.css, hifi.css, types/cdp.ts: exact-match edits only.
Tests through `/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh` from apps/cdp.

## Status by row (build session 2, 2026-12-09)

Built (untested yet): PV-33 (SAMPLE_SIZE 25), PV-35 (Show.vue `:daysd`, "0d"), PV-24 (Index: `formatFixed`, `formatMoneyWhole`, `mobileApp` prop from `index()`, `#cell-sales` tip `data-test="no-sales"`; Compare: `wholeMoney`/`visits` helpers, RankRow `supportTip` new in RankTable.vue; Edit: Lifetime Spend whole), PV-29 (new `J/session.ts`: `readSession`, `writeSession`, `useSessionChoice(key, values, fallback)`; keys `cdp.segments.top`, `cdp.segments.cadence`), PV-30 (`slots` ref + `keepSlots`, `colors` computed via `compareColor`), PV-31 (C `.panel-pair` `@container (min-width: 941px)`; `.cmp-tbl` `@media (max-width: 560px)`), PV-36 (C `.seg-trend .trend-tiles` media rules with `:where(:has())`).
Session 3 built: PV-27 (Index list state in sessionStorage `cdp.segments.list` {search, sort, filters, tab, page, url}, address filters win when `kept.url !== location.search`; name/rule `contains` filters; 50 a page), PV-34 (`GET /segments/create?copy=<id>` → Edit with `copyOf`, `suggestedName` from `SaveSegment::copyName` "Copy of X" / "(2)"; `store` takes `copy_of` via `SaveSegmentRequest::copyOf()`; POST duplicate route and `SaveSegment::duplicate` removed; SegmentsTest, ChangeLogWritersTest updated), PV-25 (`Fact::VisitCadence` 'visit_cadence' any/none of Rhythm values; `SegmentFacts::cadence()` uses `Rhythm::sql(usual_gap_days)`; `Rhythm::rule()`; `BucketRules` and prebuilt.json weekly/fortnightly/monthly/occasional use it; `segments.ts` `CADENCES`, `cadenceLabel`, lowercased fact names after the first line), PV-28 (`GET /segments/compare` `segments.side-by-side` → `CompareController::sideBySide`, page `Segments/SideBySide.vue`, CSS `.sbs-*` in components.css, `--sbs-1..4` in hifi.css outside the DS block, CdpLayout subpage of Segment Performance; Pest in CompareTest), PV-26 (migration 2026_12_09_000000 `channel_visits` jsonb; `SegmentFacts::summary` `channelVisits`; `MembershipHistory` writes it; `SegmentComparison::mainChannels()` ≥ `MAIN_CHANNEL_SHARE` 0.1, most first; row `mainChannels`; Index column "Main Order Channels" not default; CompareTest passes).
Session 4 built: PV-32 (`SegmentFacts::values(Condition, asOf, ids)`, `anonymised(ids)`, private `valueOf`, `visitedOutlets`; `MatchingMembers::outside` gives `anonymised`, `line`, `condition`, `value`; `segments.ts` `outsideText`; Edit.vue `outsideReason(member)`, "Matching profiles outside this segment:"). Tests: CompareTest (channels, mainChannels, side by side), SegmentFactsTest (values, visit_cadence), SegmentsTest (outside reasons, 25 sample, copy), PrebuiltSegmentsTest (rhythm Segments are Visit Cadence), RulesTest (two cadence refusals), LifecycleTest (BucketRules give visit_cadence). UI: segment-page.spec.ts (Duplicate, "42d", list state, Compare Segments), journeys/segments.spec.ts (duplicate and save), pages.ts Compare Segments. Deviations: three rows (call, W14b) after Segment Breakdown; DV row "Showing 25 of N". The stash at 09:54 was restored by the coordinator.

## Signatures and line numbers (as read 2026-12-09)

- A/Segments/Http/SegmentsController.php: `SAMPLE_SIZE = 20` (:42, PV-33 → 25); `index` :55-92; `create` :99-123 (reads `?stage/rhythm/tier`, renders Segments/Edit with `segment` null, `suggestedName`); `store` :125-132 (`$save->create(...)`, `BuilderHandoff::made`, `saved()` toast); `duplicate` :253-258 (POSTs, saves the copy: PV-34 replaces); `preview` :265-299 (`outside` from `MatchingMembers::outside`, gives `line` index only); `saved()` :334-350.
- A/Segments/SaveSegment.php: `create(name, description, Rules, User, ?Segment $copyOf)` logs `segment.duplicate` with `copy_of` when `$copyOf`; `duplicate()` :105 uses private `copyName()` ":name (copy)" / "(copy N)"; `nameTaken` public static.
- routes/web.php:127 `GET /segments` is `segments.compare` (Segment Performance, cdp.view); :129-140 the `can:segments.build` group, :139 `segments.duplicate` POST.
- A/Segments/Http/CompareController.php `index(SegmentComparison, BucketRules)`.
- A/Segments/SegmentComparison.php: `figures(Segments)` :56-76 returns `segments` keyed by id with members, share, visitsPerMonth, spendPerVisit (sen), salesPerMonth (sen), mainDayPart; `row()` :110-131; `runFigures(SegmentRun)` static.
- A/Segments/SegmentRun.php casts; `day_part_visits` jsonb (migration 2026_11_02_000000_add_compare_figures_to_segment_runs.php). No channel column.
- A/Segments/MembershipHistory.php `record(Segment, SegmentVersion, asOf, memberIds, summary)`: summary shape `{visits, collected, visitingMembers, dayPartVisits}`; writes the run row.
- A/Segments/EvaluateSegment.php: archived summary literal `['visits'=>0,...,'dayPartVisits'=>[]]` (must gain the new key too).
- A/Segments/SegmentFacts.php: `summary()` ~:312-332 (grouping sets over `facts->daily()` by day_part); `daily()` has a `channel` column (`choices()` reads it); `breakdown()` ~:226; `predicate()` ~:434 (`Fact::MainDayPart => anyValue('main_day_part', …)`); `column()` ~:560.
- A/Analytics/Rhythm.php: `condition()`, `sql(column)` (band CASE over round(gap)); keys weekly, fortnightly, monthly, occasional, not_known_yet.
- A/Segments/Fact.php: enum cases + `operators()` match + `window()`.
- J/segments.ts: `factLabel`, `factGroups` (rhythm group: usual_gap_days, lifecycle_stage), `options()`, `valueText()`, `conditionText()`, `ruleText()` (joins with " and "), `lineText()`; `salesChannelLabel` (pos/mini_program/app).
- J/pages/Segments/Index.vue: columns :54-95 (visits :86, sales :87, spend tip :88), `DEFAULTS` :99, `?family=` :112-113, `matching` :119-129 (name/rule search; family/status filters), no pager.
- J/pages/Segments/Compare.vue: `PICK_COLORS` :37, `money` :40 (sen), rankings :54-79, `ranking` ref :51, `cadenceMeasure` ref :105, picks/colors :166-198, compareCells :236-245.
- J/pages/Segments/Edit.vue: `lastSeen` (keeps "ago": v1.1's builder says "42d ago"), `outsideReason` :233-241, outside notice :352-364, Lifetime Spend :386 `formatMoney` → whole ringgit.
- J/pages/Segments/Show.vue: `duplicate()` :103-106 (router.post); `lastSeen` ~:310-318 (PV-35); `.seg-trend` FigureTrendCard ~:472.
- C (components.css, line numbers drift): `.panel-pair` ~:2849-2858 (`@container (min-width: 880px)`); `.cmp-tbl` ~:3944, its narrow rule ~:4062 `@container (max-width: 520px)`; `.trend-tiles` ~:5445-5462 (shared by 5 pages); `.seg-trend .trend-tiles:has(> :only-child)` ~:5794-5803.
- J/trend.ts:134 `COMPARE_COLORS`, :146 `keepSlots(had, picks)` (slots as indexes).
- J/layouts/CdpLayout.vue ~:95-106 the Segments group; `subpages` precedent at All Vouchers; J/search.ts `searchPages` reads `page.subpages`.
- J/pages/Campaigns/Performance.vue:110-127 sessionStorage precedent (`cdp.campaigns.top`).
- W14c's Vouchers/Index.vue pages client-side: `PER_PAGE` 50, `pageNumber`, `LedgerPage`, `watch([...]) → page 1` (copy the pattern for PV-27).

## Plan per row (not built)

- PV-24: Index visits `formatFixed(v, 1)`; sales `formatMoneyWhole`; Average Order tip "before vouchers" only with the Mobile App (find how other pages read the mobile_app entitlement); a null Sales a Month cell gets the tip "No visits a month recorded, so no sales a month". Compare.vue: Sales a Month and Room to Grow whole ringgit (`formatMoneyWhole`), Average Order keeps sen, visits `formatFixed(…,1)`, the missing support cells get the same tip. Edit.vue:386 Lifetime Spend whole ringgit.
- PV-25: new `Fact::VisitCadence = 'visit_cadence'`, operators AnyOf/NoneOf, values Rhythm keys; predicate `Rhythm::sql(usual gap column) in (…)`; label "Visit Cadence", values "Weekly Regulars", "Fortnightly Regulars", "Monthly Regulars", "Occasional Visitors", "Rhythm Not Yet Known" (Compare.vue `cadenceLabel`); prebuilt.json's four rhythm rules become `{"fact":"visit_cadence","operator":"in","value":["weekly"]}` etc. (SyncPrebuiltSegments then adds a new version; check PrebuiltSegmentsTest). Also `BucketRules::rules(null, $rhythm)` may switch to the fact. ruleText: every condition after the first with its fact name lower-cased (v1.1 lowers the first letter; our fact names are partly Title Case, so lower the whole fact name, never the values).
- PV-26: needs a migration (no column holds channel counts): `channel_visits` jsonb nullable on segment_runs, filled by `SegmentFacts::summary` (a second grouping set by `channel`) through `MembershipHistory::record`; `SegmentComparison::row` gives `mainChannels` (call to make: channels most visits first, those with at least ~10% of the Visits); Index column "Main Order Channels" off by default, `salesChannelLabel` joined with ", ". Write the migration only; never run it on dev.
- PV-27: sessionStorage `cdp.segments.list` holding search, sort, filters, tab, page (columns stay in localStorage via `useShownColumns`); URL filter on any column (`name`/`rule` contains, `status`/`family` oneOf), applied fresh when the saved state's `url` differs from `location.search`; `contains` filters on Segment and Rule; pages of 50.
- PV-28: `GET /segments/compare?s=1,2` (outside the build group, cdp.view), name e.g. `segments.side-by-side`; controller over `SegmentComparison::figures()` of all active Segments (bar maxima over all) plus picked rules and tiers; no `?s=`: the three largest with figures (DV-29b). Page `Segments/SideBySide.vue`: "Back to Segment Performance", "Compare Segments", 2-4 equal cards, name links only with segments.build, rule muted 13px, four rows with 6px bars in `#6f78e0 #3f9c92 #c0739f #b38b45` (add as vars in H), "As at <date>". CdpLayout: subpage "Compare Segments" under Segment Performance, which lights for `/segments/compare`; the library's `active` must exclude it. tests/ui/pages.ts entry; new spec; Pest CompareTest.
- PV-29: Compare.vue `ranking` and `cadenceMeasure` in sessionStorage (`cdp.segments.top`, `cdp.segments.cadence`), as Campaigns/Performance.
- PV-30: picks by `keepSlots` and `compareColor` from trend.ts; drop `PICK_COLORS`.
- PV-31: `.panel-pair` two-up from 941px container (v1.1 `@container cg (max-width:940px)` stacks); `.cmp-tbl` min-width 480 under `@media (max-width: 560px)`.
- PV-32: preview's `outside` gains the failing condition and the Member's own value (new `SegmentFacts` read per fact), anonymised / inactive reasons; text "<Field> is <their value> (rule requires <value>)." under "Matching profiles outside this segment:".
- PV-33: `SAMPLE_SIZE = 25`.
- PV-34: Duplicate becomes `GET /segments/create?copy=<id>`: builder titled "Duplicate Segment", name "Copy of X" (unique: "Copy of X (2)"), the source's rules and description, Back and Cancel to the source; Save posts `/segments` with `copy_of`, `store` passes the source to `SaveSegment::create` (Change Log `segment.duplicate`, first run queued). Remove the POST route and `SaveSegment::duplicate`; update SegmentsTest (:71, :121-133, :262-269), ChangeLogWritersTest:184, the UI specs.
- PV-35: Show.vue Last Seen `${days}d` (0 reads "0d"); Never visited kept.
- PV-36: `.seg-trend .trend-tiles` by window as v1.1: N across; ≤1240px with 4+ tiles three; ≤1100px two; ≤560px one; one tile `minmax(0,280px)` above 1100. Use `:where()` so the rules tie on specificity and order decides.

## Calls

- No code changed, nothing run: stopped by the coordinator during the reading.
- PV-26 needs a migration (no column fits); not written yet.
- No row needs a dbt change (daily facts already carry `channel` and the usual gap).

## Where it stopped (2026-12-09, session 4: done)

- Done: PV-24 to PV-36, all. Not done: v1.1's "The member is inactive." (no such state in the CDP; deviation row).
- Checks (all through the lock): Pest Segments + Analytics + ChangeLog 254 passed; pint passed; types:check and lint:check clean; build ok; full test:ui 557 passed, 1 failed (phone parity "identity colours" on /vouchers timed out under load; passes alone), journeys 86 passed with --no-deps.
- PV-31: .panel-pair checked on all 11 pages using it (Home, Member Trends, Member Contribution, Ordering Habits, Order, Segment Performance, Voucher Performance, Voucher, Loyalty Performance, Referral Performance, Campaign Performance) at 1440 (side by side, 1134px), 1180 and 1000 (stacked) and 390 (stacked); no overflow. Only a 1186-1246px window changes (now stacked).
- UI spec fixes outside Segments: shell.spec.ts search option match `/^Segment Performance/` (Compare Segments now also lists under Segment Performance).
- Deviations: three rows (call, W14b); "Showing 25 of N" in the builder row.
- Not run on dev: migration 2026_12_09_000000 and `segments:sync-prebuilt` (the coordinator raises them).

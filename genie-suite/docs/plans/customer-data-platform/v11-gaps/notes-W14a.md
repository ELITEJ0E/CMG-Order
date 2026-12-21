# W14a notes (PV-1 to PV-23, not PV-14)

Slice map: slice-W14.md. Reread it and this after a compaction.

## Status by row

(updated as built)

## Calls and findings

- PV-1: v1.1 links-row colours: `entityLinks` (P/shell.js:4089) gives seg/vouch/camp/auto the record's tile icon as a mask, coloured `--k`; mem #4338ca, tier #946200; the rest ink-3. On the Campaign page (the only page with a Segment link) v1.1's campaign-page.js:285 sets `.k-seg` #a21caf after shell's #9333ea, so a Segment link takes the tile's #a21caf: one colour per kind.
- PV-1 built: `--id-*` in H (hifi.css, after --series-5); `.id-tile--{seg,vch,camp,auto}`, `.elink`, `.rec-links .k-{camp,auto,vch,seg,mem,tier}` in C. k-classes put on the links in Members/Transactions/Vouchers/Automations/Campaigns/Segments Show and Loyalty/Tier. Campaign page's Segment link icon now IconChartPie (v1.1 masks the record's tile icon).
- PV-2 built: IconRefresh for Automations (search.ts, RecordTile, RecordSlideIn, Automations Show/Builder/Index, Vouchers Show carriers, Campaigns Show/Goals elinks, Segments Show). Bolt kept: AutomationFlow trigger, Automations/Show:216 + trigger link, Tier earn rate; Voucher Distribution link now IconBolt (v1.1 `zap`).
- PV-3 built: C `.data-tbl--list` first column sticky (after `tr > :last-child`), th z 2, first th z 3, first td z 1 on --card-bg.
- PV-4 built: RecordHead wraps in `.record-band` (data-test record-band) with a `tabs` slot; SegTabs moved into `#tabs` on Member, Voucher, Automation, Campaign (v-if tabs.length), Segment pages. CSS before `.rec-links` in C; embed `display: contents`; embed sticky tabs selector now `.cdp-embed-page > .record-band > .seg-tabs`. Parity test at parity.spec.ts:~535 needs updating (tabs' next sibling no longer the figures).
- PV-5 built: `formatFixed` in i18n/index.ts; Habits.vue:85, HabitsMeasure decimal format.
- PV-6 built: `DoNotDirectMarket::lift`, POST /members/{member}/allow-marketing (members.allow_marketing), DoNotMarketDialog `standing` prop; grants back the channels withdrawn, source staff_request, request_via null. Tests in DoNotDirectMarketTest.
- PV-7 built: AdjustPointsRequest::REASONS (Rule::in), Dropdown in AdjustPointsDialog; StaffTest, ChangeLogWritersTest, changes.spec.ts updated.
- PV-8 built: MemberRecord::notOnWhatsapp, prop `notOnWhatsapp`; WhatsApp row in reach; push chip "App push"; canMessage tip v1.1. Test in MemberProfileTest. v1.1's "replied STOP on WhatsApp" has no counterpart: our Stop promotions button opens the opt-out page, which withdraws every channel.
- PV-9 built: What They Order on RankTable (components/page/RankTable.vue), sort dropped (v1.1 rankBars has none).
- PV-10 built: PointsPanel `adjustments`, `expiryMonths`, `spendAsCashIn`, `uses` (cash/reward/voucher; replaces `rewards`), `reconciliation.earnedOrders`. PointsTab: facts dl dropped, v1.1 Title Case ledger lines, each adjustment its own line with day (`.ledger-sum-detail` in C), "Points and Vouchers Used"/"Points Used" by `mobileApp` prop (= devices !== null); tab label "Points" without the app. Kept Points History + Wallet, no Code column: DV-47 (call, W14a) in slice-W14.md. Tests in MemberProfileTest (3).
- PV-11 built: Lifecycle::secondOrderSeries (trend points, joined_on+30 folded, null where none joined) → trends.secondOrderRate.series; analytics.ts card spark. LifecycleTest updated.
- PV-12 built: Period::toArray 'firstDay'; analytics.ts noDataNote(period) ('No data for <span>' / 'Data from <day> only'), used as note for stocks (brand suffix kept) and flows when no period before.
- PV-13 built: CohortRetention: one teleported .cohort-tip (dark, v1.1 showCtip placement), hovered calendar month → .is-diag on cells (beely-blue inset), accruing row (no months[1]) gets an empty Month 1 cell 'Month not finished' (data-test cohort-accruing); Average cells tip 'Weighted Average'. title attr dropped.
- PV-15 built: Recency.vue members td font-semibold.
- PV-16 built: RecencyDistribution::rhythmCounts(asOf) (visited Members per Rhythm) → prop rhythmCounts (inside page read); options "<Rhythm>, N", pill label same, Panel description "<Rhythm> only, N members".
- PV-17 built: DEFAULT_BIN_DAYS 3; RecencyDistributionTest pins bin=7 where it counted 27 bins.
- PV-18 built: `.data-tbl--bands` on Recency page table (nowrap; the 440px cadence hide is now `.data-tbl:not(.data-tbl--bands) .cadence-col`, so the Member Trends card still hides it).
- PV-19 built: Transactions/Index labels 'Service', 'Subtotal' (keys orderType, gross unchanged).
- PV-20 built: TransactionsController show prop `memberName` (personal perm, non-trashed); Show link text memberName ?? code. TransactionsTest added.
- PV-21 built: Items `lines-subtotal` row, sum of line.net in Net column.
- PV-22 built: breakdown Subtotal, Service Charge, SST, Promotion Discount, Voucher Discount (DV-21), Grand Total; 'Paid by Cash Vouchers'.
- PV-23 built: Points card only for a Member (guest: breakdown alone, flex-col); rows Grand Total, "<Tier> Earn Rate" ×rate (points-earn-rate), Points Earned total, [DV-22 spent/points-to-cash], Points Expire/Expired (points-expiry, expired when expiresOn <= asOf), entries.

## Tests added (W14a)
- Pest: MemberProfileTest (PV-8, PV-10 x3), DoNotDirectMarketTest (PV-6), LifecycleTest (PV-11 series, PV-12 firstDay), RecencyDistributionTest (PV-16, PV-17), TransactionsTest (PV-20).
- UI: parity (PV-4 band test replaces the tabs test; PV-1 colours; PV-3 sticky), tables (PV-3 sideways within held test), shell (PV-2 search refresh icon), record-pages (PV-4 band, PV-20 to PV-23), measure (PV-5), member-trends (PV-11, PV-12, PV-13), journeys/members (PV-6 allow again, PV-7 to PV-10, PV-15 to PV-18), columns (PV-19).
- Checks: types ok, lint ok, pint ok; Pest Members/Loyalty/ChangeLog/Analytics/Transactions 585 pass; MembersTest/Rewards/Home/AppTest/Referrals/Vouchers 238 pass 1 skipped; build ok. test:ui running.

## Where it stopped (wrap-up, 2026-12-08)
- Done: PV-1 to PV-13, PV-15 to PV-23 (all built, Pest and UI specs added). DV-47 (call, W14a) added to slice-W14.md.
- Partly done: none in code. The last UI fix is unverified: journeys/members.spec.ts "Recency reads as v1.1" now allows trailing space in "Weekly, N " (`/^Weekly, [\d,]+\s*$/`); its rerun was stopped before it finished.
- Not started: PV-14 (waits on HITL 112).
- Late fixes after the summary above: Recency Members count is now `<b>` in a regular td (v1.1 `.rd-one`; parity's band-row font-weight 500 holds); member-trends cohort test scrolls the cell into view before hovering (tooltip hides on scroll, as v1.1); tables.spec phone probe is just right of the frozen column.
- Checks: types ok, lint ok (after the last edits), pint ok, build ok (after the `<b>` change); Pest 585 + 238 passed (1 skipped). Last full `pnpm test:ui`: 622 passed, 29 skipped, 1 failed (the Weekly journey, fixed since, not rerun).
- Next step: `pnpm test:ui -g "Recency reads as v1.1"`, then one full `pnpm test:ui`, then the report.
- No migrations or dbt changes. Nothing staged or committed.

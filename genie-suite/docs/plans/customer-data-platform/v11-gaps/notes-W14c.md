# W14c notes (PV-37 to PV-47; DV-1 to DV-47 into deviations.md, DV-10 dropped)

Slice map: slice-W14.md (Gap rows, Vouchers and Slide-ins/Loyalty; Proposed deviation rows). Reread it and this after a compaction.
Tests through `/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh <cmd>` from apps/cdp. W14b (Segments) works in the same checkout: touch no Segments file, packages/ui, dashboard, infra, bin; components.css by exact-match edits only. Lang files: translations paused (AppTest skipped), not touched.

## Map (where things are)

- All Vouchers: J/pages/Vouchers/Index.vue (client list: columns, DEFAULTS, tabs, search, sort); A/Customer/Vouchers/Http/VouchersController.php index() ~:57; VoucherRows::row(); `$ledger->period($request->query('period'))` as RewardsController::index (null before the first POS Order).
- Per-voucher figures: VoucherPerformance::overview($period)['vouchers'] via private byVoucher(): id, used, discount, sales, roi, issued, useRate, users, who{new,wonBack,regular}|null, judged, back30, back60.
- Views pattern: J/pages/Campaigns/Index.vue VIEWS + ListBar `:view` + `@clear-view` + useShownColumns `initial`.
- Paging: ListTable `page` prop (LedgerPage: page, lastPage, from, to, total) + `@page`.
- Points Spent: RewardsController::withCounts (PointEntry Redeem over copies, recorded_at in period).
- Outstanding: VouchersController show() profile: copies Unused, expires_on >= today, 0 when ended.
- PV-41: Vouchers/Show.vue Breakdown Panel ~:661, hint ~:691.
- PV-42: Vouchers/Settings.vue; VoucherSettingsController (PUT /vouchers/settings, all three fields); pattern Referrals/Rules.vue (ViewSection, SettingRow, SettingSwitch, switchToast, Dialog).
- PV-43: C `html.cdp-embed .detail-facts > div` 112px -> 128px (~:7497).
- PV-44: Loyalty/Analytics.vue; A/Analytics/Http/LoyaltyController::index.
- PV-45: analytics.ts tierColor (Settings.vue:146, Edit.vue:500); H tokens.
- PV-46: loyalty.ts membersSee (~:279-309).
- PV-47: Rewards/Edit.vue :86-90, :175-231.

## Calls

- PV-37: Issuing From/To = terms.valid_from/valid_until (the days it is issued in); "Ongoing" only when valid_until is missing (never today).
- PV-38: Code left out (HITL 108). Eligible Tiers reads "All members" (no tier rule on a Voucher). Points Price = active Rewards' prices. Value Given -> Discount Given (period; `renamed` valueGiven->discount, until->to). Held Now, Terms, Cap kept. Figures follow the period; Outstanding as at today. No Previous Period (row L50). Before the first order (period null) Issued/Used/Discount fall back to all-time counts, the rest dash. Users tip kept whole from v1.1; Won Back tip says Dormant (HITL 33); "Modelled…" dropped.
- PV-38 subpage: CdpLayout All Vouchers subpages "Acquisition and Retention" -> /vouchers?view=acquisition (search entry, v1.1 shell.js:3215).
- PV-40: sales = pos_orders.gross.
- PV-41: "Top 12 outlets by uses." whenever by outlet with rows (v1.1 voucher.html:187).
- PV-45: a 5th+ tier gets v1.1's fallback grey #9a9aa6.
- PV-46: "or on vouchers in the Mobile App" only when pointsToVoucher.
- DV-13 kept as deviation (ours leaves the unfinished month out); DV-3 written as deviation; DV-44 widens rows L57 and L40.

## Status by row

- PV-37/38/39: VoucherRows::figures + VoucherPerformance::vouchers; VouchersController::index (period, firstOrderOn, asOf, pointsPrices, figures); types VoucherListFigures; vouchers.ts whenText; Index.vue rewritten (views, ?sort=, paging 50, search). Tests TODO.
- PV-40: uses() gross; tooltips Show.vue:281, Performance.vue:85. Test TODO.
- PV-41: done in Show.vue (data-test breakdown-top). Spec TODO.
- PV-42: Settings.vue rewritten (ViewSection x3, SettingSwitch data-test with-promotions / points-on-cash-vouchers, Cap Alerts Edit -> dialog data-test cap-alerts-form, save-cap-alerts, alert-email-N; undoToast). Controller fields `sometimes`, back() no flash. leave.spec Voucher Settings test removed. Pest partial-save TODO.
- PV-43: C 128px + dt wrap rule; slide-in.spec new test (order facts).
- PV-44: LoyaltyController pointsActivity; Analytics.vue EmptyCard data-test loyalty-no-points. Pest + spec TODO.
- PV-45: H --tier-1..4/--tier-other; analytics.ts tierSwatch; Settings.vue:146, Edit.vue:500. Spec TODO.
- PV-46: loyalty.ts membersSee one line; loyalty.spec updated.
- PV-47: Rewards/Edit.vue Title Case; rewards.spec updated.

## Deviations written

- 44 new rows (DV-1..9, 11..42, 45..47 less 43/44), grouped after: Data status pill (shell: 1-4, 30, 31, 45, 46, 41), Replace Mobile Number (members: 5-9, 47), then analytics/orders (11-23), after Segment builder row (32), after Day Parts' hours (24-29, 33, 34), after Bonus Points' Minimum Spend (35-40), after Points Outstanding's change (42).
- Widened: Loyalty Rules' save bar (+edit pages, DV-43), A Reward's Voucher: Profile (+Points-to-voucher, DV-44), Points-to-voucher: the first column (+rows, tabs, search, DV-44), Previous Period row (+All Vouchers, W14c).
- 2 W14c call rows: All Vouchers Code/Eligible Tiers/own columns; figures before the first order.
- DV-10 marked dropped (feedback item 2) in slice-W14.md.

## Where it stopped

Stopped at the coordinator's wrap-up (nothing committed or staged).

- Done: all of PV-37 to PV-47 in code. Pest tests added (VouchersTest figures, pointsPrices and the no-period fallback; VoucherPerformanceTest gross; VoucherPageTest moved to gross; VouchersV2Test partial save; LoyaltyTest pointsActivity). Specs added: columns.spec (views, ?sort=, renamed keys, Use Rate tip), slide-in.spec (128px facts), journeys/vouchers (PV-37 to 39, 41, 42), journeys/loyalty (PV-45, PV-46 lines), journeys/rewards (PV-47). leave.spec's Voucher Settings test removed. Deviation rows written (see above); DV-10 marked dropped.
- Partly done: the UI verification. My new journey specs have not run yet (journeys did not run because earlier projects failed). PV-44 has no UI spec, since the seed has points; Pest covers it.
- Not started: nothing.
- Last checks: pint passed; types:check and lint clean; Pest on Vouchers, Analytics, Rewards, ChangeLog and Loyalty: 434 passed. Full test:ui after build: 521 passed, 27 failed, 32 skipped, 85 did not run (56 min). The failures are mostly outside W14c (reach, record-pages Member header, shell top bar and notifications, sweeps on Campaigns and Reward, member-trends, parity on dates and All Members, the empty search on Orders, Segments and Vouchers). Possibly W14c, still to check: phone measure.spec:53 (Voucher Performance's Compare with), phone parity.spec:637 (Compare vouchers), and the empty-search parity test for All Vouchers. An earlier desktop run of columns.spec and slide-in.spec had 33 passed and 7 failures, all from load timeouts in tests W14c did not touch.
- Next: rerun under the lock, with build: `sh -c 'pnpm build && pnpm test:ui --project=phone tests/ui/specs/measure.spec.ts tests/ui/specs/parity.spec.ts'`, then the desktop columns, slide-in and parity specs, then `--project=journeys --no-deps` on vouchers, loyalty, rewards and leave. Fix what is W14c's, then hand back.
- Files changed: app/Customer/Vouchers/{VoucherRows,VoucherPerformance}.php, Http/{VouchersController,VoucherSettingsController}.php, app/Analytics/Http/LoyaltyController.php; css/components.css (detail-facts embed), css/hifi.css (--tier-*); js/{vouchers,loyalty,analytics}.ts, types/cdp.ts, layouts/CdpLayout.vue, pages/Vouchers/{Index,Settings,Show,Performance}.vue, pages/Loyalty/{Analytics,Settings,Edit}.vue, pages/Rewards/Edit.vue; tests (Feature/Vouchers/{VouchersTest,VoucherPerformanceTest,VoucherPageTest,VouchersV2Test}, Feature/Analytics/LoyaltyTest; ui specs columns, slide-in, journeys/{vouchers,loyalty,rewards,leave}); docs deviations.md, v11-gaps/slice-W14.md, this file.

# CDP UI suite: which level each test belongs at

Read-only audit of `apps/cdp/tests/ui/specs/` as of 9 December 2026: commit 8d4903c8, plus the main checkout's uncommitted
edits to `segment-page.spec.ts`, `shell.spec.ts` and `journeys/segments.spec.ts`. Playwright was not run.

**Levels**
- **V:** Vitest component or helper test, beside its code. The harness exists since 8d4903c8: `tests/vitest/setup.ts` and
  `inertia.ts`, `MemberOrders.test.ts`, `ChannelBadges.test.ts`, `hours.test.ts`.
- **P:** Pest feature test with `assertInertia`.
- **B:** stays in Playwright.
- **Split:** a thin B part stays and the rest moves.

**How the Pest column was checked.** "Pest" means a test name I found in `apps/cdp/tests/Feature` by grep.
- "none found" means I grepped the likely file and nothing covers the behaviour.
- "not checked" means I did not open that area's files. Treat it as unknown, not as missing.

**Timings are estimates.** No per-test timings were available: the HTML report was not read, and nothing was run. Every
saving below is estimated from run counts and the waits in the code. To measure, run the suite once with
`--reporter=json`; this is the first thing to do before acting on the estimates.

---

## 1. Summary

### Counts

These are runs, not tests: a loop or a test at both sizes counts once per run.

| Level | Read-only specs, both projects (about 594 runs) | Journeys (86 runs) | Total runs |
|---|---|---|---|
| B: keep | about 430 (sweeps 234, parity about 110, slide-in 38, and the rest) | about 44 | about 475 |
| B, but one size is enough | about 120 of the 430 are a second run that adds nothing (section 3) | n/a | **about 120 runs saved** |
| Split | about 40 | about 10 | about 50 |
| V: move to Vitest | about 70 | about 20 | about 90 |
| P: move to Pest, or already in Pest | about 25 | about 12 | about 37 |
| Delete: an exact Pest duplicate already exists | 6 (segment-page Duplicate and Compare at both sizes, shell's export-hidden case) | 4 (Use in a Campaign, Edit scheduled, segments duplicate, referrals old link) | about 10 |

Of the 297 tests (594 runs) in the read-only specs:
- about 210 stay B;
- about 45 split;
- about 30 move to V;
- about 12 move to P.

Of the 86 journey tests:
- about 50 stay B, because their value is the flow;
- about 15 split;
- about 13 move to V;
- about 8 move to P.

### What the moves take out of the 3.8 min run

Estimates, with 6 workers.

- **One size where one size is enough.** About 120 fewer runs. Most of them are the sweeps' second axe and request pass,
  the three export downloads, and the parity piece loop. This saves 45 to 70 s of wall time.
- **V and P moves.** About 120 fewer runs. Many are short, but the journey ones are long and serial:
  - campaigns "each goal" loads 9 pages;
  - measure's compare tests load 4, 7 and 9 pages;
  - vouchers' builder steps.

  This saves 30 to 50 s.
- **`open()` waits for `networkidle`.** This is in `fixtures.ts:60`, and it waits at least 500 ms on every navigation.
  With about 1,000 navigations over 6 workers, that alone is 80 s or more of wall time. Waiting for an app-ready signal
  instead (for example a `data-ready` attribute that the layout sets after mount, or `domcontentloaded` and the page's
  main landmark) would save about as much as all the moves together.
- **Journeys are on the critical path.** The project depends on both desktop and phone, and journeys like loyalty run in
  serial. Moving journey checks to V or P shortens the tail directly.
- **Expected result:** about 3.8 min down to roughly 1.8 to 2.3 min, with the same coverage of what only Chrome can see.

### The biggest wins, in order

1. **Replace `networkidle` in `open()`** with an app-ready wait. It costs about 500 ms or more per navigation on every
   test.
2. **sweeps.spec.ts: run the width-independent checks once.** Overflow and clipping stay at both sizes. Axe, failed
   requests and the lit-sidebar check need only desktop. These checks are part of 117 tests × 2 runs. Split the test, or
   gate those checks on `!isMobile`.
3. **Run the export downloads on desktop only.** These are shell's "Export PDF/Excel on a figure page" (90 s timeout),
   "Member Trends workbook" and "a list page's PDF/Excel" (120 s timeout). They are the slowest tests in the read-only
   specs, and phone adds nothing to them. The workbook contents are already Pest: WorkbookExportTest "the workbook has a
   sheet per card as the page showed it…".
4. **parity.spec.ts: run the piece loop on one size.**
   - The 33 pieces, the 9 count-in-toolbar cases and the identity colours are about 45 runs to cut.
   - Keep both sizes only for the toolbar layout and listHead loops, which are measured at each width on purpose.
   - Move "every midfi name the shared theme reads is re-pointed" to plain Vitest. It reads files only and opens no
     page, yet runs twice.
5. **journeys/campaigns.spec.ts "each goal pre-fills…"** (9 goals in one test) and **"no voucher starter swap"** should
   become V on `startGoal()` and `useVoucherPick` in `builder.ts` and `campaignBuilder.ts`. Both are pure client logic.
6. **Delete the tests that are exact duplicates of Pest tests:**
   - segment-page "Duplicate a Prebuilt" → SegmentsTest "staff cannot edit, archive or restore a Prebuilt Segment, and
     duplicating one starts their own at version 1";
   - segment-page "Compare Segments side by side" → CompareTest "Compare Segments shows the picked Segments side by
     side…";
   - campaigns "Use in a Campaign" → CampaignBuilderTest "Use in a Campaign opens the builder on Who…";
   - campaigns "Edit a scheduled Campaign" → CampaignEditTest "Edit opens a scheduled Campaign at Review…";
   - referrals "old /referrals/rules/edit redirect" → ReferralRulesTest "the old form's link lands on the rules".

   Keep one click-through for the multi-tab or slide-in flows only.
7. **measure.spec.ts compare tests** (Voucher Performance opens 4 pages, Loyalty Performance 7, "against nothing" 9):
   - split them;
   - the "vs prev" absence and the legend's scale choice move to V on `FigureTrendCard` and `@/trend`;
   - one page per kind stays B for the measured legend placement;
   - run them on desktop only.
8. **member-trends.spec.ts:** run the lifecycle measure loop of 8 against the prototype on desktop only (16 runs → 8),
   and move the `?period=91` hrefs to V.
9. **columns.spec.ts** is already desktop only. Its loop of 9 Edit Columns tests (stored under its own key, survives a
   reload) is `useShownColumns` logic and should be V: one parameterised Vitest over the 9 keys, plus one B reload test.
10. **Template rebuilds** (section 4) are not per test, but a rebuild costs about 35 s.
    - The first run each day pays it, because the date is in the fingerprint.
    - Any branch that touches `resources/segments` pays it too. `prebuilt.json` is modified in the main checkout now.

### Other findings

- `specs/zz-panel-pair-check.spec.ts` is in neither the main checkout nor this worktree; it has already been removed.
  Nothing to do.
- Vitest in apps/cdp is three files old. Every V move below names the component or helper that does the work today. None
  of them needs a component changed, but several need the logic exported or pulled out:
  - `asMessage` in `resources/js/handoff.ts` is not exported;
  - `startGoal()` sits inside `Builder.vue`.

---

## 2. Per spec

The level is the target level. "Pest" is the existing Pest equivalent, or "none found" or "not checked" as defined above.

### sweeps.spec.ts: 1 test per page in pages.ts (117 tests, 234 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| `<page>` (×117) | no sideways overflow; no 5xx or failed requests; clipped text has an ellipsis; one sidebar item lit (desktop); axe label, button-name, link-name, aria-input-field-name, select-name | **B**, partly one size | — | — | Overflow and clipping need both widths. Axe, failed requests and the lit item do not depend on width: run them on desktop only. About 117 runs' worth of axe and request checks saved. |

### data.spec.ts (2 tests, 4 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Recency counts the seeded Members on the last day | the seed's Recency figures | **P** (or a post-build check in `database.php`) | LifecycleController@recency | RecencyDistributionTest "the bands are the stages over the period, against the day before it" covers the logic, not this seed | This is a seed sanity check: it needs no browser. One size. |
| A regular's addresses: primary first, City is the primary's | profile address order; City column | **P**, then **V** for the display | MembersController@show / @index | MemberProfileTest "the profile lists the delivery addresses…, their primary first (HITL 11)"; AllMembersTest "City and State are the primary delivery address's…" | Already covered: delete. One size. |

### screens.spec.ts (1 test, 2 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| loyalty tier-mix card screenshot | pixel baseline per project | **B** | — | — | It keeps a baseline per project, so both sizes are deliberate. |

### tables.spec.ts (2 tests, 3 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Recency bands sort by Members: high, low, then own order | client-side sort cycle | **V** | the Recency bands table's sort (client) | none found | The props come with all bands, and the sort is the page's own. |
| Held header stays while scrolling, frozen first column | sticky position measured | **B** | — | — | Keep. Phone is skipped for the sideways part. |

### columns.spec.ts (desktop only: 21 tests, 21 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Edit Columns on each of 9 lists (loop): a column taken off, stored under its own key, kept after a reload | localStorage key; the header gone after a reload | **Split**: V for 9, B for 1 | `useShownColumns` and each list's column definitions | — | Vitest can check the key and the restore with jsdom localStorage. Keep one B reload test. |
| Segments: the legacy `kind` key reads as Family | migration of the old key | **V** | `useShownColumns` legacy map | — | Pure. |
| Campaign Performance `?view=roi`: 8 heads, the stored choice untouched | the view picks the columns | **V** | the view-to-columns map plus `useShownColumns` | — | |
| Header tips on hover (loop of 6) | tooltip text on hover | **Split**: V for the text, B for one hover | the column definitions' tip text | — | One B hover test is enough. |
| All Vouchers `?view=acquisition`, `?sort=spent`, clear view | client view and sort | **V** | `pages/Vouchers/Index.vue` (the index sends every row; client-side) | VouchersTest covers the data only | |
| Vouchers legacy keys valueGiven/until | migration | **V** | `useShownColumns` | — | |
| All Members tab hover tip | tooltip | **B** (thin) | — | — | Or V for the text. |
| All Orders Edit Columns labels Service, Subtotal | labels | **V** | the All Orders column definitions | — | |

### form-kit.spec.ts (6 tests, about 10 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Date typed DD/MM/YYYY reads "3.9.1990"; refuses 31/02 | parse and format | **V** | `components/form/DateField.vue` plus `@genie/ui/lib/date-text` | — | Pure. |
| Calendar: keys and focus | keyboard navigation, focus moves | **B**, one size | — | — | Focus and keys. |
| Calendar min date: days and Previous month disabled | disabled state | **V** | DateField's calendar | — | Or keep B if the calendar is portalled; it is a jsdom-mountable component. |
| Time list "9:00pm", "12:00am", ArrowDown | labels plus keys | **Split** | `TimeField.vue`: labels V, ArrowDown B | — | |
| Choice cards: radiogroup arrows, dot left of the title | keys plus measured layout | **B**, one size | — | — | |
| Test Phone name wraps beside the switch and Remove | measured wrapping at each width | **B**, both sizes | — | — | Deliberately at both widths. It adds and removes a phone. |

### measure.spec.ts (10 tests, about 19 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Compare: every figure ticked, unique colours, legend right or own scale (members-messaged) | figure set, colours, legend side | **Split** | `FigureTrendCard.vue`, `@/trend` (`COMPARE_COLORS`, `countAxis`): colours and scale choice V; legend placement B | MemberMeasuresTest "the lines Compare with sets beside each figure…" covers the data | One size. Duplicated by journeys/campaign-performance test 1: keep one. |
| Member Sales: right or own scale | scale choice | **V** | `@/trend` axis logic | — | |
| Voucher Performance Compare (4 pages) | the compare list, lines drawn | **Split**: P exists, V for the drawing, B for one page | VoucherRows::compareWith | VoucherPageTest "Compare vouchers lists the Tenant's other Vouchers, the most used first…"; "Compare vouchers is not read off the Performance tab" | One size. |
| Loyalty Performance Compare (7 pages) | the same per figure | **Split**: V for the logic, one B page | `FigureTrendCard`, LoyaltyController@measure | not checked (Analytics/LoyaltyMeasuresTest likely) | One size. Seven page loads in one test. |
| Points Used: Cash Uses drawer | the drawer opens with rows | **Split**: P for the rows, B for the drawer | CashUsesController | MemberProfileTest "Points Used lists…" is the profile's, not this | One size. |
| Pills have no title; menus give the dates | DOM attributes and texts | **V** | `PeriodPicker.vue` | — | |
| Period bar pinned 12px under the top bar | measured sticky offset | **B** | — | — | Skipped under 768 already. |
| A figure against nothing shows no "vs prev" (9 pages) | absence of the delta | **V** | `FigureTrendCard` given a null comparison | MemberMeasuresTest "a period the first order cuts has no day or period before…" covers the props | One size. The largest single move here. |
| Orders per Member to two decimals | formatting | **V** | the figure formatter | — | |

### member-trends.spec.ts (13 tests, about 24 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Lifecycle measure pages (loop of 8) against the prototype: compare lines, tabs, columns | measured and structural parity | **B**, one size | — | MemberMeasuresTest covers the data | Desktop only saves 8 runs. |
| Cards' links keep `?period=91` | href query | **V** | the cards' link builder | — | |
| Movement links | hrefs | **V** | the Movement card | MemberMeasuresTest "Active Members… its Movement adds up" covers the data | |
| Acquisition Funnel against the prototype | parity | **B**, one size | — | AcquisitionFunnelTest covers the data | |
| Second-order spark; "Data from X only" | the text when the period is cut | **Split**: P for the props, V for the text | LifecycleController | LifecycleTest "a period is the last 28, 91 or 364 days…, cut at the first order…" | |
| Cohort tooltip and diagonal (desktop) | hover tooltip, measured | **B** | — | LifecycleTest "the join cohorts are the latest 12 months…" covers the data | |

### parity.spec.ts (69 tests, about 133 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Sidebar colours against the prototype (desktop) | computed colours | **B** | — | — | |
| Sidebar names and order against the prototype (desktop) | text order compared with the prototype file | **B** | — | — | It reads the prototype, so it needs the browser. |
| Sidebar: one group open (accordion) | opening one closes the other | **V** | the sidebar component | — | |
| Every midfi name the shared theme reads is re-pointed | file reads only | **V** (plain Vitest, no DOM) | `@genie/ui/theme.css` plus the app CSS | DesignTokensTest may overlap (not checked) | Opens no page and runs twice. |
| The re-pointing applies | computed CSS | **B**, one size | — | — | |
| Pieces (loop of 33) measured against the prototype | sizes, paddings, colours | **B**, mostly one size | — | — | Keep both sizes only for pieces with responsive padding or height. Most have none: check each piece's CSS for `md:`/`sm:` before cutting. |
| listHead (All Vouchers, All Campaigns) | measured | **B**, both sizes | — | — | Deliberate. |
| All Members tabs and head | measured | **B** | — | — | |
| Count in the toolbar (loop of 9) | the count sits in the toolbar | **B**, one size | — | — | Structural; the same at both widths. |
| Toolbar layout (loop of 4) | measured | **B**, both sizes | — | — | |
| Member header band against v1.1 | measured | **B** | — | — | |
| Identity colours | computed CSS | **B**, one size | — | — | |
| First column sticky | measured | **B**, one size | — | — | |
| All Segments columns against the prototype, tchip | columns plus chip | **Split**: B parity, V for the chip text | — | SegmentsTest "All Segments counts Campaigns and run figures" covers the data | |
| Recency histogram | measured | **B** | — | — | |
| Trend card tiles toggle lines | click toggles a series | **V** | `FigureTrendCard.vue` | — | |
| Compare vouchers: at most 4, URL `compare=` | client cap plus visit | **V** | `ComparePicker.vue` | VoucherPageTest "Compare vouchers lists…" covers the server | |
| How to read: dock (desktop) | measured dock | **B** | — | — | |
| How to read: each card's guide | text per card | **V** | the guide content map | — | |
| Dates "D Mon" against the prototype | formatter | **V** | the date formatter (`@genie/ui/lib/period` or the app helper) | — | |
| All Members rows never shorter than the prototype's | measured height | **B** | — | — | |
| Empty search (loop of 3) | measured empty state plus text plus tab count | **Split**: B for the measure, V for the text | — | — | |
| Tab counts under search | counts change with the search | **P** for server-side lists; **V** for client lists | All Members: MembersController@index (server); All Segments and All Campaigns: client | AllMembersTest "the tabs count each stage…"; TransactionsTest "each tab counts what it would show under the search…" | Choose per list. Server lists are already covered. |

### reach.spec.ts (3 tests, about 5 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Reach drawer: combinations sum to the Reachable tab, DND and none filters in the URL, the drawer fits the window | sums, hrefs, measured fit | **Split** | ReachController@channels (P), the drawer's hrefs (V), the fit (B) | ReachableTest "the drawer counts each live Member once by the broadcast channels…"; "Marketing's No consent leaves out Do Not Direct Market…" | Keep only the fit as B. |
| The drawer leads to /members/reachable, a 3-row breakdown | navigation plus rows | **Split**: P for the rows, B for one click | ReachController@show | ReachableTest "the Reachable Members page reads the period's last day…, and by broadcast channel" | |
| Preferred Payment plus Edit Columns new keys | column present, key | **V** (plus P for the data) | `useShownColumns`; MembersController@index | AllMembersTest "Preferred Day Part and Preferred Payment are the warehouse's…" | |

### record-pages.spec.ts (10 tests, 20 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Member header: 32px More, band white or solid, stage tooltip (desktop) | measured plus hover | **B** | — | — | |
| Member Orders server sort `orders_sort=-net`, `orders=1` | the URL and the order of rows | **P plus V**: already both | MembersController@show; `MemberOrders.vue` | MemberProfileTest "the Orders tab sorts every order by any column…"; "each Orders tab column sorts…"; MemberOrders.test.ts "sorts every order from a header: back to page one, the sort in the URL…" | Delete; covered at both lower levels as of 8d4903c8. |
| Referrer link and headers | link plus headers | **P plus V** | MembersController@show | ReferralsTest "the member page shows the code, the invites, who referred them and the friends they referred" | |
| No referrals card | empty state text | **V** | the referrals card component | — | |
| Order header links, breakdown order | links plus the order of rows | **P plus V** | TransactionsController@show | TransactionsTest "an order's page shows every field, its lines and refunds…" | |
| Guest order | no Member card | **P** | TransactionsController@show | TransactionsTest "an anonymised Member's orders keep their Member ID…" is close; a plain guest case was not found | Add one Pest case if missing. |
| Other Orders sort `others_sort=-total`; a row opens the slide-in | the sort plus the slide-in | **Split**: P for the sort, B for the slide-in | TransactionsController@show | TransactionsTest "the Member's other orders sort by any column…"; "each Other Orders column sorts either way" | |
| Slide-in hides the minor columns | columns at the slide-in width | **B** | — | — | Width-dependent inside the iframe. |
| All Orders: Customer and Payment via localStorage | column choice restored | **V** | `useShownColumns` | TransactionsTest "Payment lists how each order was paid…"; "Customer sorts Members' orders…" covers the data | |
| New Import words | static text | **V** | the Import page | not checked (ImportMembersTest exists) | |

### segment-page.spec.ts (8 tests in the main checkout's uncommitted file, 16 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Used In name is at least 240 wide | measured | **B**, both sizes | — | — | |
| "First run in progress" | text when no run | **P plus V** | SegmentsController@show | SegmentPageTest "until a new Segment's first run lands, Segment Trend says it is in progress…" | Only the wording is left for V. |
| Members tab "(N can be messaged)" | count text | **P plus V** | SegmentsController@show | SegmentPageTest "the Members tab says how many of those who match a channel can reach…" | |
| Prebuilt ⋯ menu offers Duplicate only | menu items | **V** | the Segment page's menu, from props | SegmentsTest "staff cannot edit, archive or restore a Prebuilt Segment…" | |
| Duplicate → `/segments/create?copy=`: "Copy of X", the title, the cancel link | builder props | **Delete (P exists)** | SegmentsController@create | SegmentsTest "…and duplicating one starts their own at version 1" (copyOf, suggestedName "Copy of Lapsing", "(2)") | The cancel href is V if wanted. |
| Last Seen "42d" | formatting | **V** | the formatter | — | |
| All Segments keeps its search in the session | sessionStorage round trip | **V** | `resources/js/session.ts` (new) | — | |
| Compare Segments side by side | bars and figures | **Delete (P exists)** | CompareController@sideBySide | CompareTest "Compare Segments shows the picked Segments side by side, each bar against the largest of all…" | Keep a B check only if bar widths are measured. |

### shell.spec.ts (16 tests, about 26 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Trail on a record: phone hides the name; scroll reveals it | measured plus scroll | **B** | — | — | Both sizes on purpose. |
| Trail on the builder | trail text | **V** | the trail component | — | |
| Top bar sizes 26/28 | measured | **B**, both sizes | — | — | |
| Data status popover 298 wide; sync polling via `page.route` | width plus polling | **Split**: B for the width, V for the polling (fake timers) | SyncController; the status popover | SyncTest (Warehouse) not checked for the polling | One size. |
| Search palette: keys | keyboard, focus | **B**, one size | — | — | |
| Search "Members (5 of N)", empty | group text | **P plus V** | SearchController | SearchTest "a group holds five, the first by name, and says how many there are in all"; "one letter, or none, finds nothing…" | Delete the B text check; V for "(5 of N)" wording. |
| Notifications (desktop): dock 400, read state, when-lines | measured plus read POST plus text | **Split**: B for the dock, P for the read state | NotificationsController | NotificationsTest "the bell's dot shows while any alert is one the person has not seen; opening the panel marks them seen" | |
| Notifications on phone: the panel | layout | **B** | — | — | |
| Search × clears | a click clears | **V** | the search input | — | |
| Export popover position | measured | **B** | — | — | |
| Export hidden without Export Members (intercepts `mayExport`) | button absent | **Delete (P exists)** | PageExportAccess | WorkbookExportTest "the top bar offers Export on a page as the server would export it"; "a page that lists Members' personal details is exported only with Export Members" | The spec comment already cites it. A V test of the button on `mayExport=false` is optional. |
| Export offered | button present | **V** | the top bar from props | WorkbookExportTest (above) | |
| Export hidden on /vouchers/settings | absent | **P** | PageExportAccess | WorkbookExportTest "the page exported is a page of the CDP" (dataset; settings case not confirmed) | |
| Export PDF/Excel on a figure page (90 s) | real downloads | **B**, desktop only | — | WorkbookExportTest "the workbook has a sheet per card…" | Slowest; phone adds nothing. |
| Member Trends workbook payload | the payload the page posts | **Split**: V for the payload builder (`@genie/ui/lib/page-export`), B for none | — | WorkbookExportTest for the server side | |
| List page PDF/Excel (120 s) | real downloads | **B**, desktop only | — | AllMembersTest "admin exports the filtered list in the columns shown…" | |

### slide-in.spec.ts (19 tests, 38 runs)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Row opens the slide-in; Back, reload, Close; width min(400, vw−16) | iframe, history, measured | **B**, both sizes | — | — | The only one that needs both widths. |
| The other 18 (focus trap, Escape, history entries, links inside the iframe, scroll lock, nested opens) | iframe, history, focus | **B**, one size | — | — | Navigation and history are what Playwright is for. Desktop only saves 18 runs. |

### Journeys (86 tests, 1 run each, desktop)

#### automations.spec.ts (6)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Add Automation: triggers, Continue, Flow | builder steps | **B** (flow) | — | AutomationBuilderTest (not checked by name) | |
| Edit at Review: locked, Save disabled until a change | dirty state | **Split**: V for the dirty state, B thin | the builder's dirty check | not checked | |
| Make It Automatic from=campaign | prefill | **P** | AutomationsController create | not checked | |
| Turn off, Undo, on | toast and Undo | **Split**: P exists, one B click | AutomationSwitch | AutomationSwitchTest "turning it off cancels its queued messages…, logs it and offers Undo"; "turning it on needs no confirmation…" | |
| Not Set Up | empty state | **V** | — | not checked | |
| A sent Automation's figures agree across cards | figures | **P** | AutomationPage | AutomationPageTest "its figures are this month's, whole, by channel and by day…" | Strong P: delete from B. |

#### campaign-performance.spec.ts (5)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Compare with scales | the same as measure test 1 | **Delete (duplicate)** | — | — | Keep one of the two. |
| Compare campaigns popover | picker | **V** | `ComparePicker.vue` | CampaignPerformanceTest (not checked by name) | |
| Breakdown tabs and rows, plus slide-in | tabs plus slide-in | **Split**: P for the rows, B for the slide-in | — | CampaignPerformanceTest | |
| Channel sort (client), Cost Breakdown link | client sort, href | **V** | — | — | |
| Lone dot | a single point drawn | **V** | chart point rendering | — | Or B if it is measured. |

#### campaigns.spec.ts (15)

| Test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| Step by step, save a draft | the whole builder flow | **B** | — | CampaignBuilderTest "Save as Draft keeps the plan as it is…" | Flow. Server-side save already P. |
| Each goal pre-fills name, Segment and starter (9 goals) | prefill per goal | **V** | `startGoal()` in `Builder.vue` / `campaignBuilder.ts` (client) | CampaignBuilderTest "a fresh plan starts on its goal, with the Tenant's Segments, rates and Test Phones" (props only) | The biggest journey move. |
| No Voucher: starter swap | client swap | **V** | `useVoucherPick` in `builder.ts` | — | |
| Use in a Campaign | opens on Who, picked | **Delete (P exists)** | CampaignBuilderTest "Use in a Campaign opens the builder on Who with the Segment or the Voucher picked, and says so (prototype v1.1, F3)" | | |
| Draft page rows | rows | **P** | CampaignPageTest | not checked by name | |
| Edit a scheduled Campaign | Review, When, Save | **Delete (P exists)** | CampaignEditTest "Edit opens a scheduled Campaign at Review, its next send in When, and Save Changes puts the plan onto it" | | |
| Delete Draft, Keep It | the dialog's cancel | **V** | the dialog | CampaignEditTest "Delete Draft deletes a draft only…" | |
| Send test form | form validation | **Split**: P, then B thin | — | not checked | |
| All Campaigns tabs and search | client tabs and search | **V** | `CampaignList` page (client, per the CampaignList.php docblock) | CampaignListTest "each Campaign has a row with what it is…" | |
| Pause, Undo | toast | **Split** | — | PauseEndAndPaymentTest (not checked by name) | |
| Paused: resume, ended | states | **P** | — | CampaignLifecycleTest / PauseEndAndPaymentTest (not checked by name) | |
| Links row, goal filter | hrefs | **V** | — | — | |
| WhatsApp failures tray, `/members?whatsappFailed=` | tray plus link | **Split**: P exists for the list | MembersController@index | AllMembersTest "View N Failed Members lists the Members a Campaign's WhatsApp failed for…" | Keep the tray click as B. |
| Funnel drop brackets | measured brackets | **B** | — | — | |
| Cancel Send | action | **P** | — | not checked | |

#### Other journeys

| Spec · test | Asserts | Level | Target | Pest | Notes |
|---|---|---|---|---|---|
| changes · adjust points → Change Log row and details | cross-page | **B** (flow) | — | ChangeLogPageTest; ChangeLogWritersTest | Thin; could be P. |
| content · banner add; pop-up hides the other | flow; client toggle | **B**; **V** | — | ContentPageTest (not checked) | |
| handoff · 3 multi-tab hand-offs | tabs, postMessage | **B** | — | SegmentsTest "a Segment saved in a tab a Campaign builder opened comes back…" | |
| handoff · malformed message dropped | ignore bad input | **V** | `asMessage` in `resources/js/handoff.ts` (export it) | SegmentsTest "a hand-off that is not well formed is left out…" | |
| leave · builder leave dialog, Back/Forward, tier sheet, beforeunload (3) | history, dialogs | **B** | — | — | |
| leave · WhatsApp template "Not saved yet" when clean | the dirty flag | **V** | `useUnsaved()` in `resources/js/unsaved.ts` | — | |
| loyalty (11, serial) · add tier, Who Would Move, tier header, tier counting, WMS follows the form, scheduled change, earn/spend validation, related pages, Points In/Out links, points name, swatch colours | mostly server, some client | **Split**: B for add tier and the scheduled change; P for validation, counting and the points name; V for links and swatches | LoyaltySettingsController | PointsNameTest "staff name points…"; TierCountingTest, EarnAndSpendTest (not checked by name) | Serial, so it is the critical path. Highest-value journey to thin. |
| members · DNDM / Allow Marketing | action | **Split**: P exists | MembersController | DoNotDirectMarketTest "support staff mark a Member Do Not Direct Market…"; "Allow Marketing Again gives back the channels…" | Keep one click. |
| members · profile v1.1 | layout | **B** | — | — | |
| members · Recency v1.1 rhythm and axis in the URL | client URL | **V** | — | RecencyDistributionTest | |
| members · anonymise | action | **Split**: P exists | — | AnonymiseMemberTest "an admin anonymises a Member…" | |
| members · add a Member (OTP) | flow | **B** thin | — | AddMemberTest "support staff add a Member…" | |
| members · change tier | action | **P exists** | — | ChangeTierTest "support move a Member to another tier with a reason…" | Delete or keep one click. |
| members · replace phone | flow | **B** thin | — | ReplacePhoneTest "a code goes to the new number…" | |
| messaging · templates filter, Limits Undo, Test Phones Undo and order, credit rates | mixed | **Split**: V for the filter, P for Undo | — | WhatsappTemplatesPageTest, MessagingRulesTest, TestPhonesTest (not checked by name) | |
| referrals · cap Undo | toast | **P exists** | ReferralRulesController | ReferralRulesTest "each dialog saves its own section…, with a toast and Undo" | |
| referrals · old `/referrals/rules/edit` redirect | redirect | **Delete (P exists)** | — | ReferralRulesTest "the old form's link lands on the rules" | |
| referrals · friend marked; KPI and funnel links | rows, hrefs | **P plus V** | — | ReferralsTest "All Referrals lists every friend…"; "each Referral Performance figure opens its page…" | |
| rewards · create a reward → list | flow | **B** thin | — | RewardsTest (not checked) | |
| segments · build, archive, restore; duplicate | flow | **Split**: B thin | — | SegmentsTest (save, versions, archive/restore, toast, copy_of) | The duplicate case is P. |
| slide-in · pause a Voucher in the slide-in, the list redraws; Automation dialog over the window | iframe plus dialog | **B** | — | — | |
| vouchers · builder steps, Limits, Summary and Estimated Cost | client wording and cost | **V** | `Edit.vue` `missing()`, `BuilderSummary.vue`, `voucherCost.ts`, `WalletPreview.vue` | VouchersTest "a Voucher's terms are checked" (keys, not wording) | Several long tests. |
| vouchers · Cash and locked rules | Edit.vue `locked` | **V** | Edit.vue | VouchersTest "once issued, only a Voucher's name and description change…" | |
| vouchers · bonus points | presets | **V** | `MULTIPLIERS` / `PresetNumber.vue` | VouchersTest "a bonus points Voucher is saved with its multiplier…" | |
| vouchers · 2 Test Phone send-test tests | send, blocked when paused | **Split**: V for `testBlocked`, B thin | — | SendToTestMembersTest (not checked by name) | |
| vouchers · paused Voucher; Ready tab and Campaigns tab; readiness by stage | Show.vue per stage | **V** | `Show.vue` (`primary`, `offersTest`, `pauses`), `ReadyCheck.vue` | VoucherPageTest "a Voucher not yet issued has no Performance…" | |
| vouchers · Terms beside Wallet at 900 | measured at a set viewport | **B** | — | — | |
| vouchers · duplicated draft | copy | **P exists** | — | VouchersTest "once issued… a copy takes the terms to change them" | |
| vouchers · phone stack at 390 | measured | **B** | — | — | |
| vouchers · delete a draft | action | **P exists** | — | VouchersTest "Delete Draft removes a Draft never issued…" | |
| vouchers · repeat orders | table | **P exists plus V** | — | VoucherPageTest "a Voucher's Repeat Orders count each Member once…" | |
| vouchers · All Vouchers columns, pages of 50, search | client | **V** | `pages/Vouchers/Index.vue` (the index sends every row) | VouchersTest covers the data only | |
| vouchers · breakdown, top 12 | text plus the cap | **P plus V** | VoucherPerformance | VoucherPageTest "a Voucher's Performance…, and where" | |
| vouchers · settings Undo | toast | **P** | VoucherSettingsController | none found (no VoucherSettingsTest) | Add Pest before removing. |

---

## 3. Tests that need only one size

Run these on desktop only, by gating with `test.skip(isMobile, …)` or by moving them into a desktop-only file.

- **sweeps.spec.ts:** the axe, failed-request and lit-sidebar parts of all 117 pages. Overflow and clipping stay at both
  sizes.
- **data.spec.ts:** both tests.
- **form-kit.spec.ts:**
  - calendar keys and focus;
  - calendar min date;
  - date typing;
  - time list;
  - choice cards.

  Not "Test Phone wraps", which is deliberate at both sizes.
- **measure.spec.ts:** every test except "period bar pinned", which already skips under 768.
- **member-trends.spec.ts:**
  - the lifecycle loop of 8;
  - the `?period=91` links;
  - Movement links;
  - the Acquisition Funnel;
  - the second-order spark.
- **parity.spec.ts:**
  - "every midfi name the shared theme reads is re-pointed" (it should be Vitest anyway);
  - "the re-pointing applies";
  - the 33 pieces, except any with responsive padding or height;
  - count in the toolbar (9);
  - identity colours;
  - first column sticky;
  - trend tiles toggle;
  - compare vouchers at most 4;
  - each card's guide;
  - dates "D Mon";
  - tab counts under search.
- **reach.spec.ts:** the drawer leads to /members/reachable.
- **record-pages.spec.ts:** every test except "slide-in hides the minor columns".
- **segment-page.spec.ts:** every test except "Used In name ≥240".
- **shell.spec.ts:**
  - data status;
  - search palette keys;
  - search groups;
  - search ×;
  - Export hidden or offered (3);
  - the export downloads, which are the slowest: figure page (90 s), Member Trends workbook, list page (120 s).
- **slide-in.spec.ts:** every test except "row opens… Back, reload, Close" (width min(400, vw−16)).
- **tables.spec.ts:** the Recency sort.

That is about 120 runs.

---

## 4. Per-test and per-run setup costs

- **`open()`** (`fixtures.ts:60`) is `goto` and then `waitForLoadState('networkidle')`. Every navigation waits at least
  500 ms of network quiet, and longer on pages that poll (the data status polls sync). This is the largest fixed cost in
  the suite. Replace it with an app-ready signal.
- **Template rebuild** (`tests/ui/database.php`, about 35 s). The fingerprint covers:
  - `database/migrations`, seeders and factories;
  - `resources/segments` (`prebuilt.json` is modified in the main checkout now, so the next run rebuilds);
  - `app/Segments/PrebuiltSegments.php` and `app/Broadcasting/Whatsapp/StarterTemplate.php`;
  - `database.php` itself, `tests/Support/WarehouseMarts.php` and the warehouse contract;
  - `data-pipeline/runner/migrations/*.sql`;
  - today's date, so the first run each day always rebuilds.

  If the date is in the fingerprint only so that "today" in the seeds moves, consider freezing the seeds' clock instead.
- **`global-setup.ts`** signs in through Keycloak once. `workerStorageState` signs in again per worker (6), which is
  fine.
- **Raised timeouts.**
  - In shell.spec.ts, `test.setTimeout(90_000)` with a 60 s download timeout on the figure-page export, and
    `test.setTimeout(120_000)` on the list-page export.
  - Neither should run twice.
  - No `waitForTimeout` exists in any spec, which is good.
- **Long multi-page tests**, each worth splitting:
  - measure.spec.ts "against nothing" (9 pages), Loyalty Performance compare (7) and Voucher Performance compare (4);
  - journeys/campaigns.spec.ts "each goal" (9 goals);
  - journeys/loyalty.spec.ts, 11 tests in serial.
- **`proto` fixture.** It opens the prototype from `file://` for each parity test. That is cheap per test but runs about
  130 times. A loop that measures several pieces could share one prototype page per worker (`test.describe` with a
  worker-scoped fixture).

## 5. specs/zz-panel-pair-check.spec.ts

This file is in neither the main checkout nor the worktree (`tests/ui/specs` lists none), so it has already been
removed. Nothing to do.

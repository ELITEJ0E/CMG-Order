# Follow-on inventory: Vouchers, Segments, Leave Without Saving?, list captions, HITL 73 and 76

*2026-12-01, for the follow-on group of [HITL 95](./hitl-details.md#95) (plus 73 and 76). Written before anything was built.*

The prototype is at `reference/CDP Prototype v1.1/` (abbreviated **P/**). The deck is `20261128 - CDP v1.1 Post-BD Round Changes Deck v1.1.html` (abbreviated **D p.NN**). App paths are relative to `apps/cdp/`: `resources/js` is shortened to **js/** and `app/` keeps its name.

---

## 1. Vouchers

### Ready vs Scheduled (P/ `voucher-data.js`)

- `statusOf` (370–378) checks in this order:
  1. **Ended**: every copy has expired.
  2. **Paused**.
  3. **Ready**: saved, status scheduled, and `issueWindow(v).none`.
  4. **Scheduled**: status scheduled, and the issue window has a start.
  5. **Running**: anything else.
- `issueWindow` (387–402) decides what "has a start" means:
  - Campaign vouchers: the start is the carrier campaign's first send. With no carrier, `none` is true and the voucher reads "not in a campaign yet".
  - Every other kind: the start is `valid_from`. With no date, `none` is true and it reads "no start date set".
- **Draft** in P/ means an unfinished builder save (`voucher-draft.html`).
  - The builder's **Create Voucher** (`voucher-builder.html:527–531`) lands the voucher directly in Ready or Scheduled. There is no Activate step.
- **Precise definitions:**
  - **Ready**: saved and complete, but nothing starts it yet (no start date, or no carrier campaign).
  - **Scheduled**: something will start it, at a known future moment (a `valid_from` in the future, or a carrier campaign's first send in the future).
- D p.06 says only "Ready (saved, no dates)". The prototype also counts a Campaign voucher with no campaign as Ready (see the contradictions section).

### Our states today

- `VoucherStatus` is `draft | active | paused | ended` (ADR-041).
  - `store` creates a Draft (`app/Customer/Vouchers/Http/VouchersController.php:79–89`, flash "Activate it…"). Activate is a separate action.
- `valid_from` and `valid_until` are always set. "No dates" never happens for us.
- The stage is worked out on the client only (`js/vouchers.ts:36–46` `voucherStage`): ended/expired → Ended; draft and paused unchanged; `valid_from > today` → Scheduled; anything else → Running. **There is no Ready.**

### Proposed mapping (decision F-A below)

| v1.1 | Ours |
|---|---|
| Draft | `status = draft` (complete but not activated; our builder cannot save an incomplete draft) |
| Ready | `active`, `valid_from ≤ today`, never issued, and **no carrier**: no live Campaign, no On Automation, no active Reward |
| Scheduled | `active` with `valid_from > today`, **or** carried by a non-draft, not-ended Campaign whose first send is in the future |
| Running | every other `active` |
| Paused / Ended | unchanged |

- Carriers need database reads, so the stage moves **server-side**: a PHP `VoucherStage` with its note, sent on every row and page. `vouchers.ts:36–46` then becomes a lookup of label and tone only.
- **Boundary:** ADR-025's arch test (`tests/Arch/CustomerApiTest.php:46–61`) stops the CDP's modules from using `App\Customer`, apart from the listed seams.
  - The reverse direction already happens (`app/Customer/Offers/IssueOutreach.php:5–6` uses `AutomationRun` and `Broadcast`; `CdpRecordNames` is used by `App\Customer\Changes\Http`).
  - Add a CDP-side read seam, e.g. `App\Campaigns\VoucherCarriers` (voucher id → live Campaigns / On Automations, with their next send), plus an arch rule naming its one user (`App\Customer\Vouchers\Http`).

### What v1.1 shows

- **List** (`vouchers.html`; tabs in `voucher-model.js:145,164`): Running, Scheduled, Paused, Ready, Drafts, Ended. The caption and Add Voucher sit in the table card (35–42); see item 4.
- **Voucher page** (`voucher.html`):
  - **Header (48–63):**
    - Shows `idTile('vouch')`, the name and a status chip.
    - `entityLinks` (header links): Offer, Type (filters the list), Distribution (filters the list), the Campaign or Automation (or "N campaigns", which opens the tab), and Runs.
  - **Primary action by distribution type (34–39, D p.06 "the header action matches the distribution type"):**

    | Voucher | Primary action |
    |---|---|
    | Promo | Add Codes |
    | Sent in a campaign | Send in Campaign |
    | Member offer, Ready | Set Launch Dates |
    | Otherwise | Edit Terms |

  - **The rest of the header actions (40–45):** Send to Test Members, Pause/Resume (only when `CAN_PAUSE = !NOTYET && !ENDED`, line 33), and ⋯ › Duplicate. An Ended voucher shows Duplicate only.
  - **Ready to Issue / Launch Readiness (`notYet()`, 248–275):** shown in place of Performance while NOTYET (216).
    - Title: "Launch Readiness" when there is a start, otherwise "Ready to Issue".
    - Subtitle: "Starts D." or "Saved and ready to issue." Both continue "Performance figures fill in once members redeem it."
    - Three checks:
      1. ✓ "Offer and terms set": the benefit and "valid …".
      2. The start:
         - with a start, ✓ "Linked to campaign X, sends D", "Promo code scheduled…" or "Launch scheduled, starts automatically on D";
         - without one, ⚠ "Not attached to a campaign yet: send it in a campaign to issue it to members", "No launch dates set yet" or "No code batch active yet".
      3. ✓ "Redemption channels ready": POS, Kiosk, Mobile App.
    - Actions: the matching CTA, then **Send to Test Members**.
    - Layout: `.vpre`, a grid of `1fr 336px` with the Wallet Preview in the aside; one column below 960px.
  - **Terms tab (224–236):** a two-column `vterms-g` layout.
    - Left column:
      - a Terms review box with Edit;
      - an "Always On" guard list;
      - a Distribution review box ("Not distributed yet" plus Send in Campaign when empty).
    - Aside: the Wallet Preview.
  - **Campaigns tab (237–240), "Campaigns Sending It":**
    - Columns: Campaign, Status, Type, Issued, Used.
    - Empty state: "Not in a campaign yet / Send it in a campaign to give it to a segment."
    - D p.08: "Used In lists live campaigns".
- **Clean Wallet Preview** (`voucher-model.js:246–262` `walletCard`; D p.06 "no internal type badge"):
  - A card with the title "Wallet Preview", the caption "How members see it in the Mobile App" and the status chip at the right.
  - Inside:
    - the brand mark;
    - the title, or "Untitled voucher";
    - the benefit, or "Choose an offer to preview";
    - a dashed seam;
    - a foot with the terms and a CTA reading Use, Paused or Ended.
- **Builder Summary rail** (`voucher-builder.html:434–507`; D p.06):
  - The Wallet Preview, then a Summary card with one row per step: Offer, Eligibility, Schedule, Limits, Distribution.
  - Each row has a completion dot (done, missing, or on for the active step) and opens its step with `goStep(i)`.
  - A pill reads "All 5 set" or "N of 5 set".
  - Limits read in plain words ("1 use per member", "Min. RM X", "Cap N", "N/day", "Stackable").
  - **Estimated Cost** appears only once an offer is set (`estDiscount`, `voucher-data.js:330–350`):
    - **Per Use**, with its basis line.
    - **Max Total**: audience × per use, otherwise "Set in campaign" or "Set a total cap".
    - A tip: "The most it could cost…".

### Ours today

- **List** (`js/pages/Vouchers/Index.vue`):
  - Tabs All, Running, Scheduled, Paused, Drafts, Ended (120–149).
  - Scope on the PageBar (192–196); Panel "All Vouchers" with no description (206).
- **Page** (`js/pages/Vouchers/Show.vue`):
  - Header (270–301): a kind chip and a stage chip; Activate, Send in a Campaign, Send to Test Members, Pause/Resume, and a ⋯ menu (Edit/Edit Terms, Duplicate, End).
  - No ID tile, no header links, no Wallet Preview.
  - Performance shows "Not sent yet" (313–328).
  - Tabs: Performance, Terms, Issues (128–132); no Campaigns tab.
  - Distribution panel (465–481), fed by `VouchersController::distribution()` (259–273): past issues and active Rewards only. Scheduled Campaigns and Automations are missing.
- **Builder** (`js/pages/Vouchers/Edit.vue`):
  - Steps: Offer, Schedule, Limits, Review (277–293; Eligibility and Distribution were dropped by HITL 26).
  - Aside `.bld-sum` (770–799):
    - a `.wallet-card` titled "In the Member's Wallet" with the stage;
    - a Summary of plain `bs-rows` (231–268): no dots, no step links, no count, no Estimated Cost.

### Gap

- **Data/backend:**
  - A server-side `VoucherStage` (Draft, Ready, Scheduled, Running, Paused, Ended) with its note (the Ready reason, the Scheduled start).
  - The `VoucherCarriers` seam and its arch rule.
  - `VoucherRows::row()` (41–61) and `show` send the stage and the carriers.
  - `distribution()` adds scheduled and live Campaigns and On Automations.
  - **No migration**, unless decision F-A goes the prototype's way.
- **UI, list:** a Ready tab (between Paused and Drafts, as in P/), and tab counts from the server stage.
- **UI, page:**
  - A `ReadyCheck` panel in place of Performance while Draft, Ready or Scheduled.
  - The header CTA chosen by distribution type. Ours has no Promo kind and no Set Launch Dates; Member-offer Ready → Edit Terms, Schedule step.
  - The ID tile and header links (reusing the `.rec-links` pattern from `js/pages/Campaigns/Show.vue:457–470`).
  - The Terms tab in two columns with the Wallet Preview aside.
  - The Campaigns tab (decision F-E).
- **UI, shared:** a `WalletPreview.vue` replacing `.wallet-card` (`resources/css/components.css:5320`) in Edit and Show.
  - Brand = shared `tenantName` (`app/Http/Middleware/HandleInertiaRequests.php:32`).
  - No kind badge.
- **UI, builder:** the Summary rail with dots, `goStep`, "N of 3 set" (our steps: Offer, Schedule, Limits) and plain-words limits.
- **Builder: Estimated Cost** (`Voucher.php:35–47` fields):

  | Voucher | Per Use |
  |---|---|
  | Amount off; Cash | known |
  | Percent off, with `max_discount` | capped at `max_discount` |
  | Percent off, without a cap | needs an average order (decision F-C) |
  | Percent off menu items | unpriceable: the CDP has no menu prices |
  | Bonus points | `PointWorth` (`app/Campaigns/PointWorth.php`) × extra points, which also needs an average order |

  - Max Total = `cap_total` × per use, otherwise "Set in campaign".

---

## 2. Segments

### v1.1

- **Fifth chart colour** (D p.07): `ET_COLORS` (`shell.js:2009`) is `#0600ec #0891b2 #c026d3 #d97706 #0f766e #6366f1`, so Room to Grow (the fifth) is **teal #0f766e**.
- **Dormant SEG-020:** `seg-history.js:153–158` `has()`:
  - Visits and Sales need both visits and spend.
  - Average Order and Room to Grow need spend.
  - So Dormant shows the Members tile only (`segment.html:35–40`).
- **Filled empty states** (SEG-007):
  - Breakdown tables have empty messages (`segment.html:101–108`).
  - Members has an in-table empty row (125–131).
- **Header** (58–75):
  - Actions: **Use in a Campaign** (primary, `campaign-builder.html?seg=`), Edit Rule, ⋯ › Duplicate.
  - `entityLinks`: Family; Members (opens the tab); Used In (one record, or "N campaigns" → `campaigns.html?segment=`); Rule.
- **Used In** (133–150): columns Campaign, Status, Broadcast, Sent, Messaged. It includes Automations and leaves out Drafts (`seg-model.js usedIn` 159–180).
- **Two-way with Campaigns** (D p.08):
  - `campaign-builder.html:36` skips the goal picker on `?seg` and `?v`.
  - 180–208 prefill step 1 and toast "Segment added: X", "Voucher attached: X" or "Segment and voucher added to this campaign".
  - Tips for Room to Grow and Sales a Month (D p.07).

### Ours

- **Figures:** `js/pages/Segments/Show.vue` FIGURES (112–118) and `trendFigures` (120–143) show a tile when any value is non-null.
  - Colours come from `FIGURE_COLORS` (`js/trend.ts:126`): `series-1, d1, d2, d3, d4`. **The fifth already draws, in `--d4` (#9333ea, purple), not teal.**
- **Dormant:** `app/Segments/SegmentComparison.php:144–158` `runFigures` sets `visitsPerMonth` and `salesPerMonth` to **0** (not null) when there are no visits.
  - So Dormant shows "0.0" and "RM 0" tiles; Average Order and Room to Grow are already hidden.
- **Header** (228–243):
  - Order: Duplicate, Edit Rule, Use in a Campaign.
  - The Use in a Campaign link (241) is `/campaigns/create` with **no segment id**.
  - No header links.
- **Used In** (291–318; `app/Segments/Http/SegmentsController.php:134–190`):
  - Campaign Broadcasts only: no Automations.
  - Columns are ordered Campaign, Broadcast, Sent, Status, Messaged.
- **Empty messages:** Breakdown 330; Members 364–365.
- **Campaign builder:** `app/Campaigns/Http/CampaignBuilderController.php:50–53` already redirects `?segment` / `?voucher` to build (goal = scratch), and `build()` (95–117) prefills the plan.
  - No prefill toast.
  - `js/pages/Campaigns/Builder.vue:47` starts at `plan.step`.
- **All Campaigns** has no `?segment=` filter (`app/Campaigns/Http/CampaignsController.php`).
- **Campaign page:** `js/pages/Campaigns/Show.vue:457–470` already links back to its Segment and Voucher.

### Gap

- **Backend:**
  - `runFigures` returns **null** visits and sales a month when the segment has no spend, so the tiles hide; check `SegmentTrend` and `js/pages/Segments/Compare.vue:67,75` keep their dash.
  - `SegmentsController::show` usedIn adds On/Off Automations (not Draft) with a Type column, and the header-link data (family, rule text, usedIn count).
  - The builder flashes the prefill toast when it is entered with `?segment` / `?voucher`.
  - All Campaigns accepts `?segment=` (a filter chip).
- **UI:**
  - Header order: Use in a Campaign (primary, `?segment={id}`), Edit Rule, ⋯ › Duplicate.
  - `.rec-links` for Family, Members, Used In and Rule.
  - Used In columns reordered to match P/.
  - Empty-state copy checked against `segment.html:101–108,125–131`.
  - Info tips on Room to Grow and Sales a Month.
- **Colour:** decision F-D. If teal, add a token rather than editing designer token files (`packages/ui/theme/*.tokens.*` stay untouched): append `--series-5` / `--d5` in the app's CSS, or ask design.
- **Migrations:** none.

---

## 3. Leave Without Saving? (D p.02, D p.11 assumption 12)

### v1.1

- `shell.js:374–395` `window.__leave` fires when `.bbar-st[data-state=dirty]` is set (`builder-frame.js` `BFRAME.status/track/dirty/leave`).
- The dialog is titled "Leave Without Saving?", with **Keep Editing** and **Leave**; the bar reads "Not saved yet".
- 11 P/ files carry it.
  - D p.02 says "16 builder and editor pages". Counting page modes gives 16 (below), but that count is ours, not the deck's.
  - `import.html` uses `BFRAME.bar` without the guard.

### Ours

- `js/components/form/LeaveGuard.vue` (prop `dirty`):
  - hooks `router.on('before')` and `beforeunload`;
  - skips non-GET visits **and same-pathname visits**.
- It is used only in `js/pages/Campaigns/Builder.vue`, `js/pages/Automations/Builder.vue` and `js/pages/Messaging/Template.vue`.

### The 16

| # | P/ page (mode) | Ours (route → page) | Guard today |
|---|---|---|---|
| 1 | `voucher-builder.html` (new) | `/vouchers/create` → `js/pages/Vouchers/Edit.vue` (dirty at 271) | no |
| 2 | `voucher-builder.html?edit=` | `/vouchers/{id}/edit` → same | no |
| 3 | `voucher-terms.html?c=` | same page: Show's Edit Terms opens `/vouchers/{id}/edit` (`Show.vue:340,480`) | no |
| 4 | `add-codes.html` | n/a: Promo codes not built | — |
| 5 | `add-voucher-codes.html` | n/a: Promo codes not built | — |
| 6 | `builder.html` (new segment) | `/segments/create` → `js/pages/Segments/Edit.vue` (saveState 75) | no |
| 7 | `builder.html?seg=` | `/segments/{id}/edit` → same | no |
| 8 | `campaign-builder.html` (campaign) | `/campaigns/build`, `/campaigns/{c}/build` → `js/pages/Campaigns/Builder.vue` | **yes** |
| 9 | `campaign-builder.html?auto=` / `?editauto=` | `/automations/{a}/build` → `js/pages/Automations/Builder.vue` | **yes** |
| 10 | `add-broadcast.html` | Follow Up is a dialog (`js/components/campaigns/page/FollowUpDialog.vue`) | n/a (dialog) |
| 11 | `whatsapp-template.html` | `/messaging/templates/create`, `/{id}` → `js/pages/Messaging/Template.vue` | **yes** |
| 12 | `banner-editor.html` | `/content/create`, `/content/{item}/edit` → `js/pages/Content/Edit.vue` (245) | no |
| 13 | `loyalty-settings.html?edit=points` | `/loyalty/edit/points` → `js/pages/Loyalty/Edit.vue` | no |
| 14 | `loyalty-settings.html?edit=tiers` | `/loyalty/edit/tiers` → same | no |
| 15 | `edit-tier.html` | `/loyalty/edit/tiers?tier=CODE\|new` → the TierSheet in `Loyalty/Edit.vue` | no (and the same-pathname skip means a query change never asks) |
| 16 | `import.html` | `/members/imports/create`, `/{id}/edit` → `js/pages/Members/Imports/Create.vue` (no dirty state) | n/a: no guard in P/ either |

Our editors with **no P/ counterpart page**. In P/ their editing moved to dialogs, or is a plain settings form:

- `js/pages/Rewards/Edit.vue` (59; `/rewards/create`, `/rewards/{id}`)
- `js/pages/Referrals/Edit.vue` (133; `/referrals/rules/edit`). P/ `referral-rules.html:17,126` retires the one-page form for per-section dialogs (out of scope).
- `js/pages/Members/Edit.vue` (38)
- `js/pages/Vouchers/Settings.vue` (26)
- `js/pages/Messaging/Rules.vue` (`useForm` 30; no dirty state)

All are non-Inertia-router cases for the guard. **Decision F-F.**

### Gap

- **UI:** add `<LeaveGuard :dirty>` to Vouchers/Edit, Segments/Edit, Loyalty/Edit (both parts), Content/Edit, plus whatever F-F adds.
- **TierSheet:** the sheet's Close/Cancel asks when it is dirty (the same dialog, driven by a `useLeaveConfirm()` the guard exposes), because the URL change stays on one pathname.
- **Bar label:** every bar reads "Not saved yet" (check each `saveState` label).
- Backend, data, migrations: none.

---

## 4. The list's description inside the table card (D p.09)

### v1.1

The caption sits inside the table card, and the Add button sits in the card header (`.tl-hacts`); the page itself keeps only an h1:

- `vouchers.html:35–42`: "Every voucher, drafts included."
- `transactions.html:81`: "Every order in the period, including guest orders with no member attached."
- `all-referrals.html:36`: "Every invite, who it went to and how far it got."
- Already matched: `campaigns.html:90`, `auto-campaigns.html:73`, `whatsapp-templates.html:56`.
- All Members and All Segments keep their scope outside the card.
- Select Two checkboxes are held for v1.2 (D p.09).

### Ours

- Already in the card: `js/pages/Campaigns/Index.vue:303`, `js/pages/Automations/Index.vue:239`, `js/pages/Messaging/Templates.vue:160`.
- Not yet:
  - `js/pages/Vouchers/Index.vue`: PageBar scope 192–196; Panel 206 has no `description`.
  - `js/pages/Transactions/Index.vue`: 244–260.
  - `js/pages/Referrals/Index.vue`: PageBar scope 111; Panel ~119.

### Gap

- **UI only:**
  - Move the copy into `Panel`'s `description` (`js/components/page/Panel.vue` props: title, description, tooltip, panelClass), using P/'s wording.
  - Drop the PageBar `scope`.
  - Move Add Voucher (and Voucher Settings, if P/ keeps it there) into the card header, as on Campaigns/Index.
- No backend.

---

## 5. HITL 73: Send to Test Members before launch, ticking only Preselected phones

### v1.1

- Send to Test Members sits in the Ready to Issue checklist's actions (`voucher.html:247–275`) and in the header (40–45).
- The modal is at 297–326.
- `TESTERS` (282) ticks `on: true` only for the phones Preselected in `test-phones.html:22–25`.
- Answer 2026-12-01 (`hitl-details.md` §73, line 279): follow v1.1.

### Ours

- `js/components/vouchers/SendTestDialog.vue:26–31` ticks every phone that has a Member:

  ```ts
  form.defaults({ phones: props.phones.filter((phone) => phone.member).map((phone) => phone.id) });
  ```

  The campaign dialog already does it right (`js/components/campaigns/CampaignTestDialog.vue:29`).
- `TestSends::phones()` returns `preselected`, but `app/Customer/Vouchers/Http/VouchersController.php:132–135` strips it. `VoucherTestPhone` (`js/types/cdp.ts:627`) has no `preselected` field.
- **Before launch is refused today:**
  - `app/Customer/Vouchers/VoucherTests.php:51–58` needs `isOpen()` ("activate it to test it" / "resume it to test it").
  - `Show.vue:84–100` blocks the button for Draft and Paused.
- **A test copy's usability is decided in the CDP**, not on the POS:
  - `app/Customer/Vouchers/VoucherHolds.php:67` needs `copiesUsable()` (active or paused), and `Wallet.php:30` likewise.
  - The copy's days come from `Voucher::copyDays` (183–188) → `Validity::copyDays` (27–34). Fixed validity uses the voucher's own `valid_from`, so a test copy of a Scheduled voucher cannot be used before its start.

### Gap

- **Backend:**
  - Keep `preselected` in the `show` props.
  - `VoucherTests::send` accepts Draft and Scheduled (and Ready); paused and ended are still refused, per decision F-B.
  - `VoucherHolds` and `Wallet` treat a **test** copy (`member_vouchers.test = true`, set at `VoucherTests.php:85–94`) as usable while the voucher is Draft or Active.
  - A test copy's days start today and run for the voucher's length (F-B).
  - Tests: Feature tests for draft/scheduled sends and for holding a test copy.
- **UI:**
  - The dialog ticks `phone.member && phone.preselected`.
  - `VoucherTestPhone.preselected`.
  - `offersTest` and `testBlocked` (`Show.vue:84–100`) drop the Draft block.
  - The button appears in the ReadyCheck actions (item 1).
- **Data/migrations:** none: test copies already carry `test = true`.

---

## 6. HITL 76: the tier page header

### v1.1

- `tier.html:80–90`:
  - `idTile('mem', null, 'rew')`: a round grey `--fill` tile with a star.
  - The name, then a pill "Tier N of M".
  - Actions: **View Members in This Tier** (primary) and **Edit {name}**.
  - `entityLinks`:
    - Members: "N members" → `members.html?tier=`, tip "% of all members".
    - Qualifies: "N pts/yr" or "Entry tier" → `loyalty-settings.html`.
    - Earn Rate: "×earn points per RM 1".
  - No caption.
- `edit-tier.html:67` repeats the tile and the pill in the editor bar.
- The §76 design ("no ID tile or status chip", `hitl-details.md:314`) is superseded: the user wants v1.1's header.

### Ours

- `js/pages/Loyalty/Tier.vue` (props 23–37):
  - The header (103–116) shows the name only.
  - Buttons: View Members in This Tier, Save as Segment / Open Segment, Edit :tier.
- `app/Analytics/Http/LoyaltyController.php:58–108` `tier()` sends `{code, name, entry, fromPoints, period, earnRate}`.
  - It already has `$index` and `$terms['tiers']`, so position and count cost nothing.
  - `profile.members` exists only when facts are present.
- ID-tile variants: `--auto --camp --hol --seg --vch --more --lg --xl`. **No tier variant.**

### Gap

- **Backend:** `tier.position` and `tier.count`, plus `members` and `share` for the Members link (from the profile, null when there are no facts).
- **UI:**
  - A new `id-tile--tier` (round, `--fill`, star icon).
  - The "Tier N of M" pill.
  - `.rec-links` for Members (→ `/members?tier=CODE`), Qualifies (→ `/loyalty/edit/tiers`, or the settings page) and Earn Rate.
  - Save as Segment stays on the bar (§76).
  - The same tile and pill on the TierSheet header in `Loyalty/Edit.vue`.
- **Earn Rate wording:** P/ shows the multiplier ("×1.5 points per RM 1"); ours shows base × multiplier. Keep ours. It is a build call, so it is not raised as a decision.
- Data/migrations: none.

---

## Deck vs prototype

- **"16 builder and editor pages"** (D p.02): P/ has 11 files and 14 guarded modes; 16 is reached only by counting `?editauto` and `import.html` (the latter has no guard).
- **Ready = "saved, no dates"** (D p.06): P/ also counts a Campaign voucher not yet in a campaign as Ready (`issueWindow`).
- **Leave dialog wording:** D p.11 assumption 12 notes the Back Office Pattern Sheet v0.3 says "Discard Changes". P/ and the deck use **Leave**. Follow P/.
- **Room to Grow:** D p.07 says the fifth colour is teal. Our build uses purple `--d4`, which `hifi.css:204–213` also defines.
- **Test modal:** "skip quiet hours" was already dropped (HITL 73).
- **Earn Rate:** see item 6.

---

## Decisions for the user (proposed HITL 104–109; the next free number is 104)

**F-A (104). Voucher Draft vs Ready**
- **Decision:** does Create Voucher land a voucher straight in Ready/Scheduled, as in v1.1, or keep our Save as Draft then Activate?
- **Options:**
  1. Keep Draft → Activate, and derive Ready/Scheduled for active vouchers.
  2. v1.1: Create = active; Draft = incomplete save (nullable terms, a migration).
- **Recommendation:** 1. Same screens, no schema change, and ADR-041 holds.
- **If you don't answer:** build 1.
- **Details:** item 1 above.

**F-B (105). Testing before launch**
- **Decision:** may a Draft or Scheduled voucher be tested, and when can its test copy be used?
- **Options:**
  1. Draft and Scheduled testable; the test copy usable from today for the voucher's length.
  2. Scheduled only; the test copy follows the real dates.
- **Recommendation:** 1. Staff can redeem it on a till now, which is the point of a test.
- **If you don't answer:** build 1.
- **Details:** item 5.

**F-C (106). Estimated Cost without a price**
- **Decision:** what Per Use shows for a percent-off without a cap, a bonus-points offer, and percent off menu items.
- **Options:**
  1. Use the members' average order over the last 90 days; menu items show "Can't estimate".
  2. Show Estimated Cost only for fixed-value and capped offers.
- **Recommendation:** 1. Most offers get a figure, and the basis line says where it came from.
- **If you don't answer:** build 2, then add 1.
- **Details:** item 1.

**F-D (107). Room to Grow's colour**
- **Decision:** the fifth figure's colour.
- **Options:**
  1. Teal #0f766e, as in v1.1 (a new app token).
  2. Keep purple `--d4`.
- **Recommendation:** 1. It matches the prototype and the deck.
- **If you don't answer:** keep `--d4`.
- **Details:** item 2.

**F-E (108). Connected links in scope**
- **Decision:** add the voucher page's Campaigns tab and header links, and the segment's Automations in Used In (D p.08), in this group.
- **Options:**
  1. Yes, in F5 and F3.
  2. Later.
- **Recommendation:** 1. "Two-way links" is half-done without them.
- **If you don't answer:** build 1.
- **Details:** items 1 and 2.

**F-F (109). Which other editors get the guard**
- **Decision:** guard Rewards, Referral Rules, Member and Voucher Settings edits, which have no v1.1 page.
- **Options:**
  1. Guard every form that holds unsaved work.
  2. Only P/'s pages.
- **Recommendation:** 1. Losing a half-typed form is the same harm anywhere.
- **If you don't answer:** build 1.
- **Details:** item 3.

---

## Slices

Each slice is one commit for one worker. The verifier compares each named P/ page with ours at **1440 and 390**.

| Slice | What | Our pages and code | Verifier compares |
|---|---|---|---|
| **F1** | Leave Without Saving? on every unguarded editor; the TierSheet's close asks; "Not saved yet" | `Vouchers/Edit`, `Segments/Edit`, `Loyalty/Edit` (+ TierSheet), `Content/Edit`, plus F-F's `Rewards/Edit`, `Referrals/Edit`, `Members/Edit`, `Vouchers/Settings`; `LeaveGuard.vue` (exposes a confirm for in-page sheets) | `voucher-builder.html`, `builder.html`, `loyalty-settings.html?edit=points`, `edit-tier.html`, `banner-editor.html`: make each dirty, then navigate away |
| **F2** | List captions in the card; Add button in the card header | `Vouchers/Index`, `Transactions/Index`, `Referrals/Index` | `vouchers.html`, `transactions.html`, `all-referrals.html` |
| **F3** | Segments: null figures without spend (Dormant), header order and links, Use in a Campaign `?segment=`, the builder's prefill toast, Used In with Automations and P/'s columns, empty states, tips, the fifth colour per F-D; All Campaigns `?segment=` | `Segments/Show`, `SegmentComparison`, `SegmentsController`, `CampaignBuilderController`, `Campaigns/Builder`, `Campaigns/Index`, `CampaignsController`, `trend.ts` | `segment.html?seg=SEG-020` (Dormant), `SEG-007` (empty), `SEG-034`, `SEG-038`; `campaign-builder.html?seg=…`; `campaigns.html?segment=…` |
| **F4** | HITL 76: tier header (tile, "Tier N of M", links); the same on the TierSheet | `LoyaltyController::tier`, `Loyalty/Tier`, `Loyalty/Edit` TierSheet, `components.css` (`id-tile--tier`), `types/cdp.ts` `LoyaltyTierPage` | `tier.html?t=Gold`, `tier.html?t=` (the entry tier), `edit-tier.html?t=Gold` |
| **F5** | Voucher stages server-side (Ready, Scheduled with carriers); the `VoucherCarriers` seam and arch rule; the list's Ready tab; `distribution()` with Campaigns and Automations; the voucher page's Campaigns tab and header links (F-E) | `VoucherStage` (new), `VoucherRows`, `VouchersController`, `App\Campaigns\VoucherCarriers` (new), `tests/Arch/CustomerApiTest.php`, `vouchers.ts`, `Vouchers/Index`, `Vouchers/Show` (header, tab) | `vouchers.html` (each tab), `voucher.html?c=VCH-017` (Ready), a Scheduled one, `VCH-006` (Paused); its Campaigns tab |
| **F6** | `WalletPreview.vue`; Ready to Issue / Launch Readiness in place of Performance; header CTA by distribution; Terms tab in two columns with the preview aside | `components/vouchers/WalletPreview.vue` (new), `components/vouchers/ReadyCheck.vue` (new), `Vouchers/Show`, `Vouchers/Edit` (the preview only) | `voucher.html?c=VCH-017`, a Scheduled voucher, a Running voucher's Terms tab, `VCH-006`; the 960px fold |
| **F7** | HITL 73: Preselected ticks; testing before launch per F-B (VoucherTests, VoucherHolds and Wallet for test copies, copy days); the button in ReadyCheck; Feature tests | `SendTestDialog.vue`, `types/cdp.ts`, `VouchersController::show`, `VoucherTests`, `VoucherHolds`, `Wallet`, `Voucher::copyDays`, `Show.vue` | `voucher.html?c=VCH-017`: open Send to Test Members (only Preselected ticked); `test-phones.html` |
| **F8** | Builder Summary rail (dots, step links, "N of 3 set", plain-words limits) and Estimated Cost per F-C (backend average order if 1) | `Vouchers/Edit`, `VouchersController::create/edit` (the average order), a `VoucherCost` helper (new) | `voucher-builder.html` (new, each step), `voucher-builder.html?edit=VCH-017` |

**Order:**
- F1–F4 are independent of each other and can run in any order.
- F5 precedes F6 and F7: they use the server stage.
- F6 precedes F7: the ReadyCheck holds the test button.
- F8 needs only F6's `WalletPreview`.
- F-A, F-B and F-C must be answered (or defaulted) before F5, F7 and F8 respectively.

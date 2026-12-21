# v1.1 gaps: Vouchers (VC)

*2026-12-07. P/ is `reference/CDP Prototype v1.1/`; ours is `apps/cdp/` (`js/` = `resources/js/`). F5 to F8 (campaigns-v1.1.md log) already built Ready and Scheduled, the Ready tab, header links, the Campaigns tab, Wallet Preview, Ready Check, the header action by distribution, two-column Terms, Send to Test Members before launch, the builder's Summary rail and Estimated Cost. Only what is still missing is listed below. The v1.0 → v1.1 diffs were read for voucher.html, voucher-builder.html, voucher-data.js, voucher-model.js, voucher-terms.html, voucher-performance.html, vouchers.html, voucher-trends.js, voucher-roi.html, voucher-draft.html and both add-codes pages.*

## Voucher Performance (`voucher-performance.html` → `js/pages/Vouchers/Performance.vue`, /vouchers/performance)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| VC-1 | The four KPI cards still show basis lines ("0.0% use rate, 244 issued", "% of voucher order sales", "per voucher order", "net sales on voucher orders"). v1.1 removes every basis line ("Ivy, 28 Nov; C82, rule 51"). | voucher-performance.html:61 (`kpiCard` gets no `basis`) | Performance.vue:73-100 (`sub`) | UI only | S |
| VC-2 | When the period before has no figure, a card still reads "vs prev N days". v1.1 shows neither the pill nor the comparison line ("no change against nothing", as on Campaign Performance). | voucher-performance.html:56-58, 61-62 | Performance.vue:104 (`against` is set whenever `before` is not null) | UI only | S |
| VC-3 | Voucher ROI includes the sales of Vouchers that cost no discount (a bonus-points Voucher). v1.1 counts only the order sales of Vouchers that cost a discount (`salesD`). This affects the ROI card, the scatter's "All vouchers: RM x Voucher ROI" line, and the Voucher ROI page. | voucher-performance.html:37-38; voucher-model.js:75-78; voucher-roi.html:18-19 | `app/Customer/Vouchers/VoucherPerformance.php:264-270` (`totals`: all sales) | existing data (filter the uses to Vouchers with a discount) | S |
| VC-4 | In New and Won Back Members, the ranking's third column reads "Share of Users" (count ÷ users). v1.1 changed it to **Share of Uses** (count ÷ the Voucher's uses), since the groups count uses. | voucher-performance.html:146-148 | Performance.vue:210, 342 | UI only (`row.used` is on the row) | S |

## Voucher Performance's figure pages (`vouchers-used` / `discount-given` / `voucher-order-sales` / `voucher-roi` .html → `js/pages/Vouchers/Measure.vue`, /vouchers/performance/<same>)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| VC-5 | Vouchers Used: Compare with offers only Vouchers Issued. v1.1 adds **Use Rate**. | voucher-trends.js:27 | Measure.vue:83-90 | existing data (a per-point use-rate series from the issued rows, which `overviewSeries` lacks) | S |
| VC-6 | Discount Given has no Compare with. v1.1 adds **Voucher Order Sales** and **Vouchers Used**. | voucher-trends.js:28 | Measure.vue:91 (`compares: []`) | UI only (both series are sent) | S |
| VC-7 | Voucher Order Sales: Compare with offers only Discount Given. v1.1 adds **Vouchers Used**. | voucher-trends.js:29 | Measure.vue:92-99 | UI only | S |
| VC-8 | Voucher ROI has no Compare with. v1.1 adds **Discount Given** and **Use Rate**. Its ROI also takes VC-3's rule. | voucher-roi.html:33-35 | Measure.vue:100-107 (`compares: []`) | existing data (the use-rate series of VC-5) | S |

## Vouchers Issued (`vouchers-issued.html` → no app page)

Not counted as a gap: **HITL 54 decided "Vouchers Issued has no page"**, and v1.1 still keeps its card out of Voucher Performance's row. Its only entry is the card registry ("Customise, My Dashboard", voucher-performance.html:65-67), which the CDP does not have. For the record, the page holds:
- the Vouchers Issued trend against the period before;
- Compare with Vouchers Used, and Compare vouchers;
- a breakdown with Vouchers and Distribution Methods tabs (Vouchers Issued, Share, Change; six rows, then Show All).

It is `vtrend('issued')` in voucher-trends.js:6, 25. Building it means existing data (`VoucherPerformance` already has issued per point) plus a fifth `MEASURES` key. Reopen it only if a Customise or My Dashboard view arrives.

## All Vouchers (`vouchers.html` → `js/pages/Vouchers/Index.vue`, /vouchers)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| VC-9 | The list opens sorted by **Status** in v1.1's stage order (Running, Scheduled, Paused, Ready, Draft, Ended). v1.1 changed this from Used. Ours opens on Valid From, newest first. | vouchers.html:36 (`sort:{k:'status', dir:1}`) | Index.vue:122 | UI only | S |
| VC-10 | v1.1 draws the Type cell as a tag chip. Ours shows plain text. | voucher-model.js:147 (`tagChip(x.type)`) | Index.vue:57-66 (no `#cell-type` slot) | UI only | S |

## Voucher (`voucher.html` → `js/pages/Vouchers/Show.vue`, /vouchers/{id})

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| VC-11 | Paused Voucher: v1.1 adds a banner card on Performance (pause icon, "**Issuing paused.** No new copies are being issued; members who already hold this voucher can still redeem it until expiry.") with a **Resume** button. Ours has a plain one-line note above the tabs, shown on every tab, with no Resume. | voucher.html:207-209, 217 | Show.vue:488 | UI only | S |
| VC-12 | Profile for a Voucher a Reward gives (v1.1's "Claim with points") lacks three rows: **Redeemed In** (a link to Points-to-voucher with "N points"), **Redemptions** and **Points Spent**. Ours shows the same five rows for every Voucher. | voucher.html:193 | Show.vue:597-620; `VoucherProfile` in `js/types/cdp.ts:725` | existing data (the Reward and its price; Points Spent from the ledger, as `RewardsController::withCounts` at :127) | M |
| VC-13 | In the Terms tab, Distribution rows are plain names. v1.1 links each Campaign or Automation to its page, and links the points row to Points-to-voucher with "Points-to-voucher, N points". | voucher.html:231-232 | Show.vue:648-662; `VouchersController::distribution()` :291-307 (source and name only) | existing data (carrier ids; the Reward's id and price) | S |
| VC-14 | A Draft that was never issued cannot be deleted. v1.1's draft page has **Delete Draft** (confirm "Delete This Draft? This cannot be undone.") and **Continue Editing** in its header. Ours offers Activate, plus Edit, Duplicate and End Voucher under More. All Campaigns' drafts already have Delete Draft (K6c-1). | voucher-draft.html:29-37, 52 | Show.vue:418-445 | new data (a delete route for a never-issued draft, with a Change Log row) | M |
| VC-15 | **Promo codes**, which nothing records. A promo-code Voucher in v1.1 has: <br>• a **Codes** tab with a Code Batches table (Batch with an example code, Kind of Code, Codes, Used, New Members); <br>• **Add Codes** as the header's main action and as the Ready Check action ("No code batch active yet"); <br>• **Add Voucher Codes** (`add-voucher-codes.html`): Where It Will Be Shared (Instagram, Facebook, TikTok, Influencer, Posters, Other), How Many Codes (1 to 100,000), Prefix (Optional), then Create Codes, which returns to Codes with a toast; <br>• a Promo code row in Distribution, and the builder's Promo Code distribution (Shared Code or Unique Codes, Who Can Collect the Code, How Promo Codes Work). <br>Not decided anywhere (see Reopened). | voucher.html:26, 35, 233, 242-245, 254, 260-261, 266; add-voucher-codes.html:10-38; voucher-builder.html:350-369 | none | new data (code batches, codes, redemption in the app's API) | L |

Covered elsewhere: `voucher-test.html` only redirects to `voucher.html?test=1`, and Show.vue:160-169 opens Send to Test Members from the same `?test=1`. Under HITL 104, `voucher-draft.html`'s unfinished draft (Set So Far, "N required fields left", Draft Summary) has no equivalent: our builder saves only complete drafts. Only VC-14 remains from it.

## Edit Terms, issued Voucher (`voucher-terms.html` → `js/pages/Vouchers/Edit.vue`, /vouchers/{id}/edit)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| VC-16 | The save bar does not name its record. v1.1 ("Wave 2, 28 Nov", as Back Office's `BK.edit`) puts the Voucher's tile, its name and its stage chip on the bar's left, with "N already issued", then Cancel and Apply Changes. The form card is titled with the Voucher's name. Ours shows "Edit Terms" in the top bar and an untitled card whose footer holds the save state and buttons. | voucher-terms.html:61-70, 92 | Edit.vue:507-514 (locked note), card footer | UI only | S |

## Voucher builder (`voucher-builder.html` → `js/pages/Vouchers/Edit.vue`, /vouchers/create)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| VC-17 | The step's title still carries its number ("1. What kind of offer is it?") and the first and last steps keep a caption. v1.1 drops both, since the stepper and the footer already number the step ("27 Nov"). | voucher-builder.html:521-522 | Edit.vue:294-299, 526-527 | UI only | S |
| VC-18 | When nothing is missing, Review has no confirmation. v1.1 adds a check line above the rows: "**Ready to create.** Everything required is set." | voucher-builder.html:322 | Edit.vue:760-775 | UI only | S |
| VC-19 | **Six steps, as v1.1** (the user's review, 2026-12-07). v1.1 has Offer, Eligibility, Schedule, Limits, Distribution, Review ("Step 4 of 6"). Ours has the four of hi-fi v1.0 (Offer, Schedule, Limits, Review; "Step 3 of 4"), with Eligibility's days, times, order types and outlets under Schedule (archive/hitl-closed.md:263). Under the user's rule ("follow prototype unless mentioned specific") v1.1's six apply. Its step questions are Title Case: "What Kind of Offer Is It?", "Who Can Use It, and Where?", "When Can It Be Used?", "How Much of It Can Be Used?", "How Do Members Get It?", "Review and Create". | voucher-builder.html:26, 244 | Edit.vue:298 | UI only (moves fields between steps) | M |
| VC-20 | **Limits as v1.1** (the user's review, 2026-12-07). v1.1's "How Much of It Can Be Used?" has two sections. **Uses** holds Uses per Member (1, 2, 5, Unlimited, Custom) and **Period** (in total, per day, per week, per month). **Caps and Stacking** holds Total Cap, Daily Cap per Outlet and Stackable. Each label is explained by a dotted-underline tip, not a paragraph, and the one warning reads "Unlimited uses with no total cap puts no limit on the cost." Ours: section titles Uses and Caps with helper paragraphs, no Period, "Most copies in total" and "Most copies per Member" (Optional), its own warning text, a longer Stackable line. HITL 31 deferred per-period uses, the daily cap and stacking (group D), the one specific mention: follow v1.1 for whatever is built, and give each difference kept (Period while unbuilt; the copy caps if they stay) a row in `../deviations.md` citing HITL 31. | voucher-builder.html:289-294 | Edit.vue:713-736 | UI; Period and per-period uses need the POS (HITL 31) | M |

## Add Codes (`add-codes.html` → no app page)

This page belongs to Campaigns, not Vouchers. `campaign.html`'s Codes tab links to it, for a self-promoted Campaign. It is the same form as Add Voucher Codes:
- Promoted On (Instagram, TikTok, Influencers, Facebook, Posters, Flyers);
- How Many Codes;
- Prefix;
- Create Codes, which goes back to the Campaign's Code Batches.

It stands or falls with VC-15. No HITL decides it. The follow-on inventory (`followon-inventory.md:240-241`) only says "Promo codes not built".

---

## Reopened

- **HITL 53, Repeat Orders counts uses** (the user, 2026-11-25: "because it is Voucher used", applied to each Voucher's page too). v1.1 now counts **users** on the Voucher's page: "Its users who ordered again with no voucher", in the Users column (voucher.html:170-173, from `F.used` in v1.0 to `F.users`). Voucher Performance still weights by uses. Ours counts uses on both (Show.vue:554-556).
- **HITL 53, "the KPI card's basis line sits under the figure"**. v1.1 removes the basis lines altogether (VC-1).
- **K5's call, "New Voucher opens in a new tab, and the new record is in the list on return"** (campaigns-v1.1.md:104; `components/campaigns/builder/OfferStep.vue:12-13`). In v1.1, the builder opened from a Campaign hands the new Voucher back to the Campaign's tab, which picks it. The builder's own tab says "Voucher X Created" with View Voucher (voucher-builder.html:602-603; deck p.08 and open question 13). Under HITL 104 a new Voucher is a Draft, so picking it also needs it activated, or the Campaign to accept a Draft. This is shared with the Campaigns area.
- **Promo codes (VC-15 and Add Codes)**. HITL 26's context says "there are no promo codes or catalogue", but its answer settles only Distribution ("Given Through as built"). The deck's open question 16 ("a self-promote campaign lists only voucher code vouchers") assumes codes exist. A HITL is needed: build promo codes, or confirm they are out.

## Shared pieces

- **No change against nothing** (VC-2): `js/components/page/KpiCard.vue:58-63` and `js/components/measure/MeasureTrendCard.vue` (`MeasureHead` with `against`). The voucher figure pages show the same "vs prev N days" with no previous figure. v1.1 applies the rule on Campaign Performance too (`cards-campaigns.js can`).
- **Voucher ROI on discounted Vouchers only** (VC-3): one change in `VoucherPerformance::totals` reaches the card, the ValueMap ratio line (Performance.vue:305-306) and the ROI measure page.
- **A per-point Use Rate series** (VC-5, VC-8): `VoucherPerformance::overviewSeries` (:502-513) adds `useRate` from the issued rows (`sum(used)/sum(issued)`, as `issuedTotals` at :488).
- **An edit page names its record in the save bar** (VC-16): v1.1's Wave 2 rule for every edit page (Back Office `BK.edit`). Provisional.md:203 decided "Save bar: the card's footer". The record's name and chip are new in v1.1, so check the other areas' edit pages.

## Notes

- **Not reported, as decided:**
  - Item and outlet IDs in Terms and the builder (provisional.md:198, `OrderNames::of` returns no names);
  - "Given Through" for Distribution, the always-shown Campaigns tab, Always On's two guards, and no "Add a staff phone" (F5, F6 and F7 log calls);
  - Draft then Activate (HITL 104);
  - All Vouchers' figure columns, period and Valid From (provisional.md:180-183). v1.1's named views (`?view=acquisition|roi|rate`) and its Results and Acquisition and Retention columns (Use Rate, Voucher Order Sales, Voucher ROI, Outstanding, Points Spent, Users, New Members, Won Back, Regulars, Back Within 30 and 60 Days) are still absent under that row;
  - Edit Terms locking Valid Until and Uses per Member once issued (provisional.md:202; HITL 28 note).
- **Title Case labels** (v1.1 rule 91, e.g. "Minimum Spend", "Uses per Member", "Total Cap") run through the builder and Edit Terms. Ours is sentence case, and the Campaign builder is mixed. **Decided by the user's rule** (2026-12-07, "follow prototype unless mentioned specific"): Title Case, as v1.1, across the app; W9 does the Voucher pages, and each area's slice its own.
- **Builder pointers:**
  - Show.vue's `primary`, at :130-144, decides the header and the Ready Check action. Add Codes (VC-15) would add a case there.
  - The Paused banner (VC-11) can reuse `act('resume')`, at :171.
  - `VoucherRows`, `VoucherStages` and `VoucherCarriers` (`App\Campaigns`) give a carrier's id and kind for VC-13's links. `RewardsController::withCounts`, at :127, has Points Spent for VC-12.
  - VC-9's stage order is `STAGE_ORDER`, at Index.vue:34.

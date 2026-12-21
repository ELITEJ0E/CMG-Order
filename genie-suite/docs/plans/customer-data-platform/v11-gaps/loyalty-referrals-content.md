# v1.1 gaps: Loyalty Programme, Referrals, Banners and Pop-ups (LR)

*2026-12-07. P/ is `reference/CDP Prototype v1.1/`; ours is `apps/cdp/` (`js/` = `resources/js/`). v1.1 leaves these files unchanged since v1.0: rewards, rewards-catalogue, referrals, content, banner, referral and the loyalty, referral, rewards and banner models. Groups C (C1 to C6) and D (D1 to D6) of HITL 3 are built, and F4 (campaigns-v1.1.md) built the tier header. This file lists what is still missing.*

## Loyalty Performance (`rewards.html` → `js/pages/Loyalty/Analytics.vue`, /loyalty/analytics)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| LR-1 | None of the five KPI cards (Points Issued, Used, Expired, Outstanding, Estimated Liability) opens its figure page. `KpiCard` already takes `href`. | P/rewards.html:46,51,56,63,68 | js/pages/Loyalty/Analytics.vue:208; js/components/page/KpiCard.vue:29 | UI only (once LR-3 to LR-7 exist) | S |
| LR-2 | The rows of Points In and Out don't open points-issued, used, expired or outstanding. They have no role="link" and no › chevron. | P/rewards.html:79-89 | js/pages/Loyalty/Analytics.vue:235 | UI only | S |

## Loyalty Performance's figure pages (`points-issued` / `points-used` / `points-expired` / `points-outstanding` / `estimated-liability` / `redemption-rate` / `redeeming-members` / `rewards-tiers` / `rewards-cash` .html → none)

HITL 34 (archive/hitl-closed.md) placed these pages "under HITL 3". HITL 3's answer then sorted the next phase into groups A to D, but never placed the Loyalty KPI pages or Points-to-Cash in any group. All four groups are now built, so no decision still excludes these pages (see Reopened).

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| LR-3 | **Points Issued** page. A trend comparing against Points Used, with breakdowns by Order Channel and by Tier. This first page also carries the shared base: a route, a controller action and a measure page on the measure kit. | P/points-issued.html:16-20 | none (routes/web.php:168 has only /loyalty/analytics) | existing data: `cdp_points_daily.points_earned`; tiers as `Loyalty::tierPoints`; Order Channel needs a mart join from `stg_cdp__point_entries.pos_order_id` to the order's channel | M |
| LR-4 | **Points Used** page. A trend comparing against Points Issued and Points Expired. Its Reward Types breakdown (Mobile App only) splits Points to cash from Points to voucher; the voucher row opens Points-to-voucher. The cash row opens the **Cash Uses drawer**: Discount Given, Points Spent, Uses, Conversion, By Order Channel, and Recent Uses (10 Members, with date, channel and points). It also has a Tiers breakdown. | P/points-used.html:17-37 | none | existing data, not in the warehouse: `point_entries.member_voucher_id` separates a Reward from points-to-cash, but dlt does not load it (data-pipeline/cdp/source.py:170-180). Recent Uses names Members (personal data). | L |
| LR-5 | **Points Expired** page. The trend is inverted, Used and Issued are compared on the left scale, and it has a Tiers breakdown. | P/points-expired.html:17-20 | none | existing data: `cdp_points_daily.points_expired` and `cdp_member_points_daily` | S |
| LR-6 | **Points Outstanding** page. A stock trend comparing against Issued and Used, with Tiers taken from the current holders. | P/points-outstanding.html:16-20 | none | existing data: `cdp_points_daily.points_outstanding`; holders by tier as `Loyalty::tiers` | S |
| LR-7 | **Estimated Liability** page. Outstanding points valued in money, inverted, with Tiers by liability. | P/estimated-liability.html:16-18 | none | existing data: `Loyalty::worth` over LR-6's series | S |
| LR-8 | **Redemption Rate** page. Used ÷ issued, with a Tiers breakdown weighted by Points Issued. Only the top-bar search's SUBPAGES links to it. | P/redemption-rate.html:16-19; P/shell.js:3223 | none | existing data: `cdp_points_daily` | S |
| LR-9 | **Redeeming Members** page. Distinct Members who spent points, comparing against Points Used, with Tiers. Only SUBPAGES links to it. | P/redeeming-members.html:17-20; P/shell.js:3222 | none | existing data: `cdp_member_points_daily.points_redeemed > 0` | S |
| LR-10 | **rewards-tiers.html** (Tiers). KPIs (Members in a Tier, Gold and Platinum, On the App) and a table with Qualifies At, Earn Rate, Members and share, activity-recency bands, Avg Points and On the App, plus a How to Read Tiers modal. v1.1 orphans it: only SUBPAGES links to it, and `?tier=` redirects to tier.html. tier.html and Members and Points by Tier supersede it. Recommend not building. | P/rewards-tiers.html:43-48; P/shell.js:3182 | none | existing data: recency by tier and app share from the member marts | M |
| LR-11 | **rewards-cash.html** (Points-to-Cash). KPIs (Value, Points Spent, Uses, Conversion), By Order Channel, and Recent Uses (15 rows). It is orphaned ("Back to Loyalty Programme", SUBPAGES only), and LR-4's Cash Uses drawer supersedes it. Recommend not building. | P/rewards-cash.html:25-31; P/shell.js:3183 | none | as LR-4 | M |

## Loyalty Rules (`loyalty-settings.html` → `js/pages/Loyalty/Settings.vue`, /loyalty)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| LR-12 | Each section heading lacks its scope line. Points Settings: "How members earn and spend points, at every outlet." Tier Settings: "How members reach, keep and lose each tier." Related Reward Pages: "Rewards set on their own pages." (Settings Rules S1 to S5, 28 Nov.) | P/loyalty-settings.html:47,57,64,68 | js/pages/Loyalty/Settings.vue:97,154,180 | UI only | S |
| LR-13 | Edit belongs on each section's heading, as a neutral "Edit" with aria-label "Edit Points Settings" or "Edit Tier Settings". Ours has "Edit Rules" in the card footer. | P/loyalty-settings.html:52,57,64 | js/pages/Loyalty/Settings.vue:148,174 | UI only | S |
| LR-14 | The Refer a Friend row in Related Reward Pages states the actual rewards: "<reward> to the referrer, <reward> to the new member". Ours shows the generic "What the referrer and the new member get". | P/loyalty-settings.html:69 | js/pages/Loyalty/Settings.vue:193-194 | existing data: the referral rules (`Referrals`) and Voucher names | S |
| LR-15 | Related Reward Pages needs two more rows. Birthday Treat ("A voucher in the member's birthday month, by tier") goes to the Birthday Treat Campaign. Complete Your Profile ("<voucher> once, when name, birthday and email are filled in") goes to the Profile Reward. Order the rows Refer a Friend, Birthday Treat, Complete Your Profile, Points to Voucher; ours puts Points to voucher first. | P/loyalty-settings.html:68-72 | js/pages/Loyalty/Settings.vue:179-201 | existing data: the Automation with `AutomationTrigger::Birthday` and the one with `ProfileCompleted`, and its offer (`ProfileOffers`, `OfferKind::Profile`) | M |
| LR-16 | What Members See lacks the referral line ("Refer a friend: you get … when they place their first order; they get …", Mobile App only). It also lacks "We check the mobile number of each new member; accepting an invite is not marketing consent." | P/loyalty-settings.html:214-215 | js/components/loyalty/MembersSee.vue (none) | existing data: the referral rules | S |

## Loyalty Rules edit (`loyalty-settings.html?edit=points|tiers` → `js/pages/Loyalty/Edit.vue`, /loyalty/edit/points, /loyalty/edit/tiers)

No gaps beyond copy (see Notes).

## Edit Tier (`edit-tier.html` → `js/components/loyalty/TierSheet.vue`, from /loyalty/edit/tiers)

No gaps beyond copy (see Notes). F4 built the tile and the "Tier N of M" pill. Product decided in HITL 81 (draft) that the sheet lists every Voucher that can be given now, so the "Only vouchers open to this tier" filter is not a gap.

## Tier (`tier.html` → `js/pages/Loyalty/Tier.vue`, /loyalty/tiers/GOLD)

No gaps. F4 built the header, and HITL 76 keeps Save as Segment and Earn Rate as base × multiplier.

## Points-to-voucher (`rewards-catalogue.html` → `js/pages/Rewards/Index.vue`, /rewards)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| LR-17 | The page has no period picker. Redemptions ("Times members claimed it with points, in the chosen dates"), Used and Points Spent should count within the chosen dates; ours counts over the Reward's lifetime. | P/rewards-catalogue.html:12,28 | js/pages/Rewards/Index.vue:46,81 | existing data: Reward exchanges by date (member vouchers; `point_entries.member_voucher_id`) | M |
| LR-18 | Status should be the second default column, as v1.1's `VM.listCols` has it; F5 already moved it there on All Vouchers. Ours puts it last. | P/rewards-catalogue.html:26 | js/pages/Rewards/Index.vue:106 | UI only | S |

/rewards/create and /rewards/{id} have no v1.1 page of their own; HITL 44 keeps the Rewards model.

## Referral Performance and its five figure pages (`referrals.html`, `<measure>.html` → `js/pages/Referrals/Performance.vue`, `Measure.vue`, /referrals, /referrals/performance/<same>)

No gaps. HITL 90 decides the funnel's drop labels.

## Referral Rules (`referral-rules.html` → `js/pages/Referrals/Rules.vue`, `Edit.vue`, /referrals/rules, /referrals/rules/edit)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| LR-19 | Referral Programme should be a section of its own, shown always. It holds one row, "Members Can Refer Friends", with a switch that acts at once. The toast reads "Referral programme turned on/off", with Undo. When off, the row reads "Members cannot send invites. Saved rules are kept." Ours shows an On/Off chip, inside Who Qualifies when on, and turns the programme on or off only through the form's SwitchCard. | P/referral-rules.html:47-48,61 | js/pages/Referrals/Rules.vue:44-62; js/pages/Referrals/Edit.vue:166 | existing data: referral rules (`Referrals`); a new switch endpoint with undo | M |
| LR-20 | Each section heading lacks its scope line. Referral Programme: "Members invite friends from the Mobile App." Who Qualifies: "Who can refer, and the first order that counts." Rewards: "What each side gets once the first order counts." Limits: "Caps and checks on every referral." | P/referral-rules.html:47,50,52,54 | js/pages/Referrals/Rules.vue:69,96,126 | UI only | S |
| LR-21 | The Referrer and New Member rows should state the reward, or "No Reward". They should have no On/Off chips: only the programme switch carries a state. | P/referral-rules.html:16-17,53 | js/pages/Referrals/Rules.vue:107,119 | UI only | S |
| LR-22 | Each section's heading gets an Edit button that opens a dialog. The dialogs: Edit Who Qualifies (md), where Who Can Refer options gain subs such as "Members at Gold, Platinum", with Minimum First Order and Within Days of Joining. Edit Rewards (md), a segmented Voucher / <points unit> / No Reward choice per side. Edit Limits (sm), the yearly cap and check chips. Each saves in place, with the toast "Referral rules saved; they apply to invites sent from now" and Undo. This retires the one-page form, and an old link to it lands on the view. | P/referral-rules.html:14-18,50-54,71,88,99,126-127 | js/pages/Referrals/Rules.vue:61-62,142-143; js/pages/Referrals/Edit.vue; routes/web.php:147-148 | existing data: `ReferralRulesController::update` (:56) split into per-section saves with undo; /referrals/rules/edit redirects to /referrals/rules | L |

## All Referrals (`all-referrals.html` → `js/pages/Referrals/Index.vue`, /referrals/all)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| LR-23 | The page has no period picker. v1.1 filters the rows by the chosen dates, where ours offers a Joined dates filter in the column. | P/all-referrals.html:11,38 | js/pages/Referrals/Index.vue:53 | UI only (`ReferralListQuery` already takes from/to, :79-83) | S |
| LR-24 | The default sort should be First Order Value, descending, with every column sortable. Ours sorts only by Joined. | P/all-referrals.html:37,44 | js/pages/Referrals/Index.vue:65,149; app/Customer/Referrals/ReferralListQuery.php:100 | existing data: server-side sort on each column in `ReferralListQuery` | M |

## Referral (`referral.html` → none)

Not a page. It is a redirect stub (17 Nov): `?r=` lands on `member.html?id=<referrer>&tab=referrals&friend=<i>`. Ours already opens the referrer's Referrals tab with the friend marked (D5, HITL 90).

## Banners and Pop-ups (`content.html` → `js/pages/Content/Index.vue`, /content)

No gaps.

## Banner editor (`banner-editor.html` → `js/pages/Content/Edit.vue`, /content/create?type=banner, /content/{id}/edit)

No gaps beyond copy (see Notes).

## Banner (`banner.html` → none)

Not a page. It is a redirect stub to banner-editor.html (with `?id`) or to content.html. There has been no banner record page since the 13 Nov rework (D6, HITL 91).

## Reopened

- **Loyalty KPI figure pages (LR-1, LR-3 to LR-11).** HITL 34 (archive/hitl-closed.md) parked them "under HITL 3", but HITL 3's groups A to D never included them, or Points-to-Cash, and all four groups are built. They now need either a build or an explicit deferral. Suggested scope: build LR-3 to LR-9, and drop rewards-tiers and rewards-cash, which v1.1 orphans and supersedes.
- **Related Reward Pages (LR-15).** provisional.md (Loyalty Rules) left "Birthday treat, Complete your profile" out as "Campaigns pending". Automations with the Birthday and ProfileCompleted triggers and the profile offer now exist, so the rows have somewhere to point.
- **Referral Rules editing (LR-19, LR-22).** followon-inventory.md:257 marked "`referral-rules.html:17,126` retires the one-page form for per-section dialogs" as out of scope for the follow-on. That was a scoping call, not a user decision, and v1.1's Settings Rules (S1 to S5, S7, S11, S14) now apply it to every settings page.

## Shared pieces

- **Settings view section** (LR-12, LR-13, LR-19 to LR-22). Prototype: `BK.vsec`, `BK.row`, `BK.go`, `BK.sw` and `BK.dialog` in P/shell.js:5651 onward. Ours: `.vstack` and `.vsec-hd` (resources/css/components.css:9625-9641), already used with a heading Edit and dialogs by js/pages/Messaging/Rules.vue. Loyalty/Settings.vue and Referrals/Rules.vue still use `mac-sec` with `mac-foot`; moving both onto the `.vsec` pieces covers the scope lines and the heading Edit in one go.
- **Measure page** (LR-3 to LR-9). Prototype: `trendPage` in shell.js. Ours: the measure kit (`js/components/measure/MeasureTrendCard.vue`, `MeasureBreakdownCard.vue`, `CompareToggles.vue`), used by js/pages/Referrals/Measure.vue and Vouchers' Measure.vue. The Loyalty pages can follow the pattern `ReferralPerformanceController::show` uses, with `{measure}` constrained to a list of slugs.
- **Toast with Undo** (LR-19, LR-22). `js/layouts/CdpLayout.vue:192-196` shows `flash.undo` as an Undo action that posts back.

## Notes

- **Loyalty data.** `app/Analytics/Loyalty.php` has `points()` (:43), `tierPoints()` (:77), `figures()` (:118), `worth()` (:182), `tiers()` (:197) and `tierMembers()` (:234). `cdp_points_daily` holds earned, spent, expired, adjusted and outstanding points per tenant per day; `cdp_member_points_daily` holds the same per Member. For LR-4 and LR-17, add `member_voucher_id` to `point_entries` in data-pipeline/cdp/source.py:170-180, `stg_cdp__point_entries` and the points marts. For LR-3's Order Channel, join on `pos_order_id`.
- **The five KPI routes.** Add them in the auth group beside routes/web.php:168, and keep the Loyalty-off empty state that provisional.md decides.
- **Settings Rules copy (not counted as gaps).** Title Case labels throughout. Loyalty edit: "Tier Ladder" (ours "Tiers Ladder", Edit.vue:468), "Earn Points on Spend" (ours "Members earn points when they spend", :350), "Most of an Order Points Can Pay" (:417), "Claim Vouchers with Points", "Each voucher sets its own points price." (P/loyalty-settings.html:105-122). TierSheet: "Tier Name", "Monthly Voucher, Sent on the 1st", "Move Up" and "Move Down at Next Review" (P/edit-tier.html:43,49,61; ours TierSheet.vue:241,302,330,333). Banner editor: v1.1 drops the section captions, which ours keeps at Content/Edit.vue:270,287,301,395,429. It also changes "What Are You Adding?", "Where It Shows", the banner chip to "Mobile App" with sub "Homepage", the message hint to "Up to 60 characters.", the image hint to "PNG or JPG up to 5 MB, best at N px" and the switch to "Show When Saved" (P/banner-editor.html:45,69-87). Sweep these with the vouchers' Title Case pass (vouchers.md Notes).
- **Outlet names.** On Successful Referrals, the outlet breakdown shows codes such as HH-BANGSAR because `outletNames` (ReferralPerformanceController:75) falls back to the code when the tenant has no outlet names. This is dev data, not a gap.
- **Referral Rules permissions.** The per-section dialogs keep the `can:loyalty.configure` gate that /referrals/rules/edit and PUT /referrals/rules have today (routes/web.php:147-148).

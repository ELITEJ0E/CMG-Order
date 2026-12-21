# W11 Loyalty Rules, Points-to-voucher, Referrals, Banners: worker notes

Slice map: `slice-W11.md`. Rows LR-2, LR-12 to LR-24, and the Settings Rules copy (loyalty-referrals-content.md Notes:
Loyalty edit, TierSheet, Banner editor Title Case). Re-read this and the slice map after a compaction. JS pages dir is
`resources/js/pages` (lowercase).

## Plan

1. Referral Rules backend: `PUT /referrals/rules/programme` (switch, `enabled` only, no toast; the page's `switchToast`
   Undo sets it back), `PUT /referrals/rules/{section}` (who | rewards | limits; toast "Referral rules saved; ..." with
   Undo `POST /referrals/rules/undo/{entry}`), undo restores the Change Log entry's before values if the rules still hold
   its after values (else flash error). `/referrals/rules/edit` redirects to `/referrals/rules`. Edit.vue retired.
2. Referral Rules view: ViewSection x4, SettingSwitch, dialogs (who md 560, rewards md, limits sm 440).
3. Loyalty Rules view: ViewSection, heading Edit links, GoRows (Refer a Friend, Birthday Treat, Complete Your Profile,
   Points to Voucher), MembersSee referral lines.
4. LR-2 Analytics flow rows link to the figure pages.
5. LR-17/18 Rewards period + Status second. LR-23/24 All Referrals period + sorts.
6. Copy sweep (Loyalty Edit, TierSheet, Banner editor).
7. Tests: ReferralRulesTest rewrite, Rewards/AllReferrals Pest, UI journeys + pages.ts.

## Decisions

- Referral save toast: "they apply to friends who join from now" (rules snapshot at join), not v1.1's "invites sent".
- Undo of a section save: `POST /referrals/rules/undo/{entry}` restores the Change Log entry's before values, only
  while the rules still hold its after values and for the same user; else flash error. Switch undo is client-side.
- No "at least one reward" check (v1.1 allows No Reward both sides). Read-only staff see a disabled switch.
- Fraud hint keeps ours ("A voided first order, or one refunded below the minimum, takes both rewards back").
- Loyalty Rules keeps Loyalty Programme row, Change Waiting to Start and History (not in v1.1). "In the Mobile App"
  under Claim Vouchers dropped.
- Related rows (`relatedRewardRows` in loyalty.ts): say what is saved (rewards, Automation's Voucher, "Off", "Not set
  up yet"); Birthday/Profile open the Automation on their trigger (`App\Automations\RewardAutomations`, arch-ruled),
  `to` = its name, or New Automation / All Automations. Points to Voucher `to` = "Points-to-voucher". Profile desc
  names our completeness fields (name, birthday, email and gender).
- What Members See referral lines only while referral programme on; checks worded from saved checks.

## Progress

- Done: steps 1-3 (backend + Rules.vue + Loyalty Settings.vue + arch rules).
- Done: LR-2 (Analytics flow rows: name Link, chevron col `.flow-tbl-go`, row click `router.visit`; adjusted no link).
- Done: LR-17/18 (`RewardsController::index` period via `OrderLedger::period`, `withCounts($query, ?Period)`: exchanged
  = copies issued in KL days, used = of those, spent = Redeem entries recorded in them; null period = lifetime; edit
  page lifetime). Status second. Tips: Redemptions v1.1's; Used/Points Spent "in the chosen dates".
- Done: LR-23/24 (`ReferralListQuery::from($query, ?Period)`, `SORTS`, default firstOrderAmount desc nulls last,
  `sort`/`dir` params; Joined dates filter dropped; PeriodPicker without compare).
- Done: copy sweep (Loyalty/Edit.vue, TierSheet.vue, Content/Edit.vue incl. v1.1 platform cards `chgrid--two`).
- Done: Pest (ReferralRulesTest rewritten, ReferralsTest All Referrals, RewardsTest period, Loyalty StaffTest related),
  UI (referrals journey dialog + Undo, loyalty journeys related + flows, pages.ts, columns tip).
- Deviations added (call, W11). Unused `.mac-sec`/`.mac-foot` CSS removed.


# W6 notes: Members' reach and data

Read this and `slice-W6.md` after a compaction, before code. Worktree `/Users/bx.chiew/dev/work/genie-suite-cdp-v11`.

## Where things are (found)

- All Members: `app/Customer/Members/{MemberList,MemberListQuery,MemberColumn}.php`, `Http/MembersController::index`, `Http/MemberListExport.php`; page `resources/js/Pages/Members/Index.vue`.
- Reachable today = live Member with granted consent on `MemberList::reachableChannels($push)` (SMS and WhatsApp, + push with the Mobile App; WhatsApp added in the W6 follow-up). Tab count `MemberList::tabs`.
- Consent history: `member_consents` (append only, `recorded_at`), `member_current_consents` (latest per channel). Warehouse loads it as `raw_cdp.member_consents` → `stg_cdp__member_consents`. Anonymise writes withdrawals (ConsentSource::Deletion), so consent history alone tells reach.
- DND: `DoNotDirectMarket::standing` = no channel granted and the latest row a staff request with `request_via`.
- Measure page template: `MemberMeasures` / `LifecycleController::measure` / `Pages/Lifecycle/Measure.vue` (Total Members). Stock figure: read on the period's last day vs the day before the period.
- Per-channel Campaign figures: `App\Campaigns\CampaignPerformance::overview()['channels']` (CampaignChannelRow: messaged, sent, ordered, rate, optOuts, messaging…).
- OTP: `App\Customer\Otp\OtpChallenges::issue/verify`, `OtpPurpose`, Test Phones (`OTP_TEST_PHONES`, UI server `+60100000009=246810`). Add Member: `AddMember`, `AddMemberController`, `AddMemberDialog.vue`.
- Member page More menu: `Pages/Members/Show.vue` ~line 335 (Replace Mobile Number linked to `/edit#phone`). Preferences facts ~line 252.
- Payments: `pos_order_payments` (customer DB), no order_version; ApplyPosEvent::keepPayments deletes and inserts. Not in the warehouse before W6.
- UI data: `tests/ui/database.php` builds marts by hand from `_cdp__models.yml` (WarehouseMarts::CONTRACT).

## Decisions

- **MB-25 data: a dbt mart** `cdp_reachable_daily` (tenant, business_date, booleans `sms`, `whatsapp`, `push` naming the combination, at least one true, members), from consent history, which the warehouse holds with dates. Changes counted as entries and exits per Member (as `cdp_lifecycle_daily`), from the Tenant's first order to the as-of date. No nightly job needed.
- **MB-5/13 Preferred Payment**: `pos_order_payments` gains `order_version` (customer migration, backfilled from the order), loaded by dlt like `pos_order_lines`, `stg_cdp__pos_order_payments` keeps the current version's, `main_payment` in `cdp_member_profile`: per Visit the method that paid most of it (ties: first position), then the Member's most frequent over 364 days (`cdp_top_by_visits`).
- Drawer and page controller in `App\Analytics\Http\ReachController` (reads Campaigns' channel figures and the warehouse), with live counts through a new Customer seam `App\Customer\Members\MemberReach` (added to the arch test's list).

## Calls (what staff see)

**MB-2, the drawer**
- Broadcast channels are SMS, WhatsApp and Push Notification (coordinator's follow-up, replacing the first build's SMS and push only): the CDP records WhatsApp consent, WhatsApp is a Broadcast channel (CONTEXT.md), and v1.1 draws it (`members.html` `REACH.combos`). The channel label is the app's "Push Notification" (terms), not the prototype's "App push".
- The reach rule is the Campaign builder's (`ReachEstimate`, `SegmentFacts::reaches`) for SMS and WhatsApp: consent. Whether a number is on WhatsApp is known only as a message goes out, so WhatsApp counts by consent; the Reachable tab's tip says so. Push counts by consent too, as the Reachable tab and the consent filter always have; `ReachEstimate` also asks for an active push device, which the warehouse cannot replay day by day (`stg_cdp__push_devices` has no history), so the drawer, the page and the tab keep to consent (flagged to the coordinator).
- Without the Mobile App, push is no broadcast channel: SMS with push is SMS, push alone (or push with email) counts under "Consent to other channels only".
- Who you can reach: each combination of the three with Members on it (up to seven), largest first, labelled "SMS + WhatsApp + Push Notification", "WhatsApp only"; and a Reachable total; percentages are of the reachable. Colours are fixed per combination, the design system's series in v1.1's order of its combinations (SMS + WhatsApp, all three, SMS + push, SMS only), then the rest; not v1.1's hex colours.
- Who you can't reach: No marketing consent, Do Not Direct Market, and a third row "Consent to other channels only" (email only; with push alone, without the Mobile App) when it is above 0; percentages are of live Members. The three add up to live Members less the reachable.
- "No marketing consent" filters the list to Members with no consent and not DND; Do Not Direct Market is a new consent filter value and chip (`dnd`). The consent filter already had `whatsapp`. "Show Reachable Members" opens the Reachable tab, whose filter is now `sms,whatsapp,push` (`sms,whatsapp` without the Mobile App). Drawer total = tab count = that filter's count.
- How each broadcast channel performs: Campaigns' Messaging Channels figures (`CampaignPerformance`) over the default 91-day period ending at the as-of date, rows SMS, WhatsApp, Push Notification. Ordered After = ordered (Response Rate); Opt-Outs = opt-outs (% of messaged); push costs read "Free". Before the first data build the table shows reach only, with "Campaign figures show after the first data build."
- The table keeps the design system's one-line cells and 180px name column, so at 660px it scrolls sideways, as the prototype's does.

**MB-25, Reachable Members page**
- The figure is reachable Members on the period's last day, against the day before the period. Compare with: Total Members (the lifecycle daily sum), on the left scale. Not added to Members Messaged (HITL 102).
- Breakdown: one tab, Broadcast Channels: SMS, WhatsApp, and Push Notification with the Mobile App; Reachable Members per channel (a Member on several counts in each), Share of Reachable = channel / reachable, so the shares can add up to more than 100%.
- The mart keeps every combination's count (`sms`, `whatsapp`, `push` columns), so the page reads the reachable with or without push from the same rows.
- The link from the drawer ("Reachable members over time") leads here; the page's back goes to All Members.

**MB-5 / Reopened, All Members columns**
- Preferred Day Part and Preferred Payment: warehouse figures (`cdp_member_profile`), no filter or sort, blank before the first build. Addresses: count of saved addresses, filter and sort.
- Preferred Payment rule: for each Visit the method that paid the most of it (first position on a tie), then the Member's most frequent over 364 days.
- Referrals (on by default) counts rewarded referrals. Referred By shows the referrer's mobile, or the Member ID of an anonymised referrer; a pending referral still shows its referrer. It filters by number or Member ID (text containing letters), and does not sort. Both columns show only with the Mobile App.
- The consent column puts Do Not Direct Market before No consent.

**MB-13** Preferred Payment shows on the Member page after Preferred Order Type.

**MB-20, Replace Mobile Number**
- A dialog from the Member page's More menu (and Edit Details' link, `#replace-phone`). Step 1: the new number, Send OTP; refused before the send if it is the Member's own number, not a Malaysian mobile, or belongs to another Member. Step 2: "Confirm the New Number", the 6-digit code, Resend, "Confirm and Replace".
- The OTP goes through the existing SMS OTP path (`OtpChallenges`, new purpose `replace_phone`), bound to the Member and the number; a Test Phone sends nothing. The number changes only on a confirmed code; taken numbers are checked again on confirm.
- Edit Details no longer edits the mobile: it shows it read-only with a link to Replace Mobile Number. Needs the permission Edit Details needs (`can.edit`); viewing still needs `members.view_personal`.
- The audit is an Edited entry with phone from/to; `phone_verified_at` is set to the confirm time.

**UI harness seed**: push consent (source App) for every 4th Member plus 6 SMS-less Members over the last 60 days, and 3 DND Members. The seeders already give most Members WhatsApp consent, so with the push seed all seven combinations show (checked: 112 SMS + WhatsApp, 37 all three, 24 SMS only, 10 WhatsApp only, 6 WhatsApp + push, 3 SMS + push, 2 push only); no WhatsApp seed was needed.

## After the verifier (coordinator, 2026-12-07)

PASS with minor findings. Fixed: the export wrote Preferred Payment as "Ewallet" and "Duitnow" (now `PaymentMethod::label()`, the UI's words; the test uses DuitNow); a dbt unit test `cdp_order_payments_are_the_current_order_versions`. The calls that differ visibly from v1.1 are rows in `deviations.md`. Follow-up: a table's own scroller (`.data-tbl-wrap`) is not keyboard-reachable (axe `scrollable-region-focusable`), here and on RankTable, DistTable and PointsTab.

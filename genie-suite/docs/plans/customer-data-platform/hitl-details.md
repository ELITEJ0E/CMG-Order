# CDP hi-fi: HITL details

*Everything behind the decisions in [`hitl.md`](./hitl.md): each item's context, the defaults the build took with their reasons, and its status. The build's own calls (Product, Design, Dev) are recorded here only; they are not questions. Answered and closed items are in [`archive/hitl-closed.md`](./archive/hitl-closed.md). A new item takes the next number after the highest in this file and the archive. Progress is in [`handoff-hifi-v1.md`](./handoff-hifi-v1.md).*

## 3. Prototype pages with no backend

The prototype draws pages the CDP has no data or feature for: Home (+ Setup guide, Calendar), Import Members, Member Contribution, Ordering Habits, the Member Trends KPI detail pages, Voucher Performance (+ its KPI pages), Tiers, Points-to-Cash, Referrals, Banners and Pop-ups, Products, Change Log, WhatsApp templates, and six more Voucher kinds.

- **Default:** not built, and not in the sidebar. Each is a product decision before it is a build.
- **Question:** which are in this rebuild, and in what order?
- **Decided by the build (triage, 2026-11-23, Product):** one of the user's calls: rank the next-phase scope (this item, with the others folded in under Triage). Nothing here is built, and nothing blocks the MR.
- **Answer (the user, 2026-11-23):** build the plan first, in this order. **A**, analytics pages on existing data: Voucher Performance (+ its KPI pages), the Member Trends KPI detail pages, Member Contribution, Ordering Habits, Home (+ Setup guide, Calendar), 16 the Outlets filter, 19 Where Members Slip. **B**, staff tools: Import Members, 6 Add Member, 9 Change Tier, Change Log, 29 Send to Test Members. **C**, loyalty settings: the Tiers page, 35, 39, 36, 37, 40's tier rewards. **D**, needs the POS, the app or a partner: 27, 31, 11, 14, Referrals, Banners and Pop-ups, Products, WhatsApp templates. None blocks the MR; each item's sub-questions are asked when its group starts.
- **Group A started (the user, 2026-11-25):** start without waiting for MR !18 (built on `feature/cdp-group-a`, off `feature/cdp`). Home's calls: **Overall ROI** is left out while the Campaign module is paused (Home shows three figure cards, not four); **Coming Up and the Calendar** show public holidays, national and by state; **Jump Back In** keeps each user's opened records on the server, so they follow the user to another device.
- **Group B started (the user, 2026-11-25):** start on `feature/cdp-group-b`, off `feature/cdp-group-a`. Each item's questions were put to the user in chat with a default; the user took every default, to review later, and asked for the reasoning to be recorded. The calls and their reasons are in HITL 60 (Import Members), 61 (Add Member, 6), 62 (Change Tier, 9), 63 (Send to Test Members, 29) and 64 (Change Log). Build order: B1 Import Members (with the change log), B2 Add Member, B3 Change Tier, B4 Send to Test Members, B5 the Change Log's page.

## 4. The Campaign module's pages meanwhile

The Campaign module is pending (the user). Campaigns, Automations, Broadcasts, SMS templates, Messaging settings and Results settings keep their midfi pages inside the new shell, which already takes the hi-fi colours and type.

- **Default:** they stay in the sidebar under Campaigns as today (All Campaigns, Automations, SMS templates).
- **Question:** when the module resumes, does it follow the prototype's Campaigns group (Campaign Performance, All Campaigns, Messaging Rules, WhatsApp Templates)?
- **Decided by the build (triage, 2026-11-23, Product):** parked until the Campaign module resumes; the midfi pages stay meanwhile.
- **Answer (the user, 2026-11-30):** build the Campaign module now, to CDP Prototype v1.1 (28 Nov), so the sidebar follows v1.1's Campaigns group: Campaign Performance, All Campaigns, All Automations, Messaging Setup. Attribution by the prototype's 14-day rule (ADR-045); WhatsApp on a fake gateway; no prepaid credits for now. The build: [`campaigns-v1.1.md`](./campaigns-v1.1.md).

## 11. City, State and Delivery Addresses

The profile's Identity has City, State and Addresses, and the Overview a **Delivery Addresses** card. The CDP keeps no address: Genie POS sends none.

- **Default:** not shown.
- **Question:** where would addresses come from (the app, delivery orders)? In this rebuild?
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope).
- **Answer (the user, 2026-11-23):** next-phase scope, group D of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group D starts.
- **Built 2026-12-12 (voucher builder v1.1, V13a; ADR-041 §1 amended):** the CDP works out Buy 1 Free 1, Buy X Get Y, Free Item, Member Price and Bundle on the app's order lines (each line's `line_id`, `qty`, `unit_price`) and answers what comes off each line (consumer contract v0.28, §6). The items must be in the cart: a line the CDP adds, categories and menu prices wait (§6.2, POS contract §5). The builder's tiles for them are V13b.

## 14. App Users in the Acquisition Funnel

Member Trends' Acquisition Funnel (`lifecycle.html`) ends with **App Users**: the Unique Members who also signed in to the app in the dates. The CDP keeps no record of app sign-ins.

- **Default:** not shown; the Members group is Unique Members alone.
- **Question:** should the CDP record app (and mini program) sign-ins, so the step can be counted?
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope).
- **Answer (the user, 2026-11-23):** next-phase scope, group D of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group D starts.

## 27. Voucher mechanics

`voucher-builder.html` offers **8 voucher mechanics**: Buy 1 Free 1, Buy X Get Y, Percentage, Amount off, Free item, Bonus points, Bundle and Member price. A CDP Voucher is a **Discount voucher** (an amount or a percentage off the bill, or off some menu items) or a **Cash voucher** (pays part of the bill after tax); the POS applies only those (POS v0.9).

- **Default:** the two the CDP has, as option cards in the Voucher type section; Amount off or Percentage is a switch inside Discount.
- **Question:** which of the other six mechanics are wanted, and in what order? Each needs the POS to apply it, so each is a product change, not a screen change.
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope): each mechanic needs the POS to apply it.
- **Answer (the user, 2026-11-23):** next-phase scope, group D of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group D starts.

## 31. Uses per member, daily cap per outlet, stackable

The prototype's limits are **Uses per member** (1, 2, 5, Unlimited or Custom, per total, day, week or month), **Total cap**, **Daily cap per outlet** and **Stackable**. The CDP has **Most copies in total** and **Most copies per Member** (caps on issuing). A copy is used once, and one Voucher applies per order.

- **Default:** the CDP's two caps, under Caps.
- **Question:** are uses per period, a daily cap per outlet, or stacking wanted? Each would be enforced by the POS at redemption, not by the CDP at issue.
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope): each limit is enforced by the POS at redemption.
- **Answer (the user, 2026-11-23):** next-phase scope, group D of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group D starts.

## 35. How tiers are counted

`loyalty-settings.html?edit=tiers` makes the counting a setting: **Period counted** (12 months rolling or the calendar year), **How often tiers are reviewed** (every month, quarter or year), **How members move down** (one tier at a time or straight to the tier they qualify for), and the thresholds in **qualifying points a year** (base points, not the tier's bonus). The CDP's tiers are configurable (each tier's name, threshold and multiplier; up to six tiers; added, renamed and removed on Edit Tier Settings), but the counting is fixed in the tier engine (D2): RM spent over 12 months rolling, after refunds and voids; a Member moves up on the order that crosses a threshold, keeps a tier 12 months from reaching it, and is then reviewed daily and may drop straight to the tier their spend gives.

- **Default:** fixed, shown as a sentence on Loyalty Rules and on Edit Tier Settings ("The same for every Tenant for now"); thresholds in RM spent.
- **Question:** should the period, the review and moving down be per-Tenant settings, and should thresholds be in qualifying points? Each changes `MemberTiers` and `ReviewTiers`, and a change to them needs a rule for Members already on a tier.
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope): it changes `MemberTiers` and `ReviewTiers`, and needs a rule for Members already on a tier.
- **Answer (the user, 2026-11-23):** next-phase scope, group C of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group C starts.
- **Status:** decided by default, built 2026-11-26 (C3, 6702638f, its calls in HITL 78); the user reviews later.

## 36. A name for points

The prototype's Points Settings start with **Name for points** ("point" / "points"), used in every sentence Members see.

- **Default:** not built; the CDP says "points" everywhere.
- **Question:** wanted? It would reach the mini program and the wallet card, not only the CDP.
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope): not built, the CDP says "points"; a name would reach the mini program and the wallet card.
- **Answer (the user, 2026-11-23):** next-phase scope, group C of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group C starts.
- **Status:** decided by default, built 2026-11-26 (C4, 14344f70, its calls in HITL 79); the user reviews later.

## 37. Where Members earn and spend, and how much of an order points can pay

The prototype has **Where members earn** (POS, Kiosk, Mini Program, Mobile App), **Where members spend points as cash** (POS, Mini Program, Mobile App) and **Most of an order it can pay** (50%). The CDP earns on every POS Order a Member is on, and spends points only in the mini program, confirmed with a code, with a **Fewest units at a time** the prototype has not got.

- **Default:** not built; the switch card's text says where points are spent.
- **Question:** which channels should be choosable, and is a cap on the share of an order wanted? Spending at the till would need the POS to take points.
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope): spending at the till needs the POS to take points.
- **Answer (the user, 2026-11-23):** next-phase scope, group C of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group C starts.
- **Status:** decided by default, built 2026-11-26 (C5, 2bdcd53e, its calls in HITL 80); the user reviews later.

## 39. When changes start

The prototype's **When Changes Start** picks a date (the first of next month by default); What Members See shows the rules "as members will see it from the start date". The CDP's changes start when saved: an order earns under the version in force when it was completed.

- **Default:** not built; the section says changes start on saving.
- **Question:** are scheduled changes wanted? They would need a version with a start date, and the pages to show the coming version beside the current one.
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope).
- **Answer (the user, 2026-11-23):** next-phase scope, group C of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group C starts.
- **Status:** decided by default, built 2026-11-26 (C2, b5c4e994, its calls in HITL 77); the user reviews later.

## 40. Tier rewards and perks, and the tier editor

The prototype's tiers each carry **Rewards and Perks** (a voucher on reaching the tier, a birthday voucher, a monthly voucher, a perk shown in the app) and open in a slide-over (**Edit Bronze**: name, qualifying points, earns, rewards, and **Who Would Move**: Members moving up, moving down at their next review, staying). The CDP's tiers have a name, a threshold and a multiplier, edited inline in the ladder.

- **Default:** inline rows, no rewards or perks per tier; the view's rows say "N× earn" with no "Base benefits".
- **Question (product):** are per-tier vouchers and perks wanted? Birthday and monthly vouchers would be Automations, which wait on Campaigns.
- **Question (design):** once a tier has more than three fields, the slide-over (with Who Would Move) as the prototype; until then, are inline rows acceptable?
- **Decided by the build (triage, 2026-11-23, Design, Product):** the tier editor stays inline rows while a tier has a name, a threshold and a multiplier; the slide-over comes with tier rewards. Tier rewards and perks are parked until the Campaign module resumes (birthday and monthly vouchers are Automations).
- **Answer (the user, 2026-11-23):** next-phase scope, group C of A → B → C → D (HITL 3): the tier rewards. Not built; its own sub-questions are asked when group C starts.
- **Status:** decided by default, built 2026-11-26 (C6, 0f40c726, its calls in HITL 81); the user reviews later.

## 60. Import Members (group B, B1)

`import.html`: Import History, and New Import in two steps (Upload, then Check & Import). Two kinds of file: **Customer profiles + consent** (mobile, name, email, birthday, marketing_consent, consent_date, consent_source, legacy_member_id) and **Opening points balances** (mobile, points_balance, points_expiry_date). The prototype's rules: the mobile number is the identity, so a number on file is matched, not duplicated; marketing consent comes only from an explicit consent column, never because a contact was imported; opening balances must match the source system's total; rows that fail are held back and returned in an error file. Every import is logged.

- **Product (default the user took, 2026-11-25, to review): a row whose phone is already a Member's fills only what the Member has empty, and its consent counts only when it is newer than theirs.** Example: Aiman (+60 12 884 1920) is a Member with no email who withdrew consent on 3 Nov 2026; his row has an email and sms_consent Yes dated 12 Oct 2025. He gains the email and stays withdrawn.
  - **Why:** what the CDP holds came from the Member or from staff since, and is newer than an export from the old system; an import that overwrote it would undo a Member's own edit or a withdrawal. Consent is the case that matters: PDPA needs the latest choice to hold, and a withdrawal undone by a file means marketing to someone who said no. Consent rows are only ever added, so the older consent is still kept as history; it just doesn't become the current one.
- **Product (default taken, to review): one opening balance per Member.** A second one for the same Member, in the same file or a later one, is held back as an error row; a correction afterwards is Adjust Points, logged with its reason. Each balance is one points lot, expiring on the file's points_expiry_date, or by the programme's expiry from the import day when the file has none. Before importing, staff type the old system's total, and the import refuses to run when the accepted rows don't add up to it. A balance row for a phone that isn't a Member yet is held back (import the profiles first).
  - **Why:** an opening balance is a migration, done once; letting a second file add to it is how a re-run of the same export doubles every Member's points, and points are a liability the Tenant owes. One lot keeps the Points Ledger's rule (spend the lot expiring first) working with no special case. The typed total makes the prototype's "must match the source system total" checkable: the CDP can't see the old system, so the person running the import vouches for its figure, and a short file (a cut-off export, the wrong sheet) is caught before any points move.
- **Product (default taken, to review): imported Members get no message, no Moment and no profile offer.** They're added silently, with the phone not yet verified (`phone_verified_at` empty), and sign in later with an OTP as anyone does.
  - **Why:** an import is a back-office move between systems; to the Member nothing has happened. A welcome SMS to 180,000 people at once would be marketing they didn't ask for, on consent that may be months old, and a cost. The phone is the old system's word, not proved, so it stays unverified until the Member proves it with a code.
- **Product (default taken, to review): the old system's tier isn't imported.** An imported Member has the tier their CDP orders give (the entry tier until they order), as the prototype's file has no tier column. Staff can set one by hand with Change Tier (HITL 62).
  - **Why:** the CDP's tier is earned from the 12 months of orders it sees (D2), so an imported tier would fall at its first review anyway, the old system's spend not being in the CDP. Importing it would promise a tier the programme then takes away; Change Tier covers the few who must keep one, with a reason on record.
- **Product (the user, 2026-11-25): consent is imported per channel, never from one column.** The profiles file has a column for each channel a file can give, `sms_consent`, `email_consent` and `whatsapp_consent`, in place of the prototype's one `marketing_consent`. Each is Yes or No, kept with the file's consent_date as when it was given, a new consent source, Import, and the file's consent_source as its note. An empty cell records nothing for that channel. At least one of the three must be mapped to import (the prototype required marketing_consent). Push isn't in the file: it's given only in the app, on the phone. An existing Member's consent follows the first point above.
  - **Why:** the CDP keeps consent per channel, and under PDPA a Yes given for one channel isn't a Yes for another: one column read as all three could message people on channels they never agreed to. *(Replaces the default first recorded here, that one Yes in marketing_consent granted SMS, email and WhatsApp: the user asked for the channels to be separated.)*
- **Dev: who may import.** A new permission, `members.import`, given to Admin only.
  - **Why:** an import adds or changes thousands of Members' personal data, consent and points at once, and can't be undone row by row. Support edits one Member at a time; Marketer sees no personal data. A permission of its own lets a Tenant give it to someone later without giving them all Admin has.
- **Dev: the change log starts here.** B1 adds the CDP's change log (the record HITL 64's page reads), and each import writes a row to it: who, which file, rows taken and held.
- **Answer (the user, 2026-11-26, on the review page): Change.** Given on HITL 61's line: "Joins at no outlet - it depends, since import member can have record of which outlet they join from old system." Read here as this item's change, which had no note of its own.
- **Built 2026-11-26 (aac03d02, its calls in HITL 82):** the profiles file takes an optional `join_outlet` column. The prototype's sample has `outlet_code` and skips it. The column is matched to the Tenant's outlets by ID, or by name once the CDP has outlet names (HITL 82). When it matches, the Member's joined-at outlet is that outlet. When the cell is empty, or names an outlet the CDP doesn't know, the Member is imported with no outlet rather than held back, and Import History counts those rows. HITL 65 doesn't change: an imported Member still isn't a join.
- **Status:** decided by default, built 2026-11-26 (B1, 30a1d6b7, its calls in HITL 65 to 69); the user reviewed it 2026-11-26: the join outlet built aac03d02 (HITL 82).
- **Answer (the user, 2026-12-01, in chat):** keep every call in 60 to 83 that prototype v1.1 still bears out. Checked against v1.1 the same day: 63, 73, 74 and 76 changed (their own answers); the rest stand as built.

## 61. Add Member (group B, B2)

All Members ▸ page bar ▸ Add Member, beside Import Members (HITL 6). The prototype's dialog: Mobile, then Name, Email and Birthday (optional), a tick box "The member agreed to receive marketing" (unticked), an SMS OTP the Member reads out to staff, and "Send OTP and Add". A number already on file opens that Member's record instead.

- **Product (default the user took, 2026-11-25, to review): the Member joins at no outlet, with a new join source, Added by staff.** They show under "No outlet" in New Members by outlet (HITL 16) and as Added by staff in the Join Source breakdown.
  - **Why:** staff use the CDP at HQ, not at a till, so there's no outlet to name, and guessing one (the staff user's? the busiest?) would credit an outlet with a Member it never saw. Join source is what Member Trends and the Acquisition Funnel split by; folding staff additions into POS would make the counter's sign-ups look higher than they are, and a source of its own shows a Tenant how much is done by hand.
- **Product (the user, 2026-11-25): one tick box per channel, SMS, Email and WhatsApp, each unticked**, in place of the prototype's one "The member agreed to receive marketing". Each is recorded, granted when ticked and not granted when left unticked, with a new consent source, Added by staff, and the staff user.
  - **Why:** the CDP keeps consent per channel, and a Member's spoken yes may be to SMS but not WhatsApp; one box read as all three could message them on channels they never agreed to (PDPA). Every channel asked gets a row, as at a POS sign-up (ADR-023), so Reachable Members and the Messaging Rules treat both alike. Unlike the POS (ticked by default under a privacy notice) the boxes start unticked, as the prototype's: staff speak for the Member, so consent must be the Member's spoken yes, never a default. A source of its own (not Pos, and not StaffRequest, which is HITL 10a's withdrawal) keeps the record honest about who ticked it. *(Replaces the default first recorded here, one box for all three: the user asked for the channels to be separated.)*
- **Dev: who may add a Member.** `members.edit` with `members.view_personal` (Admin and Support), as editing one.
  - **Why:** adding a Member is the same act on the same data as editing one, and Support is the desk that meets a customer who wants to join.
- **Answer (the user, 2026-11-26, on the review page): Change.** "Joins at no outlet - it depends, since import member can have record of which outlet they join from old system." The import half is HITL 60's answer. Whether Add Member should also offer an outlet is asked in hitl.md (61).
  - **The choice:** an optional Outlet dropdown on Add Member, empty by default; left empty, the Member is under "No outlet" as now. A customer added over the phone, or at a counter whose till is down, did join at an outlet staff can name. The join source stays Added by staff either way.
- **Status:** decided by default, built 2026-11-26 (B2, 59d4950a, its calls in HITL 70 and 71); the user reviewed it 2026-11-26: Add Member's outlet is open (hitl.md 61).
- **Answer (the user, 2026-12-01, in chat):** 2: an optional Outlet field on Add Member; left empty, "No outlet". To build.

## 62. Change Tier (group B, B3)

Member profile ▸ More ▸ Change Tier (HITL 9). The prototype's dialog: Tier, Reason, a warning when moving down ("Moving down takes away the Gold benefits from today."), and "Automatic tier reviews may change it again". Today a tier moves two ways (`MemberTiers`): an order whose 12-month amount reaches a higher tier moves the Member up at once, and the daily review, 12 months after the tier was reached, gives the tier the amount gives then.

- **Product (default the user took, 2026-11-25, to review): a tier set by staff counts as reached today.** Its 12 months start today, and it's recorded as a tier change with a new reason, Staff, the staff user and the reason typed. Orders can still move the Member up; the review 12 months on decides after that. Example: Siti is Gold, reviewed on 1 Mar 2027; staff move her to Platinum on 25 Nov 2026, so she's Platinum until her review on 25 Nov 2027.
  - **Why:** it adds no rule to the programme: the tier behaves as every tier does, so the review, Tier Movement and the Member's app read it with no special case. The alternative, a staff tier held until a chosen date that orders can't change, would be a second kind of tier that the review, the tier editor (group C) and every count must skip, for a rare action.
- **Product (default taken, to review): moving someone down can be undone by their next order, and the dialog says so.** Example: staff move Ali from Gold to Silver, but his 12-month amount, 2,000, is over Gold's 1,500, so his next order takes him back to Gold. The warning reads: "Moving down takes away the Gold benefits from today. Their next order moves them back up if their last 12 months still reach Gold."
  - **Why:** the programme's promise is that spending reaches a tier; a lower tier set by hand that orders couldn't lift would break it silently. Moving down is rare (a mistake fixed, abuse), and in both cases the fair outcome is the one the amount gives. Saying so before staff press the button means nobody is surprised.
- **Product (default taken, to review): built now in group B, not moved to group C.**
  - **Why:** it's a staff action on one Member, like Adjust Points, and works with today's tier rules; nothing in it waits for the tier editor or HITL 35's counting. If group C changes how tiers are counted, Change Tier still only sets the tier and its 12 months.
- **Dev: who may change a tier.** `points.adjust` (Admin and Support), as Adjust Points.
  - **Why:** both are the support desk's goodwill and corrections to one Member's standing, logged with a reason; a new permission would split two acts that go together.
- **Answer (the user, 2026-11-26, on the review page): Change, unsure.** "not sure how to balance member tier moving by staff & moving by reaching point threshold". Asked in hitl.md (62).
  - **How it works as built, with C3's counting (HITL 78):** a tier set by staff counts as reached that day. Qualifying points can lift the Member above it at any time, and its 12 months protect it from dropping until the first review after them.
    - Example: Siti has 900 points a year, which reaches Silver. Staff set her to Gold (1,500) on 25 Nov 2026. She stays Gold until the review on 1 Dec 2027, and reaching 3,000 points would move her up to Platinum at once. At that review, her points decide.
    - Moving down works the same way. Ali has 2,000 points and staff move him from Gold to Silver: his next order lifts him back to Gold, and the dialog says so.
  - **The other ways:**
    - Staff choose how long the tier is protected (3, 6 or 12 months). Points can still lift it.
    - The tier is locked until a date staff choose: points move it neither up nor down. This is a second kind of tier that every review, Tier Movement and Who Would Move must skip.
- **Status:** decided by default, built 2026-11-26 (B3, 2ca9ad98, its calls in HITL 72); the user reviewed it 2026-11-26: how a staff tier and points balance is open (hitl.md 62).
- **Answer (the user, 2026-12-01, in chat):** 1, as built.

## 63. Send to Test Members (group B, B4)

Voucher page ▸ Send to Test Members (HITL 29; `voucher-test.html` redirects to the modal on `voucher.html`). The prototype puts the Voucher in test accounts' wallets so staff can try it at the counter or in the app; Members get nothing, and test uses don't count in results. It draws a list of saved staff phones with tick boxes, "Add a staff phone" and "Save for future tests".

- **Product (default the user took, 2026-11-25, to review): the test Voucher goes to the Tenant's test accounts, not to a separate list of phones.** These are the Members staff mark by phone in Messaging settings, which Campaign Send Test already uses (slice 9c, D16). The dialog ticks each test account and links to Messaging settings to add one.
  - **Why:** a wallet belongs to a Member, so a test Voucher needs a Member to hold it; a bare phone can't redeem anything at the counter. The test accounts are exactly that, already kept per Tenant, and Campaign tests moved from typed phones to them for the same reason. Two lists, one for Campaign tests and one for Voucher tests, would drift apart.
- **Product (default taken, to review): a test copy is marked as a test, and its uses count in no Voucher figure.** Vouchers Issued, Vouchers Used, Discount Given, Voucher Order Sales, Voucher ROI, New and Won Back Members and Repeat Orders all skip it. The order it's used on is a real POS order and counts in sales as any order. The POS needn't change.
  - **Why:** marking the copy, not the Member, keeps the past right: if a test account is later removed, its test uses stay out and its real uses (staff are customers too) stay in. The POS confirms a reservation of one Member's copy (`reservations.member_voucher_id`), so the CDP already knows which copy a use was, and the warehouse can skip test copies with nothing new from the POS. The order is real money through the till, so taking it out of sales would make the CDP's sales disagree with the POS.
- **Dev: who may send a test.** `vouchers_rewards.manage` (Admin and Marketer), with the Mobile App, as the Voucher itself.
- **Answer (the user, 2026-11-26, on the review page): Keep.**
- **Status:** decided by default, built 2026-11-26 (B4, 68767e9f, its calls in HITL 73); kept by the user 2026-11-26.
- **Answer (the user, 2026-12-01, in chat):** superseded by K2e-1 (`campaigns-v1.1.md`): a test Voucher goes to the Test Phones that are a Member's, the dialog links to Messaging Setup ▸ Test Phones. Test copies still count in no Voucher figure.

## 64. Change Log (group B, B5)

`changelog.html`: who changed what, and when, in the CDP's settings and offers. A list (When, Who, Area, What) with area tabs, and Change Details under it (Field, Before, After, Applies from, By, Open the record). The prototype reads it from "the Back Office audit log (BOH-003)", a system the CDP doesn't have.

- **Product (default the user took, 2026-11-25, to review): the CDP keeps its own change log, from the day it ships.** Each staff action writes one row: area, what, field, before and after, applies from, who, and the record. The areas are the ones the CDP has: Vouchers, Rewards, Segments, Campaigns, Messaging, Loyalty rules, Points adjustments, Tier changes (HITL 62) and Imports (HITL 60). Earlier changes aren't copied in. If a Back Office audit log comes, it reads this log or takes over from it.
  - **Why:** the Back Office question is open (2026-11-25), so waiting for its log would leave the page unbuilt for an unknown time, and that log couldn't see inside the CDP anyway. The history the CDP keeps now is in pieces with different shapes (Loyalty Rules versions, Segment versions, Points Ledger adjustments, Vouchers with only who created them), and some of it has no "before"; copying it in would make a log whose older rows say less than its newer ones, with gaps nobody can see. One start date is honest and easy to read, and the old records stay where they are: on Loyalty Rules, each Segment and the Points Ledger.
- **Product (default taken, to review): Admin and Marketer can read it** (`loyalty.configure`), read-only. A row about a Member names their Member ID (CUS-000123), not their phone.
  - **Why:** it's the record of how the programme and offers were set up, which is what Admin and Marketer configure; Support and Analyst don't change settings. The prototype's row "+120 points to +6019-3808466" would show a phone to Marketer, who may not see personal data, so the Member ID stands in, and the record opens for those allowed.
- **Dev: Member edits stay out.** Personal data edits, exports and anonymising stay in each Member's own audit trail (`MemberAudit`), as now.
  - **Why:** the prototype's areas are settings and offers. Personal data edits in a list Marketer reads would show who changed which Member's details, and the Member's own trail already answers that.
- **Dev: built last.** B1 adds the change log, and B1 to B4 each write their own rows as they're built; B5 adds the page and the rows of the actions built before group B (Vouchers, Rewards, Segments, Campaigns, Messaging, Loyalty rules, Points adjustments).
  - **Why:** each action then writes its row in the step that builds it, instead of every step being opened again afterwards.
- **Answer (the user, 2026-11-26, on the review page): Change.** "no edit member detail, if you check prototype."
  - The prototype's log (`changelog.html`) has one kind of row that edits a Member's record: Points adjustment. It has no tier changes and no details edits. Details edits are already left out (above). The build's one addition beyond the prototype is the Tiers area (HITL 62, 72), so it goes.
- **Built 2026-11-26 (46d040c9, its calls in HITL 83):** the Change Log drops the Tiers area. A staff tier change is recorded only on the Member's tier history (reason Staff, who, why), so HITL 72's "recorded twice" becomes once. Points adjustments stay, as in the prototype.
- **Status:** decided by default, built 2026-11-26 (B5, a011d34d, its calls in HITL 74 and 75); the user reviewed it 2026-11-26: the Tiers area removed 46d040c9 (HITL 83).

## 65. Imported Members in Member Trends (group B, B1)

An import adds Members who joined the Tenant long before, on the day the file is imported. Member Trends counts a join on the day a Member's profile was made.

- **Product (decided in the build, 2026-11-25, to review): an imported Member isn't a join.** New Members, the Acquisition Funnel and every "joined" count leave join source Import out (`Lifecycle::joins`). Total Members, Active Members and the rest count them from the import on, as any Member. All Members lists them, dated the day they were imported, with the Acquisition Source "Imported from the previous system", which its Join Source filter offers.
  - **Why:** 180,000 Members imported on one day would show as 180,000 joins that day, a spike that swamps every New Members chart and makes the period's growth meaningless; they joined the old programme, not this period. Leaving them in Total Members is right: they are Members now.

## 66. The balances total and opening balances in the figures (group B, B1)

- **Dev (decided in the build, to review): the typed total is checked against the whole file, not only the rows that pass.** Every row whose points_balance reads as a number counts, held or not; a total that differs refuses the import, nothing applied, and Import History says by how much. Rows held back for another reason (no such Member, a second balance) are then held as usual. *(HITL 60 said "the accepted rows"; this is how it's read.)*
  - **Why:** the typed figure is the old system's total for its whole export, so it's the file that must add up to it: that is what catches a cut-off export or the wrong sheet. Checking only the accepted rows would refuse every import with one held row, since the old system's total includes that row.
- **Dev: an opening balance is its own kind in the Points Ledger, Opening, and counts as an adjustment in the figures.** Loyalty Performance's points adjusted (`cdp_points_daily.points_adjusted`) includes it; the Member's Points tab shows it on a line of its own, "Opening balance from the previous system". A balance of 0 opens nothing.
  - **Why:** it's points the Tenant owes that the CDP didn't award for an order, which is what an adjustment is in the figures; a column of its own in the mart would be one more column that is non-zero on one day only. On the Member's own page it's worth naming, as staff will be asked where the points came from.

## 67. How an import file is read (group B, B1)

- **Dev (decided in the build, to review): any encoding Excel saves.** UTF-8 with or without the mark, UTF-16 (Excel's "Unicode text") and Windows-1252 (Excel's plain CSV on Windows) are read; up to 20 MB, `.csv` or `.txt`.
  - **Why:** the files come from old systems and Excel, and a name like "Siti Nurhaliza" turned to "Siti NurhaliÃ¡za" by a wrong guess is personal data spoilt for good.
- **Dev: dates day first.** 14/05/1994, 14-05-1994, 14.05.1994, 1994-05-14, 14 May 1994 and 14-May-1994; never month first. A date that doesn't exist (31/02) is an error, not 3 March.
  - **Why:** Malaysia writes the day first, and 03/04 read the American way is a different birthday with no error to catch it.
- **Dev: Yes or No.** Yes, Y, True, 1 and No, N, False, 0, in any case; anything else holds the row back.
- **Dev: the name goes whole into the first name.** The last name stays empty.
  - **Why:** Malaysian names don't split reliably ("Muhammad Aiman bin Hakim", "Tan Mei Ling", "Siti Nurhaliza"); a wrong split is worse than none, and the profile shows the whole name either way.
- **Dev: consent without a consent_date is recorded only on a channel with no consent yet, dated the import.** With a date, it's recorded with that date and is current only when newer than the Member's (HITL 60).
  - **Why:** an undated Yes can't be shown to be newer than anything, so it must never override a choice the CDP holds; dating it the import day is the truth about when the CDP learnt it.
- **Dev: a mobile on two rows: the first is imported, the later held back.**
  - **Why:** which one the old system meant can't be told; taking the first is predictable, and the held row comes back for staff to decide.
- **Dev: held rows come back as a CSV,** the file's own columns with the line and the reason after them, to fix and import again. A cell that starts as a formula would (=, +, -, @) gets an apostrophe before it, so Excel shows it as text, and the apostrophe is dropped when the file is imported again.
  - **Why:** a file from an old system can hold a cell like `=HYPERLINK(…)`; opened in Excel on an admin's computer it would run (CSV injection). The mark keeps "+60 12 884 1920" readable and the round trip lossless.

## 68. Running an import and keeping its data (group B, B1)

- **Dev (decided in the build, to review): one import at a time per Tenant, in the background.** Start Import queues it; it's read 20,000 rows at a time, checked, then applied 500 rows at a time, each part its own job and transaction. A crashed or stuck import resumes from its last part within five minutes (`member-imports:resume`); one out of attempts is Failed, keeping what it applied, with a reason that names no row's values (the error itself goes to the log). Import History refreshes while one runs.
  - **Why:** 180,000 rows in one request would time out; in one transaction they would lock Members for minutes. One at a time keeps two files about the same Members from racing each other.
- **Dev: the file's personal data is kept no longer than needed.** An upload not started is deleted after a day (checked hourly); when an import ends, done, refused or failed, the file and every row's values but the held rows' are cleared; held rows' values are cleared 30 days after (the held rows' download goes with them). The counts and the change log stay.
  - **Why:** PDPA's retention principle: once in the Members' records, a copy in the import is a second store of the same personal data with no purpose; held rows need a while to be fixed, not forever.
- **Dev: every import is logged however it ends,** done, refused or failed, with its result, rows imported and held, and for balances the points and the total typed.
- **Dev: the change log is kept in the Customer API's database** (`change_log`, append-only), beside the records it describes.
  - **Why:** a Customer action writes its row in its own transaction, so a change and its log row are saved together or not at all.

## 69. Import Members' pages beyond the prototype (group B, B1)

- **Design (decided in the build, to review): Import History has a Status column** (Queued, Checking, Importing, Done, Refused, Failed), and a refused or failed import's reason is written under the list. Imported and Held Back show a dash until known; Held Back links to the held rows' file.
  - **Why:** the prototype's imports finish at once in the browser; here they run in the background and can be refused (the total) or fail, which the list must say, in full, not only on hover.
- **Design: Step 2 asks for the old system's total** for balances, under the mapping (HITL 60), and the template's note says an empty consent cell records nothing.
- **Design: the file is read on the server at upload**, so Step 1's row shows the rows the server counted, and a file it can't read is refused in Step 1.

## 70. Add Member beyond the prototype (group B, B2)

- **Product (decided in the build, to review): no welcome SMS.** The prototype's toast says a welcome SMS goes out with the app link, and a link to opt in to marketing when no box was ticked. The CDP sends the code only; staff see "Member added: Siti Nurhaliza. They start with no points." and stay on All Members.
  - **Why:** the CDP holds no app link per Tenant to put in it, and a message inviting someone to opt in to marketing is itself marketing that needs their consent (PDPA); the code already tells them they're joining. A welcome message fits better as an Automation on the `joined` Moment, which every way of joining writes.
- **Product: a Member added by staff counts as a join** in New Members, the Acquisition Funnel and the rest, under "No outlet" and Joined Through "Added by staff", unlike an imported one (HITL 65).
  - **Why:** they joined today, here, which is what a join is; an import's Members joined years before in another system.
- **Design: the code step has Back** (to fix the mobile or the ticks) where the prototype has Cancel, and its Resend code takes the place of the prototype's "(up to 3 times). After 5 wrong codes the number is locked for 15 minutes", which isn't how the CDP's codes are limited (below).
- **Design: the name goes whole into the first name,** as Import Members does (HITL 67), and the profile shows it whole.

## 71. Add Member's code (group B, B2)

- **Dev (decided in the build, to review): a code of its own kind,** "add a Member". A sign-in code (the app's, the mini program's) can't add a Member, and one sent to add a Member can't sign in. The code proves only the number it went to: a mobile changed after the code went out needs a new code.
  - **Why:** ADR-030's rule, a code authorises one action; otherwise a code a customer was given to sign in could be used by staff to add them, or the other way round.
- **Dev: its SMS says who to read it to.** "Your code to join as a member is 123456. Read it out only to the staff member adding you. It expires in 5 minutes." The sign-in code's SMS still says never to share it.
  - **Why:** the prototype's flow has the customer read the code out, which the sign-in SMS forbids; telling them it's only for the staff member adding them keeps the warning that matters.
- **Dev: the limits are the sign-in code's**, 3 codes to a number in 10 minutes and 10 a day, 5 tries a code, plus 10 codes an hour for each staff user (in place of the app's per phone-device limit). A refused send says when to try again.
  - **Why:** the same SMS cost and abuse as sign-in; a staff user can't send codes without end, and a colleague isn't held up by them.
- **Dev: the number is recorded as verified** when the Member is added, as a right sign-in code records it, and the Member's audit trail records who added them and which fields they filled.
- **Dev: a number already on file sends no code.** The dialog says whose it is and links to their record (the prototype's). Joined meanwhile (at a till, between the code and Confirm), they are left as they are and staff are taken to their record.

## 72. Change Tier beyond the prototype (group B, B3)

- **Product (decided in the build, to review): a tier staff set counts as reached that day, for 12 months,** as a tier reached by spending does. Nothing pins it: an order whose 12 months reach a higher tier moves them up, and the review 12 months on gives the tier their amount gives.
  - **Why:** no new rule for the review and tier engine to carry (HITL 62's default); a tier set by hand that no order or review could change would need its own end date and its own screen.
- **Design: moving down says exactly what happens next.** The prototype's "Moving down takes away the Gold benefits from today.", then, when their last 12 months still reach a higher tier than the one chosen, "Their last 12 months still reach Silver, so their next order moves them back up." (HITL 62's line, made exact: the CDP knows the tier their amount gives.)
- **Dev: who may change it is who may adjust points** (`points.adjust`: admins and support). Hidden, and refused, while the loyalty programme is off.
  - **Why:** both are the support desk's corrections to one Member's standing, with a reason; one more permission to grant would change nothing about who does it.
- ~~**Dev: recorded twice, together or not at all:** on the Member's tier history (reason Staff, who, why) and in the Change Log (area Tiers, the tiers' names as they were, so a later rename leaves the log as it read).~~ **Now once (the user's answer to HITL 64, built 46d040c9):** on the Member's tier history only; the Change Log has no Tiers area (HITL 83).
- **Design: the tier is the form kit's dropdown** where the prototype has a native select, the reason is required, and Change Tier stays off until another tier is chosen. The toast says which tier: "Tier changed to Gold and logged."
- **Dev: a Member with no tier recorded yet** (none of their orders has counted since the programme went on) moves from the tier their amount gives, which is the one their profile shows.

## 73. Send to Test Members beyond the prototype (group B, B4)

- **Product (decided in the build, to review): only a Voucher the till takes now can be tested:** active, not ended or expired. A draft says "activate it to test it", a paused one "resume it to test it".
  - **Why:** the POS honours copies of an open Voucher only, so a test copy of a draft would sit in the Wallet and be refused at the counter, which tests nothing. Testing a draft would need the till to take test copies of drafts, a POS change.
- **Product: a test takes nothing from the caps and doesn't fix the terms.** A test account at its limit of copies still gets one, the total cap counts Members' copies only, and the terms stay editable until the first real issue (D9); Performance starts at the first real issue too.
  - **Why:** "test uses don't count in results" (the prototype) read through: a test that used up the cap or froze the terms would change what Members get.
- **Dev: each send is its own Offer Issue, source `test`,** named "Test send" with who sent it. The Issues tab lists it ("Test accounts only"); Distribution, how Members get it, doesn't. The test account's profile lists its copy as "A test send (counts in no figure)".
- **Dev: 5 test sends an hour per staff user,** as message tests (slice 9, D13).
- **Design: every test account is ticked to begin with,** and the dialog links to Messaging settings for staff who can open it (`campaigns.manage`); the prototype's "Add a staff phone" and "Save for future tests" are left out (HITL 63's first call). Send stays off with none ticked. It sends no SMS or push: the copy is in the Wallet the app and the till read, so the prototype's "Test sends skip quiet hours and the weekly limit" line is dropped.
- **Answer (the user, 2026-12-01, in chat):** follow v1.1, to build with the follow-on group (HITL 95): Send to Test Members works before launch, from the Ready to Issue checklist (`voucher.html:247–275`), not only on an active Voucher; the dialog ticks only the phones *Preselected in Send Test* (`test-phones.html:22–25`, `voucher.html:282`), where `SendTestDialog.vue:27` now ticks every Member's phone.

## 74. The Change Log beyond the prototype (group B, B5)

- **Product (decided in the build, to review): Open the record only for staff who may open it.** A Marketer sees no personal data, so a Member's row (Points adjustment) has no link for them; a Voucher or Reward needs the Mobile App, a Segment `segments.build`, an SMS template `broadcasts.send`, Messaging and Results settings `campaigns.manage`. The row and its details still show.
  - **Why:** a link that ends on "Forbidden" is a broken promise; the change itself is not personal data (the log names a Member by their Member ID, not their phone, HITL 64).
- **Product: what is logged.** Every staff change to Vouchers, Points-to-voucher Rewards, Segments, Campaigns, Automations, Broadcasts, SMS templates, Messaging settings (and its test accounts), Results settings, the loyalty programme, points adjustments and imports. *(Tier changes were logged too until the user's answer to HITL 64: the Tiers area is gone, 46d040c9, HITL 83.)* Left out: message test sends, the Setup Guide's ticks, a Member's own details edits and their anonymising (both on the Member's audit trail), Add Member (the audit trail too, HITL 71), and exports.
  - **Why:** the Change Log answers "who changed how the CDP behaves"; what one Member's record holds already has its own trail, and a test send or an export changes nothing.
- **Product: where the smaller records sit.** Automations and Broadcasts are under Campaigns, SMS templates and test accounts under Messaging, Results settings (Food Cost %) under Campaigns, Points-to-voucher under its own area, as the prototype's area list has no place for them.
- **Design: Change Details lists every field changed,** Field, Before and After, with the Change sentence on top, where the prototype's inspector shows one field. A long value (a Segment's rules, a programme's tiers) reads ":field changed" in the list and in full in the details.
- **Design: Applies from is the day the change was made,** in business days (Asia/Kuala_Lumpur), unless the change waits for a later day, as a loyalty programme's saved terms do.
- **Design: the tabs are the areas with a change, each with its count** under the search and filters; When and Who are the list engine's column filters, with Clear Filters. The search finds a record's name or ID, or a person; not the worded Change.
- **Design: choosing a row** marks it in the brand tint (its area chip turns white to stay readable) and scrolls Change Details into view when it's below the screen; the first row is chosen to begin with, as the prototype's.
- **Design: the sidebar's Settings group** holds the Change Log (and the Fake phone where it shows); the prototype's Products and other settings pages aren't built.
- **Answer (the user, 2026-12-01, in chat):** Test Phones are logged in place of test accounts (`test_phone.add`, `.preselect`, `.remove`; K2e-1); old `test_account.*` rows still read. The rest stands.

## 75. How the Change Log is kept and read (group B, B5)

- **Dev (decided in the build, to review): the log keeps raw values and IDs,** and the page words them: money in sen, days and rules as stored, a Voucher, Segment or SMS template by its ID, named at read time with its name now. Each row also keeps its subject's name as it was (a renamed Voucher's old rows still read its old name).
  - **Why:** wording kept in the database could never be translated or corrected; a name looked up now for a field's value is what staff will find when they open it.
- **Dev: read 25 rows a page on the server,** with the tab, search, filters, sort and page in the URL, so a filtered view can be shared and the log can grow without the page slowing.
- **Dev: the CDP's own records write through `CdpChangeLog`,** which runs their change inside the customer database's transaction, so a save and its row commit together or not at all; the page names Segments and SMS templates through `CdpRecordNames` (ADR-025's boundary, held by the arch tests).
- **Dev: a few writers changed so the log reads true:** Broadcast update and cancel and Automation pause lock their row first; a points adjustment logs its reason; a Voucher's start and end times read as HH:MM.
- **Dev: a first save of the loyalty programme can log no fields,** when nothing differs from the defaults; it still says who turned it on and when.
- **Dev: a Segment's rules are logged whole,** before and after, not rule by rule.

## 76. The Tier page beyond the prototype (group C, C1)

- **Product (decided in the build, to review): a tier's figures are its Members' today,** those on it on the as-of date, as Loyalty Performance's tier table counts them; a Member who moved tier takes their points history with them, so Tier Trend's earlier points are those of today's Members, not of whoever was on the tier then.
  - **Why:** the warehouse keeps each Member's tier now, not day by day; counting by today's Members matches the tier table the row opens from, and the Members it lists on All Members.
- **Product + Design: Qualifies At reads "RM 1,500.00 spent in 12 months",** where the prototype reads qualifying points, and the entry tier reads "Entry tier".
  - **Why:** the CDP counts tiers on RM spent until C3 (HITL 35) moves them to qualifying points; C3 will change this row's wording with them.
- **Product + Design: Earn Rate is the points for each RM 1 on the tier,** the programme's base rate times the tier's multiplier ("1.5 points for each RM 1 spent"), not the multiplier alone.
  - **Why:** it is what a Member on the tier gets, in the words the prototype uses; Loyalty Rules already shows the multiplier.
- **Design: Save as Segment moved from each tier's row on Loyalty Performance to the tier page's bar,** beside View Members in This Tier and Edit the tier, each shown by permission (`members.view_personal`, `segments.build`, `loyalty.configure`).
  - **Why:** the prototype's row opens the tier, so a button in it would fight the row's click; the tier page is where the prototype puts the tier's actions.
- **Design: no ID tile or status chip in the tier's header,** only its name.
  - **Why:** the prototype's `tier.html` has none, and a tier has no ID staff would use.
- **Design: the Members' moves the plan listed are left out.**
  - **Why:** the prototype's tier page has no moves section; Loyalty Performance keeps the tier moves.
- **Dev: `cdp_member_points_daily` gained `points_expired` and `points_adjusted`** (ecc44a1f), so a tier's points expired and adjusted can be summed over its Members; the mart now keeps every points kind, not only earn and redeem.
  - **Why:** without them a tier's outstanding could not be rebuilt day by day.
- **Dev: Tier Trend's Points Outstanding has its own axis,** as the prototype's chart does.
  - **Why:** the balance is many times the day's flows; on one axis the flows would lie flat.
- **Dev: a tier the programme no longer has gets no page and no link** (its row on Loyalty Performance stays, grey, as before), and the page is a 404 while the programme is off.
  - **Why:** there are no rules to show, and nothing to edit or save as a Segment.
- **Dev: View Members in This Tier opens All Members filtered to the tier,** which leaves out Members with no tier recorded, though the lowest tier's figures count them (as the tier table does).
  - **Why:** All Members' filter matches the tier stored; the gap is only Members not yet reviewed, and closes at their first review.
- **Dev: Jump Back In does not list tier pages.**
  - **Why:** it records the opening of a record kept in the database, and a tier is part of the programme's settings, not a record of its own.
- **Answer (the user, 2026-12-01, in chat):** follow v1.1, to build with the follow-on group (HITL 95): the tier's header takes v1.1's icon tile, *Tier N of M* pill and links (Members, Qualifies, Earn Rate; `tier.html:80–90`), replacing the name-only header. Earn Rate as base rate times the multiplier stands.

## 77. When Changes Start beyond the prototype (group C, C2)

- **Product (decided in the build, to review): a change starts at 00:00 of the chosen day in Malaysia (Asia/Kuala_Lumpur), or at once when the day is today,** at most a year ahead.
  - **Why:** business days are Malaysian days everywhere in the CDP (expiry at 00:05, tier review at 00:20); a day further than a year would outlive the rules it is planned against.
- **Product: the day chosen to begin with is the first of next month,** as the prototype's, or today while loyalty is off.
  - **Why:** Members can be told of a change on a day that reads well; turning loyalty on takes nothing from Members, so there is no reason to wait.
- **Product: one change waits at a time.** A later save takes its place (the programme is saved whole, so the later save carries everything); saving the rules in force cancels it.
  - **Why:** two waiting changes would make each one's effect depend on the other; the prototype's single "Changes start on" row shows one.
- **Product: the edit form starts from the waiting change** and its day, with a note that saving takes its place.
  - **Why:** staff correcting a scheduled change would otherwise start from the old rules and lose it.
- **Design: the waiting change has its own card at the top of Loyalty Rules** (Changes start on, what it changes, who saved it, Cancel the Change), rather than the prototype's row in Points Settings.
  - **Why:** a change can touch tiers as well as points, so it belongs to neither section.
- **Design: When Changes Start is on both the Points and the Tiers edit pages.**
  - **Why:** each saves the whole programme, so each needs its day.
- **Design: What Members See switches between Now and From the day** while a change waits ("As Members will see it from :day" in the edit form).
  - **Why:** the prototype shows the rules from the start date; staff also need to see what Members have until then.
- **Design: Cancel the Change asks to confirm** (Keep It / Cancel the Change).
  - **Why:** a cancel cannot be undone except by saving the change again.
- **Design: the history shows each version's status:** "Starts :day", "Cancelled, was to start :day", or when it was saved.
  - **Why:** without it a waiting or cancelled version reads as the rules in force.
- **Dev: cancellations are their own append-only table** (`loyalty_programme_cancellations`, with the version that replaced it, if any); versions never change.
  - **Why:** versions are append-only by trigger (D9); a cancel is a new fact, not an edit.
- **Dev: `starts_at` was added to versions and backfilled from `created_at`** (customer migration 2026_11_26_000004; migrated on dev, staging needs it).
  - **Why:** every version saved so far started when it was saved.
- **Dev: the POS sees a change only once it starts, and its ETag changes then; `version` may skip a number** (a cancelled one). OpenAPI regenerated and the POS contract notes it (07c8363d).
  - **Why:** the POS must earn under the rules in force; the ETag is built from the body, so it changes by itself.
- **Dev: the Change Log's Applies from is the start day; a cancel is its own `loyalty.cancel` row.** A change replaced by a later save has no row of its own: the later save's row says what changes.
  - **Why:** the log records what staff did; the replacement is part of one save.
- **Dev: Members on a tier a waiting change removes move at its first day's tier review** (00:20), not before. Checked by a test.
  - **Why:** the review reads the programme in force when it runs.
- **Dev: an order earns under the programme in force when it completed;** the Setup Guide ignores cancelled versions.
  - **Why:** an order late to arrive keeps the rules of its moment.
- **Open (not built): a Reward's tier choice checks the programme in force, not the waiting one,** so a Reward cannot yet name a tier a waiting change adds.

## 78. How tiers are counted (group C, C3)

- **Product (decided in the build, to review): the defaults are 12 months rolling, reviewed every month, moving down to the tier they qualify for,** and every version saved so far takes them.
  - **Why:** closest to what the CDP did (a daily review of the trailing 12 months, dropping to the tier the amount gives); monthly is the nearest the prototype offers to daily.
- **Product: a Member whose 12 months end mid-month is now reviewed on the next 1st,** so keeps the tier up to a month longer than before (up to three months quarterly, up to a year yearly).
  - **Why:** the prototype reviews on a schedule; the 12-month keep from reaching a tier stays, so no one is reviewed sooner than before.
- **Product: thresholds are qualifying points, each order's base points at the base rate of the version in force when it was completed, rounded down per order;** after refunds and voids, less what cash vouchers paid unless the Tenant lets those earn (ADR-041), and counted while loyalty is off.
  - **Why:** the prototype's "Base points earned on paid orders… Tier bonus multipliers do not accelerate upgrades"; the same rules as earning, so a Member's points and tier agree; counting while off keeps turning loyalty on fair, as before.
- **Product: the existing RM thresholds became points at each version's own base rate** (RM500 at 1 point per RM1 is 500 points), so every Member stays on the tier they had.
  - **Why:** nothing changes for Members on the day it ships.
- **Product: the calendar year counts the more of last year's and this year's points so far;** a tier reached on last year's points holds through this year, and "points to go" counts only this year's.
  - **Why:** the usual calendar-year scheme (qualify in one year, keep it the next); last year's points can no longer grow, so only this year's can close the gap.
- **Product: one tier at a time drops one tier at each review day and is reviewed again at the next, until it reaches the tier the points give,** which it then keeps 12 months.
  - **Why:** "One tier at a time" per the prototype's tooltip; reviewing again at once avoids a Member staying a tier too high for a year.
- **Product: a review day the daily run missed is made up the next day,** and a tier the programme no longer has is still fixed the next day, not at the review.
  - **Why:** a Member's tier must never depend on a job running on one exact day; a removed tier has no rules to earn at.
- **Design: Edit Tier Settings has the three dropdowns of the prototype** (Period counted, How often tiers are reviewed, How members move down, from the form kit's Dropdown), the ladder's column is "Qualifying Points a Year" in points, and the section's description says when Members move up and are reviewed.
  - **Why:** the prototype's form; "The same for every Tenant for now" is gone with the settings.
- **Design: Loyalty Rules' row reads "12 months, rolling; reviewed every month; move down to the tier they qualify for",** each tier "500 qualifying points a year"; the Tier page's Qualifies At "1,500 points a year" (or "a calendar year"); a Member's points tab ":points more qualifying points to :tier".
  - **Why:** the prototype's wording; Members' and staff's pages say the same unit.
- **Design: What Members See says "Keep Silver by earning 500 qualifying points in 12 months." and "Reach Gold at 1,500 qualifying points."** as the prototype does.
  - **Why:** the prototype's lines, made from the rules.
- **Dev: qualifying points are worked out in SQL when read, not stored per order.**
  - **Why:** orders are written by POS events, the seeders and the tests' factories; reading them from the order and the versions needs no backfill and cannot drift.
- **Dev: the counting is three columns on each programme version** (`tier_period`, `tier_review`, `tier_move_down`, with check constraints), saved and logged like any other setting; customer migration 2026_11_26_000005 adds them and converts the thresholds (migrated on dev, staging needs it).
  - **Why:** the counting is part of the rules in force at a time, so it versions and waits for its start day with the rest (HITL 39).
- **Dev: contracts renamed, not added to:** POS `tiers[].collected_12m_from` (sen) → `qualifying_points_from` (points), plus `tier_counting`; `next_tier.collected_to_go` (sen) → `points_to_go`, in the POS lookup and the consumer API. OpenAPI regenerated; contract docs 37358097.
  - **Why:** both contracts are drafts no client reads these fields of yet; two names for one threshold would confuse.
- **Dev: the Setup Guide's Tiers step counts a change to the counting too.**
  - **Why:** it is saved on Edit Tier Settings.
- **Dev: the Change Log words the old RM thresholds and the new points alike.**
  - **Why:** rows logged before C3 keep their values as saved.

## 79. A name for points (group C, C4)

- **Product (decided in the build, to review): the name is a programme setting, for one and for many,** "point" and "points" until staff name them, on Edit Points Settings under Points Name and Expiry (the prototype's two fields). Like every other setting it waits for the day the change starts (HITL 39), and the Change Log keeps the names before and after.
  - **Why:** Members read the name in the same sentences as the earn rate and expiry, so it should change on the same day as the rules it describes; two forms because English needs both ("1 bean", "250 beans").
- **Product: Members read it everywhere the CDP words points for them:** What Members See on Loyalty Rules, and every Member-facing client gets it beside the numbers: the till (`GET /loyalty/programme` and the Member lookup and sign-up), the app and the mini program (sign-in's and the account's `member`), as `points_name: { one, many }`.
  - **Why:** the CDP writes no SMS or push that says "points" (Broadcasts take only `{brand}`), and the till, the app and the mini program word their own screens, so the name is theirs to use; one field in the Member's standing reaches all three with no extra call.
- **Design: staff pages keep saying "points"**, the rows on Loyalty Rules, the figures on Loyalty Performance and the Tier page, Adjust Points, the Change Log; only the "Name for points" row and What Members See use the name.
  - **Why:** "points" is staff's word for the ledger whatever Members call it; a name like "beans" on a figure staff compare across Tenants and in exports would read as a different measure.
- **Dev: plain words, at most 20 characters each, trimmed, required;** no `<`, `>`, `{` or `}`, so a name can't carry markup or a placeholder into a till label or a message. A sentence that starts with the name capitalises it ("Beans cannot be spent as money off.").
- **Dev: the API problem details for developers** (`insufficient_points`: "The Member can spend 120 points now.") keep "points"; they are for the backends' logs, not shown to Members.
- **Dev: a field added, not renamed:** the POS contract (v0.9) and the consumer contract (v0.21) note it; nothing else changes shape. The mini program POC (`apps/mini-program`) still says "points" on its card; it can read `points_name` when it is next touched.

## 80. Where Members earn and spend points (group C, C5)

- **Product + Design (decided in the build, to review): loyalty keeps its own on/off switch, apart from "Members earn points when they spend".** Edit Points Settings opens with a Loyalty Programme section ("Loyalty is on": off, nothing is earned or spent and tiers are not reviewed); the earn switch only stops orders earning; Loyalty Rules gets a "Loyalty programme" On/Off row above the points rows.
  - **Why:** the prototype has no master switch, but the CDP has had one since slice 6 (the till's `status`, the shop, points-to-cash all hang on it). Keeping both lets a Tenant wind earning down while Members still spend what they hold, which the prototype's separate earn switch is for.
- **Product: where Members earn is a choice of POS, Mini Program and Mobile App, at least one while earning is on;** an order in a channel not chosen, or completed while earning is off, earns nothing. Every programme so far earns everywhere.
  - **Why:** the prototype's Where members earn; the channels are the ones orders arrive with (`pos`, `mini_program`, `app`).
- **Product: an order that earns nothing still counts toward tiers.**
  - **Why:** tiers already count orders while loyalty is off (HITL 35's qualifying points); a Member who orders in a channel that does not earn should not drop a tier for it, and the count stays one rule.
- **Dev: no Kiosk.** The prototype lists Kiosk; the CDP has no Kiosk channel, so any channel the till names other than `app` counts as POS.
  - **Why:** the till reports its own orders; an unknown channel name must not stop them earning.
- **Product: points are spent as money off in the Mini Program, the Mobile App or both, never at the POS;** the form says so in the field's hint ("Not at the POS: the till does not take points."). At least one while spending is on.
  - **Why:** spending at the POS was withdrawn in POS contract v0.4; points are spent only through the consumer API, which both backends call. The prototype's POS chip is left out.
- **Product: "Most of an order it can pay" is 1 to 100% of the amount due, 100% for every programme so far and for the form until changed.** The prototype suggests 50%.
  - **Why:** 50% would change what Members can spend the day this ships; staff choose a lower share when they want one.
- **Dev: the consumer API refuses a backend whose orders are not chosen (`409 points_to_cash_not_here`) and a discount over the share (`422 discount_exceeds_share`, with `max_share`, `max_discount` in sen and `max_points`, the most whole units that fit).** No new field on the Member's standing.
  - **Why:** the backend learns the cap at the moment it matters and can offer the Member that many points; a field the backends must read on every screen would be one more thing to keep in step.
- **Product: claiming vouchers with points is a switch, Mobile App only, on by default.** Off, the app's reward shop is empty, an exchange is refused (`409 points_to_voucher_off`) and vouchers already claimed stay the Member's; Points-to-voucher says so with a note that links to Loyalty Rules for those who configure loyalty.
  - **Why:** the prototype's switch card; Rewards are live today, so on keeps them as they are.
- **Dev: a Tenant without the Mobile App is not shown its channel or the vouchers switch, but what was saved for them stays;** at least one place to earn or spend must be one the Tenant has.
  - **Why:** the prototype shows only the products a Tenant bought; keeping the saved choice means buying the Mobile App later restores it rather than resetting it.
- **Dev: the till reads `earn.channels`** on `GET /loyalty/programme` (empty while earning is off, `status` stays `active`), so it can show no points to earn on an order that will not earn. A field added (POS contract v0.9).
- **Design: Loyalty Rules' rows follow the prototype:** "1 point for each RM1 spent at POS, Mini Program"; "100 points for each RM 1.00 off, at least 1 unit at a time, up to 50% of an order at Mini Program"; "Claim vouchers with points", On or Off. What Members See adds "Collect points at …", the spend line with where and the share (the share only when under 100%), and "Claim vouchers with your points in the Mobile App."
  - **Why:** the prototype's rows and see(); the channels are words Members already see in the apps.
- **Design: the where-chips are the Pattern Kit's small `.mchip`s (a new ChoiceChips form component),** as the prototype's pills.
- **Dev: five columns on each programme version** (`earn_on`, `earn_channels`, `spend_channels`, `spend_max_share`, `points_to_voucher`), saved, logged and versioned like the rest, so they wait for the change's start day (HITL 39); channels are kept in the settings' order so the same choice is no change. Customer migration 2026_11_26_000007 adds them with the defaults above (migrated on dev, staging needs it).

## 81. Tier rewards, perks and the tier editor (group C, C6)

- **Product (decided in the build, to review): each tier has three Vouchers, each optional, and a perk:** a Voucher on reaching the tier, one in the birthday month, one each month, and a perk of up to 120 characters ("Free upsize on drinks"). They are programme settings in the tiers, so they wait for the change's start day (HITL 39) and the Change Log keeps them before and after; saving the same tiers again is no change.
  - **Why:** the prototype's edit-tier fields; tiers already change by version, and a reward that changed mid-month without a start day would give two Members on one tier different things.
- **Product: the Vouchers are offered only to a Tenant with the Mobile App;** without it the slide-over shows the perk alone ("Perk", not "Perk shown in the app"), and nothing is given. Saved choices stay.
  - **Why:** a Voucher reaches a Member only in the Wallet, which only the app shows; HITL 37's rule for products a Tenant hasn't bought.
- **Product: the first tier has no reward on reaching it.**
  - **Why:** every Member starts there, so it would be a sign-up gift; the profile and sign-up offers already cover that.
- **Product: "on reaching" means moving up to the tier,** from an order that crosses its threshold or staff's Change Tier upward, once each time; not a move down, and not a move the programme made because a change removed the Member's tier.
  - **Why:** a reward for climbing; a Member moved by staff's change of the ladder didn't climb. A Member who drops and climbs again earns it again, as they reached it again.
- **Product: the monthly Voucher is given once a month, from the 1st, at the tier the Member is on when it is given;** a Member who reaches a tier mid-month gets that month's at the next daily run, not on the next 1st. One a month in all, not one per tier.
  - **Why:** the prototype says "Monthly voucher sent on the 1st"; waiting a month for the new tier's would read as a missing reward. One a month keeps a Member who moves up mid-month from getting two.
- **Product: the birthday Voucher is given once a year, from the 1st of the birthday month,** at the tier the Member is on then. A Member with no birthday gets none.
- **Dev: the loyalty engine gives them, not an Automation,** through the Offers seam like every issue (issue source `tier`, "Gold tier: on reaching it" / "in the birthday month" / "each month"; "Tier reward" in the Voucher's list, "A tier reward" in the Member's Wallet tab), with **no SMS or push**: the copy is in the Wallet.
  - **Why:** HITL 40 says the engine gives them; a message is Automations' or Broadcasts' job, which a Tenant can set up on the tier change.
- **Dev: a reward is given once in its time, recorded in `tier_rewards`** (customer migration 2026_11_26_000008, migrated on dev, **staging needs it**). The reward on reaching is queued with the tier change (the job commits with it) and made up by a daily run (`loyalty:tier-rewards`, 00:40 Malaysia) for 7 days; the monthly and birthday ones are given by that run.
  - **Why:** the unique row makes a second run or a retried job harmless; the 7-day make-up covers a Voucher paused for a few days without giving rewards for climbs long past.
- **Product: a Voucher's own rules hold:** paused, ended or out of copies, or the Member at their limit of it, and the reward is not given; it is tried again each day while its time lasts (the month, the birthday month, 7 days). An anonymised Member gets nothing.
- **Dev: a new choice must be a Voucher that can be given now; one already saved may stay** even after it is paused or used up, and the slide-over says why it isn't being given ("That Voucher is paused. Members get it once it can be given.").
  - **Why:** refusing a save over a reward someone else paused would block every other change to the tiers.
- **Product: the perk reaches Members** in What Members See (the tier's lines: "On reaching Gold: …", "In your birthday month: …", "Every month on the 1st: …", then the perk) and in `perk` on the tier for the till (`GET /loyalty/programme`, the Member lookup and sign-up) and the app and mini program (the Member's `tier`). A field added (POS v0.9, consumer v0.21).
- **Design: the ladder edits a tier in a slide-over** (the prototype's `edit-tier.html`): name, qualifying points, earns (with the points it makes for each RM1), the three Vouchers (searchable, "None" first), the perk, and Who Would Move. Apply puts it in the form; Save Changes saves the whole change with its start day, as the rest of the page.
  - **Why:** one save for the page keeps a change to the ladder one version, which HITL 39 needs.
- **Design: the ladder's columns are the prototype's** (Tier, Qualifying Points a Year, Earns, Rewards and Perks, Edit); the old "Points for RM1" column is gone, and the rate is the Earns hint in the slide-over. The whole row opens the tier. Loyalty Rules' tier row reads "1.5× earn, Free upsize on drinks", or "Base benefits" with no perk.
- **Product: Who Would Move shows counts only,** from today's Members on the server: how many move up into the tier (on their next order), move down from it (at their next review), stay, and, when there are any, move past it to a higher tier. Members with no tier yet are placed by today's thresholds; a Member on a tier the draft removes counts as moving up into the tier their points reach.
  - **Why:** the prototype's three rows; "past" appears only when a change pushes Members over the tier, which the three rows would otherwise hide. Counts, not names, as the prototype; View Members in This Tier is on the Tier page.
- **Design: Remove Tier asks inline** ("Its members move to the tier their qualifying points give, the day after the change starts."), and a new tier starts above the top one at 1,500 more points and at least 1.5×.
- **Dev: the slide-over checks as the prototype does once Apply is tried** (a name, unique; points above the tier below and below the tier above; at least 0.5× and at least the tier below's; the perk's length and no markup); the save keeps its own checks, which allow down to 0.01×.
- **Dev: the slide-over opens from a link,** `/loyalty/edit/tiers?tier=GOLD` (or `?tier=new`), and the Tier page's Edit goes there.

## 82. Where an imported Member joined (the user's answer to HITL 60)

The user: the profiles file takes an optional `join_outlet` column, matched to the Tenant's outlets by code or name; a match sets where the Member joined; an empty cell or an unknown outlet imports the Member at no outlet, not held back, and Import History counts those rows; an imported Member is still not a join (HITL 65). Built aac03d02. The calls it needed:

- **Dev (decided in the build, to review): "the Tenant's outlets" are the outlet IDs the CDP has seen,** on orders and on Members' joins (`KnownOutlets`). The CDP keeps no outlet list and no outlet names (`OrderNames` has none until the POS's outlet list, contract §5), so today a cell matches by the outlet's ID, ignoring case and spaces at either end; matching by name is built and starts working when names arrive, with no change.
  - **Why:** an outlet the CDP has never seen an order or a join from can't be told from a typo; storing whatever the file says would put unknown outlet IDs on Members, in Segments' Joined At and in the analytics.
- **Dev: a name two outlets share matches neither,** and its row counts as unknown.
  - **Why:** guessing would put Members at the wrong outlet with no sign of it; an unknown count tells staff to check the file.
- **Product: a Member on file gains the outlet only when they joined through Import and have none.** One who joined at a till, in the app or in the mini program keeps what they have (the till's outlet, or none), even when it's empty.
  - **Why:** HITL 60's fill-only-what's-empty rule, read with what the outlet means: where they joined. A Member who joined in the app joined at no outlet; the old system's word that they joined somewhere describes a different join, and would make Joined At and Joined Through disagree.
- **Design: Import History counts only rows whose cell named an outlet the CDP doesn't know** ("3 at no outlet", under Imported, with a tooltip). An empty cell is not counted.
  - **Why:** an empty cell says nothing to check; counting it would make every file without the column look like it had a problem.
- **Design: a column headed `outlet_code` (the prototype's sample file) maps to `join_outlet` by itself**, as a header naming a field does; the template adds `join_outlet` last, with one line on what it takes.
- **Dev:** the import counts the rows in `member_imports.unknown_outlets` (customer migration 2026_11_26_000009, staging needs it); the Member's audit row lists `joined_outlet_id` among the fields filled.

## 83. The Change Log without tier changes (the user's answer to HITL 64)

The user: no Tiers area, as the prototype's log has none ("no edit member detail, if you check prototype"); a staff tier change is kept on the Member's tier history only. Points adjustments stay. Built 46d040c9.

- **Dev (decided in the build, to review): rows logged under the Tiers area stay in the table but are read no more.** The log reads only the areas it has (a scope on `ChangeLogEntry`), so the page, its tabs and its counts leave them out.
  - **Why:** the database refuses any update or delete on the log (its trigger), as an audit trail should; lifting that for a clean-up would undo the guarantee for one migration's convenience. Only dev databases have such rows: group B isn't on staging.
- **Design: Change Tier's toast still says "Tier changed to Gold and logged."**, as the prototype's ("Tier changed and logged"): it is logged, on the Member's tier history.

## 93. Campaign ROI

The prototype's Overall ROI is (sales − cost) ÷ cost (`campaigns-data.js` `totals()`, 481–523), where sales are the credited orders' value before discount (`ATTR`, line 331) and cost is messaging + the discount of the Vouchers used + bonus points (a self-promote Campaign: discount + its Promotion Spend). Messaging ROI is (sales − messaging) ÷ messaging, Voucher ROI (sales − discount) ÷ discount (`campaign-trends.js` 194–204). The deck: "Overall ROI is after discount cost", "discount spend is not hidden inside sales".

Today (ADR-020, slice 11): ROI = (gross profit − messaging − cash paid) ÷ (discount + cash paid + points + messaging), gross profit being sales after discounts less a food cost estimated from the Tenant's Food Cost % (Results Settings).

- **Default:** the prototype's, so the figures match what BD reviewed and Tenants need not set a Food Cost % for Campaigns. The marts keep food cost per order, so gross profit can come back as a figure of its own.
- **Question:** sales or gross profit?
- **Answer (the user, 2026-12-01, in chat):** 1: the prototype's ROI, on sales before discount. To build: Results Settings' Food Cost % no longer feeds Campaign ROI.

## 94. SMS opt-out

ADR-037 (the user, 2026-11-02) ends every marketing SMS with `Opt out: {base}/o/{code}`, a link to the CDP's opt-out page, because Malaysia's Content Code expects a working opt-out and POS sign-ups have no app. The prototype's SMS rules (`campaigns-data.js` 442–450, the deck's assumption 5) instead close with "Reply STOP to opt out." and refuse any link or phone number in the text, "the SMS rules for Malaysian networks".

- **Default:** keep the link, as built; the no-link rule applies to the text staff write. Reply STOP needs the gateway to take replies (inbound SMS and a keyword), which iSMS's account has not been asked for.
- **Question:** if networks block links in promotional SMS, STOP replies (and an inbound SMS slice) replace the link: confirm with iSMS first?
- **Answer (the user, 2026-12-01, in chat):** 1: keep the link, as built, until iSMS confirms it takes STOP replies.

## 95. Scope

The deck's handoff page: Compare Campaigns (C9) is "prototyped for v1.2", with the list's Select Two tick boxes shipping with it; call 1 asks PM and BD to confirm holding it. Prototype v1.1 also changes pages already built: Vouchers (Ready split from Scheduled, the Ready to Issue checklist, the clean Wallet Preview, the builder's Summary rail and Estimated Cost), Segments (a fifth chart colour for Room to Grow, no RM 0 tiles on Dormant, filled empty states, two-way links with Campaigns), Leave Without Saving? on 16 builder and editor pages, and the lists' description inside the table card.

- **Default:** the Campaign module first; Compare held; v1.1's changes to built pages after it, as a group of their own on `feature/cdp-v1.1`.
- **Answer (the user, 2026-12-01, in chat):** 1: the Campaign module, Compare Campaigns held for v1.2, then v1.1's changes to built pages.

## 96. Lapsed member's Send At

The builder's Send At offers the trigger's own time or A Set Time (a half-hour from 09:00 to 20:30). The prototype (`campaign-builder.html` 117, 400) names the first "When Quiet Hours End" for Birthday and Points Expiring, which are days with no time of their own, and "Same Time as the Trigger" for every other trigger, Lapsed member included. Lapsing is worked out overnight, though (the rhythms rebuild), so K8a's engine treats Lapsed member as a day too (`AutomationTrigger::isDated`): its Moment is due at the start of the day and goes out when Quiet Hours end, 9am by default. The builder says so.

- **Default:** "When Quiet Hours End" for Lapsed member, as for Birthday and Points Expiring.
- **Answer:** 2026-12-01, follow the prototype: Lapsed member's Send At reads "Same Time as the Trigger" with the hint "Sends at the trigger time, or 9am if during quiet hours", as for every trigger but Birthday and Points Expiring (`automationBuilder.ts` `isDated`). The engine is unchanged: Lapsing lands overnight, inside quiet hours, so it still goes out at 9am, as the hint says.

## 97. Make It Automatic onto a paused Lapsed member Automation

Make It Automatic (Win Back Campaign page, Next Step) opens the Lapsed member Automation at Review with the Campaign's voucher and message, and Now and After You Save. The prototype has two wordings: "Updates We Miss You … after you review the changes" when it is on, and "Sets up the Lapsed member automation" otherwise. With one Automation per trigger, a paused one cannot be set up again, so the build opens the paused one too. Save Changes keeps it off. The Campaign page says "Updates <name> with this voucher and message after you review the changes. It stays off until you turn it on.", and the toast says "Changes saved. It stays off until you turn it on."

- **Default:** it stays off; staff turn it on from All Automations.
- **Answer:**

## 98. An Automation's Response Rate This Month

All Automations and the Automation page show this month: the last Closed Day's month, from its 1st (`auto-campaigns.html`'s "Figures are for this month"). Response Rate is Ordered After ÷ the Members messaged. The members mart (`cdp_campaign_members`, K3, ADR-045) keeps each Member once per Campaign or Automation, named by the first message it sent them, with whether they ordered after it. A Campaign sends to a Member once or twice, so that suits it. An Automation can fire for a Member again: Birthday every year, Lapsed member at most every 90 days, Near Tier and Tier Up once per tier. Its later messages are in the deliveries and the results (by run), but not in the month's Members Messaged or Response Rate.

- **Default:** as built. Sent This Month counts every message; Response Rate and By Trigger Month count Members in the month first messaged.
- **The other way:** a members mart per message (Member, message, ordered after it), with Response Rate by message. A pipeline slice, and the Campaign page would then have to choose too.
- **Answer:**

## 99. Recent Sends on the Automation page

The prototype's Breakdown has By Trigger Month, By Broadcast Channel and Recent Sends, "The latest members it sent to" (`campaign-page.js` `pageAuto`, `recentTable`): each Member, the day, the channel and what came of it. The build lists the Automation's runs instead, newest first, the latest 10. Each run shows when it went, the Members it fired for, messages sent (live from the Deliveries), the Moments it skipped (already reached by the once rule, too late, no longer so, of another outlet) and its status. The status is a failure such as an ended Voucher or "Not sent: the automation was turned off.", Sending, N queued, or Sent. The brief for K8c asked for runs with their skip counts.

- **Default:** runs, as built. A Member's messages are on their profile's Messages.
- **The other way:** the latest Members, as drawn; the skips and failures would then need a place of their own.
- **Answer:**

## 100. The Automatic Schedule's To and Cost

The Automation page's rail (`campaign-page.js` `pageAuto`, Automatic Schedule) has When, To and Cost. The prototype reckons To as the average Members sent a month over the months it has run, rounded to 10. Cost is this month's messaging, scaled to that average. Before its first send (`pageAutoNew`) it uses the builder's reach. The build uses the builder's Reach and Cost (`AutomationReach`, K8b) for the plan as saved, always: a month of the trigger, for everyone with consent, rounded to 10, in the Tenant's channel order and rates. The page and the builder then say the same thing. It can differ from what was sent, as quiet hours, the once rule and Messaging Rules leave Members out.

- **Default:** the builder's Reach and Cost, as built.
- **The other way:** the past months' average once it has sent, the builder's before.
- **Answer:**

## 101. The Opt-outs window on Messaging Channels

Campaign Performance's Messaging Channels (`campaign-performance.html`, `cperf.channels`) has an Opt-outs column whose tip says "Members who opted out within 7 days of a message." The members mart (`cdp_campaign_members`, K3, ADR-045) marks a Member opted out when they opted out within 14 days of the first message, the window Ordered After and Attributable Sales use. The build reads the mart and its tip says 14 days, so the column and the Campaign page's Opt-outs agree.

- **Default:** 14 days, as built.
- **The other way:** 7 days: a second window in the mart (`opted_out_7d`), and the Campaign page would then have to choose too.
- **Answer:**

## 102. Reachable Members on Members Messaged

The prototype's Members Messaged page (`members-messaged.html`, `campaign-trends.js`) offers Reachable Members under Compare with, drawn as a flat line at today's count. The warehouse keeps today's consent only, not a count per day, so the build leaves it out; Compare with offers Ordered After, Opt-outs and the other four figures instead. Today's Reachable Members is on the builder and the Members page.

- **Default:** left out.
- **The other way:** a daily snapshot of Members reachable by each channel (a pipeline slice), drawn from the day it starts; or the prototype's flat line.
- **Answer:**

### Calls K9 made (for review, not waiting on you)

- ROI by HITL 93 everywhere: (sales before the discount − cost) ÷ cost; cost is discount, messaging and points, plus a self-promote Campaign's Promotion Spend; Food Cost % no longer feeds ROI. A cost with no sales reads −100%.
- A period counts the sends in its dates, by send day; Members by the day first messaged. Self-promote Campaigns are left out of Campaign Performance, as they message no one.
- Messaging Channels counts Campaign sends by channel, as its caption says; Cost Breakdown's Messaging names the Campaigns' channels and the Automations' cost as one, as drawn.
- Broadcast Channels has an "Offer Only" row (orders credited by the Voucher alone, and bonus points) and the Automations as one row, so the rows add up to the figure.
- Top 5 Performers lists rows with sales above zero. A breakdown's ROI row with no sales reads "—"; a rate row that asked nobody is left out.
- Compare with offers the prototype's lines, then the other figures; a fourth unit takes the last scale's place. Compare campaigns offers Campaigns that have sent and Automations that have fired.
- Without the Mobile App, Voucher ROI, Messaging ROI and Discount Given are left out.
- All Campaigns and All Automations link to Campaign Performance until the sidebar has it (K10).

## 103. Food Cost % with Results Settings retired

Results Settings (`/results-settings`, midfi) kept one setting, the Tenant's Food Cost %. After K9 it fed only the Broadcast page's *Gross profit* and *Less food cost* lines, since ROI is on sales before the discount (HITL 93). Prototype v1.1 has no Results Settings page, no Broadcast page and no gross profit or food cost anywhere. K10 retired the Broadcast page, so the setting changed nothing anyone sees, and its page went too. The old link opens Campaign Performance, a GET only; a save to it is refused. The `cost_settings` table and its rows stay. The warehouse still loads them and keeps gross profit per order (`cdp_campaign_orders`, `cdp_campaign_results`), so the setting can come back unchanged beside a gross profit figure. Old Change Log rows for it still read, with no page to open.

- **Default:** retired, data kept, as built.
- **The other way:** a gross profit figure on the Campaign page's Cost and Return, with Food Cost % edited beside it (or in Messaging Setup's settings), until POS reports each item's cost; a design pass first, since v1.1 draws none.
- **Answer:**

### Calls K10 made (for review, not waiting on you)

- The sidebar's Campaigns group is v1.1's: Campaign Performance, All Campaigns, All Automations, Messaging Setup. Campaign Performance lights for its five figure pages, and All Campaigns for every other `/campaigns` page. The SMS templates item is gone, and so are the interim Campaign Performance buttons on All Campaigns and All Automations.
- The midfi pages are retired: SMS Templates, the midfi Campaign form, the Broadcast form and page, and Results Settings. A send has no page of its own in v1.1; its Campaign's page lists it (Breakdown by send).
- Old links open the nearest v1.1 page. `/broadcasts` opens All Campaigns. A send's old page or form opens its Campaign's page (an Automation's send opens the Automation page). A Campaign's old edit form opens its Campaign page. The Automations' old create and edit links open the builder. SMS Templates opens Messaging Setup's WhatsApp Templates, the v1.1 home of reusable text.
- Old links redirect for GET only. A form posted to a retired path is refused (405, or 404 where nothing else lives at the path), never redirected, so nothing is saved by mistake.
- SMS templates are retired with their pages, and their table stays. A send's `sms_template_id` stays too, so old Change Log rows still name the template. No migration.
- A Member's Wallet and an order's credit link to the Campaign page, not the Broadcast page. A Segment's Used In names each send's channels as a set ("WhatsApp, then SMS").
- The Change Log writes a send's channels as a set, `whatsapp,sms`, and still reads the midfi *SMS*, *push* and *push, or SMS*.

## 104. A new Voucher: Draft first, or straight to Ready

Prototype v1.1 (`voucher-data.js` `statusOf` 370–378, `issueWindow` 387–402) has six stages: Draft, Ready, Scheduled, Running, Paused, Ended. Ready is saved and complete with nothing to start it (no start date, or a Campaign Voucher in no Campaign); Scheduled has a known start (a future start date, or its Campaign's first send). Its builder's Create Voucher lands the Voucher in Ready or Scheduled; a Draft is an unfinished save. Ours (ADR-041) saves a complete Draft, then Activate makes it live, and every Voucher has dates. The deck (p.06) says Ready is "saved, no dates".

- **Default:** keep Draft then Activate. Worked out on the server for an active Voucher: Ready when it starts today or earlier, has never been issued and nothing carries it (no live Campaign, no On Automation, no active Points-to-voucher); Scheduled when it starts later, or a Campaign that has not sent yet carries it; Running otherwise.
- **The other way:** Create makes it live, a Draft may lack its terms (nullable columns, a migration), and ADR-041 is revised.
- **Answer:** 2026-12-10, 2 (voucher builder C2): Create Voucher makes the Voucher active, Ready, Scheduled or Running as `VoucherStage` works out; Save as Draft keeps an unfinished one, which may lack its name, offer, dates and way to members (migration `2026_12_11_000000_unfinished_voucher_drafts`) and is never issued, tested, offered or compared; Activate goes. Redeem with Points can be chosen at Create and makes the Reward. ADR-041 §3 amended. Built as V7.
- Inventory: [followon-inventory.md](./followon-inventory.md#1-vouchers).

## 105. Testing a Voucher before launch

HITL 73 put Send to Test Members on the Ready to Issue checklist (`voucher.html` 247–275), before launch. Today a test send needs a live Voucher: the hold and the Wallet copy use its real dates, so a Scheduled Voucher's test copy cannot be used until it starts, and a Draft cannot be sent.

*2026-12-10 (HITL 104 answered 2, V7):* a Draft is now an unfinished save, which may lack its terms, so it is no longer tested, as v1.1's draft page offers no Send to Test Members. Ready and Scheduled Vouchers still are, on the default below.

- **Default:** Ready and Scheduled Vouchers can be tested; the test copy is marked a test, counts nowhere, and can be used from today for the Voucher's length.
- **The other way:** Scheduled only, its test copy on the real dates.
- **Answer:**
- Inventory: [followon-inventory.md](./followon-inventory.md#5-hitl-73-send-to-test-members-before-launch-ticking-only-preselected-phones).

## 106. The Voucher builder's Estimated Cost without a price

The v1.1 builder's Summary rail has Estimated Cost (`voucher-builder.html`): per use, times the expected uses. A fixed amount off or a capped percent has a per-use cost; a percent off with no cap, bonus points and percent off menu items do not without an order to price.

- **Default:** Estimated Cost shows for fixed-value and capped offers only; the others say it depends on the order.
- **The other way:** priced on the Members' average order over the last 90 days (from the warehouse), with a basis line saying so; percent off menu items says "Can't estimate".
- **Answer:**
- Inventory: [followon-inventory.md](./followon-inventory.md#1-vouchers).

## 107. Room to Grow's colour

Segment Performance's comparison has a fifth figure, Room to Grow. The deck (p.07) and the prototype draw it teal (#0f766e); ours uses the fourth data colour, purple, which hi-fi v1.0 also defined.

- **Default:** teal, through the theme's own teal token if it has one, else an app token.
- **The other way:** keep purple.
- **Answer:**

### Calls the follow-on group makes (for review, not waiting on you)

- The voucher page's Campaigns tab and header links, and a Segment's Automations in Used In (deck p.08) are in this group: they are v1.1's two-way links, which HITL 95's answer takes in.
- Leave Without Saving? guards every form that holds unsaved work, not only the prototype's pages: Points-to-voucher, Referral Rules, Edit Member and Voucher Settings too. The prototype has 11 files and 14 guarded modes; the deck's "16" counts the Automation edit mode and an import page.
- The leave dialog says "Leave", as the prototype and the deck do, not the Pattern Sheet's "Discard Changes".
- An Automation uses a Segment through its trigger, by v1.1's own mapping (`seg-model.js` `AUTO_SEG_CODE`, our `AutomationTrigger::prebuiltSegment`): Lapsed member → Lapsing, Birthday → Birthday This Month, After first order → New Joiners, Profile completed → Incomplete Profile. Our Automations have no Segment of their own, so this is how Used In and In Use name them (F3).
- The slices are F1 to F8 in [followon-inventory.md](./followon-inventory.md#slices).

## 108. Promo codes

From the v1.1 gap audit (`v11-gaps/vouchers.md`, VC-15). A promo-code Voucher in v1.1 has a Codes tab (Code Batches: batch, kind of code, codes, used, new members), Add Codes as the header's and Ready Check's action, the Add Voucher Codes page (`add-voucher-codes.html`: where it will be shared, 1 to 100,000 codes, a prefix), and the builder's Promo Code distribution (Shared Code or Unique Codes, who can collect it). `add-codes.html` is the self-promote Campaign's twin. HITL 26 settled only "Given Through as built"; its context said there are no promo codes, and the deck's open question 16 assumes they exist. Nothing records codes, and neither the POS contract nor the app's API takes one.

- **Default:** not built until answered; listed in `v11-gaps/plan.md` under "Not built here".
- **The other way:** build code batches and codes in the Customer API, a code's redemption in the POS and app contracts, the Codes tab, Add Voucher Codes and the builder's distribution.
- **Answer:** (the user, 2026-12-10) build them (voucher builder C5, V12). [ADR-050](../../adr/050-promo-code-vouchers.md): a code collects a copy into the Wallet; the POS takes no code.

## 109. Starter WhatsApp templates for every Tenant

From the v1.1 gap audit (`v11-gaps/campaigns.md`, CP-41). v1.1 lists 12 approved "Beely starter" templates (Tea-time offer, We miss you, Come back soon, New on the menu, Reminder, Welcome, Birthday treat, Points expiring, Almost at the next tier, New tier, Festive greetings, No voucher: come by soon), and the goal picker, the Automation triggers and Follow Up's Reminder start from them (CP-10, CP-11, CP-19). Ours has three, written by a dev seeder for Hungry House only, so a new Tenant cannot send WhatsApp until it writes a template and Meta approves it. Meta approves templates per WhatsApp Business account, so a starter is a draft until the Tenant's account submits it.

- **Default:** a starter library in the code; each Tenant gets the 12 as drafts marked *Beely starter*, submitted through the gateway when its WhatsApp account is connected (the fake gateway approves them in dev and the UI tests); each goal's and trigger's pre-fill picks its starter once approved, and falls back to today's behaviour until then.
- **The other way:** keep the dev seeder; each Tenant writes its own.
- **Answer:**

## 110. Who may export a page that lists Members' details

From W3c (the top bar's Export, v1.1 `shell.js:3730`). The page export makes a PDF or an Excel workbook of what the page shows, one sheet per card or list. All Members' own export (`/members/export`) and a Member's data export need **Export Members** (`members.export`), the permission that keeps bulk personal data behind a PDPA-aware role. The page export, open to anyone who may open the CDP, would let a role without it download All Members' rows (names and mobiles, for those who may see them) or a Segment's members.

- **Default:** on such a page, staff who may see Members' personal details (`members.view_personal`) export only with `members.export`, and the server refuses the workbook otherwise (today: Support). Staff who may not see the details get those pages without them (no names or mobiles: All Members' rows hidden, Member IDs, counts) and export what they see. Every other page's Export is open to anyone who may open the CDP. Built in W3c (`App\Export\PageExportAccess`).
- **The other way:** open on every page; what the user may see, they may export.
- **Answer:** (the user, 2026-12-07) parked: the CDP has one role, CEO, for now; bring it up again once roles and permissions are built. The default stays.

## 111. The CDP's default period: 91 days or v1.1's 28

From W3c's verifier. A page with a period (Member Trends, Order Analytics, Loyalty, Campaign and Voucher Performance, All Orders) opens at the last 91 days: midfi slice 12's D7 (`App\Analytics\Period::DEFAULT_DAYS`), carried into the hi-fi build. Prototype v1.1 opens at the last 28 days ("Last 28 days stays the default (Ivy, 12 Nov)", `shell.js:2553`), as the Dashboard does, and its Export popover describes the Default View as "Last 28 days, no filters". The midfi's divergences no longer apply, so 91 is now a departure without a decision behind it.

- **Default:** keep 91 days. Export's note follows the CDP's real default (`defaultPeriodDays`, shared from `Period::DEFAULT_DAYS`): "Last 91 days, no filters". Built in W3c.
- **The other way:** 28 days. One constant changes, with the tests and UI baselines that read 91; the Segment builder's windows (28, 91, 364) stay as they are. Demo Tenants generated over 7 or 28 days show fully either way.
- **Answer:** (the user, 2026-12-07) 28 days: "always follow prototype unless it is a deviation" ([deviations.md](deviations.md)).

## 112. Recency's band drawer

v1.1 opens a slide-in from each band row on the Member Trends card and on the Recency page (`recency-band.js:1-6, 104-150`; `lifecycle.html:212`; `recency-detail.html:60-72`). It holds Message These Members, Save as Segment, View These Members, the band's four figures, the band over time, Where These Members Came From, Where These Members Went (the band's row of the stage movement matrix), and Members by Tier and by Order Channel. HITL 18 dropped the earlier stage drawer "as the prototype" had none; v1.1 now has one. Stage moves per band are not in the warehouse: building it is a dbt fact and a mart, then the slide-in (size L). Ours: `RecencyBands.vue:84-103`, `Recency.vue:270-274`. Gap row PV-14 in [v11-gaps/slice-W14.md](v11-gaps/slice-W14.md).

**Answered 2026-12-09:** build it now, data work included (W20). HITL 18 (2026-11-19, hi-fi v1.0) had been closed by the build's default, not by the user: it dropped the v1.0 stage drawer because the v1.0 prototype had none.

### Calls the v1.1 gap build makes (for review, not waiting on you)

The build of `v11-gaps/plan.md` records each slice's calls in its notes file (`v11-gaps/notes-W<n>.md`, section "Calls"). The ones that change what staff see:

- **W1:** tips are v1.1's words adapted to the CDP's data (no Inactive status; Reachable is SMS, and push with the app; Opt-outs counts 14 days, HITL 101); the stage chip is the design system's dot on a neutral fill, the dot in the stage's colour; a tier's chip colour follows its place in the ladder, since tiers are the Tenant's own; figure columns sort high to low, then low to high, then back; All Members' Joined keeps its year, as v1.1 writes it.
- **W2:** every Compare with figure can be ticked; the first unit on the left axis, the second on the right, any other unit on its own scale; eight colours, the design system's first, then v1.1's brown and olive; the period bar pins from 768px up, as the Dashboard's; where there is nothing to compare with, a KPI card shows a note in place of "vs prev", and Campaign Performance's cards stay blank as v1.1 draws them.
- **W3:** the product rail was built, then taken out (the user, 2026-12-07: not needed for now; [deviations.md](deviations.md)). The trail's record name is hidden on phones, and the list's name shortens with an ellipsis. Undo leaves the page as it was (its tab, an open slide-in). Tabs in a slide-in wrap rather than keep one line, so each stays in view at 368px. Add Broadcast takes v1.1's "a running campaign's message". Where W3 departs from v1.1 on purpose (WhatsApp's italic, New Campaign's wording) is in [deviations.md](deviations.md).
- **W3b, W3c (top bar):** the top bar's Search, Updated pill, notifications and Export were left out of the audit (`provisional.md` said none had a backend; that file was removed 2026-12-07 as outdated) and are added as two slices ([v11-gaps/topbar.md](v11-gaps/topbar.md)): Updated is when dbt last built the CDP's marts (`cdp_refresh`), Sync Now queues the CDP's build run, notifications are derived from the Tenant's data with read state per user, and Export is the Dashboard's, lifted into shared code.
- **W3b:** its calls are in [v11-gaps/notes-W3b.md](v11-gaps/notes-W3b.md) (Calls); those that depart from v1.1 are rows in [deviations.md](deviations.md). Anyone who may open the CDP may Sync; the CDP's build covers every Tenant, so one already queued is followed. Search searches from two characters (pages from one) and looks for orders only when the words hold a digit. Follow-ups: an order-number search matches anywhere in the number, which wants a trigram index once a Tenant has millions of orders; `App\Home\Events` loses the Malaysian day at its window's edges, as scheduled sends did before W3b fixed them.
- **W10:** Loyalty Performance's seven figure pages (HITL 34, now built). Tiers are a Member's tier on the as-of day; flows compare with the period before, stocks with the day before. Cash Uses says which channels give no points-to-cash from Loyalty Rules (POS always), not v1.1's Kiosk line. Its calls are in [v11-gaps/notes-W10.md](v11-gaps/notes-W10.md) (Decisions); those that depart from v1.1 are rows in [deviations.md](deviations.md).

# Slice 13g — Points offers: points for a complete profile

**Outcome:**
- **A Campaign's offer is a Voucher or points for a complete profile.** Each Campaign has one offer, or none.
  - **Profile offer:** "Fill up your profile, earn 100 points." Each Member it reaches whose profile is not complete earns the points when they complete it themselves in the app, within the Campaign's days.
- **Each offer has the results that fit it.**
  - A Voucher is credited with orders: the order that used the copy.
  - A profile offer is credited with completions: how many of the Members it reached completed their profile, and the points that cost.
- **Staff can aim a profile offer at incomplete profiles**, with a new Segment fact.

*Status: designed 2026-10-30, revised twice the same day, built; after slice [13f](./13f-cdp-picks-the-copy.md).*
- The user raised it: "campaign offer doesnt always come in the form of voucher. it can be loyalty points." The options and the model were set out on the [Crediting Stacked Vouchers](https://claude.ai/artifact/5KUe8augECjFHnE1w8BsEK#points) page.
- The first design gave points to everyone a Campaign reached, and credited an order when it spent them. A side agent warned that such Campaigns would show almost no results. The user then said what a grant is: "points-grant Campaign more like - fill up your profile, earn 100 points" (D5–D7).
- The boost was built, then removed before commit (D24). A side agent warned that a boost is credited with every qualifying order of the Members it reached, whether or not they saw the SMS, so regulars who would have come anyway show up as its results, and cost its points. The user: "remove boost campaign, also think how campaign with condition will affect ordering" (*Offers with conditions, and ordering*, below).

## Decisions (with the user)

| # | Question | Decision |
|---|---|---|
| D1 | Which points offers | **Both:** points given by the Campaign, and a boost. *Superseded by D5 and D24:* points for a complete profile only. |
| D2 | When a grant counts as used | *Superseded by D5:* a grant is earned by completing the profile, and its result is the completion. |
| D3 | A grant's expiry | *Superseded by D5:* the short expiry served crediting a spend. Profile points expire as earned points do (D13). |
| D4 | Offers per Campaign | **One.** To combine a Voucher and points, staff run two Campaigns at the same Segment. |
| D5 | What earns a grant | **Completing the profile:** first name, last name, email, birthday and gender all filled in. There is no plain handout. |
| D6 | Who can earn it | **The Members the Campaign or Automation reached**, within its days. It is not a standing rule of the programme. |
| D7 | Whose edit counts | **Only the Member's own,** in the app (`PATCH /members/{id}`). A profile that staff complete earns nothing. |
| D24 | The points boost (2026-10-30) | **Removed.** Nothing in an order shows the Member chose a boost, so its results would credit orders that would have come anyway. Offers that change what an order earns or costs wait for an opt-in or holdout groups (group G). |

## Decisions on the design (proposed)

| # | Question | Proposal |
|---|---|---|
| D8 | Automations | **The same offers.** `Outreach` serves both, and `int_cdp_outreach` credits both. Example: a joined Automation offering points for a complete profile. |
| D9 | Where an offer is recorded in the Customer API | **The Voucher Issue becomes the Offer Issue.** <br>• `voucher_issues` is renamed `offer_issues`, with `offer` (`voucher` or `profile`). <br>• `voucher_id` is required for a Voucher only. <br>• The `voucher_issue_id` columns of `member_vouchers`, `broadcasts` and `automation_runs` become `offer_issue_id`. <br>• `int_cdp_outreach` keeps one join from issue to Campaign, whatever was offered. The Customer API still knows only issue keys, never Campaigns (ADR-025). |
| D10 | An offer's terms | On the Offer Issue, fixed when it is made: <br>• `points`: the profile offer's points; <br>• `starts_on` and `ends_on`: its days, counting from the day the Broadcast or run goes out. <br>Campaigns and Automations keep `offer_points` and `offer_days`. *The boost's `multiplier`, `min_spend` and `once_per_member` went with it (D24).* |
| D11 | Whom a points offer reached | **`offer_members`** (`offer_issue_id`, `member_id`), written when it goes out. Points are earned in the Customer API, which cannot read the CDP's Broadcast audiences. A Voucher's copies already record whom they reached. A profile offer leaves out Members whose profile is complete when it goes out, and counts them as `already_complete` on the issue. |
| D12 | Earning the profile points | When the Member's own edit makes their profile complete, `ProfileOffers::completed()` runs in the same transaction. <br>• It gives the points of the open profile offer that reached them: `PointKind::Profile`, with `offer_issue_id`. <br>• If several are open, the one that went out last gives them. <br>• **Once per Member, ever,** whichever offer: a unique index on the Member for that kind. Clearing a field and filling it in again earns nothing more. <br>• Nothing while loyalty is off. |
| D13 | Their expiry | **As earned points:** the programme's `expires_on` from the day earned. |
| D14 | Earning a boost | *Withdrawn with the boost (D24).* In `PointsLedger::settleOrder()`, **brought in line like the earning** (slice 6, P2): <br>• It applies to the earner's boosts whose days cover the order's business day and whose `min_spend` the order meets. <br>• The extra is `points`, or the order's earned points × (`multiplier` − 1), rounded down. <br>• It is recorded as `PointKind::Boost` with `pos_order_id` and `offer_issue_id`. <br>• A refund lowers it; a void takes it back. <br>• Nothing while loyalty is off, or for a Member deleted before the order (R15). |
| D15 | Two boosts open at once | *Withdrawn with the boost (D24).* **The one that gives the most points applies**, one boost per order. Ties go to the one that went out last. |
| D16 | `once_per_member` | *Withdrawn with the boost (D24).* The boost goes to the Member's first qualifying order that is not voided, when it settles. A later void frees it for the next order, never for an earlier one. |
| D17 | Sending | A points offer cannot be sent while loyalty is off (`CannotSendBroadcast`), at review or when it goes out. A Campaign's later Broadcast offers it only to Members new to the Campaign (slice 10b, D5), and `newToCampaign()` reads `offer_issue_id`. The offer is fixed once a Broadcast starts sending (10b, D7). |
| D18 | Results | `cdp_campaign_orders` is unchanged: an order is credited by the Voucher copy it used. <br>`cdp_campaign_results` adds `offer` and `members_reached`. For a profile offer it adds `already_complete`, `completed` (Members who earned its points) and `points_given`. |
| D19 | What points cost | The CDP values points at the programme's redemption rate as it is now, as Loyalty analytics does. A profile offer shows its completion rate and its cost per completion, not an ROI: it buys data, not sales. |
| D20 | Aiming at incomplete profiles | **A Segment fact, *Profile complete*** (yes or no). The warehouse loads a computed `profile_complete` flag, not the fields. A Prebuilt Segment, *Incomplete profile*, uses it. |
| D21 | The warehouse load | `offer_issues` (was `voucher_issues`) with `offer`, `already_complete` and the terms. Also `offer_members`, `point_entries.offer_issue_id`, and `members.profile_complete`. |
| D22 | The mobile app | Points history: the kind `profile`, with `offer_name` (the Offer Issue's source name). **`GET /members/{id}/offers`**: the Member's open points offers, each with its kind (`profile`), name, `points`, `starts_on`, `ends_on`, and `used` (the profile points earned). App only, like the account. Consumer contract v0.15. |
| D23 | Staff | The Campaign and Automation forms get an *Offer*: *None*, *Voucher* or *Points for a complete profile* (points and days). The review and the Broadcast's page show the offer. Results show what fits the offer (D18, D19). The Member's points history names the Campaign. |

## Pieces

| Piece | What |
|---|---|
| Migration (`customer`) | Rename `voucher_issues` to `offer_issues`, and its foreign keys. Add `offer`, the terms, `already_complete`, `offer_members`, `point_entries.offer_issue_id`, and the unique index for profile points. |
| Migration (`cdp`) | The offer fields on `campaigns`, `automations` and `automation_runs`. Rename the `voucher_issue_id` columns. |
| Customer API | `OfferIssue` (was `VoucherIssue`), `OfferMember`, `Member::isProfileComplete()`, `ProfileOffers`, `PointsLedger` (profile points), `PointKind` (+ `profile`). `AccountController`'s update calls `ProfileOffers`. |
| Outreach | `Outreach::giveOffer()` replaces `issueVoucher()`, called by `SendBroadcast` and `DeliverAutomationRun`. The review checks loyalty. |
| Consumer API | `PointsHistoryEntryResource`, `OffersController`, `OfferResource`. Re-export; 0.15.0. |
| Segments | `Fact::ProfileComplete`, the *Incomplete profile* Prebuilt Segment. |
| Staff | The Campaign and Automation requests and forms, the review, `CampaignResult` and the results pages, the Member's points history. |
| Warehouse | `source.py` (D21), the staging models, `int_cdp_outreach`, `cdp_campaign_orders`, `cdp_campaign_results`, `cdp_member_profile` (`profile_complete`), and their tests. |
| Seeders and fakes | A profile offer for Hungry House. `fake_mobile_app.py` lists the offers, completes the profile and earns the points once. |

## Docs

- **ADR-034:** point 3 is revised. A profile offer is credited with completions, not orders.
- Consumer contract **v0.15** (§3.6: the kinds, `offer_name`, the offers).
- `apps/cdp/CONTEXT.md`: *Offer*, *Offer Issue* (was *Voucher Issue*), *Profile Offer*, *Campaign*, *Automation*, *Segment fact*.
- `slices/10b-campaign-broadcasts.md` D5 and D7, and `11-campaign-roi.md`: notes that 13g widens them.
- `handoff.md`, `pr-readiness.md`.

## Verification

- **Pest:**
  - a profile offer reaches only incomplete profiles and counts the rest;
  - the Member's own edit that completes the profile earns the points once, from the offer that went out last; staff's edit earns nothing; clearing and filling in again earns nothing more; an offer past its days gives nothing;
  - a second Broadcast offers nothing new to a Member already reached;
  - a points offer cannot be sent while loyalty is off;
  - the points history shows `profile` with the Campaign's name, and `GET …/offers` lists the open offers;
  - the *Profile complete* fact;
  - `ContractTest`.
- **dbt:** unit tests for both order paths, for an order with both (the last outreach wins), and for a profile offer's completions. Every order is still credited once.
- **Scripts:** `fake_pos.py`, `fake_mobile_app.py`.
- **Browser (Hungry House, desktop and 390 px):** build a Segment of incomplete profiles, send a profile Campaign, and see its results.
- **Baseline:** the `apps/cdp` row with Pint, `types:check` and `lint:check`; `dbt build` for the CDP models.

## Offers with conditions, and ordering (2026-10-30)

The user asked how a Campaign whose offer has conditions would affect ordering, when the boost was removed (D24). A condition is judged in one of two places.

| | At checkout, before the bill is paid | After the order completes |
|---|---|---|
| For | An offer that changes what the customer pays: a Voucher, whose terms are a minimum spend, days, hours, outlets and order types | An offer that changes only what the order earns: the boost |
| What the order does | The app holds a Voucher, and the CDP checks its terms and picks the copy (13f). The order waits on the CDP. | Nothing at checkout. The CDP settles it from `OrderCompleted`, including late offline orders. |
| Offline | Not available (ADR-018: checkout calls are blocked offline) | Settled when the order arrives |
| What the customer sees | Whether it applies, before paying | Nothing at the counter; at most a points entry later |
| Refunds and voids | Group E gives back what was spent | Must take back what the condition gave, judged again on the order less refunds |
| Intent, for results | Using it shows the customer chose it | Nothing shows it. Orders that would have come anyway are credited (D24). |

**So:**
- **A condition that should change what customers do belongs on a Voucher,** checked at checkout. More Voucher terms are the way to add conditions; a condition on items (R8) waits on the backoffice's menu API.
- **A condition on what an order earns** needs the Member to opt in before ordering (activate it in the app), or holdout groups (group G), before its results mean anything. Neither is designed.
- **The order must carry what a condition tests.** Orders carry the amount collected, the outlet, the order type, the channel, the business day and the time completed. They do not carry items at completion.
- **Stacking needs a rule per condition:** whether a minimum spend counts before or after a Voucher's discount, and which outreach an order is credited to when two applied (ADR-034: the one that went out last).

## Not in this slice

- Points given with no action, and crediting orders that spend them: dropped (D5).
- Points boosts: removed (D24).
- Which lots each spend took (`point_lot_spends`): left to group E, whose refunds need it.
- Other actions that earn points, such as a referral or a first app order.
- Points offers shown in the mini program: its account endpoints are app only (group A, R1).
- The order carrying the message it came from (13f, option B).

## Result (2026-10-30)

**Built as designed, without the points boost (D24), and with the differences below.** The boost was built first, then removed before it was committed: the code, the columns, the pipeline and the docs. Dev data was repaired by hand, as nothing was released: Campaign 13 lost its offer, its two `boost` ledger entries became `adjust` entries (with the append-only triggers off for that one session), so balances stand, and the boost Offer Issues were deleted, with their rows in `raw_cdp`.

**Checked:**
- **Pest:** `apps/cdp` has 664 passing tests and 1 skipped (it was 653 and 1). Pint, `types:check` and `lint:check` are clean, and `ContractTest` matches the re-exported spec (0.15.0).
  - New: `tests/Feature/Loyalty/PointsOffersTest.php` (6 tests, one per point of the verification above, but the second Broadcast's); a profile Campaign in `CampaignsTest`, refused at review while loyalty is off and reaching only the new Member on its second Broadcast; the *Profile complete* fact in `SegmentFactsTest` and `RulesTest`; a profile offer's completion rate in `CampaignResultsTest`.
  - Changed: the Prebuilt Segments' counts and list order (11 Segments); the app-only and 404 loops include `/offers`; results take the value of a point.
- **dbt:** `dbt build --select tag:cdp` passes, PASS=137, also as of 2026-10-30. New unit tests: `cdp_outreach_joins_the_offer_and_sms_and_names_its_automation`, `cdp_campaign_orders_credit_the_outreach_that_went_out_last` and `cdp_campaign_results_count_profile_completions`; the data test that each day's points columns add up to the change in outstanding, so a new ledger kind cannot go uncounted. `data-pipeline`'s `test_cdp_source.py` passes (22), with the grants for `offer_issues`, `offer_members`, `point_entries.offer_issue_id` and `members.profile_complete`.
- **Scripts:** `fake_mobile_app.py` lists the seeded profile offer, completes its Member's profile, sees the `profile` entry with `offer_name`, then clears and fills in a field and earns nothing more. `fake_pos.py` and `fake_mini_program.py` still pass.
- **Browser (Hungry House, as the owner, desktop and 390 px; nothing wider than the screen):** the *Incomplete Profile* Prebuilt Segment (34 Members); a profile Campaign, 100 points for 30 days, sent now to it, with the offer on the review. Its Offer Issue reached 34. One reached Member's profile, completed through `SelfService` as the app does, earned 100 points from the Campaign's offer, the latest. Built as of 2026-10-30, the Campaign shows 1 completed of 34, 3%, MYR 1.00 of points and MYR 2.92 a completion, and its Broadcasts *Profiles completed*. After the removal, the Campaign and Automation forms offer None, Voucher or Points for a complete profile.

**Differences from the design:**
- **The seeder gives the offer through a seeded source**, as `VoucherSeeder` does, not through Campaign rows: `PointsOfferSeeder` reaches the Members with an incomplete profile that no open seeded offer of the same name has. The browser check made the Campaign.
- **`MemberOffer`**, a small value of an Offer Issue and whether the Member used it, is what `MemberOffers::open()` returns, so Scramble types `GET …/offers` from `MemberOfferResource`.
- **A profile Campaign's Broadcasts** show *Profiles completed* in place of *Sales* and *ROI*, so `broadcastResults.byBroadcast` carries `completed` too.
- **`ProgrammeTerms` may be used in `App\Campaigns`** (the arch test), for the value of a point (D19).
- **The Prebuilt Segment is named *Incomplete Profile*,** like the others' title case, in English only while translations are paused.

**For staging:** re-run both `data-pipeline/cdp/sql/loader_role*.sql` before the first load after this slice, or the load fails on the new tables and columns. `cdp-migrate` runs `segments:sync-prebuilt`, so the new Prebuilt Segment reaches each Tenant on the next `up`.

**Not done:** `sso_smoke.py` was not re-run; 13g touches none of its paths.

**Found, not 13g's:** the SMS composer still says "RM0 and the opt-out line are added to every message", left from before slice 9b.

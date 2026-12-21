# Slice 10 — Campaigns + Automations

**Outcome:**
- Staff with `campaigns.manage` send a Campaign to a Segment, now or at a future date and time. A Campaign issues a Voucher, sends an SMS, or both. When it sends, the Members it goes to are frozen as its Audience Snapshot.
- Staff set up Automations, which issue a Voucher and/or send an SMS to each Member when a trigger fires: joining, birthday, first visit, or lapsed.
- Lapsed is driven by each Member's own Visits: every Visit resets the day they would enter Lapsing, so a Member who comes back is never sent a win-back.
- Every marketing SMS (Broadcasts, Campaigns, Automations) keeps to the Tenant's quiet hours and a Tenant-wide frequency cap. Each Automation also has a cap of its own.

*Status: approved 2026-10-29, D8–D15 as proposed (the user: "lets go"); built 2026-10-29 (see Result).*

> **Changed by [slice 10b](10b-campaign-broadcasts.md) (2026-10-30):** a Campaign is now the offer (a name and an optional Voucher) and sends in any number of Broadcasts, each with its own Segment version, text and time. D8 (the pinned Segment version) and the status move to the Broadcast; D9's text is staff's own, frozen at a review before it is sent or scheduled; the template is only a starting text. The rest of this slice holds per Broadcast.

## Decisions (with the user, 2026-10-29)

| # | Question | Decision |
|---|---|---|
| D1 | Scheduling | **A Campaign is sent now, or at a future date and time** (Malaysian time). |
| D2 | The lapsed trigger | **Each Member's own rhythm, not a fixed N days.** It fires when the Member enters Lapsing, which is when they have been quiet for more than 2× their Usual Gap (Lifecycle Stage, slice 8 D3). **It is event-driven:** each Visit recomputes the Member's Usual Gap and the day they would lapse, so a Visit before that day cancels the lapse. |
| D3 | Usual Gap from 2 days visited (the user: "only applicable when > 1 visit") | **A Member with 2 days visited has a Usual Gap,** the one gap between them. Before this it needed 3. The lapsed trigger needs at least 2 days visited. **Segments change to match,** so a Member's Lifecycle Stage and the trigger always agree: the 14-day stand-in now applies only to a Member with one day visited. |
| D4 | Frequency caps | **Per Automation, plus a Tenant-wide cap.** Each Automation fires for a Member at most once in its own number of days. Across every marketing SMS (staff Broadcasts, Campaigns, Automations), a Member gets at most the Tenant's limit in its window. |
| D5 | Quiet hours | **Per Tenant,** with a default. Marketing SMS are not sent inside the window. |
| D6 | Voucher and SMS order | **The Voucher first.** It is in the Member's Wallet before the SMS that tells them about it arrives. |
| D7 | Holdout groups | **Dropped** (ADR-020, *Refinement*). Campaigns report direct attribution only (slice 11), and a Campaign sent without a holdout can never report incremental results. The user accepts that. |

## Decisions on the design (approved 2026-10-29)

| # | Question | Proposal |
|---|---|---|
| D8 | Which Segment version a scheduled Campaign uses | **The latest version when the Campaign is scheduled,** pinned on the Campaign, because that's the version staff reviewed. At the send, the Audience Snapshot is that version's Members as of the last Closed Day. If the Segment is edited afterwards, the Campaign page says a newer version exists. Staff can edit the Campaign to take the new version. |
| D9 | One way to reach a Segment | **The Campaign replaces *New Broadcast* (slice 9) and *Issue to a Segment* (slice 7).** A Campaign with only an SMS, sent now, is a slice 9 Broadcast; one with only a Voucher is a slice 7 issue. With one path, every outreach has an Audience Snapshot, which slice 11 attributes against. Past Broadcasts and Voucher Issues stay readable. Test sends move to the Campaign's SMS step. |
| D10 | Where quiet hours and the Tenant-wide cap are enforced | **At delivery, in the Customer API,** where consent is already checked (slice 9, D9). That's the last gate every marketing SMS passes, including retries, so no path can get around it. The Customer API holds the Tenant's **Messaging Rules** (quiet hours, cap), as it holds the loyalty programme. The CDP edits them through a seam. <ul><li>**Quiet hours:** a Delivery claimed inside the window is held until it ends, not skipped. Its job is released with a delay. Campaigns can't be scheduled inside the window. A send started inside it shows when it will go out.</li><li>**The cap:** a Delivery that would go over it is *skipped* with the reason `capped`, as one without consent is skipped with `no_consent`. Test sends and one-time codes don't count and are never capped.</li><li>**Defaults:** quiet from 22:00 to 09:00, and at most 1 marketing SMS per Member in 3 days.</li></ul> |
| D11 | Capped Members in a Campaign | **They still get the Voucher, just not the SMS.** The Voucher is in their Wallet either way (D6), and the cap is about messages. The Audience Snapshot records them like everyone else. Their Delivery shows `capped`. |
| D12 | How triggers reach Automations | **The Customer API records Member Moments,** and Automations read them. A Moment is one thing that happened to one Member: `joined`, `first_visit`, `birthday` or `lapsed`, on a business day. <ul><li>`joined` and `first_visit` are written **in the same transaction** as the sign-up or the order (an outbox), so none is lost or invented.</li><li>`birthday` and `lapsed` are written by a daily command just after midnight, Malaysian time. A Member born on 29 February has their birthday on 28 February in other years.</li><li>Each Moment is unique per Member, kind and day, so a rerun writes nothing twice.</li><li>Deleted Members get no Moments.</li></ul> |
| D13 | The rhythm behind `lapsed` | **`member_rhythms` in the Customer API,** one row per Member with a Visit: days visited, the last day visited, the Usual Gap, and `lapses_on`. `lapses_on` is the last day visited + 2 × the Usual Gap (held between 7 and 45 days, rounded to whole days) + 1, and is null under 2 days visited. `ApplyPosEvent` recomputes the row from that Member's distinct business dates whenever one of their orders is completed, voided or versioned, in the same transaction. **The same rule now lives in dbt and in PHP,** so a nightly check compares `member_rhythms` with the mart's `usual_gap_days` and logs the Members that differ. |
| D14 | When an Automation starts and stops | **It acts only on Moments after it is switched on.** Nothing is backfilled, so switching on a birthday Automation doesn't message every Member with a birthday this year. Pausing it skips the Moments in between, and they aren't replayed. Its trigger is fixed once it has fired; its Voucher, template and cap can change and apply from the next firing. **A Moment more than 2 days old is skipped and counted,** so a stopped worker doesn't send a stale birthday wish. |
| D15 | Two Moments on one day | **Each Automation decides on its own; the Tenant-wide cap settles clashes.** A customer who signs up at the POS makes `joined` and `first_visit` together. If both Automations send SMS, the first claimed is sent and the second is `capped` (with the default cap). Its Voucher is still issued (D11). The Automations page warns when two active Automations can fire on the same Visit. |

## Pieces

| Piece | What |
|---|---|
| Messaging Rules (`App\Customer\Messaging`, `genie_cdp_customer`) | `messaging_rules`: `tenant_id` (unique), `quiet_from`, `quiet_until` (times, Malaysian), `cap_messages`, `cap_days`. Defaults apply when there is no row. `MessagingRules` is the CDP's seam: `get()`, `save()`, `nextSendableAt(now)`. `DeliverSms` applies them when it claims (D10). `sms_deliveries` gains `skip_reason` (`no_consent`, `capped`). |
| Moments (`App\Customer\Moments`) | <ul><li>`member_rhythms` and `member_moments` (D12, D13).</li><li>`Rhythm`: the Usual Gap and `lapses_on` from a list of business dates. It is the PHP side of D13's rule.</li><li>`SignUpMember` writes `joined`. `ApplyPosEvent` recomputes the rhythm and writes `first_visit` when days visited goes from 0 to 1.</li><li>`moments:daily` (00:30, Malaysian time) writes `birthday` and `lapsed`. `rhythms:check` (after the nightly CDP refresh) compares against the mart.</li><li>`MemberMoments` is the CDP's seam: `after(kind, id, limit)` returns Moment IDs, Member IDs and days, never anything personal.</li></ul> |
| Usual Gap from 2 days (D3) | `int_cdp_member_gaps`: `count(*) >= 2`. `cdp_member_profile`'s 14-day stand-in applies only under 2 days visited. dbt unit tests for 2 days visited. `CONTEXT.md`'s *Usual Gap* and *Lifecycle Stage*, `01-product.md`'s S4 note, and the builder's "not known yet" hint change. The next Segment run records the Members whose stage moved as an exit and an entry (8c). |
| Campaigns (`App\Campaigns`, `genie_cdp`) | <ul><li>`campaigns`: `tenant_id`, name, `segment_id`, `segment_version_id` (D8), `voucher_id` (nullable, a Customer API ID), `sms_template_id` (nullable; at least one of the two), `send_at`, `status` (`scheduled`, `sending`, `sent`, `cancelled`, `failed`), `failure`, `facts_as_of`, `recipients`, who scheduled it, who cancelled it, and timestamps.</li><li>`campaign_audiences` (the Audience Snapshot): `campaign_id`, `member_id`, unique together. Written once at the send; a trigger refuses any change.</li><li>`campaigns:dispatch` (every minute) queues `SendCampaign` for each due Campaign. `SendCampaign` freezes the Snapshot, issues the Voucher to it (`VoucherWallets::issue`, keyed by the Campaign so a retry issues nothing twice), then hands it to `SmsDeliveries::broadcast` through a Broadcast row. Each step is idempotent, since the two databases can't share a transaction, and a retry resumes where it stopped. An ended Voucher, an archived Segment or template, no facts, or an empty Segment fails the Campaign with the reason, before anything is sent.</li></ul> |
| Automations (`App\Automations`, `genie_cdp`) | <ul><li>`automations`: `tenant_id`, name, `trigger`, `voucher_id` and/or `sms_template_id`, `cap_days`, `active_since` (null when paused), `moment_cursor`.</li><li>`automation_firings`: `automation_id`, `moment_id` (unique together), `member_id`, `fired_at`, and the `broadcast_id` and `voucher_issue_id` of its batch. A firing never changes.</li><li>`automations:run` (every 5 minutes) takes each active Automation's new Moments, drops the stale ones (D14) and the Members fired within `cap_days`, then for the batch issues the Voucher, then sends the SMS, as a Campaign does (D6).</li></ul> |
| Broadcasts and Voucher Issues | `broadcasts` gains `campaign_id` or `automation_id`, and `segment_id` and `segment_version_id` become nullable (an Automation has no Segment). `voucher_issues` likewise, with a unique `campaign_id`. Their pages link back to the Campaign or Automation. |
| Staff UI | <ul><li>**Campaigns** in the sidebar (`campaigns.manage`): a list by status; *New Campaign*: the Segment and its reach (8b's `tally()`), an optional Voucher, an optional SMS template with a test send, then *Send now* or a date and time, refused inside quiet hours; a Campaign page with the Snapshot's count, the Voucher counts, and the Delivery counts with `capped` and `no_consent`; edit and cancel while scheduled.</li><li>**Automations**: one card per Automation with its trigger, content, cap and the last 30 days' firings; create, edit, pause and resume; the warning of D15.</li><li>**Messaging settings** (`campaigns.manage`): quiet hours and the Tenant-wide cap.</li><li>*New Broadcast* and *Issue to a Segment* go (D9).</li><li>All in English, Malay and Chinese.</li></ul> |
| Permissions | `campaigns.manage` (exists). Choosing a Voucher or a template in a Campaign or an Automation needs nothing more. |

## Refinements found while designing

- **Why the trigger doesn't read the warehouse:** the marts are as of the last Closed Day. A Member who came back today would still be Lapsing in them and would get a win-back the day they returned. The rhythm in the Customer API is current to the last POS Event.
- **An order captured offline** arrives late and may move a Member's last day visited back in time. The rhythm is recomputed from business dates, so it ends up right. A `lapsed` Moment already written for that lapse stays, since it was true when written.
- **Members who joined today** are not in a Segment yet (slice 9), but Automations reach them: `joined` doesn't depend on the marts.
- **The birthday Automation reads the CDP's `members.birthday`,** as slice 8 settled, never the warehouse, which keeps only the month.

## Docs

- `01-product.md`: C1 (scheduling, D1; no codes yet), C6 (the triggers, D2, D12; the caps, D4), B4 (quiet hours, D5, D10), the S4 note (D3).
- `02-architecture.md`: Moments and Messaging Rules in the Customer API, and the Campaign and Automation commands.
- `apps/cdp/CONTEXT.md`: *Usual Gap* and *Lifecycle Stage* (D3), *Campaign*, *Automation* and *Audience Snapshot* updated, and new *Member Moment*, *Messaging Rules*, *Quiet Hours* and *Frequency Cap*.
- ADR-020: *Refinement*, no holdout groups (D7).
- ADR-028: quiet hours and the cap are enforced at delivery (D10).
- `04-slices.md` row 10, and `handoff.md`.

## Verification

- **Pest:**
  - `Rhythm` at 1, 2 and 3 days visited, two orders on one day, the 7- and 45-day clamps, and `lapses_on` at the boundary;
  - a Visit before `lapses_on` cancels the lapse; a void moves it back;
  - Moments written once, in the sign-up's or the order's transaction, and none for deleted Members; 29 February;
  - quiet hours hold a Delivery and release it at the end of the window, across midnight;
  - the cap skips with `capped` and never counts tests or codes;
  - a scheduled Campaign keeps its pinned version; the Snapshot is frozen and can't change;
  - the Voucher is issued before the SMS is queued; a `SendCampaign` retried after each step sends and issues nothing twice; each failure reason;
  - Automations ignore Moments from before they were switched on and while paused, skip stale Moments and capped Members, and never fire twice for one Moment;
  - permissions; Tenants never mix.
- **dbt:** unit tests for the Usual Gap with 2 days visited and the stand-in with 1.
- **Arch:** `App\Campaigns` and `App\Automations` reach the Customer API only through `VoucherWallets`, `SmsDeliveries`, `MemberMoments` and `MessagingRules`.
- **Browser (Playwright, Tenant 3):** schedule a Campaign with a Voucher and an SMS, edit it, cancel it, then send one now and see the Voucher in a Member's Wallet and the SMS on the Fake phone; set up a `joined` Automation and sign up a Member with the fake POS; set the quiet hours around now and see a Delivery held.
- **End to end:** the fake POS gives a Member two Visits 7 days apart; travel 15 days; `moments:daily` writes `lapsed`, and a lapse Automation sends a win-back. With a third Visit on day 14, it doesn't.

## Result (2026-10-29)

Built as designed, with these differences:

- **The seams.** `MessagingSettings` is the CDP's seam for the Messaging Rules. It does `rules()`, `save()` and `nextSendableAt(now)`, and returns a `MessagingRules` value, in place of `MessagingRules::get()`. `MemberMoments` reads `after(kind, cursor)` and `latestId(kind)`, plus `rhythms(memberIds)` for the check. It reads only Moments written at least 60 seconds ago (`SETTLE_SECONDS`), so a cursor never passes a Moment whose transaction commits after a later one's.
- **Quiet hours hold a Delivery with `held_until`.** `sms:release-held` (every minute) queues it again once the window ends. The design had the job released with a delay, which a 13-hour window would leave on the queue all night.
- **`moments:record`** (00:30 Malaysian time, with `--date`) is the design's `moments:daily`. It catches up two days, so one missed night writes nothing late.
- **`lapses_on` is the last day visited + floor(2 × the Usual Gap) + 1,** as dbt's Lifecycle Stage has it. The 7- and 45-day bounds apply to the gap.
- **Each Automation run keeps what it delivered.** `automation_runs` records the Moments read, the Members fired for, those left out as stale or capped, the Voucher and template at the time (a change applies from the next run, D14), its Voucher Issue, and a `failure` (for example, an ended Voucher). A firing links to its run, not to a Broadcast and a Voucher Issue of its own. A Broadcast has `campaign_id` or `automation_run_id`.
- **Voucher Issues name their source.** They have `source` (`segment` for slice 7's, `campaign`, `automation`), `source_name` (the name as it was), and an `issue_key` (`campaign:12`, `automation-run:40`), unique per Tenant. The key replaces a `campaign_id` column, and it makes a retried issue a no-op.
- **The cap windows are exclusive.** A Member fired for exactly `cap_days` ago fires again, so a yearly birthday is never capped by a 365-day cap of its own. In one batch, a second Moment for the same Member counts as capped when the Automation has a cap.
- **`rhythms:check` runs hourly** and checks each night's facts once (the cache keeps the as-of date it checked), since the nightly CDP build has no hook into the CDP. `--force` checks again.
- **Paths:** the Campaign test send is `POST /campaigns/test`, and Messaging settings are at `/messaging`, linked from the Campaigns page.
- **A new Automation is switched on when saved,** and its cursor starts at the latest Moment of its trigger.
- **Members the Customer API cannot send to.** A deleted Member's Delivery is skipped as having no consent. Before, `DeliverSms` read a phone that was gone. `SmsDeliveries::broadcast` leaves out an ID the Customer API has no Member for. The browser check found this: dev's marts were older than its Members, and one unknown ID failed the whole insert on its foreign key. Voucher issuing already left them out.

Checked:
- The CDP's suite: 532 pass, serially. Pint, `types:check` and `lint:check` are clean.
- `dbt build --select tag:cdp`: PASS=54.
- The `data-pipeline` pytest: the baseline (222 pass, the same 5 failures).
- In the browser, on Hungry House:
  - A Campaign scheduled for tomorrow was edited and cancelled.
  - A `joined` Automation fired for the two Members `fake_pos.py` signed up, and both SMS reached the Fake phone.
  - A Campaign with a Voucher and an SMS went to a Segment of the 7 recently joined Members:
    - 6 new Wallet copies, plus 1 Member skipped who still held one;
    - 5 SMS on the Fake phone;
    - 2 Members capped: the two the Automation had messaged, who still got the Voucher (D11).
  - With quiet hours set around now, a Campaign's 7 SMS were held, and the page named when they go out.
  - The Campaign page's empty states now read as never happening once a Campaign is cancelled or has failed, and the SMS line names the Voucher only when there is one.
- In Pest, end to end: two Visits 7 days apart, then `moments:record` on the following days, sends one win-back; a third Visit on day 14 means none.

## Not in this slice

- Holdout groups (D7).
- Member fields in templates, such as the Voucher's name (slice 9, D7).
- Voucher codes and issuing to one Member by hand (slice 7).
- Recurring Campaigns, and multi-step journeys.
- WhatsApp and email (slice 9, D3).
- Campaign ROI (slice 11).

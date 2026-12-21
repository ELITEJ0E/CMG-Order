# Slice 9 — Broadcasting

**Outcome:**
- Staff with `broadcasts.send` write an SMS template and send a Broadcast to a Segment now. It reaches the Segment's Members who have SMS consent at the moment of sending.
- Every message starts with `RM0` and ends with an opt-out line. A STOP reply withdraws the Member's SMS consent.
- Each recipient's delivery is tracked (queued, sent, delivered, failed), with the parts and the rate it cost, for Campaign ROI (slice 11).
- SMS goes through Genie's gateway accounts, with failover from one gateway to the next. The same gateways deliver the one-time codes of slice 13b.
- Moved up by the user on 2026-10-27, after 8b and before 8c, 14 and 7.

> **Changed by [slice 9b](09b-opt-out-page.md) (2026-10-30, [ADR-033](../../../../../adr/033-members-opt-out-on-a-cdp-page.md)):** SMS carry no opt-out line, and STOP replies are not handled: D5, D10 and D16 and D14's *Reply STOP* are superseded, and `StopReplies` is gone. A Member opts out on the CDP's opt-out page, which the mini program opens with their Member Token. Staff's text gets 149 characters.

## Decisions (with the user, 2026-10-27)

| # | Question | Decision |
|---|---|---|
| D1 | Whose accounts | **Genie's**, not each Tenant's. Genie re-bills messaging cost. |
| D2 | Providers | **More than one gateway per channel, with failover.** iSMS first. The second Malaysian gateway is not chosen yet: its adapter waits for the account, and a fake gateway stands in for tests. |
| D3 | Channels | **SMS only.** WhatsApp (templates written in the CDP and submitted to Meta, sent once approved) and email come in later slices. |
| D4 | Audience | **A Segment, sent now.** The Broadcast names the Segment's latest version and goes to its Members as of the last Closed Day who have SMS consent at the send. Scheduling, the frozen Audience Snapshot and Vouchers are slice 10's. |
| D5 | Opt-out | **Every SMS ends with an opt-out line** ("Reply STOP to opt out"), and a STOP reply through the gateway's inbound webhook withdraws SMS consent, with the source `stop_reply`. Needs a two-way number. |
| D6 | `RM0` | **Added by the CDP** to every Broadcast SMS, as Malaysian rules require of marketing SMS, and counted in its length. Staff cannot remove it. |
| D7 | Personalisation | **The brand only** (`{brand}`, the Tenant's name). No Member fields in slice 9. The outlet name waits for outlet names from POS (slice 8, D11; slice 7). |
| D8 | Cost | **Each delivery records its parts and the rate used.** No quiet hours and no cost estimate before sending in slice 9. |

## Decisions on the design (with the user, 2026-10-27)

| # | Question | Decision |
|---|---|---|
| D9 | Where delivery lives | **In the Customer API.** It holds the phone numbers and consent (ADR-025), so it resolves recipients, checks consent, talks to the gateways, stores each recipient's Delivery and handles the webhooks and STOP replies. The CDP's Broadcasting decides what to send and to which Segment, and hands the Customer API Member IDs and the text. Phone numbers never leave the Customer API, and when it becomes its own app the hand-over becomes an API call. `02-architecture.md` put sends in `genie_cdp`; that predates the split. A new ADR records this. |
| D10 | Which Tenant a STOP applies to | Genie's number is shared by every Tenant, and one phone can be a Member at several. **A STOP withdraws SMS consent at the Tenant whose Broadcast reached that phone last** (the user chose this over every recent sender, or every Tenant). A STOP from a phone no Broadcast reached changes nothing and is logged. |
| D11 | When failover happens | **Only before a gateway accepts the message:** a refusal, a timeout or a 5xx moves to the next gateway. Once one accepts, a later delivery failure is recorded and never resent elsewhere, so no Member gets the same message twice. A gateway that keeps failing is skipped for a few minutes (a circuit breaker). |
| D12 | Length | **One SMS part** (the user chose 1 over the proposed 3, to keep cost down), `RM0` and the opt-out line included: 153 characters when the text is ASCII, or 63 when it needs Unicode (Chinese, emoji), which are iSMS's limits for one credit (its `type` 1 and 2), stricter than GSM-7's 160 and UCS-2's 70. That leaves about 125 characters for an English or Malay text, and about 50 for a Chinese one. The editor shows what is left and the encoding as staff type, and refuses a longer text. *Changed by D15: English only for now, so always 153.* |
| D13 | Test send | **Staff can send a test to their own phone** before the Broadcast. It is marked as a test, costs like any delivery, and is limited to 5 an hour per user. |
| D14 | Until there is an iSMS account (the user, 2026-10-27) | **A fake gateway stands in,** the default in dev: each send shows a toast in the CDP, and a dev-only *Fake phone* screen lists the messages it received, with a *Reply STOP* button that goes through the same inbound path as a real reply. The iSMS adapter is built from its documentation (`sms-api-documentation.php`) and tested against faked HTTP only. |
| D15 | Language (the user, 2026-10-27, after the build: "For SMS just do English language for now") | **Broadcast SMS are English only for now:** printable ASCII. A template with Chinese, emoji, accented letters or curly quotes is refused with those characters listed, and a brand name that is not English cannot fill `{brand}`. Sending and testing check the composed text again, since the Tenant's name may change. The Chinese opt-out line is gone. `SmsText` and the gateways keep Unicode (iSMS `type` 2) for when Chinese comes back; `broadcasts.encoding` stays. The staff UI stays in English, Malay and Chinese. |
| D16 | Opt-out word (the user, 2026-10-27: "use STOP for bm, en, cn") | **STOP is the only word that opts out,** for English, Malay and Chinese speakers alike, so one instruction fits every Member. BERHENTI and 退订, which the build first accepted, change nothing. |

## Pieces

| Piece | What |
|---|---|
| Gateways (`App\Customer\Messaging`) | <ul><li>`SmsGateway`: `send(SmsText, phones by key)` returns an `SmsOutcome` per key (accepted with the provider's message ID, or refused with why), or throws `GatewayUnavailable` when the gateway took nothing. `IsmsGateway` (built from the documentation, D14) and `FakeSmsGateway` (dev and tests: accepts everything and keeps the messages for the Fake phone; refused in production).</li><li>`SmsGateways`: the ordered chain from `SMS_GATEWAYS`, with failover and the circuit breaker (D11). A request is at most 50 numbers, iSMS's limit, so a failover never resends an accepted number.</li><li>`App\Messaging\SmsText` (shared with Broadcasting): the encoding (ASCII or Unicode), the length in UTF-16 units, and the parts.</li></ul> |
| Deliveries (`genie_cdp_customer`) | <ul><li>`sms_messages`: each text once, with `broadcast_id` (the CDP's ID, unique, no foreign key across databases) or `test_by` (a test's staff user, D13), and its encoding.</li><li>`sms_deliveries`: one per recipient: `member_id` (null for a test, which keeps only the masked number it went to, `sent_to`), `status` (queued, sending, sent, delivered, failed, skipped), `gateway`, `provider_message_id`, `failure`, `parts`, `rate` (sen per part), a timestamp for each status. Unique on `(sms_message_id, member_id)`.</li><li>`SmsDeliveries`, the Customer API's one class for Broadcasting: `broadcast(broadcastId, text, memberIds)` records a queued row per Member and queues `DeliverSms` jobs of 50 on the `customer` queue, and does nothing the second time for the same Broadcast; `test(phone, text, userId)` sends now, 5 an hour per user, and throws `TooManyTests` or `TestNotSent`; `summaries(broadcastIds)` gives the counts per status and the cost.</li><li>`DeliverSms` claims its queued rows in a transaction, reads each Member's phone and **current** SMS consent, skips those without it, and records each outcome. When no gateway takes the batch, the rows go back to queued and the job retries (30 s to 1 h, 6 tries), then fails them.</li></ul> |
| Delivery reports and replies | <ul><li>`GET /webhooks/sms/isms/status?token=…&trx_id=…&dn_status=…` (`routes/webhooks.php`, no session or service token, throttled): `DELIVERED` and `UNDELIVERED` update the Delivery through `DeliveryReports`, which never moves one backwards. A wrong or missing token is a 404.</li><li>`StopReplies::receive(phone, text)`: `STOP` (trimmed, any case; the one word in every language, D16) withdraws SMS consent per D10, as a `MemberConsent` row with source `stop_reply`. No gateway calls it yet (iSMS has no inbound SMS in Malaysia); the Fake phone does.</li></ul> |
| OTP | `SmsOtpSender` implements `OtpSender` (slice 13b) through the same chain, without `RM0`, the opt-out line or a consent check: a code is not marketing. It is the production binding; `LogOtpSender` stays for dev. A code no gateway takes is a 503 `service_unavailable`. |
| Templates (`genie_cdp`, `App\Broadcasting`) | `sms_templates`: `tenant_id`, name (unique per Tenant among those not archived, whatever the case), body, `archived_at`, the creating user, timestamps. The body may use `{brand}` only, and must fit one part once `BroadcastText` has added `RM0` and the opt-out line. |
| Broadcasts (`genie_cdp`) | `broadcasts`: `tenant_id`, `segment_id`, `segment_version_id`, `sms_template_id`, `text` (the final text, frozen at send), `encoding`, `facts_as_of`, `recipients` (Members in the Segment), `sent_by`, `sent_at`. A trigger refuses any update or delete (U2). |
| Sending | `SendBroadcast`: composes the text (refusing one that no longer fits), takes the Segment's latest version and its `memberIds()` as of the last Closed Day (8b), and records the Broadcast and hands the IDs to `SmsDeliveries::broadcast()` in one transaction. Refuses with no facts or an empty Segment. |
| Staff UI | <ul><li>**Broadcasts** in the sidebar, with `broadcasts.send`; *SMS templates* from the Broadcasts page.</li><li>**Templates:** list, create, edit, archive; the editor shows the message as sent, the characters left, and any character an English SMS cannot hold (D12, D15), counted the server's way (`sms.ts`).</li><li>**New Broadcast:** choose a Segment and see its Members and SMS reach (8b's `tally()`), choose a template, send a test (D13), then confirm and send.</li><li>**Broadcast page:** the text, the Segment and version, who sent it and when, and the delivery counts and cost, polled while any are queued.</li><li>**Toasts** (`flash.toast`, vue-sonner's `Toaster` in `CdpLayout`) for a sent test or Broadcast, with *Open Fake phone* while the fake gateway stands in (D14).</li><li>**Fake phone** (`/dev/fake-phone`, dev only, D14): the fake gateway's messages for the Tenant, by phone, and *Reply STOP*.</li></ul> |
| Permissions | `broadcasts.send` (exists; Admin and Marketer). Segments are chosen with it alone, without `segments.build`. |
| Config | `cdp.sms`: `SMS_GATEWAYS` (default `fake`), iSMS's URL, username, password, sender ID, rate (sen) and webhook token, and the fake gateway's rate. The opt-out lines are constants in `BroadcastText`. |

## Refinements found while designing

- **iSMS, from its documentation (2026-10-27):** the JSON API (`isms_send_json.php`) takes up to 50 numbers a request, each with its own result (`code`, `sms_id`); `2000` means the telco accepted it. Requests come only from whitelisted server IPs (`-1003`). Delivery reports are a GET to a URL set in the account, with `msisdn`, `trx_id` and `dn_status` (`DELIVERED`, `UNDELIVERED`, `PENDING`, `ACCEPTED`/`SENT`) and no signature, so the URL carries a secret token. A Malaysian sender ID must be registered first.
- **iSMS documents no inbound SMS in Malaysia.** Its reply feature is a link to a web form, "not available for Malaysia". The STOP path (D5) is built provider-neutral, and exercised by the fake phone (D14). **Before the first real Broadcast,** iSMS or the second gateway must confirm a two-way number that forwards replies, or the opt-out line becomes a link (ADR-023 needs a working opt-out).
- **Failover is per request, not per number:** a whole request that fails (transport, a 5xx, or account codes such as `-1000`–`-1004`) moves its batch to the next gateway; a number the gateway refuses on its own (`-1008`, an invalid number) is a failed Delivery, not a failover.

- **8b's reach is a day old; the send is not.** `tally()` counts consent in the marts, as of the last Closed Day. The Broadcast page shows it as an estimate; the delivery counts are exact, because each job checks consent at send.
- **Members who joined today are not in a Segment yet:** Segments read the marts. They get the next Broadcast.
- **The language of the opt-out line** follows the template's text: Chinese text gets a Chinese line, otherwise English and Malay. Every line contains `STOP`. *Changed by D15: English only, so the line is always "Reply STOP to opt out". STOP is the one opt-out word in every language (D16).*

## Docs

- `01-product.md`: B1–B5 notes (SMS only first, D3; send now, D4; `RM0`, D6).
- `02-architecture.md`: sends and delivery events in the Customer API (D9); the `queue:broadcast` worker becomes the `customer` queue's `DeliverSms` jobs.
- `apps/cdp/CONTEXT.md`: *Broadcast* updated, *SMS Template*, *Delivery*, *Opt-out*.
- ADR-023: opt-out by STOP reply is built.
- A new ADR: delivery belongs to the Customer API (D9).

## Verification

- **Pest:** the encoding and the one-part limit at 153 ASCII and 63 Unicode characters; `RM0` and the opt-out line always present and counted; failover on a refusal, a timeout and a 5xx, never after acceptance; the circuit breaker; a Member who withdrew consent after the Segment was built is skipped; a retried job sends nothing twice; delivery reports update the status; STOP withdraws consent at the latest sender's Tenant only (D10) and is idempotent; OTPs go through the chain without `RM0`; permissions (403 without `broadcasts.send`); Tenants never mix.
- **Arch:** the gateways are used only in `App\Customer`; `App\Broadcasting` reaches the Customer API only through `SmsDeliveries`.
- **Browser (Playwright, Tenant 3):** write a template in English and one in Chinese and watch the characters left and the encoding change; send a test; send a Broadcast to a Prebuilt Segment through the fake gateway, with its toast; see the messages on the Fake phone; reply STOP there and see the Member's SMS consent withdrawn on their profile.
- **iSMS (manual, once the account exists):** one real send to a staff phone, its delivery report, and a STOP reply.

## Not in this slice

- WhatsApp and email (D3). Push notifications (K6): built in [slice 9c](./09c-push.md), which also replaces this slice's typed test phone (D13) with Test Accounts.
- Scheduling and quiet hours (B4), the Audience Snapshot and Vouchers (slice 10).
- Member fields in templates (D7) and outlet names.
- The second SMS gateway's adapter, until its account exists (D2).
- Loading deliveries into the warehouse for ROI (slice 11).

## Result (2026-10-27)

**Built on `feature/cdp`,** as designed, with D14: there is no iSMS account yet, so a fake gateway is the dev default, each send shows a toast, and a dev-only *Fake phone* screen shows the messages and replies STOP.

### What was built

- **Shared (`app/Messaging`):** `SmsText` and `SmsEncoding` (D12's counting), and `FakePhone::available()` (the fake gateway is configured, not in production).
- **The Customer API (`app/Customer/Messaging`):**
  - Gateways: `SmsGateway`, `SmsOutcome`, `GatewayUnavailable`, `IsmsGateway`, `FakeSmsGateway`, and the chain `SmsGateways` (failover, a circuit breaker of 3 failures for 5 minutes, at most 50 numbers a request), bound from `cdp.sms` in `AppServiceProvider`.
  - Deliveries: the tables `sms_messages` and `sms_deliveries`; `SmsDeliveries` (`broadcast`, `test`, `testPhone`, `summaries`, `record`), `DeliverSms`, `DeliveryReports`, `StopReplies`, `TooManyTests` and `TestNotSent`.
  - `SmsOtpSender`, the production `OtpSender`.
  - HTTP: `IsmsDeliveryReportController` on `GET /webhooks/sms/isms/status` (`routes/webhooks.php`, throttled by `sms-webhooks`), and `FakePhoneController` on `/dev/fake-phone`.
  - `ConsentSource::StopReply` (`stop_reply`), shown on the Member's profile as "Replied STOP to an SMS". `MalaysianPhone::mask()` is shared by OTPs and test sends.
- **Broadcasting (`app/Broadcasting`):** the tables `sms_templates` and `broadcasts` (a trigger refuses changes to a Broadcast); `SmsTemplate`, `Broadcast`, `BroadcastText` (`RM0`, `{brand}`, the opt-out line), `SendBroadcast` and `CannotSendBroadcast`; `SmsTemplatesController`, `SaveSmsTemplateRequest`, `BroadcastsController` (list, new, audience, send, page, test) and `Composer` (what the pages need to count a text).
- **Staff UI:** *Broadcasts* and, in dev, *Fake phone* in the sidebar; `Broadcasts/Index`, `Create` and `Show`, `SmsTemplates/Index` and `Edit`, `Dev/FakePhone`; `components/broadcasts/SmsPreview.vue` and `DeliveryCounts.vue`; `sms.ts` counts a text as the server does. Toasts come from `flash.toast` through vue-sonner's `Toaster` in `CdpLayout`; `@genie/ui`'s `sonner` now exports `toast` too.
- **Arch:** `App\Broadcasting` reaches the Customer API only through `SmsDeliveries`, `TooManyTests` and `TestNotSent`, and only `App\Customer` (and the provider) touches `SmsGateway` and `SmsGateways`.
- **Config:** `SMS_GATEWAYS` (default `fake`), `ISMS_*` and `FAKE_SMS_RATE_SEN` in `config/cdp.php` and `.env.example`.

### Refinements found while building

1. **Each text is stored once,** in `sms_messages`, and each Delivery points to it. A test has a message too, marked with `test_by`, so tests and Broadcasts share one table without a Broadcast ID on tests.
2. **A `sending` status:** a job claims its rows (queued to sending) in a transaction before it calls a gateway, so a job that runs twice never sends twice. Pages count sending as queued. A worker that dies after a gateway accepted but before recording leaves its rows at sending; nothing sweeps them yet (a follow-up). *Since 2026-10-29, `sms:fail-stuck` (every 5 minutes) fails those claimed (`claimed_at`) over an hour ago, saying the gateway may or may not have sent them; they are not sent again.*
3. **iSMS's delivery reports are a GET, unsigned,** so the URL set in the account carries `token`; anything else is a 404. The adapter assumes the report's `trx_id` is the `sms_id` the send returned: confirm with iSMS when the account exists.
4. **No inbound webhook was built:** iSMS documents none for Malaysia. `StopReplies` takes a phone and a text from whichever gateway forwards replies; today only the Fake phone calls it. Before the first real Broadcast, iSMS or the second gateway must confirm a two-way number, or the opt-out line becomes a link (ADR-023).
5. **A STOP after only a test send changes nothing:** D10 looks for the latest *Broadcast* that reached the phone, and tests are not Broadcasts.
6. **The test send is synchronous,** so the toast can say whether a gateway took it. Broadcasting validates the staff user's phone through `SmsDeliveries::testPhone()`, since it may not use `MalaysianPhone` itself.
7. **The opt-out lines are constants** in `BroadcastText`, like `RM0`, not config: legal wording changes with a release.
8. **OTPs in production now go through the gateways** (`SmsOtpSender`); a code no gateway takes is a 503 `service_unavailable` to the mini program. Dev keeps `LogOtpSender`.
9. **`{brand}` is the Tenant's name in the CDP,** refreshed at each sign-in. A name that grows can push a saved template past one part, so sending and testing check the length again and refuse.
10. **The Customer API's queue is written inside the Broadcast's transaction,** so a failure there leaves no Broadcast claiming a send that never happened.
11. **The fake gateway never reports delivery,** so a dev Broadcast stays at *Sent*; *Delivered* comes only from a gateway's report (tested with iSMS's).
12. **The glossary's *Send* is now *Delivery*,** as the design's Docs list planned: the code, the tables and the pages say Delivery. `apps/cdp/CONTEXT.md` also gains *SMS Template* and *Opt-out*, and *Broadcast* no longer needs a Campaign.
13. **A toast fired while the layout is set up is lost after a redirect,** because the new page's `Toaster` is not listening yet. `CdpLayout` shows a page's toast once mounted, and each toast once (found in the browser).
14. **English only (D15), after the build:** `BroadcastText::nonEnglish()` lists the characters a template may not have, and `BroadcastText::refusal()` is the one check sending and testing share (English, one part). The Chinese opt-out line, the editor's encoding label and the Broadcast page's *Characters* field were removed. The browser run's *周末面食* template was archived in dev; 417 tests still pass, and the browser shows the refused characters with *Save* disabled.
15. **STOP only (D16):** `StopReplies` answers STOP alone; BERHENTI and 退订 change nothing.

### Verification

| Check | Result |
|---|---|
| `apps/cdp`: `php artisan test` | 417 pass (38 new: `GatewaysTest` 14, `DeliveriesTest` 9, `BroadcastsTest` 13, 2 arch rules; the OTP binding test now covers `SmsOtpSender`); Pint, `types:check`, `lint:check` (CDP and `@genie/ui`) and the build clean |
| `AppTest` | Every new string has an MS and a ZH entry (81 added) |
| Dev | `composer run migrate` creates `sms_templates` and `broadcasts` in `genie_cdp`, and `sms_messages` and `sms_deliveries` in `genie_cdp_customer` |
| iSMS | Faked HTTP only: the request body, type 1 and 2, per-number results, the request-level codes, 5xx, non-JSON and timeouts. No real send (D14) |

**Browser (Playwright, Tenant 3, `owner@genie.test`, through the running dev queue):**
- *Weekend noodles*, with *Insert {brand}*: "RM0 Hungry House: 20% off all noodles this weekend. Show this SMS at the counter. Reply STOP to opt out", 103 / 153, standard characters. *周末面食*: Unicode, 36 / 63, with the line 回复STOP退订; a longer Chinese text showed "10 characters over one SMS" and disabled *Save* (before D15; now a Chinese text is refused).
- *New Broadcast* gave each Prebuilt Segment's Members and SMS reach (Birthday This Month 7 / 7 … Single Outlet Loyalists 78 / 74). A test to 012-345 6789 showed the toast with the text and *Open Fake phone*.
- Sending to *Birthday This Month* redirected to the Broadcast with the toast "Broadcast sent to 7 Members."; the queue sent all 7 (cost RM0.56 at the fake 8 sen).
- The Fake phone listed the 8 phones; *Reply STOP* from a Member's phone showed "STOP received: SMS consent withdrawn.", and their profile shows SMS *Declined*, "Replied STOP to an SMS". STOP from the test phone changed nothing.
- In Chinese and Malay, the list and the new Broadcast page are translated. The console shows only the language switch's 409 full reloads.

The browser run's templates, its Broadcast and that one Member's withdrawn SMS consent are left in the dev database to look at.

### Follow-ups

- **When the iSMS account exists:** whitelist the server IP, register the sender ID, set the delivery report URL with its token, confirm `trx_id` and two-way replies, then one real send to a staff phone (the manual check above).
- The second gateway's adapter, when it is chosen (D2).
- ~~Sweep Deliveries left at *sending* by a dead worker.~~ Done 2026-10-29: `sms:fail-stuck`. Left at *sending*, one counted against the Member's frequency cap for ever.

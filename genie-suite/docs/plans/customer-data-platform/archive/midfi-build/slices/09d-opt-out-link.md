# Slice 9d — An opt-out link in every marketing SMS, and opting back in

**Outcome:**
- **Every marketing SMS ends with the Member's own link:** `RM0 {text}`, then a line `Opt out: {base}/o/{code}`. Opening it shows a page asking whether to opt out; one tap on *Opt out* opts the Member out of marketing on every channel at that Tenant, as the slice 9b page does, and says so.
- **The page has an *Opt in again* button.** It turns back on exactly the channels the opt-out turned off. After it, the page offers *Opt out* again, so the Member can change their mind either way.
- **POS sign-ups can now opt out.** Until now, a Member who used neither the mini program nor the app had no way to (slice 9b, *Still open*). This settles it before the first real Broadcast.
- The mini program's way in (`POST /o` with the Member Token) stays, and its page gains the same *Opt in again* button.

*Status: designed and built 2026-11-02 (see* Result*). The user asked for "a page just for opt-out & opt-in, click on the link -> opt-out from communication, with a opt-in button", then chose the link in every marketing SMS (D1) and an opt-in that undoes the opt-out (D5). The rest are proposed below. It supersedes ADR-033's "SMS carry no opt-out line" and its "Only the app can turn marketing back on" ([ADR-037](../../../../../adr/037-an-opt-out-link-in-every-marketing-sms.md)).*

## Decisions (with the user, 2026-11-02)

| # | Question | Decision |
|---|---|---|
| D1 | Where the link goes | **At the end of every marketing SMS:** Broadcasts, Automations, push's SMS fallback and tests. Not in sign-in codes, which are not marketing. Staff's text gets shorter by the link's length (D4). |
| D5 | What *Opt in again* turns on | **Exactly what the opt-out turned off.** It never grants a channel the Member did not agree to before, such as email for a POS sign-up who gave only SMS. |

## Decisions on the design (proposed)

| # | Question | Proposal |
|---|---|---|
| D2 | The code in the link | **One per Member, kept for good: 10 random characters from `[0-9A-Za-z]`** (about 59 bits), in a new `members.opt_out_code`, unique across every Tenant, since the link names no Tenant. The model sets it when a Member is created, and a migration fills it in for every Member already there. It never changes, so an SMS sent a year ago still works. It is not a sign-in: it can only opt the Member out or back in, which is all the page does. A Member Token (slice 9b) is far too long for an SMS and lasts 30 days (9b, D10). |
| D3 | Opening the link | **`GET /o/{code}` shows a page asking "Opt out of {Tenant}'s marketing messages?" with one *Opt out* button,** which posts `POST /o/{code}`, and the `POST` opts out. Messaging apps, phone carriers and virus scanners open links to preview or scan them, and some run the page's scripts, but they do not press its buttons, so they opt no one out. *Revised 2026-11-02 at the user's request: the page first submitted itself by script, which a scanner running scripts would have done too.* The page is the 9b page: a small Blade view, no sign-in, no session, no CSRF cookie (the code is the proof), throttled per IP, `noindex`, `no-store`, `Referrer-Policy: no-referrer`, the Tenant's name and nothing of the Member's. An unknown code gets 9b's "This link no longer works". |
| D4 | The link's address | **`{base}/o/{code}`, with `base` from `OPT_OUT_LINK_BASE`,** defaulting to `APP_URL`. A short domain gives staff more room: with `gnie.my`, the line is 30 characters and staff get 119; with `https://cdp.genie.com.my`, 47 and 102. Which domain is an operations choice, not this slice's. The editor and the server count the line from the same setting, so a template that fits is sent in one part. |
| D6 | Where the link is added | **In the Customer API, when each SMS is sent,** since the code lives with the Member in `genie_cdp_customer` (ADR-025). The Broadcast's stored text stays staff's text with `RM0`; the review shows it with the line and a sample code. The gateway interface takes a text per number instead of one text for all; iSMS's API already sends each number its own `msg` in one request, so there are no more requests and failover is unchanged. The link has a fixed length, so every number's text has the same parts and cost. |
| D7 | Opting back in | **`POST /o/{code}/opt-in`,** a button on the page, never on a `GET`. It grants each channel whose current consent is a withdrawal by the opt-out page, with the new source `opt_in_page` ("Opted back in on the opt-out page" on the profile). Withdrawals only ever record a change from granted, so those channels are exactly what an opt-out turned off. Pressing it twice changes nothing. A channel turned off some other way (in the app, at deletion) stays off. |
| D8 | The page after each step | After opting out: "You are opted out. {Tenant} will no longer send you marketing messages." and *Opt in again*. After opting in: "You are opted in again. {Tenant} may send you marketing messages." and *Opt out*. If the opt-in found nothing to turn on, it says "There was nothing to turn back on." and keeps *Opt out*. A deleted Member's link (slice 14) opts nothing out and shows the opted-out page, with no *Opt in again*: they have no consent to restore. |
| D9 | The mini program's way in | **Unchanged, plus the button.** After `POST /o` with a Member Token, the page carries the Member's code in the *Opt in again* form's action, never in the browser's address. |
| D10 | Text already written | **A scheduled Broadcast that no longer fits is refused when it is due,** with "The message no longer fits in one SMS. Shorten the template, then send.", as a Tenant's renamed brand is today (slice 9, D15). It is never sent in two parts and never without the link. The migration lists any scheduled Broadcast, template or active Automation's template that no longer fits, so staff can be told before. Sent Broadcasts keep their text. |
| D11 | Push | **No link.** A push reaches only an app user, who can opt out in the app. Its SMS fallback carries the link (D1). |

## Pieces

| Piece | What |
|---|---|
| `App\Messaging\OptOutLink` (new, shared) | `CODE_LENGTH`, `line(code)`, `length()`, `sample()`, from `OPT_OUT_LINK_BASE`. Shared by Broadcasting, which counts it, and the Customer API, which adds it, like `SmsText`. |
| `members.opt_out_code` (customer migration) | `char(10)`, unique, filled for every Member, then not null. Not granted to `cdp_loader`: it never reaches the warehouse. |
| `Member` | Sets `opt_out_code` on `creating`. |
| `BroadcastText` | `refusal()` and `problem()` count the link line; `withLink(SmsText, code)`. The length message says "With RM0 and the opt-out link". |
| `Composer::props()`, `sms.ts`, `types/cdp.ts` | `optOut` (the sample line) back in, so the editor counts and shows what the server sends. |
| `SmsGateway`, `SmsGateways`, `IsmsGateway`, `FakeSmsGateway` | `send()` takes `array<string, OutgoingSms>`, a phone and a text each. `SmsOtpSender` sends one. |
| `DeliverSms`, `SmsDeliveries::test()` | Add each Member's line to the text; a test goes to a Test Account, a Member, with their own link. |
| `ConsentSource::OptInPage` | `opt_in_page`, labelled on the profile. |
| `OptOuts` (new, `App\Customer\Members`) | `optOut(Member)` and `optIn(Member)`, the latter returning whether anything was turned on. Both through `SelfService::setConsent()`. |
| Routes | `GET /o/{code}`, `POST /o/{code}`, `POST /o/{code}/opt-in`, beside `GET|POST /o`, outside the `web` group, all `throttle:opt-out`. |
| `opt-out.blade.php` | The states of D8; the question and *Opt out* button of D3. |
| The Fake phone | Links in messages are clickable, so the whole loop can be tried on dev. |
| Consumer contract v0.18 | The page offers *Opt in again*; the SMS link exists. |

## Docs

- **ADR-037** (new): an opt-out link in every marketing SMS, and opting back in on the page. Supersedes ADR-033 §3's "no link for now" and its *Consequences* "POS sign-ups … still cannot" and "Only the app can turn marketing back on".
- `apps/cdp/CONTEXT.md`: *Opt-out* (the link, opting back in), *SMS Template* (the link line), *Consent* (`opt_in_page`).
- `slices/09b-opt-out-page.md`: a note that 9d builds D10 and the opt-in.
- `pr-readiness.md`: the POS gap closed; `OPT_OUT_LINK_BASE` for staging and production. `what-done-looks-like.md`: the opt-out row.
- Consumer contract v0.18.

## Verification

- **Pest:**
  - a new Member has a 10-character code; the migration fills every existing Member; codes are unique;
  - a delivered SMS is `RM0 {text}\nOpt out: {base}/o/{code}`, each Member with their own code, in one request; a test carries the Test Account's link; a sign-in code has no link;
  - staff's text that fits with the line is accepted, one character more is not, by the server and by `sms.ts` alike;
  - a due Broadcast that no longer fits is refused, not sent;
  - `GET /o/{code}` changes nothing and shows the *Opt out* button, with no script; `POST /o/{code}` withdraws every channel with `opt_out_page`; a second `POST` adds no rows;
  - `POST /o/{code}/opt-in` grants exactly the channels the opt-out withdrew, with `opt_in_page`; a channel withdrawn in the app stays off; twice adds no rows; with nothing to restore it says so;
  - an unknown code, and a deleted Member's, change nothing; the throttle applies; the Member Token page carries the opt-in form.
- **Browser (Tenant 3), headless, at 390 px:** send a Broadcast to a Segment, open the link from the Fake phone, see *opted out* and the profile's consent withdrawn; *Opt in again*, and the profile shows the channels back with "Opted back in on the opt-out page"; the editor's count with the line.

## Result (2026-11-02)

Built as designed, with these details:
- **The routes** are `GET /o/{code}`, `POST /o/{code}` and `POST /o/{code}/opt-in`, beside `GET|POST /o`, all outside the `web` group and under `throttle:opt-out`. The code is checked by the page, not the route, so a link cut short in an SMS gets "This link no longer works" rather than a bare 404.
- **`App\Customer\Members\OptOuts`** holds `named()`, `optOut()` and `optIn()`. `optIn()` reads each channel's current row and only then keeps the page's withdrawals: filtering before `MemberConsent::current()` would pick the latest *withdrawal* rather than the latest row.
- **The gateways** take `array<string, OutgoingSms>`. iSMS refuses a request mixing encodings, which it sets once a request; marketing is English only, so it never mixes.
- **A due Broadcast that no longer fits** is refused by `Outreach::checkFits()` before its Snapshot and offer, so no Voucher goes out without its SMS (D10).
- **The editor and the review** show the line with the sample code `Ab3xK9mQ2p`; the review says each Member gets their own link. The Fake phone makes links clickable.
- **`members.opt_out_code`** is `$hidden` on the model, so it goes only into the Member's own SMS.
- **Checks:** 767 Pest tests pass, 1 skipped (new: the link page, opting back in, codes and their migration, per-number texts, the editor's count, the listing migration, a due Broadcast refused). `types:check`, `lint:check` and the build are clean; Pint is clean on every file changed (it flags `OfferIssue.php`, untouched here). On dev, the migrations gave 57 Members 57 codes and listed nothing too long.
- **Browser, headless, at 390 px, as Hungry House's owner:** the template editor shows the line and counts it (83 / 153); a test SMS to the Test Account arrives on the Fake phone with its link; opening the link in a fresh browser and pressing *Opt out* opts out (the profile shows "Opted out on the opt-out page"), *Opt in again* restores the channels ("Opted back in on the opt-out page"); no sideways scroll, no console errors.

## Not in this slice

- Staff recording a withdrawal on request (still worth having for Members who call in).
- A short domain: an operations choice (D4).
- Malay and Chinese on the page, while translations are paused.

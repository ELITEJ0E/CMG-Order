# Slice 9b — The opt-out page, and no opt-out line in SMS (review-log group F)

**Outcome:**
- **A Member stops all marketing messages on a page in the CDP.** The page names the Tenant and says the Member will no longer get its marketing messages. The Member fills nothing in.
- **The mini program opens it in a new tab** for a signed-in Member and sends their Member Token. The CDP checks the token, and needs nothing else to know the Member. A link in each SMS can open the same page later, but it is not built now.
- **A marketing SMS is `RM0` and staff's text, and nothing else:** no "Reply STOP to opt out", and no link yet. Staff get 149 characters instead of 127.
- STOP replies are no longer handled. No gateway forwards them in Malaysia, so they never reached the CDP.

*Status: approved ("yes build it") and built on 2026-10-30; see* Result *below. The review log (group F, 2026-10-29) first chose an opt-out link in every SMS instead of STOP. On 2026-10-30 the user's decisions were, in order:*
- *They dropped both STOP and the link: "decide later; just drop the line".*
- *Asked where a Member would opt out, they chose the mini program, as "just a page that tells the user they will no longer be receiving marketing messages".*
- *"The page can be in CDP, so it works for both mini-program open new tab, and SMS link. but dont implement SMS link first".*
- *"If coming from mini-program, token validation is enough to identify the user".*

*It supersedes ADR-023 §4's "or by replying STOP" and slice 9's D5, D10 and D16 ([ADR-033](../../../../../adr/033-members-opt-out-on-a-cdp-page.md)).*

## Decisions (with the user, 2026-10-30)

| # | Question | Decision |
|---|---|---|
| D1 | What the SMS says | **`RM0 {text}`, nothing after it.** `RM0` stays, as Malaysian rules require of free marketing SMS (slice 9, D6). |
| D2 | Where a Member opts out | **On a page in the CDP**, opened by the mini program now and by an SMS link later. |
| D3 | What the page does | **It tells the Member they will no longer get marketing messages.** There is no form and no choice to make. |
| D4 | An SMS link | **Not now.** The page is built so that an SMS link can open it later (D10). |
| D5 | Who the Member is, from the mini program | **Their Member Token, checked by the CDP** (ADR-030). It is enough: the CDP signed it, and its `sub` is the Member. No stored opt-out token and no new consumer API call. |
| D6 | STOP replies | **Not handled.** `StopReplies` and the Fake phone's *Reply STOP* go. Past Consent rows with `stop_reply` keep their label on the Member's profile. |

## Decisions on the design (proposed)

| # | Question | Proposal |
|---|---|---|
| D7 | How the token reaches the page | **In the body of a `POST /o`, never in the URL.** The mini program shows "Stop marketing messages" while the customer is signed in, for example on the order-complete screen. A tap opens a new tab on a page of the Mini Program Backend's. That page submits a form at once, carrying the Member Token, to the CDP's `POST /o`. A URL would leave a token valid for 30 days in the browser's history and in server logs. The CDP checks the token's signature and expiry, and that its audience is one of the consumer API's clients. Then it withdraws and shows the page in the same response. The route takes no CSRF cookie, since the request comes from another site; the signed token is the proof. A customer who is not signed in sees no such link, because signing in would sign an unknown phone up. |
| D8 | What it withdraws | **Marketing on every channel (SMS, email, WhatsApp) at the Member's Tenant,** with the new source `opt_out_page`, shown on the profile as "Opted out on the opt-out page". Doing it again changes nothing and shows the same page. A deleted Member (slice 14) has no consent left, so the page still just says it is done. A missing, expired or foreign token gets "This link no longer works. Open it again from the mini program." Sign-in codes are not marketing and still arrive. |
| D9 | The page | A small Blade page with the Genie theme, not Inertia, so it loads fast on a phone and shares nothing with the staff app. English only while translations are paused. No sign-in; throttled per IP; `noindex`; `Referrer-Policy: no-referrer`. It shows the Tenant's name, and nothing of the Member's: no name, no phone. It lives in the CDP on the Customer API's side, as consent is kept in `genie_cdp_customer` (ADR-025). |
| D10 | The SMS link, when it comes | **It needs a token of its own.** A Member Token is far too long for an SMS, and lasts only 30 days. The likely shape is one short random token per Member that never expires, opened by `GET /o/{token}`. The page's own script would then send the `POST`, so a link preview opts no one out. The page and the withdrawal stay the same, so only the token and the SMS text are new. It is designed when it is built. |
| D11 | Text already written | **Every text gets shorter, so nothing stops fitting.** Sent Broadcasts keep the text they went out with (slice 10b, D11). The migration composes each scheduled Broadcast's text again from its `body`, without the line, so none goes out promising STOP. Templates and Automations need nothing: their text is composed when it is used. The editor's count says "With RM0" instead of "With RM0 and the opt-out line". |

## Still open (before the first real Broadcast)

*Since 2026-11-02, [slice 9d](./09d-opt-out-link.md) (ADR-037) builds D10, the link in every marketing SMS, and opting back in on the page; the first and third points below are settled.*

- **Members who never use the mini program or the app** (POS sign-ups) still have no way to opt out. The SMS link (D10) or staff recording a withdrawal on request (a change to ADR-023 §4) would close this.
- **Why it matters:** as understood here (to be confirmed by whoever owns the privacy notice), PDPA 2010 s.43 lets a person stop their data being used for direct marketing, and Malaysia's Content Code expects unsolicited commercial SMS to carry a working opt-out.
- **Opting back in from the mini program:** sign-in ignores consent for existing Members (ADR-030), so only the app can turn marketing back on.

`pr-readiness.md` lists the first under *Needed before production*, and `decisions-for-review.md` lists all three.

## Pieces

| Piece | What |
|---|---|
| `App\Customer\Members\OptOuts` (new) | `withdraw(Member)`: withdraws marketing consent on every channel in one transaction, and is idempotent. |
| `ConsentSource::OptOutPage` | `opt_out_page`, labelled on the Member's profile. |
| Public route | `POST /o` with `member_token`. It checks the token with the Member Token issuer's keys and withdraws. Throttled with `throttle:opt-out` (30 a minute per IP), no CSRF check, and the view `opt-out.blade.php`. |
| Consumer contract v0.12 | A new section: the opt-out page, its URL (`{CDP}/o`), the form the Mini Program Backend submits, and when to show the link. |
| `App\Broadcasting\BroadcastText` | `OPT_OUT` goes; `compose()` is `RM0 ` and the text. `problem()`'s length message drops "and the opt-out line". |
| `Composer::props()`, `sms.ts`, `types/cdp.ts` | `optOut` goes, so the editor counts what the server does. |
| STOP | `StopReplies` is deleted; `FakePhoneController::reply`, its route and the Fake phone's *Reply STOP* go. |
| Migration (`genie_cdp`) | Compose each scheduled Broadcast's `text` again from its `body`, while it is still scheduled. |
| Fake mini program | Submits the form with its Member Token, as the Mini Program Backend would. |
| Warehouse | None: consent changes reach it as before. |

## Docs

- **ADR-033** (new): Members opt out on a CDP page; SMS carry no opt-out line, and STOP is not handled. It supersedes ADR-023 §4's "or by replying STOP" and its first *Consequence*.
- Consumer contract v0.12.
- `slices/09-broadcasting.md`: a note that 9b supersedes D5, D10, D16 and the *Reply STOP* of D14.
- `apps/cdp/CONTEXT.md`: *Opt-out* (the page, and the app), *SMS Template* (no opt-out line), *Consent* (`opt_out_page`; `stop_reply` is historical).
- `01-product.md` B3, `handoff.md`, `pr-readiness.md`, `decisions-for-review.md` (group F, built as the page).

## Verification

- **Pest:**
  - a composed text is `RM0 ` and the text, and 149 characters of staff's text fit, 150 do not;
  - the migration composes a scheduled Broadcast's text again, and leaves a sent one untouched;
  - `POST /o` with a valid Member Token withdraws every channel with `opt_out_page`, at the Member's Tenant only, and shows the page;
  - a second `POST` changes nothing;
  - an expired, badly signed or missing token changes nothing and shows the "no longer works" page;
  - the throttle applies;
  - the Fake phone has no reply route.
- **Browser (Tenant 3):**
  - at 390 px, submit the form with a dev Member Token and see the page, and the Member's profile showing every channel withdrawn;
  - the template editor and the Broadcast review show the text without the line, counted against 149.

## Result (2026-10-30)

Built as designed, with these details:
- **The route is `GET|POST /o`**, registered beside `/.well-known/jwks.json`, outside the `web` group: no session, cookie or CSRF middleware at all. The token is read from the POST body only, so `GET /o?member_token=…` is the "no longer works" page too.
- **`MemberTokens::verify()`** checks the signature against the keys the CDP publishes (the current one and, while rotating, the previous one), expiry by the app's clock, `iss`, and that `aud` is a `ConsumerClient`. Either backend's token works.
- **The withdrawal is `SelfService::setConsent()`** with every channel `false` and `ConsentSource::OptOutPage`, so a repeat adds no rows. There is no `OptOuts` class.
- **The Fake phone** lost its replies: the fake gateway no longer keeps them, and the page no longer has `fromPhone`.
- **Translations:** the strings that went were removed from `ms.json` and `zh_CN.json`; the new ones have no Malay or Chinese (paused).
- **Checks:** 645 Pest tests pass, 1 skipped; Pint, `types:check`, `lint:check` and the build are clean. `fake_mini_program.py` gains the opt-out step and passes, and so does `fake_mobile_app.py`. The page was checked with curl against the running CDP; not yet in a browser.

## Not in this slice

- The link in SMS (D10).
- Staff recording a withdrawal on request.
- Opting back in outside the app.
- Malay and Chinese on the page, which wait for translations to resume.

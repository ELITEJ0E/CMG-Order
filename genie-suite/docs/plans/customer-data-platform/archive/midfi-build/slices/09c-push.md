# Slice 9c — Push: Broadcasts and Automations reach the mobile app

**Outcome:**
- **Staff choose the channel of each Broadcast:** SMS, push, or push with SMS for the Members push cannot reach. Automations choose the same way.
- **A push has a title and a body, and tapping it opens the offer:** the Voucher in the Wallet, or the profile to complete for a profile offer. With no offer it opens the app.
- **Push is a fourth consent Channel,** set by the Member in the mobile app only, and withdrawn on the opt-out page with every other channel.
- **The app registers each phone's push token** through the consumer API, and the CDP sends to Android through Firebase Cloud Messaging (FCM) and to iOS through FCM or Apple's APNs directly, whichever token the phone has.
- **Quiet hours and the frequency cap keep push as they keep SMS,** and Campaign results count push deliveries beside SMS.

*Status: built 2026-11-02 (see Result). Group H of the review log (R10, K6). Group G, holdouts, is skipped by the user (2026-11-02), so this follows group E. The proposed decisions D5–D19 were approved with "go".*

## Decisions (with the user, 2026-11-02)

| # | Question | Decision |
|---|---|---|
| D1 | Who sends | **The CDP, through FCM.** The Mobile App Backend only registers tokens. *Widened by D21: APNs too.* |
| D2 | Consent | **Its own Channel, `push`, set by the app.** POS and the mini program never record it. The opt-out page withdraws it with the rest. |
| D3 | Channel per Broadcast | **Staff pick per Broadcast:** SMS, push, or push with SMS fallback. Automations pick the same way. |
| D4 | Content | **A title and a body; tapping opens the offer.** |
| D6 | Whose Firebase project (the user, 2026-11-02: "mobile app backend will send me") | **The Mobile App Backend's team provides the Firebase project and its service account;** the CDP keeps them in config and sends with them. If each Tenant turns out to have its own app, the credentials move onto the Tenant. |
| D11 | Push with SMS fallback (the user, 2026-11-02: "if entitlement has no mobile app, that can be also the reason SMS is sent") | **SMS stands in when push cannot reach the Member, and a Tenant without the `mobile_app` entitlement is one such case:** every Member then gets the SMS. The rest of D11 below stands. |
| D20 | Stale devices (the user, 2026-11-02: "devices that havent heard from after 60 days will have their push token set to inactive"; "user logging in will send the token, that will be update. we can have a weekly scheduler to mark inactive token if their last active date was 60 days or longer") | **The app sends the token each time the Member signs in,** and when FCM or Apple gives it a new one, and **in the background once a month** (the user: "background update once a month is fine"). Each send moves the device's `last_active_at` and makes it active again. **A weekly job sets inactive every device whose `last_active_at` is 60 days old or more**, as `stale`; it is not deleted, and gets no push. The send reads only the flag, so a device can be sent to for up to a week past its 60 days. The consumer contract asks this of the app. |
| D21 | Android and iOS (the user, 2026-11-02: "Please consider both FCM & APN, android and ios") | **Both providers, chosen by the token.** An Android phone has an FCM token, sent through FCM. An iPhone has either an FCM token, if the app uses Firebase's SDK on iOS (FCM then hands it to APNs), or a raw APNs device token, sent to APNs directly. The registration says which (`provider`), so the CDP works whichever way the app team builds iOS. |
| D16 | Test sends (the user, 2026-11-02: "there can be a test account for testing all the messaging channels") | **Test accounts:** Members staff mark as test accounts, in Messaging settings, for every channel. A test send goes to them on each channel the Broadcast uses. See D16 below. |

## Decisions on the design (approved with "go", 2026-11-02)

| # | Question | Proposal |
|---|---|---|
| D5 | Where push lives | **In the Customer API**, beside SMS (slice 9, D9). It holds consent and the device tokens, so it resolves devices, checks consent at send and talks to FCM. Broadcasting hands it Member IDs and the message, as for SMS. Tokens never leave the Customer API. |
| D7 | Device tokens | **`PUT /members/{member}/devices/{device_id}`** with `platform` (`android` or `ios`), `provider` (`fcm` or `apns`; Android is always `fcm`), `token`, and for APNs, `environment` (`production` or `sandbox`: a token from a development build works only with Apple's sandbox). **`DELETE`** the same path on sign-out. App only, like the account. <br>• `push_devices` (`genie_cdp_customer`): `member_id`, `device_id`, `platform`, `provider`, `environment`, `token`, `last_active_at`, `inactive_at`, `inactive_reason` (`stale`, `rejected`, `signed_out`). <br>• Unique on the provider and token per Tenant: a phone that signs in as another Member moves to them. <br>• Registering again sets it active and moves `last_active_at` (D20). <br>• **Weekly, `push:inactivate-stale` sets inactive as `stale` each device whose `last_active_at` is 60 days old or more** (D20). Active means `inactive_at` is null, wherever devices are read. <br>• A token the provider rejects (FCM `UNREGISTERED`, an invalid token; APNs 410 `Unregistered`, 400 `BadDeviceToken`) is set inactive as `rejected` at once. <br>• Inactive rows stay, so the Member page shows the phone and why it gets no push. |
| D8 | Who can be pushed | **A Member with push consent and at least one active device.** The phone's own notification permission is the app's: it registers a token only when the phone allows notifications. A push goes to every active device of the Member, as one Delivery. |
| D9 | Which channels ask for push consent | **The app only** (D2). `Channel::Push` is added, but POS and mini program sign-ups write no push row, so those Members have no push consent until they give it in the app. The app's sign-up and `PUT /members/{id}/consent` take `push`. The mini program sending `push` is a `400 invalid_request`, as every validation error on the consumer API is. |
| D10 | Deliveries | **Their own tables, as SMS has:** `push_messages` (the Broadcast's title, body and link, once) and `push_deliveries` (one per Member: `status`, `skip_reason`, `devices`, `accepted`, `failure`, `fallback_sms`, a timestamp per status). <br>• Statuses: queued, sending, sent, failed, skipped. **Sent means a provider accepted it** for at least one device; neither FCM nor APNs tells the server of delivery, so there is no *delivered*. <br>• `DeliverPush` claims, checks consent and the Messaging Rules, and sends, as `DeliverSms` does. <br>• A `FakePushGateway` (dev and tests, refused in production) an `FcmGateway` (HTTP v1) and an `ApnsGateway` (HTTP/2), each built from its provider's documentation and tested against faked HTTP. |
| D11 | Push with SMS fallback (refined with the user above) | **Decided per Member when their push Delivery runs.** SMS is queued for a Member when push cannot reach them: <br>• the Tenant has no `mobile_app` entitlement (skipped with `no_mobile_app`; the Customer API reads it from `TenantDirectory`, as `RequireMobileAppEntitlement` does); <br>• no push consent, or no active device (skipped with `no_consent` or `no_device`); <br>• or FCM refused every device (failed). <br>The SMS then passes its own checks: SMS consent, the cap, the quiet hours. A push FCM accepted never falls back, even if the phone is off. The Broadcast's SMS text is written and reviewed with the push, so the fallback sends what staff saw. |
| D12 | Failures | **No failover:** a token works with its own provider only. A batch is split by provider; a provider that does not take a request (a timeout, a 5xx, a 429, an auth error) has its devices retried with the SMS job's backoff, while the other provider's go out. A device the provider refuses on its own is that device's failure; the Delivery fails only when every device did. |
| D13 | Messaging Rules | **The quiet hours hold push as they hold SMS.** **The frequency cap counts every marketing message,** push and SMS together: a Member gets at most the cap's messages in its days, whatever the channel. Its label changes from *SMS* to *messages*. |
| D14 | Length and language | **Title up to 50 characters, body up to 150,** so both show whole on a lock screen. `{brand}` fills both. **Any language and emoji are allowed:** a push costs nothing by its characters, unlike SMS (slice 9, D15). No `RM0`, which is an SMS rule. |
| D15 | Where tapping leads | The message carries data the app reads (FCM's `data`, or custom keys beside APNs's `aps`): `genie_open` = `voucher` (with `voucher_id`), `profile` (a profile offer), or `home`, and `tenant_id`. The consumer contract documents it. The app shows the Voucher from its Wallet as it does today. |
| D16 | Test send (refined with the user above) | **A Tenant's test accounts:** Members that staff mark as test accounts in Messaging settings, found by phone number, typically staff's own Member accounts in the app. <br>• *Send test* sends the Broadcast or Automation to every test account, on each channel it uses: SMS to the phone, push to the account's devices. For push with SMS fallback, both go, so staff see each. <br>• Tests skip consent, the quiet hours and the cap, are marked as tests, and count in no results. Five an hour per user, as before. <br>• **This replaces the typed phone of slice 9's D13,** so there is one way to test every channel, email and WhatsApp included later. <br>• A test account with no device gets no push, and the result says so. |
| D17 | Reach before sending | The review shows **push reach** (push consent and a active device) beside SMS reach, and for push with fallback, how many would get SMS instead. The warehouse loads `push_devices` without tokens, and `cdp_member_profile` gains `consent_push` and `push_device`: an active device when the warehouse loaded (D20). The Segment fact *Consent* gains *Push*. |
| D18 | Cost | **A push costs nothing.** A fallback SMS costs what any SMS does, and counts in the Broadcast's messaging cost. |
| D19 | Results | The Broadcast page and Campaign results count deliveries by channel: push sent, failed, skipped, and SMS as today. `cdp_campaign_results` gains `push_sent`. The warehouse loads `push_deliveries`. Direct attribution is unchanged: an order is credited by the Voucher copy it used, whatever carried the message. |

## Pieces

| Piece | What |
|---|---|
| Consent (`App\Customer\Members`) | `Channel::Push`. `Channel::askedAt(SignUpOrigin)`: POS and the mini program ask for SMS, email and WhatsApp; the app for all four. `SignUpMember`, `ApplyPosEvent` and `TakesMemberSignUp` loop over it instead of `Channel::cases()`. The opt-out page and deletion keep every channel. |
| Devices (`App\Customer\Push`) | `push_devices`, `PushDevice`, `PushDevices::register()`, `signOut()`, `activeFor(memberIds)`; `push:inactivate-stale`, weekly (D20). |
| Gateways | `PushGateway`: `send(PushMessage, tokens by key)` returns a `PushOutcome` per key (accepted, rejected for good, or refused with why), or throws `GatewayUnavailable`. `PushGateways` routes each device to its provider's gateway. <br>• `FcmGateway`: HTTP v1, OAuth access token from the service account (a JWT signed with `firebase/php-jwt`, cached), one request per token, concurrently; Android gets `android.priority` high, iOS an `apns` block with `apns-push-type: alert`. <br>• `ApnsGateway`: HTTP/2 to `api.push.apple.com` or the sandbox, by the device's environment; token auth with the `.p8` key (an ES256 JWT, cached under an hour); `apns-topic` = the app's bundle ID; `aps.alert.title` and `body`, `sound` default. <br>• `FakePushGateway` for both, in dev and tests. |
| Deliveries | `push_messages`, `push_deliveries`, `PushDeliveries::broadcast()`, `test()`, `summaries()`; `DeliverPush`; `push:fail-stuck` and the held-release, as for SMS. |
| Test accounts | `test_accounts` (`genie_cdp_customer`): `member_id`, `added_by`, `added_at`; unique per Member. `SmsDeliveries::test()` and `PushDeliveries::test()` send to them. |
| Messaging Rules | `recentCounts()` counts sent and sending messages of both channels, under the same per-Member lock, so a push and an SMS claimed at once cannot both pass the cap. |
| Broadcasts (`genie_cdp`) | `broadcasts.channel` (`sms`, `push`, `push_or_sms`; null when only the offer goes out), `push_title`, `push_body`, frozen with the text once sending (`broadcasts_guard`). `Outreach::deliver()` hands each channel to its Customer API class. |
| Automations | `automations.channel`, `push_title`, `push_body`; each run's Broadcast copies them. `Outreach::sendAutomationSms()` becomes `sendAutomationMessage()`. |
| Staff UI | The Broadcast and Automation forms: *Channel* (*SMS*, *Push*, *Push, SMS if not*; the push choices only for a Tenant with the `mobile_app` entitlement, D11; a Broadcast whose Tenant loses it before sending goes by SMS, or skips everyone if it was push only), the push's title and body with what is left of each, and the SMS text when SMS may go. The review shows reach per channel. The Broadcast page counts deliveries per channel. The Member page shows push consent and how many devices. The Fake phone lists pushes too, with their link, and can reject a device's token to try the fallback. The Messaging Rules screen says *messages*, and lists the test accounts, with adding and removing one by phone (D16). |
| Consumer API | `PUT` and `DELETE /members/{member}/devices/{device_id}`; `push` in consent and in the app's sign-up; the push's data (D15). Consumer contract v0.17. |
| Config | `cdp.push`: `PUSH_GATEWAYS` (`fake` by default; `fcm,apns` in production), the Firebase project ID and service account, and APNs's key ID, team ID, `.p8` key and bundle ID, all from the Mobile App Backend's team (D6). |
| Warehouse | `raw_cdp.push_devices` (no token), `push_messages`, `push_deliveries`; `consent_push` and `push_device` on `cdp_member_profile`; push counts in `cdp_campaign_results`; the loader role's grants. |
| Fakes | `fake_mobile_app.py` registers a device, grants push, receives a Broadcast's push on the Fake phone, and signs out. |

## Docs

- `CONTEXT.md`: *Push*, *Push Device*; *Consent* and *Messaging Rules* updated.
- An ADR: push sent by the CDP through Genie's Firebase project, and the cap across channels.
- Consumer contract v0.17; `01-product.md` K6 and B1; `09-broadcasting.md` pointer; `decisions-for-review.md` R10 row *Built*; `pr-readiness.md`; `handoff.md`.

## Verification

- Pest: device registration and moving between Members; consent from each channel (POS and the mini program cannot grant push); delivery to several devices on both providers; a rejected token; the weekly job at 59 and 60 days, and signing in again making a device active; fallback for no consent, no device and every device refused; the cap across channels; quiet hours; the test send's limit; FCM's and APNs's requests and error mapping against faked HTTP, sandbox and production; the Broadcast guard.
- dbt and pytest for the new tables and columns; the contract test.
- `fake_mobile_app.py` end to end, and a browser check with Hungry House: a *Push, SMS if not* Broadcast to a Segment where some Members have the app and some do not, seen on the Fake phone and in the Broadcast's counts.

## Not in this slice

- Opens: the app reporting a tapped push, and an *opened* count.
- Rich push (images, buttons) and push templates.
- A real Firebase project, APNs key and the app's push setup: the fake stands in, as for iSMS.
- Push for one-time codes or service messages.

## Result (2026-11-02)

Built as designed, with these changes:
- **Validation errors are `400 invalid_request`** (D9, and a malformed device ID on the devices routes), as on the rest of the consumer API; `422` stays for business refusals.
- **The frequency cap's per-Member lock** (`MessageCap`) is taken by the SMS and the push job alike, so a push and an SMS claimed at once for one Member count each other.
- **A retried push claim** saved nothing on the second try: the claim's bulk update left the loaded Deliveries at their old status, so setting one back to queued was no change. The claimed models now sync to the rows (`DeliverPush::claim`).
- **The three push commands** (`push:release-held`, `push:fail-stuck`, `push:inactivate-stale`) are listed in `bootstrap/app.php` as well as scheduled; without that, the schedule runs a command that does not exist.
- **Test accounts:** at most ten a Tenant (`TestSends::MAX_ACCOUNTS`).

**Verification:**
- Pest: 699 pass and 1 skipped, the paused translation check (`--parallel`). New: `Messaging/PushTest.php` (devices and their moves, the mini program refused, the weekly job at 59 and 60 days, several devices on FCM and APNs with their data, each fallback reason, no `mobile_app`, the cap across channels, quiet hours and the held release, a provider down then failing on the last try with the SMS fallback, the test send, FCM's and APNs's requests against faked HTTP with real keys, test accounts, the Fake phone's reject); an end-to-end *push, or SMS* Broadcast and the push validation and entitlement guard in `CampaignsTest`; a *push, or SMS* Automation; the mini program's `consent.push` refused in `SignInTest`. Pint, `types:check`, `lint:check` clean.
- dbt `tag:cdp`: PASS=150. pytest: 232 pass; the 5 failures (EIOS and the HH reshape) fail the same at `HEAD` without this slice.
- `fake_mobile_app.py`: registers an Android phone (FCM) and an iPhone (APNs sandbox), is refused an Android APNs token, allows push, receives a test push on both phones with `genie_open` = `profile`, signs out the Android phone and gets the next on the iPhone only; the mini program gets `403 devices_app_only`. `fake_pos.py` and `fake_mini_program.py` pass unchanged.
- Browser, headless, as Hungry House's owner: Test Accounts added by phone; a Member's *Phones with the app* (active and signed out) and push consent; the Broadcast form's channels, push counters, `{brand}` and lock-screen preview, and a test send (*2 messages*: the SMS and the push); a *push, or SMS* Broadcast to *Weekly Regulars* (1 Member, no app): the review says *0 by push · 1 by SMS instead*, and the Broadcast page counts 1 skipped push and 1 SMS sent instead; the Fake phone's devices and pushes; an Automation by push. No console errors. Fixed on the way: the Fake phone showed `++60…`, the review's reach lost a space before *·*, and the push preview reused the fields' test hooks.

**To do before production:** the Firebase service account and the APNs key from the Mobile App Backend's team (D6), `PUSH_GATEWAYS=fcm,apns`, and one real push to each platform. Staging: run the migrations, and re-run the `cdp_loader` grants (`push_devices`, `push_messages`, `push_deliveries`).

## Later: a test send on the SMS Template page (2026-11-02)

The user asked for "test send at sms template page". The template editor now has the Broadcast form's *Send a test* panel (one shared `TestSendPanel.vue`): it sends the message as written, saved or not, by SMS to every Test Account, each with their own opt-out link (slice 9d), at `POST /sms-templates/test` for staff with `broadcasts.send`. It is checked as a saved template is, shares the 5-an-hour limit with the Broadcast form's tests, and saves nothing. Both test actions answer through `App\Campaigns\Http\TestSendReply`.

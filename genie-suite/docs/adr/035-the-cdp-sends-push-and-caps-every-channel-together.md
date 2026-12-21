# ADR-035: The CDP sends push itself, and one cap counts every channel

**Status:** Accepted. The user decided the approach on 2026-11-02. It is built in slice [9c](../plans/customer-data-platform/archive/midfi-build/slices/09c-push.md).

**Date:** 2026-11-02

**Extends:** ADR-033 (Members opt out on a CDP page) and slice 9's D9 (SMS is sent by the Customer API).

## Context

Broadcasts and Automations reached Members by SMS only. The mobile app can show notifications, and a push costs nothing, where an SMS costs about 8 sen. Push needs three things the CDP did not have: each phone's token, the Member's consent to push, and credentials for Firebase Cloud Messaging (FCM) and Apple Push Notification service (APNs). The Mobile App Backend already knows when a Member signs in on a phone. The mobile app is built by another team, which has not yet decided how iOS gets its token: through Firebase's SDK (an FCM token) or from Apple directly (an APNs token).

## Decision

1. **The CDP sends push itself, from the Customer API, beside SMS.** The Mobile App Backend only registers each phone's token (`PUT /members/{member}/devices/{device_id}`, consumer contract v0.17). The Customer API keeps tokens, checks consent and the Messaging Rules when the Delivery runs, and talks to the providers, so tokens never leave it and push follows the same rules as SMS.
2. **Both FCM and APNs, chosen by the token.** The registration says which provider issued the token. Android is always FCM; an iPhone may be either, so the CDP works whichever way the app team builds iOS. There is no failover: a token works with its own provider only.
3. **The credentials are the Mobile App Backend team's,** in the CDP's config: a Firebase service account, and an APNs `.p8` key with its team, key and bundle IDs. They are Genie's, not each Tenant's, while every Tenant uses one app. If Tenants get their own apps, the credentials move onto the Tenant.
4. **Push is its own consent Channel, asked by the app only.** POS and the mini program cannot record it. The opt-out page withdraws it with every other channel.
5. **The Frequency Cap counts every marketing message, push and SMS together,** under one per-Member lock, and the Quiet Hours hold push as they hold SMS. A Member's limit is on being contacted, not on one channel.
6. **A Broadcast picks SMS, push, or push with SMS for those push cannot reach,** decided per Member when their push Delivery runs. A Tenant without the `mobile_app` entitlement is one such case, so the fallback works for every Tenant.
7. **A phone not heard from for 60 days is set inactive by a weekly job,** not deleted. The app sends the token at sign-in, when it changes, and monthly in the background.

## Considered options

| Option | Why rejected |
|---|---|
| The Mobile App Backend sends push, the CDP hands it Member IDs and text | Two systems would apply consent, the cap and the quiet hours, and the CDP could not count deliveries or fall back to SMS. |
| FCM only, iOS through Firebase's SDK | Ties the app team's iOS build to Firebase. APNs directly is one more small gateway. |
| A cap per channel | A Member could get the cap's SMS and the cap's pushes, twice what staff set. |
| Delete stale devices | The Member page could no longer show why a phone gets no push. |
| A nightly staleness check | The user chose weekly: the sign-in and monthly sends keep active phones fresh, and a week past 60 days costs nothing. |

## Consequences

- Until the Mobile App Backend's team provides the credentials, `PUSH_GATEWAYS=fake` stands in, and production refuses it.
- A push a provider accepted counts as sent. Neither provider reports delivery, so there is no *delivered* for push, and a push to a phone that is off never falls back to SMS.
- A Member reached by push uses a slot of the cap an SMS would have used.
- Tests go to a Tenant's Test Accounts, on every channel a Broadcast uses, replacing the typed phone of slice 9.

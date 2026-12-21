# ADR-030: The CDP verifies a customer's phone and issues a Member Token; each app's backend keeps the session

**Status:** Accepted; amended by [ADR-031](031-points-to-cash-needs-no-code-of-its-own.md) (points-to-cash needs no code of its own); decision 3 changed on 2026-11-30: a token for the mini program lasts 12 hours (contract v0.22).

**Date:** 2026-10-28

**Amends:** slice 13a's D2 ("an OTP authorises one action, never a sign-in") and D14 (lookup and sign-up without an OTP)

## Context

Since slice 13a, the Mini Program Backend found a Member by the phone the customer typed, with no proof they owned it. Anyone who typed a phone saw that Member's first name and points, and could sign the number up with marketing consent that its owner never gave. Spending points needed a one-time code; nothing else did.

The Mini Program is a web page (H5) on no platform, so there is no platform login to lean on. The mobile app will come later, and its customers are the same Members. On 2026-10-28 the user chose for the customer to verify their phone with a one-time code, and to be remembered after it, with a JWT returned once the code is right.

## Decision

1. **Signing in is the customer proving their phone with a code.** The consumer API sends a code to a phone, and checks it. Lookup by phone without a code leaves the consumer API; POS keeps its own, where the cashier is the check.
2. **The right code signs a new phone up.** The sign-in request carries the outlet and the consent ticked under the privacy notice (ADR-023). They become a new Member's sign-up, and are ignored for an existing Member: default ticks applied at every sign-in would undo an Opt-out. `POST /members` leaves the consumer API.
3. **The CDP returns a Member Token: a JWT it signs** (ES256), saying "this phone was verified as this Member", for 12 hours when issued to the mini program and 30 days when issued to the app (30 days for both before 2026-11-30, contract v0.22): no longer than the backend keeps the customer signed in, as a token cannot be ended early:
   - its claims are `iss` (the CDP), `aud` (the service client that asked), `sub` (the `member_id`), `tenant_id`, `iat` and `exp`, and never the phone;
   - the CDP publishes its public keys at `/.well-known/jwks.json`, each with a `kid`, so any backend checks a token without calling the CDP, and keys can be rotated;
   - there are no refresh tokens and no revocation. A deleted Member's `member_id` is refused by the CDP anyway.
4. **The session is each app's backend's.** The Mini Program Backend keeps the token in an HttpOnly cookie, checks it on each request, and puts its `sub` on what it sends the CDP as `member_id`. The CDP's other calls stay service-to-service: it holds no session.
5. **The CDP records when a Member's phone was last verified,** by any code (signing in or spending points).
6. **For integration, codes can be read without a real phone:** locally, codes show on the Fake phone as well as in `otp.log`; and each environment may list test phones, each with a fixed code, which send nothing and are not rate limited. The CDP refuses to start in production with any test phone.

Spending points still needs a code each time (slice 13a D4).

## Considered options

| Option | Why rejected |
|---|---|
| Keep lookup by phone with no code | Shows a Member's name and points to anyone with their phone, and lets anyone consent for a phone they do not own. |
| A code on every order, no session | An SMS, and its cost, on every order. |
| Each backend signs its own token after the CDP verifies the phone | Works, but every app's backend would write the same signing; the user chose for the CDP to return the JWT. |
| A full sign-in server: the CDP, or a Keycloak realm for customers, with refresh tokens and revocation | Much more to build and secure. Keycloak has no SMS code and fits per-Tenant Members awkwardly. Worth it only when apps without a backend, other services, or "sign out everywhere" need it. |
| A separate sign-up call after the code, with a sign-up token | One more call and one more token, only to avoid sending consent with every sign-in. |

## Consequences

- **The CDP holds a private signing key** (`MEMBER_TOKEN_PRIVATE_KEY`, or `storage/member-token.key`, made by `php artisan member-tokens:key`). Losing it to an attacker lets them sign in as any Member, until the key is rotated.
- **A token cannot be ended early.** A recycled phone number's old token works until it expires; spending points still needs a code to the phone.
- **The mobile app signs in the same way,** through its backend, and finds the same Member.
- **Moving to a sign-in server later** keeps the phone verification: it becomes the code-sending step behind it.

## Related

- [ADR-029](029-mini-program-backend-owns-its-orders.md) (the Mini Program Backend owns its orders), [ADR-023](023-member-consent-defaults-to-yes.md) (consent ticked by default)
- The [consumer API contract](../plans/customer-data-platform/contracts/genie-mini-program-cdp.md), v0.5

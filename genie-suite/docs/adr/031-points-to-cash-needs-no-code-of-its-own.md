# ADR-031: Points-to-cash needs no code of its own: a signed-in Member's points are held in one call

**Status:** Accepted; its risk window shortened on 2026-11-30, as a mini program Member Token lasts 12 hours (contract v0.22).

**Date:** 2026-10-28

**Amends:** slice 13a's D4 ("every spend needs an OTP") and [ADR-030](030-cdp-issues-member-tokens.md) ("spending points still needs a code each time")

## Context

Slice 13a made every points-to-cash spend wait for a one-time code sent to the Member's phone. At the time the customer never signed in, so the code was the only proof that whoever spent the points owned the phone.

Since ADR-030 the customer signs in with a code, and the Mini Program Backend keeps their Member Token as its session. A second code for each spend cost an SMS, and a step at checkout, on every order that used points. On 2026-10-28 the user chose to drop it ("yes drop /points/otp").

## Decision

1. **`POST /points/otp` leaves the consumer API.** `POST /points/reservations` takes the spend itself, `{ member_id, order_id, outlet_id, amount_due, points, hold_until? }`, checks it, and holds the points on the order in one call.
2. **The Mini Program Backend vouches that the Member signed in,** as it does for earning: the `member_id` is its Member Token's `sub`. The CDP does not take the token on the call (ADR-030, decision 4).
3. **A code only signs in.** OTP challenges keep no payload, and their limits per phone and per device apply to Sign-in alone.

The rest of points-to-cash is unchanged: the hold on the order's ID, a new amount replacing the one held, the 2-hour hold or `hold_until`, release, and the order's `OrderCompleted` spending the points.

## Considered options

| Option | Why rejected |
|---|---|
| Keep a code for every spend | An SMS, and its cost, for every order that uses points, after the customer already proved their phone at sign-in. |
| Take the Member Token on the hold, so the CDP checks the sign-in itself | Each service call would carry two credentials. The Mini Program Backend already checks the token on every request, and is trusted with the `member_id` for earning. |
| No hold: list the points on `OrderCompleted`, spent at payment | Two orders opened together could both get a discount from the same points, driving the balance below zero. The discount has to be agreed before the bill is paid. |

## Consequences

- **Whoever holds a signed-in phone can spend its points** until the Member Token expires (12 hours for the mini program, 30 days for the app). A lost phone, or a shared one, is protected only by the phone's own lock.
- **A Member's points are as safe as the Mini Program Backend.** A bug or a breach there could spend any Member's points by `member_id`, as it could already credit earnings.
- One call fewer before payment, and no SMS for a spend.

## Related

- [ADR-030](030-cdp-issues-member-tokens.md) (Sign-in and the Member Token), [ADR-029](029-mini-program-backend-owns-its-orders.md) (the Mini Program Backend owns its orders)
- The [consumer API contract](../plans/customer-data-platform/contracts/genie-mini-program-cdp.md), v0.6

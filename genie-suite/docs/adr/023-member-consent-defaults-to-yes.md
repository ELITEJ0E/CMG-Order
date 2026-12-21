# ADR-023: Member consent defaults to yes, under a privacy notice

**Status:** Accepted; decision 1 changed for the mini program on 2026-12-03 (no boxes to untick).

**Date:** 2026-10-21

## Context

A Member signs up in two places: at a POS, and in the mini program. Slice 4 had the cashier ask the customer about each channel (SMS, email, WhatsApp) and record only the ones they agreed to. At a busy counter, few cashiers ask and few customers say yes, so most Members could never be messaged. The business wants loyalty sign-up and marketing to go together, with a clear way out.

## Decision

1. **Every channel defaults to yes at sign-up, on the POS and in the mini program.**
   - Both show a privacy notice under the phone field: the phone number is used for marketing, and the Member can opt out later.
   - The customer, or the cashier at their request, can untick a channel before submitting.
   - *Changed for the mini program 2026-12-03 (the user):* its checkout's Earn card has no boxes to untick ([the designers' card](../plans/full-suite/mp-checkout-earn-card.md)). The line under its phone field, "By entering your mobile number, you accept our Terms of Service", is the notice: the Business's Terms of Service covers the marketing. A new Member joins with every channel yes. A customer who doesn't want offers leaves the number out (decision 2), or stops them later on the CDP's opt-out page ("Stop marketing messages", ADR-033).
2. **Giving a phone number is optional.** It is what earns loyalty points. A customer who does not want marketing can leave it out, and the order is a Walk-in.
3. **The CDP records what it is sent; it never invents consent.**
   - The POS always sends a consent answer for every channel, defaulted to yes, online and offline.
   - A sign-up that arrives without consent records none, and that Member cannot be messaged.
   - ~~Email consent needs an email address, so the POS defaults email to yes only when one is entered.~~ Changed 2026-10-29 (review log, R4): consent covers the personal details the customer gives, so email may be yes with no address. Nothing is emailed until there is one.
4. **Opt-out is the Member's** (in the app, or by replying STOP). Staff still cannot change a Member's consent after sign-up.
   - *Superseded in part by [ADR-033](033-members-opt-out-on-a-cdp-page.md) (2026-10-30):* not by replying STOP, which nothing handles, but in the app or on the CDP's opt-out page, which the mini program opens.

## Considered options

| Option | Why rejected |
|---|---|
| Opt-in per channel, asked by the cashier (slice 4) | Rarely asked at a busy counter, so most Members end up unreachable |
| Default yes in the CDP when a sign-up has no consent | Consent the customer never saw, with no notice behind it |
| Confirmation on the customer's own phone (double opt-in) | A step most customers skip at the counter, and a message before consent is settled |

## Consequences

- Opt-out must work before the first campaign is sent: STOP handling and the app's consent screen are prerequisites for messaging.
  - *Built 2026-10-27 (CDP slice 9, [ADR-028](028-sms-delivery-in-the-customer-api.md)):* every Broadcast SMS ends with an opt-out line, and a STOP reply withdraws SMS Consent at the Tenant whose Broadcast reached that phone last, recorded with the source `stop_reply`. iSMS forwards no replies in Malaysia, so a two-way number must be confirmed with a gateway before the first real Broadcast, or the opt-out line becomes a link.
  - *Changed 2026-10-30 (CDP slice 9b, [ADR-033](033-members-opt-out-on-a-cdp-page.md)):* SMS carry no opt-out line and STOP is not handled. Members who use the mini program or the app opt out there; POS sign-ups who use neither have no way yet, which must be settled before the first real Broadcast.
- Each consent row still records where it came from (the outlet and the staff ID for POS), so a regulator's question about a Member can be answered.
- The wording of the privacy notice belongs to the product and legal team; the POS and the mini program show the same text.

## Related

- [ADR-018](018-cdp-data-ownership-and-flow.md), [ADR-022](022-cdp-personal-data-at-rest.md)
- Contract: [`genie-pos-cdp.md`](../plans/customer-data-platform/contracts/genie-pos-cdp.md) §3.2, §4.2

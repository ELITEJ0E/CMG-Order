# ADR-028: SMS delivery belongs to the Customer API

**Status:** Accepted

**Date:** 2026-10-27

**Amends:** [`02-architecture.md`](../plans/customer-data-platform/archive/midfi-build/02-architecture.md)'s `queue:broadcast` worker and sends in `genie_cdp`, which predate [ADR-025](025-cdp-customer-api.md)

## Context

Slice 9 sends Broadcasts by SMS to a Segment's Members (CDP slice 9, D1–D14). Sending needs each Member's phone number and their Consent at the moment of sending, and it writes a per-Member record of what became of the message.

ADR-025 split the CDP: the Customer API owns Members, their phones and Consent, in its own database, so it can become an app of its own later. The rest of the CDP (Segments, Broadcasting) reaches it only through named classes. The architecture written before the split had sends in `genie_cdp`, read by a `queue:broadcast` worker.

## Decision

1. **The Customer API delivers SMS** (`app/Customer/Messaging`, `genie_cdp_customer`): it talks to the gateways, resolves each Member's phone, checks their Consent when the job runs, stores one Delivery per Member, applies delivery reports and STOP replies, and sends one-time codes through the same gateways.
2. **Broadcasting decides what to send and to whom** (`app/Broadcasting`, `genie_cdp`): SMS Templates, the Broadcast (the text as sent, the Segment version, who sent it), and the Member IDs from the Segment. It hands the Customer API Member IDs and a text through `SmsDeliveries`, and reads back counts per status and the cost. It never sees a phone number.
3. **Gateways are Genie's accounts, behind an adapter, in order of preference with failover** (D1, D2, D11): a request moves to the next gateway only when no number in it was accepted, so no Member gets a message twice.
4. **Sending runs on the Customer API's own queue** (`customer`), as `DeliverSms` jobs of at most 50 numbers. There is no separate `queue:broadcast` worker.
5. **When the Customer API becomes its own app,** `SmsDeliveries` becomes an API call; nothing else in Broadcasting changes.

## Considered options

| Option | Why rejected |
|---|---|
| Sends in `genie_cdp`, as the architecture had them | Broadcasting would read phone numbers and Consent from the Customer API's database, breaking ADR-025's boundary, and a split would move personal data out with it. |
| Broadcasting sends, asking the Customer API for phones | Phone numbers would leave the Customer API on every send, and Consent would be read before the job runs rather than at it. |
| A messaging service of its own | One more app to run, for one channel; the Customer API already holds what sending needs. |

## Consequences

- **A Broadcast's state lives in two databases:** the Broadcast in `genie_cdp`, its Deliveries in `genie_cdp_customer`, joined by the Broadcast's ID with no foreign key. The Broadcast is written in the same transaction that hands the IDs over, so none claims a send that never happened.
- **Consent is exact at send, the reach shown before it is not:** the Segment's count comes from the warehouse, a day old; each job reads current Consent and skips Members without it.
- **The Customer API's queue carries marketing traffic** next to POS events. If Broadcasts ever slow POS events down, they move to a queue of their own on the same connection.
- **Slice 11 (Campaign ROI)** loads Deliveries, with their parts and rates, from the Customer API.

## Refinement (2026-10-29, slice 10 D10)

**Quiet hours and the Tenant-wide frequency cap are kept at delivery,** with consent. The Customer API holds each Tenant's Messaging Rules; `DeliverSms` holds a Delivery claimed inside the quiet hours until they end, and skips one that would exceed the cap with the reason `capped` (as `no_consent` for consent). Test sends and one-time codes are neither held nor capped, nor counted. Every marketing SMS, whatever sent it, passes this one gate.

## Related

- [ADR-023](023-member-consent-defaults-to-yes.md) (opt-out by STOP is built here), [ADR-025](025-cdp-customer-api.md)
- Design: [`slices/09-broadcasting.md`](../plans/customer-data-platform/archive/midfi-build/slices/09-broadcasting.md), D9

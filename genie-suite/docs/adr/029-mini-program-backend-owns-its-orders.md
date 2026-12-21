# ADR-029: The mini program's backend owns mini program orders; the CDP keeps only the customer

**Status:** Accepted

**Date:** 2026-10-28

**Supersedes:** [ADR-027](027-cdp-owns-mini-program-orders-for-now.md)

## Context

ADR-027 had the CDP's Customer API own mini program orders until POS could take them. In slices 13a and 13b the CDP served the menu, Dine-in Sessions, Takeaway and Pickups, priced every order, and took payments through a fake gateway.

The user redrew the boundary on 2026-10-28. The mini program's backend handles the menu, Dine-in Sessions and payment itself. The CDP serves it only the customer: who they are, and their points. The CDP records an order only once it is completed.

## Decision

1. **The mini program's backend owns mini program orders:** the menu, Dine-in Sessions, Takeaway, Pickups, pricing, checkouts and payments. The CDP keeps no order before it is completed.
2. **The consumer API is about the customer only:**
   - Member lookup and sign-up;
   - Points-to-cash, held against the mini program's order;
   - the mini program's order events.
3. **Points-to-cash is a points reservation on the mini program's order ID,** like any reservation:
   - The mini program's backend sends the order's ID, outlet and amount due with the spend. A one-time code to the Member's phone authorises it.
   - The CDP trusts the amount due, since it does no ordering. It checks only that the Member can spend the points: the programme, whole units, the minimum, their available points, and a discount of no more than the amount due.
   - The mini program's backend applies the discount to its own bill.
4. **A completed mini program order comes in as a POS Event** (`OrderCompleted`, then `OrderVoided` or `OrderRefunded`), the same events, schemas and inbox as the POS's:
   - its `producer` is `genie-mini-program`;
   - its channel is `mini_program`;
   - its order ID is a UUID;
   - its Member is given by `member_id`.

   It becomes a POS Order, on which the Member earns, and it confirms the points reservations it lists. Earning, tiers, Visits and the Member's history then work as they do for the POS.
5. **Each producer reports only its own orders:**
   - The POS API takes events only from `genie-pos`, and never with the channel `mini_program`.
   - The consumer API takes only `genie-mini-program`'s.
   - An event about an order the other producer reported fails, and is not retried.

## Considered options

| Option | Why rejected |
|---|---|
| Keep ADR-027: the CDP owns mini program orders | Ordering is the mini program backend's job. The CDP would keep building a menu, pricing and payments it does not own. |
| A synchronous "order completed" call on the consumer API | The event inbox already gives retries, one-time processing and the newest version winning, and voids and refunds need the same. |
| Points spent from the completed order alone, with no hold | The Member's points could be spent twice between the code and the order completing. |
| The CDP checks the bill itself | It does not have the bill. |

## Consequences

- **The CDP's ordering code goes:** the menu file, ordering settings, Dine-in Sessions, Checkouts, payments and the fake payment gateway.
- **The CDP sees nothing of an order until it is completed.** A counter payment earns as soon as the mini program's backend reports the order completed.
- **The warehouse still sees mini program orders only through the CDP's POS Orders,** as before.
- **If POS later processes mini program orders too,** only one of the two may report each order to the CDP, or it earns twice. Decision 5 makes that a failed event, not a silent double count.

## Related

- [ADR-018](018-cdp-data-ownership-and-flow.md) (owners), [ADR-025](025-cdp-customer-api.md) (the Customer API)
- The [consumer API contract](../plans/customer-data-platform/contracts/genie-mini-program-cdp.md), v0.4

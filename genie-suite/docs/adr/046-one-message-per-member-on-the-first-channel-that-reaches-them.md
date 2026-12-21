# ADR-046: One message per Member, on the first channel that reaches them

**Status:** Accepted (2026-11-30, the CDP prototype v1.1's Campaign module, slice K2)

**Replaces:** slice 9c's *push, or SMS* (D11), a Message Channel of its own that pushed first and sent the SMS to those the push could not reach.

The v1.1 prototype lets a Campaign choose any of WhatsApp, SMS and push, and says: "each member gets one message, on the first chosen channel that reaches them", in an order the Tenant sets once in Messaging Rules (*reach*: WhatsApp, SMS, push; *cost*: push, WhatsApp, SMS). *Push, or SMS* was one fixed pair of that rule. WhatsApp makes three channels and six orders, too many to name as channels.

## Decision

1. **A Broadcast names a set of channels; the Tenant's channel order decides which is tried first.** The order is a Messaging Rule, *reach* by default. It is read when the send starts and kept with that send, so changing it never reorders a send under way.
2. **Each Member gets at most one message.** All of the send's Members are queued on its first channel. A Member that channel cannot reach is handed to the next: no consent for it, no Mobile App or no active phone for push, a number not on WhatsApp, or every phone refusing a push. A Member the last channel cannot reach gets nothing.
3. **Who a channel reaches is decided as their message goes out,** not when the send starts. A message waiting out the quiet hours checks consent when it is sent, as SMS and push did (ADR-028, slice 9c).
4. **The frequency cap is the Member's, across channels.** A Member over it is skipped and is not handed on, as before.
5. **Each channel keeps its own Deliveries,** chained by the send: a Delivery that hands a Member on says why it was skipped, and the next channel's Delivery is that Member's message.

## Consequences

- *Push, or SMS* becomes the channels {push, SMS}, tried in the Tenant's order. Under the default *reach* order, a Tenant's past *push, or SMS* sends would now try SMS first: a Tenant that wants push first chooses the *cost* order.
- A Member is messaged once a send, so Members Messaged counts each Member once without matching channels against each other.
- Who each channel will reach is an estimate before the send (the review's split), and exact afterwards from the Deliveries.
- A new channel joins by having Deliveries that can be handed Members, and can hand them on.

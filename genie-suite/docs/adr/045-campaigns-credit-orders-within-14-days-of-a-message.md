# ADR-045: Campaigns credit the orders within 14 days of a message

**Status:** Accepted (the user, 2026-11-30, for the CDP prototype v1.1's Campaign module)

**Refines:** [ADR-020](020-campaign-direct-attribution-first.md) (Direct Attribution only) and point 4 of [ADR-034](034-the-cdp-picks-what-an-order-uses.md) (one order to one outreach).

Direct Attribution credits a Campaign only with orders that used a copy of its Voucher, with no time limit. That leaves a message-only Campaign (an announcement, a greeting, a reminder) with no sales at all, and it cannot give the prototype's Response Rate (Members who ordered after the message ÷ Members it was sent to). The v1.1 prototype and the post-BD deck (28 Nov 2026) measure a Campaign by **Ordered After**: the user chose that rule.

## Decision

1. **An order is credited to the latest marketing message its Member was sent in the 14 days before it,** whether or not it used a Voucher: Campaign and Automation messages alike, on any channel, counted from when the message was sent. A test send, a failed or skipped Delivery, and a voided order never count.
2. **One order is credited to one outreach.** When several messages fall in the window, the latest wins; Campaigns that overlap do not share or double count an order.
3. **Direct Attribution stays as the fallback** for outreach that sends no message (a self-promote Campaign's Voucher codes, an offer given without a message): an order with no message in its window is credited by the Voucher copy it used, as ADR-034 says.
4. **Used the Voucher** stays a figure of its own, the funnel's last step, from the copies the outreach issued.
5. **14 days is the window for every Tenant** for now; the deck's call 2 asks PM and Engineering to confirm it.

## Consequences

- The credit is still a convention, not what the Campaign caused (ADR-020): a Member who was coming anyway is credited too. The pages must not claim incrementality.
- A Member messaged by two Campaigns a week apart credits the later one only, even if they used the earlier one's Voucher. Used the Voucher shows the earlier Campaign's part.
- Every figure is rebuilt by the warehouse from the Deliveries and the orders, so the window can change later and past Campaigns are recomputed: no record holds the credit.
- Results of Campaigns sent before this change are recomputed under the new rule.

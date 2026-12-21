# Mini Program on the CDP: decisions deferred

**Status:** backlog (the user, 2026-12-01). Nothing in the [order of work](../../plans/full-suite/mp-user-flows.md#order-of-work) waits on these. Flow numbers are [`mp-user-flows.md`](../../plans/full-suite/mp-user-flows.md)'s.

## Rewards, Profile and order history stay hidden (flows 15, 16, 17)

- **Decided:** the Mini Program does not show them to customers.
  - The Rewards page's Wallet, reward shop and points history are the mobile app's only in the contract (§3.5, §3.6, §3.7: `403 …_app_only`).
  - The same goes for the Profile page's profile, consent and invite.
  - Order history: orders are stored since slice B, so it could be built; hidden all the same.
- **Today:** no screen links to them since the bottom nav was removed (genie-backoffice CHANGELOG, 2026-11-03). They are reachable by URL only. Signing in from the sign-in page, and signing out, land on Profile.
- **Open:** whether to open any of them to the Mini Program later. That would be a contract change (R1, D1) to ask of the CDP.

## Marketing consent at sign-up (flow 4)

- **Decided 2026-12-03 (the user):** every channel yes, with no boxes to untick (the designers' Earn card, [`mp-checkout-earn-card.md`](../../plans/full-suite/mp-checkout-earn-card.md)). The line under the phone field stays "By entering your mobile number, you accept our Terms of Service": the Business's Terms of Service covers the marketing. ADR-023 records it.
- **Built:** genie-backoffice `8a24538`.

## The points an order will earn, before paying (flow 7)

- **Today:** for a Business on the CDP, checkout says "You'll earn … once it's paid", with no figure.
- **Open:** whether to ask the CDP for a programme-rate read on the consumer API (POS has `GET /loyalty/programme`), so checkout can show a figure.

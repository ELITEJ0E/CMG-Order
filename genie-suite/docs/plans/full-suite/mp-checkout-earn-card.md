# The Mini Program checkout's Earn card: the reference

The designers' screen flow (`docs/plans/mini-program/reference/Mini Program Screen Flow.html`, 28 Oct 2026, git-ignored) is **outdated**: the user, 2026-12-03, "don't change too much based on the screen flow". Its only part still used as a reference is Checkout's Earn card, the phone number entry ([`mp-checkout-earn-card.png`](./mp-checkout-earn-card.png)):

- A heading, "Earn 30 Kari points on this order!".
- A country code (`+60`), the phone number, and an arrow button.
- One line under them: "By entering your mobile number, you accept our Terms of Service." **No checkboxes.**

The build matches it: genie-backoffice `apps/mini/resources/views/checkout.blade.php`, the Rewards box's phone entry. Two small differences:
- On the CDP, the heading reads "Sign in to earn … on this order!" with no figure (backlog, flow 7).
- The Terms of Service is a link only when the Business owner has published one.

With no checkboxes to untick, the line is the notice behind a new Member's marketing consent: the user decided on 2026-12-03 that it stays as it is, the Business's Terms of Service covering the marketing, and that a new Member joins with every channel yes (ADR-023; genie-backoffice `8a24538`).

# ANA-003 Customer and loyalty analytics

Customer and loyalty analytics are two sidebar pages. Customers opens on Overview with a Total members KPI. Loyalty opens on Tiers with the Member penetration panel.

## Sub-features

- `ana-003-customers` shows Customers, the Overview tab, and Total members.
- `ana-003-loyalty` shows Loyalty, the Tiers tab, and Member penetration.

## How to get to it (user POV)

- Choose `Customers` in the sidebar, or open `/customers` while signed in.
- Choose `Loyalty` in the sidebar, or open `/loyalty` while signed in.
- On Customers, the other tabs are `Behaviour`, `Segments`, `RFM`, `Lifecycle`, `Geography`, and `Top members`.
- On Loyalty, the other tabs are `Rewards` and `Points`.

## Driving it with Playwright

Preconditions:

- The baseline in `features/README.md` is met, including a signed-in session on `http://127.0.0.1:8097`.
- Leave the filter pills on the values the page loaded with.

- **Customers sidebar.** Choose `Customers`. Run `browser_click` on the link named `Customers`, then `browser_wait_for` with `text` `Total members`. The `h1.midfi-top-title` reads `Customers` and a tab named `Overview` is selected.
- **Customers direct.** Run `browser_navigate` with `url` `http://127.0.0.1:8097/customers`. The same `h1` reads `Customers` and the page contains `Total members`.
- **Loyalty sidebar.** Choose `Loyalty`. Run `browser_click` on the link named `Loyalty`, then `browser_wait_for` with `text` `Member penetration`. The `h1` reads `Loyalty` and a tab named `Tiers` is selected.
- **Loyalty direct.** Run `browser_navigate` with `url` `http://127.0.0.1:8097/loyalty`. The same `h1` reads `Loyalty` and the page contains `Member penetration`.
- **Proof.** Capture both Overview and Tiers. Run `browser_snapshot` and `browser_take_screenshot` with `scale` `css` and `fullPage` true:
  - `.cursor/skills/verify-genie/artifacts/ana-003/customers.aria.txt` and `customers.png` show `Customers` and `Total members`.
  - `.cursor/skills/verify-genie/artifacts/ana-003/loyalty.aria.txt` and `loyalty.png` show `Loyalty` and `Member penetration`.

## Gotchas

- Home uses `Active Members`. Customers uses `Total members`. Assert the label that belongs to the page you opened.
- A Customers proof does not cover Loyalty, and a Tiers proof does not cover `Rewards` or `Points`. Name any unrun tab in the proof note.
- The home member tiles are not this feature.

# ANA-002 Home dashboard customisation

Home dashboard customisation is the filter bar on My Dashboard. The operator changes the selected period, and the same page reloads with that window in the address.

## Sub-features

- `ana-002-period` opens the period picker on My Dashboard, applies `Last 7 days`, and keeps Total Sales on screen.
- `ana-002-scope` shows the outlet, channel, and order-type pills on the same bar.

## How to get to it (user POV)

- Open `/` while signed in. The sticky top bar holds the outlet pill, `All channels`, `All order types`, and the period pill (a date range plus `vs`).
- Choose the period pill, choose `Last 7 days`, then choose `Apply`.

## Driving it with Playwright

Preconditions:

- The baseline in `features/README.md` is met, including a signed-in session on `http://127.0.0.1:8097`.
- Start from `http://127.0.0.1:8097/` with no query string, so the pills show the page defaults.

- **Open home.** Run `browser_navigate` with `url` `http://127.0.0.1:8097/`. The `h1.midfi-top-title` reads `My Dashboard`. The bar contains `All channels` and `All order types`.
- **Confirm scope pills.** Run `browser_snapshot`. The snapshot contains a button whose name starts with `All (` or `All outlets`, a button named `All channels`, and a button named `All order types`.
- **Open the period picker.** Run `browser_click` on the `button.fpill` that contains `vs`. The popover shows `Last 7 days`, `Period`, and `Apply`.
- **Apply a window.** Run `browser_click` on the button named `Last 7 days`, then `browser_click` on the button named `Apply`. Wait with `browser_wait_for` `text` `Total Sales`. The address contains `startDate` and `endDate`. The `h1` still reads `My Dashboard`.
- **Proof.** Capture the reloaded home page. Run `browser_snapshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-002/period.aria.txt` and `browser_take_screenshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-002/period.png`, `scale` `css`, and `fullPage` true. Both show `My Dashboard` and `Total Sales`. Record the address, including `startDate` and `endDate`, in the proof note.
- **Leave the default URL.** Run `browser_navigate` with `url` `http://127.0.0.1:8097/`. The query string is gone. Filters are not stored on the user row.

## Gotchas

- There is no control that rearranges, hides, or adds KPI cards. A filter change is not that control. If the journey you were asked for is a widget layout editor, stop and report `ana-002` unreachable: My Dashboard has no such control.
- `Apply` reloads the Inertia page. Do not assert the sales amount after the window changes.
- The period pill has no accessible name of its own. Match the `button.fpill` whose text contains `vs`.
- Outlet, channel, and order-type pills also reload the page. This journey applies only the period preset.

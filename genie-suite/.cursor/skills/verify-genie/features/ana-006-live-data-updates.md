# ANA-006 Live data updates

Live data updates would refresh Genie Insights in place. The rail can queue a refresh only after an Insight API key is entered. This run has no key, so the refresh control stays disabled.

## Sub-features

- `ana-006-rail` opens the Genie Insights rail from My Dashboard.
- `ana-006-refresh` would choose `Refresh insights` and wait for the queued notice.

## How to get to it (user POV)

- On My Dashboard, choose `Open Genie Insights` in the top bar when the rail is closed. The rail title is `Genie Insights`.
- Enter an Insight API key, then choose `Refresh insights`.

## Driving it with Playwright

Preconditions:

- The baseline in `features/README.md` is met, including a signed-in session on `http://127.0.0.1:8097`.
- An Insight API key is not part of the seeded login. Do not invent one and do not read it from `.env`.

- **Open home.** Run `browser_navigate` with `url` `http://127.0.0.1:8097/`. The `h1.midfi-top-title` reads `My Dashboard`.
- **Open the rail.** If the snapshot has `Open Genie Insights`, run `browser_click` on that button. If it has `Close Genie Insights`, the rail is already open. Wait for `Genie Insights`.
- **Read the refresh control.** Run `browser_snapshot`. The button named `Refresh insights` is disabled. The field named `Genie Insight API key` is empty.
- **Stop.** Report `ana-006-refresh` unreachable. The unmet precondition is an Insight API key. The notice `Insight refresh queued. Reload in a minute to see new insights.` is the end state only after a successful refresh, which this run cannot start.
- **Proof of the rail only.** Capture the open rail. Run `browser_snapshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-006/rail.aria.txt` and `browser_take_screenshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-006/rail.png`, `scale` `css`, and `fullPage` true. Both show `Genie Insights` and `Refresh insights`. State in the proof note that refresh was not run.

## Gotchas

- Changing a filter pill reloads the page from the server. That is a new request, not a live push. Do not report it as `ana-006-refresh`.
- Ask Genie streams an Answer only after a Question is sent. That send is out of scope for verification.
- `Refresh insights` posts to `/api/genie/pull-insights`. With an empty key the page returns before that request. Do not call the endpoint yourself.

# ANA-007 Report export

Report export downloads the current dashboard page as a PNG. The top-bar control is on every page that uses the dashboard shell, including My Dashboard.

## Sub-features

- `ana-007-png` exports My Dashboard and saves `my-dashboard.png`.

## How to get to it (user POV)

- Open `/` while signed in.
- Choose `Export` in the top bar. The button's accessible name is `Export this page as PNG`.

## Driving it with Playwright

Preconditions:

- The baseline in `features/README.md` is met, including a signed-in session on `http://127.0.0.1:8097`.
- The browser context must keep downloads. The Playwright MCP server does this by default.

- **Open home.** Run `browser_navigate` with `url` `http://127.0.0.1:8097/`. The `h1.midfi-top-title` reads `My Dashboard` and the page contains `Total Sales`.
- **Export.** Run `browser_click` on `[aria-label="Export this page as PNG"]`. Wait until a download finishes. The suggested filename is `my-dashboard.png`.
- **Proof.** Save that download as `.cursor/skills/verify-genie/artifacts/ana-007/my-dashboard.png`. Run `browser_snapshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-007/export.aria.txt` after the click returns. The snapshot still shows `My Dashboard` and `Total Sales`. The PNG file exists on disk and is non-empty. Record its byte size in the proof note.

## Gotchas

- The download is produced in the browser from `[data-page-export-root]`. Nothing is written to the warehouse and no export route is called.
- While the capture runs, the button sets `aria-busy="true"`. A toast `Unable to export page` means the capture failed. That is a failed proof.
- The Export button itself is excluded from the PNG (`data-page-export-exclude`). Its absence inside the image is expected.
- Do not assert figures inside the PNG. Assert the file exists and the page still shows `My Dashboard` and `Total Sales`.

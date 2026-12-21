# ANA-005 External data import

External data import lets a signed-in operator upload an orders CSV and an order-lines CSV from My Dashboard. The control is a top-bar button named `Import`, to the left of `Export`.

## Sub-features

- `ana-005-import` finds the Import control on My Dashboard.

## How to get to it (user POV)

- Open `/` while signed in. The Import button is in the top bar, to the left of Export.

## Driving it with Playwright

Preconditions:

- The baseline in `features/README.md` is met, including a signed-in session on `http://127.0.0.1:8097`.
- Do not choose a file. Do not submit an upload.

- **Open home.** Run `browser_navigate` with `url` `http://127.0.0.1:8097/`. The `h1.midfi-top-title` reads `My Dashboard`.
- **Find import.** Run `browser_snapshot`. The snapshot contains a button named `Import`.
- **Proof.** Run `browser_snapshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-005/import.aria.txt` and `browser_take_screenshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-005/import.png`, `scale` `css`, and `fullPage` true. Both show `My Dashboard` and `Import`.

## Gotchas

- The top-bar button named `Export` uses an upload icon and `aria-label="Export this page as PNG"`. That button downloads a PNG. It does not import a file.
- Import is only on My Dashboard. Other pages do not show it.
- The file inputs are `aria-hidden`. A snapshot can omit them and still show the `Import` button. That is success.
- Do not run a warehouse pipeline from this journey. Choosing a file starts an upload.

# ANA-008 Language support

The dashboard is rendered in English. The document language is `en`. There is no control to switch language.

## Sub-features

- `ana-008-english` shows English chrome on the login page and on My Dashboard.
- `ana-008-switch` looks for a language switcher.

## How to get to it (user POV)

- Open `/login`. The heading is `Log in to your account`.
- After signing in, the sidebar and top bar use English labels (`My Dashboard`, `Sales`, `Customers`, `Export`).
- Look in the top bar, the sidebar, and the user menu for a language choice.

## Driving it with Playwright

Preconditions:

- The baseline in `features/README.md` is met, including a signed-in session on `http://127.0.0.1:8097`.

- **Document language.** Run `browser_navigate` with `url` `http://127.0.0.1:8097/`. Then evaluate `document.documentElement.lang`. It is `en`.
- **English chrome.** Run `browser_snapshot`. The snapshot contains `My Dashboard`, `Sales`, `Customers`, and `Export`.
- **Look for a switcher.** Search that snapshot for `Language`, `Bahasa`, or `中文`.
- **Stop the switch journey.** When none of those names is present, report `ana-008-switch` unreachable. The unmet precondition is a language control in the dashboard shell. Do not change `APP_LOCALE` and do not edit a translation file.
- **Proof of the English shell.** Run `browser_snapshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-008/english.aria.txt` and `browser_take_screenshot` with `filename` `.cursor/skills/verify-genie/artifacts/ana-008/english.png`, `scale` `css`, and `fullPage` true. Both show `My Dashboard`. Record `document.documentElement.lang` as `en` in the proof note, and state that no switcher was found.

## Gotchas

- `lang="en"` comes from `APP_LOCALE` in `apps/dashboard/config/app.php`, default `en`. A passing English snapshot is not proof that another language works.
- Settings has no language page. `settings/appearance` is not a locale control, and this journey does not open it.

# Genie dashboard verification map

This directory is the maintained source for verifying the user-facing Genie dashboard. Read the index before driving the app, then use the matching feature file as the recipe.

## Baseline preconditions

- Launch with `.cursor/skills/verify-genie/scripts/verify-genie launch` so the app is at `http://127.0.0.1:8097`.
- Run `.cursor/skills/verify-genie/scripts/verify-genie doctor` and require `doctor ok` for that URL, the launched pid, and `ceo@hungryhouse.com`.
- Run `.cursor/skills/verify-genie/scripts/verify-genie snapshot-sessions` before login.
- Log in as `ceo@hungryhouse.com` / `genie123` through the login form.
- Leave outlet, channel, order-type, and period filters at the values the page loaded with.
- Never drive an instance that was not started by this verification run. Never drive port 8000.

## Driving conventions

- Start every recipe from the baseline state unless its preconditions say otherwise.
- Prefer the accessible name, then the selectors named in the feature file.
- Treat every command as literal. Keep quoted names and flags unchanged.
- Drive the browser through the Playwright MCP server in `.cursor/mcp.json`.
- Restore nothing in the warehouse. The only scratch write is the login session, and cleanup removes that row.
- Do not remove proof artifacts during cleanup.

## Proof and skip reporting

- Capture the user action and the resulting state, not only the final screen.
- UI proof includes an ARIA snapshot and a screenshot with the `h1` page title visible.
- Login proof includes a higher session count for `ceo@hungryhouse.com` than `run/sessions.before`.
- Record the feature ID and entry point used with every artifact.
- Report an unreachable path with the attempted command and the unmet precondition.
- Do not report a skipped entry point as verified through a different path.

## Feature entry contract

Each feature file starts with an H1 title and one paragraph describing the user-visible behavior. It then uses exactly four H2 sections in this order.

1. `Sub-features` lists short IDs with one line for each behavior.
2. `How to get to it (user POV)` lists every user entry point.
3. `Driving it with Playwright` starts with `Preconditions:` and uses labeled bullets that pair each user action with an exact command and observable result.
4. `Gotchas` lists traps that can waste or invalidate a verification run.

## Features

Analytical dashboard:

- [ANA-001 Business analytics](./ana-001-business-analytics.md) covers My Dashboard, Performance, Sales, Operations, and Menu.
- [ANA-002 Home dashboard customisation](./ana-002-home-dashboard-customisation.md) covers the home filter bar and the period picker.
- [ANA-003 Customer and loyalty analytics](./ana-003-customer-loyalty-analytics.md) covers Customers and Loyalty.
- [ANA-004 AI analytics assistant](./ana-004-ai-analytics-assistant.md) covers the empty Ask Genie chat.
- [ANA-005 External data import](./ana-005-external-data-import.md) covers the Import button on My Dashboard.
- [ANA-006 Live data updates](./ana-006-live-data-updates.md) covers the Genie Insights rail and the disabled refresh.
- [ANA-007 Report export](./ana-007-report-export.md) covers the PNG export on My Dashboard.
- [ANA-008 Language support](./ana-008-language-support.md) covers the English shell and the missing language switcher.

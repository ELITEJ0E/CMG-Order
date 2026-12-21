---
name: verify-genie
description: >
  Drive the Genie web dashboard (Laravel + Inertia in apps/dashboard) in a
  browser and prove a user-facing change. Use when a change touches the web
  UI, Inertia pages, sidebar navigation, login, or rendered dashboard data, or
  when the user asks to verify the app.
---

# Verify Genie

The user-facing surface is the Genie dashboard in `apps/dashboard` (Laravel, Inertia, Vue). `data-pipeline` is not a UI. This skill drives the dashboard only.

The dashboard reads and writes one shared Postgres database (`DB_CONNECTION=genie` in `apps/dashboard/.env`). A second server can listen on its own port, and it still sees the same rows. This run uses port **8097** and does not migrate, seed, or edit marts. Login inserts a `sessions` row; cleanup deletes only rows created after `snapshot-sessions`.

Port **8000** is `composer run dev` (PHP, queue, Pail, and Vite, bound together with `--kill-others`). Do not start it, drive it, or kill it from this skill. If `apps/dashboard/public/hot` exists, pages load that Vite server. Launch and doctor fail closed in that case.

Seeded login, from `apps/dashboard/database/seeders/UserSeeder.php`: `ceo@hungryhouse.com` / `genie123` (the CEO user). A failed login stops the run. Do not reset the password.

## Launch

From the repo root:

```bash
.cursor/skills/verify-genie/scripts/verify-genie launch
```

Done when stdout contains `ready http://127.0.0.1:8097` and the pid file `.cursor/skills/verify-genie/run/server.pid` exists. The server is ready when `GET /login` returns 200. The log is `.cursor/skills/verify-genie/run/server.log`. With `public/hot` absent, PHP serves `apps/dashboard/public/build`. A Vue or CSS edit is not on this server until `pnpm run build` in `apps/dashboard`.

Launch is idempotent when that pid is already the listener. It refuses a listener it did not start.

## Doctor

Run this before driving, and again whenever the page looks wrong.

```bash
.cursor/skills/verify-genie/scripts/verify-genie doctor
```

Done when stdout is `doctor ok http://127.0.0.1:8097 pid <pid> user ceo@hungryhouse.com`. Doctor checks, and does not fix:

- the pid in `run/server.pid` is alive, and it or its child is the process listening on 8097
- `public/hot` is absent
- `GET /login` is 200 and the HTML serves the Inertia component `auth/Login` (the words "Log in" are rendered by JavaScript, not by the first HTML response)
- `ceo@hungryhouse.com` exists

A missing user is a stop. Do not run `UserSeeder` against this database from a verification run.

## Drive

Harness: the Playwright MCP server in `.cursor/mcp.json` (`npx @playwright/mcp`). Call its tools. Selectors below are real handles in this repo. Take a `browser_snapshot` before each click or fill, and pass that snapshot's target when you have one. The CSS selectors are the stable fallback.

1. Record existing sessions so cleanup can tell this login from the user's browser:

```bash
.cursor/skills/verify-genie/scripts/verify-genie snapshot-sessions
```

2. Open a tab with `browser_tabs` `action: "new"` only when you need a fresh tab. Navigate with `browser_navigate` `url: "http://127.0.0.1:8097/login"`.

3. The login page heading is `Log in to your account`. Fill with `browser_fill_form`:

- `#email`, name `Email address`, type `textbox`, value `ceo@hungryhouse.com`
- `#password`, name `Password`, type `textbox`, value `genie123`

4. Click `[data-test="login-button"]` (accessible name `Log in`) with `browser_click`.

5. Wait with `browser_wait_for` `text: "My Dashboard"`. The top bar heading is an `h1` with class `midfi-top-title`. Unauthenticated `/` redirects to `/login`.

6. Follow the feature file under `features/`. Sidebar links, visible while the sidebar is expanded, are `My Dashboard` (`/`), `Performance` (`/performance`), `Sales` (`/sales`), `Operations` (`/operations`), `Menu` (`/menu`), `Customers` (`/customers`), `Loyalty` (`/loyalty`), and `Ask Genie` (`/ask`). Collapse and expand controls are `Collapse sidebar` and `Expand sidebar`. The logo image alt is `Space Burgers`.

7. Close the verification tab with `browser_tabs` `action: "close"` when the proof is captured.

Read `features/README.md` before choosing a feature. The analytical dashboard map is ANA-001 through ANA-008. A proof that drives one entry point is incomplete when that feature file lists others, unless the report names each unrun entry and the unmet precondition.

## Evidence

Write proof under `.cursor/skills/verify-genie/artifacts/<feature-id>/`. Cleanup does not remove this directory.

For each entry point you drive:

- an ARIA snapshot via `browser_snapshot` `filename: ".cursor/skills/verify-genie/artifacts/<feature-id>/<entry>.aria.txt"`
- a screenshot via `browser_take_screenshot` `filename: ".cursor/skills/verify-genie/artifacts/<feature-id>/<entry>.png"` `scale: "css"` `fullPage: true`

The snapshot and screenshot must show the action's result, not only the last screen: the `h1` page title and a stable label from the feature file (a KPI name or tab name). Assert those labels. Do not assert a currency or count; those values move with the warehouse.

Login's side effect is a new `sessions` row for `ceo@hungryhouse.com`. `snapshot-sessions` records the ids that already existed. After a successful login, a second tinker count of that user's sessions is higher than the line count of `run/sessions.before`. Say so in the proof note next to the artifacts.

Do not call test-only endpoints or set Inertia props directly. Ask Genie posts to an external AI Engine; a verification run does not send a chat message.

## Cleanup

```bash
.cursor/skills/verify-genie/scripts/verify-genie cleanup
```

Done when stdout contains `cleanup done` and `lsof -nP -iTCP:8097 -sTCP:LISTEN` is empty. Cleanup kills the pid in `run/server.pid` and its children, then deletes `sessions` rows for `ceo@hungryhouse.com` whose ids were not in `run/sessions.before`. It leaves every other session, and it leaves `artifacts/`. Doctor's `GET /login` also inserts an anonymous `sessions` row (`user_id` null, curl's user agent). Cleanup leaves that row.

Run cleanup after a failed attempt too, so a broken launch does not keep the port.

## Helpers

`.cursor/skills/verify-genie/scripts/verify-genie` is the only helper. Invoke it as in the sections above. Subcommands: `launch`, `doctor`, `snapshot-sessions`, `cleanup`.

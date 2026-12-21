# CDP UI tests

Playwright tests that open the CDP in headless Chrome and check what people see: the pages against the hi-fi
prototype, every page against a few page rules, and the journeys staff take. About 4 minutes for the whole run, and it
takes the harness (port 8012 and the `_ui` databases) while it runs, one run at a time across every checkout.

## Test levels

The CDP's front end can be tested at three levels. Each sees a different part of a page and costs a different amount:

| Level | Run | Sees | Cannot see | Cost |
|---|---|---|---|---|
| Component | `pnpm test` (Vitest; `pnpm exec vitest` to watch) | A component mounted alone, or a helper in `resources/js/*.ts`: labels, states, formatting, what a click emits or visits (a sort to the URL, back to page one) | The server's data, CSS and layout, other pages | Seconds; shares nothing |
| Feature | `php artisan test tests/Feature/<area>` (Pest) | The page's response: its Inertia component and props (`assertInertia`), sorting, filtering and paging on the server, validation, what is saved | What the browser draws or does with it | Seconds; the checkout's own test databases |
| Browser | `pnpm test:ui` (this suite) | The page in Chrome: measured against the prototype, overflow and cut-off text, axe, focus and keys, the slide-in's navigation and history, screenshots, a journey across pages | Nothing on the page, at the most cost | About a minute for a few specs, about 4 for all; the harness, one run at a time |

A check at a lower level runs faster and fails closer to its cause; a check here sees what the page really does in a
browser. Which to write and run depends on what is being built.

Component tests sit beside their code (`MemberOrders.vue`, `MemberOrders.test.ts`). `tests/vitest/setup.ts` stands in
for Inertia: `usePage()` reads a page each test sets with `setPage()`, and `router`'s visits are spies
(`tests/vitest/inertia.ts`); `Link`, `useForm` and the rest are Inertia's own.

```sh
pnpm test:ui                                   # in apps/cdp: everything, on desktop (1440) and phone (390)
pnpm test:ui specs/parity                      # one file
pnpm test:ui -g 'Loyalty Rules'                # tests whose name matches
pnpm test:ui --project=journeys --no-deps      # the journeys alone
pnpm exec playwright show-report tests/ui/.report
```

## What it needs

- **Keycloak and Postgres**, as `bin/setup` leaves them (`docker compose up -d` is enough). Staff sign in through the
  real dev Keycloak as `owner@genie.test`, whose `cdp` client accepts the test server (:8012).
- **The CDP's assets**: `bin/dev` running (Vite's `public/hot`), or `pnpm build`. The setup says which is missing.
- **Google Chrome** installed: the tests run Chrome itself (`channel: 'chrome'`), not a downloaded Chromium.

It does not touch your dev data. Playwright starts its own server on **:8012** with its own databases
(`genie_cdp_ui`, `genie_cdp_customer_ui`, `genie_cdp_warehouse_ui`), queues run in the request and the debug bar is off
(`server.ts`).

## The data

`database.php` builds a fixed Hungry House (Tenant 3) into three template databases, then every run copies its
databases from them in under a second. The templates are built again (about 35 seconds) when a migration, a seeder,
the warehouse's contract or `database.php` changes, and on a new day, since the seeders date their data back from
today. The data: MemberSeeder's 200 Members and their orders, a loyalty programme in force since before the first order
with each order's points settled as POS would, the seeded vouchers and rewards, rhythms, and the warehouse's CDP marts
as dbt would build them. A record page uses the seeded ids in `.auth/ids.json` (`seeded()` in `fixtures.ts`).

## The tests

| File | Checks |
|---|---|
| `specs/parity.spec.ts` | The same piece measured in the prototype (opened from disk) and in the app: the sidebar's colours, and its page names in each group and their order (CDP-only pages listed in `cdpOnly`), a card, a text input, a field label, a small button; every midfi name the shared theme reads is re-pointed in `hifi.css` or kept on purpose, and the re-pointing applies; All Members rows are never shorter than the prototype's |
| `specs/sweeps.spec.ts` | Every page in `pages.ts`, at both sizes: no wider than the screen, no failed request, no text cut off without an ellipsis, every control named (axe) |
| `specs/slide-in.spec.ts` | Record slide-ins, at both sizes: a row or its name link opens the record's page in the slide-in at the prototype's size, under its name; Back, a reload and Close keep to the URL's `preview`; Escape in the record closes it; a visit within the record stays, another record moves the slide-in, any other page goes to the window; Open Full Page; focus back on the row; the builder's preview keeps its unsaved rule; each record at 400 wide is no wider than the slide-in, every control named |
| `specs/record-pages.spec.ts` | The Member and Order pages (prototype v1.1), at both sizes: a Member's initials tile, stage tip, 32 wide More actions, links row (tier, joined, referrals) and tabs above the figures; a Member's Orders and an order's Other Orders sort every order from a header, back to page one, the sort in the URL; an order's links to its outlet, channel and Member or Guest; Other Orders rows open in the slide-in, which hides the minor columns; All Orders' Customer and Payment columns; New Import's v1.1 words |
| `specs/screens.spec.ts` | Screenshots of a few charts against their baselines in `specs/__screenshots__/` |
| `specs/journeys/` | Staff journeys that save something (a change saved in a slide-in shows in the list on close). They run once, on desktop, after the other projects, so nothing they add shows in another test's page |

Every test fails on a script error in the page (the `errors` fixture).

## When the prototype changes

The expected values are measured from the prototype as it renders, so a new hi-fi is usually picked up as it is:

- **Point at it**: `PROTOTYPE` in `ui.config.ts`.
- **New token values or restyled pieces**: no test changes. The failures are the app's work: each says which piece and
  which value differs.
- **Moved markup**: change that piece's prototype selector in `parity.spec.ts`.
- **A deliberate difference**: an entry in `deviations` (in `parity.spec.ts`) with its reason, usually a HITL number.
- **A new page**: a line in `pages.ts`, so the sweeps cover it.
- **Screenshots**: after an intended visual change, `pnpm test:ui specs/screens --update-snapshots`, then look at the
  new PNGs before committing them.

## Files

`playwright.config.ts` (projects, server), `global-setup.ts` (databases, assets check, sign-in), `server.ts` (the test
server's environment), `fixtures.ts` (`proto` page, `measure`, `open`, `seeded`), `pages.ts`, `ui.config.ts`.
`.auth/`, `.results/` and `.report/` are written by each run and not committed.

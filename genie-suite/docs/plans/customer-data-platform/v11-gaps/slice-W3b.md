# Slice W3b: the top bar's search, data status and notifications (slice map)

Plan: [plan.md](./plan.md), row W3b. Inventory: [topbar.md](./topbar.md) rows TB-1..TB-7 and TB-9 (Export, TB-8, is W3c). Prototype: `shell.js:1185-1214` (markup), `3401-3500` (`wireSearch`), `searchResults` (grep), `3518-3540` (`syncAgo`, `syncStamp`), `3540-3590` (`MODS`, `notes()`), `3692-3725` (`wireBell`), `3765-3800` (`wireSync`). Shots: `shots/`, `shots-390/` (any page shows the top bar).

## Where it goes

- `apps/cdp/resources/js/components/shell/CdpTopbar.vue` (right side, `ml-auto` div): order is page actions, Search pill, data status pill, `SetupButton`, bell, then W3c's Export.
- `CdpShell.vue`: the notifications panel docks at the right of the work area. The work area narrows, there is no scrim, and a `resize` event fires so charts refit.
- Shared Inertia props: `app/Http/Middleware/HandleInertiaRequests.php:22` (`share`).

## Reuse first

The Dashboard already builds the data status pill and Sync:
- `apps/dashboard/resources/js/components/layout/DataStatusPill.vue` (115 lines), `composables/useDataSync.ts` (polls a run, then reloads), `lib/date-text.ts` (`agoText`, `momentText`), `TopbarTip.vue`.
- Server side: `SyncController` (`routes/web.php:112-113`) and `TenantSync`.

Lift the app-neutral parts into `@genie/ui` (the pill's markup and the ago/moment wording) and point the Dashboard at them, rather than copying them. Run the Dashboard's `types:check` and its own UI tests after the lift.

## Backend

1. **Updated N ago** (TB-3): `App\Warehouse\FactsAsOf::latest()` (`app/Warehouse/FactsAsOf.php`) `builtAt`, shared lazily. The tooltip and popover keep "as of <date>" (the last Closed Day).
2. **Sync Now** (TB-4): queue a `cdp` `build` run in `cdp_warehouse`'s `pipeline.runs`, the PHP twin of `data-pipeline/runner/runs.py:48` `request_run` (insert … on conflict do nothing, else return the run already queued or running). Then poll the run and reload when it ends. It is the same flow as the Dashboard's `SyncController`.
   - The CDP's build covers every Tenant at once, so a run already queued is followed, never doubled.
   - Who may sync: anyone signed in to the CDP (call; record it in notes).
   - Missing Data reads "All outlets reporting" only if a source exists for it. Otherwise leave that section out and note it.
3. **Search** (TB-2): `GET /search?q=` returns `{groups: [{name, total, items: [{title, sub, href, tile|initials}]}]}`, Tenant-scoped, at most 5 items per group.
   - Groups: Members (name, phone, email), Orders (order number), Segments, Vouchers, Campaigns, Automations, by name.
   - Pages come client-side from the rail's list (`components/shell/rail.ts`).
   - Leave out what the Tenant's products hide, e.g. Vouchers without the Mobile App (see how `rail.ts` gates them).
   - Use indexes that exist. If a Members search needs a new trigram index, that is a migration: say so in notes and stop for the coordinator before running it on the dev DB.
4. **Notifications** (TB-6, TB-7): `GET /notifications` returns the derived alerts `{id, module, day, title, when, line, href}`, newest first. Ids are stable: `L-lapsing-<date>`, `U-<kind>-<id>-<day>`, `E-<campaign>`, `C-<voucher>`, `T-<template>`.
   - **Lapsing count:** from the Lifecycle analytics (`app/Analytics/Lifecycle.php`).
   - **Upcoming items:** the same source the Calendar uses (grep `upcoming`/Calendar under `app/`).
   - **Campaigns ending within 7 days:** `app/Campaigns/CampaignTiming.php`.
   - **Vouchers at 90 % or more of their total cap.**
   - **WhatsApp templates Rejected or Waiting:** `app/Messaging`.
   - **Read state:** per user, the ids seen when the panel last opened. A small table (migration: stop for the coordinator) or the user's existing settings store if one exists. The bell's dot shows while any current id is unread.

## Client

- **Search palette:** combobox/listbox ARIA, ↑/↓, Enter, Esc, hover selects, "No results for “q”", group heading "Members (5 of 1,204)".
  - `/` outside a field and Cmd/Ctrl+K open it.
  - Debounce the query and cancel stale requests.
- **Bell and panel:** 400px, its own island (`shell.js:1333`); header "Notifications" and ×; the empty state "Nothing needs you right now."; clicking an item opens its page and closes the panel; Esc closes it.
- **i18n:** every string through `__()` in the app's lang files, as other slices did.

## Tests

- **Pest:** the search endpoint (Tenant scoping, product gating, groups, limits), notifications (each alert's rule and its edges: 7 days, 90 %, no Mobile App), read state, and Sync's queue-or-follow.
- **UI** (`apps/cdp/tests/ui/specs/shell.spec.ts`, from W3): the palette's keys and results, the bell's dot clearing, the panel narrowing the work area, the pill's words. Check at 390 too.
- **Seed:** the UI harness's seed (`.auth/ids.json` helpers) needs at least one alert of each kind, so the panel isn't empty.

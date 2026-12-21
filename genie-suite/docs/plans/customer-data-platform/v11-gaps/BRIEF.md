# v1.1 gap audit: brief for each area auditor

The user (2026-12-07): "compare CDP v1.1 prototype vs current CDP. there are quite a few missing elements, can you find them and add them?"

Your job is the **find** half for one area: an inventory of what the prototype v1.1 shows that the CDP does not. Do not edit app code.

## Where things are (all paths absolute)

- Worktree: `/Users/bx.chiew/dev/work/genie-suite-cdp-v11` (branch `feature/cdp-v1.1-gaps`). App: `apps/cdp/` (Laravel + Inertia + Vue; pages in `resources/js/Pages`, components in `resources/js/components`, controllers under `app/`).
- Prototype v1.1 (designer files, never edit): `docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`. Pages are JS-rendered; much markup is in `shell.js`, `*-model.js`, `*-page.js`, `kit-fields.js`, `slidein.js`, `tablefilter.js`.
- Prototype v1.0, which the non-Campaign pages were built to and parity-checked against: `docs/plans/customer-data-platform/reference/CDP Hi-Fi v1.0/`. `diff` a v1.0 file against its v1.1 file to see exactly what v1.1 changed: those changes are the most likely gaps.
- Captures at 1440 wide, whole page: `docs/plans/customer-data-platform/v11-gaps/shots/<proto-name>.proto.png|.txt` and `<proto-name>.app.png|.txt` (the `.txt` is the page's visible text; the app's starts with its URL). A prototype page with no app page has only `.proto.*`. Only the default state is captured: tabs, dialogs, menus, drawers, hover tips and other states you must read from the prototype source.
- The change deck's text: `docs/plans/customer-data-platform/v11-gaps/deck.txt`.

## What is already decided: do not report these as gaps

Read these before judging, and search them for your pages' names:
- `docs/plans/customer-data-platform/provisional.md`: choices the design system does not cover, built to a recommendation (e.g. the top bar's search, Updated pill and notifications are left out: no backend). Still report an item there **if v1.1 changed that element since v1.0** (say so).
- `docs/plans/customer-data-platform/hitl.md` (open), `hitl-details.md`, `archive/hitl-closed.md` (answered; the code cites them as "HITL n").
- `docs/plans/customer-data-platform/campaigns-v1.1.md` (the Campaign module's plan and log, K1–K10, F1–F8) and `followon-inventory.md`, `k8b-*`, `k8c-*`, `k9-*`, `k10-*` inventories.
- Where the prototype and the design system (`packages/ui`) disagree, the design system wins: a style difference that follows the design system is not a gap.
- Compare Campaigns (`compare-campaigns.html`) is held for v1.2 (HITL 95). `broadcast.html`, `add-broadcast.html`, `campaign-draft.html`, `lifecycle-v2/3/4.html`, `campaign-pattern-experiment.html`, `outlet*.html`, `cdp-period-and-channel.html`, `index.html` are not product pages.

A decided item you think was decided wrongly, or that v1.1 reopens, goes under "Reopened" with the reference, not under gaps.

## What counts

Report **missing or different elements**: a page, section, card, chart, KPI, table column, tab, filter, button or action, link (header links rows especially), chip or badge, menu item, dialog or drawer, empty state, tip, caption, or a figure the prototype shows. Also report content that is plainly wrong against the prototype (e.g. a POS item code where the prototype shows the item's name). Do **not** report pure spacing, size or colour nits, sample-data differences (names, numbers), or wording differences of a word or two, unless the meaning changes.

Check each item in the source on both sides before reporting it (the prototype's markup or JS, our Vue file): a capture can miss content behind a tab or a scroll.

## What to write

One Markdown file: `docs/plans/customer-data-platform/v11-gaps/<area>.md`. Per page:

```
## <Page name> (`proto.html` → `Pages/X/Y.vue`, /route)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| <AREA>-1 | what is missing, one or two lines | ... | ... | UI only / new prop from existing data / new backend data | S/M/L |
```

- Number gaps `<AREA-CODE>-n` (codes are in your task).
- **Needs**: "UI only" when every figure is already on the page's props; "existing data" when the backend has it but the page does not get it (name the model, reader or table); "new data" when nothing records it yet (say what).
- After the tables: **Reopened** (decided items v1.1 changes), **Shared pieces** (a gap that shows on several pages through one shared component: name the component on both sides), and **Notes** for a builder (signatures, line numbers, where the data lives).
- Keep it factual and short: one row per gap, no essay. Order rows on each page top to bottom as the page reads.

Finish with a reply of at most 15 lines: the file's path, the count of gaps by size, and the three largest.

# Notes: W16d (the table filters' date field is the shared date field)

Map: [slice-W16.md](./slice-W16.md) "W16d". C = `apps/cdp`, R = `C/resources/js`, U = `packages/ui/src`. Phase 1 (read and plan) written 2026-12-09, no code touched. Phase 2 waits for the coordinator's "build".

## What v1.1 does (the design source)

- `tablefilter.js:696-698` (`kind==='date'`): `<div class="fp-two"><label>From<input class="fp-in" type="date" data-d="from">` and `To`, inside `.tl-pop` (242px, padding 10px).
- `kit-fields.js` `KIT_ENHANCE` (line 582) turns every `input[type=date]` not hidden or in a `.kfx-menu` into the kit's date field: DD/MM/YYYY with a trailing calendar, the Beely calendar (`kfx-cal`). Date width ladder defaults to `w-s` (176px). So v1.1's table date filter is the kit's date field: this slice is a gap, not a deviation.
- Nesting in v1.1: `tablefilter.js:407` closes the filter pop on a mousedown outside `openPop.el`; the kit's calendar is a separate `data-float-root`. Not our concern: ours is reka-ui.
- `deviations.md` has no row about table date fields or the date field's typing (S13's typed-or-picked field is the W4 lift). Nothing to add: the shared field is as the Form Standard, and a text box that also takes typing is the field every CDP form already has.

## Call sites

- `R/components/list/ColumnMenu.vue`: the `v-else` From/To block, lines 150-170 (the `<div v-else class="col-filter-range">`). It serves `range` (number) and `dates` (date) both: **only `dates` changes**; `range` keeps its number input. `draft` is `LedgerFilterValue` (`from?`, `to?` strings); `apply()` -> `send(draft)` -> `normaliseFilter` (blank -> undefined, so `''` from an emptied field is "no end"). Form `@submit.prevent="apply"` (Enter in the text box submits, as today).
- `R/components/form/DateField.vue` (CDP wrapper): `v-model` string `YYYY-MM-DD` or `''`; props `min`, `max`, `disabled`, `class`, `label` (names the calendar button, "Choose a date for :label"); attrs go on the text box (`id`, `data-test`, `aria-label`); `input-class="inp"`; default width `w-44` (176px), `class` merges over it (tailwind-merge in `cn`).
- `U/components/date-field/DateField.vue`: a `Popover` with `PopoverAnchor`, the text box, the calendar `PopoverTrigger` (`type="button"`, `data-slot="date-field-pick"`) and a portaled `PopoverContent` holding `Calendar`; a day's button `[data-day="YYYY-MM-DD"]`, `type="button"`. Its `text` prop defaults to English when undefined.
- `U/components/ledger-table/LedgerFilterPopover.vue:81-102` (the same From/To block; `inputClass` const at line 54; `labels.from`, `labels.to`): for `dates`, `<DateField v-model="draft.from" :text="labels.dateField" :input-class="inputClass" class="w-full" />` from `../date-field`. `range` keeps the number input. Its `min="0"` is only meaningful for numbers (it is harmless on a date, and goes with the date branch).
- `U/components/ledger-table/types.ts:75-95` `LedgerLabels`: add `dateField?: DateFieldText` (optional: the field falls back to its English default, and the CDP does not use this component yet, so nothing else changes). `import type { DateFieldText } from '../date-field'`. Check `U/components/ledger-table/index.ts` re-exports `LedgerLabels` (it does via types) and that `../date-field` importing nothing from ledger-table (no cycle).
- Columns with `filter: {kind: 'dates'}` (no edit; they pick up the field): `R/pages/Changes/Index.vue:38` (When), `R/pages/Transactions/Index.vue:82` (Date) and `:123` (Points Expire), `R/pages/Members/Index.vue:163` (the `dates()` helper: Birthday 180, Last Seen 191, First Visit 238, Joined 247). All reach `ColumnMenu` through `ListTable.vue:144`. Server: `readFilters` (`R/transactions.ts:71`) reads `filter[<key>]=YYYY-MM-DD..YYYY-MM-DD`, so the URL format does not change.
- **`Transactions/Index.vue`: no edit needed** (W16c2 is editing it; the filter lives in `ColumnMenu`). Phase 2 still rereads it before writing the browser test, for the `data-test` names and the Date column's position.
- CSS: `C/resources/css/components.css:2465-2492` `.col-filter-form`, `.col-filter-range` (2-column grid, 8px gap, label 12px ink3), inside `.filter-pop.filter-dim` (width 280px, `components.css:573-591`). **Layout (coordinator's call, 2026-12-09: follow v1.1, not a measurement).** v1.1 puts From and To **side by side**: `styles.js:2` `.fp-two{display:flex;gap:8px}`, `.fp-two label{flex:1;min-width:0}`, in `.fp-body` (padding 2px 13px 4px, column, gap 8px, label 13px ink-3, `max-width:280px`) inside `.tl-pop` (242px, padding 10px, `tablefilter.js:342`). Each date is the kit's `w-s` (`kit-fields.js:921`: 176px, `max-width:100%`), so in v1.1 it shrinks to its half (about 107px); its text is `.kfx-tv{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis}` and `.kfx-tight` shrinks the icon. Ours keeps the existing `.col-filter-range` 2-column grid (8px gap, 280px menu, about 124px a field): same layout, a little wider than v1.1's. Build: each field `class="w-full"` in its grid cell, no stacking, no CSS change to the grid. If the typed text is cut at that width, keep the layout; the shared field has no ellipsis, and a row to `deviations.md` is added only if a change to v1.1's layout becomes unavoidable (none expected: 124px holds "28/11/2026"). The browser test no longer decides the layout; it only checks both fields sit on one row.
- Label: `<label>From<input></label>` wraps the text box and the calendar button; clicking the text focuses the text box (first labelable descendant). I will give the text box an `id` (`useId`) and a `<label :for>` over a `<div>` so the button is not inside a label, `label` prop `__('From')`/`__('To')` so the calendar buttons read "Choose a date for From" / "To". Words already in the catalogue (`From`, `To`, `Choose a date for :label`, `DD/MM/YYYY`): no new strings.

## The risk: the calendar's popover inside the ColumnMenu popover

Read reka-ui 2.10.3 `DismissableLayer/utils.js`: `usePointerDownOutside` and `useFocusOutside` call `isLayerExist(layer, target)`, which treats a target inside a **later** `[data-dismissable-layer]` in the DOM (the calendar's portaled content comes after the menu's) as inside, so the outer layer's pointer-down-outside and focus-outside do not fire. Escape closes only the highest layer (`index === layers.size - 1`). So the nested calendar should not need an `@interact-outside` handler. **The browser test must prove it**; if it fails, the fix is `@interact-outside="(e) => e.target.closest('[data-slot=date-field]'...)"` on the ColumnMenu's `PopoverContent` (the target is in the calendar's `data-slot="popover-content"` with a Calendar child, `[data-slot="calendar"]`), and the same in `LedgerFilterPopover`. Not written unless the test needs it.
- A day picked closes the calendar and returns focus to the text box (`onClose`, `picked`), inside the menu: the menu stays open until Apply.
- Escape in the calendar closes the calendar only; Escape again closes the menu (the test checks both).
- The menu's own `watch(open)` resets `draft` on each open; the calendar's open state is the field's own.

## Tests (chosen by the goal)

1. **Vitest, `R/components/list/ColumnMenu.test.ts` (new)**, jsdom, `mount` with `attachTo: document.body`:
   - a `dates` column: open the menu (click the trigger `[data-test="column-date"]`), type `05/11/2026` in From and `5.12.2026` (one-digit form) in To, click Apply: `emitted('filter')` has `{from: '2026-11-05', to: '2026-12-05'}` (model is `YYYY-MM-DD`);
   - pick: click the From field's calendar button, click `[data-day="2026-11-12"]`: the text box shows `12/11/2026`; Apply emits `{from: '2026-11-12'}`;
   - an end emptied is dropped (`{to: ...}` only); an unreadable typed day leaves the model as it was; Enter in the box applies;
   - the menu opens with the current filter's days written DD/MM/YYYY; a `range` column still renders number inputs (regression for the branch I leave).
   - **Risk:** reka's popper needs `ResizeObserver` in jsdom; the tests/vitest setup stubs none. First try a small `ResizeObserver` stub in this test file (or the shared setup if other tests will want it). Fallback: stub `Popover`, `PopoverContent` and `PopoverTrigger` as pass-through (always-rendered) so the real `DateField` and `Calendar` are still exercised. The portaled calendar is found on `document.body`.
2. **Vitest for `LedgerFilterPopover`: does not fit.** `@genie/ui` has no jsdom or `@vue/test-utils` (its tests are plain helper tests), and no app imports `LedgerTable` yet. Adding the test infrastructure for an unused component is out of proportion; `vue-tsc` (the CDP's `types:check` reads `@genie/ui` source) and eslint cover the edit. If the coordinator wants it, the alternative is a test in the CDP mounting the ui component (the CDP has jsdom); I will not build it unless asked.
3. **Browser, in `tests/ui/specs/form-kit.spec.ts`** (the form kit's controls; it already has the date-field cases): "a table's date filter takes a typed or a picked day, and the calendar does not close the menu". On `/transactions` Date column:
   - open `column-date`; assert From and To are the date field (`[data-slot="date-field"]` x2, placeholder `DD/MM/YYYY`) From and To sit on one row (same `y`) and the menu stays within the window;
   - type From (a day in the past) with `fill`; open To's calendar (`Choose a date for To`), assert the menu `column-menu-date` is still visible after a click in the calendar (nested popover), pick `[data-day=<today>]`; the To box reads today's DD/MM/YYYY and the menu is still open;
   - Escape closes the calendar only (menu visible), a second Escape closes the menu (do this on a fresh open);
   - Apply: URL has `filter%5Bdate%5D=<from>..<to>` (decode and compare), `column-date` has `is-filtered`, the menu is closed, and `clear-filters` shows;
   - reopen: the boxes show the filter's days; Clear Filter (`filter-clear`) removes it.
   Dates relative to `malaysianToday()` (the seed dates data back from today), `dmy()` from fixtures.
4. **Runs:** `pnpm test` on the new Vitest file, then the CDP's whole Vitest once (`pnpm test`); targeted `pnpm test:ui --project=desktop specs/form-kit.spec.ts` (and `--project=phone` if the project has one; the date filter at 390 is a width risk, so one run at the phone size too), plus `specs/columns.spec.ts` and `specs/tables.spec.ts` since they touch column menus (they do not use a date filter, a sanity run). All through `/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh`. No full UI run (the checkpoint after W16d does it). Then `pnpm types:check`, `pnpm lint:check` (CDP), `pnpm --filter @genie/ui lint:check` and `pnpm build`. Outputs to `w16d-*.txt` beside this file.

## Build order

1. `U/components/ledger-table/types.ts`: `dateField?: DateFieldText`.
2. `U/components/ledger-table/LedgerFilterPopover.vue`: `dates` branch with `DateField`; `range` branch keeps number inputs (split the single block into two `v-else-if`).
3. `R/components/list/ColumnMenu.vue`: the same split; add `id`s and labels; no CSS change expected (side by side, v1.1's layout).
4. `ColumnMenu.test.ts`.
5. The browser case in `form-kit.spec.ts`.
6. Runs, saved outputs, notes "Where it stopped".

## Decisions so far

- `range` stays a number input; only `dates` becomes the date field (the call in `slice-W16.md`).
- No `@interact-outside` until the browser test shows it is needed (reka's `isLayerExist` already treats a later portaled layer as inside).
- No Vitest for `LedgerFilterPopover` (no test infrastructure in `@genie/ui`, and the component is unused).
- No deviation row (v1.1 enhances its table date filter to the kit's field).
- `Transactions/Index.vue` untouched.

## Where it stopped (phase 2, built 2026-12-09, nothing committed)

- Built as planned, side by side (v1.1's `.fp-two`). `ColumnMenu.vue`: the `dates` branch is two `.col-filter-field` cells (label `for` a `useId`, the CDP's `DateField` with `class="w-full"`, `data-test="filter-from"`/`filter-to`, `label` From/To); `range` keeps number inputs. `components.css`: `.col-filter-field` shares `.col-filter-range label`'s rule; no layout change. `LedgerFilterPopover.vue`: the same split with `../date-field` (bound `:model-value="draft.x ?? ''"`, since `draft.x` may be undefined); `LedgerLabels.dateField?: DateFieldText` in `types.ts`.
- No `@interact-outside` was needed: the browser case proves a click in the calendar (month steps, a day) leaves the menu open, and Escape closes the calendar first.
- `ColumnMenu.test.ts` (6 tests) runs in jsdom with a `ResizeObserver` stub only; reka's real popovers work, no pass-through stubs.
- The UI harness serves `public/build`, so `pnpm build` was needed before the browser case (the first run failed on the stale build).
- Runs (outputs `w16d-*.txt`): ColumnMenu Vitest 6 passed; CDP Vitest 13 files, 80 tests passed; targeted `pnpm test:ui` desktop and phone on form-kit, columns, tables: 39 passed, 21 skipped, 0 failed; `pnpm types:check`, `pnpm lint:check` (CDP and `@genie/ui`) and `pnpm build` clean.

## Verifier fix (2026-12-09)

- `LedgerFilterPopover.vue`'s `dates` block: each field is a `<div>` with a sibling `<label :for="useId()">` (the box's name is "From" or "To"; the calendar button is outside any label). Each calendar button is named from its field's own label: `labels.chooseDateFor?.(field)` (new optional `LedgerLabels` member, so a caller translates the whole phrase, "Pilih tarikh untuk Dari"), else the English `"<dateField.choose> for <field>"`, e.g. "Choose a date for From". `labels.dateField` still carries the placeholder, the calendar's words and the base `choose`; the default is `CALENDAR_TEXT` and English when `dateField` is left out.
- `@genie/ui` gets component tests: `vitest.config.ts` (Vue plugin; Node by default, a test names `// @vitest-environment jsdom`), devDependencies `@vitejs/plugin-vue`, `@vue/test-utils`, `jsdom` (same versions as the CDP; `pnpm-lock.yaml` gains only those three entries under `packages/ui`), and `LedgerFilterPopover.test.ts` (5 tests: two date fields with boxes named From and To and no wrapping label around a button; buttons named for their field; the translated name; typed days applied as `YYYY-MM-DD`; `range` still number inputs).
- `deviations.md`: no row. The coordinator removed the one added here: v1.1's `KIT_ENHANCE` (`kit-fields.js:68-80`) shows every `input[type=date]` as DD/MM/YYYY with a calendar, so the table filter follows v1.1 (line 8).
- Runs: `@genie/ui` 12 files, 115 tests passed, lint clean; CDP `types:check` and `lint:check` clean; Dashboard `types:check` clean. Outputs `w16d-ui-vitest.txt`, `w16d-ui-lint.txt`, `w16d-types.txt`, `w16d-lint.txt`, `w16d-dashboard-types.txt`.

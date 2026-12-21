# W17 notes: column menus that open off-screen

## Cause

Not Edit Columns, and not W16d. Every column menu whose column has a `tip` never positions: `ColumnMenu.vue` wraps
`PopoverTrigger` in `HoverTip`, whose reka `Tooltip` is a `PopperRoot`. `PopoverTrigger` renders reka's `PopperAnchor`,
which calls `injectPopperRootContext()`: the nearest Popper root up the component tree, here the tooltip's, not the
popover's. So the header is set as the tooltip's anchor (twice), and the popover's Popper never gets an anchor:
floating-ui keeps its placeholder `translate(0, -200%)`.

- reka-ui 2.10.3: `dist/Popover/PopoverTrigger.js` (PopperAnchor unless `hasCustomAnchor`), `dist/Popper/PopperAnchor.js`
  (`injectPopperRootContext()` then `onAnchorChange(reference ?? currentElement)`).
- Present since W1 (86d4420a, which put `HoverTip` around the trigger). Only ColumnMenu nests a popper trigger in a
  HoverTip (ListTable's sort header, ListTabs, OfferStep, WhoStep, Members/Show wrap plain controls).

## Evidence (desktop, `/members`, zz spec, outputs `w17-repro-1.txt`, `w17-repro-c6cb8392.txt`)

- Tipped columns fail, whether default or turned on: Status (`stage`, default), Marketing (`consent`, default), Joined,
  City: `translate(0px, -200%)`, y < 0.
- Untipped position: Tier, Last Seen, Birthday, First Visit.
- Same results with c6cb8392's `ColumnMenu.vue` (written over HEAD's for one build and run, then restored with git
  restore; the only list-component diff between c6cb8392 and HEAD is that file's `dates` branch).

## Decisions

- Fix in `ColumnMenu.vue` (shared by every list page): a `PopoverAnchor` placed outside the `HoverTip`, so it binds to
  the popover's own Popper root, with `reference` = the header button (template ref). With a custom anchor,
  `PopoverTrigger` renders no `PopperAnchor`, so it no longer touches the tooltip's either.
- HoverTip's doc comment says a popper trigger in its slot needs its own anchor.

## Test and runs (outputs in `$CLAUDE_JOB_DIR/tmp/outputs/w17-*.txt`)

- `columns.spec.ts`: "All Members' Joined and Marketing menus, shown through Edit Columns, open on screen and filter",
  at desktop and phone. The file's desktop-only tests moved into `test.describe('Edit Columns')` with the skip, so the
  new test runs at both widths. Before the fix (HEAD's ColumnMenu built): 2 failed (`toBeInViewport`, ratio 0).
  After: 2 passed.
- After the fix, the zz probe: every column's menu at y=334 (Status, Marketing, Joined, City, Tier, Last Seen, ...);
  tips on Status and Marketing still under their headers.
- `pnpm test:ui specs/columns specs/tables specs/form-kit` (desktop, phone): 41 passed, 21 skipped (desktop-only on phone).
  Journeys members (`--no-deps`): 7 passed. Vitest 80 passed; types and lint clean.

## Round 2 (coordinator, after the verifier's PASS)

### 1. A menu taller than the room left (390 wide)

- All Members' State at 390x844: header 362..386 (after the edit), menu 496 tall; neither side has room (394 below,
  384 above), and reka only shifts sideways by default, so the menu ran past the window. The new test failed at phone:
  viewport ratio 0.91 (`w17-state-before.txt`).
- v1.1 (`shell.js` `fitBox`, applied to `.tl-pop`): no height cap. Below the anchor; flips above when there is room
  there; else moved into the window, 8px inside, over its anchor. Its list is capped (`.fp-list` 204px, 8.5 rows in
  `tablefilter.js`); ours stays at the design system's 280px.
- Decision: follow v1.1. `PopoverContent prioritize-position` (reka: flip before shift, shift on both axes), so the
  menu flips above when that fits, else moves up over its header. Backstop for a window shorter than the menu:
  `.col-filter { max-height: var(--reka-popover-content-available-height) }`. With the cross-axis shift on,
  floating-ui's `size` gives the whole window less the collision padding, so the list (already `overflow-y: auto` in
  the `.filter-pop` flex column) shrinks and scrolls; search, sort and footer stay in view.
- Probe (`w17-fit-probe.txt`): 390x844 menu 336..832 (over the header, as v1.1); 390x420 menu 12..408, 396 tall,
  list 199 of 588 scrolling, search and footer in view.

### 2. All Orders' Net Total never `is-filtered`

- `ORDER_FILTERS` lacked `net` (the server's `OrderColumn::filter()` has it as Money). `readFilters` skipped it;
  `writeFilter`'s default wrote it right, so the list filtered. Every other filterable column was there (`customer`
  reads through `member`). Members' `MEMBER_FILTERS` checked too: complete.
- Tests: `resources/js/transactions.test.ts` (new, readFilters/writeFilter: each kind, unknown keys, net round trip);
  `pages/Transactions/Index.test.ts`: every column with a filter has a kind in ORDER_FILTERS, and `filter[net]` reaches
  ListTable's `filters`. Without `net`: 4 failed; with it: pass.

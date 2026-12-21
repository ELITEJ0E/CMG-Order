# W17: column menus that open off-screen

Source: W16d's verifier, 2026-12-09 (plan.md, W17). Paths: C = `apps/cdp`.

## The bug, as found

- All Members (`/members`), at 1440 and 390. Turn on Joined (a `dates` filter) through Edit Columns, then click its header. The menu (`[data-test=column-menu-joined]`) stays at `transform: translate(0, -200%)`, at y = -556. Its buttons are off-screen, and clicks time out.
- The Marketing (`consent`, a `oneOf` filter) menu does the same in that session. W16d did not touch it.
- Tier and Last Seen position correctly.
- It reproduced twice, with the menus opened in different orders. It was not tried on `c6cb8392`, the commit before W16d.
- `translate(0, -200%)` is reka's floating-ui placeholder before its first position, so the popover's anchor was never measured (it was hidden, detached or zero-sized when the popover opened), or position updates stopped.

## Where to look

- `C/resources/js/components/list/ColumnMenu.vue:101-183`: `<Popover v-model:open>`, `PopoverTrigger` (the header), `PopoverContent align="start" :side-offset="6" :collision-padding="12"`. W16d changed only its `dates` branch (`cce18b81`).
- `C/resources/js/pages/Members/Index.vue`:
  - `:263` `picked = useShownColumns('cdp.members.columns.hifi', …)` and `:264` `visible`;
  - `:471` `<EditColumns v-model="picked" …>`;
  - `:476` the table's `:columns`;
  - `:216` the `consent` column and `:248` `dates('joined', …)`.
- `useShownColumns` and `EditColumns`: find them from those imports. A column shown through Edit Columns is mounted afresh, or re-keyed, after the change. Check whether the header that anchors the menu is replaced while the menu's anchor still points at the old element.
- `@genie/ui/components/popover` (reka `PopoverRoot`/`PopoverContent`).
- Other list pages built the same way (All Orders' Points Expire, shown through Edit Columns, positioned fine for the verifier), so compare what differs on Members: sticky header, horizontal scroll container, column order, or the header's own markup for those two columns.

## Steps

1. Reproduce in a throwaway spec (`C/tests/ui/specs/zz-*.spec.ts`; delete it when done). Check whether it also happens on `c6cb8392`, read-only: `git show c6cb8392:<path>`, or a detached worktree under `$CLAUDE_JOB_DIR/tmp`, removed afterwards with its test databases dropped (`bin/test-databases drop`). Don't stash or check out in this worktree.
2. Find the cause. Fix it where it lives, so every list page gets the fix, not only Members.
3. Test: a case in `C/tests/ui/specs/columns.spec.ts`. Turn on All Members' Joined and Marketing through Edit Columns, open each menu, and check that it is in the viewport and that its Apply works. Run it at desktop and phone. Add a Vitest test only if the cause lives in a pure function.

## Runs (through `/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh`)

- `pnpm build` before any browser run (the harness serves `public/build`).
- `pnpm test:ui` on `columns`, `tables`, `form-kit` and `members`.
- `pnpm test`, `pnpm types:check`, `pnpm lint:check`.
- No full UI run: the coordinator does that.

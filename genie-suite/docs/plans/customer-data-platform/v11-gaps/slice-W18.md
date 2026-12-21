# W18: Templates' pinned column at 390

Source: W17's verifier, 2026-12-09 (plan.md, W18). Paths: C = `apps/cdp`, P = `docs/plans/customer-data-platform/reference/CDP Prototype v1.1` (read only).

## The bug, as found

- WhatsApp Templates (`/messaging/templates`) at 390. The pinned Template column is 340px of a 356px scroll area. The Status, Category, From and Language headers sit under it or beyond it. A normal click on them is intercepted, and their menus open only from a 33px sliver.
- At 1440 the page is fine.

## v1.1

- `P/whatsapp-templates.html:68-77` (`onDraw`): the Template column takes the rest of the width, with no fixed width. Note is a fixed 240px and truncates. The table's `min-width` is the fixed columns plus **220px** for Template.
- `P/styles.js`: `table.grid-t tr > :first-child{position:sticky;left:0;…}` pins the first cell. The shadow shows only on an edge with more columns beyond it (`scrollCues` in `tablefilter.js`).
- So in v1.1 at 390, Template is about 220px wide, leaving room to see and click the next columns.

## Ours

- `C/resources/js/pages/Messaging/Templates.vue:62`: `{ key: 'name', …, width: 340 }`; Note at `:104`, `width: 240`.
- Other list pages' first columns, for comparison: Members 150, Orders 160, Changes 170, Rewards 220, Vouchers 250, Segments and Campaigns 260.
- `C/resources/js/components/list/ListTable.vue`: how `width` becomes the `colgroup` or `min-width`, and the pinned first column.

## Steps

1. Read how `ListTable` applies `width`, and whether a column can take the rest of the width (as v1.1's Template does) with a minimum.
2. Make Templates follow v1.1: Template takes the rest, with a 220px minimum; Note stays 240px. Use what `ListTable` already offers. If it has no "rest" option, add the smallest one that does it, and keep every other page's behaviour unchanged.
3. Check Segments and Campaigns (260) and Vouchers (250) at 390 too. If their pinned column also leaves no clickable header beyond it, say so in the notes, but don't change them unless v1.1's page for each does it differently. Name the v1.1 file and line.
4. Test: a case in `C/tests/ui/specs/columns.spec.ts` (or the Templates spec if there is one) at phone. The pinned column is at most about 220px, and the Status header's menu opens with a normal click and lies in view. It also runs at desktop: the Template column still fills the rest.

## Runs (through `/Users/bx.chiew/.claude/jobs/b1e5275c/tmp/locked.sh`)

- `pnpm build` before any browser run.
- `pnpm test:ui` on `columns`, `tables`, and any messaging or templates spec, desktop and phone.
- `pnpm test`, `pnpm types:check`, `pnpm lint:check`.

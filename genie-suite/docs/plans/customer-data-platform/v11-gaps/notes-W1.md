# W1 notes (tables and chips)

Read this and `slice-W1.md` after a compaction, before any code.

## Where things are

- `LedgerColumn` (`packages/ui/src/components/ledger-table/types.ts`): add `tip?: string`.
- `apps/cdp/resources/js/components/list/ListTable.vue`: headers are ColumnMenu (filter), `.data-tbl-sort` button (sortable), or label.
- `components/list/ColumnMenu.vue`: the PopoverTrigger button `.data-tbl-filter` (CSS `[data-state="open"]` at components.css ~280).
- `components/page/TipLabel.vue`: tooltip pattern (TooltipProvider delay 150, `.tip-box`, side bottom, align start, offset 10).
- Chips CSS: `.status-chip` components.css ~3161 (dot + ink on neutral fill: design system's, kept; shell.md:74), `.tchip` ~5161, `.mm-yes` ~4685.
- Stage colours: `stageColor` in `analytics.ts`, `--cdp-stage-*` in app.css.
- `formatDate` in `resources/js/i18n/index.ts`.
- Translations paused (AppTest skip): no lang entries needed.

## Prototype facts

- Header tip: `th[data-tip]`, hover anywhere on th, ink box below (shell.js 5389). No underline in proto.
- View tab tip: `data-tip` + `data-tip-h` on `.tl-vt` tabs (members.html 388-397, 432).
- T12 sweep (tablefilter.js 780-845): figure columns only get ↕; click: desc, again asc, third lets go (original order).
- Chips (theme-v12.js): stage `.chip.st.st-<stage>` on band tint; tier `.chip.tag.tier.tier-<x>` (bronze #f7efe7/#8a4b1f, silver #efeff4/#4b5563, gold #fef6dc/#946200, platinum #eef0ff/#3730a3); consent `.chip.st.st-consented` (green) / `.st-dnd` (muted); tag `.chip.tag` (fill, ink-2), `.pos` green.
- Short date: transactions.html 24-26 (`dshort`): no year when in the data's own year.
- All Orders (transactions.html) has no column tips. All Members' Joined uses dshort WITH year (members.html:22).

## Calls

- A header with both a tip and a column menu: HoverTip is the outer trigger, the menu's popover inside it; the open header is styled by `aria-expanded`, since the tooltip's `data-state` now sits on the button.
- A header with a tip has a dotted underline under its label (the design system's sign of a tip, as TipLabel); a view tab has none: the tab's own underline marks the chosen view.
- Stage chip: the design system's status chip (dot on a neutral fill, `shell.md:74`) with the dot in the stage's own colour and the word in ink, since Lapsing's gold fails text contrast.
- Tier chip colour comes from the tier's place in the ladder (1st bronze ... 4th platinum, beyond that the 4th), not its code: tiers are the Tenant's own.
- Tag chips (Order Channel, Can Be Messaged's Yes) build on the existing `.tchip`, with `--pos` and `--brand` tones.
- Terms are v1.1's `member-kpis.js`, adapted where the CDP's data differs (App Account, Joined, Acquisition Source, no Inactive status, push needs the app).
- Table sort follows T12: figures only, high to low first, a third click restores the table's own order; empty figures sort last.
- Voucher list tips drop " Modelled until voucher records exist." (our figures are counted); Rewards' tips drop "in the chosen dates" (the list has no dates); Use Rate on Rewards reads "of those claimed".
- Tips end with a full stop everywhere, though v1.1's Campaigns and Automations tips have none, so every tip reads the same.
- Opt-outs reads 14 days, not v1.1's 7 (HITL 101).
- Automations' Total Cost uses v1.1's tip for a Tenant with vouchers ("Messaging and voucher discounts this month"): ours always offers a voucher.
- All Vouchers has tips only on Value Given (v1.1's Discount Given); Held Now is copies held on an order, not v1.1's Outstanding, so it has none.
- All Members' All tab drops "as on Member Trends"; Reachable says SMS (and app push with the app), our Reachable rule; Closed drops Inactive (the CDP has none).
- All Members' Joined keeps the year (`members.html:22` writes it); only All Orders' Date and Points Expire use the short date.
- v1.1's All Orders draws its Date with the year though `dshort` leaves it out: followed the code, its comment (Ivy, 28 Nov) and OR-10. The parity test compares day-first order, year aside.
- The Segment builder's preview uses the StageChip too, so a stage reads the same on every table.
- Held headers: the line is the scroll region's top or the bottom of a stuck pinned bar (`[data-pinned-bar]` on the phone's top bar, `.wt-bar`, `.step-bar`, `.ms-tabs`, `.ac-bar`); only tables in the page's scroll region, so a slide-in (its own frame) is untouched.
- MemberOrders' `earning` is optional: the anonymised profile shows orders with no tier.
- `.status-dot` CSS removed: All Members was its only user.
- Dashboard `types:check` needs Wayfinder's generated files; copied them (gitignored) from the main checkout to run it.

## Progress

All rows built: SG-3, MB-1, MB-3, MB-17, CP list tips, SG-6, MB-24, SH-5, MB-4, MB-10, SG-5, SG-10, OR-10, OR-11, OR-12. types:check, lint:check, Dashboard types:check, the full desktop and phone UI suite and the journeys pass.

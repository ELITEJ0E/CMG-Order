# v1.1 gaps: Segments (SG)

Prototype paths are under `reference/CDP Prototype v1.1/`; ours under `apps/cdp/`. F3 and F3 fixes (`campaigns-v1.1.md` log, 2026-12-01) already built the Segment page's v1.1 header (Use in a Campaign, Edit Rule, ⋯ › Duplicate), its links row (Family, Members, Used In, Rule), Used In with Automations, the Dormant tiles, empty states, the trend tips and the teal fifth colour. None of that is repeated here.

`diff` v1.0 → v1.1: `segments.html` (script include, Compare name wraps), `all-segments.html` (Status column moved, Family as a chip), `seg-history.js` (Dormant figures: done in F3), `seg-model.js` (two new condition fields, eight audience Segments, `usedIn` from CAMPDATA: done in F3), `segment.html` (header, links, Used In, empty states: done in F3, see SG-1, SG-2), `builder.html` and `builder-frame.js` (the new-tab hand-off, the top-bar trail, chips), `compare-segments.html` (no change).

## Segment Performance (`segments.html` → `Pages/Segments/Compare.vue`, /segments)

No gaps. v1.1's only change is that a Compare Segments name wraps rather than being cut (`segments.html:217`), which is a style nit (see Notes).

## All Segments (`all-segments.html` → `Pages/Segments/Index.vue`, /segments/library)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| SG-1 | v1.1 moves Status to the second column, straight after Segment. Ours puts it last of the defaults. | `all-segments.html:23` | `Index.vue:78–87`, `DEFAULTS` 95 | UI only | S |
| SG-2 | Family shows as a quiet tag chip (`tagChip`). Ours is plain text. | `all-segments.html:25`; `shell.js:4051` | `Index.vue:62–71` (no `cell-family` slot) | UI only | S |
| SG-3 | The Sales a Month and Average Order headers have tips ("Members times average order times visits a month.", "Average member order value, before vouchers."). Ours has no header tips. These were in v1.0 too. | `all-segments.html:29–30` (`tablefilter.js:583–586` draws `c.tip`) | none (`LedgerColumn` has no tip field) | UI only | S |

## The Segment page (`segment.html` → `Pages/Segments/Show.vue`, /segments/{id})

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| SG-4 | The Members tab's caption also says how many can be messaged: "Showing 50 of N … matching the rule (R can be messaged), as at …". Ours leaves out the reach. | `segment.html:121–124` | `Show.vue:275–289` | existing data: `SegmentFacts::tally()` `anyChannel` (the builder's preview already reads it, `SegmentsController.php:258–275`) | S |
| SG-5 | Members tab, Can Be Messaged: "Yes" is a green tag chip (`chip tag pos`) and "No" is muted. Ours shows "Yes" as green text. | `segment.html:129` | `Show.vue:509` (`.mm-yes`, `components.css:4685`) | UI only | S |
| SG-6 | The figure columns of Breakdown (Members, Share, Average Order), Used In (Messaged) and Members (Last Seen, Visits, Lifetime Spend) sort from their headers with ↕/↓/↑. Ours has static headers. This is T12, also in v1.0. See Shared pieces. | `tablefilter.js:780–830` (`sortable`), applied to every `.tw` table; `segment.html:108,127,151` | `Show.vue:404–432, 448–471, 482–512` | UI only | S |

## Segment builder (`builder.html` + `builder-frame.js` → `Pages/Segments/Edit.vue`, /segments/create and /segments/{id}/edit)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| SG-7 | A builder opened from a Campaign in a new tab (`?from=campaign&tab=<id>`) does not move on after Save. It shows a done card: "Segment X Saved", "It is picked in your campaign. You can close this tab.", then View Segment and Close Tab. It also hands the new Segment back to the opening tab once, through localStorage `cdp.handoff`. Ours always goes to the Segment page, and the Campaign tab only reloads its list on focus. The pick, the toast and "Not saved yet" on the Campaign side belong to the Campaigns area. | `builder.html:137–139`; `builder-frame.js:179–220` (`handoff.send`, `done`); `campaign-builder.html:22, 951` (`listen`) | `Edit.vue:77–83`; `SegmentsController.php:113–118` (redirects to show); `WhoStep.vue:41` (plain `/segments/create` link); `Builder.vue:197–203` (`reread` on focus) | UI only (a query flag and a client hand-off; the controller's redirect stays) | M |
| SG-8 | New condition: **Usual daypart** is / is not Breakfast, Lunch, Tea, Evening, Late night. It backs v1.1's audience Segments "Orders at Tea", "Orders at Breakfast". Ours has no day-part fact. | `seg-model.js:49, 79, 84` | none (`app/Segments/Fact.php:13–43`; `ConditionEditor.vue`) | existing data: `cdp_member_profile.main_day_part` (dbt `marts/cdp_member_profile.sql:36,112`; read already by `MemberRecord.php:86`), labels from `DayPart` (breakfast, lunch, tea, dinner, supper) | M |
| SG-9 | New condition: **Menu category ordered** includes / does not include a menu category (Burgers, Chicken, Drinks, Sides). It backs "Buys from Burgers". | `seg-model.js:50–51, 80, 87` | none | new data: which menu categories each Member has ordered, as a Member fact. Order lines carry `category_id` (`stg_cdp__pos_order_lines.sql:9`), but no mart rolls it up per Member and the CDP has no category names. | L |
| SG-10 | Matching Members, Can Be Messaged: "Yes" is a green tag chip, as on the Segment page (SG-5). Ours shows green text. | `builder.html:93` | `Edit.vue:409` | UI only | S |

## Compare Segments (`compare-segments.html` → no page)

Not a gap: decided in `provisional.md` (Segment Performance, `compare-segments.html` row, "Not built") and unchanged in v1.1 (no diff). The only way in is the top bar's search: `shell.js:3200` lists it in `SUBPAGES`, which `pageIndex()` (`shell.js:3240–3254`) offers as a search result. `provisional.md` leaves the top-bar search out. No prototype page links to it: `all-segments.html` has no row ticks, and its comment says Segments are compared on Segment Performance. For the record, the page holds 2–4 Segments from `?s=` side by side, one card each: name (links to the Segment), rule text, then Members, Visits a Month, Average Order and Sales a Month, each a figure with a bar scaled to the largest Segment, and "As at <date>". "Back to Segment Performance" leads back.

## Reopened

- **Archive and Restore only over the builder** (`provisional.md`, The builder and the form kit, the "Duplicate, Archive, Restore" row). The reason given was "the Segment page has no place for them". v1.1's Segment page now has a ⋯ More actions menu (`segment.html:62–63`; ours `Show.vue:305–312`), so that place exists. v1.1's menu holds only Duplicate, so moving Archive and Restore into it is our call, not the prototype's.

## Shared pieces

| # | Gap | Prototype | Ours | Needs | Size |
|---|---|---|---|---|---|
| SG-11 | **Top-bar trail.** The top bar reads "All Segments / [segment tile] Segment", with the list linked, and shows the record's name once its header scrolls away (`tb-ent`). A builder declares its trail on its back link: `builder.html:24` `data-list="All Segments" data-kind="Segment" data-idt="seg"`. New in v1.1 (no `trailOf` in v1.0). It shows on every record page and builder: Campaign, Automation, Voucher, Member, Order, Banner, Referral, Tier. | `shell.js:3033–3061` (`trailOf`, `frameHead`) | `layouts/CdpLayout.vue:36–40` (just `title` and `backHref`); `Show.vue:293`, `Edit.vue:267` | UI only | M |
| SG-6 | **Sortable record tables** (T12). Every table inside a `.tw` sorts by its figure columns from the header; text columns do not. | `tablefilter.js:780–830` | none shared. `MeasureBreakdownCard.vue` and `RateRankCard.vue` sort on their own; the Segment page's tables do not. | UI only | S here, M as a shared piece |
| SG-3 | **List header tips.** `TABLE_FILTER` puts `c.tip` on a header as `data-tip`. | `tablefilter.js:583–586` | `@genie/ui` `ledger-table/types.ts` `LedgerColumn` has no tip, and `components/list/ListTable.vue` draws none | UI only (a `tip?` on `LedgerColumn`; `packages/ui` is shared) | S |
| SG-5, SG-10 | **The "Yes" tag chip** for Can Be Messaged (`chip tag pos`). Both Segment tables use `.mm-yes` text. | `shell.js:4051` `tagChip` | `components.css:4685` | UI only | S |

## Notes

- `provisional.md`'s Segment page row "Use in a Campaign: Opens New Campaign without the Segment chosen" is stale. F3 carries the Segment (`/campaigns/create?segment=`, `Show.vue:303`), so the row needs updating, not building.
- The builder Summary's "Lifetime spend, average" was left out by `provisional.md`. v1.1 only renamed it "Average Lifetime Spend" (`builder.html:42`), so that decision stands.
- v1.1's builder copy changes are small and not counted as gaps: the "Segment Name" section loses its caption, "Members match when all conditions are true.", Title Case for "Add Condition", "Can Be Messaged" and "Cannot Be Messaged", and the search placeholder "Search name or mobile". `Edit.vue:290, 299, 349, 370, 435, 443`.
- Compare Segments names: v1.1 lets a long name wrap (`segments.html:217` `.ct-n a{white-space:normal;overflow-wrap:anywhere}`). Ours cuts it with an ellipsis (`components.css` around 3753). This is a style change only.
- SG-8 build notes:
  - Add a `Fact::MainDayPart` read from `cdp_member_profile.main_day_part`, with `in`/`not_in` operators over `DayPart` values. `SegmentFacts` already joins the profile for `favourite_outlet` and `main_channel`, so follow that.
  - Add its labels to `segments.ts` (`conditionTokens`, `ruleText`, `lineText`) and the choices to `SegmentChoices`.
  - v1.1's five labels (Evening, Late night) differ from our `DayPart` (Dinner, Supper). Keep ours, as Main Day Part on All Segments and the Member page do.
- SG-7 build notes:
  - The hand-off is per browser (localStorage), keyed by a tab id that the Campaign builder puts in the "Build a segment" link (`from=campaign&field=seg&tab=T…`).
  - The Voucher builder has the same done card (`voucher-builder.html`, `handoff.send('voucher', …)`). Build both on one helper.
- SG-1: `ListTable` draws columns in the order of `columns` (`ListTable.vue:49`). The stored choice (`useShownColumns`) only says which columns show, so moving Status in `columns` moves it for everyone, including browsers that already store a choice.

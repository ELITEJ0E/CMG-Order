# W4 notes: form kit and settings sections

Worker notes for slice W4 ([slice-W4.md](./slice-W4.md)). Read this and the slice map after a compaction, before code.

## What exists (found 2026-12-07)

- CDP's kit select list already exists: `apps/cdp/resources/js/components/form/Dropdown.vue` (reka-ui popover + listbox, `.dd-trig`/`.dd-pop`, `icon` prop for a time's clock), used by 19 files; GoalStep's `HALF_HOURS` and TriggerStep's send time already pick times with it. `clockText` (9:00pm) in `@/messaging`.
- `@genie/ui` has `select` (shadcn on reka-ui; Dashboard's MultiSelectFilter only), `popover`, `switch`, `sonner`. No calendar.
- Dashboard calendar: `apps/dashboard/resources/js/components/filters/FilterCalendar.vue` (month/year native selects, Today foot, range tint; no keyboard), used only by `DateRangeFields.vue`; CSS `.filter-cal*` in `apps/dashboard/resources/css/hifi.css` ~3034–3190.
- Choice cards: `.ogrid`/`.ochip` in `apps/cdp/resources/css/components.css` ~5952–6036, markup `label.ochip > input[type=radio].sr-only + span.ochip-top(b + i.ochip-rad) + span(desc)`; every group's radios share a `name`, so arrows already move the choice natively.
- Save bars: `components/form/BuilderBar.vue` (`.step-bar.bbar`, slots `left` and default) used by `Pages/Messaging/Template.vue` (tile, `.bbar-name`, chips; save state + actions right). `StepBar.vue` for stepped builders.
- View sections: `.vstack`, `.vsec-hd`, `.vsec-note` in components.css ~10237; used ad hoc by Messaging Rules, Credits, Test Phones.
- Toasts: `toasts.ts` `showToast` (server flash with an undo URL) over `@genie/ui/components/sonner` `toast`.
- Prototype: `kit-fields.js` 576–936 (KIT_ENHANCE: date DD/MM/YYYY trigger + calendar, time list of half hours "9:00pm", select list), 384–410 (`.bpk` choice cards, `ochipGrid` columns), 478 (cardFootNav, words only); `shell.js` 5503–5516 (`.bvstack`, `.bvs-h`, `.bvr`, `.bk-go`, `.bsw`, `.bnote` CSS), 5651–5687 (`BK.vsec/row/go/note/sw/dialog`), 5529–5538 (`.bpk` CSS); `builder-frame.js` 123–133 (`.bbar`); `voucher-terms.html` 61–70 (named bar).

## Plan

1. `@genie/ui/components/calendar` `Calendar.vue`: one month, keyboard (arrows, Home/End, PageUp/PageDown, Shift for years), min/max, optional range tint, optional month/year pickers and a foot button (the Dashboard's). Dashboard's `DateRangeFields` points at it; `FilterCalendar.vue` and its inner CSS removed.
2. `@genie/ui/components/date-field` `DateField.vue`: typed DD/MM/YYYY input + calendar button opening the Calendar in a Popover; v-model ISO `YYYY-MM-DD` or ''.
3. CDP `components/form/TimeField.vue`: Dropdown with the clock, every `step` minutes, "9:00pm"; v-model `HH:MM`.
4. CDP select: DoNotMarketDialog's native select → Dropdown.
5. SH-13 CSS; SH-14 arrows out; SH-16 `components/settings/*`; VC-16 BuilderBar on edit pages.

## Signatures

- `@genie/ui/components/calendar`: `Calendar` props `selected?: Date|null`, `min?`, `max?`, `range?: {start,end}|null`, `pickers?: boolean` (native month and year selects, `data-native`), `foot?: {label, day}|null`, `text?: CalendarText`; emits `pick(day: Date)`; exposes `focusDay()`. `role="grid"` labelled "August 1990"; each day a button with `data-day="YYYY-MM-DD"`. Cell size `--cal-day` (32px default; the Dashboard's compare popover sets 28px). Keys: arrows, Home/End, PageUp/PageDown (Shift: a year). Helpers in `days.ts`: `isoDay`, `parseIsoDay`, `dmyText`, `parseDmy`, `sameDay`, `addDays`, `addMonths`, `clampDay`, `monthGrid`. `CALENDAR_TEXT` English defaults.
- `@genie/ui/components/date-field`: `DateField` (model ISO or ''), props `min`, `max`, `disabled`, `inputClass`, `class`, `text: DateFieldText {placeholder, choose, calendar}`; attributes go on the text box; the button is `[data-slot="date-field-pick"]`, aria-label "Choose a date".
- CDP `components/form/DateField.vue` (model `string|null`; `inp` box, CDP words) and `components/form/TimeField.vue` (`label` required, `id`, `step` minutes = 30, `min`, `max`, `invalid`, `disabled`, `testId`, `unset?` an empty first choice; model `HH:MM`; options `${testId}-${HH:MM}`).
- `components/form/Dropdown.vue`: the down arrow on the trigger opens it.
- `components/settings/`: `ViewSection` (`title`, `scope`; slots `action`, `badge`, default), `SettingRow` (`label`, `desc`, `value` (null: "Not set"), `stack`; slots default, `label`, `desc`), `GoRow` (`href`, `label`, `desc`, `value`, `to`, `external`), `SettingSwitch` (`name`, `disabled`, v-model; attrs on the Switch), `SettingNote` (`tone` info | warn | pos). CSS in components.css beside `.vstack` (`.vsec-card`, `.vrow-*`, `.vsw*`, `.vnote*`).
- `toasts.ts` `switchToast(name, on, undo)`: ":name turned on/off" with Undo.
- Save bars: `components/form/BuilderBar.vue` on Edit Terms (non-stepped Vouchers/Edit), Members/Edit, Loyalty/Edit, Referrals/Edit, Rewards/Edit, Content/Edit; their save buttons sit outside the form, `type="submit" form="<form id>"` (`voucher-form`, `member-form`, `loyalty-form`, `referral-rules-form`, `reward-form`, `content-form`). `.bbar-m` for a line beside the chips.
- UI tests: `fixtures.ts` `dmy(iso)`, `malaysianToday()`; `specs/form-kit.spec.ts`.

## Calls

Each changes what staff see.

1. **Time and select lists are the CDP's kit Dropdown**, not `@genie/ui`'s shadcn Select: the Dropdown already is the prototype's `renderDropdown` (19 files use it) and the Dashboard has no such field.
2. **One calendar for the suite**, in `@genie/ui`; the Dashboard's date range uses it, so it gains keyboard moves and the design system's hover, radius and a today ring. `FilterCalendar.vue` is gone.
3. **A typed date** is taken once whole (D/M/YYYY with `/`, `.` or `-`); a day that cannot be read goes back to the field's day on leaving it; a day outside min/max can be typed and is the server's to refuse (the calendar keeps to them).
4. **Voucher times are optional**, so their list starts with "Any time".
5. **The time field is 120px**, not the prototype's 104px, so "12:30am" fits beside the clock.
6. **The instant switch keeps the design system's colour**, not the prototype's green.
7. **The switch's toast is the page's** (`switchToast`), since the PATCH returns none: "Preselected in Send Test for Aina turned on", Undo turning it back.
8. **Products: the Mobile App stays "Managed in the Tenant Portal"** with an On/Off chip, not the prototype's switch (it is an entitlement).
9. **Message Credits keeps what was spent** (no prepaid credits yet), so no balance or Top Up go-row; its note is a `SettingNote`.
10. **Test Phones' note keeps "Up to 10 phones."**, which the prototype's lacks.
11. **Edit pages' save bars** name: Edit Terms the Voucher (tile, name, stage chip, "N already issued"; card titled with its name); Edit Details the Member by mobile number and Member ID (no chip: the page has no tier; adding one needs the controller); Loyalty "Loyalty Programme" with On/Off and which settings; Referrals "Referral Programme" with On/Off; a Reward its name and stage (a new one "New Claimable Voucher", no chip); a Banner or Pop-up its message (or "New Banner"), its kind and Shown/Hidden. The v1.1 Loyalty edit bar has a "Loyalty Rules" back button on the left instead; ours names the programme like the others, the top bar's back arrow already going back.
12. **Choice cards' arrow keys** come from native radios sharing a name; no script.
13. **Settings view sections have no export sheet** (untitled cards): their rows register nothing for the Excel export, as before.

## After the verifier (coordinator, 2026-12-07)

- Test Phones at 390: the actions kept to 62% of the row and ran under the name; they now keep their width (`.mac-row-v:has(> .tp-acts)`), the name wraps, and the column's label stays (v1.1 at 390). `form-kit.spec.ts` adds a phone under a long name and checks the name and line end before the actions.
- The review row's "Step N" lost its arrow (SH-14).
- Each date field's calendar button is named by its field ("Choose a date for Valid from"): the CDP `DateField` takes `label`.
- `form-kit.spec.ts` lint fixed.
- Calls 8, 9 and 11 (Products' Mobile App and Kiosk, Message Credits, Edit Member's and Loyalty's bars) are rows in `deviations.md`.

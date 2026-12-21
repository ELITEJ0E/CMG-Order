# Slice W4: form kit and settings sections (slice map)

Plan: [plan.md](./plan.md), row W4. The prototype's form kit is `kit-fields.js` (v1.1 changed 444 lines of v1.0's) and its settings view is `BK.vsec`, `BK.row`, `BK.go`, `BK.sw`, `BK.dialog` in `shell.js` (~5651 on). Ours: `.vstack` and `.vsec-hd` (`resources/css/components.css` ~9625–9641), already used with a heading's Edit and dialogs by `Pages/Messaging/Rules.vue`: start from that page's pattern.

## What to build

1. **Date, time and select controls** (SH-12): dates typed or picked as DD/MM/YYYY with a calendar in the design system's style, times picked from a list written "9:00pm", select lists drawn by the kit rather than the browser. `@genie/ui` has no date picker: build `DateField`, `TimeField` and a select there if the Dashboard's kit has none (check `packages/ui/src/components` first, and reka-ui's primitives, which the app already depends on), additive and used by the CDP now. Replace the browser's native controls in the files SH-12 lists.
2. **Choice cards** (SH-13) and **Back and Continue as words only** (SH-14).
3. **Settings pages as view sections** (SH-16, SH-20): each a stack of sections with a heading and a scope line, a card capped at 1080px, summary rows, go-rows and switches. One shared component set (e.g. `components/settings/ViewSection.vue`, `SettingRow.vue`) that W11 then uses for Loyalty Rules and Referral Rules: apply it here to **Products** (SH-20) and move **Messaging Rules**, **Message Credits** and **Test Phones** onto it if their v1.1 pages are drawn with `BK.vsec` (check each). Loyalty Rules and Referral Rules move in W11.
4. **An edit page names its record in the save bar** (VC-16): v1.1's Wave 2 rule; today's save bar is the card's footer with no name. Apply to every edit page that has a save bar (Edit Terms, Edit Member, the Loyalty and Referral edit pages, a Banner, a Reward, a WhatsApp template): the record's name and its chip (W1's chips).

## Gap rows

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-12 | **Form Standard controls.** Dates typed or picked as DD/MM/YYYY with a Beely calendar, times picked from a list shown as "9:00pm", Beely select lists, fields on a width ladder. Ours uses the browser's native date, time and select. | `kit-fields.js:68–81` (doc), `~576+` (`KIT_ENHANCE`) | native date: `components/campaigns/builder/GoalStep`, `WhenStep`, `WhereStep`, `components/member/AddMemberDialog`, `Pages/Loyalty/Edit`, `Members/Edit`, `Rewards/Edit`, `Vouchers/Edit`; native time: `WhenStep`, `Pages/Messaging/Rules`, `Vouchers/Edit`; native select: `components/member/DoNotMarketDialog` | UI only (the design system has no date picker: a new `@genie/ui` control) | M |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-13 | Choice cards: the radio dot at the left, two columns (three only when there are exactly three), and the group is a radio group that arrow keys move through. Ours puts the radio at the right and auto-fits columns. | `kit-fields.js:384` (`ochipHtml`, `.bpk`), `391` (`ochipGrid`) | `css/components.css:5415–5500` (`.ochip`, `.ogrid` `minmax(185px,1fr)`); used by TriggerStep, WhenStep, FollowUpDialog, Content/Edit, Members/Imports/Create, Messaging/Rules, Messaging/Template, Rewards/Edit, Vouchers/Edit | UI only | S |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-14 | Back and Continue carry words only (no arrows). | `kit-fields.js:478` | `Pages/Vouchers/Edit.vue:782–784`; `Pages/Members/Imports/Create.vue:458–461` | UI only | S |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-16 | **Settings view sections.** A settings page is a stack of sections, each with its heading and a scope line, a card capped at 1080px, summary rows, go-rows that open a sub-page, an instant On/Off switch that saves at once with an Undo toast, and a note line. Ours builds each settings page ad hoc from `Panel` and `.mac-row`. | `shell.js:5651` (`BK.vsec`), `5661` (`BK.go`), `5668` (`BK.sw`), `5687` (`BK.dialog`) | none (Products, Loyalty Rules, Messaging Rules, Referral Rules, Credits, Test Phones each their own) | UI only | M |

shell.md · ## Settings: Beely Products (`settings-products.html` → `Pages/Settings/Products.vue`, /settings/products)
| SH-20 | The page is one view section (SH-16): no page sub line; under "Beely Products" the scope line "A product that is off is left out of every page, menu and list."; the caption "Products bought with the CDP" is gone; the card is capped at 1080px. | `settings-products.html:21–41` | `Pages/Settings/Products.vue:28` (PageBar scope), `30` (Panel description) | UI only | S |

vouchers.md · ## Edit Terms, issued Voucher (`voucher-terms.html` → `js/pages/Vouchers/Edit.vue`, /vouchers/{id}/edit)
| VC-16 | The save bar does not name its record. v1.1 ("Wave 2, 28 Nov", as Back Office's `BK.edit`) puts the Voucher's tile, its name and its stage chip on the bar's left, with "N already issued", then Cancel and Apply Changes. The form card is titled with the Voucher's name. Ours shows "Edit Terms" in the top bar and an untitled card whose footer holds the save state and buttons. | voucher-terms.html:61-70, 92 | Edit.vue:507-514 (locked note), card footer | UI only | S |

## Tests to extend

- `specs/journeys/` saves through these forms (vouchers, loyalty, referrals, content, members): every journey must still pass, with its selectors moved to the new controls.
- A spec for the date and time fields (type a date, pick one, keyboard) in a new `specs/form-kit.spec.ts`.
- `pnpm types:check`, `pnpm lint:check` (the Dashboard's too if `packages/ui` changes), the full sweeps (axe names every control).

## What exists to start from (coordinator, 2026-12-07)

- `packages/ui/src/components/select/`: the shadcn-vue Select on reka-ui (`Select`, `SelectTrigger`, `SelectContent`, `SelectItem`, …). Use it for SH-12's select lists; style it to v1.1's `KIT_ENHANCE` select if it differs.
- The Dashboard's calendar: `apps/dashboard/resources/js/components/filters/FilterCalendar.vue` (used by `DateRangeFields.vue` and `PeriodFilter.vue`). If it can serve a single date, lift it into `@genie/ui` and point the Dashboard at it, as W3c lifted Export; otherwise build the date field on reka-ui's `DatePicker`/`Calendar` primitives in `@genie/ui`. One calendar for the suite either way.
- `provisional.md` was removed (2026-12-07); its "save bar: the card's footer" no longer stands. VC-16 follows v1.1.
- The Dashboard's checks if `packages/ui` changes: `pnpm types:check`, `pnpm lint:check` and `pnpm exec vitest run` in apps/dashboard.

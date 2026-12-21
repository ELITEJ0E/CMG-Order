# Slice W1: tables and chips (slice map)

Plan: [plan.md](./plan.md), row W1. Inventories: the area files beside this one (their **Shared pieces** sections say the same as below at more length).

## What to build (shared pieces first; pages pick them up)

1. **Header tips on list columns.** `tip?: string` on `LedgerColumn` (`packages/ui/src/components/ledger-table/types.ts`, shared with the Dashboard: optional, so nothing there changes), drawn by `apps/cdp/resources/js/components/list/ListTable.vue` as the design system's tooltip on the header (dotted underline as `TipLabel.vue` does). Then give every CDP list the tips its prototype list defines: the prototype's `TABLE_FILTER` column configs carry `tip` (`tablefilter.js:583–586`), per page in `members.html`, `transactions.html`, `all-segments.html`, `vouchers.html`, `campaigns.html` (54–62), `auto-campaigns.html` (50–54), `all-referrals.html`, `whatsapp-templates.html`, `rewards-catalogue.html`. Opt-outs' "7 days" reads 14 (HITL 101's default).
2. **View tab tips** on `components/list/ListTabs.vue` (v1.1 `.tl-vt` `data-tip`, `data-tip-h`): MB-1.
3. **Sortable plain record tables (T12).** One shared way (a composable or a small `SortTable` wrapper over `.data-tbl`) that makes a record table sort by its figure columns from the header, text columns not (v1.1 `tablefilter.js:780–830` `sweep`): a click sorts descending, again ascending; the sorted header shows its arrow as `ListTable` does. Apply to the tables the rows name (the Segment page's tables, Recency's bands, the Member page's What They Order and Points tables, Friends They Referred). A table paged on the server (the Member's Orders tab MB-16, the Order's Other Orders OR-7) is **not** this slice: W5 adds a server sort.
4. **Held table headers** (SH-5).
5. **Chips:** stage, tier, consent and tag chips as v1.1's `tagChip`, `stageChip`, `tierChip`, `consentChip` (`shell.js:4051–4073`), on our `.status-chip` / `.tchip` (`resources/css/components.css:3161`, `.mm-yes` 4685). One Vue component (e.g. `components/page/TagChip.vue`, or variants of an existing chip) so W5 and others reuse it. Apply where the rows say (All Members' Status, Tier, Marketing cells; All Orders' Order Channel and Tier; the Segment tables' "Yes").
6. **Short date:** no year when the date is in the current year ("20 Oct"), v1.1's rule (`transaction.html:24–27`). A `formatShortDate` beside `formatDate` (find it: `grep -rn "formatDate" apps/cdp/resources/js/i18n* apps/cdp/resources/js/*.ts`), used where v1.1 uses it: the order page, All Orders, the member page. Not every date in the app.
7. **The term registry** (v1.1's new `member-kpis.js`, 69 lines): one label and one tip per member and order term, in one TS module (e.g. `resources/js/terms.ts`), used by the list tips above for All Members and All Orders. W5 moves the Member and Order pages onto it; do not rewrite those pages here.

## Gap rows (from the inventories)

members.md · ## Recency Distribution (`recency-detail.html` → `Pages/Lifecycle/Recency.vue`, /lifecycle/recency)
| MB-24 | Members by Recency Band: Members, Share and Change sort from their headers (↕), as every record table in the kit does (T12) | `recency-detail.html:57-60`; `tablefilter.js:780-845` (`sweep`) | `Lifecycle/Recency.vue:184-206`: plain headers | UI only | S |

members.md · ## All Members (`members.html` → `Pages/Members/Index.vue`, /members)
| MB-1 | View tabs have no tooltips. In v1.1 each tab's definition shows on hover: All (open accounts only), each stage's rule, Reachable, New in the Last 28 Days, Closed | `members.html:341-352, 388-397, 432` | `components/list/ListTabs.vue:22-35`: no `tip` on `ListTab`; `Members/Index.vue:256-264` | UI only | S |

members.md · ## All Members (`members.html` → `Pages/Members/Index.vue`, /members)
| MB-3 | Column headers have no tooltips. v1.1 gives a tip (from `member-kpis.js`) to Mobile, Status, Orders, Sales, Average Order Value, Visit Cadence, Points Held, Referred By, Preferred Outlet, Preferred Order Channel, Acquisition Source, Acquisition Outlet, Joined, App Account and Marketing. The labels also follow the registry: **Sales** (ours *Total Spent*) and **Joined** (ours *Joined Date*) | `members.html:40-146` (`ttl:MT(...)`), `:495` (`th data-tip`); `member-kpis.js:26-61` | `Members/Index.vue:145-190`; `components/list/ListTable.vue:119-143` and `packages/ui/src/components/ledger-table/types.ts:35-48` have no tip field | UI only (a `tip` on `LedgerColumn` and in `ListTable`'s header) | M |

members.md · ## All Members (`members.html` → `Pages/Members/Index.vue`, /members)
| MB-4 | Status, Tier and Marketing cells are chips in v1.1: `stageChip` (a stage pill, Inactive and Anonymised too), `tierChip` (a tier pill) and `consentChip` (Consented, or the DND / No consent tone). Ours shows a dot plus the word, plain text and plain text | `members.html:57, 88, 146`; `shell.js:4056-4073` | `Members/Index.vue:396-405` (stage, consent), `:163` (tier) | UI only | S |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-10 | Consent ▸ Marketing is a **consent chip** (Consented / Do not direct market / No consent), with the DND source under it. Ours lists the agreed channels as text | `member.html:324-325` | `Members/Show.vue:357-369` | UI only | S |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-17 | Orders tab: the Points Earned header has a tip ("Points from the order's grand total at the <tier> rate of ×N per RM 1") | `member.html:390`; `member-kpis.js:64-67` | `components/member/MemberOrders.vue:28` | UI only (needs MB-3's header tip) | S |

orders.md · ## All Orders (`transactions.html` → `Pages/Transactions/Index.vue`, /transactions)
| OR-10 | Date column: the CDP's short date, new in v1.1: "20 Oct", with no year in the data's own year ("20 Oct 2025" otherwise). Ours always shows the year ("7 Dec 2026"). The same goes for Points Expire. | transactions.html:24-26,44,63 | Index.vue:52,79,108; i18n/index.ts:54-58 (`formatDate`, `dateStyle: 'medium'`) | UI only | S |

orders.md · ## All Orders (`transactions.html` → `Pages/Transactions/Index.vue`, /transactions)
| OR-11 | Order Channel cells are a quiet tag chip (`tagChip`), new in v1.1. Ours is plain text. | transactions.html:49; shell.js:4051-4054 | Index.vue:83 | UI only (`.tchip`) | S |

orders.md · ## All Orders (`transactions.html` → `Pages/Transactions/Index.vue`, /transactions)
| OR-12 | Tier cells are the tier pill (`tierChip`, coloured per tier), new in v1.1. Ours is plain text, and the app has no tier chip. | transactions.html:55; shell.js:4062-4066 | Index.vue:96 | UI only (new tier chip) | S |

segments.md · ## All Segments (`all-segments.html` → `Pages/Segments/Index.vue`, /segments/library)
| SG-3 | The Sales a Month and Average Order headers have tips ("Members times average order times visits a month.", "Average member order value, before vouchers."). Ours has no header tips. These were in v1.0 too. | `all-segments.html:29–30` (`tablefilter.js:583–586` draws `c.tip`) | none (`LedgerColumn` has no tip field) | UI only | S |

segments.md · ## The Segment page (`segment.html` → `Pages/Segments/Show.vue`, /segments/{id})
| SG-5 | Members tab, Can Be Messaged: "Yes" is a green tag chip (`chip tag pos`) and "No" is muted. Ours shows "Yes" as green text. | `segment.html:129` | `Show.vue:509` (`.mm-yes`, `components.css:4685`) | UI only | S |

segments.md · ## The Segment page (`segment.html` → `Pages/Segments/Show.vue`, /segments/{id})
| SG-6 | The figure columns of Breakdown (Members, Share, Average Order), Used In (Messaged) and Members (Last Seen, Visits, Lifetime Spend) sort from their headers with ↕/↓/↑. Ours has static headers. This is T12, also in v1.0. See Shared pieces. | `tablefilter.js:780–830` (`sortable`), applied to every `.tw` table; `segment.html:108,127,151` | `Show.vue:404–432, 448–471, 482–512` | UI only | S |

segments.md · ## Segment builder (`builder.html` + `builder-frame.js` → `Pages/Segments/Edit.vue`, /segments/create and /segments/{id}/edit)
| SG-10 | Matching Members, Can Be Messaged: "Yes" is a green tag chip, as on the Segment page (SG-5). Ours shows green text. | `builder.html:93` | `Edit.vue:409` | UI only | S |

segments.md · ## Shared pieces
| SG-6 | **Sortable record tables** (T12). Every table inside a `.tw` sorts by its figure columns from the header; text columns do not. | `tablefilter.js:780–830` | none shared. `MeasureBreakdownCard.vue` and `RateRankCard.vue` sort on their own; the Segment page's tables do not. | UI only | S here, M as a shared piece |

segments.md · ## Shared pieces
| SG-3 | **List header tips.** `TABLE_FILTER` puts `c.tip` on a header as `data-tip`. | `tablefilter.js:583–586` | `@genie/ui` `ledger-table/types.ts` `LedgerColumn` has no tip, and `components/list/ListTable.vue` draws none | UI only (a `tip?` on `LedgerColumn`; `packages/ui` is shared) | S |

segments.md · ## Shared pieces
| SG-5, SG-10 | **The "Yes" tag chip** for Can Be Messaged (`chip tag pos`). Both Segment tables use `.mm-yes` text. | `shell.js:4051` `tagChip` | `components.css:4685` | UI only | S |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-5 | Held table headers: a table taller than 360px keeps its header row in view while the page scrolls. Ours puts `position: sticky` on `th` inside a horizontal scroller, so it never holds. | `shell.js:5600` (`thStick`) | `css/components.css:18–21` (`.data-tbl-wrap` overflow-x), `81` (`th` sticky); `.data-tbl-pin` (25–35) is unused | UI only | M |

- **List column header tips** (All Campaigns, All Automations). The K8c inventory says "Not shown: the list kit has no header tips". But v1.1's list kit draws a definition tip on each figure column (`tablefilter.js` 583–586, `data-tip`). Two examples: Messaged, "Consented members messaged, across every send"; Total Cost, "Messaging, voucher discounts, bonus points and promotion spend" (`campaigns.html` 54–62, `auto-campaigns.html` 50–54). On the lists, these tips are the only place that says what each all-time or this-month figure counts. The Opt-outs tip's "7 days" would read 14 under HITL 101.

## Tests to extend

- `apps/cdp/tests/ui/specs/columns.spec.ts` (each list's columns): add that each list's figure columns carry their tip.
- A new `apps/cdp/tests/ui/specs/tables.spec.ts` (or extend `segment-page.spec.ts`): a plain record table sorts from its header both ways; a held header stays in view.
- `pnpm types:check` and `pnpm lint:check` in `apps/cdp`; the Dashboard's `types:check` too if `packages/ui` changes (`apps/dashboard`).
- Run the sweeps for the pages touched: `pnpm test:ui specs/sweeps -g '<page name>'`.

## Out of this slice

The Member and Order pages' headers and their own rows (W5), the measure kit (W2), the shell (W3).

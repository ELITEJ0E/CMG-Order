# Slice W5: the Member and Order pages (slice map)

Plan: [plan.md](./plan.md), row W5. Pages: `Pages/Members/Show.vue` (with `components/member/*`), `Pages/Members/Index.vue` (All Members), `Pages/Members/Imports/*` (Import), `Pages/Transactions/Show.vue` and `Index.vue`. Prototype: `member.html`, `members.html`, `import.html`, `transaction.html`, `transactions.html`, the term registry `member-kpis.js`, and in `shell.js` `idTile`, `initialsTile`, `entityLinks` (~4089), the chips (~4051–4073).

## What W1–W3 already give you

- `terms.ts` (one label and tip per member and order term), `TagChip`, `TierChip`, `StageChip`, `ConsentChip`, `HoverTip`, `useTableSort`/`SortTh`, `formatShortDate` (W1).
- The measure kit (W2) and the shell's top-bar trail and slide-in (W3): read their log lines in plan.md; the trail takes a page's record kind from `RecordHead`.

## What to build

1. **Both pages on `RecordHead`** (`components/page/RecordHead.vue`, which serves Segment, Voucher, Tier, Campaign and Automation pages): a member kind with an initials tile, an order kind with a grey tile and icon; the stage chip; the links rows (Member: Name, Tier, Joined, Referrals, Referred By; Order: Date with its day-part tip, Outlet and Channel each opening All Orders filtered to it, Member opening its slide-in, or Guest); the tabs under the header; the ⋯ More menu. `provisional.md`'s Member and Order heading rows record the v1.0 calls: update them to what is built.
2. **Every date on both pages** through `formatShortDate` (v1.1 `transaction.html:24–27`, `member.html:28–31`): the verifier of W1 found the Order page and the Member page's Orders and Points tabs still write the year.
3. **Server-side sorts** for the tables paged on the server: the Member's Orders tab (MB-16) and the Order's Other Orders (OR-7): a sort parameter on the reader (`OrderRecord::others` and the member's orders reader), every column sortable, back to page one on a sort, kept in the URL.
4. Every other row below, top to bottom as each page reads. Labels and tips come from `terms.ts`; extend it rather than typing a tip inline.

## Gap rows

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-6 | The record header is v1.0's mobile number with a sentence under it. v1.1 has the white record header: an **initials tile** (an ID tile with no name), the mobile, then a **stage chip** whose hover gives the Status tip with this member's rhythm (`BASIS`), and the actions at the right. Under it is the **links row** that replaces the caption: Name; Tier (links to the tier page, tip "Earns ×N points per RM 1 spent"); Joined <date> (tip "Joined through <source>"); **Referrals: N successful** (opens the Referrals tab); and **Referred By** (opens that member). The tabs sit straight under it, above the four figures | `member.html:273-295`; `shell.js:734-737` (`initialsTile`), `:4089-4117` (`entityLinks`) | `Members/Show.vue:136-145` (caption), `:273-301`, `:311` (tabs under the KPIs); `components/page/RecordHead.vue` is not used here and has no member or initials kind | Existing data. Stage, tier, join and referredBy are on the props already. Each link goes to the tier page (`/loyalty/tiers/{code}`). The successful-referral count needs a prop: `referrals.friends` holds only the latest rows | M |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-7 | The More button is now a ⋯ icon button ("More actions"), as on the other record pages. Ours reads "More ▾" | `member.html:278` | `Members/Show.vue:282` | UI only | S |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-8 | The KPI label is **Sales** (ours *Sales (Total Spent)*). The KPI tips come from the registry (`member-kpis.js`), so this page, All Members and the order page say the same thing | `member.html:298-305`; `member-kpis.js:28-35` | `Members/Show.vue:148-168` | UI only | S |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-9 | The Profile caption reads "Contact, consent, habits and sign-up, as at <date>". Ours: "Every field the CDP keeps on them", with no as-at date | `member.html:312` | `Members/Show.vue:314` | UI only (as-at date: `preferences.asOf` or today) | S |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-11 | Consent ▸ Can Be Messaged On shows the reachable channels as grey **chips**, then one muted line for each channel that can't be used ("No app push: no app account"). Ours: a ✓/✗ list with the reason in brackets | `member.html:326-330`, CSS `:437-438` | `Members/Show.vue:370-380` | UI only | S |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-12 | The Engagement group drops Status, Tier, Orders, Sales, Average Order Value and Points Held, which the header and the figures now show (28 Nov audit). It keeps Last Seen, Visit Cadence and App Account. Ours still repeats all six | `member.html:333-341` | `Members/Show.vue:392-437` | UI only | S |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-15 | Delivery Addresses: each address is a row with hairlines, the type in bold with a **Primary** pill, and the address on one comma-joined line. Ours: uppercase chips, with the address over four lines | `member.html:372-377`, CSS `:434-436` | `Members/Show.vue:531-548` | UI only | S |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-16 | Orders tab: every column of Order Transactions sorts from its header (Order No, Date, Order Channel, Outlet, Amount, Points Earned, Running Total, Points Expire). A sort applies to the whole list and returns to page 1; the running total stays tied to each order | `member.html:217-238, 386-394, 450-461`; `tablefilter.js:787-794` (`data-sort="self"`) | `components/member/MemberOrders.vue:22-31` (no `sortable`), `:57-66` (fixed sort) | Existing data: a sort parameter on `MemberRecord::orders` (`app/Customer/Members/MemberRecord.php:114`) | M |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-18 | Referrals tab: Friends They Referred columns now read Friend, **Status**, Invited, First Order (Status moved second). Ours: Friend, Joined, First Order, Status | `member.html:201-207` | `components/member/ReferralsTab.vue:102-131` | UI only | S |

members.md · ## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})
| MB-19 | Referrals tab with no referrals: one card titled **Referrals** with one muted line, "No referrals yet. Invites are sent from Refer a Friend in the Mobile App." or "This member has no app account, so they can't invite friends yet." Ours keeps the Friends They Referred card with "No friends have joined with their code yet." | `member.html:196-198` | `components/member/ReferralsTab.vue:99-100` | UI only (app account: `devices !== null` or a flag) | S |

members.md · ## Import Members (`import.html` → `Pages/Members/Imports/Index.vue` /members/imports, `Imports/Create.vue` /members/imports/create)
| MB-21 | Import History: Type is a tag chip | `import.html:177` | `Members/Imports/Index.vue:40-48` (plain text) | UI only | S |

members.md · ## Import Members (`import.html` → `Pages/Members/Imports/Index.vue` /members/imports, `Imports/Create.vue` /members/imports/create)
| MB-22 | New Import is relabelled in v1.1. Step 1's sections: **Import Type** (ours "What are you importing?"), **File** ("The file"), **Template Columns** ("Template columns (Customer profiles)"). Step 2's card is **Map Columns**, with no caption (ours "2. Check & map columns" with a caption). The mapper head reads **Required Fields**, with "Map N required fields to import" (ours "Required fields for <kind>", "…below…"). The table reads **File Column**, Sample Value, Beely Field, **Status**; then "Choose Field" and "Do Not Import". Summary has no caption (ours "Every row is checked"); the four rules are shorter; and the Columns row says "All required fields matched" | `import.html:28-35, 92-95, 99, 111-117, 124, 127` | `Members/Imports/Create.vue:164, 232, 256-257, 262-263, 275, 338, 378-380, 401-404, 417, 473, 483-486` | UI only | S |

members.md · ## Import Members (`import.html` → `Pages/Members/Imports/Index.vue` /members/imports, `Imports/Create.vue` /members/imports/create)
| MB-23 | Step 2's Status cells are chips: **Matched** (positive) and **Skipped** (the ended chip), beside Needs mapping. Ours: a green ✓ word and plain grey text | `import.html:97` | `Members/Imports/Create.vue:423-425` | UI only | S |

orders.md · ## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})
| OR-1 | Record header: v1.1 has the order's grey identity tile (receipt icon, `idTile('mem', null, 'txn')`) before the order number. Ours has no tile, and `RecordHead` has no grey member/order kind. | transaction.html:92; shell.js:654 (`txn` icon) | Show.vue:129-134; components/page/RecordHead.vue:17 (kinds seg, camp, auto, vch, tier) | UI only | S |

orders.md · ## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})
| OR-2 | The line under the title becomes the links strip (`entityLinks`): **Date** (its tip names the day part), **Outlet** (links to All Orders filtered to that outlet), **Channel** (links to All Orders filtered to that channel), **Member** (opens their slide-in) or **Customer: Guest order** (links to All Orders on the Guest tab). Ours is one comma-separated sentence, and only the Member ID is a link. Provisional's "Heading line" row describes v1.0's sentence; v1.1 replaced it. Keep the Member ID in place of the name (provisional). | transaction.html:81-93; shell.js:4089-4116 | Show.vue:135-139 | UI only (`/transactions?filter[outlet]=…`, `filter[channel]=…`, `filter[member]=walk_in` already work) | M |

orders.md · ## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})
| OR-3 | Order Details: v1.1 takes Outlet, Order Channel and Payment Status out of the card ("in the header" comment). Ours lists Outlet and Order Channel in the card and in the heading too. Provisional's "Order Details" row lists outlet and channel; v1.1 changed this. | transaction.html:108-116 | Show.vue:81-82 | UI only (once OR-2 lands) | S |

orders.md · ## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})
| OR-4 | Order Details: v1.1 gives Order Status, Service Type (our Order Type) and Day Part their registry tips, as dotted labels. Ours has no tips on any detail. | transaction.html:109,113,114; member-kpis.js:57-59 | Show.vue:164-168 (plain `<dt>`) | UI only (`TipLabel`) | S |

orders.md · ## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})
| OR-5 | Member card: v1.1 gives Tier ("Earns ×1.5 points per RM 1 spent."), Status (the stage's sentence plus "Last ordered N days ago, usually every N days"), Orders, Sales and Average Order Value their tips, and calls "Total Spent" **Sales** (the term used on the member page). Ours has no tips and says "Total Spent". | transaction.html:167-173; member-kpis.js:25-36 | Show.vue:344-376 | Existing data: the usual gap for Status's tip (`app/Customer/Moments/MemberRhythm.php`); `points.earnRate` is already on the props for Tier's tip | S |

orders.md · ## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})
| OR-6 | Other Orders: v1.1 rows open the order in the slide-in (`openRecord`), the whole row clickable. Ours links the order number only, with Inertia `Link` (a full page). | transaction.html:212,221-222 | Show.vue:398-399 | UI only (`RecordLink` or the list's row-open) | S |

orders.md · ## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})
| OR-7 | Other Orders: header sort, new in v1.1 (`data-sort="self"`). Each column sorts the whole list and goes back to page one. Ours has no sort, and the list is paged on the server. | transaction.html:181,233-240; tablefilter.js:787-794,815-827 | Show.vue:385-396; app/Customer/Orders/OrderRecord.php:232-244 (fixed `completed_at desc`) | Existing data (a sort param for `OrderRecord::others`) | M |

orders.md · ## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})
| OR-8 | Other Orders' columns: v1.1 has **Service Type** and **Points Earned** (registry labels). Ours shows Status in Service Type's place and heads the last column "Points". | transaction.html:182-183,217 | Show.vue:392,394,403 | UI only (`orderType` is on each row) | S |

orders.md · ## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})
| OR-9 | In the slide-in (`html.embed`), v1.1 hides the secondary columns so names stay on one line. Items loses Item Code, Category and Unit Price. Other Orders loses Outlet, Order Channel, Service Type and Points Earned. Ours shows all 9 item columns and 7 others columns in the 400px frame. | transaction.html:124-126,182-183,199 | Show.vue:176-209,385-408; css/components.css:6325+ (`html.cdp-embed` has no table rule) | UI only | S |

orders.md · ## All Orders (`transactions.html` → `Pages/Transactions/Index.vue`, /transactions)
| OR-13 | **Customer** column (off by default; Member in a brand chip, Guest in a grey chip; filter by Member or Guest). Ours has no such column: Member ID's menu filters Member/Guest. v1.1 made its cells chips. | transactions.html:54 | none (Index.vue:87-95 is Member ID) | UI only (`memberId === null`) | S |

orders.md · ## All Orders (`transactions.html` → `Pages/Transactions/Index.vue`, /transactions)
| OR-14 | **Payment** column (off by default, filter by method). Ours has none. Provisional's Edit Columns row explains only City, State and Outlet Type. | transactions.html:51 | none | Existing data (`PosOrderPayment.method`; `OrderLedger::row` does not read it) | S |

orders.md · ## Member Orders, Orders per Member, Median Visit Cadence, Repeat Rate (`member-orders` / `orders-per-member` / `visit-cadence` / `repeat-rate.html` → `ContributionMeasure.vue` (member-orders), `HabitsMeasure.vue`, /orders/habits/<same>)
| OR-16 | Median Visit Cadence's axis labels carry the unit ("0d", "5d", "10d"). Ours shows bare numbers ("0", "10", "20"). This was already the case against v1.0. | visit-cadence.html:16 (`fmtY`) | Pages/Orders/HabitsMeasure.vue:45 (`days.axis: formatNumber`) | UI only | S |

## Tests to extend

- `specs/slide-in.spec.ts` (a Member and an Order open in the slide-in: the new head inside it), `specs/journeys/members.spec.ts`, `specs/data.spec.ts` if it reads these pages.
- Pest: the readers that gain a sort (`tests/Feature/` for Members and Transactions: find the tests of `OrderRecord` and the member's orders).
- `pnpm types:check`, `pnpm lint:check`, the sweeps for Member profile, Edit Member, Order, All Members, All Orders, Import Members, New Import, Member Referrals, at both sizes.

# Slice W3: shell and slide-in (slice map)

Plan: [plan.md](./plan.md), row W3. Ours: `apps/cdp/resources/js/layouts/CdpLayout.vue` (its embed branch for the slide-in), `components/shell/CdpTopbar.vue`, the sidebar (find it from `CdpLayout.vue`), `components/shell/RecordSlideIn.vue`, `resources/js/records.ts`, `components/page/RecordHead.vue` (kinds `seg | camp | auto | vch | tier`), `Pages/Home.vue`. The prototype: `shell.js` (nav ~760–810, `trailOf` ~3027–3066, `idTile`/`entityLinks` ~4089, EMBED, `redraw` ~515), `slidein.js` (title bar 275–289, 307).

## What to build

1. **Product rail** (SH-1): the narrow rail left of the side menu: the merchant's logo, Back Office, Dashboard, CDP (current), Help at the foot. No suite app has one yet (the Dashboard's `DashboardRail.vue` is its side menu), so build it as a shared `@genie/ui` component the Dashboard can adopt later, used by the CDP now. Which products it lists follows the Tenant Portal's launcher rule (`apps/tenant-portal/config/portal.php`: the Tenant has the entitlement, the user holds one of the product's roles, and it has a URL), read from the signed-in `Identity` (`packages/genie-auth`). URLs: the CDP's config gains the Dashboard's (`GENIE_DASHBOARD_URL`), Back Office's (`GENIE_BACKOFFICE_URL`, shown to every staff user when set) and Help's (`GENIE_HELP_URL`), in `.env.example`; an item with no URL is left out. Record this as a call in `../hitl-details.md` under the v1.1 gap calls.
2. **One side-menu group open** (SH-2).
3. **Top-bar trail** (SH-3, SG-11): "All Segments / [kind tile] Segment" with the list linked, swapping in the record's name once the page's header scrolls away; on every record page (Member, Order, Segment, Voucher, Tier, Campaign, Automation, WhatsApp Template, Reward, Banner) and every builder. A page passes its trail to the layout; `RecordHead`'s kind gives the tile. The Member and Order kinds (an initials tile, a grey order tile) arrive in W5: give `RecordHead`'s tile a grey variant that takes an icon now, so the trail can use it.
4. **Slide-in** (SH-8 to SH-11): the record's tile before its name in the title bar; tabs pinned at the top of the frame, cards in one column, a wide table scrolling in its card; a dialog opened in the frame covers the whole window; a toast raised in the frame shows on the outer page with its Undo; the page behind redrawn as soon as a change is saved (shell Reopened: today it reloads on close; `provisional.md` "Record slide-ins" records the old call: update that row).
5. **Home** (SH-17, SH-18, shell Reopened): the Overall ROI card back (Campaigns are built: `app/Campaigns/CampaignPerformance.php`), New Banner or Pop-up in All Shortcuts, Automations in Jump Back In. SH-19: Set up referrals opens Referral Rules' view page.
6. **No italics** anywhere (SH-15).

## Gap rows

segments.md · ## Shared pieces
| SG-11 | **Top-bar trail.** The top bar reads "All Segments / [segment tile] Segment", with the list linked, and shows the record's name once its header scrolls away (`tb-ent`). A builder declares its trail on its back link: `builder.html:24` `data-list="All Segments" data-kind="Segment" data-idt="seg"`. New in v1.1 (no `trailOf` in v1.0). It shows on every record page and builder: Campaign, Automation, Voucher, Member, Order, Banner, Referral, Tier. | `shell.js:3033–3061` (`trailOf`, `frameHead`) | `layouts/CdpLayout.vue:36–40` (just `title` and `backHref`); `Show.vue:293`, `Edit.vue:267` | UI only | M |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-1 | **Product rail.** A narrow dark rail left of the side menu: the merchant's logo at the top, then Back Office, Dashboard and CDP (current, highlighted), and Help at the foot, each a Lucide icon with its name under it. The side menu loses its tenant tile to it. | `shell.js:1144–1152` (markup), `5409–5422` (`.prail`), `619–622` (icons) | `components/shell/CdpShell.vue`, `CdpRail.vue` (tenant tile in the menu header): none | New data: a Dashboard URL and a Help URL in config (`packages/genie-auth/config/genie-auth.php:29` has only `portal_url`); Back Office is not a suite app (link or leave out) | L |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-2 | Side menu keeps one group open: opening a group closes the others, and the current page's group opens on load. Ours lets several stay open and remembers them. | `shell.js:5557` (`oneGroup`) | `components/shell/CdpRail.vue:70` (`isOpen`, `sessionStorage cdp.rail.open`) | UI only | S |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-3 | **Top-bar trail.** A record or builder page's top bar reads "All Segments / [kind tile] Segment" with the list linked, and swaps in the record's name once its header scrolls away. A builder declares it on its back link (`a.crumb.back[data-list][data-kind][data-idt]`). Ours shows a back chevron and the kind only (Tier shows "Gold", not "Tier"). Same gap as SG-11 and the orders note. | `shell.js:3036–3066` (`TRAIL_IDT`, `trailOf`, `.tb-ent`), `1385–1391` (CSS), `5582` (`ehWatch`); `builder.html:24` | `components/shell/CdpTopbar.vue:87` (`<h1>` title), `trail.ts` (`previousStep`) | UI only (each page passes its list's href and label and its kind) | M |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-8 | Slide-in title bar shows the record's kind tile (or a member's initials) before its name. | `slidein.js:94–99`, `275–289`; `shell.js:186` (`icon()`) | `components/shell/RecordSlideIn.vue:159–170` (title only); `records.ts` `reportPage` sends the title only | UI only (the framed page also reports its kind) | S |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-9 | Slide-in body: tabs stay pinned at the top of the frame, cards stack in one column, and a wide table scrolls inside its card ("tight") rather than the frame. | `shell.js:71–162`, `313` (`tight`), `325` (`stick`) | `css/components.css:6325–6450` (embed rules: no sticky tabs, no one-column rule) | UI only | S |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-10 | A dialog opened inside a slide-in lifts out to cover the whole window (the frame posts it to the outer page), rather than being clipped to the frame. | `shell.js:260` (`lift`); `slidein.js:303` | none (`records.ts` messages: page, visit, changed, close) | UI only | M |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-11 | A toast raised inside a slide-in shows on the outer page, with its Undo. Ours renders the frame's own Toaster inside the frame. | `shell.js:253` (`__esToast`); `slidein.js:296` | `layouts/CdpLayout.vue:268` | UI only | S |

shell.md · ## Shell and shared pieces (`shell.js`, `slidein.js`, `kit-fields.js` → `layouts/CdpLayout.vue`, `components/shell/*`, every page)
| SH-15 | No italics anywhere. | `shell.js:5549` (`em,i,cite`) | `css/components.css:1992–1995` (`.list-none`), `11577–11585` (`.lf-v.na`); `components/member/MemberOrders.vue:79` | UI only | S |

shell.md · ## Home (`home.html` → `Pages/Home.vue`, /)
| SH-17 | All Shortcuts lacks **New Banner or Pop-up** ("Put a banner or pop-up in the Mobile App or Mini Program"). HITL 59 left it out because banners were not built; Content now is (`/content/create`). | `home.html:42` | `Pages/Home.vue` shortcuts; `types/cdp.ts:1253` (`HomeShortcut`); `app/Home/Http/HomeController.php:80–87` | UI only, plus a `banner` key gated as `ContentController` | S |

shell.md · ## Home (`home.html` → `Pages/Home.vue`, /)
| SH-18 | Jump Back In includes Automations (cyan sync tile). Ours records Campaign, Voucher and Segment only; its empty text names those three. | `shell.js:1257` (`REC` `'auto.html'`), `726–743` (tile) | `app/Home/RecordType.php`; `components/home/JumpBackIn.vue:41` | Existing data (`automations` table; record the visit from `Automations/Show` as the others do) | S |

shell.md · ## Setup (`setup.html` → `Pages/Setup.vue`, /setup)
| SH-19 | "Set up referrals" opens the Referral Rules view page, not its edit form (v1.0 had `?edit=1`). | `shell.js:13` (`CDP_SETUP`, `href:'referral-rules.html'`) | `app/Home/SetupStep.php:36` (`/referrals/rules/edit`) | UI only | S |

## Reopened

- **Home's Overall ROI card** (HITL 59, HITL 3: left out "while the Campaign module is paused"; `Pages/Home.vue:110–119` holds three cards). v1.1 keeps four cards (`home.html:130`, `campaigns.overall-roi`), and Campaigns are built: `app/Campaigns/CampaignPerformance.php` (figure `roi`, `$totals->roi()`), shown on `Pages/Campaigns/Performance.vue:67`. Existing data; M.
- **Slide-in reloads the page on close** (`provisional.md`, Record slide-ins: "a change saved in it reloads the page under it on close"). v1.1 redraws the page behind as soon as the change is saved (`shell.js:515` `redraw`; `slidein.js:307`). Ours: `RecordSlideIn.vue` `changed` → `router.reload()` on close. UI only; S.
- **New Banner or Pop-up shortcut** (HITL 59: banners not built). Built now: SH-17.
- **Products' Mobile App switch** (`handoff-hifi-v1.md:259`, D1: read-only, managed in the Tenant Portal; no Kiosk, `hitl-details.md:427`). v1.1 draws every product, Kiosk included, as an instant switch with Undo (`settings-products.html:15–41`). Recommend keeping D1; listed only because v1.1 restyled the row.

## Tests to extend

- `apps/cdp/tests/ui/specs/slide-in.spec.ts` (record slide-ins at both sizes): the title tile, a dialog over the window, the toast outside, the live redraw.
- `apps/cdp/tests/ui/specs/parity.spec.ts`: the sidebar is measured against the prototype (`cdpOnly`, the Campaigns group against v1.1): add the rail, one open group.
- A trail check on a record page and a builder (new `specs/shell.spec.ts`).
- `pnpm types:check`, `pnpm lint:check`, the full sweeps (every page changes).

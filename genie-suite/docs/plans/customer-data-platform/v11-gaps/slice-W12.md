# Slice W12: Campaigns, Automations, Messaging Setup (slice map)

Plan: [plan.md](./plan.md), row W12. Built to v1.1 in K1–K10 (`../campaigns-v1.1.md`, and the k8b, k8c, k9, k10 inventories): these are what those slices missed. W1 gave the list tips, W3 the slide-in pieces, W8 the builder hand-off (CP-13 to CP-15 done). Starter templates and their pre-fills are W13 (CP-9, CP-10, CP-11, CP-19, CP-41): leave them.

Shared pieces to build once: `components/campaigns/page/MessageFunnel.vue` (tips on steps and per-channel data tips on bars, the share-first drop line: CP-23, CP-24, CP-35, CP-36), `ChannelBreakdown.vue` (CP-26, CP-27, CP-37), the record slide-in's one-column layout for both pages (CP-30, CP-38), the voucher kind on both builders (CP-16, CP-21, CP-31, CP-34; campaigns Reopened), Mobile App gating (CP-22, CP-43, CP-45, through `Entitlement::MobileApp` as `CampaignsController::can`), whole-ringgit money on lists (CP-3, CP-33), the toast with Undo (CP-29, CP-42, CP-46).

## Gap rows

campaigns.md · ## All Campaigns (`campaigns.html` → `Pages/Campaigns/Index.vue`, /campaigns)
| CP-1 | Opened with `?view=roi` or `?view=rate` (Campaign Performance's Top 5 key), the toolbar names the view, "View: Overall ROI", with an × that clears it back to the plain list's columns and sort. Ours applies the view silently and has no way back but editing columns. | `campaigns.html` 109–110 (views); `tablefilter.js` 425–447, 526, 556 | `Index.vue` 194–203 (VIEWS), 301 (`ListBar`, no view chip) | UI only | S |

campaigns.md · ## All Campaigns (`campaigns.html` → `Pages/Campaigns/Index.vue`, /campaigns)
| CP-2 | Voucher and Channels (Edit Columns) have header filters in the prototype (`kind:'list'`); ours sort only. | `campaigns.html` 50–51 | `Index.vue` 151–160 | UI only | S |

campaigns.md · ## All Campaigns (`campaigns.html` → `Pages/Campaigns/Index.vue`, /campaigns)
| CP-3 | Attributable Sales and Total Cost read in whole ringgit ("RM 19,230", `F.m`); ours to the sen ("RM 184.00"). Same on All Automations. | `campaigns.html` 61–62; `campaigns-data.js` 352 | `Index.vue` 176–184 (`formatMoney`) | UI only | S |

campaigns.md · ## Add Campaign (`add-campaign.html` → `Pages/Campaigns/Goals.vue`, /campaigns/create)
| CP-4 | The cover bar names the Automation as an entity link (cyan automation glyph, underlined name) that opens the Automation's **slide-in**; ours is a plain link to the full page | `add-campaign.html` 42, 70–73, 100–103 | `Goals.vue` 163, 167 | UI only (`records.ts` kind `automation` exists) | S |

campaigns.md · ## Add Campaign (`add-campaign.html` → `Pages/Campaigns/Goals.vue`, /campaigns/create)
| CP-5 | Duplicate a past campaign: each option in the campaign dropdown carries its goal's name as a sub line | `add-campaign.html` 83 | `Goals.vue` 55 (label only) | UI only (`past[].goal` is on the props) | S |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-6 | The back link of a new Campaign reads "Back to Add Campaign" and opens the goal picker; ours goes back to All Campaigns | `campaign-builder.html` 937 | `Builder.vue` 236 | UI only | S |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-7 | Cover notice on the Goal step (L272): when an Automation that is on already covers the goal (Win Back, First-Timers), an info notice "{Automation} already messages these members …. A one-off leaves out members it messaged in the last 14 days." with **Edit {name}** and **Create One-Off Campaign** (hides it; `&oneoff=1` from the picker skips it) | `campaign-builder.html` 330–332, 338, 236 (`oneoff`) | none (`GoalStep.vue`; the picker's bar has it, `Goals.vue` 159–181) | existing data (the covers the Goals page gets from `CampaignBuilderController` ~93) | S |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-8 | After Change goal, a "Kept from before: name, outlets, channels and their text, timing, occasion. The segment, offer and message were set for this goal." notice with **Start fresh** | `campaign-builder.html` 128–140, 342–343, 795 | none (`Builder.vue` 84–112 keeps silently) | UI only | S |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-12 | Each Segment in the dropdown shows "N members" under its name | `campaign-builder.html` 433 | `WhoStep.vue` 21 (name and group only) | existing data (the Segment's latest run count, as All Segments shows) | S |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-16 | The voucher's kind and terms: the dropdown shows each voucher's kind under its name; once picked, a hint "{kind}, valid N days, usable at …" (with "({outlet} only)" or "(only at {daypart})" for those goals); the Summary's Voucher row and Review's Offer row carry the kind as their sub line | `campaign-builder.html` 451–457, 677, 609 | `OfferStep.vue` 30 (name only), `SideCards.vue` 50, `ReviewStep.vue` 71 | existing data (the Voucher's kind and validity; K8c's follow-up already names the kind in the Flow's Offer box) | S |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-17 | Channels' caption: "in this order" carries a tip: "Members receive one message on the first selected channel that can reach them. Unreachable members fall back to the next selected channel in your Messaging Rules order." | `campaign-builder.html` 497–498 | `MessageStep.vue` (Channels `#description`, no tip) | UI only | S |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-18 | Links out of the builder open in a new tab, so the work stays: Change order, Manage templates, Messaging Rules (When's Message Limits, Reach & Cost's excluded list, the opted-out readiness row), Message Credits. Ours opens Change order and every Messaging Rules link in the same tab (the leave guard then asks) | `campaign-builder.html` 323 (`MSG_RULES`), 498 | `MessageStep.vue` (Change order `Link`), `WhenStep.vue` (Messaging Rules `a`), `SideCards.vue` (Messaging Rules `a`), `ReadinessCard.vue` (`Link`) | UI only | S |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-20 | The Goal in the links row is a link that opens All Campaigns filtered by that goal (tip "Filter All Campaigns by this goal"). Ours is plain text, and All Campaigns takes no `?goal=` preset (only `?segment=`). | `cp.js` 371, 393, 836; `campaign.html` 88; `tablefilter.js` 456–462 (`urlFilters`) | `Pages/Campaigns/Show.vue` 453; `Pages/Campaigns/Index.vue` 206–208 | UI only | S |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-21 | The links' tips: Segment reads "Open segment (N members)", Voucher "Open voucher (its kind)". Ours read just "Segment" and "Voucher". | `cp.js` 391–397, 837–838, 1101, 1137, 1172–1173 | `Show.vue` 456–461; `app/Campaigns/Http/CampaignPage.php` 196–198 (no member count sent) | Voucher kind: UI only (`campaign.voucher.kind`). Segment members: existing data (the Segment's latest run count) | S |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-22 | Without the Mobile App the prototype drops every voucher part: the Voucher slot (and its "Message only"), Draft's Voucher row, and a self-promote Campaign's Vouchers Used tile and Discount Given row. Ours always shows "Message only" and Vouchers Used, because the page gets no Mobile App flag. | `cp.js` 355, 838, 1101, 1108, 1124–1125, 1138, 1213 | `Show.vue` 462, 313–316; `DraftSoFar.vue` 75–81 | New prop from existing data (`Entitlement::MobileApp` gate, as `CampaignsController::can` line 54) | S |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-23 | From Message to Order has no tips. In the prototype each step name and the Response Rate lead carry the registry's tip. Each bar has a data tip by channel: Members Messaged and Ordered After per channel; Sent per channel with WhatsApp Delivered under it and "Not reported" under SMS and push; Used the Voucher per channel. This tip is the only place a sent Campaign's Overview shows WhatsApp Delivered. | `cp.js` 848–863; `campaign-kpis.js` 152–215 (`tip`); `shell.js` 1785–1798 (`step.data`, `.rf-tip`, `.dtip`) | `components/campaigns/page/MessageFunnel.vue` (no tips); `Show.vue` 225–244 | UI only (`figures.byChannel.funnel`, the sends' `counts.whatsappDelivered`) | M |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-24 | The funnel's drop line leads with its share, then the count: "0.5% failed (26)", "68.2% did not order (3,554)". Ours shows the count alone ("5 did not order"). | `shell.js` 1781–1782 (`pctFirst`); `cp.js` 584 | `MessageFunnel.vue` 37–42 | UI only | S |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-25 | By Send: a send still going out shows its status chip (Sending, or Paused when held) beside its name. Ours shows the name only. | `cp.js` 664 | `components/campaigns/page/CampaignBreakdown.vue` 78 | UI only (`send.status`) | S |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-26 | By Broadcast Channel: the channel's name sits on a soft bar sized to its Attributable Sales, as the measure kit's breakdowns have. Ours shows the plain name. | `cp.js` 654, 694, 704 | `components/campaigns/page/ChannelBreakdown.vue` 72 (the measure kit has `data-tbl-bar`: `components/measure/MeasureBreakdownCard.vue` 272) | UI only | S |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-27 | In the prototype, WhatsApp's Failed cell opens a tray under its row: "Why It Failed / Messages / Share", ranked, with the buttons "View N Failed Members" and "What Each Reason Means". Ours always lists the reasons in a box under the table, with counts only: no Share and neither action. | `cp.js` 700–714, 1304–1311 | `ChannelBreakdown.vue` 51–56, 79–84 | Share and the tray: UI only. View Failed Members: existing data (`whatsapp_deliveries` status and reason), but no members list filters on it yet. What Each Reason Means: new content (help text per reason) | M |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-28 | Cost and Return lacks "Cost per New Member" (Total Cost ÷ the Goal Result's new members), between Total Cost and Attributable Sales. | `cp.js` 1110 | `Show.vue` 260–272 | UI only (`figures.goal.figure`, the sign-ups goal's members) | S |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-29 | The action toasts. Prototype Pause: "{name} paused. N queued messages are held until you resume.", with Undo. Prototype Resume: "{name} resumed. The N held messages are going out.", with Undo. Cancel Send's toast has an "All Campaigns" link. Ours uses fixed sentences with no name, no count, no Undo and no link. | `cp.js` 1272–1279; `campaign.html` 98–101, 109 | `app/Campaigns/Http/CampaignStateController.php` 26–51 | Existing data: the queued count (`BroadcastMessages::progress`, already in the sends' `counts`); Undo through `CampaignsController::toast($undo)` (K8c) | S |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-30 | The slide-in keeps one column in tab order. Overview: the live send's card first, then the page's cards, then the stage card (Next Message, Just Sent, First Message) and Next Step, with the Preview after the first card on Scheduled. Breakdown has no rail cards, and its tabs are named "By Send" / "By Channel". Set-up ends with the message Preview for a running, ended or announcement Campaign. A Draft's Preview follows Set So Far, then Draft Summary. Ours puts the whole rail under the main column on every tab, and a sent Campaign's slide-in never shows its message. (The Automation slide-in is CP-38.) | `cp.js` 362–363, 763–765, 802–819, 871, 908–911, 1153, 1161 | `Show.vue` 467–777; `resources/css/components.css` 12150–12180 (`.rec-cols` one column under 1200px; no `cdp-embed` rule for the rail) | UI only (`template`, `plan`, `blanks` are on the props) | M |

campaigns.md · ## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})
| CP-31 | Set So Far's Voucher row shows the voucher's kind as a line under its name (rule 92). Ours shows the name only. | `cp.js` 225, 1213 | `components/campaigns/page/DraftSoFar.vue` 54 | UI only (`campaign.voucher.kind`) | S |

campaigns.md · ## All Automations (`auto-campaigns.html` → `Pages/Automations/Index.vue`, /automations)
| CP-32 | Voucher and Channels (Edit Columns) have header filters in the prototype; ours sort only. (K8c's inventory lists them as filters.) | `auto-campaigns.html` 48–49 | `Automations/Index.vue` 101–102 | UI only | S |

campaigns.md · ## All Automations (`auto-campaigns.html` → `Pages/Automations/Index.vue`, /automations)
| CP-33 | Attributable Sales and Total Cost in whole ringgit in the prototype; ours to the sen (see CP-3). | `auto-campaigns.html` 52–53 | `Automations/Index.vue` 105–106 | UI only | S |

campaigns.md · ## Automation page (`auto.html` + `campaign-page.js` `pageAuto` → `Pages/Automations/Show.vue`, /automations/{id})
| CP-34 | Header links row: the Voucher link's tip carries the voucher's kind ("Voucher: RM 5 off"); ours reads only "Voucher". | `campaign-page.js` 391–392 (`linkCell` note), 970 | `Automations/Show.vue` 235 | existing data (the Offer's kind, already named in the Flow's Offer box) | S |

campaigns.md · ## Automation page (`auto.html` + `campaign-page.js` `pageAuto` → `Pages/Automations/Show.vue`, /automations/{id})
| CP-35 | Response Rate This Month: each step's name and the lead's label carry the KPI registry's definition tip, and each bar opens a data tip of the step by channel (Sent per channel with WhatsApp's Delivered under it and "Not reported" for SMS and push; Ordered After per channel). Ours has no tips. | `campaign-page.js` 975–987; `shell.js` 1795–1806 (`step.data`, `dtip`) | `MessageFunnel.vue` 20–49; `Automations/Show.vue` 94–106 | existing data (`ChannelBreakdown`'s per-channel funnel `FigureSplit.funnel`, already on the page for Breakdown; WhatsApp delivered from the deliveries mart) | M |

campaigns.md · ## Automation page (`auto.html` + `campaign-page.js` `pageAuto` → `Pages/Automations/Show.vue`, /automations/{id})
| CP-36 | Response Rate This Month's step lines: the prototype draws no rate line on an Automation (`rates:false`: Ordered After of Sent *is* the Response Rate above), and the drop leads with its share, "73.0% did not order (978)". Ours shows "40.0% of sent" and "6 did not order". | `campaign-page.js` 989; `shell.js` 1785–1790 (`pctFirst`) | `MessageFunnel.vue` 31–44 | UI only | S |

campaigns.md · ## Automation page (`auto.html` + `campaign-page.js` `pageAuto` → `Pages/Automations/Show.vue`, /automations/{id})
| CP-37 | Breakdown, By Broadcast Channel: first column "Broadcast Channel" with a soft bar behind each name scaled to its Attributable Sales, rows sorted by sales; a push row's Failed reads "—" with the tip "Push services do not report failures". Ours: "Channel", no bar, channel order, push Failed "0". | `campaign-page.js` 693–708 (`chanTable`, `nameCell` 666) | `ChannelBreakdown.vue` 51–74 | UI only | S |

campaigns.md · ## Automation page (`auto.html` + `campaign-page.js` `pageAuto` → `Pages/Automations/Show.vue`, /automations/{id})
| CP-38 | In the record slide-in (`html.embed`), the page is one column: the Automatic Schedule card only on Overview, after its cards; Breakdown and Set-up carry no rail card; Set-up adds the message Preview (the WhatsApp/SMS/push it sends); Breakdown tabs read By Month, By Channel, Recent. Ours stacks the rail under every tab, has no Preview anywhere on the Automation page, and keeps the long tab names. | `campaign-page.js` 805–821 (`embedBody`), 1017–1018 (`rail2` with `previewCard`), 1005–1006 | `Automations/Show.vue` 242–310; `components.css` 12150–12180 (`.rec-cols` stacks) | new prop from existing data (the Automation's message columns and template, for `MessagePreviewCard`) | M |

campaigns.md · ## WhatsApp Templates (`whatsapp-templates.html` → `Pages/Messaging/Templates.vue`, /messaging/templates)
| CP-39 | No **All** tab: v1.1's status tabs start with All (the default, sorted by Status, Approved first); ours opens on Approved, sorted by name, so a Waiting or Rejected template is hidden until its tab is picked | `whatsapp-templates.html:66-67`, `tablefilter.js:522` (`['all'].concat(T.items)`) | `Templates.vue:97,100,114-123` | UI only | S |

campaigns.md · ## WhatsApp Templates (`whatsapp-templates.html` → `Pages/Messaging/Templates.vue`, /messaging/templates)
| CP-40 | Status and Language column filters missing (v1.1: every column but Template, Updated and Note is a `list` filter; ours filters Category and From only) | `whatsapp-templates.html:59,63` | `Templates.vue:56-85` | UI only | S |

campaigns.md · ## Messaging Rules (`messaging-settings.html` → `Pages/Messaging/Rules.vue`, /messaging/rules)
| CP-42 | Saving Edit Limits gives no Undo: v1.1's dialog saves in place with an Undo toast that puts the old limits back | `messaging-settings.html:42-44` (`undo:function(){ keep(was); }`) | `Rules.vue:91-133`; `MessagingSettingsController.php:102` (toast, no Undo) | UI only (PUT the old values) | S |

campaigns.md · ## Messaging Rules (`messaging-settings.html` → `Pages/Messaging/Rules.vue`, /messaging/rules)
| CP-43 | Opt-outs: Notifications Off in the App shows for a Tenant without the Mobile App (v1.1 drops the row, as it drops STOP by SMS without SMS) | `messaging-settings.html:31-33` (`PRODUCTS.broadcastShown('App push')`) | `Rules.vue` template, the third opt-out row (no `v-if`) | existing data: the Mobile App entitlement | S |

campaigns.md · ## Message Credits (`message-credits.html` → `Pages/Messaging/Credits.vue`, /messaging/credits)
| CP-44 | Each paid channel's rate per message is not shown (v1.1: "(RM 0.38 each)", "(RM 0.10 each)"; the deck names both rates); ours says only "billed as each is delivered / sent" | `message-credits.html:22-23` | `Credits.vue:26-34` | existing data: the gateway's rate (`SendCost`, the SMS and WhatsApp gateways) | S |

campaigns.md · ## Message Credits (`message-credits.html` → `Pages/Messaging/Credits.vue`, /messaging/credits)
| CP-45 | The Push Notification row shows for a Tenant without the Mobile App (v1.1 filters it out) | `message-credits.html:17` (`PRODUCTS.broadcastShown`) | `MessagingSpend.php:44-46`, `Credits.vue:50` | existing data: the Mobile App entitlement | S |

campaigns.md · ## Test Phones (`test-phones.html` → `Pages/Messaging/TestPhones.vue`, /messaging/test-phones)
| CP-46 | No Undo on add, remove or the Preselected switch (v1.1: each toasts with Undo; the switch toasts at all, ours is silent) | `test-phones.html:15-16,37-40,58` | `TestPhones.vue` script 41-45; `MessagingSettingsController.php:59,67,74` | UI only (re-add, re-flip) | S |

## Reopened

- **List column header tips** (All Campaigns, All Automations). The K8c inventory says "Not shown: the list kit has no header tips". But v1.1's list kit draws a definition tip on each figure column (`tablefilter.js` 583–586, `data-tip`). Two examples: Messaged, "Consented members messaged, across every send"; Total Cost, "Messaging, voucher discounts, bonus points and promotion spend" (`campaigns.html` 54–62, `auto-campaigns.html` 50–54). On the lists, these tips are the only place that says what each all-time or this-month figure counts. The Opt-outs tip's "7 days" would read 14 under HITL 101.
- **K8b: the voucher kind under each voucher.** K8b left it out because "the builder's voucher list has id and name only". The K8c follow-up now names the Voucher's kind in the Flow's Offer box, so the data is there. CP-16 asks for the kind on both builders. CP-31 (Draft), CP-21 and CP-34 (link tips) ask for the same kind.


## Tests

The UI seed has no Sending, Paused, Ended, self-promote or announcement Campaign (the auditor checked those from source): add them to `tests/ui/database.php` and `pages.ts`, so their pages are swept and checked. Pest for any reader or endpoint changed; `specs/journeys/{campaigns,automations,campaign-performance}.spec.ts`.

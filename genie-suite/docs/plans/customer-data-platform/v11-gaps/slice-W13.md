# Slice W13: starter WhatsApp templates and pre-fills (slice map)

Plan: [plan.md](./plan.md), row W13. Built on HITL 109's default unless the user answered otherwise (read `../hitl.md` and `../hitl-details.md` #109 first): a starter library in code; each Tenant gets the 12 as drafts marked *Beely starter*, submitted through the gateway when its WhatsApp account is connected (the fake gateway approves in dev and the UI tests); each goal's and trigger's pre-fill picks its starter once approved and falls back to today's behaviour until then. Also a prebuilt Segment for every goal (CP-9; `AutomationTrigger::prebuiltSegment` holds v1.1's trigger mapping, F3); Orders at Tea needs W7's Usual daypart condition.

## Gap rows

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-9 | A goal pre-fills a Segment for every goal: Fill a quiet time → Orders at Tea, Increase average spend and Festive → Active members, Promote a menu item → Buys from Burgers, Send an announcement → All consented members (deck assumption 15). Ours pre-fills only Win Back, First-Timers, Regulars and One outlet, as the CDP has no Prebuilt Segment for the rest | `campaigns-data.js` 139–150, 59–66 | `campaignBuilder.ts` 67–99 (`defaults`), `Builder.vue` 54–60 | new data (Prebuilt Segments "All consented members" and "Active members" at least; the daypart and item ones need a rule per Tenant) | M |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-10 | A goal (and a trigger) pre-fills its starter WhatsApp template: Come back soon, Reminder, New on the menu, Festive greetings, Opening hours (announcement), Welcome, Points expiring, Almost at the next tier, New tier, Complete your profile. Ours pre-fills only where one of the 3 dev-seeded starters exists, so most goals open with no template. The mapping is small; the library itself is CP-41 | `campaigns-data.js` 118–133, 139–150 (`tpl`) | `campaignBuilder.ts` 67–99 | new data (the starter library, CP-41), then a goal-to-starter map | S |

campaigns.md · ## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)
| CP-11 | Message only (L280): choosing "No voucher: message only" swaps a template that names `{{voucher_name}}` for the message-only starter "No voucher: come by soon", and picking a voucher swaps back to the goal's template | `campaign-builder.html` 802–806, `campaigns-data.js` 129 | none (`OfferStep.vue` sets `voucher_id` only; the server then asks for a fill) | new data (the `plain` starter, CP-41) | S |

campaigns.md · ## Automation builder (`campaign-builder.html?auto=new` → `Pages/Automations/Builder.vue`, /automations/build)
| CP-19 | A picked trigger fills its starter template (Welcome, Points expiring, Almost at the next tier, New tier, Complete your profile thanks); ours only for Birthday and Lapsed member. Same starter library, CP-41 | `campaign-builder.html` 77–83, `campaigns-data.js` TRIGGERS 281–289 | `automationBuilder.ts` 133–143 | new data (CP-41) | S |

campaigns.md · ## WhatsApp Templates (`whatsapp-templates.html` → `Pages/Messaging/Templates.vue`, /messaging/templates)
| CP-41 | **Beely starter templates** for every Tenant: v1.1 lists 12 approved starters, one per goal and trigger (Tea-time offer, We miss you, Come back soon, New on the menu, Reminder, Welcome, Birthday treat, Points expiring, Almost at the next tier, New tier, Festive greetings, No voucher: come by soon), which the goal picker, the automation triggers and Follow Up's Reminder start from. Ours has 3 starters, written only by a dev seeder for Tenant 3, so a new Tenant has no approved template and cannot send WhatsApp until it writes one and Meta approves it | `wa-model.js` (list, `src:'Beely starter'`), `campaigns-data.js:139-150,282-289` (`tpl:` per goal and trigger); shot `whatsapp-templates.proto.txt` | `database/seeders/WhatsappTemplateSeeder.php:31-80` (dev only) | new data: a starter library provisioned to each Tenant, approved through the gateway | L |


## Tests

Pest: a new Tenant gets the starters; the fake gateway approves; each goal's pre-fill picks its starter once approved and not before; Follow Up's Reminder. `database/seeders/WhatsappTemplateSeeder.php` (dev) gives way to the library. UI: the goal picker's pre-fills in `specs/journeys/campaigns.spec.ts`.

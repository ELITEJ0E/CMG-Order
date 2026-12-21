# K10 inventory: the sidebar's Campaigns group and the midfi pages retired

*2026-12-01, for slice K10 of [campaigns-v1.1.md](./campaigns-v1.1.md). Written before anything was removed.*

## The prototype's sidebar (CDP Prototype v1.1, `shell.js` NAV 781–786)

The Campaigns group, icon `camp` (a megaphone; the CDP's Tabler `IconSpeakerphone`), its items in this order, no icon of their own:

| Item | Page | Lights it too |
|---|---|---|
| Campaign Performance | `campaign-performance.html` | its five figure pages (`members-messaged`, `response-rate`, `attributable-sales`, `total-cost`, `overall-roi`; SUBPAGES parent) |
| All Campaigns | `campaigns.html` | `campaign.html`, `add-campaign.html`, `campaign-builder.html` (campaign modes), `campaign-draft.html`, `broadcast.html`, `add-broadcast.html` (PARENT, SUBPAGES) |
| All Automations | `auto-campaigns.html` | `auto.html`, `campaign-builder.html?auto=` / `?editauto=` (PARENT) |
| Messaging Setup | `whatsapp-templates.html` | its tabs `messaging-settings.html`, `message-credits.html`, `test-phones.html` (`also`), and `whatsapp-template.html` (PARENT) |

There is no SMS Templates item and no Results Settings page anywhere in v1.1 (no "food cost" or "gross profit" in any page).

The CDP's group before K10 (`layouts/CdpLayout.vue`): All Campaigns (lit by `/campaigns*` and `/results-settings`), **Automations**, Messaging Setup, **SMS templates** (staff with `broadcasts.send`). Campaign Performance was reached by a button on All Campaigns and All Automations (K9, "until the sidebar has it").

The CDP's paths for each item:

| Item | Lit by |
|---|---|
| Campaign Performance | `/campaigns/performance`, `/campaigns/performance/{measure}` |
| All Campaigns | every other `/campaigns…`: the list, `/campaigns/create`, `/campaigns/build`, a Campaign, its builder |
| All Automations | `/automations…`: the list, an Automation, the builder (Make It Automatic included, as the prototype's `?auto=`) |
| Messaging Setup | `/messaging…` |

## Midfi routes, pages and code, and their fate

### Routes (`routes/web.php`)

| Route | Fate |
|---|---|
| `GET /sms-templates`, `/sms-templates/create`, `/sms-templates/{id}` | redirected to `/messaging/templates` (WhatsApp Templates, the v1.1 home of reusable text) |
| `POST /sms-templates`, `POST /sms-templates/test`, `PUT /sms-templates/{id}`, `POST /sms-templates/{id}/archive` | removed (405 where the old link's GET lives at the path, else 404) |
| `GET /campaigns/{c}/edit` | redirected to the Campaign page `/campaigns/{c}` (its Edit opens the v1.1 builder when there is something to change) |
| `PUT /campaigns/{c}`, `POST /campaigns` | removed (405: the paths are the Campaign page's and the list's) |
| `GET /campaigns/audience`, `POST /campaigns/test` | removed (404); the builder has Reach and Cost (`/campaigns/reach`) and Send Test (`/campaigns/build/test`) |
| `GET /campaigns/{c}/broadcasts/create`, `/campaigns/{c}/broadcasts/{b}`, `/campaigns/{c}/broadcasts/{b}/edit` | redirected to the Campaign page `/campaigns/{c}`, whose Breakdown has each send |
| `POST /campaigns/{c}/broadcasts`, `PUT /campaigns/{c}/broadcasts/{b}`, `POST /campaigns/{c}/broadcasts/{b}/cancel` | removed (405 for the PUT, else 404); Cancel Send and Edit are on the Campaign page |
| `GET /broadcasts`, `GET /broadcasts/{b}` (slice 9's, already redirects) | kept as redirects: to `/campaigns`, and to the send's Campaign page (was its Broadcast page) or Automation page |
| `GET /results-settings` | redirected to Campaign Performance (see Results Settings below) |
| `PUT /results-settings` | removed (405) |
| `GET /automations/create`, `/automations/{a}/edit` (removed by K8a without a redirect) | redirected to `/automations/build` and `/automations/{a}/build` |

Every old link is a GET-only redirect (`Route::redirect` answers any method, so a form posted to a retired path would have been redirected): a form posted to one is refused.

### Pages and components (`resources/js`)

| File | Fate |
|---|---|
| `pages/SmsTemplates/Index.vue`, `Edit.vue` | removed |
| `pages/Campaigns/Edit.vue` (the midfi Campaign form) | removed |
| `pages/Campaigns/Broadcasts/Edit.vue`, `Show.vue` (the Broadcast form and page) | removed: v1.1 has no page of a send (`broadcast.html` is the superseded v1.0 model; the Campaign page's Breakdown by send replaces it) |
| `pages/Campaigns/ResultsSettings.vue` | removed |
| `components/campaigns/BroadcastForm.vue`, `OfferPicker.vue`, `ResultsPanel.vue`, `components/ProfileField.vue` | removed (only the pages above used them) |
| `components/broadcasts/ChannelPicker.vue`, `DeliveryCounts.vue`, `PushDeliveryCounts.vue`, `PushFields.vue`, `SmsPreview.vue`, `TestSendPanel.vue` | removed |
| `components/broadcasts/PushPreview.vue` | kept, moved to `components/messaging/`: the Fake phone draws pushes with it |
| `layouts/CdpLayout.vue` Campaigns group | rebuilt to the prototype's four items |
| All Campaigns' and All Automations' Campaign Performance button | removed: the sidebar has it |
| `pages/Segments/Show.vue` Used In rows | link to the Campaign page, not the Broadcast page; the channels named as a set |

### Server code (`app/`)

| Code | Fate |
|---|---|
| `Broadcasting/Http/SmsTemplatesController`, `SaveSmsTemplateRequest`, `SendTemplateTestRequest` | removed |
| `Broadcasting/SmsTemplate` | kept, read only: the Change Log names old `sms_template.*` rows and Broadcasts' `sms_template_id` by it. The `sms_templates` table and `broadcasts.sms_template_id` stay (history; no migration) |
| `Broadcasting/BroadcastChannel` (the midfi's *SMS*, *push*, *push, or SMS*) | removed with `Broadcast::channel`; the Change Log writes a channel set as `whatsapp,sms` and still reads the old words |
| `Campaigns/Http/BroadcastsController` | removed; its old-link redirect moves to a small `OldLinksController` |
| `Campaigns/Http/CampaignsController` `create`, `store`, `edit`, `update`, `audience`, `test` | removed; `index`, `show`, `toast`, `can` kept |
| `BroadcastForm`, `SaveBroadcastRequest`, `SaveCampaignRequest`, `SendTestRequest`, `TakesBroadcast`, `TakesMessage`, `TakesOffer`, `Campaigns/BroadcastReview` | removed (only the midfi forms used them) |
| `Campaigns/Http/Results::campaign`, `broadcast`, `broadcasts` | removed (only the Broadcast page and none) |
| `Campaigns/Http/OfferProps::issue`, `form`, `options` | removed (only the Broadcast page and the midfi form); the builder's Voucher list is `OfferProps::vouchers` |
| `Broadcast::channel`, `template`, `isScheduled`, `TestMessage::channels`, `OfferKind::givesPoints` | removed: nothing calls them once the midfi code goes |
| `Campaigns/Http/ResultsSettingsController`, `Campaigns/CostSetting` | removed (see below) |
| `CampaignResult` food cost, gross profit, Food Cost % | removed from the reader: no page shows them |
| `Customer/Offers/IssueOutreach` link | the Campaign page, not the Broadcast page (a Member's Wallet, an order's credit) |
| Change Log links for `sms_template` and `results_settings` rows | none (the pages are gone); the rows still read |
| `nav.smsTemplates` shared prop | removed; `broadcasts.send` still gates the dev Fake phone |
| `Broadcasting/Http/Composer` | kept: the builders' SMS counter |

### Results Settings

After K9, the Food Cost % fed only the Broadcast page's *Gross profit* and *Less food cost* lines. With the Broadcast page retired, no page shows gross profit, so the setting changes nothing anyone sees. The page goes (redirected to Campaign Performance). The `cost_settings` table stays, and the warehouse still loads it and keeps gross profit per order (`cdp_campaign_orders`, `cdp_campaign_results`), so the setting can come back unchanged beside a gross profit figure if one is wanted. HITL 103.

### Tests

| File | Fate |
|---|---|
| `tests/Feature/Broadcasting/BroadcastsTest.php` | SMS template cases removed; the text rules, the Fake phone and the 2026-11-09 migration cases kept |
| `tests/Feature/Campaigns/CampaignsTest.php` | the midfi form, review and Broadcast page cases removed; the send engine's cases (Audience Snapshot, Voucher before SMS, a later send's Voucher, a profile offer once, retries, failure reasons, the reviewed text kept, the Segment version pinned, quiet hours and the cap) kept on sends made directly; roles, tenancy and old links on the v1.1 routes |
| `CampaignLifecycleTest`, `CampaignResultsTest`, `ChangeLogWritersTest`, `MobileAppEntitlementTest`, `SegmentPageTest`, `SegmentsTest`, `ExportMemberTest`, `MemberProfileTest`, `TransactionsTest` | moved off the midfi routes, `BroadcastChannel` and the Broadcast page link |
| `tests/Pest.php` `smsTemplate`, `broadcastForm`, `campaignForm` | removed |
| `tests/ui/pages.ts` SMS Templates, Results Settings | removed; Automations renamed All Automations |
| `tests/ui/specs/parity.spec.ts` | the Campaigns exemption removed: the group is compared with v1.1's sidebar (the rest stays on hi-fi v1.0) |

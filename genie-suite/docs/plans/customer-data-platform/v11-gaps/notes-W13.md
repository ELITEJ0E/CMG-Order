# W13 Starter WhatsApp templates and pre-fills: worker notes

Slice map: `slice-W13.md`. Re-read this and the slice map after a compaction, before code. HITL 109: no answer, build
the default. Prototype: `reference/CDP Prototype v1.1/` `campaigns-data.js` 118-150 (TEMPLATES, GOALS), 281-289
(TRIGGERS); `wa-model.js` 84-93 (`fromSample`: image head for tea/birthday/festive/newitem, footer brand, btn 'View
voucher' = voucher kind else url, + optout on Marketing); `campaign-builder.html` 787-789 (pickV plain swap);
`campaign.html` 128 (Follow Up: c.v ? reminder : plain).

## v1.1 mapping
Goals (tpl / seg): win_back miss/lapsing; first_timers second/onceonly; regulars reminder/weekly; quiet tea/tea;
average_spend reminder/active; menu_item newitem/burger; one_outlet miss/bangsar; festive festive/active;
announcement notice(Hungry House's own, Utility)/everyone.
Triggers tpl: welcome welcome; birthday birthday; lapsed miss; first_order second; points_expiring pointsexp;
near_tier tiernear; tier_up tierup; profile_completed second (TRIGGERS; the AUTOS sample uses profiledone, HH's own).

## Code map
- Templates: app/Broadcasting/Whatsapp/{WhatsappTemplate,WhatsappTemplates,TemplateViews,TemplateChecks}.php;
  starter = `created_by === null` (TemplateViews `from`). Pre-fill by meta name + sendable: Campaigns/Builder.vue
  startGoal 57-64, Automations/Builder.vue 48-57; maps in campaignBuilder.ts goals() and automationBuilder.ts triggerDefaults.
- Prebuilt Segments: resources/segments/prebuilt.json, PrebuiltSegments::name/description, synced by
  SyncPrebuiltSegments::forTenant (ProvisionCdpUser on a new Tenant, tests/Pest.php 598, MemberSeeder).
- Tenant provisioning: app/Auth/ProvisionCdpUser.php.
- UI seed: tests/ui/database.php build() runs WhatsappTemplateSeeder; `whatsappTemplate` id = first template by id.

## Decisions

## Progress
- Server done: `StarterTemplate` enum (12, v1.1 text; content(brand, footer, image, website): image head + url
  buttons only when given, else none: deviation), `StarterTemplates::provide` (drafts once per meta name incl.
  archived, then `WhatsappTemplates::submitStarter` for untouched v1 drafts, no Change Log), command
  `whatsapp:provide-starters` (bootstrap withCommands, composer migrate), job `ProvideTenantStarters` from
  ProvisionCdpUser afterCommit. TemplateViews log: Genie-submitted approved starter = 'starter' event.
- Prebuilt: active_members, all_consented_members (any of whatsapp/sms/push), orders_at_tea appended to prebuilt.json.
- Follow Up: `App\Campaigns\FollowUpMessage::of(campaign, latest)` (Reminder / MessageOnly, sendable; else latest's
  MESSAGE columns); CampaignLifecycle::followUp uses it when $message null; CampaignPage followUp.message.starter
  (previewTemplate) and sms/push from the columns.
- Client: goal/trigger maps in campaignBuilder.ts / automationBuilder.ts; CP-11 `useVoucherPick` in builder.ts
  (MESSAGE_ONLY_STARTER), used by both builders and OfferStep; Follow Up dialog hint + Show.vue starter preview.
- Tests: StarterTemplatesTest (6), CampaignPageActionsTest (+2: Reminder follow-up, sms/push ports),
  PrebuiltSegmentsTest (+1: the three goal Segments match). UI: campaigns.spec first journey moved to menu_item
  (announcement now pre-fills All consented members); new pre-fill + No voucher swap journey (average_spend).
- Deviations (call, W13): starters without header image / link buttons; Promote a menu item no Segment; automation
  voucher swap back to the trigger's starter.
- Pest: touched folders 376 + 313 passed; Arch 30/32 (the two known CheckDemoTenant). Full `artisan test` OOMs in the
  child at 512M; run by folder.
- Open: First-Timers keeps New joiners (v1.1 "New members with one order"); announcement's Opening hours is the
  Tenant's own Utility template, so no WhatsApp pre-fill (its channel is push only anyway).
- Done: types, lint, pint, build pass; full test:ui 612 passed, 27 skipped (7.6m); nothing left on :8012. Glossary: Beely Starter in apps/cdp/CONTEXT.md.
- Review round 1: added Prebuilt `new_members_one_order` "New members with one order" (seg-model SEG-041: joined
  within 90 days, visits lte 1; description says "visited once at most"); First-Timers goal and
  `AutomationTrigger::FirstOrder->prebuiltSegment()` map to it (campaigns-data AUTO_SEG; seg-model AUTO_SEG_CODE names
  SEG-018 New Joiners: v1.1 disagrees with itself, followed AUTO_SEG as asked). Menu item deviation reworded: blocked
  on the menu API (SG-9, MB-14). Counts: Prebuilt 14, Segments list 15.
- Review round 2 (verifier failed CP-9):
  - Quiet time crash: a fresh `CampaignPlan` had `details: []` (a JSON list). Now `CampaignPlan::NO_DETAILS` is the
    default and `toArray` merges over it, so details is always an object (Pest in CampaignBuilderTest fresh plan).
  - UI fingerprint now hashes resources/segments, PrebuiltSegments.php and StarterTemplate.php.
  - One outlet pre-fills All consented members (narrowed by the goal's outlet = v1.1's Preferred outlet audience);
    deviation row (per-outlet Segment would be ID-named until MB-14 and made by staff lacking segments.build).
  - Deviation rows: First order AUTO_SEG vs AUTO_SEG_CODE, starters' footer, announcement Opening hours.
  - submitStarter catches any Throwable per template (report, stays draft); Pest with a 500 on welcome.
  - No per-Tenant WhatsApp connection concept in the CDP (one gateway in config/cdp.php whatsapp.gateway).
  - UI journey: every goal from the picker → name, Segment, starter, no page error.

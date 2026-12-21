# W12 Campaigns, Automations, Messaging Setup: worker notes

Slice map: `slice-W12.md`. Re-read this and the slice map after a compaction, before code. JS pages dir is
`resources/js/pages` (lowercase). Prototype: `reference/CDP Prototype v1.1/`.

## Plan (groups)

A. Lists: CP-1 (view chip), CP-2/CP-32 (Voucher, Channels filters), CP-3/CP-33 (whole ringgit), CP-20 (`?goal=`).
B. Add Campaign: CP-4 (automation slide-in link), CP-5 (goal sub line).
C. Builder: CP-6, CP-7, CP-8, CP-12, CP-16, CP-17, CP-18.
D. Campaign page: CP-20..CP-31.
E. Automation page: CP-34..CP-38.
F. Messaging: CP-39, CP-40, CP-42..CP-46.
G. Tests: UI seed (Sending, Paused, Ended, self-promote, announcement), journeys, Pest.

## Decisions

## Progress
- Done A: CP-1 (ListBar `view` prop + `clear-view`, `.list-view` css, `storedColumns` in columns.ts), CP-2/32, CP-3/33, CP-20 list side (`?goal=`).
- Done C partial: CP-12 (segments `members` via `SegmentRun::latestMembers`), CP-16 (Voucher::type(), issuable() {id,name,type,validDays}, OfferStep hint, sub lines), CP-17 (TipLabel in MessageStep), CP-18 (new-tab links: MessageStep, WhenStep, SideCards, ReadinessCard `<a target=_blank>`).
- `can()` has `mobileApp` (CampaignsController); campaignPage.ts/automationPage.ts types updated.
- CampaignPage.php: segment.members, voucher.type.
- Done B: CP-4 (Goals.vue `openAutomation` → openRecord, `.elink--auto` + IconBolt), CP-5 (pastOptions sub = goal name).
- Done C: CP-6 (Builder backHref `/campaigns/create`; label comes from trail), CP-7 (server `cover` prop via `CampaignBuilderController::cover()`; `coverWhenText` in campaignBuilder.ts; GoalStep `.cov` notice; `oneOff` ref in context; Goals Create One-Off adds `&oneoff=1`), CP-8 (keepFromChange now keeps only name/outlets/channels+text/timing/occasion per v1.1; `kept`, `freshGoal` in BuilderContext; GoalStep kept-note + Start fresh).
- Decision: CP-8 changes behaviour: before, Change goal kept the whole plan (segment, voucher, template too). Now per v1.1.
- Done D partial: CP-20/21/22 links in Show.vue (goal Link `/campaigns?goal=`, segmentTip, voucherKind via voucherTypeName; voucher slot `v-if can.mobileApp`), `hasVoucher` = voucher && can.mobileApp (top of script), promo trend [sales, roi] w/o app, CP-28 `newMembers` (goal unit members) → Cost per New Member row; DraftSoFar `mobileApp` prop + sub (CP-31).
- MessageFunnel rewritten: FunnelStep {tip, data: FunnelTipRow[] {key,label,value,sub,na}, dropNeutral}, prop `rates` (default true), lead.tip; drop "x% failed (<b>n</b>)"; `.rf-tip*` CSS added before Cost and Return rows css.
- Done E partial: Automation Show funnel tips/data, rates false, hasVoucher gated on mobileApp, voucher tip, trigger tip; OfferShown.voucher.type TS.
- Done CP-25 (CampaignBreakdown `paused` prop, status chip), CP-26/27/37 (ChannelBreakdown rewritten: sort by sales, data-tbl-bln bar, Broadcast Channel, ordered-gated cols, push "—" title, WhatsApp tray chx-r/chx-x, Escape; FailureReasonsDialog.vue new; `.page-btn--ghost`, `.chx*`, `.fx-*` CSS), CHANNEL_ORDER export in campaignPage.ts.
- Decision CP-27: "View N Failed Members" left out (no members filter on failed deliveries) → HITL; "What Each Reason Means" built as a dialog (v1.1 toasts a help-article placeholder) → deviation row.
- Decision CP-37: Automation keeps its Failed column (we have the data; v1.1 drops it only as AUTOS keeps none) → deviation row.
- Done CP-30: LiveSendCard.vue new; Show.vue `preview` computed (v-bind), `embedPreview`, `railShown`; draft/scheduled branches wrapped in <template>.
- Done CP-38: AutomationPage.php `preview`/`blanks`/`smsFrom` props (CampaignPage::previewTemplate public static), `previewWhatsapp` exported from campaignPage.ts; Automation Show set-up Preview in embed; aside v-if railShown; AutomationBreakdown short tab names in embed.
- Done CP-29: CampaignStateController pause/resume/cancel toasts (trans_choice, Undo routes, cancel `view` → All Campaigns); `CampaignsController::toast(..., $view)`; Toast type + toasts.ts view action. Pest: CampaignLifecycleTest asserts updated, PauseEndAndPaymentTest new HTTP toast test; CampaignResultsTest `can` gains mobileApp. Campaigns folder: 108 pass.
- Next: Group F (CP-39..46).
- Done F: CP-39/40 (Templates.vue All tab default, sort status; Status + Language oneOf filters), CP-42 (Rules.vue client undoToast → PUT old values; server rules toast removed), CP-43 (Rules `mobileApp` prop, v-if on Notifications Off), CP-44 (Credits `rates` prop from public BuilderChoices::rates(); "(RM x each)"), CP-45 (controller drops push row w/o MobileApp), CP-46 (TestPhones add/remove undoToast; add accepts `preselected`; server add/remove toasts removed; switch already had switchToast). `undoToast` new in toasts.ts.
- Pest: MessagingSetupTest +2, TestPhonesTest +1, AutomationsTest rules toast → assertSessionMissing. Messaging + Automations: 116 pass.
- Deviation rows written (6, "(call, W12)").
- Next: UI seed (Sending, Paused, Ended, self-promote, announcement) + journeys; Pest for builder cover/members props, voucher type, latestMembers, AutomationPage preview; then full checks.
- Done G: UI seed `campaignStates()` in tests/ui/database.php (New Menu Launch announcement Sending, Come Back Treat Paused, October Comeback Ended, Sign-up Code Drop self-promote with USED_VOUCHER); ids campaignSending/Paused/Ended/SelfPromote; pages.ts 4 rows. Journeys: campaigns.spec +4 (pause/undo, paused/ended, links row, cancel last), new messaging.spec.ts (4). Pest: CampaignBuilderTest W12 props test, AutomationPageTest voucher.type/preview/smsFrom, CampaignPageTest voucher.type/segment.members.
- Full `php artisan test` OOMs (php-parser, memory 512M) — run per folder with -d memory_limit=1G.
- Checks so far: types ok, lint ok (fixed GoalStep import order), pint ok, build ok.
- issuable() consumers (ReferralRules, Content, LoyaltySettings) now map to {id,name,problem} only, so their props are unchanged. ChangeLogWritersTest cancel → toast.
- Journeys fixed: automations flow-offer now "Amount off" (voucherTypeName, v1.1 kind), All Automations sales whole ringgit; messaging filter via `column-status` / `column-menu-status`.
- Pest per folder all pass (only the 2 known CheckDemoTenant arch failures). UI run 1: 605 passed, 2 failed (fixed above).

## Follow-up (coordinator's four items)
- CP-27 View N Failed Members built (option a): Members URL key `whatsappFailed=<campaignId>` (top-level, not a column filter) on MemberListQuery (from/with/toQuery); MemberList::members() adds `whereIn(members.id, WhatsappDeliveries::failedMembers(sends))` (failed, member set, test_by null); sends via new seam `App\Campaigns\CampaignSends::of()` (Tenant-scoped, null for another Tenant's id); arch rules for the seam. MembersController passes `failedCampaign {id, name|null}`; Index.vue `ev-chip` "WhatsApp failed: <name>" with clear, kept by visit(), cleared by Clear Filters, in export href. Campaign page prop `failedMembers {count, href}|null` (live distinct count via BroadcastMessages::whatsappFailedMembers; needs members.view_personal) → CampaignBreakdown → ChannelBreakdown button `failed-members` (`page-btn--sec page-btn--sm`) before What Each Reason Means. Automation tray: no link (no Campaign). Pest: AllMembersTest +2. Deviation row removed.
- Fixed: client failure key `invalid_number` → server's `wrong_number` (campaignPage.ts label, FailureReasonsDialog meaning).
- Limits Undo exact: Rules.vue `was` adds `cap_days`; update() accepts optional `cap_days` 1..MAX_CAP_DAYS, default 7. Pest MessagingSetupTest +1 (cap over 3 days). Deviation row removed.
- UI seed `whatsappFailures()` (Lunch Rush Reminder, WinBack, WhatsApp+SMS, sent 70 days ago so Performance's 28-day periods are unchanged; 4 delivered, 4 failed: not_on_whatsapp ×2, wrong_number, marketing_limit) + `whatsappFailureMarts()` in warehouse(); id `campaignWhatsapp`; pages.ts row. Journey in campaigns.spec.
- Make It Automatic's Automation link: `<a class="elink elink--auto">` + IconBolt, `openAutomation` → openRecord (slide-in); automations.spec Make It Automatic journey checks `preview=automation:`.

## Verifier fixes
- CP-35: AutomationPage `figures.delivered` (withDelivered: runs' Broadcasts with coalesce(sent_at, send_at) in the month, BroadcastMessages::progress whatsappDelivered summed); Automations/Show.vue shows it under WhatsApp's Sent. Pest AutomationPageTest +1.
- CP-46: TestPhone SoftDeletes; migration customer/2026_12_08_000000_test_phones_soft_delete.php (deleted_at, partial unique (tenant_id, phone) where deleted_at is null) — run only in test DBs. TestSends::restore(); POST /messaging/test-phones/{phone}/restore; add() lost its `preselected` param. TestPhones.vue Undo → restore. Pest TestPhonesTest rewritten (+1). messaging.spec checks order, id and switch after Undo.
- CP-24/36: `.rf-ft span` → `.rf-ft > span` (components.css ~13633). campaigns.spec checks both pages.
- deviations.md What Each Reason Means cites `campaign-page.js:1243-1244`.
- Pause/Resume Undo silent: undo URL `?undo=1`, controller skips the toast. Cancel has no Undo (view link only).
- campaigns.spec drop-line check filters to the 'did not order' drop (the first drop is Sent's '0.0% failed (0)'). A UI-run 500 on /notifications was a transient shared-Postgres connection error (07:11:53), not code.

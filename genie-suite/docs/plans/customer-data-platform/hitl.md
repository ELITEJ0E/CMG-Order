# CDP hi-fi: decisions for you

*Only decisions waiting on you, each at most 80 words (AGENTS.md, "Asking the user for a decision"). Context, the build's own calls and their reasons are in [`hitl-details.md`](./hitl-details.md); answered and closed items in [`archive/hitl-closed.md`](./archive/hitl-closed.md). Last updated 2026-12-12.*

## 97. Make It Automatic onto a paused Lapsed member Automation

- **Decision:** does saving Make It Automatic switch a paused Lapsed member Automation back on?
- **Options:**
  1. No: it saves the changes and stays off, and the Campaign page says so.
  2. Yes: saving turns it on.
- **Recommendation:** 1, since Pause is staff's own choice.
- **If you don't answer:** it stays off, as built.
- **Details:** [HITL 97](./hitl-details.md#97-make-it-automatic-onto-a-paused-lapsed-member-automation)

## 98. An Automation's Response Rate This Month

- **Decision:** does a Member an Automation messages again in a later month count in that month?
- **Options:**
  1. No, as built: a Member counts once, in the month first messaged.
  2. Yes: the mart keeps a row per message, a pipeline change.
- **Recommendation:** 1 for now, since only Birthday, Lapsed member and the tier triggers repeat, months apart.
- **If you don't answer:** 1.
- **Details:** [HITL 98](./hitl-details.md#98-an-automations-response-rate-this-month)

## 99. Recent Sends on the Automation page

- **Decision:** what Recent Sends lists.
- **Options:**
  1. Its latest 10 runs, as built: when, Members, messages sent, Moments skipped and why, status.
  2. The prototype's latest Members it sent to.
- **Recommendation:** 1, since skips and failures are what staff act on.
- **If you don't answer:** 1.
- **Details:** [HITL 99](./hitl-details.md#99-recent-sends-on-the-automation-page)

## 100. The Automatic Schedule's To and Cost

- **Decision:** what the Automation page's "about N a month" and "about RM x a month" come from.
- **Options:**
  1. The builder's Reach and Cost for its plan, as built, so both agree.
  2. The prototype's: the past months' average sent, and this month's messaging cost scaled to it.
- **Recommendation:** 1, since it needs no history.
- **If you don't answer:** 1.
- **Details:** [HITL 100](./hitl-details.md#100-the-automatic-schedules-to-and-cost)

## 101. The Opt-outs window on Messaging Channels

- **Decision:** how long after a message an opt-out counts against it.
- **Options:**
  1. 14 days, as built: the members mart's window, the same as Ordered After.
  2. 7 days, as the prototype's tip says; a pipeline change.
- **Recommendation:** 1, since one window for every figure is simpler to read.
- **If you don't answer:** 1.
- **Details:** [HITL 101](./hitl-details.md#101-the-opt-outs-window-on-messaging-channels)

## 102. Reachable Members on Members Messaged

- **Decision:** whether Members Messaged's Compare with offers Reachable Members.
- **Options:**
  1. Left out, as built: the warehouse keeps no history of it.
  2. A flat line at today's count, as the prototype draws it.
  3. A daily count kept from now on; a pipeline slice.
- **Recommendation:** 1, since a flat line reads as history it isn't.
- **If you don't answer:** 1.
- **Details:** [HITL 102](./hitl-details.md#102-reachable-members-on-members-messaged)

## 103. Food Cost % with Results Settings retired

- **Decision:** whether the Food Cost % setting comes back anywhere.
- **Options:**
  1. Retired, as built: no page shows gross profit; the setting and the warehouse's gross profit kept.
  2. Back beside a gross profit figure on the Campaign page; a design and a slice.
- **Recommendation:** 1, since v1.1 judges outreach on Overall ROI (HITL 93) alone.
- **If you don't answer:** 1; the old link opens Campaign Performance.
- **Details:** [HITL 103](./hitl-details.md#103-food-cost--with-results-settings-retired)

## 105. Testing a Voucher before launch

- **Decision:** which Vouchers Send to Test Members works on before launch, and when the test copy can be used. A Draft is no longer tested (HITL 104).
- **Options:**
  1. Ready and Scheduled; the test copy usable from today.
  2. Scheduled only; the test copy keeps the real dates.
- **Recommendation:** 1, so staff can redeem it on a till now.
- **If you don't answer:** 1.
- **Details:** [HITL 105](./hitl-details.md#105-testing-a-voucher-before-launch)

## 106. The Voucher builder's Estimated Cost without a price

- **Decision:** what Estimated Cost shows for an offer with no fixed value.
- **Options:**
  1. Priced on the Members' average order over 90 days; menu items "Can't estimate".
  2. Shown only for fixed-value and capped offers.
- **Recommendation:** 1, since most offers then get a figure.
- **If you don't answer:** 2.
- **Details:** [HITL 106](./hitl-details.md#106-the-voucher-builders-estimated-cost-without-a-price)

## 107. Room to Grow's colour

- **Decision:** the colour of Segments' fifth figure, Room to Grow.
- **Options:**
  1. Teal, as v1.1 and the deck draw it.
  2. Keep today's purple.
- **Recommendation:** 1, to match the prototype.
- **If you don't answer:** 1.
- **Details:** [HITL 107](./hitl-details.md#107-room-to-grows-colour)

## 109. Starter WhatsApp templates for every Tenant

- **Decision:** whether every Tenant gets v1.1's 12 Beely starter WhatsApp templates, one per goal and trigger.
- **Options:**
  1. Provision them to each Tenant as drafts, submitted to Meta on the Tenant's WhatsApp account at onboarding.
  2. Keep dev-only samples; each Tenant writes its own.
- **Recommendation:** 1, since the goal and trigger pre-fills start from them.
- **If you don't answer:** 1, built in the last slice (W13).
- **Details:** [HITL 109](./hitl-details.md#109-starter-whatsapp-templates-for-every-tenant)

## Not waiting on you

- **108**: answered 2026-12-10: build them (voucher builder C5, V12): a code collects a copy into the Wallet, and the POS takes no code ([ADR-050](../../adr/050-promo-code-vouchers.md)). The staff side built as V12a in `voucher-builder-v11/plan.md`; collecting a code is V12b.
- **104**: answered 2026-12-10: 2, as v1.1: Create Voucher makes it live, a Draft is an unfinished save, Activate goes (ADR-041 §3 amended). Built as V7 in `voucher-builder-v11/plan.md`.
- **112**: answered 2026-12-09: build v1.1's band drawer now, data work included (the user: "b. Build it now, data work included"). Built as W20 in `v11-gaps/plan.md`.
- **111**: answered 2026-12-07: the default period follows the prototype, the last 28 days (the user: "always follow prototype unless it is a deviation").
- **110**: parked 2026-12-07: the CDP has one role (CEO) for now; asked again once roles and permissions are built. The default stays meanwhile.
- **96**: answered 2026-12-01: Lapsed member's Send At follows the prototype: "Same Time as the Trigger", with its hint; it still goes out when quiet hours end.
- **60–83**: answered 2026-12-01: kept where prototype v1.1 bears them out; 63 and 74 already moved to Test Phones; 73 (test before launch, preselected phones) and 76 (the tier header) follow v1.1 in the follow-on group.
- **61, 62, 93, 94, 95**: answered 2026-12-01 (the recommendations); 61 to build (no owner yet), 93 in K9. Answers in [`hitl-details.md`](./hitl-details.md).
- **Group D** (11, 14, 27, 31): being built on defaults, as you asked on 2026-11-26; its calls join the list above for review.
- **The Campaign module** (4): resumed 2026-11-30 on prototype v1.1; the build in [`campaigns-v1.1.md`](./campaigns-v1.1.md), its calls from HITL 96.

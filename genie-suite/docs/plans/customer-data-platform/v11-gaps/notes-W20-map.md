# W20 map: scratch notes

P = docs/plans/customer-data-platform/reference/CDP Prototype v1.1/

## Prototype
- recency-band.js (191 lines): one code path for both pages. BANDS = Active, Lapsing, At risk, Dormant (= Lifecycle Stages). openRecencyBand(name, anchorEl) :185-190; renderDrawer :106-158; cameFrom :79-93; wentTo :96-105; movementMatrix :169-181; mixFor :48-53; breakdown :66-73; bandStat :41-45 (median, p10, p90 of days quiet in the band).
- Actions :112-117: Message -> campaign-builder.html?seg=SEG-019 (Lapsing) / SEG-020 (Dormant) else ?stage=<name>; Save as Segment -> builder.html?seg=..&dup=1 else ?stage=; View -> members.html?stage=<name>.
- Drawer shell: shell.js:4170-4179 openDrawer/closeDrawer (aside#drawer + #scrim, shell.js:1205). Size shell.js:1347: width 400px, max-width calc(100vw - 16px), top/right/bottom 8px, radius 16px. styles.js: .dstats 2-col grid; .dsec border-top; .drawer base 470px/92vw overridden.
- Re-renders on period change while open (:188).
- lifecycle.html:185-235 card 'lifecycle.recency', rows .rc-rr role=button with keyboard (Enter/Space) -> openRecencyBand.
- recency-detail.html:62-72 table rows tr.clickable onclick openRecencyBand; chevron column.
- byChannel = each member's usual order channel (recency-detail.html:82). byTier = member's tier.

## Data (see slice-W20.md section 2)
- Exists: members/share/trend (cdp_lifecycle_daily via Lifecycle::stages :36-62), Came From / Went at read time (MemberMeasures::stagesOn :436-445, moved :328-339), tier/main_channel from profile (as-of date only).
- Gap: median / p10 / p90 days quiet at the period's last day. cdp_member_stages merges Active stays, profile last_visit_on is as-of only.
- Decision: new mart cdp_member_stage_spans (unmerged after_visits + before_first_visits CTEs of cdp_member_stages.sql :25-63, + visited_on); cdp_member_stages reads it and merges.
- No "Left": anonymised Members keep stages (ADR-043).

## Code (see slice-W20.md section 3)
- Index's Panel href covers the card (components.css:1405-1462); rows need a <button> (MeasureBreakdownCard.vue :262-267, :319-333 pattern).
- Drawer pattern: CashUsesDrawer.vue; plain .rec-sheet is 400 wide.
- Actions: Message = /campaigns/create?segment=<id> (campaigns.manage) when BucketRules::link existing; Save = BucketRules::link (segments.build); View = /members?filter[stage]=<key>.
- v1.1 campaign-builder.html:36 redirects ?stage= to add-campaign.html (Q1 option a).
- period.spec.ts:203-207 uses [data-test=segment-lapsing] on Recency: moves with the Segment column.

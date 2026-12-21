# Slice V3 notes

Read this and `slice-V3.md` after a compaction, before touching code.

## Findings (2026-12-10)

- Arch (`tests/Arch/CustomerApiTest.php`): `App\Customer` must not use `Segment`, `SegmentMembership`, `SegmentRun`;
  it reads memberships only through `App\Segments\SegmentMembers`, which was "read by All Members only". Widened to
  `App\Customer\Vouchers` too (who can use a Voucher). Tiers come through `ProgrammeTiers` (Customer, no rule).
- A Member's tier, as `ProgrammeTiers::members()` counts it: `member_points.tier`, or the first tier when none is
  recorded; a code the programme no longer has matches no tier (as a Reward's tiers, `Reward::isFor`, D9). The hint and
  the check use the same rule, so they agree. (Rewards use `MemberStanding::of()->tier`, which also places a Member
  with no recorded tier by their points; set-based issue can't afford that per Member.)
- Segments: `segment_memberships` open rows (`exited_on` null), from the Segment's last run. Member counts:
  `SegmentRun::latestMembers` (as the Campaign builder's Segment list).
- Issue paths: `VoucherWallets::issue` (Campaign Broadcast, Automation run, via `Offers::giveUpToCap`) and
  `VoucherWallets::addCopy` (Reward exchange, Referrals, Tier rewards). Test copies: `VoucherTests`, not through these.
- ADR-041 §4: "Members at their per-Member limit are left out of any issue and counted."

## Calls made

- Columns `who_can_use` (all | tiers | segments, default all), `tier_codes` jsonb, `segment_ids` jsonb, with a check
  constraint (the list matches the choice). Named after v1.1's "Who Can Use It"; "eligibility" is already the
  builder's word for items and outlets.
- Someone else edits this worktree at the same time (Rewards/Index.vue, vouchers.ts "Cash voucher", deviations.md,
  product-decisions.md, plan.md, voucher-types.md were changed mid-slice, not by me). Edit those surgically only.
- Test copies skip who can use it: a hold or the Wallet falls back to the Member's test copies (HITL 63), as limits do.
- Hold order: `voucher_ended`, then who can use it (422 `voucher_not_applicable`, reason `member_not_eligible`), then
  lines and terms: nothing the customer changes on the order fixes it, so it is said first. The Wallet says it first too.
- Issue: `VoucherEligibility::split` before `underMemberCap`; `offer_issues.not_eligible` counts them; they are in
  `skipped`, so a Campaign / Automation sends them no message. `addCopy` (Reward, Referral, Tier reward) refuses with
  CannotIssueVoucher, which each caller already handles.
- An archived Segment's Members stay those of its last run (memberships are left open when it is archived).
- Builder props: `audience` = { members, tiers [{code,name,members}], segments [{id,name,members|null}] } on create and
  on edit before the first issue (null once issued). Segments are those not archived (`SegmentMembers::counted`), plus
  any archived one the Voucher names (members null), so it can be taken off. A stored tier code the programme no
  longer has shows as a chip by its code; the server refuses it ("One of the chosen tiers is no longer in the loyalty
  programme.").
- Rows carry `who` ({kind, names}) from `VoucherEligibility::names` (index, details, Compare vouchers). Texts in
  `vouchers.ts`: `whoCanUseText` ("All members" / "Tiers: …" / "Segments: …", Review, Locked Rules, Terms tab) and
  `whoCanUseShort` (v1.1 `whoText`: "Gold, Platinum members", Summary rail and All Vouchers' Eligible Tiers column).
- A tier rule counts only the programme's tiers now (`VoucherEligibility::onTiers` intersects with
  `ProgrammeTiers::current`), so a dropped tier matches no one even for Members still recorded on it.
- TagCombobox (`components/form/TagCombobox.vue`, CSS `.cbox-*`, `.tag-*` in components.css) on reka-ui's popover and
  listbox, like Dropdown. Usable at reuses `.chgrid` + `.mchip--card` (added `.mchip-l`, `.mchip-top .mchip-ic`).
- Copies per Member (V8): `keptPerMember` = the stored Voucher had one (stepped and locked); otherwise the field is
  gone and the save sends null. Terms tab shows the row only when set; the "A Voucher's Terms" deviations row says so.
- Change Log: `voucher.who_can_use`, `voucher.tier_codes` (tierCodes), `voucher.segment_ids` (new `segments` kind,
  names from ChangeLogController's `names()`, which now also collects `segment_ids` lists).
- Consumer contract v0.24; OpenAPI regenerated (consumer file only changed).
- Journey data: `tests/ui/database.php` seeds two drafts (`storedTermsVouchers`): 45 days from issue, and a Bonus
  Points Voucher with Minimum Spend RM30 and Copies per Member 2; ids `voucher45Days`, `voucherBonusMinSpend`.

## Open

- A Campaign Broadcast still messages every Member of the send, including those left out of the issue as not
  eligible (as it already did for those at their per-Member limit): `SendBroadcast::deliver` takes the whole audience,
  only an Automation run uses `skipped`. Not changed here.
- The read-only parity specs for All Vouchers fail in this worktree only because the prototype folder is not in it
  (ERR_FILE_NOT_FOUND on the prototype's HTML); unrelated to this slice.

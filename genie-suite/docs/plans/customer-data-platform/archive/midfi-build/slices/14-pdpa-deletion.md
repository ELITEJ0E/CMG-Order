# Slice 14 — PDPA deletion (soft delete, for now)

**Outcome:**
- Staff with a new permission, `members.delete`, delete a Member from their profile, at the customer's request. The deletion is audited.
- **A soft delete, for now** (the user, 2026-10-28: "use soft delete for pdpa deletion for now"). The Member's rows stay in the database, but the Member is gone from every screen, list, count, Segment and API in the CDP. Anonymising or erasing the data comes in a later slice.
- **Marketing stops at once.** The deletion withdraws consent on every channel, so no Broadcast reaches the Member.
- The deleted Member's phone is free again. Signing up with it, at POS or in the mini program, makes a new Member who starts afresh.

*Status: approved and built on 2026-10-28; see the Result section.* This narrows `04-slices.md` row 14 and `02-architecture.md`'s "removes the profile and contact details": nothing is removed yet.

## Decisions (with the user, 2026-10-28)

| # | Question | Decision |
|---|---|---|
| D1 | Who deletes | **Staff in the CDP,** with `members.delete`, a new permission granted to *CDP Admin* only. The customer asks the outlet or support. The consumer API gets no "delete my account" call. |
| D2 | Delete how | **A soft delete:** `members.deleted_at`. Orders, points, consent history, SMS Deliveries and the audit trail stay as they are and stay linked to the Member. The user first chose anonymising, then soft delete "for now". |
| D3 | Marketing | **Every consent the Member gave is withdrawn by the deletion,** in the same transaction, with the new source `deletion`. Every check that already asks about consent (Broadcast delivery, the consent counts) then leaves the Member out, and if the Member were ever restored, marketing would not resume on its own. The user's answer was "just disable marketing". |
| D4 | Notifying other systems | **Nobody, for now** (the user: "skip"). `MemberErased` to POS (POS contract §5) waits for the real erasure. POS and the Mini Program Backend find out when the CDP refuses the `member_id`. |

## Decisions on the design (approved by the user, 2026-10-28: "yes build it")

| # | Question | Decision |
|---|---|---|
| D5 | The same phone again | **A deleted Member does not hold their phone.** `members`' unique `(tenant_id, phone)` becomes a unique index on live Members only (`where deleted_at is null`). Lookup at POS and mini program Sign-in do not find the deleted Member, so the phone signs up as a new Member: no points, no history, consent as ticked at that sign-up (ADR-023). The other options were to block the phone, which keeps a customer who asked to be forgotten from rejoining, or to restore the old Member, which brings back what they asked to delete. |
| D6 | Everywhere else in the CDP | **Eloquent's `SoftDeletes` on `Member`,** so every `Member::query()` leaves deleted Members out with no change at the call site: <ul><li>the Member list, search and counts;</li><li>the profile, edit, export and points pages (404);</li><li>POS lookup and POS events (`member_not_found`);</li><li>Sign-in, points-to-cash and consumer events (`member_not_found`, the same as for a Member who never existed);</li><li>a STOP reply;</li><li>Segment Member names (`MemberDirectory`).</li></ul> A Member Token issued before the deletion still verifies at the Mini Program Backend until it expires, but the CDP refuses its `sub`. |
| D7 | Points | **Points held for a mini program order are released** by the deletion. The ledger and its lots are kept as they are, and nothing is redeemed or expired for the deletion itself. Expiry runs on as usual. |
| D8 | Warehouse | **`raw_cdp.members` loads `deleted_at`** (granted to `cdp_loader`, listed in the `cdp` dlt source), and `stg_cdp__members` leaves deleted Members out. Every mart drops them on the next daily build: the profile, and the Visit and points facts, which hold facts per Member for Segments only (the Dashboard's sales come from POS data, not these marts). `raw_cdp` keeps their rows. *Changed in the build: the design kept their order and points facts in the marts, which would have failed the marts' check that every Member in them has a profile.* Until that build, a Broadcast to a Segment may still list a deleted Member, but their consent is withdrawn (D3), so nothing is sent. |
| D9 | Undoing | **No restore in the CDP.** An operator can clear `deleted_at` in the database, if the phone is still free (D5). Consent stays withdrawn (D3), and the Member opts back in at their next sign-up. |
| D10 | Audit | **A new audit action, `deleted`,** on the Member's audit trail, with the staff user and the time. An optional reason, of at most 200 characters, such as "Customer emailed on 28 Oct", is kept with it. |

## Pieces

| Piece | What |
|---|---|
| Migration (`customer`) | Add `members.deleted_at` (nullable, indexed with `tenant_id`). Replace the unique `(tenant_id, phone)` with a partial unique index `where deleted_at is null`. The trigram search index stays. `member_audits.changes` holds the reason. |
| `Member` | `SoftDeletes`. The CONTEXT.md glossary gains "Deleted Member". |
| `DeleteMember` (`App\Customer\Members`) | One transaction: <ul><li>lock the Member's points, as points-to-cash does before it holds them;</li><li>withdraw each consent the Member gave (source `deletion`);</li><li>release any held reservations;</li><li>set `deleted_at`;</li><li>add the `deleted` audit row.</li></ul> It is idempotent: a Member already deleted is a 404. |
| `members.delete` | Added to the `genie/auth` permission catalogue, and granted to `CdpAdmin`. The portal's role catalogue shows it. |
| Staff UI | A *Delete Member* button in the profile's actions, next to *Export data* and *Edit*, for `members.delete` only. The confirmation names the Member and their phone, says what happens (marketing stops; points, orders and history are kept but hidden; the phone can sign up again as a new Member), and takes the optional reason. After the deletion, staff go back to the Member list, with a flash message. Shown in English, Malay and Chinese. |
| Warehouse | `deleted_at` in the `cdp` source's `members` columns and in `loader_role.sql`'s grant. `stg_cdp__members` filters on it, and `int_cdp_visits`, `cdp_member_points_daily` and `cdp_member_points_expiring` keep only Members in it. dbt unit tests cover each. |
| Tests | Covered: <ul><li>the deletion itself: consent, holds, the audit and its permission;</li><li>each path in D6 refusing or leaving out the Member;</li><li>the same phone signing up again, at POS and through Sign-in;</li><li>Broadcast delivery skipping a deleted Member;</li><li>the pipeline's column test.</li></ul> |
| Docs | <ul><li>`04-slices.md` row 14;</li><li>`01-product.md` M6, where deletion becomes supported as a soft delete;</li><li>POS contract §5, noting that `MemberErased` is not sent yet;</li><li>this file's Result section;</li><li>`handoff.md`.</li></ul> |

## Not in this slice

- Anonymising or erasing the data, in the CDP, `raw_cdp` or backups. `MemberErased` to POS. A deletion request from the customer through the mini program. A retention period after which soft-deleted Members are erased.

## Result (2026-10-28)

Built as designed, with D8 changed (above). Baseline after it:
- `apps/cdp`: 429 tests pass, run serially;
- `packages/genie-auth`: 74 pass;
- `dbt build --select tag:cdp`: PASS=54;
- `tests/test_cdp_source.py`: 15 pass.

Pint, `types:check` and `lint:check` are clean.

- **The deletion:**
  - `DELETE /members/{member}`, with an optional `reason` (at most 200 characters), for `members.view_personal` and `members.delete`.
  - `DeleteMember` does the work in one transaction; the steps are listed under Pieces above.
  - A Member already deleted is a 404.
- **Hidden everywhere:**
  - `SoftDeletes` on `Member`, and route model binding, cover the paths in D6.
  - Tests cover the list, the counts, search, the profile, edit, export, POS lookup, points-to-cash and POS events.
  - Signing up again works both at POS and through Sign-in. A Broadcast that still names a deleted Member skips them.
- **The phone:** migration `2026_10_28_000003_soft_delete_members` swaps the unique `(tenant_id, phone)` for a partial unique index on live Members. Its `down` removes deleted Members first, so the old index can come back.
- **The UI:** `DeleteMemberDialog` lists what happens and takes the reason. It has text in English, Malay and Chinese. The consent history labels the new source *Withdrawn when the Member was deleted*.
- **Checked against local data:**
  1. Deleted one of Hungry House's Members who had an order.
  2. Ran `sync.cdp`.
  3. `raw_cdp.members` has their `deleted_at`, and `raw_cdp.pos_orders` still has their order.
  4. They are in neither `cdp_member_profile` nor `cdp_member_daily`.
  5. The marts' data tests pass.
- **Deploying it:** the warehouse needs `cdp_loader` granted `deleted_at` before the next load. In dev, run `bin/setup`, or `loader_role.sql` on `genie_cdp_customer`.

**Follow-ups:**
- Erasure or anonymisation, with `MemberErased` to POS.
- A retention period, after which soft-deleted Members are erased.
- ~~A POS event for an order completed before the deletion, but sent after it, fails with `member_not_found`, like any unknown Member. Its order is not recorded.~~ Fixed 2026-10-29: the order is kept, and earns nothing (slice 5's D7: every completed order is stored). First as a Walk-in's; then, on the user's answer to R15, as the deleted Member's, like their earlier orders.

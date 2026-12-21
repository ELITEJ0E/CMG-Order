# ADR-043: An anonymised Member keeps their Member ID, orders and points

**Status:** Accepted. The user answered HITL 10 and 5 on 2026-11-23 ("just soft delete customer info, but keep orders bind to an unnamed customer id"); built the same day.

**Date:** 2026-11-23

**Replaces:** slice 14's Delete Member. **Refines:** [ADR-018](018-cdp-data-ownership-and-flow.md) (order links survive a deletion).

## Context

Slice 14 gave staff **Delete Member**, at the customer's request under the PDPA. The deletion was a soft delete: the Member's row kept every field under `deleted_at`, the CDP hid them from every screen, Segment and lookup, and the warehouse left them out of every mart, so a deleted Member's orders and points dropped out of the figures.

The CDP hi-fi v1.0 prototype has **Anonymise** in its place: the personal data goes, the Member ID stays, so past orders still add up, and All Members has a **Closed** tab that lists such accounts. The user chose it: anonymise replaces delete, the Member stays as an unnamed Member ID with its orders and points, the personal data is soft-deleted (hidden, not erased), and the Member's profile shows their orders only.

## Decision

1. **Anonymise replaces Delete Member,** with the same permission (`members.delete`, Admin) and the same optional reason. `deleted_at` stays the marker: an anonymised Member is soft deleted, so every query that left deleted Members out still leaves them out.
2. **The personal data moves to `anonymised_members`** (phone, first and last name, email, birthday, gender, notes, and when), one row per anonymised Member in the customer database. The CDP shows it nowhere and reads it for nothing. The Member's row is cleared of it in the same save, and a check (`members_phone_unless_anonymised`) keeps a phone on every Member not anonymised and none on one who is. The Members deleted before were anonymised the same way by the migration.
3. **The Member ID, orders and points stay.** The points balance is kept, not cancelled (the prototype cancels it and their Vouchers): nobody can reach the Member to use it, and the points figures do not move. Held points and held Vouchers are let go, as deletion did.
4. **Consent is withdrawn** (source `deletion`, kept as history) and push devices are removed; the phone is free to sign up again as a new Member, who starts afresh.
5. **Operations do not reach them; analytics count them.** The CDP's screens, lookups, Segments, Campaigns and Broadcasts leave them out. All Members lists them only on its **Closed** tab (Status *Anonymised*), by Member ID, with no personal data; search does not find the archive. Their profile is their Member ID and orders, and changes nothing. An order of theirs names their Member ID on All Orders and its own page, with a note that the Member was anonymised.
6. **The warehouse keeps them in every mart.** `stg_cdp__members` no longer drops them; `cdp_member_profile` gains `anonymised`, and Segment matching (`SegmentFacts::matching`, which the customer analytics share) skips those rows. Visits, points, Lifecycle and Campaign results keep counting them, as their orders happened. The next load takes the cleared row into `raw_cdp` (anonymising moves `updated_at`).

## Considered options

| Option | Why not |
|---|---|
| Erase the personal data | The user asked for a soft delete: hidden, not erased. The archive keeps the option open for a later erasure job. |
| Keep the personal data on the row, hidden | Every query and export would have to remember to hide it; clearing the row makes a leak impossible by default. |
| Cancel the points, as the prototype does | Points figures (outstanding, expired) would move for a request that is about personal data. Nobody can use them either way. |
| A new status column in place of `deleted_at` | Every existing guard keys on the soft delete; a second marker would have to be kept in step with it. |
| Keep leaving them out of the marts | Figures would change on an anonymisation, which the user said they must not. |

## Consequences

- Customer migration `2026_11_23_000003_anonymise_members` must run before the code, and `dbt build --select tag:cdp` before Segment pages work (they read `cdp_member_profile.anonymised`). *(Revised 2026-11-27: the CDP's marts are their own dbt project, `data-pipeline/dbt/cdp/`, built by the runner's `cdp build`; a deploy that changes them queues it by itself, and `python -m runner request cdp build` runs it by hand.)*
- A Member factory state `anonymised()` and a Pest helper `anonymise()` replace soft deletes in tests: the check refuses a soft delete that leaves the phone.
- CONTEXT.md's *Deleted Member* becomes *Anonymised Member*.

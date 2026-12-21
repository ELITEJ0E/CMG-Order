# ADR-022: CDP personal data is encrypted at the storage level

**Status:** Accepted

**Date:** 2026-10-21

## Context

The CDP holds Members' personal data: phone, name, email, birthday, gender and notes. Requirement N4 says personal data is encrypted at rest. The CDP also needs:

- search by name, email and phone for staff (M4);
- an exact phone lookup at checkout (contract §3.1);
- a unique phone per Tenant (M2).

Encrypting columns in the application rules out name search. Phone lookup and uniqueness then need a keyed hash (a blind index) next to each encrypted value, and rotating the key means re-encrypting every row. Plan: [`slices/04-members.md`](../plans/customer-data-platform/archive/midfi-build/slices/04-members.md), D2.

## Decision

1. **Personal data is encrypted by the storage, not by the application.**
   - The CDP database runs on an encrypted volume, and its backups are encrypted. In production this is the managed database's encryption at rest.
   - The CDP's columns hold plaintext, so search, lookup and uniqueness use ordinary indexes.
2. **Inside the application, access is limited by Tenant and by permission.**
   - Every Member table is scoped to one Tenant. A query without a current Tenant fails, and composite foreign keys keep child rows on their Member's Tenant.
   - Personal data is shown only to users with `members.view_personal`. Everyone else sees counts.
3. **Personal data stays in the CDP database** (ADR-018). The warehouse receives IDs and events, never contact details.

## Considered options

| Option | Why rejected |
|---|---|
| Application-level encryption with a blind index for phone and email | No name search; exact-match search only; key rotation becomes a migration of every row; more code on the checkout path |
| Mixed: phone and name in plaintext, email, birthday and notes encrypted | Two ways of storing personal data, for little gain: the most identifying fields stay in plaintext anyway |

## Consequences

- Anyone with database credentials or a database dump can read personal data. Database access is restricted to the CDP's runtime roles and to named operators.
- Every deployment must provide encryption at rest for the CDP database and its backups. Dev Postgres does not, and holds only fake data.
- Application-level encryption can be added later for specific fields (e.g. notes), if a customer or regulator requires it, without changing how Members are found.

## Refinement (2026-10-27, CDP slice 8a)

Decision 3 holds for contact details, with one personal field allowed through: **the birthday.**

- `raw_cdp` in the warehouse holds a Member's full birthday, next to IDs and events, so dlt keeps one lineage from the CDP's `members` table. It never holds names, phone, email, gender or notes.
- The CDP's marts expose the **birth month only** (`cdp_member_profile.birth_month`), and the CDP reads only the marts. The birthday Automation (slice 10) reads the CDP database, not the warehouse.
- **Enforced twice.** The `cdp` dlt source lists every column it reads, and a pipeline test fails if a personal column is listed. The database role it signs in as, `cdp_loader`, has `select` on those columns only, so a column added to the CDP later is never readable by the pipeline until it is granted. Both are in `data-pipeline/cdp/`. *(Revised 2026-11-27, [ADR-044](044-one-database-login-per-job.md): the role is `cdp_source_reader` (it was `cdp_loader`), and its column grants are in `infra/postgres/grants/cdp.sql` and `cdp-customer.sql`, re-run after every deploy's migrations; the source's column list stays in `data-pipeline/cdp/source.py`. The CDP's warehouse is also its own database now, which no Dashboard login can open.)*
- The points ledger reaches `raw_cdp` without its free-text `note` or the staff `user_id` (CDP slice 8a2).
- PDPA deletion must reach `raw_cdp` and the marts too (CDP slice 14).

## Related

- [ADR-018](018-cdp-data-ownership-and-flow.md), [ADR-021](021-tenant-portal-and-staff-identity.md), [ADR-003](003-dbt-refresh-orchestration.md) ("The CDP's step")
- [`slices/08-segments.md`](../plans/customer-data-platform/archive/midfi-build/slices/08-segments.md)

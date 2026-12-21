# ADR-007: Source-Document Raw Landing

## Status

Accepted (2026-07-16)

## Context

API and document-database sources return semi-structured records with nested objects
(e.g. `enrolledFrom` on a loyalty member). dlt's default relational normalizer
flattens nested fields into path-separated columns (`enrolledFrom▶code` under the
`direct` naming convention). That shape is awkward for analytics handoff, loses
source fidelity when new fields appear, and diverges from tabular EIOS raw landing.

We need a consistent raw-landing policy for document-shaped sources while keeping
relational sources unchanged.

## Decision

**Document sources** (REST APIs, document databases) land in raw with:

- Source-specific document key column (e.g. `accountId`)
- Lineage columns (`tenant_id`, `data_source_id`, `ingested_at`)
- `payload` as PostgreSQL `jsonb` containing the complete source document

**Tabular sources** (EIOS MSSQL) continue relational verbatim landing with native
source columns plus lineage.

**Latest-only merge** on the document key: each run upserts the most recently
received document per key. Raw does not retain every historical version.

**Out of scope:** deletion reconciliation, immutable history, and promoting
business fields into raw columns. dbt staging extracts analytics fields from
`payload`.

Semantic fidelity is required (same fields and values); byte-for-byte preservation
of the original response is not.

## Considered options

- **Relational flattening (rejected):** creates path-separated columns, brittle
  schema evolution, and awkward dbt handoff for nested objects.
- **JSON-only with no promoted key (rejected):** merge keys and joins require
  extracting identifiers from `payload` at load time.
- **Promoted business fields in raw (rejected):** duplicates source data and
  couples raw schema to analytics field selection.

## Consequences

- `loyalty_member_list` is the first resource migrated to this shape.
- Existing flattened raw tables must be dropped and reloaded; rows are not
  migrated in place.
- Future mp_api and document-database resources should use
  `ingestion/source_document.py` before lineage stamping.
- Cross-ref ADR-002 (raw landing topology) and ADR-004 (source retention in core).

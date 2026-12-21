# Context Map

## Contexts

- [Beely (shared)](./CONTEXT.md) — terms every product shares: Tenant, Outlet, Staff, Plan, Entitlement, Role and the rest of staff identity
- [Dashboard](./apps/dashboard/CONTEXT.md) — the staff analytics app: dashboard pages, Ask Beely, and display of Answers
- **AI Engine** (external repo) — the conversational assistant behind Ask Beely: reads a Question, reads the Tenant's data, returns an Answer. It reads the Tenant's data from the Dashboard's cards ([ADR-042](./docs/adr/042-the-ai-engine-reads-the-dashboards-own-queries.md), [contracts](./docs/ai-engine/README.md)). Shared Chat terms live in the Dashboard glossary.
- [Data Pipeline](./data-pipeline/docs/CONTEXT.md) — ingestion, warehouse identity, and mart language
- [Customer Data Platform](./apps/cdp/CONTEXT.md) (`apps/cdp`) — separate app for Members, Consent, Segments, Campaigns and loyalty. Signed in through Keycloak.
- **Back Office** (`apps/backoffice`, with the Mini Program Backend in `apps/backoffice-api`; both copied from genie-backoffice, where the Mini Program itself still lives) — the staff's home: a Tenant's setup, Outlets and the Mini Program; later Tenants, staff, Roles and Entitlements (ADR-047). Holds the Mini Program Backend, which owns Mini Program orders (ADR-029).
- [POS](./apps/pos/CONTEXT.md) (`apps/pos` the backend, `apps/pos-terminal` the Android app) — Genie's in-house POS; owns orders and the Menu (including Promotions) ([ADR-051](./docs/adr/051-the-pos-is-built-in-genie-suite.md))

## Relationships

- **Laravel → AI Engine**: Ask Beely sends a Question with Tenant and Selected Period (and other dashboard filters).
- **AI Engine → Dashboard** (ADR-042): the AI Engine reads cards and the masking map at `/api/ai/v1`, with the data grant Laravel sends with each Question or Daily Brief.
- **AI Engine → Laravel**: The AI Engine returns an Answer. Laravel displays that Answer on Ask Beely.
- **POS → CDP** (ADR-018): Member lookup and sign-up at the counter; `OrderCompleted` events via outbox for points earning, Member resolution and Automations. Only for Tenants with the CDP. Voucher and points redemption at the counter are not built (ADR-051).
- **CDP → Data Pipeline** (ADR-018): the CDP is a Source (`raw_cdp`) carrying IDs and events, no contact details.
- **Data Pipeline → POS** (ADR-051): the pipeline reads the POS's read-only API (`/api/pipeline/v1`) with its own Keycloak client, as the Source `genie` into `raw_<slug>_genie`; the POS's database is not read.
- **Keycloak → Back Office / Dashboard / CDP** (ADR-021, ADR-047): SSO (OIDC); tokens carry user, Tenant, Roles and Entitlements. Keycloak is the record for them until the Back Office manages them. The Back Office signs in on its own until it joins.
- **Back Office → POS** (ADR-047, ADR-051): the Back Office calls the POS's admin API (`/api/admin/v1`) with a Keycloak service token; it will provision POS staff and configuration (until then the POS backend holds them). POS staff sign in on the device with a PIN.
- **Mini Program Backend → CDP** (ADR-029, ADR-030): signs customers in as Members and sends completed orders, over the consumer API.

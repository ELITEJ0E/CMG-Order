# Genie FastAPI Mart Tool Contract

> **Archived 2026-11-26. Never built:** no `/tools/mart-query`, no `GenieDataScopeToken`. The AI Engine reads the Dashboard's cards instead ([ADR-042](../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md), [data contract](../ai-engine/data-contract.md)).

This document defines the HTTP contract for the mart-query tool service that the external Genie AI agent will call. Laravel issues a signed scope token; the FastAPI service must enforce tenant and filter bounds from that token and ignore any tenant values supplied by the agent or LLM.

## Purpose

Allow the Genie agent to answer natural-language questions about warehouse marts by executing structured, tenant-scoped SQL against PostgreSQL `marts.*` tables.

## Service location

- Planned home: `data-pipeline` or `ai-api` Python service
- Base path example: `POST /tools/mart-query`
- Database: shared Postgres warehouse (same instance as dbt/dlt), schema `marts`

## Authentication

- Requests include `Authorization: Bearer <GENIE_MART_TOOL_API_KEY>` (service-to-service)
- Every request must include a Laravel-issued `scope_token` (encrypted payload from `GenieDataScopeToken`)

## Request

```json
{
  "scope_token": "<encrypted token from Laravel>",
  "intent": {
    "mart": "monthly_sales_by_outlet",
    "grain": "monthly",
    "metrics": ["gross_sales", "net_sales", "total_orders", "avg_order_value"],
    "dimensions": ["outlet_id", "outlet_name", "channel", "order_type"],
    "filters": {
      "month": 5,
      "year": 2026,
      "outlet_ids": ["outlet-a"],
      "channels": ["pos"],
      "order_types": ["dine-in"]
    },
    "limit": 100
  }
}
```

### Supported marts

| `mart` value | Table | Grain |
|---|---|---|
| `daily_sales_by_outlet` | `marts.mart_daily_sales_by_outlet` | daily (`business_date`) |
| `monthly_sales_by_outlet` | `marts.mart_monthly_sales_by_outlet` | monthly (`month`) |
| `monthly_menu_performance_by_outlet` | `marts.mart_monthly_menu_performance_by_outlet` | monthly (`month`) |
| `daily_menu_performance_by_outlet` | `marts.mart_daily_menu_performance_by_outlet` | daily (`business_date`) |

### Scope token payload (after Laravel decrypt)

```json
{
  "tenant_id": 42,
  "filters": {
    "outlets": ["outlet-a"],
    "channels": ["pos"],
    "orderTypes": ["dine-in"],
    "period": "monthly",
    "month": "5",
    "year": "2026"
  },
  "exp": 1719750000
}
```

## Scope enforcement rules

1. Reject expired tokens (`exp < now()`).
2. Always inject `tenant_id` from the validated token into every SQL query.
3. Treat dashboard filter bounds from the token as maximum scope:
   - If token filters include specific outlets/channels/order types, requested filters must be a subset.
   - If token filters use sentinel values (`all-outlets`, etc.), allow broader intent filters within the same tenant.
4. Ignore any `tenant_id` or tenant-like field in `intent` or free-form agent input.
5. Cap `limit` server-side (recommended max: 500 rows).

## Response

```json
{
  "rows": [
    {
      "month": "2026-05-01T00:00:00+00:00",
      "tenant_id": 42,
      "outlet_id": "outlet-a",
      "outlet_name": "Outlet A",
      "channel": "pos",
      "order_type": "dine-in",
      "gross_sales": "12500.00",
      "net_sales": "11800.00",
      "total_orders": 420,
      "avg_order_value": "28.10"
    }
  ],
  "meta": {
    "mart": "monthly_sales_by_outlet",
    "row_count": 1,
    "refreshed_at": "2026-06-30T04:00:00+00:00"
  }
}
```

## Error responses

| Status | When |
|---|---|
| 400 | Invalid/expired scope token, unknown mart, invalid intent shape |
| 403 | Intent filters exceed token scope |
| 422 | Validation errors |
| 500 | Database/query failure |

Error body:

```json
{
  "error": "scope_token_expired",
  "message": "The data scope token has expired."
}
```

## Connection configuration

Align with existing warehouse config:

| Source | Variables |
|---|---|
| dbt | `DBT_HOST`, `DBT_PORT`, `DBT_USER`, `DBT_PASSWORD`, `DBT_DATABASE` |
| dlt destination | `[destination.postgres.credentials]` in `.dlt/secrets.toml` |
| Local docker | host `127.0.0.1`, port `54321`, database `postgres` |

Use schema-qualified table names (`marts.mart_*`), not legacy `genie.mart_*`.

## Agent integration notes

- Laravel chat endpoint (`POST /api/genie/chat`) forwards `scope_token`, `tenant_id`, and dashboard `filters` to the external agent.
- The agent should pass the same `scope_token` unchanged to this FastAPI tool on every mart query.
- The agent streams answers to Laravel using SSE frames:

```
data: {"type":"message_start"}

data: {"type":"token","content":"..."}

data: {"type":"message_end"}

data: [DONE]
```

## Testing expectations (later build)

- FastAPI `TestClient` against seeded `marts.*` fixtures
- Assert tenant scoping from token cannot be widened by request params
- Assert subset filter enforcement against token bounds
- Assert unknown/expired tokens are rejected

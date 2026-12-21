# AI Engine

The AI Engine is the external service behind Ask Beely and Today's Brief. These pages are what it and the Dashboard agree on. The decision behind the data API is [ADR-042](../adr/042-the-ai-engine-reads-the-dashboards-own-queries.md); the build plan is [`docs/plans/ai-gateway-refactor/plan.md`](../plans/ai-gateway-refactor/plan.md).

| Page | What it is | Until |
|---|---|---|
| [data-contract.md](data-contract.md) | How the AI Engine reads one Tenant's cards at `/api/ai/v1`: the data grant, the card envelope, batch, masking, errors | live |
| [data-openapi.json](data-openapi.json) | The contract's machine-readable half, written by `php artisan scramble:export --api=ai`. A test fails if it differs from the code | live |
| [stream-contract.md](stream-contract.md) | How the AI Engine streams an Answer back to Laravel | live |
| [local-testing.md](local-testing.md) | Trying the Dashboard and the AI Engine together on your machine | live |

The cutover is done: the AI Engine reads only these cards since its build of 2 December 2026 (its T080), and `ai-gateway` was retired on 14 December. What the AI Engine team changed to leave it, and which card replaced each gateway field, are in [`docs/archive/cutover-handoff.md`](../archive/cutover-handoff.md) and [`gateway-map.md`](../archive/gateway-map.md).

Shared terms: Tenant in the [root glossary](../../CONTEXT.md); Question, Answer and Card in [`apps/dashboard/CONTEXT.md`](../../apps/dashboard/CONTEXT.md).

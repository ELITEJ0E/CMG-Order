# genie/shared

Shared, framework-agnostic PHP code used across all Genie apps (api, portal, mini, landing).

**Put code here when it is used by — or could be used by — more than one app.**
Do not copy logic between apps; depend on this package instead.

## What belongs here
- Enums (e.g. subscription plans, statuses)
- Value objects (e.g. Money, TenantId)
- DTOs for cross-app contracts
- Pure helpers / formatters
- Interfaces/contracts shared across apps

## What does NOT belong here
- App-specific controllers, routes, views
- Anything that depends on a single app's framework wiring

## Namespace
`Genie\Shared\` → `src/`

## Consuming it
Each app's `composer.json` references this via a local path repository:

```json
"repositories": [{ "type": "path", "url": "../../packages/genie-shared" }],
"require": { "genie/shared": "*" }
```

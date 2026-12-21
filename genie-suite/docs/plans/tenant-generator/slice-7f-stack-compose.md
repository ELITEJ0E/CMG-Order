# Slice 7f: `bin/demo-tenant --stack compose` and `--no-batch-build`

Part of [staging.md](staging.md) ("One script on dev and staging", "A day on staging"). Facts and line numbers are in
[staging-map-infra.md](staging-map-infra.md) §3 and §4 (at `cc09f387`; 7e has since changed the reset half: read
[notes-slice-7e.md](notes-slice-7e.md) for the helpers as they now stand). The Demo image is 7a's
([notes-slice-7a.md](notes-slice-7a.md)).

## Requirement

`bin/demo-tenant up|reset|check <name> [-y] [--dry-run] [--stack dev|compose] [--no-batch-build]`. `--stack dev` (the
default) behaves exactly as today. `--stack compose` runs every step, branch and guard against the staging Compose stack
(`infra/docker/docker-compose.yml`, run from the host's checkout), changing only the helpers that start a process or read
the host. The step table in staging.md says what each step becomes; in short:

| Concern | `--stack compose` |
|---|---|
| The Demo image | Built once at the start of `up`, `reset` and `check` (`docker compose --profile demo build demo`, mostly cached), so no step runs a stale seeder; then `docker compose --profile demo run --rm demo …` for each step. |
| Generator, Registry, manifest, the files' directory | in `demo`, from `/app`: `php tools/tenant-generator/tenant-generator …`; the directory test and `manifest_field`'s read happen in the container (the files are in the `demo_tenants` volume, not on the host). |
| CDP seed, reset, check, `rhythms:rebuild` | `php artisan …` in `demo`. |
| Runner requests | `docker compose exec -T runner python -m runner request …` (with `--wait`, or `--dry-run` as 7e added). |
| SQL reads (guards, `plan_loads`, `latest_loaded`) | `docker compose exec -T <service> psql …` on the right server and database: the warehouses on `postgres` (pool_1 is `$WAREHOUSE_POOL_1_DATABASE` there, not `genie_analytics`; the CDP warehouse `genie_cdp_warehouse`), the CDP's own databases on `cdp-postgres`. Sign in with the container's own environment (`sh -c 'psql -U "$POSTGRES_USER" …'` or what the services define), so the script reads no secret on the host. Read the names from the compose file and `infra/docker/.env.example`. |
| Guards | the services `postgres`, `cdp-postgres`, `runner`, `keycloak` running (`docker compose ps`); the runner's image has `tenants/<slug>.toml`; `infra/docker/.env` and `apps/cdp/.env.staging` exist; no active run (7e's query, on the right servers); 0003 applied (7e's guard); the realm login for `up`, through `kcadm` in the `keycloak` container with its own admin environment. Replace `guard_runner`'s `pgrep`/`lsof` checks, which are dev's. |
| Dev-only steps, skipped under compose with a line saying why | the Dashboard's `DemoTenantSeeder` (staging makes Tenant 9001 and its user once, at host setup: 7g); `raw_schema` (staging's `warehouse.sql` grants it: plan.md, "Calls the build made (staging)"); the Dashboard's `demo-tenant:check` (no core in the `php` image; 7i's dbt tests replace it); localhost sign-in URLs (print staging's, or none). |
| Tools | `preflight` needs only `docker` and `python3` (if `python3` is still used on the host). |

`--no-batch-build` (either stack): `plan_loads` never sets `BATCH=1`; the prompt and the summary say the `pool_1` batch
build is left to the 03:00 nightly. The CDP build after seeding stays (the CDP check reads its marts).

Put every stack difference in the helpers and a few `if compose` branches at the dev-only steps: no second copy of a
step. Keep `--dry-run`'s promise: on compose it runs only what reads (guards, plans, `request --dry-run`) and prints the
rest.

## Files

| File | Change |
|---|---|
| `bin/demo-tenant` | The arg loop (`--stack`, `--no-batch-build`), the header, the helpers, the guards, `files`, `plan_loads`, `confirm_up`, `up`, `check`. |
| `tools/tenant-generator/README.md` | "Running a Demo": the flags, and a short "On staging" paragraph pointing at the runbook (7g writes the runbook). |
| `infra/docker/docker-compose.yml` | Only if a check finds the `demo` service needs it (e.g. a `mem_limit`: the seed's peak is still unmeasured; leave a note if you can't measure it). |

## Tests

No bash test framework exists; follow slices 5 and 6 (notes-slice-5.md, notes-slice-6.md): `bash -n`, `shellcheck` if
installed, and dry runs.
- **Dev, unchanged:** `bin/demo-tenant up kopitiam --dry-run` and `reset kopitiam --dry-run` print the same steps as
  before this slice (compare with the output 7e saved), and with `--no-batch-build` the batch build is gone.
- **Compose:** no staging stack runs here, so use a `docker` shim first on `PATH` (a script in the scratchpad) that
  logs each call and answers what the script reads (`compose ps`, `psql` queries, `registry`, the manifest, `runner
  request --dry-run`). Run `up`, `reset` and `check` with `--stack compose --dry-run`, and `up --stack compose -y
  --no-batch-build` against the shim: check every docker call names the right service and database, that nothing calls
  `php`, `uv` or `docker exec genie-*` on the host, and that the dev-only steps are skipped with their line. Save the logs
  to `notes-slice-7f-output.txt`.
- Don't run anything for real against the dev stack, and start or stop no container.

## Notes

Keep `docs/plans/tenant-generator/notes-slice-7f.md`: the exact command the 02:30 timer will run (7g puts it in the unit),
the services and variables the script expects on the host, and decisions. After a compaction, read it and this map before
any code.

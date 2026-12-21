# Handoff: one database role per app on staging's CDP Postgres

**Status:** Superseded by [ADR-044](../../adr/044-one-database-login-per-job.md) (2026-11-27): one login per job, split by product, on both servers. Kept as written.

Written 2026-11-03. Branch `feature/cdp` (main checkout, `/Users/bx.chiew/dev/work/genie-suite`), last commit `dad1b3f`. The staging host runs `feature/cdp` from `/opt/docker/genie-suite`. The user pushes the branch and deploys by hand; never run `infra/docker/docker-compose.yml` on the Mac (its `postgres` mounts the dev volume).

## The task

On staging, the CDP's Postgres (`cdp-postgres`) has a single account, `CDP_DB_USERNAME` (`postgres` in `infra/docker/.env.example`). The image creates it as a superuser, and every client of that Postgres signs in with it:

- the CDP and `cdp-migrate`, for `genie_cdp` and `genie_cdp_customer` (`infra/docker/docker-compose.yml`, the `x-cdp` anchor: `DB_USERNAME`/`DB_PASSWORD`)
- Keycloak, for `keycloak` (`KC_DB_USERNAME`/`KC_DB_PASSWORD`, in the `keycloak` service)
- `cdp-db-init`, which creates the three databases on each `up`

The user asked why everything uses `postgres` and how to change that. They were offered the option below as the recommendation, then asked for this handoff. **They have not yet said to build it. Confirm with them before starting.**

Why it happened: the staging compose (`249fda2`) copied the dev setup (`docker-compose.yml`: `postgres`/`postgres` everywhere). Why it matters: a SQL injection in the CDP, or a bad migration, has superuser reach over Keycloak's database (users and client secrets).

## Recommended design (not built)

| Role | Owns | Used by |
|---|---|---|
| `CDP_DB_USERNAME` (superuser, stays as is) | nothing new | `cdp-db-init`, and the manual `loader_role*.sql` runs |
| `cdp_app` (new, not a superuser) | `genie_cdp`, `genie_cdp_customer` and their objects | the CDP's containers and `cdp-migrate` |
| `keycloak` (new, not a superuser) | `keycloak` and its objects | Keycloak |

1. **`infra/docker/.env.example`**: add `CDP_APP_DB_USERNAME`/`CDP_APP_DB_PASSWORD` and `KEYCLOAK_DB_USERNAME`/`KEYCLOAK_DB_PASSWORD`. Make each `${…:?}` in the compose file, like the others.
2. **`infra/docker/docker-compose.yml`**: the `x-cdp` anchor and `keycloak` sign in with the new roles. Keep `POSTGRES_USER: ${CDP_DB_USERNAME}` (Postgres reads it only when the data directory is empty).
3. **`cdp-db-init`**: on every `up`, and safe to re-run, the same way `data-pipeline/cdp/sql/loader_role.sql` handles `cdp_loader` (`create role … where not exists` with `\gexec`, then `alter role … password`):
   - create each role if missing, and set its password from the env file;
   - create each database `OWNER` its role, or `ALTER DATABASE … OWNER TO` it when the database already exists;
   - `REVOKE CONNECT ON DATABASE … FROM PUBLIC` on all three, so neither app can connect to the other's database. `cdp_loader` keeps its access: `loader_role.sql` and `loader_role_cdp.sql` grant it `CONNECT` explicitly.
   - Consider moving the SQL into a file under `infra/staging/` run by `psql -f`. The current `command:` is an inline shell loop, and `$$` escaping gets hard to read as it grows.
4. **One-off migration for the existing staging host.** Every table, sequence and view there is owned by `postgres` today, because migrations and Keycloak created them as it. `REASSIGN OWNED BY postgres TO …` is refused for the bootstrap superuser, so loop over `pg_class` in schema `public` (and any other non-system schema; check Keycloak's) in each database with `ALTER … OWNER TO`. Write it as a script that is safe to re-run, and document it in `infra/staging/README.md` with the order: stop the CDP's containers and Keycloak, run the script, deploy.
5. **README**: describe the roles in *First time on a host*, and add a row to the Deploy section's what-changed table (`77247f6`) if new env keys are added.

Things to check while building:
- On Postgres 18, the database owner owns schema `public` (`pg_database_owner`), so `cdp_app` can create tables there without an extra grant. Confirm this against `postgres:18-alpine`.
- After `ALTER … OWNER`, `cdp_loader`'s column grants should remain (grants survive an owner change; only the grantor changes). Check with `has_column_privilege('cdp_loader', 'reservations', 'returned_at', 'select')`, then run the batch load.
- The CDP opens two connections with the same credentials (`DB_DATABASE`, `DB_CUSTOMER_DATABASE`). Check `apps/cdp/config/database.php` for any other connection that assumes superuser rights. `cdp-migrate` runs `composer run migrate`; check it does nothing that needs `CREATE EXTENSION` or similar. If it does, the superuser has to create the extension once.
- Keycloak creates its schema on first start, so a new host needs only the role and the database owner.

Out of scope unless the user asks: the Dashboard's Postgres (`postgres` service, `POSTGRES_USER: ${DB_USERNAME}` from `apps/dashboard/.env.staging`) has the same pattern. Mention it and leave it for later.

## Staging deploy state at handoff (context, not the task)

The user was deploying `feature/cdp` to staging. Its last deploy was from before slice 7, so this pull brought every change since then.

- Done by the user: `GENIE_MOBILE_APP_CLIENT_SECRET` added; `genie-mobile-app` imported in the Keycloak console (template now `infra/staging/genie-mobile-app-client.json`, secret placeholdered, `77247f6`); `secrets.staging.toml` written (ports fixed to 5432); `cdp_loader` created on both CDP databases.
- The first `sync.batch` run failed with `relation raw_cdp.… does not exist`: dlt creates no table for a CDP table with no rows. Fixed in `dad1b3f` (`create_empty_tables` in `data-pipeline/cdp/pipeline.py`, test in `tests/test_cdp_source.py`). **Not yet confirmed on staging**: the user has to push, pull, `up -d --build` (the pipeline code is in the Dashboard's image), then re-run `sync.batch`.
- Open with the user: `GENIE_MOBILE_APP_CLIENT_SECRET` in `infra/docker/.env` should match the secret the client was imported with, and that secret is weak; the user was advised to regenerate it before sending it to the Mobile App team.
- `data-pipeline`'s full suite has 5 failures that predate this work (`test_eios_fake_source`, `test_eios_source`, three in `test_reshape_hh_order_members`). Running pytest rewrites three `data-pipeline/docs/dlt_raw_*_handoff.json` files; `git checkout` them afterwards.
- Uncommitted and the user's own, so leave them alone: the `.gitignore` change and the untracked `docs/ecosystem/`, `docs/plans/...` files.

## References

- `infra/staging/README.md`: deploy, first-time steps, the warehouse load, Keycloak
- `infra/docker/docker-compose.yml`: the `x-cdp` anchor, `cdp-postgres`, `cdp-db-init`, `keycloak`
- `data-pipeline/cdp/sql/loader_role.sql`, `loader_role_cdp.sql`, `reader_role.sql`: the existing safe-to-re-run role scripts to imitate
- ADR-022 (personal data stays in the CDP), ADR-021 (Keycloak) under `docs/plans/customer-data-platform/`
- Memory: `cdp-staging-deploy.md` (decisions: two `--env-file`s, no setup script, port-based hosts)

## Suggested skills

- `grilling`: before building, confirm the role names, whether the superuser stays named `postgres`, and whether the Dashboard's Postgres is included.
- `tdd`: there's no automated test for compose. Use it for any SQL helper you can test against a throwaway `postgres:18-alpine` container: run the role script twice, then check the owners and that `CONNECT` is revoked.
- `wizard`: for the one-off steps on the live host (stop services, change owners, deploy, check), which only the user can run.
- `domain-modeling`: only if the change needs an ADR, which is likely: "each app signs in to its own database as its own non-superuser role".

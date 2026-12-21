# dbt

A dbt project per product, and a package of what they share. Neither project reads a model the other builds, so each product's warehouse builds without the other's.

```
data-pipeline/dbt/
├── profiles.yml       # a profile per project, a target per warehouse (DBT_* from .env)
├── .env               # DBT_* settings, not committed
├── dashboard/         # the Dashboard's project
├── cdp/               # the CDP's project
└── shared/            # a macro package both install (`local: ../shared`)
```

| Directory | Builds | Run by |
|---|---|---|
| `dashboard/` | in `genie_analytics`: `staging` views, `core` and `marts` incremental tables, the seeds in `staging` | `sync/transform.py`: the speed layer on each Sync (`tag:speed`), the batch build each night (the runner's `dashboard batch_build`) |
| `cdp/` | in `genie_cdp_warehouse`: `staging` views and the `cdp` marts, rebuilt in full, from `raw_cdp` | `sync/cdp.py` (the runner's `cdp build` each night, or `python -m sync.cdp`) |
| `shared/` | nothing: macros only | installed by both through their `packages.yml` |

Each project keeps its own `target/`, `logs/` and `dbt_packages/`.

## Warehouses and logins

Each project has its own profile in `profiles.yml`, and in it a target per warehouse database it builds, named as the warehouse is everywhere else, so neither can build in the other product's warehouse. A target's settings are `DBT_<TARGET>_*`:

| Project | Profile | Target | Database | Settings | Signs in as |
|---|---|---|---|---|---|
| `dashboard/` | `dashboard` | `pool_1` (default) | `genie_analytics` | `DBT_POOL_1_*` | `dashboard_transform` |
| `cdp/` | `cdp` | `cdp_warehouse` | `genie_cdp_warehouse` | `DBT_CDP_WAREHOUSE_*` | `cdp_transform` |

The `dashboard` profile's targets are the Dashboard's warehouses: a Tenant's file (`tenants/<slug>.toml`, `warehouse =`) naming any other is refused, and the runner builds each with `--target <name>` (`../README.md`, "Warehouses and placement"), with dbt's `target/` and `logs/` under the name, so two warehouses' builds never share them. Each target is named as dlt names its destination (`[destination.pool_1.credentials]`, `[destination.cdp_warehouse.credentials]`), so a load and its build reach one database; `tests/test_cdp_source.py` holds the CDP's to it. `bin/setup` writes the dev settings into `.env`, and renames an `.env` from before (`DBT_HOST` and the rest become `DBT_POOL_1_*`); one from before may sign in as `postgres` (then run `bin/setup` again after a build, so `dashboard_transform` owns what it made).

Each warehouse has a loader, a transform and readers. Who may do what is `infra/postgres/grants/warehouse.sql` (`-v product=dashboard` or `cdp`); the logins are `infra/postgres/roles/genie-postgres.sql`.

| Warehouse | Loader (dlt) | Transform (dbt) | Readers |
|---|---|---|---|
| `genie_analytics` (`pool_1`) | `dashboard_raw_loader`: owns every `raw_*` schema and dlt's state in it | `dashboard_transform`: owns `staging`, `core`, `marts`, `dbt_test__audit`; reads `raw_*` | `dashboard_reader` (the Dashboard's `warehouse_pool_1` connection): all of `core` and `marts` |
| `genie_cdp_warehouse` | `cdp_raw_loader`: owns `raw_cdp` and dlt's state in it | `cdp_transform`: owns `staging`, `cdp`, `dbt_test__audit`; reads `raw_cdp` | `cdp_reader` (the CDP): `cdp` only |

Readers are read-only (`default_transaction_read_only`, on the login). Where each read grant lives, and why:

- **The transform reads raw** by the loader's default privileges, set by `warehouse.sql`: dlt makes a new raw table at any load, and nothing else would grant on it.
- **A reader reads a built table** by the `grants:` config in `<project>/dbt_project.yml`: dbt grants it at each build and revokes any grant its config lacks (one made by its own login), so a grant made by hand would last only until the next build. `tests/test_warehouse_readers.py` keeps `dashboard_reader` the only reader granted. A reader's `usage` on its schemas is granted once by `warehouse.sql`, since models granting it in parallel collide ("tuple concurrently updated").
- **Tables built before a grant was configured** get it at their next build, or now with `dbt run-operation grant_readers` in `dashboard/` (macro `grant_readers`), as `dashboard_transform`.

Only a table's owner may index it, so the indexes on raw tables that the speed models read by are made by the load, as the loader, right after each load (`ingestion/raw_indexes.py`). Each is declared once, on its table in `eios/source.py`, `eios_hh/source.py` or `genie/source.py`; each speed model names the ones it relies on in `meta.raw_indexes`, and `tests/test_raw_indexes.py` fails when the two disagree or an expression is not its staging view's. dbt never indexes a raw table.

## What `shared/` holds

- `business_timezone()`, `current_business_date()` and `cdp_as_of_date()` (the member marts' as-of date, the last Closed Day; the var `cdp_as_of_date` pins it).
- The CDP's Lifecycle Stage rule (`cdp_stage_gap_days`, `cdp_stage_last_day`, `cdp_lifecycle_stage`), which the Dashboard's member marts use too.
- `generate_schema_name`: each project's own calls it, since dbt ignores a package's.
- `first_demo_tenant_id()` (9001, the runner's `FIRST_DEMO_TENANT_ID`): a Demo Tenant is one found in a project's raw data at or above it, for the Demo data tests (below); `--vars '{first_demo_tenant_id: ...}'` overrides it for one run.
- `packages.yml`: dbt_utils, pinned once; each project gets it by installing `shared`.

dbt finds a package's macros only by the package's name: call them as `shared.current_business_date()`, inside `shared/` too. A package's vars never reach the projects that install it, so the timezone is `business_timezone()`'s default (`Asia/Kuala_Lumpur`); `--vars '{business_timezone: ...}'` overrides it for one run.

## Running dbt

From this directory, with the environment [`../AGENTS.md`](../AGENTS.md) sets up:

```sh
cd cdp                  # or dashboard
dbt deps                # first run, and after a packages.yml change here or in ../shared
dbt build               # the CDP's whole project: its models, unit and data tests
```

In Python, `sync.transform.run_dbt(project, command, args, target=...)` runs one command over `dashboard` or `cdp` in one warehouse; `build_warehouse(warehouse, extra_args)` is `dbt build` over the Dashboard's in that warehouse, such as `--full-refresh --select ...`.

**The Demo data tests** are each project's `tests/demo/`, tagged `demo` by folder in its `dbt_project.yml`: each Demo Tenant's raw orders against the marts per business date, and that it has orders on the last Closed Day; in the Dashboard's, also that no order's channel or order type is `unknown`, and that a Demo with regions has one on every outlet. Neither build runs them (`sync/transform.py` excludes `tag:demo`, `DEMO_SELECTOR`); the runner's `dashboard batch_build` and `cdp build` run them after, as their last step `demo data` (`dbt test --select tag:demo`), so a failure never holds back a watermark (`../README.md`, "The Demo data tests"). With no Demo Tenant in a warehouse they pass. By hand, they only read: `dbt test --select tag:demo`, and `dbt show --select <test>` for a test's rows; `--vars '{first_demo_tenant_id: 99999}'` shows them passing with no Demo.

The Dashboard's raw schemas are vars (`eios_raw_schema`, `eios_hh_raw_schema`, `mp_api_raw_schema` in `dashboard/dbt_project.yml`), as is the CDP's (`cdp_raw_schema`); override one for a run with `--vars '{"eios_raw_schema": "raw_sb_eios_mock"}'`.

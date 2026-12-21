# data-pipeline agent notes

Plain open-source dlt, no dlthub: the classic `uv run dlt pipeline <name> info` CLI works. See [README.md](README.md).

HH EIOS seed substitutes (outlet region, Ideal Unit Cost, item class, value maps): [docs/HH_EIOS_SEED_SUBSTITUTES.md](docs/HH_EIOS_SEED_SUBSTITUTES.md).

## dbt

Three dbt directories in `dbt/` ([its README](dbt/README.md)): `dashboard/` and `cdp/` are projects, `shared/` is a macro package both install. `profiles.yml` and `.env` sit in `dbt/`, shared by both projects.

Before running a dbt command, from `dbt/`:
```sh
source ../.venv/bin/activate
set -a && source .env && set +a
export DBT_PROFILES_DIR="$PWD"
cd dashboard   # or cdp
dbt deps       # first run, and after a packages.yml change (here or in ../shared)
```

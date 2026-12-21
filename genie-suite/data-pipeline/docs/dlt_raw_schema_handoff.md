# dlt raw schema handoff (for deferred dbt update)

This file is generated automatically when a tenant EIOS load runs successfully
(`tenant_pipeline.py --tenant <slug> --source eios`).

## MSSQL credentials (multi-database)

Each MSSQL database has its own secrets section named after the database:

```toml
# config.toml — logical key -> MSSQL database name
[sources.eios.databases]
boh_menu = "EIOS_BOH_MENU_MK"
boh = "EIOS_BOH_MK"
orders = "MK"

# secrets.toml — orders DB uses default section; others are named
[sources.eios.credentials]
database = "MK"
...

[sources.eios.boh.credentials]
database = "EIOS_BOH_MK"
...

[sources.eios.boh_menu.credentials]
database = "EIOS_BOH_MENU_MK"
...
```

Tables route by logical key in `eios/source.py`: `boh` → MasterStore; `boh_menu` → ORT_PRODUCT; `orders` → ort_odr_order, ort_odt_orderdtl.

Run:

```bash
cd data-pipeline
uv run python tenant_pipeline.py --tenant mk --source eios
```

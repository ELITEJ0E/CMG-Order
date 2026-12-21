# HH EIOS local stand-in

A local SQL Server that stands in for Hungry House's EIOS POS (`eios_menu`, `eios_transaction`). It lets you write demo orders and watch Sync bring them through dlt and dbt to the Dashboard, without writing to the shared POS.

- Container: the `hh-eios` service in `infra/docker/docker-compose.dev.yml`. It is opt-in (compose profile `hh-eios`) and `bin/dev` does not start it.
- Script: `scripts/hh_eios_standin.py` (`seed`, `orders`, `purge`). Pure logic lives in `eios_hh/standin.py` and `eios_hh/live_orders.py`.
- Safety: every command reads the same `tenants.hh.sources.eios_hh.*` credentials as Sync. It refuses to run unless the host is `localhost`, `127.0.0.1` or `::1`, or `hh-eios` (the container's name on the dev stack's Docker network).
- Dev only: staging has no stand-in and does not load Hungry House (Tenant 3).

## One-time setup

1. SQL Server ships amd64 only. On Apple Silicon, start Colima with Rosetta: `colima start --vz-rosetta`. Without Rosetta, the container crashes with "Invalid mapping of address".
2. Start the container:

   ```bash
   docker compose -f infra/docker/docker-compose.dev.yml --profile hh-eios up -d hh-eios
   ```

3. Point HH's credentials in `.dlt/secrets.toml` at it. Comment out the shared POS blocks and keep them for later:

   ```toml
   [tenants.hh.sources.eios_hh.eios_menu.credentials]
   drivername = "mssql+pyodbc"
   host = "127.0.0.1"
   port = 14330
   database = "eios_menu"
   username = "sa"
   password = "Genie_dev_2026"
   query = { driver = "ODBC Driver 18 for SQL Server", TrustServerCertificate = "yes" }

   [tenants.hh.sources.eios_hh.eios_transaction.credentials]
   # same as above, with database = "eios_transaction"
   ```

4. Seed the stand-in from the warehouse:

   ```bash
   uv run python scripts/hh_eios_standin.py seed
   ```

   `seed` drops and recreates both databases, then copies all 33 HH tables from `raw_hh_eios` (about 15 seconds). The warehouse therefore needs at least one earlier ingest from the shared POS. Because the stand-in matches what was already ingested, the first Sync against it changes nothing.

## Demo orders

```bash
# Today so far: orders at the POS's usual times of day, up to now
uv run python scripts/hh_eios_standin.py orders --count 40

# Orders created in the last 15 minutes, so the current hour moves
uv run python scripts/hh_eios_standin.py orders --count 10 --minutes 15

# A whole past day, such as last week's same weekday for the live band's comparison
uv run python scripts/hh_eios_standin.py orders --count 300 --date 2026-10-15
```

Each demo order copies a POS order from the last 28 days (COMPLETED and PAID): its basket, prices, tax, channel, Member and payment lines. Every clock moves by the same offset. As a result, totals stay consistent and every item code is one the POS already sells, so the unit-cost and order-clock dbt tests keep passing.

Demo rows take ids from 900,000,000 up in `txn_order`, `txn_order_item`, `txn_payment` and `txn_payment_line`. Order numbers start with `DEMO-`. `--seed N` makes a run repeatable.

Clocks are naive Malaysian time (Asia/Kuala_Lumpur), like the POS. With `--minutes`, the newest orders can finish a few minutes after now, as orders still in the kitchen would.

## Demo flow

1. Before the demo: `orders --count 40`, then Sync, so today has trading.
2. During the demo: `orders --count 10 --minutes 15`, then press Sync on the Dashboard. Sync only ingests and refreshes the speed layer (`dbt run -s tag:speed`), so it takes about 12 seconds. The new orders show as soon as it finishes.

The Live Trading band shows the latest `business_date` and compares it with the same weekday a week earlier. Fill that day with `--date` if the comparison should show figures.

### Which days show after Sync

The speed layer covers every day after HH's batch watermark (`core.batch_watermark.closed_through_date`), not only today. Demo orders on those days show right after Sync, including past days written with `--date`. HH's watermark sits at the last day of the shared data (2026-08-15) until a batch build closes later days.

Demo orders on or before the watermark only show after a batch build: `uv run python -m runner request dashboard batch_build --wait` (about 2 minutes, with the runner up) or the nightly run. The batch build also closes every day before its run date (Asia/Kuala_Lumpur) and moves the watermark up to the day before. After that, the speed layer covers only today.

## Purge

```bash
uv run python scripts/hh_eios_standin.py purge
```

`purge` deletes demo rows from the stand-in and from `raw_hh_eios`. It then runs `dbt build --full-refresh --select source:eios_hh_source+`, because the incremental models never delete rows. That selection includes `batch_watermark` and the speed layer, so the watermark moves back to the last closed day that remains. This takes a few minutes. Do not run it while a Sync or batch build is running.

## Back to the shared POS

1. Run `purge`. dlt merges and never deletes, so any demo rows left in `raw_hh_eios` would stay in the warehouse after the switch.
2. In `.dlt/secrets.toml`, comment out the stand-in blocks and restore the shared POS ones.
3. Optional: `docker compose -f infra/docker/docker-compose.dev.yml --profile hh-eios stop hh-eios`.

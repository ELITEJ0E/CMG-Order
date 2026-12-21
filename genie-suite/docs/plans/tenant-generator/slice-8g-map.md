# Slice 8g map: `hh-eios` out of staging

Plan: [plan.md](plan.md), "Hungry House Demo (slices 8a–8g)", row 8g. Branch `feature/hungry-house-demo`, main checkout.
Notes go in `notes-slice-8g.md` beside this file.

## Goal

Staging stops running SQL Server. `hh-eios` is the stand-in for Hungry House's EIOS POS and feeds only Tenant 3's Sync.
The Hungry House Demo (Tenant 9003, the `genie` source) replaces it for demos. Tenant 3 keeps its data, login and
charts on staging; it gets no new orders and is no longer synced.

## Requirements

1. `infra/docker/docker-compose.yml` has no `hh-eios` service (lines 387–413), no `hh_eios_data` volume (655–656) and no
   `HH_EIOS_SA_PASSWORD`. Comments that name it (Adminer's, line 416; the runner's) say what is true afterwards.
   `docker compose config --quiet` passes with a throwaway env file that lacks `HH_EIOS_SA_PASSWORD`.
2. `infra/docker/.env.example` (45–47) drops the key. `PIPELINE_TENANTS`'s comment says staging lists its Tenants and
   leaves 3 out, and why.
3. Dev is unchanged: `docker-compose.dev.yml` keeps its service under profile `hh-eios`. The `eios_hh` source,
   `tenants/hh.toml`, `scripts/hh_eios_standin.py` and the dbt models are unchanged, but for text that says staging runs
   the stand-in (`data-pipeline/docs/HH_EIOS_STANDIN.md` lines 7–8, and any other found by `grep -rn "hh-eios"`).
4. `infra/staging/README.md`: the stand-in's setup section (910 on) becomes a short "Once: `hh-eios` removed" procedure,
   and lines 14 and 1103 and any other present-tense mention go. Past incidents (line 862) stay as history. The
   procedure, for an operator pasting from the RAW file (one-line commands, no heredocs), in order:
   - prerequisite: the Hungry House Demo runs on staging and its check passes;
   - no run is in progress (`docker compose exec runner python -m runner status`), and not around 02:30 to the nightly's end;
   - `PIPELINE_TENANTS` in `infra/docker/.env` lists every Tenant staging loads except 3. Work out the right list from
     `data-pipeline/tenants/*.toml`, the Demo's 9003 included, and say how to read the current value first (it was
     empty, meaning every Tenant, on 2026-12-15);
   - recreate the runner; remove the container; `HH_EIOS_SA_PASSWORD` out of `.env` and the stand-in's credentials out of
     `data-pipeline/.dlt/secrets.staging.toml`;
   - the volume last, as its own step, saying exactly what is lost (a copy of `raw_hh_eios`, which stays in the
     warehouse) and how to check `raw_hh_eios` is there first;
   - how to confirm: the container is gone, `free -m`, and a Sync of Tenant 3 is refused with "not installed here".
   Say what happens to a running `hh-eios` when a deploy brings a Compose file without it (an orphan: `up -d` leaves it
   running), so the order of merge and host steps is safe either way.

## To find out and report (read the code; change it only if a requirement fails without it)

- With Tenant 3 out of `PIPELINE_TENANTS`, does anything in the nightly or a deploy fail because its data goes stale:
  source freshness, a dbt test, the watermark, `demo data`, the Dashboard's "last synced" state? Start at
  `data-pipeline/runner/{nightly,service,settings,work}.py`, `data-pipeline/README.md:112`, and dbt `freshness:` in
  `data-pipeline/dbt/dashboard`.
- What Tenant 3's user sees on the Dashboard's Sync button (`runner/service.py:161` refuses the run).

## Tests

No app code changes. Run `docker compose config --quiet` as above, and the pipeline tests that read either file (grep
first; `uv run pytest -q <files>` from `data-pipeline`). Put every `sh` block added to the README through `bash -n` with
its raw indentation kept. Save output to `notes-slice-8g-output.txt`.

## Limits

Touch nothing else. Don't start or stop containers, don't reach staging, don't commit. Other workers are writing
`slice-8b-map.md` and `slice-8cd-map.md` in this folder: leave them alone.

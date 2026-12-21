# Slice 8e-2: the Hungry House Demo on dev

Map: [slice-8ef-map.md](slice-8ef-map.md), "8e-2: the Demo". In two parts: its files, then the load with its
measurements. Tenant 9002 (Thong Kee Kopitiam, not a Demo) stays, so the load is measured beside it.

## Files

- `demo-tenants.yaml`: `hungry-house`, Tenant 9003, seed 42, anchor `today`, 90 days to start.
- `data-pipeline/tenants/hungry_house.toml`; the user `demo-hungry-house@genie.test` and the Organization `tenant-9003`
  in both realm files, copied from Kopi Lane's.
- `test_tenant_config.py` now holds both directions: each genie Tenant file is a Registry entry, and each entry has its
  file. The map missed `test_runner.py`, which lists the installed Tenants in two tests.
- Comments and READMEs that named Kopi Lane as the only Demo.

Checked: the generator's CLI suite 50 passed; the pipeline's 500 passed and 7 failed, the 7 known on main. `login
hungry-house --dry-run` finds all five parts missing; `up hungry-house --dry-run` plans a first load.

## The load on dev, 2026-12-16

One run each, on dev's Docker (4 CPUs, 7.7 GB), by this checkout's runner. "Before": `up kopitiam`, which brought 9001
from 10 to 16 December, with 9001 and 9002 loaded. "After": `up hungry-house`, a first load, with 9003 as well.

| | Before | After |
|---|---|---|
| Orders in pool_1 (`core.fct_orders`) | about 3.24 million | 4.13 million |
| pool_1's batch build (limit 30 min) | 7 min 37 s | 10 min 15 s |
| The CDP's build | 1 min 11 s | 4 min 15 s (its first load of 9003) |
| The Demo's Sync | 17 s | 2 min 11 s |
| The whole `up` | 9 min 28 s | 25 min 10 s |
| Postgres's peak memory | 1,906 MiB | 1,931 MiB |
| The runner's peak memory, dbt included | 523 MB | 617 MB |
| Databases: analytics / CDP / CDP warehouse | 17.6 / 2.3 / 1.7 GB | 21.6 / 3.1 / 3.8 GB |
| Docker's free disk, lowest | 38.5 GB | 31.5 GB |

9003's files take 698 MB. Both apps' checks pass with 0 mismatches: the Dashboard's 893,935 orders up to 17:22, the
CDP's 898,288, today in full. In the warehouse: 78 stores in five regions (Central 45, South 12, East Malaysia 10, North
8, East Coast 3), none without one; seven channels, none unknown; 9,997 completed orders a day, average RM 82.14; order
types 53 / 13 / 34% (Tenant 3's: 54 / 14 / 32%); every delivery paid by e-wallet.

Each build's `demo data` step fails for 9002 alone, whose orders end 2026-12-07.

**Kept at 90 days.** 182 would fit dev, but staging has half the CPUs and has not been measured. A nightly figure (a day
added, not a first load) is still to be taken.

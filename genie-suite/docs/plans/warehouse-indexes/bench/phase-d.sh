#!/usr/bin/env bash
# Phase D, the per-Tenant matrix: one Tenant alone in its own fresh scratch warehouse (BENCH_DB).
#   BENCH_DB=genie_bench_indexes phase-d.sh kopitiam_100 9100 kopitiam-100 d       (~101 orders a day)
#   BENCH_DB=genie_bench_10k     phase-d.sh kopitiam_10k 9200 bench-kopitiam-10k e (~10,000 orders a day)
# The 10k files: kopitiam-10k's profile is now the bundled Archetype kopitiam-chain (brand Thong Kee Kopitiam, so its outlet
# names differ from the run's Kopi Lane 10k), generated out of the Demo Tenant's .demo-tenants/kopitiam-chain:
#   php tools/tenant-generator/tenant-generator generate --archetype=kopitiam-chain --seed=42 --anchor=2026-11-29 --days=90 --out=.demo-tenants/bench-kopitiam-10k
#   php tools/tenant-generator/tenant-generator generate --archetype=kopitiam-chain --seed=42 --anchor=2026-11-30 --days=1 --out=.demo-tenants/bench-kopitiam-10k-day
# The Demo files are ../.demo-tenants/<name> (90 days) and ../.demo-tenants/<name>-day (the night).
# Parameters: index state (off = main's models, the state before this change; on = indexes.patch) x dbt threads
# (1, 4). Each run: a full refresh (so the tables carry exactly the state's indexes), then one night (load the
# 1-day Demo, incremental build). Two repetitions, the second in reverse order, against machine-load drift.
# A statement running past 120 s counts as stuck: recorded with why, and cancelled (bench.py build --stuck-after).
# Run from data-pipeline/ with the patch applied; leaves it applied.
set -uo pipefail
B=../docs/plans/warehouse-indexes/bench
PY=.venv/bin/python
SLUG=$1; TENANT=$2; NAME=$3; P=$4
: "${BENCH_DB:?set BENCH_DB}"
git diff --quiet -- dbt/dashboard/models && { echo "expected the patch applied"; exit 1; }
patched=1
index_state() { # on | off
  if [ "$1" = on ] && [ $patched = 0 ]; then git apply $B/indexes.patch; patched=1; fi
  if [ "$1" = off ] && [ $patched = 1 ]; then git apply -R $B/indexes.patch; patched=0; fi
}
run() { # $1 index state, $2 threads, $3 repetition
  local label=$P-$1-t$2-r$3
  index_state $1
  uptime | sed 's/.*load/load/'
  $PY $B/bench.py build --full-refresh --threads $2 --label $label-full
  $PY $B/bench.py load $SLUG $TENANT ../.demo-tenants/$NAME-day --label $label-night
  $PY $B/bench.py build --threads $2 --label $label-night
}
$PY $B/bench.py create-db || exit 1
$PY $B/bench.py load $SLUG $TENANT ../.demo-tenants/$NAME --label $P-load-90d || exit 1
# A fresh warehouse: the speed models need core.batch_watermark, built after the batch build (Sync's order).
$PY $B/bench.py build --threads 4 --label $P-first
$PY $B/bench.py dbt run --select batch_watermark tag:speed
run off 1 1; run on 1 1; run off 4 1; run on 4 1
run on 4 2; run off 4 2; run on 1 2; run off 1 2
index_state on
$PY $B/bench.py size --label $P-final
echo done

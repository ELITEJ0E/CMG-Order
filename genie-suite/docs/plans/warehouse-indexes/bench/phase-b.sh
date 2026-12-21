#!/usr/bin/env bash
# Phase B, the shared pool: after copy_pool.py put the other Tenants' rows beside 9001 and 9002. Replays of Tenant 3
# (shared-DB capture), 9002 and 9001, then nightly builds, each with the indexes off/on/off/on. indexes-on times the
# rollout (create_missing_indexes) at pool size. Never --full-refresh here: it would wipe the copied rows.
# Run from data-pipeline/.
set -euo pipefail
B=../docs/plans/warehouse-indexes/bench
PY=.venv/bin/python
replay() { # $1 label
  for t in 3 9002 9001; do
    uptime | sed 's/.*load/load/'
    capture=$B/dashboard-sql-bench-$t.jsonl; [ "$t" = 3 ] && capture=$B/dashboard-sql-3.jsonl
    $PY $B/replay.py run $capture --database genie_bench_indexes --runs 5 --mode explain \
      --out $B/replays/b-$1-$t.json > $B/replays/b-$1-$t.txt
  done
}
night() { # $1 label
  uptime | sed 's/.*load/load/'
  $PY $B/bench.py load kopitiam_chain 9002 ../.demo-tenants/kopitiam-chain-day --label $1
  $PY $B/bench.py load kopitiam 9001 ../.demo-tenants/kopitiam-day --label $1
  $PY $B/bench.py build --label $1
}
$PY $B/bench.py size --label b-pool-off
$PY $B/bench.py indexes-off; replay off1
$PY $B/bench.py indexes-on --label b-on1; $PY $B/bench.py size --label b-pool-on; replay on1
$PY $B/bench.py indexes-off; replay off2
$PY $B/bench.py indexes-on --label b-on2; replay on2
$PY $B/bench.py indexes-off; night b-night-off1
$PY $B/bench.py indexes-on --label b-on3; night b-night-on1
$PY $B/bench.py indexes-off; night b-night-off2
$PY $B/bench.py indexes-on --label b-on4; night b-night-on2
echo done

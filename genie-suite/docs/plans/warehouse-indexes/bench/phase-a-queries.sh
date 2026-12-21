#!/usr/bin/env bash
# Phase A, Dashboard queries: the tenant-alone scratch warehouse, indexes off/on/off/on, both tenants' captured SQL.
# Run from data-pipeline/.
set -euo pipefail
B=../docs/plans/warehouse-indexes/bench
PY=.venv/bin/python
replay() { # $1 label
  for t in 9002 9001; do
    uptime | sed 's/.*load/load/'
    $PY $B/replay.py run $B/dashboard-sql-bench-$t.jsonl --database genie_bench_indexes --runs 5 --mode explain \
      --out $B/replays/a-$1-$t.json > $B/replays/a-$1-$t.txt
  done
}
$PY $B/bench.py indexes-off
replay off1
$PY $B/bench.py indexes-on --label a-on1
replay on1
$PY $B/bench.py indexes-off
replay off2
$PY $B/bench.py indexes-on --label a-on2
replay on2
echo done

#!/usr/bin/env bash
# Phase A, nightly builds: re-load the 1-day Demos and run the batch build, indexes off/on/off/on. Run from data-pipeline/.
set -euo pipefail
B=../docs/plans/warehouse-indexes/bench
PY=.venv/bin/python
night() { # $1 label
  uptime | sed 's/.*load/load/'
  $PY $B/bench.py load kopitiam_chain 9002 ../.demo-tenants/kopitiam-chain-day --label $1
  $PY $B/bench.py load kopitiam 9001 ../.demo-tenants/kopitiam-day --label $1
  $PY $B/bench.py build --label $1
}
$PY $B/bench.py indexes-off; night a-night-off1
$PY $B/bench.py indexes-on --label a-on3; night a-night-on1
$PY $B/bench.py indexes-off; night a-night-off2
$PY $B/bench.py indexes-on --label a-on4; night a-night-on2
echo done

#!/usr/bin/env bash
# Phase B, nightly builds on the shared pool, with int_member_identity_links a table (the fix for the plan that the
# fct_orders index turned into an 11-minute merge join). Indexes off/on/off/on. Run from data-pipeline/.
set -euo pipefail
B=../docs/plans/warehouse-indexes/bench
PY=.venv/bin/python
night() { # $1 label
  uptime | sed 's/.*load/load/'
  $PY $B/bench.py load kopitiam_chain 9002 ../.demo-tenants/kopitiam-chain-day --label $1
  $PY $B/bench.py load kopitiam 9001 ../.demo-tenants/kopitiam-day --label $1
  $PY $B/bench.py build --label $1
}
$PY $B/bench.py indexes-off; night b2-night-off0   # warm-up: finishes the cancelled night's periods
$PY $B/bench.py indexes-off; night b2-night-off1
$PY $B/bench.py indexes-on --label b2-on1; night b2-night-on1
$PY $B/bench.py indexes-off; night b2-night-off2
$PY $B/bench.py indexes-on --label b2-on2; night b2-night-on2
echo done

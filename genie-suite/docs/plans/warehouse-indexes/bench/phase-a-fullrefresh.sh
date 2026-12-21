#!/usr/bin/env bash
# Phase A, full rebuild: dbt build --full-refresh with main's index config (before) and the patch's (after),
# interleaved, ending on before so the tables carry no new index. Leaves the patch applied. Run from data-pipeline/.
set -euo pipefail
B=../docs/plans/warehouse-indexes/bench
PY=.venv/bin/python
patch_on()  { git apply $B/indexes.patch; }
patch_off() { git apply -R $B/indexes.patch; }
fr() { uptime | sed 's/.*load/load/'; $PY $B/bench.py build --full-refresh --label $1; }
git diff --quiet -- dbt/dashboard/models && { echo "expected the patch applied"; exit 1; }
fr a-full-on1
patch_off; fr a-full-off1
patch_on;  fr a-full-on2
patch_off; fr a-full-off2
patch_on
rm -f $B/new-indexes.txt
echo done

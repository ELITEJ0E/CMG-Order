#!/bin/bash
# run.sh name
cd /Users/bx.chiew/dev/work/genie-suite-pos/apps/pos-terminal
rm -rf /tmp/p2/$1; mkdir -p /tmp/p2/$1
GOLDEN_OUT=/tmp/p2/$1 ../../docs/plans/pos/tools/slot test -- fvm flutter test --tags golden test/goldens 2>&1 | tail -n 1
cd ../..
python3 docs/plans/pos/tools/pixeldiff.py --all --dir /tmp/p2/$1 --out /tmp/p2/$1.tsv | tail -n 1
python3 /tmp/p2/cmp.py /tmp/p2/before.tsv /tmp/p2/$1.tsv | grep WORSE

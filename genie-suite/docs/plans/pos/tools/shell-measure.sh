#!/bin/bash
# The shell's goldens against their references, region by region (P1). Prints the summary line of each.
set -u
cd "$(dirname "$0")/../../../.."
P=docs/plans/pos
G=apps/pos-terminal/test/goldens
R=$P/reference/screens
run() {
  echo "== $1"
  python3 $P/tools/pixeldiff.py "$G/$2.png" "$R/$3.png" "${@:4}" --max 0 | head -n 1
}
run "top bar vs b01 (bar, y 0-100)" shell_top_bar b01-tables-floor-plan --region 0,0,1280,100
run "side rail vs j01 (rail, x 0-116; the active tile is Tables here, Takeaway in j01)" shell_side_rail j01-layout-side-rail-order --region 0,0,116,800
run "side rail with banner vs j01 (rail)" shell_side_rail_offline j01-layout-side-rail-order --region 0,0,116,800
run "offline banner vs a06 (banner strip)" banner_offline a06-lock-offline --region 0,62,1280,50 --ref-region 0,0,1280,50
run "training banner vs h01 (y 56-116)" banner_training h01-training-on --region 0,56,1280,60
run "training and offline banner vs h02 (y 56-116)" banner_training_offline h02-offline --region 0,56,1280,60

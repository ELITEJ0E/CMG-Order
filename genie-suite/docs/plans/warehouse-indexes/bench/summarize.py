"""Summarize replay results: per tenant, page-load time with the indexes off vs on, over interleaved runs.

    python3 summarize.py a 9002 9001        # replays/a-off*-<t>.json against replays/a-on*-<t>.json

A page's time is the sum of its statements' medians (server execution time). 'Pages' are the Dashboard's screens;
'AI cards' the /api/ai/v1 endpoints. Each of off and on is the mean over its runs (off1, off2 / on1, on2), so a drift in
the machine's load between runs shows as the spread printed beside it.
"""

from __future__ import annotations

import glob
import json
import statistics
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent / "replays"


def load(phase: str, state: str, tenant: str) -> list[dict]:
    return [json.load(open(f)) for f in sorted(glob.glob(str(HERE / f"{phase}-{state}[0-9]-{tenant}.json")))]


def totals(run: dict) -> dict[str, float]:
    out: dict[str, float] = {}
    for key, page in run["pages"].items():
        variant, name = key.split(None, 1)
        group = "ai" if name.startswith("ai/") else "pages"
        out[f"{variant} {group}"] = out.get(f"{variant} {group}", 0) + page["median_ms"]
        out[f"{variant} cold {group}"] = out.get(f"{variant} cold {group}", 0) + page["cold_ms"]
    return out


def slowest(runs: list[dict], n: int = 8) -> dict[str, float]:
    by_page: dict[str, list[float]] = {}
    for run in runs:
        for key, page in run["pages"].items():
            if not key.split(None, 1)[1].startswith("ai/"):
                by_page.setdefault(key, []).append(page["median_ms"])
    means = {key: statistics.mean(values) for key, values in by_page.items()}
    return dict(sorted(means.items(), key=lambda item: -item[1])[:n])


def seq_scanned(run: dict) -> dict[str, int]:
    counts: dict[str, int] = {}
    for statement in run["statements"].values():
        for table in statement.get("seq_scans") or []:
            counts[table] = counts.get(table, 0) + 1
    return dict(sorted(counts.items(), key=lambda item: -item[1])[:10])


def main() -> None:
    phase, tenants = sys.argv[1], sys.argv[2:]
    for tenant in tenants:
        off, on = load(phase, "off", tenant), load(phase, "on", tenant)
        print(f"\n== tenant {tenant}: {len(off)} off runs, {len(on)} on runs (ms, sum of statement medians)")
        keys = sorted(totals(off[0]))
        for key in keys:
            a = [totals(r)[key] for r in off]
            b = [totals(r)[key] for r in on]
            ma, mb = statistics.mean(a), statistics.mean(b)
            print(f"  {key:22} off {ma:9.0f} ({min(a):.0f}-{max(a):.0f})  on {mb:9.0f} ({min(b):.0f}-{max(b):.0f})"
                  f"  saved {ma - mb:8.0f}  x{ma / mb if mb else 0:.2f}")
        so, sn = slowest(off), slowest(on)
        print("  slowest pages, off -> on:")
        for key, value in so.items():
            print(f"    {key:55} {value:8.1f} -> {sn.get(key, statistics.mean([r['pages'][key]['median_ms'] for r in on])):8.1f}")
        print("  seq-scanned tables (statements), off:", seq_scanned(off[0]))
        print("  seq-scanned tables (statements), on: ", seq_scanned(on[0]))


if __name__ == "__main__":
    main()

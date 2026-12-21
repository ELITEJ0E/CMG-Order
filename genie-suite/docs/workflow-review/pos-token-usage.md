# POS: token usage, estimate and baseline

Written 2026-12-17, to compare the next build (on `~/.claude-personal`) with these figures. All estimates are rough
guesses scaled from past use, not measurements.

## Estimate to finish

| Work | Estimate (all tokens) |
|---|---|
| Toast fix check and tax invoice emulator check | 30–60M |
| 2 px pass over every screen | 100–250M |
| Staging, D1 and D2 (D2 needs the hostname) | 60–120M |
| Version check and compatibility test, D5 and D6 | 60–100M |
| **Ready to build** | **250–530M** |
| Online orders, B12b and T15c | 150–250M |
| Real MyInvois, B14b | 80–150M |
| Printing, T12 | 80–200M |
| Customer screen, T13 | 100–200M |
| Card terminal and QR, T14 | 80–200M |
| **Waiting on a decision, contract or hardware** | **490M–1.0B** |
| **Everything in the plan** | **0.75–1.5B** |

Not in it: redeeming points at the till (perhaps 100–200M more), back office screens, a production setup.

Past average: about 2.5B for 10–17 December, roughly 45M a slice including coordination.

## `/usage` on `.claude-personal`, before building (2026-12-17, about 5:20 pm)

- Current session: 31% used, resets 5:50 pm
- Current week: 5% used, resets 22 Dec 6 am
- Usage credits: off at that reading

My guess from that: a full week is about 300M, so the ready-to-build work takes 1–2 weeks and everything 3–5. It could
be off by a factor of two or more. It assumes the 15M cache reads logged on this account since Monday, across all
projects, is what used the 5%; the table below counts POS only.

## Logged tokens in this project at the baseline

Since 10 December:

```
since 2026-12-10T00:00:00+08:00
.claude            <synthetic>          in=0.00M out=0.00M cache_read=0.0M cache_write=0.0M
.claude            claude-fable-5-2     in=0.00M out=0.04M cache_read=4.4M cache_write=0.2M
.claude            claude-haiku-5-5     in=0.00M out=0.01M cache_read=0.9M cache_write=0.2M
.claude            claude-opus-5-5      in=0.03M out=13.31M cache_read=2191.5M cache_write=47.0M
.claude            claude-sonnet-5-5    in=0.00M out=1.27M cache_read=246.6M cache_write=5.3M
.claude-personal   claude-sonnet-5-5    in=0.00M out=0.04M cache_read=5.8M cache_write=0.3M
```

This week, since 15 December 6 am:

```
since 2026-12-15T06:00:00+08:00
.claude            claude-fable-5-2     in=0.00M out=0.04M cache_read=4.4M cache_write=0.2M
.claude            claude-haiku-5-5     in=0.00M out=0.01M cache_read=0.9M cache_write=0.2M
.claude            claude-opus-5-5      in=0.02M out=6.47M cache_read=1106.4M cache_write=23.2M
.claude            claude-sonnet-5-5    in=0.00M out=0.89M cache_read=190.4M cache_write=3.4M
.claude-personal   claude-sonnet-5-5    in=0.00M out=0.04M cache_read=5.8M cache_write=0.3M
```

## Measuring the next build

1. Before a slice, note both `/usage` percentages and the time.
2. Build the slice. Pause other sessions on this account, or their use counts too.
3. After its commit, note both percentages again and run, with the start time:
   `python3 -I docs/workflow-review/pos-token-usage.py 2026-12-18T09:00+08:00`
4. Add a row below. Compare like with like: a slice with screens and emulator checks costs more than a backend one.

The script reads this machine's logs for `genie-suite-pos` checkouts only, so claude.ai and other projects show in
`/usage` but not in it.

| Date | Slice | Coordinator / workers | Cache read | Cache write | Output | Session % before → after | Week % before → after |
|---|---|---|---|---|---|---|---|
|  |  |  |  |  |  |  |  |

# Where the POS build's time and tokens went, 2026-12-15

Measured from the transcripts of three sessions, cut at 17:30 Malaysian time: today's coordinator `841cd418` (10:12 onward) and its 32 workers; the morning's first coordinator `6ad956d8` (09:22–09:39) and its 2 workers, stopped by the user and its work reverted; and `15fb545a`, which rebased and landed D3 and D4 (Android install and deploy) into `feature/pos-plan`. Out of scope: the usage reviews and the page about yesterday's report (`2bb02beb`, `35b69b94`), the questions and debugging about the tablet's empty menu (`b9602db6`, `cf730eec`), a clean-up in the genie-suite repo (`3d5288f0`) and `b950d50a`. Work after 17:30 is not counted. The figures come from the usage block of each model call and from each tool call's result.

## The day in numbers

| | 2 coordinators | Landing session | 34 workers | Total |
|---|---|---|---|---|
| Elapsed time | 7 h 17 min (`841cd418`) and 17 min (`6ad956d8`) | 6 h 46 min open, 32 min active | 9 h 57 min of worker time, mostly in parallel | |
| Model calls ("turns") | 319 | 100 | 4,310 | 4,729 |
| Output tokens (written by the model) | 0.21 M | 0.09 M | 2.74 M | 3.05 M |
| Cache writes (new context) | 0.55 M | 0.37 M | 7.85 M | 8.77 M |
| Cache reads (context re-read each turn) | 47.1 M | 13.8 M | 570.2 M | **631.1 M** |
| Fresh input tokens | 708 | 206 | 8,664 | ~10 K |

**Re-reading context is still almost all of it:** 98% of the 643 M tokens processed were cache reads. What counts towards the limit is roughly **how full the context is × how many turns are taken**.

- **Fewer workers ran up to the compaction point.** 13 of the 34 peaked at 260–267 K tokens, against 32 of 39 yesterday.
- **No worker ran long.** The largest took 269 turns and 41.9 M cache reads; yesterday's took 629 turns and 102.6 M.
- **The coordinator did fill up.** `841cd418` peaked at 267 K and re-read 156 K a turn on average, the same as yesterday's.

### What came out of it

**Committed** (52 commits on the branch by 17:30, 22 of them code):
- **Backend:** B14c, the consolidated monthly e-invoice (resumed, with "no test reaches the network"), and B16, every stored time as the instant to the millisecond.
- **Android app:**
  - T7, cash and the business day, split mid-build into T7a–T7e (sync layer and domain; the hub and drawer screens; the keypad dialogs; End of day; Devices, clock and lock). Then T7's verifier (14 of 21 references within 2 px, no blocking miss) and a fixer, a fix for T7d's failing screen tests, T7's emulator check and its three bugs fixed.
  - The Dart catch-up to B4b and B14c.
  - T8, order history and refunds, in two parts (T8a `pos_rules` and domain, T8b the screens). Then T8's verifier (all five screens within 1 px) and its test gaps, T8p (item photos on the menu), T8's emulator check and its fix.
  - T9a, tables, rounds and merges in `pos_rules`.
- **Deployment:** D3 and D4 (release signing, `tool/install` over Wi-Fi), landed from `feature/pos-local-install` and then parked until there is Android hardware.
- **10 slice maps:** B16, T8, T8p, T9, and T9's parts c to h.
- **Also landed, cost not counted:** the item-photo backend 5e5ebc41, logged in the plan as B5p, built by `cf730eec`, a session out of scope.

**Still building at 17:30:** T9b, the tables domain (24 minutes, 195 turns and 29.0 M cache reads by then, already at 265 K). It was committed at 17:31 (e8908555), after the cut.

**Thrown away:** the morning's first coordinator and its two workers (a first B14c run and a first T7 run): 17 minutes and 14.6 M cache reads, reverted by the user.

## The most expensive workers

| Worker | Time | Turns | Cache read | Output |
|---|---|---|---|---|
| Build T8b, the order history screens | 32 min | 269 | 41.9 M | 0.18 M |
| Build T8a, `pos_rules` and domain | 25 min | 242 | 36.6 M | 0.15 M |
| Dart catch-up to B4b and B14c | 29 min | 236 | 34.0 M | 0.11 M |
| Build T7e, devices, clock and lock | 27 min | 200 | 29.9 M | 0.12 M |
| Build T8p, item photos | 32 min | 189 | 29.9 M | 0.13 M |
| Build T9b, the tables domain (unfinished) | 24 min | 195 | 29.0 M | 0.14 M |
| Build T7d, End of day | 36 min | 200 | 28.2 M | 0.13 M |
| Resume B14c | 34 min | 186 | 27.7 M | 0.17 M |
| Build T7b, the hub and drawer | 22 min | 140 | 23.2 M | 0.11 M |
| Map T9, tables and split | 27 min | 164 | 22.7 M | 0.11 M |
| Verify T7 against the prototype | 13 min | 139 | 22.3 M | 0.08 M |

**No single worker dominates now; the cost sits in the slices.** Counting every worker a slice used (maps, builds, verifier, fixers, emulator check):

| Slice | Workers | Worker time | Turns | Cache read |
|---|---|---|---|---|
| T7, cash and the business day | 10 | 3 h 35 min | 1,360 | 183.9 M |
| T8, order history, refunds and photos | 9 | 2 h 31 min | 1,171 | 153.5 M |
| T9 to 17:30: eight maps' worth, T9a, part of T9b | 9 | 2 h 11 min | 1,115 | 146.7 M |
| Backend: B14c, B16's map and build | 3 | 55 min | 322 | 40.5 M |
| Dart catch-up | 1 | 29 min | 236 | 34.0 M |
| The morning's reverted run | 2 | 16 min | 106 | 11.4 M |

**Slice maps were the day's second-largest kind of work.** 10 maps took 2 h 10 min and 135.9 M cache reads, 22% of the day: 4.2 to 22.7 M and 51 to 164 turns each. T9's seven map writers alone took 109.7 M, more than T9a and T9b together.

## Time-consuming tasks that repeat

1. **Mapping screen slices from the prototype.**
   - T9's maps covered 38 references (b01–b37 and e21) in eight parts; six map writers ran at once from 16:40.
   - Map writers read the prototype's HTML 169 times in `sed -n` excerpts and opened 65 images, almost half of the day's 141.
   - Each map still re-read the plan, `code-index.md` and the pixel rules: 51 to 164 turns, more than yesterday's 34 to 127.
2. **Matching screens to the prototype.**
   - Workers ran 731 Python commands, mostly measurement scripts on goldens and references (549 yesterday).
   - Builders opened only 47 images; verifiers 20.
   - Each screen slice needed one verifier round and one fresh fixer: T7 21 minutes, T8 17 minutes.
3. **Emulator checks against the real backend.**
   - Two checks and their two fixers took 46 minutes and 30.7 M. They found four bugs, all fixed.
   - Checkers drove the emulator through their own scripts (`tap.sh`, `shot.sh`, `e.sh`, `q.sh`, `ui.sh`: 123 calls).
4. **Running tests.**
   - Workers ran `fvm` (Flutter and Dart tests, code generation, analysis) 127 times, `pest` 5 times, `composer test` once and pint 4 times.
   - The coordinator re-ran each slice's checks: `fvm` about 10 times and `composer test` 3 times.
5. **Finding places by searching.** `grep` 990 times and `sed -n` 991 times in workers; 33 and 21 in the coordinator.
6. **Resuming yesterday's stopped work.** B14c and T7a, both stopped at yesterday's limit, took 48.5 M to resume and finish; the morning's reverted first attempt at both added 14.6 M.
7. **Cleaning up after workers.** The coordinator ran `ps` 8 times and `kill` 4 times, for `flutter_tester` processes left running by workers.

## What fills the context

Characters of tool results that came back into a context, which stay there until compaction:

| Source | Workers | Coordinator (`841cd418`) |
|---|---|---|
| PNG images read (141 reads; 65 by map writers) | 11.1 M | 37 K (1 read) |
| `sed -n` file excerpts | 2.3 M | 64 K |
| Plan docs read (plan, maps, notes, index) | 1.3 M | small |
| `grep` output | 1.2 M | 27 K |
| Code files read (`.dart`, `.php`) | 0.8 M | 0 |
| `cat` output | 0.5 M | 7 K |
| Inline Python (measurements) | 0.5 M | 5 K |
| The prototype's HTML, read by map writers | 0.4 M | 0 |
| `fvm` output (tests, generation) | 0.14 M | small |
| `git diff` / `git show` | 0.11 M | 21 K |
| Worker reports | | 28 K (26 workers) |

- **Images are still the largest item, by a much smaller margin.** 11.1 M characters against 154 M yesterday. An image averaged 78 K characters against 187 K, so most were crops.
- **Map writers now read most of the images.** Their rule ("open an image only cropped") was written for builders and verifiers.
- **Text output is about a third of yesterday's.** All worker tool output came to 19.1 M characters, 8 M of it text.
- **The coordinator's tool output is small, about 250 K characters.** Its 156 K-token turns come from the conversation itself: its own briefs (0.19 M output tokens), the reports, and the summary after compaction.

## Against yesterday

Commit 82843cae ("rules that cut cache reads", 10:02) set the rules for today's workers: one screen group per UI slice, measuring with scripts and opening images only cropped, a standing code index and map template, bounded output, filtered tests while building, short reports, and a fresh fixer for a verifier's findings.

| | 2026-12-14 | 2026-12-15 | Change |
|---|---|---|---|
| Cache reads | 790.6 M | 631.1 M | −20% |
| Turns | 5,228 | 4,729 | −10% |
| Worker cache reads per turn | 151 K | 132 K | −12% |
| Workers at the compaction point | 32 of 39 | 13 of 34 | |
| Largest worker | 629 turns, 102.6 M | 269 turns, 41.9 M | |
| Images read by workers | 825 (154 M chars) | 141 (11.1 M chars) | −83% (−93%) |
| Greps (output) | 2,014 (5.6 M chars) | 990 (1.2 M chars) | −51% (−78%) |
| `sed -n` (output) | 691 (4.8 M chars) | 991 (2.3 M chars) | +43% (−52%) |
| Test-runner commands in workers | 379 (`flutter`, `dart`, `composer test`) | 133 (`fvm`, `pest`, `composer test`) | about −65% |
| Verifier rounds per screen slice | T5 3, T6 2 | T7 1, T8 1 | |
| Coordinator | 289 turns, 45.0 M, 156 K a turn | 282 turns, 43.9 M, 156 K a turn | none |
| Worker time | 16 h 12 min | 9 h 57 min | |

What the numbers show, rule by rule:

- **Measuring instead of looking: yes, clearly.** Images fell by 83% and their characters by 93%, while Python commands rose from 549 to 731. Each screen slice passed its verifier in one round, with a fresh fixer, where T5 took three.
- **Bounded searches: yes.** Half the greps, and each returned 1.2 K characters on average against 2.8 K. `sed -n` was used more, but each excerpt was a third the size (2.3 K against 6.9 K characters). How often the hook refused a command isn't in the data.
- **Filtered tests: probably.** Test-runner commands fell by about two thirds, and workers ran 7.2 turns a minute against 5.1, so less time went on waiting. The mix of work differs (two backend slices today against eleven), and `fvm` also counts code generation, so this is not a like-for-like count.
- **Smaller UI slices: smaller workers, not a cheaper slice.** No worker came near yesterday's 629 turns, and fewer reached compaction. But T7's five parts, with its verifier and fixers, took 1,156 turns and 167.8 M, more than T5's build and verifier (740 turns, 119.7 M). T7 had 21 references to T5's 18 and included its sync layer and domain. Each new worker re-reads its map, notes and the code, so splitting cuts the context, not the turns.
- **The code index and map template: no saving in the maps.** Maps cost 4.2 to 22.7 M and 51 to 164 turns each, the same or more than yesterday, and took 22% of the day. The screen maps went to the prototype itself, which the index doesn't cover.
- **Lean coordinator reports: done, but no change in the coordinator.** 26 reports came to 28 K characters in all. Yet the coordinator re-read the same 156 K a turn as yesterday and reached its compaction point: its own briefs, the summary after compaction and the session's length fill it, not reports.

Not comparable: the two days built different slices, today was cut at 17:30 while yesterday ran to the limit at 17:56, and yesterday's figures are for one coordinator and its workers only.

## What would cut it

**Slice maps**, now the cheapest place to save:

- **Inventory the prototype once per screen group, not per map.** Save each prototype screen's inventory (texts, boxes, colours, behaviour from its code) to a file beside the plan the first time a map needs it. Later maps and builders read that file, not the HTML and screenshots again.
- **Extend the image rule to map writers.** Measure or crop, and open a whole prototype screen once at most.
- **Map fewer parts at a time.** T9 was mapped in eight parts at once, 110 M before any of them was built. Map the next two parts while the current one builds, so a later decision doesn't stale six maps.

**The coordinator:**

- **Start a fresh coordinator at a planned point,** for example after each committed slice group. It reached its 267 K compaction point and averaged 156 K a turn over 282 turns. The plan's log and "Where to pick up" already make the handoff.
- **Keep briefs short and point to the slice map,** since the briefs are the coordinator's own largest input.

**Workers:**

- **Keep one screen group per UI slice, but fold the domain into the first screen part** when it is small, so a slice doesn't pay for an extra worker's start-up reading.
- **Have workers stop their own test processes before reporting** (`flutter_tester`), so the coordinator doesn't have to look for orphans.

**Process:**

- **Settle design-changing questions before mapping,** as T9's "single-device first" was: an answer that comes after the maps re-does them.
- **Watch a worker's size, not only the clock.** T9b, a domain slice, reached its compaction point in 24 minutes; a domain part this large is worth splitting when mapped.

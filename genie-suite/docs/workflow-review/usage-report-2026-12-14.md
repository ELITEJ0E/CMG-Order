# Where the POS build's time and tokens went, 2026-12-14

Measured from the transcripts of one coordinator session: `35b69b94` (09:15–17:56 Malaysian time) and its 39 workers. Out of scope: the other POS sessions that day (the architecture diagram, the emulator check) and the build's earlier days. The figures come from the usage block of each model call and from each tool call's result.

## The day in numbers

| | Coordinator | 39 workers | Total |
|---|---|---|---|
| Elapsed time | 8 h 40 min | 16 h 12 min of worker time, mostly in parallel | |
| Model calls ("turns") | 289 | 4,939 | 5,228 |
| Output tokens (written by the model) | 0.22 M | 4.21 M | 4.43 M |
| Cache writes (new context) | 0.64 M | 16.99 M | 17.6 M |
| Cache reads (context re-read each turn) | 45.0 M | 745.6 M | **790.6 M** |
| Fresh input tokens | 664 | 9,592 | ~10 K |

**Re-reading context is almost all of it.** Every model call re-reads the whole conversation so far, from the prompt cache. Cache reads were 97% of all tokens processed. Cached tokens cost less than fresh ones, but they still count towards the plan's limit.

So what counts towards the limit is roughly **how full the context is × how many turns are taken**. Two things drive it:

- **Most workers ran with an almost full context.** 32 of the 39 workers peaked at 260–267 K tokens, the size at which a conversation gets compacted.
- **Long workers took hundreds of turns at that size.**

### What came out of it

**Committed:**
- **Backend:** B8 (resumed), B9, B10, B11, B12a, B13a, B13b, B15, B14a, B15r and B4b.
- **Android app:** T3 (resumed), T4, T5 and T6.
- **Catch-ups** of the app's shared rules package (`pos_rules`).
- **15 slice maps**, plus the plan after every commit.

**Stopped mid-build, uncommitted:** T7 and B14c, when the plan's usage limit ran out.

## The most expensive workers

| Worker | Time | Turns | Cache read | Output |
|---|---|---|---|---|
| Build T5, the order screen | 121 min | 629 | 102.6 M | 0.43 M |
| Build T6, checkout and payment (2 rounds) | 87 min | 519 | 88.3 M | 0.37 M |
| Build B14a, tax invoices | 47 min | 236 | 40.4 M | 0.27 M |
| Resume T3, pairing, lock and PIN | 109 min | 242 | 38.2 M | 0.16 M |
| Build T4 parts 2–5, the store and sync | 39 min | 213 | 36.8 M | 0.20 M |
| Build B11, members through the CDP | 38 min | 221 | 33.9 M | 0.20 M |
| Build B9, tables and dine-in | 28 min | 186 | 29.6 M | 0.17 M |
| Build B15, training mode | 24 min | 157 | 26.0 M | 0.14 M |
| Build B10, split bill | 22 min | 144 | 24.2 M | 0.14 M |
| Dart catch-up to B14a and B15r | 23 min | 159 | 24.0 M | 0.11 M |
| Verify T5's goldens (3 rounds) | 60 min | 111 | 17.1 M | 0.09 M |

**The app's screen slices (T3, T5, T6) cost two to three times as much as any backend slice.** Together, the three builds and T5's verifier used 246 M cache reads, a third of the day.

**A slice map cost about 13 minutes and 4–20 M cache reads.** 15 were written, about 3 hours of worker time in all.

## Time-consuming tasks that repeat

1. **Matching screens to the prototype pixel by pixel.**
   - Workers ran 493 golden-related commands, 65 of them regenerating goldens.
   - They read 825 PNG files, the goldens and reference screenshots most often read over and over.
   - The verifier failed T5 twice and T6 once, and each failure meant a builder round of 20–60 minutes.
   - The gaps found were mostly 2–10 px: line height, padding, glows, divider colours.
2. **Re-running whole test suites.**
   - Workers ran `flutter test` 200 times, `dart test` 122 times, `composer test` 57 times, pint 50 times and the Scramble export 49 times.
   - The coordinator then re-ran each slice's suite to confirm it: `composer test` 17 times and `flutter test` 11 times. Each run takes 45 seconds to 3 minutes.
3. **Catching up the shared rules package after backend slices.**
   - Every backend slice that changed the shared case files broke the app's in-place tests.
   - Fixing that took 3 catch-up slices (8, 5 and 23 minutes), plus pinned snapshots of the contracts to keep workers apart.
   - Each catch-up re-read the backend's notes and its own code.
4. **A slice map before every slice.** Each map writer re-read the plan, ADR-050, earlier notes and the code: 34 to 127 turns each.
5. **Reworking finished work after a later decision.**
   - The user's decision that practice orders stay on the tablet meant a rework map and slice (B15r), together 26 minutes.
   - B4b's map then had to drop its training lines.
6. **Finding places by searching.**
   - `grep` was the most-used command: 2,014 times in workers and 59 in the coordinator.
   - It was followed by `sed -n` (691) and inline Python (549, mostly PIL measurements).

## What fills the context

Characters of tool results that came back into a context, which stay there until compaction:

| Source | Workers | Coordinator |
|---|---|---|
| PNG images read (reference screens 83 MB, scratch crops 36 MB, goldens 35 MB) | 154 M chars, 825 reads | 0 |
| `grep` output | 5.6 M | 103 K |
| `sed -n` file excerpts | 4.8 M | 46 K |
| `cd … && <check>` output (test and build runs) | 2.3 M | small |
| Plan docs read (plan, maps, notes) | 2.6 M | 271 K (via Read) |
| Inline Python (measurements) | 1.1 M | small |
| `git diff` / `git show` | 0.7 M | 42 K |
| Code files read | 1.7 M | 0 |

- **Images are the heaviest item.**
  - The character count is the base64 encoding, not tokens: a 1280×800 screenshot costs roughly 1–1.5 K tokens once scaled.
  - But each one stays in the context and is re-read on every later turn.
  - The screen builders and verifiers read reference screens and goldens again and again, which is why their contexts filled fastest.
- **Search and excerpt output comes next.** Many greps without `-l`, `-c` or `| head`, and long `sed -n` ranges.
- **In the coordinator,** the largest items were:
  - reading the plan and notes;
  - long reports from workers;
  - long `git status` listings;
  - the summary after compaction.

## What would cut it

**The screen slices**, where most of the usage went:

- **Make UI slices smaller.** One screen group per worker: for example, T6 as cash, then the slip forms, then discounts, then the Paid screen. A worker's cost grows with turns × context, so two half-size slices cost much less than one whole.
- **Measure screens with a script, not by looking.**
  - Write one script per slice that prints edge and colour tables for a golden against its reference.
  - Read the numbers, and open an image only to settle a doubt.
  - Crop rather than read full screens.
- **Carry lessons forward.** T6's map included T5's verifier lessons, and T6 needed one round fewer.
  - Keep a standing "pixel rules" file and brief every UI worker with it.
  - Settle behaviour, such as which overlay is open, from the prototype's code before building.

**Tests and searches:**

- **Run filtered tests while building and the full suite once at the end.** The coordinator's re-run is a quality gate worth keeping; workers' many whole-suite runs aren't.
- **Bound every search:** `grep -l`, `-c` or `| head -n 40`, and narrow `sed -n` ranges.

**Process:**

- **Batch catch-ups.** Pin the app to one contracts snapshot, and catch up once after a run of backend slices rather than after each one.
- **Settle decisions before mapping.** The B15 → B15r rework came from a decision made after the build. Ask the user's decisions while the map is written, and build only once the answers that change the design are in.
- **Keep the coordinator lean.** Ask workers for short reports that point to their notes file, and read the notes only as far as needed.

PASS (non-blocking notes below)
- Counts: 8 runs, 125 commands (10/28/23/17/15/19/8/5). Pest: 10 tests (found, folder name, 8 run datasets), 58 assertions, all pass. Each run's results == command count, none non-accepted, flags equal the run's flags (all runs have none), resend all duplicate. No whole-string placeholder can stay unresolved (resolve() throws); no embedded `{{` found in strings.
- Break A (LinesRemoved requires new field `reason`): caught, 02-dine-in-order, command_id ...2007 named.
- Break B (payload `line_ids` renamed `lines`): caught, 02-dine-in-order; problems name payload.lines / payload.line_ids.
- Break C (LinesRemoved dropped from CommandTypes): caught, `unknown_command_type ... LinesRemoved`, 02-dine-in-order.
- Saved-run break (type -> Bogus in 08-training): caught, dataset "0.1.0 runs/08-training.json", command ...8001.
- Messages name the run (dataset title) and command_id; the version is in the dataset title for A-C only through "0.1.0 runs/..." name. Not named: the command type for A/B (command_id only).
- Datasets come from disk (versions() glob + manifest runs), header Genie-App-Version from manifest; new folder needs no edit. Room for D5 not examined in depth.
- ReleaseFolderTest gap: manifest types vs runs and the newest-covers-every-type are covered app-side by D6a (save_release_test.dart: scenarios send every CommandTypes type; saved files == regenerated). Only unguarded: a hand-edited old folder's manifest `types`; low risk, no real gap.
- All touched files restored from backups: LinesRemoved.php, CommandTypes.php, 08-training.json; git diff --stat -- apps/pos/app empty; git status shows only the two untracked builder files in apps/pos.

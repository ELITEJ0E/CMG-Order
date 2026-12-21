# Verify D6a: PASS

1. Code path: the runs are built by RunBuilder.send (test/release/scenario_run.dart) with CommandEnvelope.of(...) and envelope.toJson(), the same call as SyncOutbox.submit (sync_outbox.dart:77), applied through SyncReducers. The test also validates every command against the sync JSON schemas and SyncCommand.parse. I read the code and did not diff one command of each of 5 types against the app's own output. The saved JSON has the envelope shape (command_id, sequence, type, occurred_at, staff_id, approval, payload).
2. Coverage: CommandTypes.known has 41 types and the saved runs hold 41, with no difference either way (counted from the JSON). manifest.types matches. A test also enforces this.
3. Stability: ids are fixed (0193b000/0193d000 prefixes), `occurred_at` is {{now}}, the date is {{today}}, and no stray UUIDs remain. The test "capturing twice writes the same bytes" passes. I did not run save-release itself, so the files stay untracked: `git status --short -- releases` still shows only `?? releases/`.
4. Version: read from pubspec.yaml (0.1.0). In save mode, a saved version whose content differs fails with "bump the version". It ignores build and captured_on, and an identical one is a no-op. tool/install staging runs CHECK_RELEASE=true and dies if the folder is missing (the test asserts saved is not empty) or differs. Only the staging flavour runs it.
5. README: documents every placeholder used in the runs (staff, manager, member, item, category, group, option, discount, table, today, now), plus outlet, counter and device, which the runs don't use. Notes: `{{today}}` also stands for the dates the runs hold. Each run starts from an empty outlet.
6. Tests: slot test of test/release gives 6 passed and 1 skipped. With CHECK_RELEASE=true, 7 passed.

Not checked: tool/save-release was not run, nor was an install. Nothing from the backend side was replayed. The saved files are still untracked (they need committing).
Minor: the manifest's "build" is 9cb20a77, not the commit this work lands on, because save-release only notes uncommitted changes. That is as designed.

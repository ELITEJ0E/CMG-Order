# Slice 7e: `bin/demo-tenant reset` through the run kinds, on dev

Part of [staging.md](staging.md) ("Why run kinds": "Dev uses the same run kinds, which retires its superuser
deletes"). Facts are in [staging-map-pipeline.md](staging-map-pipeline.md) §2 ("Today's reset", "What moves"). It builds on
7c and 7d: read [notes-slice-7c.md](notes-slice-7c.md) and [notes-slice-7d.md](notes-slice-7d.md) for what each kind does
and prints in `--dry-run`. `--stack compose` is 7f's: don't add it, but keep each change inside the existing helpers
(`request`, `run_in`, `psql_query`, `psql_run`) so that 7f only swaps their insides.

## Requirement

`bin/demo-tenant reset <name> [-y] [--dry-run]`, and the reset that a stale `up` offers, reset the warehouses only through
the runner:

1. **The CDP** (unchanged): `php artisan demo-tenant:reset <name>` in `apps/cdp`.
2. **The CDP warehouse:** `request cdp reset_tenant --tenant-id $TENANT_ID` (with `--wait`, as `request` does). It replaces
   the `--sql` pipe into `psql_run` and the separate `request cdp build`: the run builds.
3. **The Dashboard warehouse:** `request dashboard reset_tenant --tenant-id $TENANT_ID`. It replaces `dashboard_reset_sql`,
   the `psql_run` of it, `dlt_state_dir` and the `rm -rf`.
4. **Dry run:** each of steps 2 and 3 prints the run's own plan, `request … --dry-run` (it reads only, so it runs in a dry
   run, against the dev queues), followed by the request line it would queue. Step 1 prints as today.
5. **`reset_plan`** (the prompt's list) describes steps 2 and 3 as runs, with what each deletes, in the same words as the
   kinds' docs. It keeps listing every write before the one question.
6. **Guards:**
   - `guard_no_active_run` also lists a queued or running `reset_tenant` of the Tenant, in either queue.
   - A new guard (for `reset`, and for `up` when it may reset): both queues have migration 0003 (the constraint
     `runs_reset_demo_tenant` on `pipeline.runs`, or the runner's migrations table: pick what `runner/db.py` records). When
     missing: "Restart bin/dev in this checkout: its runner applies the queue's migrations when it starts." In a dry run it
     only warns, as the other guards do (`guard_fail`).
7. **Removed** once nothing calls them: `dashboard_reset_sql`, `dlt_state_dir` in `bin/demo-tenant`; in `apps/cdp`, the
   command's `--sql` option, `DemoTenantSeeder::WAREHOUSE_TABLES`, `warehouseResetSql`, `warehouseResetStatements`, and the
   closing message that tells the user to run SQL as the superuser. The command's closing message now says the warehouse's
   `raw_cdp` copies are emptied by the runner's `cdp reset_tenant` (`bin/demo-tenant reset` requests it), and its docblock
   says the same. Also check the CDP seeder's own closing message for SQL or superuser advice (slice 5 changed it) and
   point it at the run kind too if it has any.
8. **Docs:** `bin/demo-tenant`'s header comment; `tools/tenant-generator/README.md` "Running a Demo" (reset: the runs,
   and that a reset which failed part-way is finished by running it again); `AGENTS.md`'s line on `bin/demo-tenant` only if
   it mentions the superuser deletes. Don't touch other lines of `AGENTS.md`: the main checkout has someone's uncommitted
   edit to it.

`up`'s raw schema grants (`raw_schema`, about :440-448, as the superuser on dev) stay: on dev the `pool_1` loader is
`postgres`, so the transform needs them (staging needs none: plan.md, "Calls the build made (staging)").

## Files

| File | Change |
|---|---|
| `bin/demo-tenant` (527 lines) | `request` :61-63 (a dry-run form, `--dry-run` instead of `--wait`, run even in a dry run); `guard_no_active_run` :167-182; the new migration guard and its place in `guards` :207-214; `dashboard_reset_sql` :231-265 and `dlt_state_dir` :268-273 removed; `reset_plan` :275-284; `reset_steps` :286-315; the header. |
| `apps/cdp/app/DemoTenants/ResetDemoTenant.php` | `--sql` and its error branch go; the closing message and docblock. |
| `apps/cdp/database/seeders/DemoTenantSeeder.php` | `WAREHOUSE_TABLES` :62, `warehouseResetSql`/`Statements` :130-143 go; check its closing message. |
| `apps/cdp/tests/Feature/DemoTenants/*` | Tests of `--sql` and the warehouse SQL go; a test that the reset's output names the run kind, not SQL. |
| `tools/tenant-generator/README.md` | "Running a Demo", reset. |

## Tests

- `apps/cdp`: `php artisan test --filter=DemoTenant` (this worktree's own test databases), then `composer test` for the
  CDP's whole suite. Save output to `notes-slice-7e-output.txt`.
- `bin/demo-tenant`: `bash -n`, `shellcheck` if installed, and `reset kopitiam --dry-run` and `up kopitiam --dry-run`.
  Dry runs only read the dev databases (the guards and the plans). A dry run needs the 0003 guard satisfied or it
  only warns: record what it prints either way.
- **Don't run `reset` or `up` for real, don't restart bin/dev or the runner, and don't apply migrations on dev.** The
  end-to-end run on the dev stack is the coordinator's, with the user, after this slice.

## Notes

Keep `docs/plans/tenant-generator/notes-slice-7e.md`: the helpers as they now stand (7f swaps their insides for
`--stack compose`), line numbers, and decisions. After a compaction, read it and this map before any code.

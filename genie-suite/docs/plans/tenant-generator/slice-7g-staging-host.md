# Slice 7g: the staging host

Part of [staging.md](staging.md) ("A day on staging", "Once, at host setup"), as corrected in
plan.md's "Calls the build made (staging)" (no `warehouse.sql` change; the staging realm's login is not a
copy). Facts are in [staging-map-infra.md](staging-map-infra.md) §3 and §5. The command the timer runs is 7f's: read
[notes-slice-7f.md](notes-slice-7f.md) for it and for the services and variables the script expects.

## Requirement

Everything a staging host needs to run the Demo, kept in the repo, plus the runbook a person follows once:

1. **The 02:30 timer:** `infra/staging/host/systemd/demo-tenant.service` (oneshot; runs 7f's command,
   `bin/demo-tenant up kopitiam -y --stack compose --no-batch-build`, in the host's checkout `/opt/docker/genie-suite`,
   as the checkout's owner, the user the deploy job uses) and `demo-tenant.timer` (02:30 `Asia/Kuala_Lumpur`,
   `Persistent=true` only if a late run after a reboot can't clash with the 03:00 nightly; decide and say why in a comment).
   It must not start while a deploy runs: look at how the deploy job serialises (`resource_group: staging`) and whether
   a lock the script and the deploy both take is simple enough (`flock` on a file in the checkout); if not, say in the
   runbook what happens when they overlap. Log to the journal. The oomd drop-ins in `infra/staging/host/systemd/` show
   the house style.
2. **The staging realm's Demo login:** `infra/staging/keycloak/realm-genie.json` gains the user
   `demo-kopitiam@genie.test` (no `dashboard` client roles: staging's realm has no `dashboard` client; `cdp` `admin`)
   with the password `${DEMO_TENANT_PASSWORD}`, and the Organization `tenant-9001` as dev's (attributes, member). The
   variable goes into the `keycloak` service's `environment` in `infra/docker/docker-compose.yml` (with `:?` only if every
   host must set it; a host without the Demo shouldn't fail to start Keycloak: prefer a default that disables the login,
   or document why not) and into `infra/docker/.env.example`. The file reaches only a fresh host: the runbook says how
   to make both in the console on a live one.
3. **The Registry–realm test** (`tools/tenant-generator/tests/Feature/RegistryRealmTest.php`, 41 lines) covers both
   realms: dev's as today, staging's with its own expectations (the placeholder password, `cdp` `admin` only, the
   Organization). Its failure message says what to add to each.
4. **The runbook:** a "Demo Tenants" section in `infra/staging/README.md` (beside "Keycloak" and "The warehouse load";
   7a added a paragraph on the `demo` service), as a "Once" list in the house style:
   - Keycloak: the login and Organization in the console (or the realm file on a fresh host), its password from the
     host's secrets.
   - The Dashboard: Tenant 9001's row (reserved ID, sequence untouched) and its local user, by
     `docker compose exec php php artisan tinker` (the `php` image has no generator core; read
     `apps/dashboard/database/seeders/DemoTenantSeeder.php` for exactly what it makes, and how staging's Dashboard signs
     in: local or Keycloak).
   - `PIPELINE_TENANTS` gains 9001 in `infra/docker/.env`; recreate `runner` (when no run is active).
   - No grants: `warehouse.sql` covers `raw_kopitiam_genie` (say why in one line).
   - Install the timer (`/etc/systemd/system/`, `daemon-reload`, `enable --now`), as the oomd drop-ins are installed.
   - The first `up`, by hand, and what it prints; `reset`; checking the timer (`systemctl list-timers`, `journalctl -u`).
   - What a day looks like (02:30, 03:00, the Sync during the day), and what to do when the 02:30 run failed.
5. **`tools/tenant-generator/README.md`:** its "On staging" paragraph (7f) points at the runbook section.

## Files

`infra/staging/host/systemd/demo-tenant.{service,timer}` (new), `infra/staging/keycloak/realm-genie.json`,
`infra/docker/docker-compose.yml` (the `keycloak` environment), `infra/docker/.env.example`,
`tools/tenant-generator/tests/Feature/RegistryRealmTest.php`, `infra/staging/README.md`,
`tools/tenant-generator/README.md`; `bin/demo-tenant` only for a lock shared with the deploy, if you add one.

## Tests

- `cd tools/tenant-generator && vendor/bin/pest` (the CLI's suite; RegistryRealmTest among them). Break each realm's Demo
  login and see the test fail for it.
- `systemd-analyze verify` isn't available on macOS: check the units in a throwaway Linux container if one is at hand
  (e.g. `docker run --rm -v …:ro debian:stable-slim` with systemd installed), else review by hand against
  `systemd.timer(5)` and note it.
- The realm file still parses (`python3 -m json.tool`), and `docker compose -f infra/docker/docker-compose.yml config`
  with dummy variables passes.
- Save output to `notes-slice-7g-output.txt`. Nothing touches dev's Keycloak, databases or containers.

## Notes

Keep `docs/plans/tenant-generator/notes-slice-7g.md`. After a compaction, read it and this map before any code.

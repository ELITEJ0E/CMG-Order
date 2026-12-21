# Slice 7a: the Demo image

Part of [staging.md](staging.md) ("The design: one Demo container"). The facts and line numbers are in
[staging-map-infra.md](staging-map-infra.md) §1 and §2, at `cc09f387`. Read those two sections before any code.

## Requirement

One image, `demo`, built from the CDP's Dockerfile, in which these run from `/app` with no code change:
- `php artisan db:seed --class=DemoTenantSeeder`, `php artisan demo-tenant:reset`, `php artisan demo-tenant:check` and
  `php artisan rhythms:rebuild` (the CDP's commands; the core, Faker and `symfony/yaml` present);
- `php tools/tenant-generator/tenant-generator generate|verify|registry|archetypes` (the CLI with its own `vendor/`);
- `Registry::find(base_path())` finds `/app/demo-tenants.yaml`, so each Demo's directory is `/app/.demo-tenants/<name>`,
  which is the `demo_tenants` volume.

The live CDP's image must not change: no `tools/`, no dev packages, no `demo-tenants.yaml`.

## Files and what changes

| File | Change |
|---|---|
| `apps/cdp/Dockerfile` (63 lines) | After `runtime` (52-63): a `demo-build` stage `FROM build` that copies `tools/tenant-generator` and `demo-tenants.yaml` into `/repo`, runs `composer install --optimize-autoloader` in `apps/cdp` **with dev** (the path repo `../../tools/tenant-generator/core` resolves under `/repo`; `COMPOSER_MIRROR_PATH_REPOS=1` at 27-28 copies it), and `composer install --no-dev --optimize-autoloader` in `tools/tenant-generator`. Then a `demo` stage `FROM runtime` that copies over `/app`: the dev `vendor/`, `bootstrap/cache/{packages,services}.php` (the dev install's `package:discover` rewrites them), `/repo/tools/tenant-generator` to `/app/tools/tenant-generator`, `/repo/demo-tenants.yaml` to `/app/`, and makes `/app/.demo-tenants`. The application code stays the `runtime` stage's. Decide whether `demo-build` needs `--no-scripts` or the frontend build again: it shouldn't rebuild assets (keep the `build` stage's work; only composer runs again). |
| `apps/cdp/Dockerfile.dockerignore` | An allow-list today. Add `!tools/tenant-generator`, `!demo-tenants.yaml`; exclude `tools/tenant-generator/vendor`, `tools/tenant-generator/core/vendor`, `tools/tenant-generator/tests`, `tools/tenant-generator/core/tests`, `.demo-tenants`. The `build` and `runtime` stages name none of these, so their cache is unaffected. |
| `infra/docker/docker-compose.yml` (673 lines) | `cdp` (471-479): `build.target: runtime`. A `demo` service after `cdp-scheduler` (~553): `<<: *cdp`, then `image: ${CDP_DEMO_IMAGE:-genie-suite-cdp-demo:staging}` (must differ from the CDP's, or it retags the live image), `build: {context: ../.., dockerfile: apps/cdp/Dockerfile, target: demo}`, `profiles: [demo]`, `restart: 'no'`, `healthcheck: disable: true`, `volumes: [demo_tenants:/app/.demo-tenants]` (YAML merge is shallow: this replaces the anchor's storage volumes, which the Demo doesn't need), no ports, no entrypoint override, and no dependencies (`depends_on: !reset []`; Compose here is v5.1.4). `runner.volumes` (206-208): `- demo_tenants:/.demo-tenants:ro`. `volumes:` (655-669): `demo_tenants: { name: genie-staging_demo_tenants }`. |
| `infra/staging/README.md` | One short paragraph where the compose services are described: the `demo` service, its profile, and that `up -d --build` neither builds nor starts it. The full runbook is slice 7g's. |

Out of scope: `bin/demo-tenant` (7e, 7f), the timer and realm (7g), memory limits beyond a note (the generate and seed
peak isn't measured yet: write what you measure in your notes).

## Checks (no shared state: nothing here touches dev's Postgres, Keycloak or containers)

Run with plain `docker build`/`docker run` from the worktree root, and save the output to
`docs/plans/tenant-generator/notes-slice-7a-output.txt` for the verifier:
1. `docker build -f apps/cdp/Dockerfile --target demo -t genie-suite-cdp-demo:check .`
2. `docker run --rm genie-suite-cdp-demo:check php tools/tenant-generator/tenant-generator registry kopitiam`
3. `docker run --rm genie-suite-cdp-demo:check php artisan list | grep -E 'demo-tenant|rhythms'` and that
   `Genie\TenantGenerator\…\Reader` (the class the seeder checks) autoloads: `php -r` with `vendor/autoload.php`.
4. Generate and verify into a throwaway volume, as the container's user:
   `docker run --rm -v <tmp volume>:/app/.demo-tenants genie-suite-cdp-demo:check sh -c '<the Registry's generate command for kopitiam> && php tools/tenant-generator/tenant-generator verify .demo-tenants/kopitiam'`,
   time it and note peak memory (`docker stats` or `/usr/bin/time -v` if present). Then remove the volume.
5. The runner can read the files: the volume mounted read-only in the runner image (`genie-suite-runner:staging`, build
   it from `data-pipeline/` if absent) at `/.demo-tenants`, and `ls -l /.demo-tenants/kopitiam` as uid 10001.
6. The live image is unchanged: `docker build -f apps/cdp/Dockerfile --target runtime -t genie-suite-cdp:check .` has no
   `/app/tools`, no `/app/demo-tenants.yaml`, no `vendor/fakerphp`.
7. `docker compose -f infra/docker/docker-compose.yml config` with dummy values for the required variables (`env`
   prefixed to the command; never write a `.env`), showing `cdp` with `target: runtime`, `demo` under the `demo`
   profile, and the runner's new mount; and `docker compose … config --services` without `--profile demo` lists no
   `demo`.

Remove the `:check` images and the throwaway volume when done.

## Notes

Keep `docs/plans/tenant-generator/notes-slice-7a.md`: decisions, the sizes and timings measured, anything the later
slices (7f's `docker compose run --rm demo …`, 7g's runbook) need to know. After a compaction, read it and this map
before any code.

# Notes, slice 7a (the Demo image)

Worktree `/Users/bx.chiew/dev/work/genie-suite-tenant-sim`, branch `feature/demo-tenants-staging`, base `cc09f387`.
Map: [slice-7a-demo-image.md](slice-7a-demo-image.md). Output of the checks: [notes-slice-7a-output.txt](notes-slice-7a-output.txt).

## Facts found
- Local `dunglas/frankenphp:latest` is PHP 8.5.7, runs as root (uid 0). So the Demo container writes the files as root.
- Compose v5.1.4, Docker 29.2.1.
- The CLI script (`tools/tenant-generator/tenant-generator`) loads `__DIR__/vendor/autoload.php`; it has a shebang and is
  executable, so `tools/tenant-generator/tenant-generator <cmd>` runs too, not only `php tools/...`.

## Decisions
- **demo-build runs scripts** (no `--no-scripts`): the dev install's `post-autoload-dump` runs `package:discover`, which
  rewrites `bootstrap/cache/packages.php` and `services.php` for the dev set (adds laravel/pail, laravel/pao,
  nunomaduro/collision, pestphp/pest-plugin-laravel); `demo` copies both, `--chown=www-data:www-data` as runtime's
  `chown -R` left them. No pnpm/frontend step again: the build stage's work is kept, only composer runs.
- **`demo` copies `vendor/` over runtime's** (`COPY --from=demo-build /repo/apps/cdp/vendor /app/vendor`): the same lock,
  so dev vendor is a superset. BuildKit stores only the difference: that layer is 37.9 MB though `vendor/` is 96 MB.
- **`depends_on: {}`, not `!reset []`** (the map was wrong here): with the `<<: *cdp` merge key, `!reset` drops the key and
  the merged `cdp-migrate` dependency comes back (seen in `config`). An explicit empty map overrides it. So
  `docker compose run --rm demo …` starts nothing else; it needs the stack up (7f's guard).
- **The runner check used `genie-suite-runner:check`**, built from `data-pipeline/`, not a `:staging` tag on the laptop.
- `docker compose config` needs `--no-env-resolution` here: the services' `env_file`s (`apps/cdp/.env.staging` etc.)
  exist only on the host. `--services` works without it. The 27 required variables: `grep -oE '\$\{[A-Z0-9_]+:\?\}'`.
  In zsh, `env $VARS` doesn't word-split: run it under `bash -c`.
- README paragraph: after the images block (`infra/staging/README.md`, after line 67), says
  `docker compose run --rm --build demo <command>` (compose v5.1.4 has `run --build`; plain `run` builds only if the
  image is absent, so a stale image would run old seeder code). 7f should use `--build`.

## Measured (check 4; local laptop, 4 CPUs in the Docker VM)
- Generate kopitiam (182 days, 26,183 orders, 400 customers): 0.40 s; verify: 0.33 s; container wall 1 s.
- Peak memory of the whole container (cgroup `memory.peak`): 47,542,272 B = 45.3 MiB. PHP CLI `memory_limit` is 128M.
  `/usr/bin/time` is absent from the image. The seed's peak (needs a database) is not measured: 7f/7g.
- Files: 18 MB (orders.jsonl 18.2 MB), written as root, dirs 755, files 644; uid 10001 reads them in the runner, and
  the `:ro` mount refuses writes. The runner's own `demo_directory_of` + `open_demo` opens `/.demo-tenants/kopitiam`.
- Images (uncompressed, `docker image ls`): runtime 962 MB, demo 1.07 GB (+ vendor diff 37.9 MB, CLI 48.3 MB). Runner 744 MB.
- Build: demo stages alone 12 s (composer from network); build stage cached.
- Live image unchanged: `--target runtime` now and the base commit's last stage have identical layers and config
  (sha256 of `RootFS.Layers` and `.Config`); the image IDs differ only by the provenance attestation.

## For later slices
- 7f: `docker compose run --rm --build demo php tools/tenant-generator/tenant-generator generate …` (staging.md's table
  says `demo tenant-generator`: no such binary on PATH; the script is executable, so `tools/tenant-generator/tenant-generator`
  works without `php` too). Commands run from `/app`; `.demo-tenants/<name>` is relative to it.
- 7g: a `mem_limit` for `demo`: generate is ~45 MiB; size it after the seed is measured.
- Output of every check: [notes-slice-7a-output.txt](notes-slice-7a-output.txt). Images and the throwaway volume removed.

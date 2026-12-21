#!/bin/bash
# Builds the POS image and runs it against a throwaway Postgres on its own Docker network. Touches only containers, a
# network, a volume and an image named d1-smoke-*, all removed on exit. Never the staging stack's compose project.
#   apps/pos/docker/smoke.sh

set -uo pipefail

root=$(cd "$(dirname "$0")/../../.." && pwd)
img=d1-smoke-pos
net=d1-smoke-net
vol=d1-smoke-images
pg=d1-smoke-pg
owner_pw=d1-smoke-owner
app_pw=d1-smoke-app
tmp=$(mktemp -d)
failed=0

ok() { echo "ok: $*"; }
bad() { echo "FAIL: $*"; failed=1; }
check() { local what=$1; shift; if "$@" >/dev/null 2>&1; then ok "$what"; else bad "$what"; fi; }

cleanup() {
    docker rm -f d1-smoke-web d1-smoke-worker d1-smoke-migrate d1-smoke-init "$pg" >/dev/null 2>&1
    docker network rm "$net" >/dev/null 2>&1
    docker volume rm "$vol" >/dev/null 2>&1
    docker image rm "$img" >/dev/null 2>&1
    rm -rf "$tmp"
    left=$(docker ps -a --filter name=d1-smoke- -q; docker network ls --filter name=d1-smoke- -q; docker volume ls --filter name=d1-smoke- -q; docker images -q "$img")
    if [ -n "$left" ]; then echo "left behind: $left"; failed=1; else echo "d1-smoke-* all removed"; fi
    [ "$failed" -eq 0 ] && echo "smoke ok" || echo "smoke FAILED"
    exit "$failed"
}
trap cleanup EXIT

has_log() { local out; out=$(docker logs "$1" 2>&1); grep -q -- "$2" <<<"$out"; }
free_port() { python3 -c 'import socket; s = socket.socket(); s.bind(("127.0.0.1", 0)); print(s.getsockname()[1])'; }

web_port=$(free_port)

for line in \
    '-v pos_owner_password="$$POS_OWNER_PASSWORD" -v pos_app_password="$$POS_APP_PASSWORD"' \
    '-d genie_pos -f /postgres/grants/app.sql' \
    '-v owner=pos_owner -v runtime=pos_app -v schema=pos' \
    'for db in genie_cdp_warehouse genie_pos; do'; do
    grep -qF -- "$line" "$root/infra/docker/docker-compose.yml" || bad "dashboard-db-init in the compose file no longer has: $line"
done

docker build -f "$root/apps/pos/Dockerfile" -t "$img" "$root" >"$tmp/build.log" 2>&1 || { tail -n 20 "$tmp/build.log"; bad "image build"; exit 1; }
ok "image built, $(docker image inspect "$img" --format '{{.Size}}' | awk '{printf "%.0f MB", $1/1048576}')"
check "no Node in the image" bash -c "! docker run --rm --entrypoint sh $img -c 'command -v node'"
for ext in pdo_pgsql pcntl zip; do
    check "php extension $ext" bash -c "docker run --rm --entrypoint php $img -m | grep -qx $ext"
done

docker network create "$net" >/dev/null
docker volume create "$vol" >/dev/null
docker run -d --name "$pg" --network "$net" -e POSTGRES_PASSWORD=d1-smoke postgres:18-alpine >/dev/null
for _ in $(seq 1 60); do docker exec "$pg" pg_isready -q -U postgres && break; sleep 1; done
sleep 2

psql_root() { docker exec -e PGPASSWORD=d1-smoke "$pg" psql -h 127.0.0.1 -U postgres "$@"; }

docker run --rm --name d1-smoke-init --network "$net" -v "$root/infra/postgres:/postgres:ro" \
    -e PGHOST="$pg" -e PGUSER=postgres -e PGPASSWORD=d1-smoke -e POS_OWNER_PASSWORD="$owner_pw" -e POS_APP_PASSWORD="$app_pw" \
    postgres:18-alpine sh -c '
        psql -d postgres -c "CREATE DATABASE genie_pos" \
        && psql -1 -v ON_ERROR_STOP=1 -q -d postgres -f /postgres/roles/genie-postgres.sql \
            -v pos_owner_password="$POS_OWNER_PASSWORD" -v pos_app_password="$POS_APP_PASSWORD" \
        && psql -1 -v ON_ERROR_STOP=1 -q -d genie_pos -f /postgres/grants/app.sql -v owner=pos_owner -v runtime=pos_app -v schema=pos' \
    >"$tmp/init.log" 2>&1 && ok "genie_pos and its two logins made" || { tail -n 10 "$tmp/init.log"; bad "genie_pos and its logins"; exit 1; }

app_key=$(docker run --rm --entrypoint php "$img" artisan key:generate --show)
env_args=(
    --env-file "$root/apps/pos/.env.staging.example"
    -e APP_ENV=staging -e APP_DEBUG=false -e "APP_URL=http://localhost:$web_port" -e "APP_KEY=$app_key"
    -e "DB_HOST=$pg" -e DB_PORT=5432 -e DB_DATABASE=genie_pos
    -e GENIE_AUTH_ISSUER=http://d1-smoke-keycloak.invalid/realms/genie
    -e KEYCLOAK_ADMIN_CLIENT_ID=pos-admin -e KEYCLOAK_ADMIN_CLIENT_SECRET=d1-smoke
    -e CDP_URL=http://d1-smoke-cdp.invalid/api/v1 -e CDP_CLIENT_ID=genie-pos -e CDP_CLIENT_SECRET=d1-smoke
    -e BROADCAST_CONNECTION=null
)
as_owner=(-e DB_USERNAME=pos_owner -e "DB_PASSWORD=$owner_pw")
as_app=(-e DB_USERNAME=pos_app -e "DB_PASSWORD=$app_pw")

for run in 1 2; do
    docker run --rm --name d1-smoke-migrate --network "$net" "${env_args[@]}" "${as_owner[@]}" \
        --entrypoint composer "$img" run migrate >"$tmp/migrate.log" 2>&1 \
        && ok "pos-migrate, run $run, exit 0" || { tail -n 15 "$tmp/migrate.log"; bad "pos-migrate, run $run"; }
done
tables=$(psql_root -d genie_pos -tAc "select count(*) from pg_tables where schemaname = 'pos'" | tr -d '[:space:]')
[ "${tables:-0}" -gt 20 ] && ok "$tables tables in schema pos" || bad "tables in schema pos: ${tables:-none}"
check "pos_app cannot create a table" bash -c "! docker exec -e PGPASSWORD=$app_pw $pg psql -h 127.0.0.1 -U pos_app -d genie_pos -c 'create table pos.d1_smoke (i int)'"
check "pos_app can read the rows" docker exec -e PGPASSWORD="$app_pw" "$pg" psql -h 127.0.0.1 -U pos_app -d genie_pos -c 'select count(*) from pos.migrations'

docker run -d --name d1-smoke-web --network "$net" -p "127.0.0.1:$web_port:8000" -v "$vol:/app/storage/app/catalog-images" \
    "${env_args[@]}" "${as_app[@]}" --entrypoint /bin/sh "$img" /app/docker/entrypoint.sh >/dev/null

health=starting
for _ in $(seq 1 90); do
    health=$(docker inspect d1-smoke-web --format '{{.State.Health.Status}}')
    [ "$health" = healthy ] && break
    sleep 2
done
[ "$health" = healthy ] && ok "pos healthy" || bad "pos health: $health"

code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
[ "$(code "http://127.0.0.1:$web_port/up")" = 200 ] && ok "GET /up 200" || bad "GET /up"
[ "$(code "http://127.0.0.1:$web_port/api/terminal/v1/time")" = 200 ] && ok "GET /api/terminal/v1/time 200" || bad "GET /api/terminal/v1/time"
admin=$(curl -s -D - -o /dev/null "http://127.0.0.1:$web_port/api/admin/v1/tenant" -H 'Accept: application/json')
echo "$admin" | head -n 1 | grep -q 401 && echo "$admin" | grep -qi 'content-type: application/problem+json' \
    && ok "GET /api/admin/v1/tenant with no token 401 problem+json" || bad "GET /api/admin/v1/tenant with no token: $(echo "$admin" | head -n 1)"
[ "$(code "http://127.0.0.1:$web_port/api/admin/v1/tenant" -H 'Authorization: Bearer nonsense')" = 401 ] && ok "a bad bearer 401" || bad "a bad bearer"
errors=$(docker logs d1-smoke-web 2>&1 | grep -ciE 'fatal|exception|PHP (warning|notice|deprecated)')
[ "$errors" -eq 0 ] && ok "pos log has no PHP errors" || { docker logs d1-smoke-web 2>&1 | grep -iE 'fatal|exception|PHP (warning|notice|deprecated)' | head -n 5; bad "pos log has $errors error lines"; }


docker run -d --name d1-smoke-worker --restart unless-stopped --network "$net" -v "$vol:/app/storage/app/catalog-images" \
    "${env_args[@]}" "${as_app[@]}" --entrypoint /bin/bash "$img" /app/docker/worker.sh >/dev/null
sleep 8
top=$(docker top d1-smoke-worker)
echo "$top" | grep -q 'queue:work' && echo "$top" | grep -q 'schedule:work' && ok "worker runs queue:work and schedule:work" || bad "worker processes"
sched=$(docker exec d1-smoke-worker php artisan schedule:list 2>&1)
echo "$sched" | grep -q 'pos:cdp-outbox' && ok "schedule:list names the CDP sweep" || { echo "$sched" | head -n 8; bad "schedule:list"; }
docker exec d1-smoke-worker php artisan tinker --execute='Artisan::queue("about");' 2>&1 | tail -n 3
for _ in $(seq 1 30); do has_log d1-smoke-worker 'about .*DONE' && break; sleep 2; done
has_log d1-smoke-worker 'about .*DONE' && ok "a dispatched job ran" || { docker logs d1-smoke-worker 2>&1 | tail -n 8; bad "a dispatched job did not run"; }
for _ in $(seq 1 40); do has_log d1-smoke-worker 'Running' && break; sleep 2; done
has_log d1-smoke-worker 'Running' && ok "the scheduler ran a sweep" || bad "the scheduler ran nothing in 80 s"

docker stats --no-stream --format '{{.Name}} {{.MemUsage}} {{.CPUPerc}}' d1-smoke-web d1-smoke-worker

docker exec d1-smoke-worker bash -c 'for p in /proc/[0-9]*; do tr "\0" " " < $p/cmdline 2>/dev/null | grep -q "[s]chedule:work" && kill "${p#/proc/}"; done'
for _ in $(seq 1 30); do
    [ "$(docker inspect d1-smoke-worker --format '{{.RestartCount}}')" -ge 1 ] && break
    sleep 1
done
restarts=$(docker inspect d1-smoke-worker --format '{{.RestartCount}}')
[ "$restarts" -ge 1 ] && ok "killing schedule:work took the worker down, and it restarted ($restarts)" || bad "the worker did not restart"
sleep 5
[ "$(docker inspect d1-smoke-worker --format '{{.State.Running}}')" = true ] && ok "worker running again" || bad "worker not running again"

#!/bin/bash

php artisan schedule:work &
scheduler=$!
php artisan queue:work --sleep=1 --tries=1 --max-time=3600 &
queue=$!

stop() {
    kill "$scheduler" "$queue" 2>/dev/null
    wait
}

trap 'stop; exit 143' TERM INT

wait -n
status=$?
stop
[ "$status" -eq 0 ] && status=1
exit "$status"

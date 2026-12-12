#!/bin/bash
# Starts the PHP development server used by the automated tests (http://127.0.0.1:8080).
#  - 8 workers, so the concurrency tests send truly simultaneous requests
#  - the clock is frozen to start at Mon 2026-12-07 08:00 Asia/Manila (needs `faketime`), so the
#    fixed dates in the fixtures behave the same on any day
# Requires: php, faketime, and a running MariaDB reachable as `mariadb -uroot` (no password).
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
LOG="${TMPDIR:-/tmp}/ojt-test-php.log"
pkill -f "php -S 127.0.0.1:8080" 2>/dev/null; sleep 1
cd "$ROOT" || exit 1
PHP_CLI_SERVER_WORKERS=8 TZ=Asia/Manila setsid faketime -f "@2026-12-07 08:00:00" php -S 127.0.0.1:8080 -t . >"$LOG" 2>&1 < /dev/null &
sleep 2
curl -s -o /dev/null -m 4 -w "test server: HTTP %{http_code} (log: $LOG)\n" http://127.0.0.1:8080/login.php

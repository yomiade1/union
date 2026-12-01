#!/usr/bin/env bash
# Checks versions, extensions and services. Prints one pass or fail line per
# check and exits 1 if any check fails. Run it where PHP lives:
#   scripts/run.sh bash scripts/doctor.sh
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

failed=0

check() { # check <label> <command...>
  local label="$1"
  shift
  if "$@" > /dev/null 2>&1; then
    echo "PASS  $label"
  else
    echo "FAIL  $label"
    failed=1
  fi
}

# version_at_least <have> <want>: true when have >= want (dotted numbers).
version_at_least() {
  [ -n "$1" ] && [ "$(printf '%s\n%s\n' "$2" "$1" | sort -V | sed -n 1p)" = "$2" ]
}

php_ok() { php -r 'exit(version_compare(PHP_VERSION, "8.4.1") >= 0 ? 0 : 1);'; }
php_ext() { php -r "exit(extension_loaded('$1') ? 0 : 1);"; }
gd_webp() { php -r 'exit(function_exists("imagewebp") ? 0 : 1);'; }
argon2id() { php -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);'; }

composer_ok() {
  local v
  v="$(COMPOSER_ALLOW_SUPERUSER=1 composer --version --no-ansi 2> /dev/null | grep -oE 'Composer version [0-9]+\.[0-9]+\.[0-9]+' | awk '{print $3}')"
  version_at_least "$v" "2.7.0"
}

node_ok() {
  local v
  v="$(node -v 2> /dev/null | tr -d 'v')"
  version_at_least "$v" "22.0.0"
}

db_host="${DB_HOST:-127.0.0.1}"
db_port="${DB_PORT:-5432}"
redis_host="${REDIS_HOST:-127.0.0.1}"
redis_port="${REDIS_PORT:-6379}"

pg_up() { pg_isready -q -h "$db_host" -p "$db_port"; }

pg_version_ok() {
  local n
  n="$(PGPASSWORD="${DB_PASSWORD:-secret}" psql -h "$db_host" -p "$db_port" -U "${DB_USERNAME:-app}" -d "${DB_DATABASE:-app}" -tAc 'show server_version_num' 2> /dev/null | tr -d '[:space:]')"
  [ -n "$n" ] && [ "$n" -ge 160000 ]
}

redis_ok() { [ "$(redis-cli -h "$redis_host" -p "$redis_port" ping 2> /dev/null)" = "PONG" ]; }

hooks_ok() { [ "$(git config core.hooksPath)" = ".githooks" ]; }

check "php >= 8.4.1" php_ok
for ext in pdo_pgsql redis intl bcmath mbstring gd zip xmlreader iconv pcntl sodium fileinfo dom; do
  check "php extension $ext" php_ext "$ext"
done
check "gd with WebP" gd_webp
check "Argon2id password hashing" argon2id
check "composer >= 2.7" composer_ok
check "node >= 22" node_ok
check "npm" npm --version
check "git" git --version
check "postgres reachable at $db_host:$db_port" pg_up
check "postgres server >= 16" pg_version_ok
check "valkey or redis reachable at $redis_host:$redis_port" redis_ok
check "git hooks on (core.hooksPath is .githooks)" hooks_ok

if [ "$failed" -ne 0 ]; then
  echo "doctor: some checks failed"
  exit 1
fi
echo "doctor: all checks passed"

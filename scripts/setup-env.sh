#!/usr/bin/env bash
# Gets this environment ready. Safe to run any number of times.
# See docs/DEVELOPMENT.md §2.
#
#   docker mode: starts the containers in docker-compose.yml.
#   native mode: installs what is missing with apt (Debian or Ubuntu) and
#                starts the services without systemd.
#
# Set ENV_MODE=docker or ENV_MODE=native to force a mode.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

step() { echo "==> $*"; }
fail() {
  echo "setup-env: $*" >&2
  exit 1
}

step "git hooks: core.hooksPath = .githooks"
git config core.hooksPath .githooks

mode="$(bash scripts/run.sh)"
step "mode: $mode"

# ---------------------------------------------------------------- docker mode

setup_docker() {
  step "containers: docker compose up"
  docker compose up -d --build --wait || fail "docker compose up failed (check that every image source can be reached)"
  step "database app_test"
  if [ "$(docker compose exec -T postgres psql -U app -d app -tAc "select 1 from pg_database where datname = 'app_test'")" != "1" ]; then
    docker compose exec -T postgres psql -U app -d app -c "create database app_test owner app" > /dev/null
    echo "    created"
  else
    echo "    present"
  fi
}

# ---------------------------------------------------------------- native mode

SUDO=""
if [ "$(id -u)" != "0" ]; then
  command -v sudo > /dev/null 2>&1 || fail "native mode needs root or sudo"
  SUDO="sudo"
fi

as_postgres() {
  if [ "$(id -u)" = "0" ]; then
    runuser -u postgres -- "$@"
  else
    sudo -u postgres "$@"
  fi
}

apt_updated=0
apt_update() {
  if [ "$apt_updated" = "0" ]; then
    $SUDO apt-get update -qq || fail "cannot reach an apt package source (see the apt-get output above)"
    apt_updated=1
  fi
}

apt_install() { # apt_install <package...>: installs only the packages that are missing
  local missing=() p
  for p in "$@"; do
    dpkg -s "$p" > /dev/null 2>&1 || missing+=("$p")
  done
  [ "${#missing[@]}" -eq 0 ] && return 0
  apt_update
  echo "    installing: ${missing[*]}"
  DEBIAN_FRONTEND=noninteractive $SUDO apt-get install -y -qq --no-install-recommends "${missing[@]}" > /dev/null ||
    fail "apt-get install failed for: ${missing[*]}"
}

fetch() { # fetch <url> <file>
  curl -fsSL --retry 3 "$1" -o "$2" || fail "cannot reach $1"
}

apt_candidate() { # apt_candidate <package>: the version apt would install, or nothing
  apt-cache policy "$1" 2> /dev/null | awk '/Candidate:/ && $2 != "(none)" {print $2}'
}

os_id="$(. /etc/os-release && echo "${ID:-}")"
os_codename="$(. /etc/os-release && echo "${VERSION_CODENAME:-}")"

version_at_least() { # version_at_least <have> <want>
  [ -n "$1" ] && [ "$(printf '%s\n%s\n' "$2" "$1" | sort -V | sed -n 1p)" = "$2" ]
}

native_php() {
  step "PHP 8.4"
  if [ -z "$(apt_candidate php8.4-cli)" ]; then
    apt_install ca-certificates curl gnupg lsb-release
    case "$os_id" in
      ubuntu)
        apt_install software-properties-common
        echo "    adding ppa:ondrej/php"
        $SUDO add-apt-repository -y ppa:ondrej/php > /dev/null || fail "cannot reach ppa:ondrej/php"
        ;;
      debian)
        echo "    adding packages.sury.org/php"
        fetch https://packages.sury.org/php/apt.gpg /tmp/sury-php.gpg
        $SUDO install -m 0644 /tmp/sury-php.gpg /usr/share/keyrings/sury-php.gpg
        echo "deb [signed-by=/usr/share/keyrings/sury-php.gpg] https://packages.sury.org/php/ $os_codename main" |
          $SUDO tee /etc/apt/sources.list.d/sury-php.list > /dev/null
        ;;
      *) fail "native mode supports Debian and Ubuntu only (found '$os_id')" ;;
    esac
    apt_updated=0
  fi
  local pkgs=() e
  for e in cli pgsql redis intl bcmath mbstring gd zip xml curl; do pkgs+=("php8.4-$e"); done
  apt_install "${pkgs[@]}"
  if [ "$(readlink -f "$(command -v php)")" != "/usr/bin/php8.4" ]; then
    $SUDO update-alternatives --set php /usr/bin/php8.4 > /dev/null
    echo "    php now points to php8.4"
  fi
}

native_composer() {
  step "Composer 2.7+"
  local v=""
  if command -v composer > /dev/null 2>&1; then
    v="$(COMPOSER_ALLOW_SUPERUSER=1 composer --version --no-ansi 2> /dev/null | grep -oE 'Composer version [0-9]+\.[0-9]+\.[0-9]+' | awk '{print $3}' || true)"
  fi
  if version_at_least "$v" "2.7.0"; then
    echo "    present ($v)"
    return 0
  fi
  local tmp
  tmp="$(mktemp -d)"
  fetch https://composer.github.io/installer.sig "$tmp/installer.sig"
  fetch https://getcomposer.org/installer "$tmp/composer-setup.php"
  if [ "$(php -r "echo hash_file('sha384', '$tmp/composer-setup.php');")" != "$(tr -d '[:space:]' < "$tmp/installer.sig")" ]; then
    rm -rf "$tmp"
    fail "the Composer installer checksum does not match"
  fi
  $SUDO php "$tmp/composer-setup.php" --quiet --install-dir=/usr/local/bin --filename=composer || fail "cannot install Composer"
  rm -rf "$tmp"
  echo "    installed"
}

native_node() {
  step "Node 22"
  local v=""
  command -v node > /dev/null 2>&1 && v="$(node -v | tr -d 'v')"
  if version_at_least "$v" "22.0.0"; then
    echo "    present ($v)"
    return 0
  fi
  apt_install ca-certificates curl gnupg
  fetch https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key /tmp/nodesource.key
  $SUDO gpg --dearmor --yes -o /usr/share/keyrings/nodesource.gpg /tmp/nodesource.key
  echo "deb [signed-by=/usr/share/keyrings/nodesource.gpg] https://deb.nodesource.com/node_22.x nodistro main" |
    $SUDO tee /etc/apt/sources.list.d/nodesource.list > /dev/null
  apt_updated=0
  apt_install nodejs
}

native_postgres() {
  step "PostgreSQL 17"
  if [ ! -x /usr/lib/postgresql/17/bin/postgres ]; then
    if [ -z "$(apt_candidate postgresql-17)" ]; then
      apt_install ca-certificates curl gnupg
      echo "    adding apt.postgresql.org"
      fetch https://www.postgresql.org/media/keys/ACCC4CF8.asc /tmp/pgdg.asc
      $SUDO gpg --dearmor --yes -o /usr/share/keyrings/pgdg.gpg /tmp/pgdg.asc
      echo "deb [signed-by=/usr/share/keyrings/pgdg.gpg] https://apt.postgresql.org/pub/repos/apt $os_codename-pgdg main" |
        $SUDO tee /etc/apt/sources.list.d/pgdg.list > /dev/null
      apt_updated=0
    fi
    apt_update
    if [ -n "$(apt_candidate postgresql-17)" ]; then
      apt_install postgresql-17 postgresql-client-17
    else
      echo "    postgresql-17 has no package here; using 16 (record this in PROGRESS.md)"
    fi
  fi

  local want=17
  [ -x /usr/lib/postgresql/17/bin/postgres ] || want=16
  [ -x "/usr/lib/postgresql/$want/bin/postgres" ] || apt_install "postgresql-$want"
  [ -d "/etc/postgresql/$want/main" ] || $SUDO pg_createcluster "$want" main > /dev/null

  # The chosen cluster must own port 5432. Move any other cluster off it.
  local ver cluster port status
  while read -r ver cluster port status _; do
    if [ "$ver" != "$want" ] && [ "$port" = "5432" ]; then
      [ "$status" = "online" ] && $SUDO pg_ctlcluster "$ver" "$cluster" stop
      $SUDO pg_conftool "$ver" "$cluster" set port 5440 > /dev/null
      echo "    moved cluster $ver/$cluster to port 5440"
    fi
  done < <(pg_lsclusters --no-header)
  if [ "$(pg_conftool -s "$want" main show port)" != "5432" ]; then
    $SUDO pg_ctlcluster "$want" main stop > /dev/null 2>&1 || true
    $SUDO pg_conftool "$want" main set port 5432 > /dev/null
  fi
  if ! pg_lsclusters --no-header | awk -v v="$want" '$1 == v && $2 == "main" && $4 == "online" {f=1} END {exit !f}'; then
    $SUDO pg_ctlcluster "$want" main start || fail "cannot start PostgreSQL $want"
    echo "    started $want/main"
  else
    echo "    running ($want/main)"
  fi
}

native_valkey() {
  step "Valkey 8 (or Redis 7)"
  local server=""
  local cand
  cand="$(apt_candidate valkey-server)"
  if command -v valkey-server > /dev/null 2>&1; then
    server="valkey-server"
  elif version_at_least "${cand%%[+~-]*}" "8.0.0"; then
    apt_install valkey-server
    server="valkey-server"
  else
    echo "    valkey-server 8 has no package here (candidate: ${cand:-none}); using redis-server 7"
    apt_install redis-server
    server="redis-server"
  fi
  if [ "$(redis-cli ping 2> /dev/null)" = "PONG" ]; then
    echo "    running ($server)"
  else
    $SUDO "$server" --daemonize yes --bind 127.0.0.1 --port 6379 > /dev/null || fail "cannot start $server"
    local i
    for i in 1 2 3 4 5 6 7 8 9 10; do
      [ "$(redis-cli ping 2> /dev/null)" = "PONG" ] && break
      sleep 0.5
    done
    echo "    started ($server)"
  fi
}

native_database() {
  step "role app and databases app, app_test"
  if [ "$(as_postgres psql -tAc "select 1 from pg_roles where rolname = 'app'")" != "1" ]; then
    as_postgres psql -q -c "create role app login createdb password 'secret'"
    echo "    created role app"
  fi
  local db
  for db in app app_test; do
    if [ "$(as_postgres psql -tAc "select 1 from pg_database where datname = '$db'")" != "1" ]; then
      as_postgres psql -q -c "create database $db owner app"
      echo "    created database $db"
    fi
  done
  echo "    ready"
}

native_github_dists() {
  # Some packages (phpstan/phpstan) publish only a GitHub zipball and no git
  # source. Where the zipball URL is refused but git can still read the public
  # repository, build the same zip from the locked commit with git archive and
  # put it in Composer's download cache, so composer install uses it.
  [ -f composer.lock ] || return 0
  step "GitHub dist-only packages in Composer's cache"
  local cache_dir lines name url owner repo ref file tmp
  cache_dir="$(cd / && COMPOSER_ALLOW_SUPERUSER=1 composer config --global cache-files-dir)"
  lines="$(php -r '
    $lock = json_decode(file_get_contents("composer.lock"), true);
    foreach (array_merge($lock["packages"] ?? [], $lock["packages-dev"] ?? []) as $p) {
        $url = $p["dist"]["url"] ?? "";
        if (($p["source"]["url"] ?? "") === "" && preg_match("#^https://api\.github\.com/repos/([^/]+)/([^/]+)/zipball/([0-9a-f]{40})$#", $url, $m)) {
            echo $p["name"], " ", $url, " ", $m[1], " ", $m[2], " ", $m[3], " ", sha1($url), "\n";
        }
    }')"
  [ -n "$lines" ] || { echo "    none"; return 0; }
  while read -r name url owner repo ref file; do
    file="$cache_dir/$name/$file.zip"
    if [ -s "$file" ]; then
      echo "    $name: cached"
      continue
    fi
    if curl -fsS -o /dev/null -r 0-0 "$url" 2> /dev/null; then
      echo "    $name: zipball reachable, composer downloads it"
      continue
    fi
    tmp="$(mktemp -d)"
    git init -q --bare "$tmp/repo"
    git -C "$tmp/repo" fetch -q --depth 1 "https://github.com/$owner/$repo" "$ref" \
      || { rm -rf "$tmp"; fail "cannot fetch $name ($ref) from github.com/$owner/$repo with git"; }
    mkdir -p "$(dirname "$file")"
    git -C "$tmp/repo" archive --format=zip --prefix="$owner-$repo-${ref:0:7}/" -o "$file" "$ref"
    rm -rf "$tmp"
    echo "    $name: built from git at ${ref:0:7}"
  done <<< "$lines"
}

setup_native() {
  command -v apt-get > /dev/null 2>&1 || fail "native mode needs apt (Debian or Ubuntu)"
  apt_install ca-certificates curl git unzip rsync
  native_php
  native_composer
  native_github_dists
  native_node
  native_postgres
  native_valkey
  native_database
}

# ---------------------------------------------------------------- both modes

if [ "$mode" = "docker" ]; then
  setup_docker
else
  setup_native
fi

run() { bash scripts/run.sh "$@"; }

# .env before composer install: package:discover boots the app, and with no
# .env it boots as production and the production config check refuses it.
if [ -f .env.example ] && [ ! -f .env ]; then
  step ".env from .env.example"
  cp .env.example .env
fi
if [ -f composer.json ] && [ ! -d vendor ]; then
  step "composer install"
  run composer install --no-interaction --no-progress || fail "composer install failed (check that Packagist can be reached)"
fi
if [ -f package.json ] && [ ! -d node_modules ]; then
  step "npm ci"
  run npm ci --no-audit --no-fund || fail "npm ci failed (check that the npm registry can be reached)"
fi
# APP_KEY: generated once when .env has it empty; an existing value is never replaced.
if [ -f .env ] && grep -qE '^APP_KEY=[[:space:]]*$' .env; then
  step "APP_KEY in .env"
  run php artisan key:generate --ansi
fi
# HASH_KEY: generated once when .env has it empty; an existing value is never
# replaced. .env.testing keeps the fixed test key from .env.testing.example.
if [ -f .env ] && grep -qE '^HASH_KEY=[[:space:]]*$' .env; then
  step "HASH_KEY in .env"
  hash_key="$(run php -r 'echo "base64:".base64_encode(random_bytes(32));')"
  case "$hash_key" in
    base64:?*) ;;
    *) fail "could not generate HASH_KEY" ;;
  esac
  sed -i -E "s|^HASH_KEY=[[:space:]]*$|HASH_KEY=${hash_key}|" .env
  echo "    generated"
fi
if [ -f .env.testing.example ] && [ ! -f .env.testing ]; then
  step ".env.testing from .env.testing.example"
  cp .env.testing.example .env.testing
  run php artisan key:generate --env=testing --ansi
fi

step "doctor"
run bash scripts/doctor.sh
step "done (mode: $mode)"

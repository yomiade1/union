#!/usr/bin/env bash
# Runs a command where PHP lives: in the app container when Docker is in use,
# directly in this workspace otherwise. See docs/DEVELOPMENT.md §2.
#
# Usage:
#   scripts/run.sh <command> [args...]   run the command
#   scripts/run.sh                       print the mode (docker or native)
#
# Set ENV_MODE=docker or ENV_MODE=native to force a mode.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

is_windows() {
  case "$(uname -s)" in
    MINGW* | MSYS*) return 0 ;;
    *) return 1 ;;
  esac
}

docker_ready() {
  command -v docker > /dev/null 2>&1 &&
    docker compose version > /dev/null 2>&1 &&
    docker info > /dev/null 2>&1
}

mode="${ENV_MODE:-}"
if [ -z "$mode" ]; then
  if is_windows; then
    mode="docker"
  elif [ -f docker-compose.yml ] && docker_ready; then
    mode="docker"
  else
    mode="native"
  fi
fi

case "$mode" in
  docker | native) ;;
  *)
    echo "ENV_MODE must be docker or native, not '$mode'" >&2
    exit 1
    ;;
esac

if [ "$mode" = "docker" ] && ! docker_ready; then
  echo "Start Docker Desktop, then run this again" >&2
  exit 1
fi

if [ "$#" -eq 0 ]; then
  echo "$mode"
  exit 0
fi

if [ "$mode" = "docker" ]; then
  if [ -z "$(docker compose ps --status running --quiet app 2> /dev/null)" ]; then
    echo "Run bash scripts/setup-env.sh first" >&2
    exit 1
  fi
  tty_flag=()
  [ -t 0 ] || tty_flag=(-T)
  MSYS_NO_PATHCONV=1 exec docker compose exec "${tty_flag[@]}" app "$@"
fi

# Native mode. Composer refuses plugins for root in a non-interactive shell;
# cloud workspaces run as root.
if [ "$(id -u)" = "0" ]; then
  export COMPOSER_ALLOW_SUPERUSER=1
fi
exec "$@"

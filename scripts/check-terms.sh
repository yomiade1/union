#!/usr/bin/env bash
# Checks rule 1 of the contributor rules: restricted terms must not appear in
# tracked files, file names, commit messages or the commit author name.
#
# The term lists live in the contributor rules file, between marker comments.
# This script holds no terms of its own.
#
# Usage:
#   scripts/check-terms.sh                  check every tracked file and file name
#   scripts/check-terms.sh --staged         check staged changes only (pre-commit hook)
#   scripts/check-terms.sh --message FILE   check one commit message (commit-msg hook)
#   scripts/check-terms.sh --range A..B     check the commit messages in a range
set -euo pipefail

root="$(git rev-parse --show-toplevel)"
cd "$root"

rules="AGENTS.md"
if [ ! -f "$rules" ]; then
  echo "check-terms: $rules not found" >&2
  exit 2
fi

block() { # block <name>: print the lines between the markers, without fences or blanks
  sed -n "/<!-- $1:start -->/,/<!-- $1:end -->/p" "$rules" | grep -v -e '^<!--' -e '^```' -e '^[[:space:]]*$' || true
}

loose="$(block restricted-terms | paste -sd'|' -)"
exact="$(block restricted-terms-exact | paste -sd'|' -)"
if [ -z "$loose" ] && [ -z "$exact" ]; then
  echo "check-terms: no terms configured"
  exit 0
fi

# Files allowed to contain the terms (listed in the rules file), and lock files,
# whose content is not ours to word.
skip=(':!*.lock' ':!package-lock.json')
while IFS= read -r f; do [ -n "$f" ] && skip+=(":!$f"); done <<< "$(block exempt-files)"

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# A sed script that deletes each allowed phrase (as a literal string).
block allowed-phrases | sed -e 's/[][\\/.*^$]/\\&/g' -e 's/.*/s\/&\/\/g/' > "$tmp/allow.sed"

# Candidates are collected as "location<TAB>text", one per line.
tab="$(printf '\t')"
: > "$tmp/cand"
mode="${1:-all}"
case "$mode" in
  --message)
    { grep -v '^#' "$2" || true; } | sed "s/^/commit message${tab}/" >> "$tmp/cand"
    ;;
  --range)
    git log --format='%h %s%n%b' "$2" | sed "s/^/commit message${tab}/" >> "$tmp/cand"
    ;;
  --staged)
    # The author and committer names are part of the commit too.
    printf 'commit author%s%s\n' "$tab" "$(git var GIT_AUTHOR_IDENT 2>/dev/null || true)" >> "$tmp/cand"
    printf 'commit committer%s%s\n' "$tab" "$(git var GIT_COMMITTER_IDENT 2>/dev/null || true)" >> "$tmp/cand"
    git diff --cached --name-only --diff-filter=ACMR -- . "${skip[@]}" | sed "s/.*/file name${tab}&/" >> "$tmp/cand"
    git diff --cached -U0 --diff-filter=ACMR -- . "${skip[@]}" |
      awk '/^\+\+\+ b\//{f=substr($0,7); next} /^\+/{print f "\t" substr($0,2)}' >> "$tmp/cand"
    ;;
  all)
    git ls-files -- . "${skip[@]}" | sed "s/.*/file name${tab}&/" >> "$tmp/cand"
    pattern="$loose"
    [ -n "$exact" ] && pattern="${pattern:+$pattern|}$exact"
    # git grep narrows the lines; the pass below applies case rules and allowed phrases.
    { git grep -n -I -i -E "$pattern" -- . "${skip[@]}" || true; } |
      sed -E "s/^([^:]*:[0-9]+):/\1${tab}/" >> "$tmp/cand"
    ;;
  *)
    echo "usage: check-terms.sh [--staged | --message FILE | --range A..B]" >&2
    exit 2
    ;;
esac

# Strip allowed phrases from the text part, then match. Line numbers tie the
# stripped text back to the original candidate.
cut -f2- "$tmp/cand" | sed -f "$tmp/allow.sed" > "$tmp/text"
: > "$tmp/hits"
if [ -n "$loose" ]; then { grep -n -i -E "$loose" "$tmp/text" || true; } | cut -d: -f1 >> "$tmp/hits"; fi
if [ -n "$exact" ]; then { grep -n -E "$exact" "$tmp/text" || true; } | cut -d: -f1 >> "$tmp/hits"; fi

if [ -s "$tmp/hits" ]; then
  sort -un "$tmp/hits" > "$tmp/lines"
  awk 'NR==FNR{want[$1]=1; next} (FNR in want){sub(/\t/, ": "); print "restricted term: " substr($0, 1, 240)}' "$tmp/lines" "$tmp/cand"
  echo "check-terms: $(wc -l < "$tmp/lines" | tr -d ' ') problem(s). Reword the text. Do not bypass this check." >&2
  exit 1
fi
echo "check-terms: ok"

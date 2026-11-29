# Progress

Updated in the same commit as each slice. Status values: `todo`, `in_progress`, `blocked`, `done`. "Ran in" is `local` or `cloud`. Test count is the total from Pest's summary after the slice.

## Handover

Keep this current. It is the first thing the next session reads.

```
Branch: y/gallant-einstein-f3ppcv (milestone/m1 work)
Next: S1.05 Module system
State: S1.04 done. composer check is green (18 tests).
  .github/workflows/ci.yml is written but has never run (first run is the M1 pull request, S1.17).
  modules/ exists with a .gitkeep so phpstan accepts the path; S1.05 fills it.
Notes: S1.01 ran in native mode only; docker mode is written but not yet run.
  composer platform php is 8.4.1, not 8.4.0 (see S1.01 notes).
  Cloud: setup-env builds the phpstan/phpstan zip from git into Composer's cache (Environment notes).
```

## M1 Foundation — status: approved, in progress

| Slice | Status | Date | Ran in | Tests | Notes |
|---|---|---|---|---|---|
| S1.01 Environment and repo bootstrap | done | 2026-11-29 | cloud | 2 | Native mode run; docker mode not run yet. composer `config.platform.php` set to 8.4.1 (and doctor checks >= 8.4.1): Symfony 8.1+ needs PHP >= 8.4.1, so 8.4.0 locked Symfony 8.0 with 14 security advisories. Removed from the skeleton: `laravel/pao` (output reformatter for coding assistants, rule 1), `.github/` (skeleton's own workflows; CI is S1.04), `.styleci.yml`, `CHANGELOG.md`, and two tool folder lines in `.gitignore`. `public/robots.txt` field written as `User-Agent` so the terms check passes. `package-lock.json` created with `npm install` so `npm ci` works on a fresh clone. |
| S1.02 Environment files and composer scripts | done | 2026-11-29 | cloud | 8 | `.env.example` mirrors DEPLOYMENT.md §5 plus the MAIL_* local values; `.env.testing.example` with a fixed, plainly fake test `HASH_KEY`. Cache, Redis and session prefixes fixed to `app-cache-`, `app-database-`, `app-session`. `config/hashing.php` published (argon2id), `config/platform.php` added. Removed skeleton packages not on the allowlist: `laravel/tinker`, `laravel/pail` (composer) and `@laravel/multiplex` (npm, used only by the old `artisan dev` script), plus the sqlite `post-create-project-cmd` and `post-root-package-install` scripts. `composer dev` no longer tails logs with pail; `LOG_CHANNEL=stderr` shows them in the server output. The users migration `user_agent` column is left for S1.10. |
| S1.03 Quality gates | done | 2026-11-29 | cloud | 18 | Pest 4.7.8, pest-plugin-laravel 4.1.0, larastan 3.15.0 with phpstan 2.3.7 (installed with `-W`). composer.json and composer.lock are normal Packagist entries. phpstan level 8 found one skeleton error: `config/filesystems.php` passed `env()` (bool\|string) to `rtrim`; now cast to string. No ignores, no baseline. Added `modules/.gitkeep`. `tests/Pest.php` limits the `App\` and `Modules\` PSR-4 prefixes to non-vendor folders, so a source-installed package that ships its own `App\` folder (laravel/pint) is not scanned by the arch tests; project files are still checked (a file without strict types under `app/` still fails). `scripts/setup-env.sh` (native mode) gained a step for GitHub dist-only packages (see Environment notes). |
| S1.04 Hosted CI (runs on request) and supply-chain checks | done | 2026-11-29 | cloud | 18 | `ci.yml` with jobs `php`, `assets`, `secrets`, `terms`, each behind the ADR-019 condition. Actions pinned to commit SHAs looked up with `git ls-remote` (peeled commit for annotated tags): actions/checkout v6.1.0, shivammathur/setup-php 2.40.0, actions/cache v5.1.0, actions/setup-node v6.5.0, gitleaks/gitleaks-action v2.3.9. Postgres service runs as user `app` / `secret` with database `app_test`, matching `.env.testing.example` (the image superuser can create the parallel test databases). YAML parsed with python3 yaml. Not run on GitHub yet. Local `composer audit --locked`: no advisories; `npm audit --omit=dev --audit-level=high`: 0 vulnerabilities. CODEOWNERS names the repository owner as placeholder. |
| S1.05 Module system | todo | | | | |
| S1.06 Core value objects and log masking | todo | | | | |
| S1.07 Audit log | todo | | | | |
| S1.08 Settings registry and brand settings | todo | | | | |
| S1.09 Security baseline | todo | | | | |
| S1.10 Staff identity | todo | | | | |
| S1.11 Admin panel shell | todo | | | | |
| S1.12 Design tokens, theme, icons, components, budgets | todo | | | | |
| S1.13 Localisation | todo | | | | |
| S1.14 Health, heartbeats, error groups, Horizon | todo | | | | |
| S1.15 Installer wizard | todo | | | | |
| S1.16 Production image and Coolify files | todo | | | | |
| S1.17 Milestone close | todo | | | | |

## M2 to M10

Not planned yet. Each gets its table here when its plan is written.

## Hosted CI runs

| Date | Trigger | Result | Notes |
|---|---|---|---|

## Blockers

None.

## Environment notes

Record here anything installed or configured to make an environment work (versions, services, workarounds), so the next session does not repeat it. Keep the two columns apart: what is true in one is often not true in the other.

| Topic | Local (Windows, Docker) | Cloud workspace |
|---|---|---|
| Resolved package versions | | Laravel 13.44.1. Dry runs: filament/filament 5.12.1, livewire/livewire 4.4.10, laravel/horizon 5.52.0, laravel/pennant 1.28.0, spatie/laravel-permission 8.5.1 (resolve as written); pestphp/pest 4.7.8, pestphp/pest-plugin-laravel 4.1.0, larastan/larastan 3.15.0, phpstan/phpstan 2.3.7 (resolve only with `-W`: the skeleton's root `phpunit/phpunit ^12.5.12` blocks Pest 5, and phpunit drops 12.5.45 to 12.5.33) |
| Services and versions | | Ubuntu 24.04. PHP 8.4.28 (ppa:ondrej/php), Composer 2.8.12 (preinstalled), Node 22.23.5 (preinstalled), PostgreSQL 17.12 (apt.postgresql.org) on 5432, redis-server 7.0.15 on 6379 (Ubuntu's valkey-server is 7.2, so not used) |
| Workarounds | Not yet run locally. Expected: none for phpstan, because zipball downloads work there; the setup-env dist-cache step runs in native mode only and skips reachable zipballs. | The workspace ships PostgreSQL 16 on 5432; setup-env moves that cluster to port 5440 (stopped) and runs 17/main on 5432. php8.4 has no sqlite driver; nothing needs it. Workspace runs as root: `scripts/run.sh` sets `COMPOSER_ALLOW_SUPERUSER=1` in native mode. GitHub API zipballs are refused (403), so composer installs every package from git source. `phpstan/phpstan` has no git source (its composer.json blanks `source`, so a `vcs` repository entry does not help either), so `setup-env.sh` native mode fetches the locked commit with `git fetch --depth 1` and writes `git archive` output to Composer's files cache under the key Composer uses for that zipball URL; composer install then loads it from cache. The step skips packages already cached or whose zipball is reachable. Source installs bring whole package trees: `vendor/laravel/pint/app` registers a second `App\` folder; `tests/Pest.php` drops vendor folders from the `App\`/`Modules\` prefixes so the arch tests scan project code only. Composer prints an ambiguous-class warning for `App\Providers\AppServiceProvider` for the same reason; the project file wins. |

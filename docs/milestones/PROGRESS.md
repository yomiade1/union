# Progress

Updated in the same commit as each slice. Status values: `todo`, `in_progress`, `blocked`, `done`. "Ran in" is `local` or `cloud`. Test count is the total from Pest's summary after the slice.

## Handover

Keep this current. It is the first thing the next session reads.

```
Branch: y/gallant-einstein-f3ppcv (milestone/m1 work)
Next: S1.03 Quality gates
State: clean, tests green (8 tests), migrations run on pgsql
Notes: S1.01 ran in native mode only; docker mode is written but not yet run.
  composer platform php is 8.4.1, not 8.4.0 (see S1.01 notes).
  Pest needs -W (as S1.03 step 1 already says): resolves to Pest 4.7.8.
  phpunit.xml still forces sqlite :memory:; S1.03 step 4 moves it to .env.testing (pgsql).
  tests/Feature/EnvironmentConfigTest.php is PHPUnit style; convert it to Pest in S1.03.
```

## M1 Foundation — status: approved, in progress

| Slice | Status | Date | Ran in | Tests | Notes |
|---|---|---|---|---|---|
| S1.01 Environment and repo bootstrap | done | 2026-11-29 | cloud | 2 | Native mode run; docker mode not run yet. composer `config.platform.php` set to 8.4.1 (and doctor checks >= 8.4.1): Symfony 8.1+ needs PHP >= 8.4.1, so 8.4.0 locked Symfony 8.0 with 14 security advisories. Removed from the skeleton: `laravel/pao` (output reformatter for coding assistants, rule 1), `.github/` (skeleton's own workflows; CI is S1.04), `.styleci.yml`, `CHANGELOG.md`, and two tool folder lines in `.gitignore`. `public/robots.txt` field written as `User-Agent` so the terms check passes. `package-lock.json` created with `npm install` so `npm ci` works on a fresh clone. |
| S1.02 Environment files and composer scripts | done | 2026-11-29 | cloud | 8 | `.env.example` mirrors DEPLOYMENT.md §5 plus the MAIL_* local values; `.env.testing.example` with a fixed, plainly fake test `HASH_KEY`. Cache, Redis and session prefixes fixed to `app-cache-`, `app-database-`, `app-session`. `config/hashing.php` published (argon2id), `config/platform.php` added. Removed skeleton packages not on the allowlist: `laravel/tinker`, `laravel/pail` (composer) and `@laravel/multiplex` (npm, used only by the old `artisan dev` script), plus the sqlite `post-create-project-cmd` and `post-root-package-install` scripts. `composer dev` no longer tails logs with pail; `LOG_CHANNEL=stderr` shows them in the server output. The users migration `user_agent` column is left for S1.10. |
| S1.03 Quality gates | todo | | | | |
| S1.04 Hosted CI (runs on request) and supply-chain checks | todo | | | | |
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
| Workarounds | | The workspace ships PostgreSQL 16 on 5432; setup-env moves that cluster to port 5440 (stopped) and runs 17/main on 5432. php8.4 has no sqlite driver; nothing needs it. Workspace runs as root: `scripts/run.sh` sets `COMPOSER_ALLOW_SUPERUSER=1` in native mode. |

# Progress

Updated in the same commit as each slice. Status values: `todo`, `in_progress`, `blocked`, `done`. "Ran in" is `local` or `cloud`. Test count is the total from Pest's summary after the slice.

## Handover

Keep this current. It is the first thing the next session reads.

```
Branch: y/gallant-einstein-f3ppcv (milestone/m1 work)
Next: S1.10 Staff identity
State: S1.09 done. composer check is green (168 tests).
  .github/workflows/ci.yml is written but has never run (first run is the M1 pull request, S1.17).
  Modules load from modules/<Name>/module.php; ModulesServiceProvider is first in bootstrap/providers.php.
  Audit: app(Modules\Core\Audit\Audit::class)->by($actor)->record(...) inside the change's transaction; it never fails open.
  Masking regexes and Mask::isSensitiveKey() live in App\Support\Security\Mask (S1.06); the audit log reuses them.
  The sensitive-key regex matches substrings (code, tin, pin; "setting" contains "tin"), so audit keys are `value`, `locked`, `key`, `scope_type`.
  Settings: read with setting($key, ?SettingScope) / brand() / public_settings(); write only with Modules\Core\Actions\UpdateSetting
    (actor: a User with the definition's permission, or 'installer' / 'system'). Users are refused until permissions exist (S1.10).
  settings.updated_by and setting_revisions.changed_by have no users FK yet (add with S1.10, like audit_logs.actor_id).
  Tests can swap setting definitions with $this->useSettingsModules('<fixture set>') (tests/Fixtures/modules/settings*).
  AppServiceProvider fails boot without a valid HASH_KEY in production and testing; the S1.16 image build must not boot as production without it.
  platform:sync calls settings:sync now, and permissions:sync once it exists (S1.10).
  Security: SecurityHeaders and throttle:web are appended to the web group (bootstrap/app.php). Aliases: `admin-ip`
    (AdminIpAllowlist, for the admin panel in S1.11) and `permissions-policy:camera=(self)`. Named limiters: web, staff-login
    (S1.10 sign-in must use it), install (S1.15), api, csp-report. Nonce: app(CspNonce::class)->value() or Vite::cspNonce().
  config/livewire.php holds only csp_safe => true until Livewire is installed (S1.11); Livewire merges its defaults.
  AppServiceProvider::boot calls DB::prohibitDestructiveCommands and Model statics: a test that boots it as production must reset them.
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
| S1.05 Module system | done | 2026-11-29 | cloud | 42 | As planned, plus: `App\Support\Modules\ModuleInUse` (named in the spec, not in the file list) and `App\Http\Middleware\EnsureModuleEnabled` on every module route, so a disabled module answers 404 even with cached routes (ARCHITECTURE.md §3 updated); the toggle tests use it. Manifest cache is written as `json_decode` of a string, because the php arch preset bans `var_export`. Event listener classes must exist (typed as class-string). `module:make` has `--path`, `--composer` and `--no-dump` so tests run in a temp folder; it also writes stubs for the other four locales, a provider and `.gitkeep` folders, and the `en` lang file holds the module label (so `<key>.module.label` resolves). phpstan excludes `modules/*/tests/*` (the plan excludes tests). Fixtures in `tests/Fixtures/modules/{valid,cycle,missing}`. Extra tests: `ModuleLoadingTest` (lang under module key, cache round trip), make refuses existing and non-Studly names, disabling a required module after its dependents. The registry treats an unreachable database like a fresh install (all enabled) so composer scripts work without a database. Removed `modules/.gitkeep`. |
| S1.06 Core value objects and log masking | done | 2026-11-29 | cloud | 65 | As planned. `multiplyBps` takes PHP's native `RoundingMode` (default `HalfAwayFromZero`, which is "half up"; PHP has no `HalfUp` case) and rounds with `bcround`. `allocate` takes integer ratios and gives remainder kobo one each to the first non-zero parts. `format()` reads group and decimal symbols from intl for the locale (app locale by default); grouping is done on the digit string, no floats. The masking regexes live on `App\Support\Security\Mask` (`SENSITIVE_KEY`, `PHONE`, `EMAIL`, `isSensitiveKey()`, `text()`), so S1.07 reuses them; phones and emails are masked in the message and in every string value of `context` and `extra`. `Hasher::assertKey()` runs in `AppServiceProvider::boot` in production and testing; the key accepts a `base64:` prefix. `setting()` returns its `$default` until S1.08. Log default: `stack` sends to `stderr` in production (JSON formatter), `daily` otherwise (`LOG_STACK` still overrides). |
| S1.07 Audit log | done | 2026-11-29 | cloud | 79 | As planned, plus: `subject_type` and `subject_id` are nullable text, and `Audit::recordFor($action, $subjectType, $subjectId, ...)` records subjects that are not models (module toggles use `module` / `<Name>`); `record()` keeps the planned signature. `Audit::by(User\|string)` returns a copy that records a given user or a system label (`system` when nobody is signed in, `user` for a user actor). Action names must match `module.subject.verb` or `record()` throws. IP and UA are taken only when the request has a route (not in console). The trigger also refuses TRUNCATE without the purge flag. Masking reuses `Mask::isSensitiveKey()`; `meta.sensitive` adds keys and is not stored. Canonical JSON: keys sorted at every level, unescaped unicode and slashes, zero fractions kept; `created_at` hashed as UTC with microseconds. `audit:verify` checks links from the second row on (the first may follow a purged row). `AuditVerifyCommand` is registered by `CoreServiceProvider`. `AuditEntry` refuses create, update and delete through Eloquent. Extra tests: user actor, subject, verify detects a changed row, bad action name. `ModuleRegistry` takes an optional `Audit` (falls back to the container) and writes the state and its entry in one transaction. DATA-MODEL.md audit row updated. |
| S1.08 Settings registry and brand settings | done | 2026-11-29 | cloud | 147 | As planned, plus: `SettingType::itemRules()` (list items are strings) and `isScalar()`; a value is `nullable` when the default is null, otherwise `required` (scalars) or `present`. Phone is E.164 by regex until the phone utilities (M2). Secret type implies sensitive. Sensitive values stay encrypted in the cache and are decrypted on read. Before the settings table exists, reads return defaults uncached. Scope not allowed or lock on a non-lockable setting throws `InvalidArgumentException`. `UpdateSetting` audits `core.setting.updated` (`AuditAction::SETTING_UPDATED`) with subject `setting` / row id, before/after `{value, locked}`, meta `{key, scope_type, scope_id, version}`. `RevertSetting::handle($actor, $revisionId, ?SettingScope)` keeps the current lock and needs the scope below the platform. `settings:sync` also fails when a default breaks its own rules. Core manifest gains permissions `core.settings.manage`, `core.brand.manage`, `core.system.manage` and `settings`. `brand('logo_dark')` falls back to `brand.logo`. `public_settings()` helper. Labels in `core.settings.*` (en). `welcome.blade.php` title now `brand('name')` (was `config('app.name')`). Extra tests: actor refused, cache per scope, sync from platform:sync, logo fallback, public settings, manifest settings class. |
| S1.09 Security baseline | done | 2026-11-29 | cloud | 168 | As planned, plus: `App\Http\Middleware\PermissionsPolicy` (alias `permissions-policy`, not in the file list) puts route directives on a request attribute that SecurityHeaders reads. `TRUSTED_PROXIES` read as `config('app.trusted_proxies')` and applied with `TrustProxies::at()` in SecurityServiceProvider (`config/platform.php` keys are pinned by an S1.02 test). SecurityHeaders is in the web group, not global, so API responses carry no CSP. When the Vite dev server is running (never in production) its origin is added to style, font, img and connect sources. `/csp-report` logs `csp.violation` with selected fields and URLs without query strings; 413 over 10 KB (Content-Length or body). Limiter responses: 429 with `Retry-After` and `core.errors.too_many_tries` (wait in whole minutes), JSON when the request expects it; limiter keys hash the email and token. Boot checks (debug, APP_KEY) run before any static is set. Session defaults: encrypt on, lifetime 720, secure in production, http_only and same_site fixed. `SettingsRegistry` now captures the boot-time `ModuleRegistry` (a test that swaps the module registry no longer drops Core settings). Livewire is not installed yet, so `csp_safe` is set ahead of S1.11. Extra tests: own nonce per request, route widens Permissions-Policy, missing APP_KEY or HASH_KEY fails boot, strict models outside production. |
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

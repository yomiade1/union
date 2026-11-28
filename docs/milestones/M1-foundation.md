# M1 — Foundation

**Goal:** a secure, deployable, configurable skeleton that every later milestone builds on. No member features yet.

**Covers:** PLT-01–06, CFG-01, CFG-02, CFG-05 (staff part), CFG-08.
**Dates:** 2 Nov – 13 Nov 2026.
**Assumes:** the defaults for open questions in [DECISIONS.md](../DECISIONS.md) (Filament 5 for panels, Nigeria only).

Follow the execution protocol in [README.md](README.md) for every slice. Do the slices in order. Do not start a slice until the previous one is committed and recorded in [PROGRESS.md](PROGRESS.md).

## Slice list

| ID | Slice | Depends on |
|---|---|---|
| S1.01 | Environment doctor and repo bootstrap | — |
| S1.02 | Local services and environment files | S1.01 |
| S1.03 | Quality gates: Pint, Larastan, Pest, architecture tests | S1.02 |
| S1.04 | CI and supply-chain checks | S1.03 |
| S1.05 | Module system | S1.03 |
| S1.06 | Core value objects: Money, Hasher, Mask, log masking | S1.05 |
| S1.07 | Audit log (append-only, hash-chained) | S1.06 |
| S1.08 | Settings registry | S1.07 |
| S1.09 | Security baseline: headers, CSP, rate limits, production guards | S1.08 |
| S1.10 | Staff identity: users, roles, permissions, MFA | S1.09 |
| S1.11 | Admin panel shell, settings pages, modules, audit viewer, flags, maintenance | S1.10 |
| S1.12 | Design tokens, theme compiler, icons, UI components, gallery, budgets | S1.11 |
| S1.13 | Localisation with database overrides | S1.12 |
| S1.14 | Health, heartbeats, error groups, Horizon | S1.13 |
| S1.15 | Installer wizard | S1.14 |
| S1.16 | Production image and Coolify files | S1.15 |
| S1.17 | Milestone close: regression, docs, tag | S1.16 |

---

## S1.01 Environment doctor and repo bootstrap

**Goal:** a Laravel 13 app in the repo root, without losing the docs.

**Create:** `scripts/doctor.sh`, Laravel skeleton files, `.editorconfig`, `.gitattributes`.

**Steps**
1. Write `scripts/doctor.sh` (bash, `set -euo pipefail`). It prints a pass/fail line per check and exits 1 if any fail:
   - `php` ≥ 8.4.0 (`php -r 'exit(version_compare(PHP_VERSION,"8.4.0")>=0?0:1);'`)
   - PHP extensions: `pdo_pgsql`, `redis`, `intl`, `bcmath`, `mbstring`, `gd` (with WebP: `php -r 'exit(function_exists("imagewebp")?0:1);'`), `zip`, `pcntl`, `sodium`
   - Argon2id: `php -r 'exit(defined("PASSWORD_ARGON2ID")?0:1);'`
   - `composer` ≥ 2.7, `node` ≥ 22, `npm`
   - Postgres reachable (`pg_isready -h ${DB_HOST:-127.0.0.1}`), server version ≥ 16
   - Valkey or Redis reachable (`redis-cli -h ${REDIS_HOST:-127.0.0.1} ping` → `PONG`)
2. If PHP 8.4 is missing on Ubuntu/Debian, install it: `add-apt-repository ppa:ondrej/php -y && apt-get update && apt-get install -y php8.4-cli php8.4-pgsql php8.4-redis php8.4-intl php8.4-bcmath php8.4-mbstring php8.4-gd php8.4-zip php8.4-xml php8.4-curl php8.4-sqlite3` and `update-alternatives --set php /usr/bin/php8.4`. If Postgres or Valkey is missing and Docker is not available, install `postgresql` and `redis-server` with apt and start them. Record what you installed in the PR body.
3. Create the app in a temp folder and move it in, never overwriting existing files:
   ```bash
   composer create-project laravel/laravel:^13.0 /tmp/skeleton --no-interaction
   rsync -a --ignore-existing /tmp/skeleton/ ./
   rm -rf /tmp/skeleton
   ```
   Then make sure `README.md`, `AGENTS.md`, `CLAUDE.md`, `DESIGN.md`, `ui-copy.md` and `docs/` are unchanged (`git diff --stat` shows no changes to them).
4. Delete the skeleton's `README.md` content only if it overwrote ours (it should not, because of `--ignore-existing`).
5. `.editorconfig`: UTF-8, LF, 4 spaces (2 for `*.{js,json,yml,yaml,css}`), trim trailing whitespace, final newline.
6. `.gitattributes`: `* text=auto eol=lf`, `*.blade.php diff=html`, export-ignore for `tests`, `docs`, `.github`.
7. In `composer.json`: `"require": {"php": "^8.4"}` and `"config": {"platform": {"php": "8.4.0"}, "sort-packages": true, "optimize-autoloader": true}`.
8. **Compatibility check** for every package M1 installs, before any other work:
   ```bash
   composer require --dry-run filament/filament:"^5.7.6" laravel/horizon laravel/pennant spatie/laravel-permission
   composer require --dev --dry-run pestphp/pest pestphp/pest-plugin-laravel larastan/larastan
   ```
   Both must resolve. If any package does not support Laravel 13 or PHP 8.4, **stop** (blocker): do not downgrade Laravel or PHP and do not swap packages without a decision record. Record the resolved versions in PROGRESS.md environment notes.

**Tests:** none new. The skeleton's tests must pass.

**Verify**
```bash
bash scripts/doctor.sh                # all lines PASS
php artisan --version                 # Laravel Framework 13.x
# both dry-run commands in step 8 resolve without conflicts
git diff --stat -- docs README.md AGENTS.md CLAUDE.md DESIGN.md ui-copy.md   # empty
```

**Commit:** `chore(core): bootstrap Laravel 13 app and environment doctor [S1.01]`

---

## S1.02 Local services and environment files

**Create:** `docker-compose.yml`, `.env.example`, `.env.testing.example`, composer scripts.

**Steps**
1. `docker-compose.yml` services (local only): `postgres` (`postgres:17`, db `solida`, user `solida`, password `secret`, port 5432, volume), `valkey` (`valkey/valkey:8`, port 6379), `mailpit` (`axllent/mailpit`, ports 1025/8025). No app container; run PHP on the host.
2. `.env.example`: exactly the variables in [DEPLOYMENT.md](../DEPLOYMENT.md) §5, plus local values (`APP_ENV=local`, `DB_HOST=127.0.0.1`, `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, `INSTALL_TOKEN=` empty, `HASH_KEY=` empty). No other business settings.
3. `.env.testing.example`: `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `DB_DATABASE=solida_test`, `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=array`, `MAIL_MAILER=array`, `HASH_KEY=base64:` plus a fixed test key, `BCRYPT_ROUNDS` not used.
4. `config/database.php`: default connection `pgsql`. Keep `sqlite` config but nothing uses it.
5. `config/hashing.php`: `'driver' => 'argon2id'`.
6. Add `config/platform.php` with `'hash_key' => env('HASH_KEY')`, `'install_token' => env('INSTALL_TOKEN')`. Code reads these through `config()`, never `env()`.
7. composer scripts:
   ```json
   "setup": ["@php -r \"file_exists('.env') || copy('.env.example', '.env');\"", "@php artisan key:generate --ansi", "@php artisan migrate --seed --ansi"],
   "dev": ["Composer\\Config::disableProcessTimeout", "npx concurrently -c \"#93c5fd,#c4b5fd,#fdba74\" \"php artisan serve\" \"php artisan queue:listen --tries=1\" \"npm run dev\" --names=server,queue,vite"],
   "fix": ["vendor/bin/pint"]
   ```
   (`check` is added in S1.03.)

**Verify**
```bash
docker compose up -d || echo "no docker: native services must be running"
cp .env.example .env && php artisan key:generate
php artisan migrate        # succeeds on pgsql
php artisan test           # passes
```

**Commit:** `chore(core): local services, env files and composer scripts [S1.02]`

---

## S1.03 Quality gates

**Create:** `pint.json`, `phpstan.neon`, `tests/Pest.php`, `tests/Arch/ArchTest.php`, `tests/TestCase.php` changes, `phpunit.xml` changes.

**Steps**
1. Install: `composer require --dev pestphp/pest pestphp/pest-plugin-laravel larastan/larastan --with-all-dependencies`, then `vendor/bin/pest --init`. Convert the skeleton's example tests to Pest.
2. `pint.json`:
   ```json
   {"preset": "laravel", "rules": {"declare_strict_types": true, "final_class": true, "strict_comparison": true, "fully_qualified_strict_types": true, "global_namespace_import": {"import_classes": true}}}
   ```
   Run `vendor/bin/pint` once so all files comply. Exclude `final_class` for `app/Models/User.php` only if a parent package requires extending it (document why in a comment).
3. `phpstan.neon`: include `vendor/larastan/larastan/extension.neon`, `level: 8`, paths `app`, `modules`, `config`, `database`, `routes`, `tests` excluded. No baseline file. Unused ignores are errors (`reportUnmatchedIgnoredErrors: true`).
4. `phpunit.xml`: use `.env.testing` values (pgsql, `solida_test`). Testsuites: `Arch` (`tests/Arch`), `Unit` (`tests/Unit`, `modules/*/tests/Unit`), `Feature` (`tests/Feature`, `modules/*/tests/Feature`).
5. `tests/Pest.php`: `pest()->extend(Tests\TestCase::class)->use(Illuminate\Foundation\Testing\LazilyRefreshDatabase::class)->in('Feature', '../modules/*/tests/Feature');` and for Unit `->in('Unit', '../modules/*/tests/Unit')`.
6. `tests/TestCase.php`: in `setUp()`, call `Model::shouldBeStrict()`; add helper `assertQueryCountBelow(int $max, Closure $fn)` that counts queries with `DB::listen` and fails with the list of queries if over.
7. `tests/Arch/ArchTest.php` (these grow in later slices):
   ```php
   arch()->preset()->php();
   arch()->preset()->security();
   arch('strict types')->expect(['App', 'Modules'])->toUseStrictTypes();
   arch('no env outside config')->expect('env')->not->toBeUsedIn(['App', 'Modules']);
   arch('no debug calls')->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])->not->toBeUsed();
   arch('no raw DB expressions in modules')->expect('Illuminate\Support\Facades\DB::raw')->not->toBeUsedIn(['Modules']);
   ```
   If a preset rule flags an intended use (for example `sha1` for error fingerprints in S1.14) or conflicts with a Laravel convention, add `->ignoring()` for that exact class with a one-line comment saying why. Never remove a preset or ignore a whole namespace.
8. composer script:
   ```json
   "check": ["@composer validate --strict --no-check-publish", "vendor/bin/pint --test", "vendor/bin/phpstan analyse --memory-limit=1G --no-progress", "vendor/bin/pest --parallel --compact"]
   ```
   (S1.12 appends the asset budget step.)
9. Make the test database user able to create databases (needed for parallel tests): `ALTER USER solida CREATEDB;`.

**Tests:** `tests/Arch/ArchTest.php` as above.

**Verify:** `composer check` exits 0.

**Gotchas:** Larastan level 8 will flag skeleton code. Fix the code (add types, null checks). Do not add ignores for skeleton files.

**Commit:** `chore(core): quality gates with Pint, Larastan level 8 and Pest arch tests [S1.03]`

---

## S1.04 CI and supply-chain checks

**Create:** `.github/workflows/ci.yml`, `.github/dependabot.yml`, `.github/pull_request_template.md`, `.github/CODEOWNERS` (placeholder owner), `scripts/restricted-terms.sh`.

**Steps**
1. `ci.yml`, on `pull_request` and `push` to `main`. Permissions: `contents: read`. Pin every third-party action to a full commit SHA (with the version in a comment). Jobs:
   - `php`: `ubuntu-24.04`, services `postgres:17` (health check `pg_isready`) and `valkey/valkey:8`. Steps: checkout, `shivammathur/setup-php` (PHP 8.4, extensions as in doctor, coverage none), cache Composer, `composer install --no-interaction --prefer-dist`, copy `.env.testing.example` to `.env.testing`, `php artisan key:generate --env=testing`, `composer check`, `composer audit --locked`.
   - `assets`: Node 22, `npm ci`, `npm run build`, `npm audit --omit=dev --audit-level=high`. (Budget step added in S1.12.)
   - `secrets`: `gitleaks/gitleaks-action` on full history (`fetch-depth: 0`).
   - `terms`: runs `scripts/restricted-terms.sh` with `RESTRICTED_TERMS: ${{ vars.RESTRICTED_TERMS }}`.
   - `image` (added in S1.16).
2. `scripts/restricted-terms.sh`: reads a `|`-separated list from `$RESTRICTED_TERMS`. If empty, prints "no terms configured" and exits 0. Otherwise runs `git grep -n -i -E "$pattern" -- . ':!AGENTS.md' ':!CLAUDE.md'` and checks commit messages in the PR range (`git log --format=%B origin/main..HEAD`). Exits 1 on any match and prints file and line. The script itself contains no terms.
3. `dependabot.yml`: weekly updates for `composer`, `npm`, `github-actions`, `docker`. Group minor and patch updates.
4. PR template: What, Why (PRD ID and slice ID), How tested (commands and results), Screenshots, Migration notes, Checklist (copy of AGENTS.md §9).

**Verify**
```bash
python3 -c "import yaml,sys; [yaml.safe_load(open(f)) for f in sys.argv[1:]]" .github/workflows/ci.yml .github/dependabot.yml
RESTRICTED_TERMS="" bash scripts/restricted-terms.sh          # exits 0
RESTRICTED_TERMS="zzqx_never" bash scripts/restricted-terms.sh # exits 0
```
If the repo has a remote, push the branch and confirm all CI jobs are green before committing the next slice.

**Commit:** `ci: pipeline with tests, audits, secret scanning and term check [S1.04]`

---

## S1.05 Module system

**Goal:** modules plug in through a manifest, exactly as in [ARCHITECTURE.md](../ARCHITECTURE.md) §3.

**Create**
```
app/Support/Modules/ModuleManifest.php       readonly value object
app/Support/Modules/ManifestValidator.php
app/Support/Modules/InvalidManifest.php      exception
app/Support/Modules/ModuleRegistry.php
app/Support/Modules/ModuleLoader.php         discovers manifests from a base path
app/Providers/ModulesServiceProvider.php
app/Console/Commands/ModuleMakeCommand.php   module:make
app/Console/Commands/ModulesCacheCommand.php modules:cache
app/Console/Commands/ModulesClearCommand.php modules:clear
app/Console/Commands/PlatformSyncCommand.php platform:sync
modules/Core/module.php
modules/Core/src/CoreServiceProvider.php
modules/Core/database/migrations/2026_11_02_000001_create_modules_table.php
modules/Core/database/migrations/2026_11_02_000002_create_help_keys_table.php
modules/Core/lang/en/core.php
stubs/module/**                              stubs used by module:make
```

**Spec**
- `composer.json` autoload: `"Modules\\": "modules/"`. Each module's classes live in `modules/<Name>/src/` with namespace `Modules\<Name>\` (add a PSR-4 entry per module: `"Modules\\Core\\": "modules/Core/src/"`; `module:make` adds the entry and runs `composer dump-autoload`).
- **Module key** = lowercase name (`Core` → `core`). Lang file must be `modules/<Name>/lang/<locale>/<key>.php`.
- **ManifestValidator** checks, and throws `InvalidManifest` with the module path and the bad key:
  - required: `name` (StudlyCase, equals the folder name), `label` (string), `version` (semver)
  - optional with types: `requires` (list of module names), `can_disable` (bool, default true), `providers` (list of class strings that exist), `routes` (`web`, `api` → file paths that exist), `panels` (map panel id → list of classes), `settings` (class implementing `App\Support\Settings\SettingsSchema`, checked in S1.08), `permissions` (list matching `/^[a-z]+\.[a-z_]+\.[a-z_]+$/` and starting with the module key), `nav` (list of arrays with `panel`, `group`, `label`, `icon`, `permission`), `notifications`, `events` (map event class → list of listener classes), `schedule` (list of `job` + `cron`), `help_keys` (list matching `/^[a-z]+(\.[a-z_]+)+$/` and starting with the module key), `blocks`, `widgets`, `webhook_events`, `custom_field_entities`
  - unknown top-level keys are an error (catches typos)
- **ModuleRegistry**
  - `all(): array<string, ModuleManifest>` sorted by dependency order (topological; cycle → `InvalidManifest` naming the cycle; missing dependency → `InvalidManifest`)
  - `enabled(): array` — manifests whose `modules.enabled` row is true, plus all modules with `can_disable = false`. If the `modules` table does not exist yet (fresh install), every module counts as enabled.
  - `isEnabled(string $name): bool`, `get(string $name): ModuleManifest`
  - `enable(string $name, User $actor)` / `disable(...)`: refuse to disable `can_disable=false` modules or a module another enabled module requires (throw `ModuleInUse` naming the dependents). Leave a `// audit: S1.07` comment where the audit call goes; S1.07 adds the call and its test.
  - Cached array at `bootstrap/cache/modules.php` when present (`modules:cache` writes it, `modules:clear` deletes it). The cache holds manifests only, not enabled state.
- **ModulesServiceProvider** (registered in `bootstrap/providers.php`, before other app providers):
  - register: bind `ModuleRegistry` as a singleton; register each enabled module's `providers`.
  - boot: for **all** modules, `loadMigrationsFrom(modules/<Name>/database/migrations)` (schema must exist even when disabled). For enabled modules only: load web routes inside the `web` middleware group, api routes inside `api` with prefix `api`, views with namespace `<key>`, lang path added to the translator so keys read as `__('<key>.screen.element')` (use the file loader's `addPath`), register listeners from `events`, scheduled jobs from `schedule` (via `Schedule` in a `booted` callback).
  - `$this->optimizes(optimize: 'modules:cache', clear: 'modules:clear')` so `php artisan optimize` includes modules.
- **modules table:** `id`, `name` (unique), `enabled` (bool, default true), `version`, `installed_at`, timestamps.
- **help_keys table:** `id`, `key` (unique), `module`, `surface` nullable, `description` nullable, `last_seen_at`, timestamps.
- **platform:sync** runs, in order: register any new modules in `modules` (enabled by default), sync help keys from manifests (insert new, update `last_seen_at`, never delete), then calls `settings:sync` and `permissions:sync` if those commands exist (they arrive in S1.08 and S1.10). It is safe to run any number of times.
- **module:make Name**: creates the folder layout in AGENTS.md §6 from stubs, a manifest with name, label key, version `0.1.0`, the PSR-4 entry, an empty `en` lang file, and a `tests/Feature/<Name>ModuleTest.php` that asserts the module is registered.
- **Core manifest:** `name: Core`, `can_disable: false`, `help_keys: ['core.admin.dashboard']` (more added later).

**Tests** (`modules/Core/tests/...`; fixtures in `tests/Fixtures/modules/`)
| File | Cases |
|---|---|
| `Unit/ManifestValidatorTest.php` | valid manifest passes · missing name fails · name not matching folder fails · bad permission format fails · permission not prefixed with module key fails · unknown key fails · non-existent provider class fails |
| `Unit/ModuleRegistryTest.php` | sorts by dependencies · detects cycle · detects missing dependency · fresh install treats all as enabled |
| `Feature/ModuleToggleTest.php` | disabling a module hides its web route (404) · cannot disable Core · cannot disable a module required by an enabled module · re-enabling restores the route |
| `Feature/ModuleMakeCommandTest.php` | creates expected files in a temp base path and a valid manifest |
| `Feature/PlatformSyncTest.php` | inserts help keys · second run changes nothing but `last_seen_at` |

The registry and loader must accept a base path so tests can point them at `tests/Fixtures/modules`.

**Verify:** `composer check` · `php artisan platform:sync` (twice, no errors) · `php artisan optimize && php artisan optimize:clear`.

**Commit:** `feat(core): module manifests, registry, loader and platform:sync [S1.05]`

---

## S1.06 Core value objects and log masking

**Create**
```
app/Support/Money/Money.php
app/Support/Security/Hasher.php
app/Support/Security/Mask.php
app/Support/Logging/MaskSensitiveData.php   Monolog processor
app/Support/Logging/MaskingTap.php          tap class for channels
app/helpers.php                             money(), brand() stub, setting() stub (filled later)
```

**Spec**
- `Money` (final, readonly): `int $kobo`, `string $currency = 'NGN'`. Named constructors `kobo(int)`, `naira(int|string)` (string parsed exactly with bcmath, no floats). Methods: `plus`, `minus`, `multiplyBps(int $bps, RoundingMode $mode = HalfUp)`, `allocate(array $ratios): Money[]` (no kobo lost), `isZero`, `isNegative`, `equals`, `compare`, `format(?string $locale = null): string` → `₦1,680` (kobo shown only when non-zero: `₦0.50`). Currency mismatch throws. No `float` anywhere in the class (arch test).
- `Hasher::hash(string $value, string $purpose): string` → `hash_hmac('sha256', $purpose.'|'.normalised($value), key)` where key is base64-decoded `config('platform.hash_key')`. Missing or short (< 32 bytes) key throws at boot in production and in tests. `normalise` lowercases and strips spaces.
- `Mask::phone('08034127756')` → `0803****756`; `Mask::email('ada@example.com')` → `a**@example.com`; `Mask::secret()` → `••••`.
- `MaskSensitiveData` processes `context` and `extra` recursively: masks values whose key matches `/(pass(word)?|token|secret|code|otp|pin|authori[sz]ation|cookie|staff_no|ippis|tin|account_no|bvn|nin|api_key)/i`, masks Nigerian phone numbers (`/(\+?234|0)[789][01]\d{8}/`) and email addresses inside message strings.
- `config/logging.php`: every channel gets `'tap' => [App\Support\Logging\MaskingTap::class]`. Default channel `stack` → `stderr` in production (JSON formatter), `daily` locally.
- `composer.json` `autoload.files`: `app/helpers.php`.

**Tests**
| File | Cases |
|---|---|
| `tests/Unit/MoneyTest.php` | `naira('1680')` = 168000 kobo · `plus`/`minus` · `multiplyBps(1500)` rounding half up · `allocate([1,1,1])` of 100 kobo = 34,33,33 · format `₦1,680`, `₦0.50`, `-₦200` · currency mismatch throws · `naira('1.005')` throws (more than 2 decimals) |
| `tests/Unit/HasherTest.php` | same input same hash · different purpose different hash · normalises case and spaces · missing key throws |
| `tests/Unit/MaskTest.php` | phone, email, secret |
| `tests/Feature/LogMaskingTest.php` | logging `['password' => 'x', 'phone' => '08034127756']` and a message containing an email writes masked values (use a test handler) |
| `tests/Arch/ArchTest.php` add | `arch()->expect('App\Support\Money')->not->toUse(['floatval', 'round', 'floor', 'ceil'])` |

**Commit:** `feat(core): Money, Hasher, Mask and log masking [S1.06]`

---

## S1.07 Audit log

**Create**
```
modules/Core/database/migrations/2026_11_02_000003_create_audit_logs_table.php
modules/Core/src/Audit/Audit.php           service
modules/Core/src/Audit/AuditEntry.php      model (read-only)
modules/Core/src/Audit/AuditAction.php     interface for action names (string constants)
app/Console/Commands/AuditVerifyCommand.php  audit:verify
```

**Spec**
- Columns: `id` bigint identity, `ulid`, `actor_id` nullable (FK to users added in S1.10 by a separate migration), `actor_label` (for system actors: `system`, `installer`, `scheduler`), `action` (text, `module.subject.verb`, e.g. `core.setting.updated`), `subject_type`, `subject_id` nullable, `before` jsonb, `after` jsonb, `meta` jsonb, `organisation_id` nullable, `ip` inet nullable, `ua` text nullable, `created_at` timestamptz, `prev_hash` char(64), `hash` char(64). Indexes: (`subject_type`, `subject_id`), (`actor_id`, `created_at`), (`action`, `created_at`).
- Postgres trigger in the migration: block `UPDATE` always; block `DELETE` unless `current_setting('app.audit_purge', true) = 'on'`. Raise `audit_logs is append-only`.
- `Audit::record(string $action, ?Model $subject = null, array $before = [], array $after = [], array $meta = []): AuditEntry`
  - Masks values for keys listed as sensitive (same regex as S1.06) and any key the caller passes in `meta['sensitive']`.
  - Stores only changed keys when both `before` and `after` are given.
  - Inside a transaction: `SELECT pg_advisory_xact_lock(hashtext('audit_logs'))`, read the last `hash`, compute `hash = sha256(prev_hash . canonical_json(row without hash))`, insert. Canonical JSON = keys sorted, no whitespace, UTF-8.
  - Actor, IP and UA come from the current request and auth user when present.
  - Must be called inside the same transaction as the change it records (so both commit or neither).
- `audit:verify` walks rows in id order in chunks of 1,000, recomputes hashes, prints `OK n rows` or the first broken id and exits 1.
- Back-fill the `// audit: S1.07` marker from S1.05: `ModuleRegistry::enable/disable` record `core.module.enabled` / `core.module.disabled`.

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Feature/AuditTest.php` | records action with actor label · masks `password` in after · stores only changed keys · hash chain links (`prev_hash` equals previous `hash`) · `audit:verify` passes · updating a row via SQL throws · deleting without purge flag throws · deleting with `SET LOCAL app.audit_purge = 'on'` works · rollback of outer transaction leaves no audit row |
| `.../ModuleToggleTest.php` add | toggling writes an audit entry |

**Commit:** `feat(core): append-only hash-chained audit log [S1.07]`

---

## S1.08 Settings registry

**Goal:** [CONFIGURATION.md](../CONFIGURATION.md) §2–3, platform scope now, organisation scopes ready for M2.

**Create**
```
app/Support/Settings/SettingType.php          enum
app/Support/Settings/SettingDefinition.php    fluent builder
app/Support/Settings/SettingsSchema.php       interface: public static function definitions(): array
app/Support/Settings/SettingScope.php         interface
app/Support/Settings/PlatformScope.php
app/Support/Settings/SettingsRegistry.php
app/Support/Settings/SettingsRepository.php
app/Support/Settings/UnknownSetting.php, SettingLocked.php, InvalidSettingValue.php
modules/Core/src/Settings/Schema.php
modules/Core/src/Actions/UpdateSetting.php
modules/Core/src/Actions/RevertSetting.php
modules/Core/src/Events/SettingChanged.php
modules/Core/database/migrations/2026_11_02_000004_create_settings_tables.php
app/Console/Commands/SettingsSyncCommand.php  settings:sync
```

**Spec**
- `SettingType` cases: `String, Text, RichText, Integer, Money, Percent, Boolean, Select, MultiSelect, Json, Duration, Time, Date, Colour, Media, Url, Email, Phone, List, KeyValue, Secret`. Each case has `baseRules(): array` (e.g. `Integer` → `['integer']`, `Colour` → `['regex:/^#[0-9A-Fa-f]{6}$/']`, `Money` → `['integer', 'min:0']`, `Percent` → `['integer', 'between:0,10000']`, `Url` → `['url:https']`) and `cast(mixed $raw): mixed`.
- `SettingDefinition::make(string $key)` with: `type()`, `default()`, `rules(array)`, `options(array)` (for selects), `group(string)`, `label(string)` (lang key), `help(string)` (help key), `scopes(array)` (subset of `platform`, `union`, `council`, `branch`; default `['platform']`), `permission(string)`, `sensitive(bool)`, `public(bool)`, `lockable(bool)`. Key format `/^[a-z]+(\.[a-z_]+)+$/`, must start with the module key. Sensitive implies not public (throw if both).
- Tables: `settings` (`id`, `key`, `scope_type`, `scope_id` nullable, `value` jsonb, `locked` bool default false, `version` int, `updated_by` nullable, `orphaned_at` nullable, timestamps; unique (`key`, `scope_type`, `scope_id`) using `NULLS NOT DISTINCT`); `setting_revisions` (`id`, `setting_id` FK cascade, `value` jsonb, `version`, `changed_by` nullable, `created_at`).
- `SettingScope` interface: `settingScopeType(): string`, `settingScopeId(): ?int`, `settingParent(): ?SettingScope`. `PlatformScope` returns `platform`, `null`, `null`.
- `SettingsRepository::get(string $key, ?SettingScope $scope = null): mixed`
  1. Unknown key → `UnknownSetting`.
  2. Walk from `$scope` up to `PlatformScope`. Collect stored values for scope types the definition allows.
  3. If any ancestor row is `locked`, its value wins over descendants.
  4. Otherwise the nearest stored value wins; else the definition default.
  5. Sensitive values are stored as `{"enc": "<Crypt::encryptString>"}` and decrypted on read.
  6. Cache each resolved value: key `settings:v1:{key}:{type}:{id}`, store `Cache::rememberForever`. Keep an index set of cache keys per setting key so `forget($key)` clears all scopes for that key (do not rely on cache tags).
- `setting()` helper → `app(SettingsRepository::class)->get(...)`. `public_settings()` returns only `public()` settings for the browser.
- `UpdateSetting::handle(User|string $actor, string $key, mixed $value, ?SettingScope $scope = null, bool $lock = false): void`
  - Authorise: actor (if a user) must have the definition's permission (from S1.10; until then accept `string` actor `installer` or `system` only).
  - Scope type must be allowed. A locked ancestor → `SettingLocked`.
  - Validate with `baseRules` + definition rules → `InvalidSettingValue` with the validator's messages.
  - Transaction: upsert row, `version + 1`, insert revision, `Audit::record('core.setting.updated', ...)` with before and after (sensitive masked).
  - After commit: forget cache for the key, dispatch `SettingChanged($key, $scopeType, $scopeId)`.
- `RevertSetting::handle($actor, int $revisionId)`: calls `UpdateSetting` with the revision's value.
- `settings:sync`: loads definitions from all modules (enabled or not), validates them (duplicate key → error naming both modules), marks stored keys without a definition as `orphaned_at = now()` (never deletes), clears `orphaned_at` when a definition returns. Prints counts.
- Core settings for M1 (`modules/Core/src/Settings/Schema.php`), all platform scope:
  | Key | Type | Default | Notes |
  |---|---|---|---|
  | `core.installed_at` | String | null | set by installer, `permission: core.system.manage` |
  | `core.locales` | MultiSelect | `[en, pcm, ha, yo, ig]` | |
  | `core.default_locale` | Select | `en` | |
  | `core.hosts.admin` | String | null | null = same host, path `/admin` |
  | `core.announcement.enabled` | Boolean | false | public |
  | `core.announcement.text` | Text | null | public, max 200 |
  | `core.announcement.level` | Select | `info` | info, warning, danger |
  | `core.maintenance.secret` | Secret | null | |
  | `core.security.csp_report_only` | Boolean | false | |
  | `core.security.admin_ip_allowlist` | List | [] | |
  | `core.errors.digest_enabled` | Boolean | true | |
  | `brand.name` | String | `Solida` | public |
  | `brand.short_name` | String | `Solida` | public, max 12 |
  | `brand.legal_name` | String | null | |
  | `brand.support_email` | Email | null | public |
  | `brand.support_phone` | Phone | null | public |
  | `brand.logo` | Media | null | public |
  Brand keys live in the Core schema under the `brand.` prefix: allow `brand` as an extra permitted prefix for the Core module only.
- `brand(string $key)` helper → `setting('brand.'.$key)`.

**Tests** (`modules/Core/tests/`)
| File | Cases |
|---|---|
| `Unit/SettingDefinitionTest.php` | key format enforced · prefix enforced · sensitive+public throws · each type's base rules reject a bad value |
| `Feature/SettingsRepositoryTest.php` | returns default · returns stored platform value · nearest scope wins (use a fake two-level scope in tests) · locked ancestor wins · disallowed scope ignored · sensitive stored encrypted (raw column has no plain text) and read decrypted · unknown key throws · cached (second read makes 0 queries) |
| `Feature/UpdateSettingTest.php` | saves, versions and writes a revision · writes audit with masked sensitive value · invalid value throws and saves nothing · disallowed scope throws · locked ancestor throws · cache busted after update · event dispatched after commit · revert restores the earlier value |
| `Feature/SettingsSyncTest.php` | duplicate key across modules fails · orphaned key marked · returning definition clears orphan |

**Commit:** `feat(core): settings registry with scopes, revisions, audit and cache [S1.08]`

---

## S1.09 Security baseline

**Create**
```
app/Http/Middleware/SecurityHeaders.php
app/Http/Middleware/AdminIpAllowlist.php
app/Support/Security/CspNonce.php
app/Providers/SecurityServiceProvider.php
routes/web.php: POST /csp-report
modules/Core/src/Actions/RecordCspReport.php
```

**Spec**
- `CspNonce`: one random 128-bit base64 nonce per request (scoped singleton). Call `Vite::useCspNonce($nonce)` in middleware before the response renders.
- `config/livewire.php`: `'csp_safe' => true` (Livewire 4 CSP-safe mode). This forbids complex Alpine expressions (arrow functions, template literals, spread, dynamic property access). Put such logic in `Alpine.data()` components in `resources/js/app.js` or in Livewire methods (already recorded in CONVENTIONS.md §3 and ADR-014).
- `SecurityHeaders` (global web middleware) sets:
  - `Content-Security-Policy` (or `-Report-Only` when `core.security.csp_report_only` is true):
    `default-src 'self'; script-src 'self' 'nonce-{n}' 'strict-dynamic'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: {storage_host}; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'; report-uri /csp-report` plus `upgrade-insecure-requests` in production. `{storage_host}` is the public disk URL host when not local.
  - `Strict-Transport-Security: max-age=31536000; includeSubDomains` (production only)
  - `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Cross-Origin-Opener-Policy: same-origin`, `Cross-Origin-Resource-Policy: same-site`
  - `Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()`. A route can widen it with `->middleware('permissions-policy:camera=(self)')`.
  - Removes `X-Powered-By` and `Server` details.
  - If Filament pages need a directive the policy blocks, find the exact directive in the browser console and add the narrowest exception, with a comment. Never add `'unsafe-eval'`.
- `POST /csp-report`: no CSRF (excluded), throttled `csp-report` (30/min/IP), body limited to 10 KB, stored as an error group (S1.14 adds the table; until then log a warning).
- Rate limiters (`SecurityServiceProvider::boot`): `web` 120/min per IP; `staff-login` 5/min per email+IP and 20/hour per IP; `install` 10/min per IP; `api` 120/min per token or IP; `csp-report` 30/min per IP. Responses use ui-copy.md wording ("You've tried too many times…").
- Production guards (`AppServiceProvider::boot`):
  - `DB::prohibitDestructiveCommands($this->app->isProduction());`
  - `URL::forceScheme('https')` in production
  - `Model::shouldBeStrict(! $this->app->isProduction());`
  - `Model::preventSilentlyDiscardingAttributes()` always
  - `Password::defaults(fn () => Password::min(10)->letters()->numbers()->uncompromised())` (`uncompromised()` only outside testing)
  - Fail boot in production if `APP_DEBUG=true`, `APP_KEY` empty or `HASH_KEY` missing
- Session config: `SESSION_ENCRYPT=true`, `secure` true in production, `http_only` true, `same_site` `lax`, lifetime 720 minutes for staff (members configured in M2).
- `AdminIpAllowlist` middleware: if `core.security.admin_ip_allowlist` is non-empty, only those IPs or CIDRs reach the admin panel (403 otherwise, audited). Uses the trusted client IP (configure `TrustProxies` with `TRUSTED_PROXIES`).

**Tests** (`tests/Feature/Security/`)
| File | Cases |
|---|---|
| `SecurityHeadersTest.php` | every listed header present on a web page · CSP contains a nonce that matches the nonce on the Vite script tags · report-only header when setting is on · no `unsafe-eval` anywhere in CSP · HSTS only in production |
| `RateLimitTest.php` | 6th staff login attempt in a minute gets 429 · csp-report limit |
| `ProductionGuardsTest.php` | `migrate:fresh` refused when env is production (use `$this->app->detectEnvironment(fn () => 'production')`) · boot fails with debug on in production |
| `AdminIpAllowlistTest.php` | empty list allows · listed IP allowed · other IP 403 and audited · CIDR works |
| `CspReportTest.php` | accepts a report · rejects body over 10 KB |

**Commit:** `feat(core): security headers, CSP with nonces, rate limits and production guards [S1.09]`

---

## S1.10 Staff identity

**Create**
```
modules/Identity/** (module:make Identity)
modules/Identity/database/migrations/2026_11_03_000001_create_users_table.php   (replace skeleton users migration)
modules/Identity/database/migrations/2026_11_03_000002_add_actor_fk_to_audit_logs.php
modules/Identity/src/Models/User.php        (move App\Models\User here; update config/auth.php)
modules/Identity/src/Actions/InviteStaff.php, AcceptInvitation.php, AssignRole.php, SuspendUser.php
modules/Identity/src/Policies/UserPolicy.php, RolePolicy.php
modules/Identity/src/Listeners/RecordSignIn.php, RecordFailedSignIn.php
app/Console/Commands/PermissionsSyncCommand.php   permissions:sync
database/seeders/RolesSeeder.php
```

**Spec**
- Install `spatie/laravel-permission`, publish config and migration. Set `teams => true`, `team_foreign_key => 'organisation_id'` (nullable; organisations arrive in M2). Cache store: default store.
- `users`: columns from [DATA-MODEL.md](../DATA-MODEL.md) Identity, with `phone_e164` and `phone_hash` nullable for now (members use them in M2), `email` unique nullable, `password` nullable, `type` (`staff`, `member`, `partner`, `union`; text + check), plus Filament MFA columns `app_authentication_secret` (text, encrypted cast), `app_authentication_recovery_codes` (text, encrypted cast). Remove the skeleton's `users` migration and update `password_reset_tokens` and `sessions` migrations to stay.
- `User` model implements `FilamentUser`, `HasAppAuthentication`, `HasAppAuthenticationRecovery`, `MustVerifyEmail`, uses the matching Filament traits and `HasRoles`. `canAccessPanel(Panel $panel)`: for `admin`, `type === staff`, status `active`, and permission `core.admin.access`.
- Permissions are declared in manifests only. Core adds: `core.admin.access`, `core.settings.view`, `core.settings.manage`, `core.modules.manage`, `core.audit.view`, `core.flags.manage`, `core.health.view`, `core.system.manage`, `core.translations.manage`, `core.ui.view`, `core.maintenance.manage`. Identity adds: `identity.staff.view`, `identity.staff.manage`, `identity.roles.manage`, `identity.sessions.manage`.
- `permissions:sync`: creates missing permissions (guard `web`), never deletes; lists permissions in the database that no manifest declares; gives the `Owner` role every permission. Added to `platform:sync`.
- `RolesSeeder`: `Owner`, `Admin` (all except `identity.roles.manage`, `core.system.manage`, `core.modules.manage`), `Content editor` (`core.admin.access`, `core.translations.manage`, `core.ui.view`), `Support lead`, `Support advisor`, `Finance`, `Compliance` (`core.admin.access`, `core.audit.view`). Later modules add their permissions to these roles in their own seeders.
- Code checks permissions only (`$user->can('core.settings.manage')`), never role names. Arch test: `expect('hasRole')->not->toBeUsedIn('Modules')` (allow in seeders and `User`).
- Invitations: `InviteStaff` (permission `identity.staff.manage`, re-authentication within 10 minutes required) creates a staff user with status `invited`, emails a signed URL valid 72 hours (`URL::temporarySignedRoute`). `AcceptInvitation` sets password (Password::defaults), marks email verified, status `active`; then the user signs in and is forced through MFA setup by the panel.
- Sign-in events: `Login` → audit `identity.signin.succeeded`, update `last_seen_at`; `Failed` → audit `identity.signin.failed` with masked email; after 5 failures for one account in 15 minutes, lock that account for 15 minutes (cache key on `Hasher::hash(email, 'login')`) and email the user.
- `SuspendUser`: status `suspended`, deletes their sessions, audit. Suspended users cannot sign in.
- `UpdateSetting` (S1.08) now enforces the definition's permission for `User` actors. String actors stay limited to `installer` and `system`.

**Tests** (`modules/Identity/tests/Feature/`)
| File | Cases |
|---|---|
| `PermissionsSyncTest.php` | creates declared permissions · Owner gets all · idempotent · reports undeclared |
| `StaffAccessTest.php` | guest redirected to login · member-type user denied admin · staff without `core.admin.access` denied · suspended denied · active staff with permission allowed |
| `MfaRequiredTest.php` | staff without MFA set up is sent to the MFA setup page and cannot reach the dashboard |
| `InvitationTest.php` | invite needs permission · email sent with signed link · expired link rejected · tampered link rejected · accepting sets password and activates · weak password rejected |
| `SignInAuditTest.php` | success and failure audited, email masked · lockout after 5 failures |
| `RoleCheckArchTest.php` | arch rule above |
| `modules/Core/tests/Feature/UpdateSettingPermissionTest.php` | user without the definition's permission is refused · user with it succeeds · unknown string actor refused |

**Gotchas:** Filament MFA needs `filament/filament` ≥ 5.7.6 (fixes a code-reuse advisory). Install Filament in this slice: `composer require filament/filament:"^5.7.6"` then `php artisan filament:install --panels` with panel id `admin`.

**Commit:** `feat(identity): staff users, roles, permissions, invitations and required MFA [S1.10]`

---

## S1.11 Admin panel shell

**Create** (Filament resources and pages under `modules/Core/src/Panels/Admin/` and `modules/Identity/src/Panels/Admin/`, declared in manifests)
```
app/Providers/Filament/AdminPanelProvider.php   reads manifests for resources, pages, nav, widgets
Core pages: Dashboard, SettingsPage (one per module), ModulesPage, AuditLogResource (read-only), FeatureFlagsPage, MaintenancePage
Identity: StaffResource, RoleResource (permission matrix)
modules/Core/src/Panels/SettingsFormBuilder.php
modules/Core/src/Actions/ToggleMaintenance.php
resources/views/components/announcement.blade.php
```

**Spec**
- Panel `admin`: path `admin` (or domain from `core.hosts.admin` when set), `->login()`, MFA as in S1.10 with `->recoverable()`, `->authMiddleware([...])` including `AdminIpAllowlist`, primary colour from `theme.primary` (S1.12; default `#0B5D3B` until then), brand name from `brand('name')`, `->databaseNotifications()`, `->spa()` off.
- Resources, pages and navigation come only from manifests (`panels.admin`, `nav`). No resource is registered by hand in the provider.
- `SettingsFormBuilder` maps `SettingType` → Filament field: String/Email/Url/Phone → TextInput (with type), Text → Textarea, RichText → RichEditor, Integer → TextInput numeric, Money → TextInput numeric with ₦ prefix (stored as kobo, shown as naira), Percent → numeric with % suffix (stored as bps), Boolean → Toggle, Select/MultiSelect → Select, Colour → ColorPicker, Date/Time → DatePicker/TimePicker, Secret → TextInput password, revealable off, shows "Saved" when set, empty input keeps the old value, List/KeyValue/Json → Repeater/KeyValue/Textarea with JSON validation, Media → FileUpload (public disk). Each field shows its label and help, and "Inherited from platform" or "Set here" plus a reset action.
- `SettingsPage`: one per module that has settings, sections by `group`, visible only with `*.settings.view` (the definition's permission for saving). Save calls `UpdateSetting` per changed key. History tab per key with revert (calls `RevertSetting`).
- `ModulesPage`: list name, version, enabled, dependencies; toggle calls `ModuleRegistry::enable/disable` (permission `core.modules.manage`, confirmation stating effects).
- `AuditLogResource`: list with filters (action, actor, subject, date range), view shows before/after diff. No create, edit or delete. Permission `core.audit.view`.
- `FeatureFlagsPage`: install `laravel/pennant` (database driver). Lists flags defined by modules (`Feature::define` in providers), shows on/off and lets owners set global on, off, or a list of user IDs. Changes audited.
- `MaintenancePage` (`core.maintenance.manage`): toggles maintenance with the `cache` maintenance driver (`APP_MAINTENANCE_DRIVER=cache`), a generated secret saved in `core.maintenance.secret`, and redirects the operator through the secret URL so they keep access. Shows the bypass link. Announcement banner fields (the three `core.announcement.*` settings) edited here too.
- `x-announcement` component renders the banner on every layout when enabled (escaped text, level styles).
- `StaffResource`: list, invite (InviteStaff), assign roles (AssignRole, re-auth), suspend. `RoleResource`: list, create, edit name and permissions with a matrix grouped by module, plain-language summary ("Can change settings, can see the audit log…"). Cannot edit `Owner` permissions (always all). Both audited.
- Dashboard: placeholder widgets from manifests (`widgets.admin`), Core adds "System status" (filled in S1.14).

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Feature/Panels/SettingsPageTest.php` | page lists Core groups · saving valid values calls UpdateSetting and audits · invalid value shows field error · secret field empty keeps old value · user without permission gets 403 |
| `.../ModulesPageTest.php` | toggle works with permission · cannot disable Core from UI |
| `.../AuditLogResourceTest.php` | list visible with permission only · no edit or delete routes exist |
| `.../MaintenanceTest.php` | enabling returns 503 to guests · operator still reaches admin · disabling restores |
| `.../AnnouncementTest.php` | banner shows text escaped when enabled · hidden when disabled |
| `modules/Identity/tests/Feature/Panels/RoleResourceTest.php` | create role with permissions · Owner permissions locked · change audited · needs re-auth |
| `.../StaffResourceTest.php` | invite from UI · suspend removes sessions |

Use Livewire testing helpers (`livewire(SettingsPage::class)->fillForm([...])->call('save')`).

**Commit:** `feat(core): admin panel shell with generated settings, modules, audit, flags and maintenance [S1.11]`

---

## S1.12 Design tokens, theme, icons, components, budgets

**Create**
```
resources/css/tokens.css, resources/css/app.css, resources/css/components.css
resources/js/app.js
resources/svg/icons/*.svg (only icons used in M1 views), resources/svg/dynamic-icons.txt
scripts/build-sprite.mjs, scripts/budget.mjs, budgets.json
modules/Core/src/Theme/Schema additions (theme.* settings), ThemeCss.php, Contrast.php, Rules/MinContrast.php
resources/views/layouts/{app,site,flow,auth}.blade.php
resources/views/components/ui/*.blade.php
modules/Core/routes/web.php: GET /admin/ui (gallery)
public/fonts/* (copied by build)
```

**Spec**
- Tailwind CSS 4 with `@tailwindcss/vite`. `tokens.css` defines every token in [DESIGN.md](../../DESIGN.md) §2 inside `@theme { … }` with the default values, so utilities like `bg-primary` read `var(--color-primary)`.
- `ThemeCss::render(): string` builds `:root{--color-primary:#…;…}` from `theme.*` settings (only keys that differ from defaults), cached with the settings cache. Layouts output it in `<style nonce="{{ csp_nonce() }}">` **after** the Vite CSS link so it wins.
- Theme settings (platform scope, public): `theme.primary`, `theme.primary_strong`, `theme.primary_soft`, `theme.primary_tint`, `theme.accent`, `theme.accent_soft`, `theme.accent_ink`, `theme.ink`, `theme.ink_2`, `theme.ink_3`, `theme.radius` (px int 6–24), `theme.font` (`inter` or `system`). `theme.primary` and `theme.ink*` use `MinContrast(4.5, '#FFFFFF')`.
- `Contrast::ratio(string $hexA, string $hexB): float` per WCAG 2.x relative luminance.
- Admin panel primary colour reads `theme.primary`.
- Fonts: dev dependency `@fontsource-variable/inter`. Build copies the `latin`, `latin-ext` and `vietnamese` woff2 files to `public/fonts/` with `@font-face` rules using their `unicode-range` (latin-ext covers ɓ ɗ ƙ ƴ ṣ ṅ and ₦; the vietnamese file covers ẹ ọ ị ụ). Browsers download a file only when the page uses its characters. `theme.font = system` removes the `@font-face` rules and preload.
- Icons: one SVG per file in `resources/svg/icons/` (24×24, stroke `currentColor`, 1.9 width). `build-sprite.mjs` (Node built-ins only) writes `public/build/icons.svg` with `<symbol id="i-name">`. It fails if an icon file is not referenced by `<x-ui.icon name="…">` in any Blade file under `resources/` or `modules/`, or listed in `dynamic-icons.txt`, and fails if a referenced name has no file. `npm run build` runs it first.
- Components (`resources/views/components/ui/`), M1 set: `icon`, `button`, `icon-button`, `field`, `input`, `textarea`, `select`, `checkbox`, `radio`, `toggle`, `card`, `list`, `list-item`, `badge`, `chip`, `banner`, `empty-state`, `skeleton`, `money`, `stepper`, `progress`, `sheet`, `toast`, `top-bar`, `tab-bar`. Specs in DESIGN.md §5. Rules: native form elements; `field` links label, hint and error with `for`/`aria-describedby`; `button` has `loading` state that disables it; `icon-button` requires `label`; no inline styles except CSS variables; every text through `__()`.
- Gallery `GET /admin/ui` (auth, `core.ui.view`): every component in every state, plus a type specimen with sample text in all five languages including the special letters, and a theme preview.
- Layouts include: `<html lang>` from locale, skip link, CSP-nonced theme style, Livewire assets, announcement banner, `data-help` on main regions.
- `budgets.json` (gzip bytes): `{"js": 61440, "css": 25600, "font_latin": 40960}`. `scripts/budget.mjs` reads `public/build/manifest.json`, gzips each entry's JS (with imported chunks) and CSS with `zlib.gzipSync`, compares, prints a table, exits 1 if over. Add `"budget": "node scripts/budget.mjs"` to `package.json`, append `"npm run build --silent", "npm run budget --silent"` to composer `check`, and add the budget step to the CI `assets` job.
- npm dev dependencies allowed: `vite`, `laravel-vite-plugin`, `tailwindcss`, `@tailwindcss/vite`, `@fontsource-variable/inter`, `concurrently`. No runtime npm dependencies.

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Unit/ContrastTest.php` | black/white = 21 · `#0B5D3B` on white ≥ 4.5 · `#F2A900` on white < 4.5 |
| `modules/Core/tests/Feature/ThemeTest.php` | default theme outputs no overrides · changing `theme.primary` outputs it in the page head · low-contrast primary rejected · admin panel uses theme primary |
| `tests/Feature/Components/*Test.php` | one test file per component group: renders, required props enforced (icon-button without label throws), field wires `aria-describedby` to error, button loading sets `disabled` and `aria-busy` |
| `tests/Feature/GalleryTest.php` | needs permission · renders all components · contains special letters for each language |
| `tests/Unit/BuildScriptsTest.php` | runs `node scripts/build-sprite.mjs --check` and `node scripts/budget.mjs` with fixture manifests (over and under budget) via `Process` and asserts exit codes |

**Commit:** `feat(core): design tokens, theme compiler, icon sprite, UI components and budgets [S1.12]`

---

## S1.13 Localisation

**Create**
```
app/Support/Translation/DatabaseOverrideLoader.php
modules/Core/database/migrations/2026_11_04_000001_create_translations_table.php
modules/Core/src/Http/Middleware/SetLocale.php
modules/Core/src/Actions/SaveTranslation.php, ImportTranslations.php, ExportTranslations.php
app/Console/Commands/LangMissingCommand.php   lang:missing
modules/Core/src/Panels/Admin/TranslationsPage.php
lang/{pcm,ha,yo,ig}/ (copies of Laravel's validation, auth, passwords, pagination files, values in English marked untranslated)
```

**Spec**
- `translations` table: `id`, `locale`, `key` (full key `group.item…`), `value` text, `updated_by`, timestamps; unique (`locale`, `key`).
- `DatabaseOverrideLoader extends FileLoader`: `load($locale, $group, $namespace)` returns file lines merged with database overrides for that locale and group (dot keys expanded). Overrides cached per locale+group forever; `SaveTranslation` forgets that cache. Register by extending the `translation.loader` binding in `AppServiceProvider::register`.
- Fallback locale `en`. Missing keys in other locales fall back to English.
- `SetLocale` middleware (web group): order: signed-in user's `locale` → `locale` cookie → `Accept-Language` best match within `core.locales` → `core.default_locale`. `GET /locale/{code}` sets the cookie (allowed codes only) and redirects back (safe redirect: same host only).
- `<html lang>` map: `en` → `en-NG`, `pcm` → `pcm`, `ha` → `ha`, `yo` → `yo`, `ig` → `ig`.
- Carbon and number formatting fall back to `en` for locales Carbon lacks.
- `TranslationsPage` (`core.translations.manage`): search keys, filter by module and status (missing, draft, reviewed), edit per locale with English shown, CSV export and import (columns `key,locale,value,status`; import validates keys exist in English and placeholders `:name` match the English string). Saves are audited.
- `lang:missing {--locale=} {--fail}`: lists keys present in English but missing or untranslated in other locales, per module. `--fail` exits 1 when any are missing (not used in CI until M10).
- Arch/static rule: no user-facing string literals in Blade views. Add a test that scans `resources/views` and `modules/*/resources/views` for text nodes outside `{{ }}`/`@lang`/`__()` that contain two or more letters, ignoring tags, attributes listed in an allowlist (`class`, `id`, `name`, `type`, `href`, `src`, `wire:*`, `x-*`, `data-*`, `aria-hidden`), and `<code>` content in the gallery. Report file and line.

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Feature/TranslationTest.php` | DB override beats file · cache busted on save · fallback to English · placeholders must match on save and import · CSV round trip |
| `.../SetLocaleTest.php` | each source in the order above · unsupported code ignored · `/locale/{code}` rejects external redirect |
| `.../LangMissingTest.php` | reports missing keys · `--fail` exit code |
| `tests/Feature/NoHardcodedCopyTest.php` | scanner passes on the codebase; fails on a fixture view with literal text |

**Commit:** `feat(core): localisation with database overrides, locale selection and translation editor [S1.13]`

---

## S1.14 Health, heartbeats, error groups, Horizon

**Create**
```
modules/Core/src/Health/HealthCheck.php (interface: name(), run(): HealthResult)
modules/Core/src/Health/Checks/{Database,Cache,QueueHeartbeat,SchedulerHeartbeat,Disk,FailedJobs,Horizon,Mail,ErrorGroups}.php
modules/Core/src/Health/HealthRunner.php
modules/Core/src/Jobs/SchedulerHeartbeat.php, QueueHeartbeat.php
modules/Core/src/Errors/ErrorRecorder.php, SystemError.php (model), SendErrorDigest.php (job)
modules/Core/database/migrations/2026_11_05_000001_create_system_errors_table.php
modules/Core/src/Panels/Admin/HealthPage.php, SystemErrorsResource.php
modules/Core/src/Listeners/DiagnoseHealth.php
```

**Spec**
- Install `laravel/horizon`. Queues `critical`, `default`, `messages`, `bulk` with the priorities in [ARCHITECTURE.md](../ARCHITECTURE.md) §8; supervisor `auto` balancing, `minProcesses 1`, `maxProcesses 6` in production, 2 locally. Horizon dashboard gate: permission `core.health.view`; path `admin/horizon`.
- Schedule (Core manifest): `SchedulerHeartbeat` every minute (sets cache `core:hb:scheduler` = now), `QueueHeartbeat` every minute dispatched once to each queue (sets `core:hb:queue:{name}`), `SendErrorDigest` daily 07:00 Africa/Lagos, `horizon:snapshot` every 5 minutes, `queue:prune-failed --hours=720` daily.
- `HealthResult`: status `ok`, `warning` or `failed`, a message lang key and metrics. Thresholds: heartbeats older than 3 minutes failed; disk free under 20% warning, under 10% failed; failed jobs in 24h over 0 warning, over 50 failed; database over 80% of `core.health.db_size_warn_gb` (new setting, default 50) warning.
- `DiagnoseHealth` listens to `Illuminate\Foundation\Events\DiagnosingHealth` and runs Database and Cache checks only (fast), so `/up` returns 500 when either fails.
- `system_errors`: `id`, `fingerprint` (unique), `class`, `message` (masked, max 1,000 chars), `file`, `line`, `count`, `first_seen_at`, `last_seen_at`, `resolved_at`, `sample` jsonb (masked context, last occurrence).
- `ErrorRecorder::record(Throwable $e)`: fingerprint `sha1(class|file|line)`, upsert count and `last_seen_at`, re-open if resolved. Wrapped in try/catch so a recorder failure never throws. Registered in `bootstrap/app.php` `withExceptions(fn (Exceptions $e) => $e->report(fn (Throwable $t) => app(ErrorRecorder::class)->record($t)))`, which keeps normal reporting. Skip `ValidationException`, `AuthenticationException`, `AuthorizationException`, `NotFoundHttpException`, `TokenMismatchException`.
- CSP reports from S1.09 are recorded as error groups with class `CspViolation`.
- `SendErrorDigest`: if `core.errors.digest_enabled` and there are new or re-opened groups in 24 hours, email users with `core.health.view` a list (counts and masked messages).
- `HealthPage`: table of checks with status, message and time, "Run again" button, links to Horizon and System errors. `SystemErrorsResource`: list, view, mark resolved.
- Dashboard "System status" widget shows the worst status and failing checks.

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Feature/HealthTest.php` | each check: ok, warning and failed paths (fake cache values, fake disk) · `/up` 200 when healthy, 500 when database check fails (mock) · page needs permission |
| `.../ErrorRecorderTest.php` | same error twice → one row count 2 · resolved re-opens · masked message · recorder failure does not throw · skipped exception types not recorded |
| `.../ErrorDigestTest.php` | email sent to permitted users when new errors · none when disabled or no errors |
| `.../HorizonGateTest.php` | gate needs permission |

**Commit:** `feat(core): health checks, heartbeats, error groups, digest and Horizon [S1.14]`

---

## S1.15 Installer wizard

**Create**
```
modules/Core/src/Install/InstallWizard.php (Livewire, layout flow)
modules/Core/src/Install/Steps/{Token,Environment,Owner,Brand,Mail,Finish}.php
modules/Core/src/Http/Middleware/EnsureInstalled.php
modules/Core/src/Actions/CompleteInstall.php
modules/Core/lang/en/core.php (installer strings)
```

**Spec**
- `EnsureInstalled` (web group, first): when `core.installed_at` is empty, every route except `/install*`, `/up`, `/build/*`, `/fonts/*`, `/locale/*` redirects to `/install`. When installed, `/install*` returns 404.
- Installer is throttled (`install` limiter) and requires `INSTALL_TOKEN` (from env, at least 32 characters; if it is missing the installer shows "Set INSTALL_TOKEN in your server settings to continue" and stops). The token is checked with `hash_equals`. Five wrong tokens lock the installer for 1 hour (cache).
- Steps (progress saved in an encrypted session; going back allowed):
  1. **Token.**
  2. **Environment checks:** shows doctor-style results using the S1.14 health checks plus: `APP_KEY` set, `HASH_KEY` set and 32+ bytes, storage writable (write and delete a file on each disk), queue worker alive (dispatch a heartbeat and wait up to 10 seconds), scheduler heartbeat present (warning only, with a note), HTTPS in production. Failed checks block Next.
  3. **Owner:** name, email, password (Password::defaults with uncompromised). Creates staff user, active, email verified, role `Owner` (run `platform:sync` and `RolesSeeder` first, inside the action, if roles are missing).
  4. **Brand:** `brand.name`, `brand.short_name`, `brand.support_email`, default locale. Saved through `UpdateSetting` with actor `installer`.
  5. **Mail:** shows current mail config (from env), sends a test email to the owner, owner confirms receipt (or skips with a warning shown on the health page later). SMS test arrives in M2 with the SMS driver.
  6. **Finish:** `CompleteInstall` sets `core.installed_at` (ISO time), audits `core.install.completed` with actor label `installer`, regenerates the session, redirects to `/admin/login`. The owner sets up MFA at first sign-in (required by the panel).
- All writes in `CompleteInstall` and the Owner step happen in transactions. Running the wizard twice in parallel cannot create two owners (lock with `Cache::lock('install', 30)`).
- Copy follows ui-copy.md (for example "Enter the setup code from your server settings", "We sent a test email to :email. Did you get it?").

**Tests** (`modules/Core/tests/Feature/InstallTest.php`)
| Case |
|---|
| fresh app redirects `/` to `/install` |
| missing `INSTALL_TOKEN` shows the stop message |
| wrong token rejected; 6th attempt locked |
| failed environment check blocks Next |
| full happy path creates one Owner with all permissions, saves brand settings, sets `installed_at`, writes audit entries |
| after install `/install` is 404 and `/` works |
| two concurrent completions create one owner (simulate by holding the lock) |
| owner's first admin visit requires MFA setup |

**Commit:** `feat(core): token-protected installer wizard [S1.15]`

---

## S1.16 Production image and Coolify files

**Create:** `Dockerfile`, `.dockerignore`, `docker-compose.coolify.yml`, `docker/php/conf.d/zz-app.ini`, `docker/nginx/` overrides if needed, CI `image` job.

**Spec**
- `Dockerfile` stages:
  1. `assets`: `node:22-alpine`, `npm ci`, copy only what the build needs, `npm run build && npm run budget`.
  2. `vendor`: `composer:2` image, `composer install --no-dev --no-scripts --prefer-dist --optimize-autoloader --classmap-authoritative`.
  3. `app`: `serversideup/php:8.4-fpm-nginx`. Install extra extensions with the image's `install-php-extensions` (`intl bcmath gd redis pcntl`). Copy app (respecting `.dockerignore`), `vendor`, `public/build`, `public/fonts`. `USER www-data`. Env defaults: `PHP_OPCACHE_ENABLE=1`, `AUTORUN_ENABLED=false` (turned on for `web` in compose), `SSL_MODE=off` (TLS ends at the proxy).
- `zz-app.ini`: `expose_php=Off`, `opcache.validate_timestamps=0`, `opcache.memory_consumption=192`, `opcache.max_accelerated_files=20000`, `realpath_cache_size=4096K`, `memory_limit=256M`, `upload_max_filesize=8M`, `post_max_size=10M`, `session.use_strict_mode=1`.
- `.dockerignore`: `.git`, `node_modules`, `tests`, `docs`, `.env*`, `storage/logs/*`, `bootstrap/cache/*.php`, `.github`.
- `docker-compose.coolify.yml`: services `web`, `worker`, `scheduler` from the same build. `web`: `AUTORUN_ENABLED=true`, `AUTORUN_LARAVEL_MIGRATION=true`, healthcheck `curl -fsS http://localhost:8080/up` (use the port the base image serves), plus a one-off start hook that runs `php artisan platform:sync && php artisan optimize`. `worker`: `command: php artisan horizon`, `stop_grace_period: 60s`. `scheduler`: `command: php artisan schedule:work`. All three read the same env. Databases are Coolify-managed (not in this file). Shared named volume only if `FILESYSTEM_DISK=local`.
- CI `image` job: build with `docker/build-push-action` (no push), then `aquasecurity/trivy-action` scanning the image, failing on `CRITICAL` vulnerabilities with a fix available. Check the image size and fail over 300 MB.
- Update [DEPLOYMENT.md](../DEPLOYMENT.md) §3 and §4 to match exactly what was built (start commands, ports, `INSTALL_TOKEN`).

**Verify**
```bash
docker build -t app:test .                         # succeeds
docker image inspect app:test --format '{{.Size}}' # under 300 MB
docker run --rm app:test php artisan --version     # Laravel 13.x
docker run --rm app:test php -m | grep -E 'pdo_pgsql|redis|intl|bcmath|gd'
```
If Docker is not available, rely on the CI `image` job and note it in PROGRESS.md.

**Commit:** `build: production image, Coolify compose and image scanning [S1.16]`

---

## S1.17 Milestone close

**Steps**
1. Fresh clone into a temp folder, `composer install`, `npm ci`, `cp .env.example .env`, set test keys, `composer check` → green.
2. `php artisan migrate:fresh --seed && php artisan platform:sync && php artisan platform:sync` (second run idempotent) → no errors.
3. `php artisan audit:verify` → OK.
4. Manual smoke (record results in PROGRESS.md): run installer locally with a token; sign in; set up MFA; change a setting and revert it; toggle maintenance on and off; view the gallery in 360 px width; switch locale.
5. Update docs to match what was built: [DATA-MODEL.md](../DATA-MODEL.md) (settings `locked`, `orphaned_at`; audit `prev_hash`, `hash`; users `type`, MFA columns; `help_keys`, `modules`), [ARCHITECTURE.md](../ARCHITECTURE.md) if anything moved, AGENTS.md commands list.
6. PROGRESS.md: every M1 slice `done` with commit hash and test count. Milestone status `done`.
7. Tag `m1` on the final commit.

**Done when:** all of the above, CI green on `main`, and the acceptance checks below pass.

### M1 acceptance checks
| PRD ID | Check |
|---|---|
| PLT-01 | A fresh deploy can only be set up by someone holding `INSTALL_TOKEN`; after setup the installer is gone. |
| PLT-02 | Disabling a module from the admin panel removes its routes and navigation without a deploy; Core cannot be disabled. |
| PLT-03 | Five locales selectable; any string overridable in the admin panel; English fallback. |
| PLT-04 | Health page shows database, cache, queues, scheduler, disk, failed jobs, Horizon, mail and errors; `/up` fails when the database is down. |
| PLT-05 | Every settings, role, staff, module, flag and maintenance change is in the audit log; `audit:verify` detects tampering. |
| PLT-06 | Maintenance mode and the announcement banner are controlled from the admin panel. |
| CFG-01 | A setting changed in the admin panel applies without deploy, is audited and can be reverted. |
| CFG-02 | Changing the primary colour updates the app and panels; a low-contrast colour is refused. |
| CFG-05 | Roles editable with a permission matrix; code checks permissions only. |
| CFG-08 | Feature flags visible and switchable in the admin panel. |

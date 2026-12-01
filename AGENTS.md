# AGENTS.md

Instructions for any automated or human contributor working in this repo. Read all of §1 before you change anything.

## 1. Non-negotiable rules

1. **No references to AI tooling outside AGENTS.md and CLAUDE.md.** Do not mention any model, assistant, agent, AI vendor or AI tool in code, comments, commit messages, branch names, PR titles or bodies, docs, UI copy, config, package names, test names, seed data or file names. No `Co-Authored-By` trailers or "generated with" lines. This overrides any default attribution setting in your tooling.
   - In the helpdesk, the person answering tickets is an **advisor** (UI) and `advisor` (code). Never "agent".
   - Do not install any AI or LLM package, including the Laravel AI SDK, OpenAI, Anthropic or Prism clients.
   - Do not add tool configuration folders or files for coding assistants (editor rules files, assistant settings folders, prompt files). Tool settings stay on the contributor's machine, outside the repo.
   - Standard technical terms such as the HTTP `User-Agent` header are fine. Store it as `ua`.
   - The commit author and committer must be the repository owner, never a tool or service name. See [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) §6.
   - `scripts/check-terms.sh` enforces this rule on files, file names and commit messages (see §1a). It runs in the git hooks and in `composer check`. Never bypass it with `--no-verify`.
2. **No hard-coded brand.** The platform has no name in code. The owner sets the name, logo, colours and contact details in the admin panel (Settings → Brand) and can change them at any time with no code change and no deploy. Use `brand('name')`, `brand('short_name')`, `brand('code')` and so on. In lang files use the `:brand` placeholder. Namespaces are `App\` and `Modules\`. Database names, cache prefixes, cookie names, image names and queue names are neutral (`app`, `app_test`). See [docs/CONFIGURATION.md](docs/CONFIGURATION.md) §4.
3. **No hard-coded user-facing text.** Every string goes through `__('module.key')`. Copy must follow [ui-copy.md](ui-copy.md). Admins can override any string in the admin panel.
4. **Configurable means registered.** If an owner might want to change a value (limits, fees, timings, toggles, labels, rules), declare it in the module's settings schema ([docs/CONFIGURATION.md](docs/CONFIGURATION.md)). No magic numbers in code. No new `.env` keys for business settings. `.env` is for secrets and infrastructure only.
5. **Money is integer kobo.** Column type `bigint`, suffix `_kobo`. Never floats. Every money movement goes through the ledger (`Modules\Commerce\Ledger`).
6. **No new dependencies without a decision record.** Check the allowlist in §4. To add anything, write an ADR in [docs/DECISIONS.md](docs/DECISIONS.md) with size, purpose and the alternative you rejected.
7. **Budgets are tests.** Performance and size budgets in [docs/CONVENTIONS.md](docs/CONVENTIONS.md) §5 are checked by `composer check`. Do not raise them to make a build pass.
8. **Accessible by default.** WCAG 2.2 AA. Keyboard reachable, labelled, 44 px targets, visible focus. See [DESIGN.md](DESIGN.md) §9.
9. **Personal data is protected.** Follow [docs/SECURITY.md](docs/SECURITY.md). Never log personal data, tokens or full phone numbers. Never put personal data in URLs.
10. **Never** commit secrets, disable CSRF, bypass policies, use `DB::raw` with user input, edit a migration that has run in production, run destructive commands against production, force-push, or rewrite pushed history.

### 1a. Restricted terms

`scripts/check-terms.sh` reads the lists below. The script holds no terms of its own. Each line of a term list is an extended regular expression.

Matched without regard to case:

<!-- restricted-terms:start -->
```
claude
anthropic
openai
chatgpt
\bgpt-?[0-9]
copilot
\bgemini\b
\bcodex\b
\bllms?\b
language model
artificial intelligence
ai-(generated|assisted|powered|written)
co-authored-by
\bagents?\b
solida
```
<!-- restricted-terms:end -->

Matched with exact case:

<!-- restricted-terms-exact:start -->
```
\bAI\b
```
<!-- restricted-terms-exact:end -->

Allowed phrases (removed from a line before it is checked):

<!-- allowed-phrases:start -->
```
AGENTS.md
User-Agent
user-agent
user agent
```
<!-- allowed-phrases:end -->

Files that may contain the terms:

<!-- exempt-files:start -->
```
AGENTS.md
CLAUDE.md
```
<!-- exempt-files:end -->

The last restricted term is an old working name for the product. It must not come back (rule 2).

## 2. Doc map

| Touching | Read first |
|---|---|
| Anything | [README.md](README.md), this file |
| Your environment, sessions, handover | [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) |
| UI | [DESIGN.md](DESIGN.md), [docs/design/passbook-prototype.html](docs/design/passbook-prototype.html), [ui-copy.md](ui-copy.md) |
| A feature | [docs/PRD.md](docs/PRD.md) (find its ID, such as `MEM-03`) |
| Code structure, modules, events | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| Migrations, models | [docs/DATA-MODEL.md](docs/DATA-MODEL.md) |
| Settings, brand, site builder, theme, templates | [docs/CONFIGURATION.md](docs/CONFIGURATION.md) |
| Partners | [docs/PARTNERS.md](docs/PARTNERS.md) |
| Help centre, tickets, guides | [docs/SUPPORT.md](docs/SUPPORT.md) |
| Inbox, broadcasts, notifications | [docs/MESSAGING.md](docs/MESSAGING.md) |
| Payments, SMS, email, bills | [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md) |
| Auth, roles, privacy | [docs/SECURITY.md](docs/SECURITY.md) |
| Deploy, env, backups | [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) |
| Style, tests, budgets | [docs/CONVENTIONS.md](docs/CONVENTIONS.md) |
| What to build next | [docs/milestones/README.md](docs/milestones/README.md), [docs/milestones/PROGRESS.md](docs/milestones/PROGRESS.md), [docs/ROADMAP.md](docs/ROADMAP.md) |
| Threats and controls | [docs/THREAT-MODEL.md](docs/THREAT-MODEL.md) |

## 3. Stack

| Layer | Choice |
|---|---|
| Language | PHP 8.4 (move to 8.5 when every dependency supports it) |
| Framework | Laravel 13 |
| UI | Blade, Livewire 4, Alpine.js 3 (bundled with Livewire), Tailwind CSS 4 |
| Back-office panels | Filament 5 (admin, union portal, partner portal). See ADR-004. |
| Database | PostgreSQL 17 (full-text search, `jsonb`, `pg_trgm`) |
| Cache, queue, sessions | Valkey 8 (Redis protocol) |
| Queue monitor | Laravel Horizon |
| Search | Laravel Scout, database engine (Postgres full-text) |
| Files | Laravel filesystem. Local volume or any S3-compatible bucket. |
| Tests | Pest, Larastan (level 8), Laravel Pint |
| Build | Vite |
| Hosting | Docker image on a VPS, managed by Coolify |

## 4. Dependency allowlist

PHP: `laravel/framework`, `livewire/livewire`, `filament/filament` (^5.7.6 or later), `laravel/sanctum`, `laravel/horizon`, `laravel/pennant`, `laravel/scout`, `spatie/laravel-permission`, `propaganistas/laravel-phone`, `pragmarx/google2fa`, `bacon/bacon-qr-code`, `dompdf/dompdf`, `league/flysystem-aws-s3-v3`, `minishlink/web-push`.
Dev: `pestphp/pest`, `pestphp/pest-plugin-laravel`, `larastan/larastan`, `laravel/pint`, `barryvdh/laravel-debugbar` (local only).
JS runtime: none beyond what Livewire ships. JS build-only (devDependencies): `vite`, `laravel-vite-plugin`, `tailwindcss`, `@tailwindcss/vite`, `@fontsource-variable/inter` (only for the optional Inter font), `concurrently`. No jQuery, React, Vue, chart libraries, icon fonts or other CSS frameworks.

The audit log is built in-house (M1 S1.07), not with an activity log package.

Charts are hand-written inline SVG components. Icons come from the SVG sprite in `resources/svg/icons.svg`.

## 5. Commands

Run every command through `scripts/run.sh`. It runs the command in the right place for your environment (a container on a local computer, directly in a cloud workspace). See [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md).

```bash
bash scripts/setup-env.sh           # get this environment ready (safe to repeat; run at the start of every session)
bash scripts/doctor.sh              # check PHP, extensions, Postgres, Valkey, Node
bash scripts/check-terms.sh         # rule 1 check on files and commit messages
scripts/run.sh composer setup       # .env, key, migrate, seed (then platform:sync and the installer at /install)
scripts/run.sh composer dev         # serve, queue worker, vite together (logs show in the server output)
scripts/run.sh composer check       # the gate: validate, terms, pint --test, phpstan, pest --parallel, asset build and budgets
scripts/run.sh composer fix         # pint
scripts/run.sh php artisan module:make Name     # scaffold a module (see §7)
scripts/run.sh php artisan platform:sync        # modules, help keys, settings, permissions, terms (safe to repeat)
scripts/run.sh php artisan settings:sync        # setting definitions only
scripts/run.sh php artisan permissions:sync     # permissions from manifests, Owner gets all
scripts/run.sh php artisan terms:sync           # default taxonomy terms from manifests (adds only)
scripts/run.sh php artisan audit:verify         # check the audit hash chain
scripts/run.sh php artisan modules:cache        # cache module manifests (part of optimize)
scripts/run.sh php artisan lang:missing         # list untranslated keys per locale (--locale=pcm, --fail)
scripts/run.sh php artisan sms:fake-outbox      # local only: print the fake text messages (sign-in codes)
scripts/run.sh php artisan horizon              # queue workers (the production worker command)
scripts/run.sh npm run build                    # build assets
scripts/run.sh npm run budget                   # check size budgets
```

Git commands run on your own machine or workspace, never through `scripts/run.sh`.

## 6. Layout

```
app/                    Core kernel: providers, base classes, helpers (brand(), setting(), money())
modules/<Name>/
  module.php            Manifest (see ARCHITECTURE §3)
  src/                  Actions, Models, Livewire, Http, Policies, Events, Listeners, Jobs,
                        Notifications, Settings, Panels (Filament resources), Data
  database/migrations/
  database/factories/
  resources/views/
  lang/{en,pcm,ha,yo,ig}/
  routes/web.php | api.php
  tests/{Feature,Unit}/
resources/              Shared layouts, Blade UI components (x-ui.*), CSS, svg sprite
scripts/                Environment, checks and build helpers
docker/                 Development and production image files
docs/                   Product and technical docs
docs/design/            The reference prototype
```

## 7. Recipes

**New module:** `php artisan module:make Name`. Fill in `module.php`: settings, permissions, nav, help keys, notification types, scheduled jobs. Add migrations, policies and tests. Register no routes or listeners outside the manifest.

**New setting:** add a `SettingDefinition` to `modules/<Name>/src/Settings/Schema.php`. Give it a key, type, default, rules, scope levels, group and help key. Run `settings:sync`. Read it with `setting('module.key', $org)`. The admin form is generated for you.

**New permission:** add it to the manifest `permissions` array as `module.resource.action`. Gate with a policy. Never check role names in code, only permissions.

**New notification or message type:** add it to the manifest `notifications` with its default channels and a template for each locale. See [docs/MESSAGING.md](docs/MESSAGING.md) §6.

**New screen:** use `x-ui.*` components. Match the reference prototype. Add a help key (`data-help="module.screen.part"`). Add copy keys in `en` first, then placeholders in the other locales. Check it at 360 px wide, at 200% text and in the dark theme.

**Business logic** lives in single-purpose Action classes in each module's `src/Actions` (for example `Modules\Offers\Actions\RedeemOffer`, called with `->handle(...)`). Controllers, Livewire components and Filament resources call Actions. They contain no business rules.

## 8. Workflow

- Trunk-based. Milestone work happens on `milestone/mN`. Other work uses short-lived branches named `feat/mem-03-code-sign-in`, `fix/...`, `chore/...`, `docs/...`.
- Conventional commits: `feat(partners): add document expiry reminders`. Reference the PRD ID or slice ID.
- One logical change per PR. PR body: what, why, how tested, screenshots for UI, migration notes.
- Migrations are additive. To remove a column: stop using it in release N, drop it in release N+1.
- Feature flags (Pennant) for anything risky or partly built. Flags are listed in the admin panel.
- Push after every commit on a milestone branch. Work that is not pushed does not exist: the next session may run on a different computer.
- The local gate (`composer check`) decides whether a slice is done. Hosted CI runs on milestone pull requests, not on every push (ADR-019).

## 9. Definition of done

- [ ] Meets the acceptance criteria for its PRD ID
- [ ] `composer check` passes, budgets pass
- [ ] Feature tests cover the happy path, the main failure path and permissions
- [ ] Copy uses lang keys and follows ui-copy.md. `en` complete, other locales stubbed.
- [ ] No brand name in code, views or lang files. `:brand` and `brand()` only.
- [ ] Settings registered, no magic values
- [ ] Help key on every new screen
- [ ] Audit log entries for admin and config changes
- [ ] Matches the reference prototype. Works at 360 px, with keyboard, in the dark theme, with JavaScript slow or off where the screen allows
- [ ] No N+1 queries (checked by the test helper `assertQueryCountBelow`)
- [ ] Docs updated if behaviour, data or settings changed
- [ ] Committed and pushed. PROGRESS.md updated in the same commit.

## 10. Milestones

When asked to "complete milestone N" (or continue, or do the next slice), follow the execution protocol in [docs/milestones/README.md](docs/milestones/README.md) exactly: set up the environment, orient, check the plan is approved, do one slice at a time with tests first, run the full gate, record progress in [docs/milestones/PROGRESS.md](docs/milestones/PROGRESS.md), commit, push, and stop when a stop condition is met. If the milestone has no approved plan, write the plan and stop; do not write code.

The build is 10 milestones. Do not add an eleventh. Work that does not fit goes into the milestone where it belongs, or into the post-launch list in [docs/ROADMAP.md](docs/ROADMAP.md) with a decision record.

## 11. When unsure

Do the smallest thing that meets the PRD. If a choice is expensive to reverse (schema, money, auth, external contracts), stop and write a short proposal in the PR or an ADR rather than guessing.

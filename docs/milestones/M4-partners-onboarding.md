# M4 — Partners I: onboarding

**Status:** approved (owner, 2026-12-01)
**Goal:** a business applies on a phone in about 3 minutes, confirms its email and phone by code, and lands on a setup checklist in the partner portal that shows what is left, why, how long it takes and whether it blocks going live; its business details fill themselves from a CAC lookup, its tax number and bank account are checked against its legal name (with a document upload whenever a check cannot run), it uploads documents with expiry dates and gets reminders, adds brands and locations one by one or from a CSV or XLSX file, reads a plain summary and signs the partner agreement (a PDF copy is emailed), and sends itself for review; platform staff build the requirement sets per partner type, tier, category and state, write agreement versions, and can set up a partner on its behalf and hand it over with "Invite to finish".

**Covers:** PTR-01, PTR-02, PTR-03, PTR-04, PTR-06, PTR-13, and the M4 parts of PTR-08 (partner users and partner roles; the cashier screen and staff per location arrive in M5), CFG-05 (partner roles in the roles editor), CFG-01 (Partners settings) and PLT-07 (new screens, emails and the agreement PDF read the brand).
**Target weeks:** 21 Dec – 23 Dec 2026 and 4 Jan – 8 Jan 2027. No sessions 24 Dec – 3 Jan (ROADMAP). S4.01–S4.07 are planned for the first three days.
**Assumes:** M3 merged (`61cacb2`); ADR-009 (single database), ADR-013 (dompdf for PDFs), ADR-014 and ADR-023 (CSP-safe Livewire and Filament: native selects, no JavaScript select, no Filament or Livewire file upload, no global search), ADR-025 (the driver pattern used for SMS), ADR-028 (roles carry a context; `partner` is reserved), ADR-029 (Alpine production image), ADR-032 (XLSX without a package), ADR-033 (private files and native multipart uploads). New decisions recorded with this plan, all `proposed`: ADR-037 (partner records and partner scope), ADR-038 (partner users, partner roles and portal sign-in), ADR-039 (requirement sets and the setup checklist), ADR-040 (identity-check driver contract, Dojah first), ADR-041 (partner documents and public images), ADR-042 (agreements as legal records), ADR-043 (partner bank accounts).

Follow the execution protocol in [README.md](README.md) for every slice. Do the slices in order. Commands are written without a prefix; run each through `scripts/run.sh` ([DEVELOPMENT.md](../DEVELOPMENT.md)), except `git` and `bash scripts/*.sh`.

**Must-have slices:** S4.01–S4.16, S4.18, S4.19, S4.22–S4.25. **Can-follow slices:** S4.17 (bank account: no partner is paid before M7, and no default set asks for one except group buy suppliers), S4.20 and S4.21 (bulk location import: chains can add locations one at a time until then). All stay inside M4.

**Order changes from the outline, with reasons.** Outline item 10 (partner portal panel shell) moves up to S4.04, because the apply flow lands people on the checklist inside the portal and every later partner screen is a portal page. Item 1 (tables and policies) is split into the taxonomy and module (S4.01), partner, brand and location tables with the partner scope (S4.02), and partner users and roles (S4.03). Item 2 (apply) is split into the form and account (S4.05), confirming email and phone (S4.06) and duplicates with "Join your team's account" (S4.07). Item 3 is split into the requirement data and matching (S4.08) and the admin builder (S4.09). Item 4 is split into the engine (S4.10) and the checklist home with the simple task pages (S4.11). Item 6 (documents) comes before item 5 (checks), because a failed check falls back to a document upload; it is split into upload (S4.12) and expiry with reminders (S4.13). Item 5 is split into the interface and fake (S4.14), the first real driver (S4.15), CAC and TIN tasks (S4.16) and the bank account (S4.17). Item 7 is split into brands and logos (S4.18), locations (S4.19), moving the M3 CSV and XLSX readers to Core so Partners does not depend on Members (S4.20) and the bulk import (S4.21). Item 8 is split into agreement versions (S4.22) and signing with the PDF (S4.23). Item 9 is S4.24. Every outline item stays in M4.

**Left for later milestones (named so nothing is lost):** the offer builder task "Your first deal" (M5, S5 offer builder adds a requirement type `offer` and adds it to the default sets); team invitations and staff per location (M5, outline item 7; M4 builds only the `partner_user` tables and approving "Join your team's account" requests); review checklists, change rules and the review queue (M5); the reach estimator on the "For partners" page (site builder, M10); the taxonomy editor for partner types and categories (CFG-09, M10: M4 ships the default terms); the map pin on locations (M10 with the integrations screen: M4 takes typed coordinates); training quizzes (M9 help centre: M4 training tasks are "read this and tick"); phone sign-in for cashiers and managers (M5 with the cashier screen).

## Names used across slices

| Thing | Name |
|---|---|
| Module | `Partners` (key `partners`, made in S4.01 with `module:make`; `requires: [Core, Identity, Messaging]`, `can_disable: false`). Code under `modules/Partners/src/{Actions,Agreements,Audit,Checks,Checklist,Data,Enums,Events,Exceptions,Health,Http,Jobs,Listeners,Locations,Models,Notifications,Panels/Admin,Panels/Partner,Policies,Requirements,Settings,Support}`. Taxonomy terms live in Core (`Modules\Core\Taxonomy`); the CSV and XLSX readers move to Core in S4.20 (`Modules\Core\Tabular`); public images are served by Core (`Modules\Core\Media`, S4.18). |
| Public routes (main host, `web` group) | `/partners/apply` (GET `partners.apply`, POST `partners.apply.store` with `throttle:public-form`), `/partners/apply/not-eligible` (`partners.apply.not_eligible`), `/partners/apply/check` (`partners.apply.duplicates`), `/partners/apply/join` (POST `partners.apply.join`), `/partners/apply/different` (POST `partners.apply.different`), `/partners/apply/asked` (`partners.apply.asked`), `/partners/confirm` (`partners.confirm`) and its POSTs (S4.06). No URL carries personal data. Public image route `/m/{media ulid}/{variant}` (`core.media.public`, S4.18). |
| Partner portal | Filament panel `partner` (`App\Providers\Filament\PartnerPanelProvider`, S4.04): path `/partner` on the main host, or the host in the new setting `core.hosts.partner`. Tenant `Partner` by `ulid` (`/partner/{ulid}`). Pages, resources and widgets from manifests `panels.partner` / `widgets.partner`; plain controller routes from the new manifest route group `partner` (`routes/partner.php`), loaded by `SharedPanelSetup::moduleRoutes('partner')` inside the authenticated tenant group, so names are `filament.partner.` plus the name in the file and URLs `/partner/{tenant}/...`. Every resource sets `$isScopedToTenant = false` and no global search; access checks use `PartnerAccess::allows($user, $permission, Filament::getTenant())`. Every page has a `HELP_KEY`. Nav in M4: Home, Business, Brands, Locations, Team requests (later milestones add Deals, Check a code, Redemptions, Billing and the rest of PARTNERS.md §8). |
| Admin | Nav group `partners.nav.partners` ("Partners"): Partners (S4.24), Requirements (S4.09), Agreements (S4.22). Settings page `admin/settings/partners` (generated). |
| Partner scope | `Modules\Partners\Support\PartnerContext` (scoped singleton: `none()`, `partner(Partner)`, `denied()`), `Modules\Partners\Scopes\PartnerScope`, `Modules\Partners\Concerns\BelongsToPartner` (column `partner_id`; `Partner` itself scopes on `id`). The partner portal sets `partner(tenant)` (`ApplyTenantPartnerContext`); everything else runs with `none()`; admin pages check platform permissions (ADR-037). |
| Permissions | Platform: `partners.partners.view`, `partners.partners.manage`, `partners.applications.review`, `partners.requirements.manage`, `partners.requirements.waive`, `partners.checks.view`, `partners.agreements.manage`, `partners.settings.manage`. Partner context (new manifest key `partner_permissions`, each also in `permissions`): `partners.portal.access`, `partners.business.manage`, `partners.brands.manage`, `partners.locations.manage`, `partners.agreements.sign`, `partners.bank.manage`, `partners.team.manage`. |
| Roles | Partner-context role templates (`roles.context = partner`, no organisation), held through `partner_user.role_id`, never through `model_has_roles` (ADR-038): **Partner owner** (all seven partner permissions), **Business manager** (portal, business, brands, locations), **Partner finance** (portal, bank), **Cashier** (portal only until M5), **Developer** (portal only until M7). The names avoid the existing platform roles `Owner` and `Finance` and the platform role `Partner manager` (SECURITY §3), which `RolesSeeder` now seeds with `core.admin.access`, `partners.partners.view`, `partners.partners.manage`, `partners.applications.review`, `partners.requirements.waive`, `partners.checks.view`. Compliance also gets `partners.checks.view`. |
| Settings | `modules/Partners/src/Settings/Schema.php`, permission `partners.settings.manage`, scope `platform` only (partners are not in the organisation tree). Groups `partners.apply`, `partners.portal`, `partners.requirements`, `partners.documents`, `partners.checks`, `partners.locations`, `partners.agreements`; labels under `core.settings.groups.partners_*`. Keys in each slice. |
| Audit actions | `Modules\Partners\Audit\PartnersAuditAction` (interface like `OrgsAuditAction`), names `partners.<subject>.<verb>`. Audit `before`, `after` and `meta` keys never contain a substring that `Mask::SENSITIVE_KEY` masks: `pass`, `token`, `secret`, `code`, `otp`, `pin`, `cookie`, `staff_no`, `ippis`, `tin`, `account_no`, `bvn`, `nin`, `api_key`, `authoris`. Words that contain one and so must not be keys: `opening`, `signing`, `running`, `warning` (`nin`), `mapping`, `typing`, `shipping` (`pin`), `setting`, `existing`, `listing`, `waiting`, `starting`, `rating` (`tin`), `passed` (`pass`), `postcode`, `bank_code` (`code`). The TIN is a partner field: its key in any audit or log is `tax_number_set` (true or false), never its value. Use `status`, `reason`, `type`, `partner` (ulid), `requirement` (key), `set` (ulid), `version`, `count`, `rows`, `value`, `old`, `new`, `role`, `user` (ulid), `flags`, `score`, `driver`, `check` (ulid), `result`, `media` (ulid), `agreement` (ulid), `brand` (ulid), `location` (ulid), `email` (masked). |
| Hashes and masks | TIN: `Hasher::hash(TaxNumber::normalise($tin), 'partner_tin')`, shown as `TaxNumber::mask()` (`1234•••78`). Bank account number: `Hasher::hash($nuban, 'bank_account_no')`, shown as last 4. Check inputs: `Hasher::hash($type.':'.$normalised, 'partner_check')`. Contact phones: `PhoneNumber::hash()`. Logs hold ulids, statuses and counts only. |
| Queues | `ResyncRequirementSet`, `BuildAgreementPdf` on `bulk`; partner emails and texts on `messages`. Identity checks run in the request (timeout `partners.checks.timeout_seconds`), never in tests' network. |
| Test helpers (`tests/TestCase.php`, `tests/Concerns/PartnerScopeAssertions.php`) | `partner(array $attributes = [], string $status = 'draft'): Partner` (S4.02; type `local_business`, category `pharmacy`, state `LA`, a primary brand), `partnerUser(Partner $partner, string $role = 'Partner owner', array $attributes = []): User` and `asPartnerUser(Partner $partner, string $role = 'Partner owner'): User` (S4.03/S4.04; active partner account with an authenticator app; the second signs in, makes the partner panel current and sets the tenant), `assertCannotSeeAcrossPartners(string $model, Closure $make)` (S4.02), `requirementSet(array $requirements, array $appliesTo = [], int $priority = 100): RequirementSet` (S4.08), `fakeChecks(): FakeCheckDriver` (S4.14), `documentUpload(string $type = 'pdf', int $kb = 200): UploadedFile` (S4.12). |
| Migration dates | `2026_12_21_*` to `2026_12_23_*` (S4.01–S4.07), `2027_01_04_*` to `2027_01_08_*` (S4.08–S4.24), numbered as given in each slice. |
| Icons | No new member-app sprite icons. Public apply pages use the existing `building`, `check-circle`, `alert`, `phone`, `lock`. Partner portal and admin pages use Filament's Heroicons (`Heroicon::OutlinedHome` home, `OutlinedBuildingStorefront` business and partners, `OutlinedSwatch` brands, `OutlinedMapPin` locations, `OutlinedUserPlus` team requests, `OutlinedClipboardDocumentCheck` requirements, `OutlinedDocumentText` agreements). |
| Copy | `modules/Partners/lang/{en,pcm,ha,yo,ig}/partners.php`; `en` complete, other locales stubbed with the English line (counted as missing by `lang:missing`). `ui-copy.md` §9 `partners.*` rows extended by each slice with the lines quoted in it. |

## Slice list

| ID | Slice | Depends on |
|---|---|---|
| S4.01 | Partners module, taxonomy terms (partner types and categories) | M3 |
| S4.02 | Partner, brand and location tables, partner scope | S4.01 |
| S4.03 | Partner users, partner roles, `PartnerAccess` and policies | S4.02 |
| S4.04 | Partner portal panel shell (Filament `partner` panel) | S4.03 |
| S4.05 | Apply flow I: application form, restricted categories, account and draft partner | S4.04 |
| S4.06 | Apply flow II: confirm email and phone by code | S4.05 |
| S4.07 | Apply flow III: duplicate detection and "Join your team's account" | S4.06 |
| S4.08 | Requirement sets: tables, matching and merging, versions, default sets | S4.07 |
| S4.09 | Requirements builder (admin) | S4.08 |
| S4.10 | Setup checklist engine: partner requirements, statuses, blocking rules, sync, send for review | S4.09 |
| S4.11 | Checklist home and simple task pages (fields, questions, training): save and resume | S4.10 |
| S4.12 | Documents: private upload of PDFs and images, task page, downloads | S4.11 |
| S4.13 | Document expiry and reminders | S4.12 |
| S4.14 | Identity check interface, fake driver, settings, `partner_checks`, health check | S4.13 |
| S4.15 | First real identity-check driver (Dojah) | S4.14 |
| S4.16 | CAC and TIN tasks: auto-fill, confirm or correct, risk flags, fallback to upload | S4.15 |
| S4.17 | Bank account with name match (can-follow) | S4.16 |
| S4.18 | Brands: logo and description, public images, multi-brand | S4.17 |
| S4.19 | Locations: one or many, opening and holiday hours | S4.18 |
| S4.20 | CSV and XLSX readers move to Core (can-follow) | S4.19 |
| S4.21 | Bulk location import with mapping, validation, duplicates and preview; export (can-follow) | S4.20 |
| S4.22 | Agreements I: versions, plain summary and what changed (admin) | S4.21 |
| S4.23 | Agreements II: signing, PDF copy (dompdf), new versions and re-signing | S4.22 |
| S4.24 | Assisted onboarding: staff set up a partner, invite to finish, hand over, waive | S4.23 |
| S4.25 | Milestone close: regression, docs, smoke | S4.24 |

If a can-follow slice is skipped for time, mark it `todo` with the reason in PROGRESS.md and carry on: S4.18 then depends on S4.16, and S4.22 on S4.19. Nothing in a must-have slice reads what a can-follow slice builds, except the bank account requirement type, whose task row shows "Not available yet" (`partners.checklist.not_ready`) until S4.17 registers its task handler.

---

## S4.01 Partners module and taxonomy terms

**Goal:** the Partners module exists with its settings, audit names and copy files; partner types and categories are taxonomy terms that modules declare as defaults and `platform:sync` adds (never changes or deletes), so the apply form and requirement sets can list them (PARTNERS.md §4, ADR-037).

**Create**
```
modules/Partners/module.php
modules/Partners/src/PartnersServiceProvider.php
modules/Partners/src/Settings/Schema.php                 (groups filled by later slices)
modules/Partners/src/Audit/PartnersAuditAction.php
modules/Partners/routes/web.php                          (empty until S4.05)
modules/Partners/lang/{en,pcm,ha,yo,ig}/partners.php
modules/Core/database/migrations/2026_12_21_000001_create_terms_table.php
modules/Core/database/factories/TermFactory.php
modules/Core/src/Taxonomy/Term.php                       model
modules/Core/src/Taxonomy/Terms.php                      options(), find(), findOrFail()
modules/Core/src/Taxonomy/SyncTerms.php                  action
app/Console/Commands/TermsSyncCommand.php                terms:sync
```

**Change**
- `app/Support/Modules/ManifestValidator.php` and `ModuleManifest.php`: new optional key `terms` (map of taxonomy name `^[a-z_]+$` to a list of `{slug: ^[a-z0-9_]+$, name: lang key, sort?: int, icon?: string}`; a slug may appear once per taxonomy across all manifests, else `InvalidManifest`).
- `app/Console/Commands/PlatformSyncCommand.php`: `FOLLOW_UP` adds `terms:sync` after `permissions:sync`.
- `modules/Core/tests/Unit/ManifestValidatorTest.php`: cases for `terms`.
- `modules/Partners/module.php`: `terms` = `partner_type` (`local_business`, `chain`, `national_brand`, `online_only`, `regulated`, `group_buy_supplier`) and `partner_category` (`pharmacy`, `groceries`, `restaurants`, `transport`, `telecoms`, `health_insurance`, `insurance`, `education`, `clothing`, `electronics`, `banking`, `lending`, `betting`, `alcohol`, `other`), names `partners.terms.{taxonomy}.{slug}`.
- `docs/DATA-MODEL.md` (`terms` as built; `taxonomies` is not a table: the taxonomy is a column), `docs/CONFIGURATION.md` §8 (default terms from manifests until the M10 editor), `docs/ARCHITECTURE.md` §3 (manifest key `terms`), `AGENTS.md` §5 (`terms:sync`).

**Spec**
- `terms`: `id`, `ulid` unique, `taxonomy` varchar(40), `slug` varchar(80), `name` jsonb not null (locale → text), `parent_id` nullable FK terms restrict, `sort` integer default 0, `icon` varchar(40) nullable, `active` boolean default true, `meta` jsonb default `{}`, timestamps. Unique (`taxonomy`, `slug`); index (`taxonomy`, `active`, `sort`). Platform data, not scoped.
- `Term` (`HasUlids`, route key `ulid`, nothing fillable): `label(?string $locale = null): string` = `name[locale] ?? name[en] ?? slug`.
- `Terms::options(string $taxonomy): array<string, string>` — active terms of the taxonomy, slug → label in the request locale, ordered by `sort`, then label; one query per request per taxonomy (`once()`). `find(string $taxonomy, string $slug): ?Term`, `findOrFail(...)`: `ModelNotFoundException`.
- `SyncTerms::handle(ModuleRegistry $registry): int` — inserts each declared term whose (`taxonomy`, `slug`) is missing, with `name` = the lang key resolved in each locale of `core.locales` (`__($key, [], $locale)`), `sort` as declared (else its position × 10); returns the number inserted. Existing rows are never changed (owners will edit names in M10); terms no manifest declares are left alone. `terms:sync` prints "Terms synced (N added)."
- Partners manifest: `requires`, `can_disable: false`, `providers`, `routes.web`, `settings`, `terms`, empty `permissions` (S4.03 fills them), `help_keys` (later slices add).
- `PartnersAuditAction`: constants added by the slices that use them.
- Lang `en`: `partners.module.label` "Partners", `partners.nav.partners` "Partners", the 21 term names ("Local business", "Chain", "National brand", "Online only", "Regulated business", "Group buy supplier"; "Pharmacy", "Groceries and food", "Restaurants", "Transport", "Phone and data", "Health insurance (HMO)", "Insurance", "Schools and education", "Clothing", "Electronics", "Banking", "Lending", "Betting", "Alcohol", "Other").

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Feature/Taxonomy/SyncTermsTest.php` | inserts declared terms with names in every locale · running twice adds nothing · a renamed term (name edited in the database) is not overwritten · a term no manifest declares is kept · `platform:sync` runs it |
| `modules/Core/tests/Feature/Taxonomy/TermsTest.php` | options lists active terms of one taxonomy by sort · inactive left out · label falls back to English, then the slug · one query for two calls (`assertQueryCountBelow(2)`) · unique (taxonomy, slug) enforced by the database |
| `modules/Core/tests/Unit/ManifestValidatorTest.php` | `terms` accepted · bad slug, bad taxonomy name and a slug declared twice refused |
| `modules/Partners/tests/Feature/PartnersModuleTest.php` | module registered, cannot be disabled · partner types and categories present after `platform:sync` · every Partners lang file exists in five locales |

**Verify**
```bash
php artisan migrate                 # terms created
php artisan platform:sync           # "Terms synced (21 added)"
php artisan platform:sync           # "Terms synced (0 added)"
php artisan test --filter='SyncTerms|TermsTest|ManifestValidator|PartnersModule'   # all pass
composer check                      # green; test count above 1450
```

**Gotchas:** `module:make Partners` writes the module skeleton; check it adds nothing outside `modules/Partners` and remove any example files it makes that this slice does not list. `core.locales` may not hold all five locales on a test install: resolve names for the configured locales and fall back to English when reading.

**Commit:** `feat(partners): partners module and taxonomy terms [S4.01]`

---

## S4.02 Partner, brand and location tables, partner scope

**Goal:** partners, their brands and their locations are stored with the columns M4 needs (and the ones DATA-MODEL reserves for M5–M7), every partner-owned row is limited to the current partner in the portal by one scope, and a scope leak helper checks it (ADR-037).

**Create**
```
modules/Partners/database/migrations/2026_12_21_000002_create_partners_table.php
modules/Partners/database/migrations/2026_12_21_000003_create_partner_brands_table.php
modules/Partners/database/migrations/2026_12_21_000004_create_partner_locations_table.php
modules/Partners/database/factories/{PartnerFactory,PartnerBrandFactory,PartnerLocationFactory}.php
modules/Partners/src/Models/{Partner,PartnerBrand,PartnerLocation}.php
modules/Partners/src/Enums/{PartnerStatus,PartnerTier,PartnerFlag,LocationStatus,CacType}.php
modules/Partners/src/Support/{PartnerContext,PartnerContextMode,TaxNumber,CacNumber}.php
modules/Partners/src/Scopes/PartnerScope.php
modules/Partners/src/Concerns/BelongsToPartner.php
modules/Partners/src/Actions/FlagPartner.php
tests/Concerns/PartnerScopeAssertions.php
```

**Change**
- `modules/Partners/src/PartnersServiceProvider.php`: `PartnerContext` as a scoped singleton.
- `tests/TestCase.php`: `partner()` helper; `use PartnerScopeAssertions`.
- `docs/DATA-MODEL.md` Partners (`partners`, `partner_brands`, `partner_locations` as built), ADR-037.

**Spec**
- `partners`: `id`, `ulid` unique, `trading_name` varchar(150) not null (the business name typed at apply), `legal_name` varchar(200) nullable, `type_term_id` FK terms restrict, `category_term_id` FK terms restrict, `state` char(2) not null (check: `NigerianStates::CODES`), `locations_estimate` integer not null default 1 (check 1–100000), `status` text not null default `draft` (check: `PartnerStatus`), `tier` text not null default `standard` (check: `standard`, `trusted`, `strategic`), `cac_no` varchar(20) nullable (normalised), `cac_type` text nullable (check `rc`, `bn`, `it`), `cac_registered_on` date nullable, `registered_address` varchar(300) nullable, `tin` text nullable (encrypted cast), `tin_hash` char(64) nullable, `website` varchar(255) nullable, `owner_name` varchar(150) nullable, `owner_role` text nullable (check `owner`, `director`, `partner`, `manager`), `contact_name` varchar(120) not null, `contact_email` varchar(254) not null, `contact_phone_e164` varchar(16) not null, `contact_phone_hash` char(64) not null, `contact_phone_confirmed_at` timestamptz nullable, `flags` jsonb not null default `[]`, `health_score` smallint nullable, `health_band` text nullable (M7), `account_manager_id` nullable FK users null on delete, `commission_model` jsonb nullable (M7), `submitted_at`, `review_due_at`, `went_live_at` timestamptz nullable, `assisted` boolean default false, `created_by_user_id` nullable FK users null on delete, `handed_over_at` timestamptz nullable, `meta` jsonb default `{}`, timestamps, `deleted_at`. Indexes (`status`, `review_due_at`), (`contact_phone_hash`), (`cac_no`), (`tin_hash`), GIN `partners_trading_name_trgm` on `lower(trading_name) gin_trgm_ops` (`DB::statement`; `pg_trgm` exists since S3.01).
- `partner_brands`: `id`, `ulid` unique, `partner_id` FK partners cascade, `name` varchar(150), `slug` varchar(80), `logo_media_id` nullable FK media null on delete, `description` jsonb default `{}` (locale → text, at most `PartnerBrand::DESCRIPTION_MAX` = 500 characters each), `category_term_ids` jsonb default `[]` (term ids of taxonomy `partner_category`, checked by the action that writes them), `is_primary` boolean default false, timestamps. Unique (`partner_id`, `slug`); partial unique (`partner_id`) where `is_primary`.
- `partner_locations`: `id`, `ulid` unique, `partner_id` FK partners cascade, `brand_id` nullable FK partner_brands null on delete, `name` varchar(150), `address` varchar(300), `state` char(2) (check), `lga` varchar(80) nullable, `lat` numeric(9,6) nullable, `lng` numeric(9,6) nullable (check: both null or both set, lat 4–14, lng 2.5–15: Nigeria's box), `phone_e164` varchar(16) nullable, `hours` jsonb not null default `{}`, `holiday_hours` jsonb not null default `[]`, `status` text default `active` (check `active`, `closed`), `external_ref` varchar(80) nullable, `address_key` char(40) not null, timestamps. Partial unique (`partner_id`, `external_ref`) where `external_ref is not null`; indexes (`partner_id`, `address_key`), (`state`).
- `Partner` (`HasUlids`, `SoftDeletes`, `BelongsToPartner` on column `id`, route key `ulid`, nothing fillable: actions use `forceFill`): `type()`, `category()` (Term), `brands()`, `primaryBrand()`, `locations()`, casts (`tin` encrypted, enums, `flags` array, dates immutable), `hasFlag(PartnerFlag): bool`, `isEditable(): bool` (status `draft` or `changes_requested`), `isLive(): bool` (`live` or `paused`). `PartnerBrand` and `PartnerLocation` use `BelongsToPartner`.
- `PartnerStatus`: `draft`, `submitted`, `in_review`, `changes_requested`, `approved`, `live`, `paused`, `suspended`, `offboarded` (M4 uses `draft` and `submitted`), with `label()` (`partners.status.*`).
- `PartnerFlag`: `duplicate_phone`, `duplicate_name`, `duplicate_cac`, `restricted_words`, `name_mismatch`, `cac_corrected`, `new_business` (`label()` for M5's review screen). `FlagPartner::handle(Partner $partner, PartnerFlag $flag, array $detail = []): void` — appends `{flag, at, detail}` once per flag (a second call with the same flag changes nothing); `detail` holds only ulids, scores and statuses.
- `TaxNumber::normalise(string): string` (digits only; a TIN with a dash `12345678-0001` keeps the digits), `valid(string): bool` (8 to 14 digits after normalising), `hash()`, `mask()` (first 4, `•••`, last 2). `CacNumber::normalise(string $raw, CacType $type): string` (upper case, spaces removed, prefix `RC`, `BN` or `IT` added when missing: `"123456"` + rc → `RC123456`), `valid()` (prefix then 1–8 digits).
- `PartnerContext`: `none()`, `partner(Partner)`, `denied()`, `mode()`, `partnerId()`. `PartnerScope`: none → no filter; partner → `where({column}, id)`; denied → nothing. Rows are created with an explicit `partner_id`; the scope never fills it.
- `address_key` = `sha1(lower(normalised name).'|'.lower(normalised address).'|'.state)`, set by `PartnerLocation::booted()` saving hook (normalised = trimmed, runs of spaces and punctuation collapsed).
- `assertCannotSeeAcrossPartners(string $model, Closure(Partner): Model $make)`: two partners A and B, two rows each; `partner(A)` sees only A's (get, count, find), `denied` sees none, `none` sees all.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/PartnerRecordTest.php` | status and tier checks refuse unknown values · state check · `tin` stored encrypted (raw column is not the number) · soft delete · lat without lng refused, a point outside Nigeria refused · primary brand unique per partner · location `address_key` ignores case and extra spaces |
| `modules/Partners/tests/Feature/PartnerScopeTest.php` | `assertCannotSeeAcrossPartners` for `Partner`, `PartnerBrand` and `PartnerLocation` · scope off with `none()` (console, queue) |
| `modules/Partners/tests/Unit/TaxNumberTest.php` | normalise, valid lengths, mask, hash stable |
| `modules/Partners/tests/Unit/CacNumberTest.php` | prefix added per type, spaces removed, upper case, invalid shapes refused |
| `modules/Partners/tests/Feature/FlagPartnerTest.php` | adds a flag with time and detail · same flag twice is stored once · detail keeps no names |

**Verify**
```bash
php artisan migrate                                                 # three tables, trigram index
php artisan test --filter='PartnerRecord|PartnerScope|TaxNumber|CacNumber|FlagPartner'   # all pass
composer check                                                      # green
```

**Gotchas:** the trigram index needs `gin_trgm_ops` from `pg_trgm`; the migration must run after `2026_12_14_000001_enable_pg_trgm_extension` (it does, by date). Jsonb comparisons in tests: use `toEqual` (Postgres reorders keys).

**Commit:** `feat(partners): partner, brand and location tables with partner scope [S4.02]`

---

## S4.03 Partner users, partner roles, `PartnerAccess` and policies

**Goal:** people belong to a partner with one partner role each; "may this person do X for this partner" has one answer (`PartnerAccess`), partner roles never count on the platform or in a union, and owners can edit partner roles in the roles editor (CFG-05, ADR-038).

**Create**
```
modules/Partners/database/migrations/2026_12_21_000005_create_partner_user_table.php
modules/Partners/database/migrations/2026_12_21_000006_create_partner_user_locations_table.php
modules/Partners/src/Models/PartnerUser.php
modules/Partners/src/Enums/PartnerUserStatus.php          active, removed
modules/Partners/src/Support/PartnerAccess.php
modules/Partners/src/Support/PartnerRoles.php             names and lookups
modules/Partners/src/Actions/AddPartnerUser.php
modules/Partners/src/Policies/{PartnerPolicy,PartnerBrandPolicy,PartnerLocationPolicy}.php
```

**Change**
- `app/Support/Modules/ManifestValidator.php`, `ModuleManifest.php`: key `partner_permissions` (each must also be in `permissions`, like `org_permissions`).
- `modules/Identity/src/Support/PermissionLabels.php`: `RoleContext::Partner` lists the manifests' `partner_permissions` (was `[]`). `modules/Identity/src/Panels/Admin/Resources/RoleResource.php`: the context choice for a new role offers Partner; the matrix of a partner role lists only partner permissions (as for organisation roles).
- `modules/Partners/module.php`: `permissions` (all fifteen), `partner_permissions` (seven).
- `database/seeders/RolesSeeder.php`: `PARTNER_ROLES` (five templates, context `partner`) and the platform role `Partner manager`; Compliance gains `partners.checks.view` (additive; running twice changes nothing).
- `tests/TestCase.php`: `partnerUser()`.
- `docs/SECURITY.md` §2 and §3 (partner roles as built), `docs/DATA-MODEL.md` Identity (`partner_user` as built: `role_id`, not a role text), ADR-038.

**Spec**
- `partner_user`: `id`, `partner_id` FK partners cascade, `user_id` FK users cascade, `role_id` FK roles restrict, `status` text default `active` (check), `all_locations` boolean default true, `invited_by_user_id` nullable FK users null on delete, timestamps. Unique (`partner_id`, `user_id`); index (`user_id`, `status`). `PartnerUser` uses `BelongsToPartner`.
- `partner_user_locations`: `partner_user_id` FK partner_user cascade, `location_id` FK partner_locations cascade, primary key both. Used from M5 (staff per location); M4 only creates the table.
- `PartnerAccess::allows(User $user, string $permission, Partner $partner): bool` — true when the user is type `partner`, status `active`, has an active `partner_user` row at the partner whose role (context `partner`) holds the permission (`role_has_permissions`, read once per request per user and partner with `once()`), and the partner is not `offboarded` or soft-deleted. Platform staff never pass (staff act through admin pages and platform permissions). `partnersFor(User $user): Collection<int, Partner>` (active rows, partners not offboarded, ordered by trading name). `canEnter(User, Partner): bool` = `allows($user, 'partners.portal.access', $partner)`. `roleOf(User, Partner): ?Role`.
- `AddPartnerUser::handle(User|string $actor, Partner $partner, User $person, Role $role): PartnerUser` — the role must have context `partner` (`InvalidArgumentException` otherwise); the person must be type `partner` (`ValidationException` `email` "This email is already used by another kind of account." otherwise); actor is `system`, a staff user with `partners.partners.manage` (platform), or a partner user with `partners.team.manage` at the partner (`AuthorizationException` otherwise); an existing removed row is reactivated with the new role; audit `partners.partner_user.added` (meta `role`, `user` ulid).
- Policies: `PartnerPolicy::view(User, Partner)` (`PartnerAccess::canEnter`, or `PlatformPermission::check($user, 'partners.partners.view')`), `update` (`partners.business.manage` at the partner while `isEditable()`, or platform `partners.partners.manage`). Brand and location policies: `view` like the partner; `create`, `update`, `delete` need `partners.brands.manage` or `partners.locations.manage` at the partner (or platform `partners.partners.manage`).
- A partner role never counts on the platform: no `model_has_roles` row is written for partner roles, and `PlatformPermission::check` reads only `model_has_roles` with team null.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/PartnerAccessTest.php` | owner allowed every partner permission · Cashier only `partners.portal.access` · removed row denied · another partner denied · offboarded partner denied · staff with every platform permission denied · member and union accounts denied · role permissions read once per request (query count) |
| `modules/Partners/tests/Feature/AddPartnerUserTest.php` | adds with a partner role · organisation or platform role refused · a member or union account refused with the email message · actor without rights refused · re-adding a removed person reactivates the row · audit entry without the email |
| `modules/Partners/tests/Feature/PartnerRolesSeederTest.php` | five templates with context `partner` and their permissions · `Partner manager` platform role · Compliance gets `partners.checks.view` · seeding twice changes nothing · a partner role holder gets nothing from `PlatformPermission::check` |
| `modules/Partners/tests/Feature/PartnerPoliciesTest.php` | view, update for owner, manager, cashier, staff with and without permission; update refused once the partner is submitted · brand and location create need their permission · scope leak `assertCannotSeeAcrossPartners(PartnerUser::class, …)` |
| `modules/Identity/tests/Feature/RoleEditorTest.php` (extend) | a partner role's matrix lists only partner permissions · saving a platform permission into a partner role is refused |

**Verify**
```bash
php artisan migrate && php artisan platform:sync                # permissions created
php artisan db:seed --class=RolesSeeder                         # twice: no change the second time
php artisan test --filter='PartnerAccess|AddPartnerUser|PartnerRolesSeeder|PartnerPolicies|RoleEditor'   # all pass
composer check                                                  # green
```

**Gotchas:** spatie's teams key is `organisation_id`; partner roles must not be assigned with `assignRole()` (that writes `model_has_roles` with team null, which is the platform). `once()` caches inside the request only: tests that change a role in the same test call `PartnerAccess::forget($user)`.

**Commit:** `feat(partners): partner users, partner roles and partner access [S4.03]`

---

## S4.04 Partner portal panel shell

**Goal:** partner accounts sign in to the partner portal with email, password and an authenticator app (setting), work in one of their partners at a time, see only that partner's rows, and land on a Home page that the checklist fills in S4.11. Screen: prototype **Partner portal: Home** (`SCREENS['partner-home']`, `deskShell('partner')`) for the shell (rail, top bar, help); the checklist itself is S4.11.

**Create**
```
app/Providers/Filament/PartnerPanelProvider.php
modules/Identity/src/Contracts/TenantDirectory.php
modules/Identity/src/Support/PanelTenants.php             registry: panel id => TenantDirectory
modules/Partners/src/Support/PartnerTenantDirectory.php
modules/Partners/src/Http/Middleware/ApplyTenantPartnerContext.php
modules/Partners/src/Panels/Partner/Pages/Home.php
modules/Partners/resources/views/panels/partner/home.blade.php
modules/Partners/routes/partner.php                       (empty group comment until S4.12)
```

**Change**
- `bootstrap/providers.php`: `PartnerPanelProvider` after `UnionPanelProvider`.
- `modules/Partners/src/Models/Partner.php`: implements `HasName` and `HasCurrentTenantLabel` (tenant label, below).
- `app/Support/Modules/ManifestValidator.php`: `ROUTE_GROUPS` adds `partner`; panel and widget ids accept `partner`.
- `modules/Identity/src/Models/User.php`: `canAccessPanel('partner')` = type `partner` and status `active`; `getTenants()` and `canAccessTenant()` ask `PanelTenants` for any panel other than `union` (the union branch is unchanged), so Identity does not know Partners.
- `modules/Identity/src/Http/Controllers/InvitationController.php`: after a partner account sets its password, redirect to the partner panel's sign-in.
- `modules/Core/src/Settings/Schema.php`: `core.hosts.partner` (string, empty, platform, `core.system.manage`, group `core_system`), like `core.hosts.union`.
- `modules/Partners/src/Settings/Schema.php`: `partners.portal.mfa_required` (Boolean, true, group `partners.portal`): every partner portal user must set up an authenticator app before using the portal.
- `modules/Partners/src/PartnersServiceProvider.php`: registers `PartnerTenantDirectory` for panel `partner`.
- `modules/Partners/module.php`: `panels.partner` = [`Home`], `routes.partner`, help key `partners.portal.home`.
- `tests/TestCase.php`: `asPartnerUser()`.
- `docs/ARCHITECTURE.md` §2 (partner portal row as built) and §3 (route group `partner`), ADR-038 "as planned".

**Spec**
- `PartnerPanelProvider` (uses `SharedPanelSetup`): `self::shared($panel)`, id `partner`, path `partner` (or `''` with `->domain(core.hosts.partner)`), `->tenant(Partner::class, slugAttribute: 'ulid')`, `->tenantMenu()`, resources, pages and widgets from manifests, `->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: fn (): bool => (bool) setting('partners.portal.mfa_required'))` (overrides the shared required flag), `->authMiddleware([Authenticate::class], isPersistent: true)`, `->tenantMiddleware([ApplyTenantPartnerContext::class], isPersistent: true)`, `->authenticatedTenantRoutes(fn () => self::moduleRoutes('partner'))`. No database notifications, no registration page, no global search.
- `TenantDirectory`: `tenantsFor(User $user): Collection<int, Model>`, `canEnter(User $user, Model $tenant): bool`. `PanelTenants::register(string $panelId, TenantDirectory $directory)`, `for(string $panelId): ?TenantDirectory`. `PartnerTenantDirectory` uses `PartnerAccess::partnersFor` / `canEnter`.
- `ApplyTenantPartnerContext` (persistent): sets `PartnerContext::partner(tenant)`; clears it in `terminate()` (Livewire runs persistent middleware before an update, as ADR-028 records for `ApplyPlatformOrgContext`). Another partner's ulid is 404 (Filament tenancy with `canAccessTenant`).
- `Home` (slug `/`, nav sort 0, `HELP_KEY = 'partners.portal.home'`, `canAccess` = `partners.portal.access` at the tenant): title `partners.home.title` "Home"; until S4.11 an `x-filament::section` with `partners.home.empty` "Your setup checklist will show here." Top bar shows the trading name (tenant label), the user's name and the help marker, as the prototype shell.
- Tenant label: `Partner` implements `HasName` (`getFilamentName()` = trading name) and `HasCurrentTenantLabel` (`partners.portal.tenant_label` "Business").

**Tests**
| File | Cases |
|---|---|
| `tests/Feature/Partner/PartnerPanelTest.php` | guest sent to `/partner/login` · partner user with an authenticator app reaches `/partner/{ulid}` and sees Home, the trading name and the help marker · without an app is sent to set one up while `partners.portal.mfa_required` is on, and is not when it is off · member, union and staff accounts refused (403) · a second partner's ulid is 404 · tenant menu lists only the user's partners · removed `partner_user` row loses access on the next request · CSP header present and no inline script without a nonce |
| `tests/Feature/Partner/PartnerRoutesTest.php` | `SharedPanelSetup::moduleRoutes('partner')` loads `routes/partner.php` of enabled modules only (fixture registry, as `UnionRoutesTest`) |
| `modules/Partners/tests/Feature/PartnerContextTest.php` | inside the panel a query for `PartnerLocation` returns only the tenant's rows · context cleared after the request |
| `modules/Identity/tests/Feature/InvitationTest.php` (extend) | a partner account that sets its password is sent to the partner sign-in |

**Verify**
```bash
php artisan route:list --path=partner     # filament.partner.* routes
php artisan test --filter='PartnerPanel|PartnerRoutes|PartnerContext|Invitation'   # all pass
composer check                            # green
```
Browser (local): sign in as a seeded partner owner (scratch script outside the repo), set up the authenticator app, see Home at 1280 and 360 px, light and dark, keyboard only; headless check for console errors and CSP reports.

**Gotchas:** Filament reads `isRequired` when the panel is built; the closure must not read settings before the database exists (`SharedPanelSetup::primary()` shows the try/catch pattern). `horizon:install` must never be re-run (bootstrap/providers.php order).

**Commit:** `feat(partners): partner portal panel shell [S4.04]`

---
## S4.05 Apply flow I: application form, restricted categories, account and draft partner

**Goal:** a business applies on a phone with one short form (PTR-01: under 3 minutes); a restricted category is refused kindly with nothing stored; otherwise a partner account, a draft partner, its primary brand and the owner's `partner_user` row are made in one transaction, the person is signed in and sent to confirm their email and phone (S4.06). Screen: no prototype screen for the form; built with `layouts.flow` and `x-ui.*` like the union application (`/unions/apply`). Works without JavaScript.

**Create**
```
modules/Partners/src/Data/ApplicationData.php                 readonly
modules/Partners/src/Actions/SubmitPartnerApplication.php
modules/Partners/src/Support/RestrictedCategories.php
modules/Partners/src/Http/Controllers/Apply/ApplicationController.php   create, store, notEligible
modules/Partners/src/Http/Requests/ApplicationRequest.php
modules/Partners/src/Notifications/PartnerApplicationReceived.php       to staff
modules/Partners/resources/views/apply/form.blade.php
modules/Partners/resources/views/apply/not-eligible.blade.php
```

**Change**
- `modules/Partners/routes/web.php`: GET `/partners/apply` (`partners.apply`), POST `/partners/apply` (`partners.apply.store`, `throttle:public-form`), GET `/partners/apply/not-eligible` (`partners.apply.not_eligible`, query `category` = a term slug).
- `modules/Partners/src/Settings/Schema.php`, group `partners.apply`: `partners.apply.restricted_categories` (MultiSelect over `partner_category` slugs, default `['betting', 'lending', 'alcohol']`), `partners.apply.restricted_words` (List of strings, default `['bet', 'casino', 'loan shark']`, each 2–40 characters; a business name holding one is flagged `restricted_words` for review, never refused).
- `modules/Partners/module.php`: notification `partners.application.received`; help keys `partners.apply.form`, `partners.apply.not_eligible`.
- `ui-copy.md` §9: `partners.apply.body` now reads "Reach confirmed workers near your business. It's free to apply and takes about 3 minutes." (was "verified workers … about 10 minutes": "verified" is on the don't-use list and PARTNERS §5 says under 3 minutes); the new rows below.
- ADR-037 notes the account rule (one account type per email).

**Spec**
- Form (`h1` `partners.apply.title` "Offer deals to union members", lead `partners.apply.body`, `x-ui.error-summary`): `business_name` "Business name" (2–150), `type` "Type of business" (native select, `Terms::options('partner_type')`), `category` "Main category" (native select, `partner_category`), `state` "State" (native select, `NigerianStates::options()`), `locations` "Number of shops or branches" (integer 1–10000, default 1, `inputmode="numeric"`), `contact_name` "Your name" (2–120), `phone` "Your phone number" with hint "We'll text you a code to check it." (`PhoneNumberRule`: NG mobile), `email` "Email address" with hint "We'll email you a code to check it." (email, 254), `password` "Create a password" with hint "At least 10 characters." (`Password::defaults()`; `autocomplete="new-password"`), Honeypot fields, button `partners.apply.button` "Create my account". Fine print `partners.apply.signin` "Already applied? [Sign in]" (partner panel login URL). `data-help="partners.apply.form"`. Page is `no-store` (it holds a password field).
- Validation messages: `partners.apply.errors.*` ("Enter your business name", "Choose the type of business", "Choose a main category", "Choose a state", "Enter how many shops or branches you have", "Enter your name", "Enter a phone number like 0803 412 7756", "Enter an email address like name@example.com", "Your password needs at least 10 characters", "You already have an account with this email. [Sign in] instead." (any partner account), "This email is already used by another kind of account." (member, union or staff)).
- Order in `store`: validate → Honeypot (failure: redirect to the form with no message and nothing stored, as S2.11) → restricted category: redirect to `partners.apply.not_eligible?category={slug}` (nothing stored, no session data) → (S4.07 inserts the duplicate check here) → `SubmitPartnerApplication` → `Auth::login($user)`, session regenerated → redirect `partners.confirm` (404 until S4.06; S4.06 adds the page).
- Not eligible page: `h1` `partners.apply.not_eligible_title` "We cannot list this kind of business", body `partners.apply.not_eligible_body` "We do not list :category businesses on :brand. This keeps members safe. If you think we got this wrong, contact us." with `brand('support_email')` as a link when set; an unknown slug is 404.
- `ApplicationData`: `businessName`, `type` (Term), `category` (Term), `state`, `locations`, `contactName`, `phone` (PhoneNumber), `email` (lower-cased, trimmed), `passwordHash` (hashed by the controller with `Hash::make`, so the plain password never reaches the action or the session), `locale`, `ip`.
- `SubmitPartnerApplication::handle(ApplicationData $data): array{0: User, 1: Partner}` in one transaction: the user (type `partner`, status `active`, name, email, password = the hash via `forceFill` on the raw attribute, locale, `email_verified_at` null; never `phone_e164`, which stays unique to member sign-in: ADR-038); the partner (`draft`, trading name, type, category, state, estimate, contact name, email, phone E.164 and hash); the primary brand (name = trading name, slug from it); `AddPartnerUser::handle('system', …, Partner owner)`; restricted words in the name → `FlagPartner` `restricted_words` (detail: none); audit `partners.partner.applied` by the new user (after: `status` draft, `type` slug, `state`). After commit: `PartnerApplicationReceived` (mail and database, queued on `messages`) to every active staff user with `partners.applications.review` (platform check), holding the partner ulid, trading name, type and state only.
- An email that already belongs to any user is refused at validation (two messages above), case-insensitively, including soft-deleted users.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Apply/ApplicationFormTest.php` | form shows the fields, labels, hints, help key and sign-in link · `no-store` · works as a plain form post · each validation message · phone must be an NG mobile · existing partner email gets the sign-in message, member or staff email the other-account message · honeypot failure stores nothing · sixth post in an hour gets 429 |
| `modules/Partners/tests/Feature/Apply/RestrictedCategoryTest.php` | a restricted category redirects to the not-eligible page with the category name and stores no user, partner or session data · the list is the setting · unknown slug 404 · restricted words flag the partner and still create it |
| `modules/Partners/tests/Feature/Apply/SubmitPartnerApplicationTest.php` | makes user (type partner, no phone), partner (draft, contact phone hash), primary brand and owner row in one transaction (a failure leaves none) · password stored as given hash, never plain · signs in and redirects to confirm · audit entry without email or phone · staff with `partners.applications.review` get the notice, others do not · notice data holds no contact details |

**Verify**
```bash
php artisan test --filter='ApplicationForm|RestrictedCategory|SubmitPartnerApplication'   # all pass
composer check                                                                          # green
```
Browser (local): `/partners/apply` at 360 px, light and dark, keyboard only, JavaScript off once; time a complete application (record it in PROGRESS.md: target under 3 minutes).

**Gotchas:** the `users.password` cast hashes on set; assign the already-made hash with `$user->setRawAttributes([... 'password' => $hash], false)` or `forceFill` after removing the cast for that call, and test that the stored value verifies with `Hash::check` against the typed password. `Auth::login` must use the `web` guard the panels use.

**Commit:** `feat(partners): partner application form, restricted categories and draft partner [S4.05]`

---

## S4.06 Apply flow II: confirm email and phone by code

**Goal:** after applying, the person enters a 6-digit code from an email and one from a text message on one page; until both are confirmed the portal sends them back there from any device (save and resume, PTR-01). Screen: `layouts.auth`, two `x-ui.code-input` forms, like the sign-in code screen.

**Create**
```
modules/Identity/src/Codes/ConsumeCode.php                    shared by CheckSignInCode and CheckPhoneCode
modules/Identity/src/Actions/CheckPhoneCode.php
modules/Identity/src/Actions/SendEmailCode.php
modules/Identity/src/Actions/CheckEmailCode.php
modules/Identity/src/Notifications/EmailCodeNotice.php
modules/Partners/src/Actions/ConfirmContactPhone.php
modules/Partners/src/Http/Controllers/Apply/ConfirmController.php   show, sendEmail, checkEmail, sendPhone, checkPhone
modules/Partners/src/Http/Middleware/EnsurePartnerContactConfirmed.php
modules/Partners/resources/views/apply/confirm.blade.php
```

**Change**
- `modules/Identity/src/Actions/CheckSignInCode.php`: the locked lookup and attempt counting move into `ConsumeCode::handle(PhoneNumber $phone, string $code, int $maxAttempts): ?CodeCheckFailed` (no behaviour change: every existing sign-in code test passes unchanged).
- `modules/Identity/src/Settings/Schema.php`: `identity.email_code.daily_cap` (Integer, 10, 1–50, platform, group `identity.codes`).
- `modules/Identity/module.php`: notification `identity.email_code`.
- `modules/Partners/routes/web.php` (middleware `auth`, partner accounts only, `no-store`): GET `/partners/confirm` (`partners.confirm`), POST `/partners/confirm/email` (`.email`), POST `/partners/confirm/email/send` (`.email.send`), POST `/partners/confirm/phone` (`.phone`), POST `/partners/confirm/phone/send` (`.phone.send`).
- `app/Providers/Filament/PartnerPanelProvider.php`: `EnsurePartnerContactConfirmed` in the tenant middleware (after `ApplyTenantPartnerContext`).
- `modules/Partners/module.php`: help key `partners.apply.confirm`. `docs/SECURITY.md` §1 (partner sign-up checks as built).

**Spec**
- `SendEmailCode::handle(User $user): void` — 6 digits from `random_int` (`identity.code_length`), stored only as `Hasher::hash($code, 'email_code:'.$user->ulid)` in the cache key `identity:email_code:{ulid}` with attempts 0, for `identity.code_ttl_minutes`; refused (`CodeRequestRefused`, reasons `TooSoon`, `DailyCap`) within `identity.code_resend_seconds` of the last code or past `identity.email_code.daily_cap` codes in 24 hours (cache counter); sends `EmailCodeNotice` (mail, queued on `critical`, encrypted job; subject `identity.email_code.subject` "Your :brand code", line "Your code is :value. It expires in :minutes minutes. We will never call to ask for this code."). The code is never logged or audited.
- `CheckEmailCode::handle(User $user, string $code): void` — `CodeCheckFailed` (`NoCode`, `Expired`, `TooManyAttempts`, `Wrong` with attempts left; 5 = `identity.code_max_attempts`) compared with `hash_equals`; success sets `email_verified_at`, forgets the cache key, audit `identity.email.confirmed`.
- `CheckPhoneCode::handle(PhoneNumber $phone, string $code, string $ip): void` — the per-IP check limit as sign-in, then `ConsumeCode`; never creates or signs in a user. Phone codes are sent with the existing `RequestSignInCode::handle($phone, $ip, CodeChannel::Sms, $locale)`, so every sign-in limit, the SMS daily cap and SMS pumping protection apply unchanged (ADR-038).
- `ConfirmContactPhone::handle(User $actor, Partner $partner, string $code, string $ip): void` — actor must hold `partners.business.manage` at the partner; `CheckPhoneCode` with the partner's contact phone; sets `contact_phone_confirmed_at`; audit `partners.partner.phone_confirmed`.
- Page: `h1` `partners.confirm.title` "Check your email and phone"; lead `partners.confirm.lead` "We do this once, so we know we can reach you."; email section "We sent a 6-digit code to :email." (masked `Mask::email`), code input, button "Check email code", "Send a new code"; phone section "We sent a 6-digit code to :phone." (`PhoneNumber::masked()`), button "Check phone code", "Send a new code"; a confirmed part shows `x-ui.banner` success "Email confirmed" / "Phone confirmed". First GET sends whichever codes are missing (each once per session: session flags `partners.confirm.sent.email|phone`). Refusal and failure messages reuse `identity.codes.refused.*` / `identity.codes.failed.*`. When both are confirmed: redirect to the partner panel's tenant home for the person's partner.
- `EnsurePartnerContactConfirmed`: for a user whose `email_verified_at` is null, or whose tenant's `contact_phone_confirmed_at` is null while they hold `partners.business.manage` there, redirect every partner portal page to `partners.confirm`. Other roles (a cashier added later) are never blocked by the contact phone.
- `data-help="partners.apply.confirm"`.

**Tests**
| File | Cases |
|---|---|
| `modules/Identity/tests/Feature/EmailCodeTest.php` | sends a mail with a 6-digit code, cache holds only the hash · resend too soon and daily cap refused · wrong code counts an attempt and says how many are left · expired and too many attempts · success sets `email_verified_at` and audits without the code · code never in logs (log spy) |
| `modules/Identity/tests/Feature/CheckPhoneCodeTest.php` | right code passes and marks the row used · wrong, expired, used, too many · makes no user for an unknown phone · per-IP check limit |
| `modules/Identity/tests/Feature/SignInCodeTest.php` (unchanged) | still green after the `ConsumeCode` move |
| `modules/Partners/tests/Feature/Apply/ConfirmContactTest.php` | first visit sends both codes once (fake SMS and mail) · email and phone confirmed separately, banners shown · both done redirects to the portal home · masked email and phone on the page · refusal copy when texts are unavailable · guest to sign-in · member account 403 · `no-store` |
| `modules/Partners/tests/Feature/EnsurePartnerContactConfirmedTest.php` | unconfirmed email or phone sends portal pages to confirm (also from a second device: a fresh session) · confirmed passes · a Cashier is not held back by the contact phone |

**Verify**
```bash
php artisan test --filter='EmailCode|CheckPhoneCode|SignInCode|ConfirmContact|EnsurePartnerContactConfirmed'   # all pass
composer check                                                                                               # green
```

**Gotchas:** the sign-in code text says "your code is …" with no word "sign-in", so the same text serves here (check `identity.sms.code`). `RequestSignInCode` writes `sign_in_codes.user_id` when the phone belongs to a member: harmless, and `CheckPhoneCode` ignores it.

**Commit:** `feat(partners): confirm partner email and phone by code [S4.06]`

---

## S4.07 Apply flow III: duplicate detection and "Join your team's account"

**Goal:** before a new partner is made, the application is compared with existing partners (contact phone, business name similarity in the same state); a likely match offers "Join your team's account", which asks that partner's owners to add the person, or "This is a different business", which continues and flags the new partner for review (PARTNERS §5 Stage 1). Owners approve or decline requests in the portal.

**Create**
```
modules/Partners/database/migrations/2026_12_23_000001_create_partner_access_requests_table.php
modules/Partners/src/Models/PartnerAccessRequest.php
modules/Partners/src/Enums/AccessRequestStatus.php            pending, approved, declined
modules/Partners/src/Support/DuplicateFinder.php
modules/Partners/src/Support/ApplySession.php                 session key partners.apply
modules/Partners/src/Actions/{RequestPartnerAccess,ApprovePartnerAccess,DeclinePartnerAccess,InvitePartnerUser}.php
modules/Partners/src/Http/Controllers/Apply/DuplicateController.php    show, join, different, asked
modules/Partners/src/Notifications/{PartnerAccessRequested,PartnerAccessDeclined,PartnerUserInvited}.php
modules/Partners/src/Panels/Partner/Pages/TeamRequests.php
modules/Partners/resources/views/apply/duplicates.blade.php
modules/Partners/resources/views/apply/asked.blade.php
```

**Change**
- `ApplicationController::store`: after the restricted check, `DuplicateFinder::find($data)`; any match → `ApplySession::put($data)` (validated fields and the password hash; never the plain password) and redirect `partners.apply.duplicates`.
- `modules/Partners/routes/web.php`: GET `/partners/apply/check`, POST `/partners/apply/join`, POST `/partners/apply/different` (both `throttle:public-form`), GET `/partners/apply/asked`.
- Settings (group `partners.apply`): `partners.duplicates.min_similarity` (Integer, 60, 30–95: the `pg_trgm` similarity in hundredths), `partners.access_requests.expire_days` (Integer, 14, 1–60).
- `modules/Partners/module.php`: `panels.partner` adds `TeamRequests`; notifications `partners.access.requested`, `partners.access.declined`, `partners.user.invited`; help keys `partners.apply.duplicates`, `partners.portal.team_requests`.

**Spec**
- `partner_access_requests`: `id`, `ulid` unique, `partner_id` FK partners cascade, `name` varchar(120), `email` text (encrypted cast), `email_hash` char(64) (`Hasher`, purpose `partner_access_email`), `status` text default `pending` (check), `decided_by_user_id` nullable FK users null on delete, `decided_at`, `role_id` nullable FK roles null on delete, `note` varchar(500) nullable, timestamps. Partial unique (`partner_id`, `email_hash`) where `status = 'pending'`. `BelongsToPartner`.
- `DuplicateFinder::find(ApplicationData $data): Collection<int, Partner>` — partners (not offboarded, not soft-deleted) where `contact_phone_hash` equals the phone's hash, or `similarity(lower(trading_name), lower(?)) >= t` and the same state, `t = setting('partners.duplicates.min_similarity') / 100` (bindings only, `whereRaw` with `?`); at most 3, phone matches first, then by similarity. Each result carries which signal matched (`DuplicateFinder::PHONE` / `NAME`). `findByCac(string $cacNo, Partner $except): Collection` for S4.16.
- Duplicates page: `h1` `partners.duplicates.title` "Is your business already on :brand?"; lead "We found a business that looks like yours."; one `x-ui.option` per match (radio `partner` = ulid, title = trading name, meta = state name; nothing else about it: no contact details, no status); button `partners.duplicates.join` "Join your team's account" with hint "We'll ask the account owner to add you."; a second form, button `partners.duplicates.different` "This is a different business". The page needs `ApplySession` data (else redirect to the form); the ulids offered are kept in the session and a posted ulid must be one of them.
- `RequestPartnerAccess::handle(Partner $partner, string $name, string $email): PartnerAccessRequest` — an existing pending request for the same email returns it; after commit `PartnerAccessRequested` (mail and database) to every active owner of the partner (users holding `partners.team.manage` there) naming the requester's name and masked email, linking to Team requests. `ApplySession` is forgotten; no account is made; the typed password is discarded. Asked page: `h1` `partners.duplicates.asked_title` "We've asked the account owner", body "We've asked the owner of :name to add you. We'll email you when they answer."
- "This is a different business": `SubmitPartnerApplication` with the session data, then `FlagPartner` `duplicate_phone` and/or `duplicate_name` (detail: the matched partner ulids and the similarity score), then sign-in and confirm as S4.05.
- `TeamRequests` page (`HELP_KEY = 'partners.portal.team_requests'`, nav label "Team requests", badge = pending count; `canAccess` = `partners.team.manage` at the tenant): table of pending, unexpired requests (name, masked email, asked on); row action Approve (modal with a native select of partner roles except Partner owner, default Business manager) → `ApprovePartnerAccess`; Decline (optional note, 500) → `DeclinePartnerAccess`. A request older than `partners.access_requests.expire_days` shows as expired and has no actions. Empty state `partners.team_requests.empty` "No one has asked to join your team."
- `InvitePartnerUser::handle(User|string $actor, Partner $partner, string $name, string $email, Role $role): User` (also used by S4.24) — like `InviteOrgAdmin`: an existing partner account gets the role; a new email gets an invited partner account (status `invited`) and `PartnerUserInvited` with `InviteStaff::url($user)` (set-password link, `identity.invitation.valid_hours`) and the portal sign-in URL; another type of account is refused (`ValidationException` `email`); `AddPartnerUser` does the rights check; audit `partners.partner_user.invited` (after: `email` masked, `new_account`).
- `ApprovePartnerAccess::handle(User $actor, PartnerAccessRequest $request, Role $role)`: pending and unexpired only (`LogicException`), then `InvitePartnerUser`, request approved, audit `partners.access_request.approved`. `DeclinePartnerAccess::handle(User $actor, PartnerAccessRequest $request, ?string $note)`: request declined, `PartnerAccessDeclined` mail to the requester (no note text in logs), audit `partners.access_request.declined`.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Apply/DuplicateFinderTest.php` | same contact phone matches in any state · similar name in the same state matches, in another state does not · below the threshold does not · offboarded left out · at most 3, phone first · bindings only (a name with `%` and `'` is safe) |
| `modules/Partners/tests/Feature/Apply/DuplicatesPageTest.php` | a match sends the applicant to the page with the trading name and state only · no session data → form · a ulid not offered is refused · "different business" makes the partner with flags and signs in · "join" makes a request, no user, forgets the session data · asked page copy · posts limited by `public-form` |
| `modules/Partners/tests/Feature/AccessRequestsTest.php` | owners notified with masked email · second request for the same email returns the first · approve invites with the chosen role and sends the set-password link · Partner owner not offered · decline emails the requester · expired request has no actions and approve refuses · Business manager (no `partners.team.manage`) gets 403 · another partner's request 404 · scope leak `assertCannotSeeAcrossPartners(PartnerAccessRequest::class, …)` · list query count below 8 |
| `modules/Partners/tests/Feature/InvitePartnerUserTest.php` | new email → invited account, role, mail with a signed link · existing partner account → role added, no new account · member email refused · audit without the address |

**Verify**
```bash
php artisan migrate
php artisan test --filter='DuplicateFinder|DuplicatesPage|AccessRequests|InvitePartnerUser'   # all pass
composer check                                                                              # green
```

**Gotchas:** `similarity()` with the GIN index needs the `%` operator to use the index; with a few thousand partners a sequential scan is fine: record the `EXPLAIN` in PROGRESS.md notes, as S3.01 did. Showing a matched trading name tells an applicant that a business with that name exists: accepted (business names are not personal data and go public when live); contact details and status are never shown.

**Commit:** `feat(partners): duplicate check and join your team's account [S4.07]`

---

## S4.08 Requirement sets: tables, matching and merging, versions, default sets

**Goal:** what a partner must provide is data: requirement sets apply by partner type, tier, category and state; a partner that matches several sets gets their requirements merged by key; every change to a set is a numbered version with a snapshot; a requirement added for live partners carries a grace period (PTR-02, PARTNERS §10, ADR-039).

**Create**
```
modules/Partners/database/migrations/2027_01_04_000001_create_requirement_sets_table.php
modules/Partners/database/migrations/2027_01_04_000002_create_requirements_table.php
modules/Partners/database/migrations/2027_01_04_000003_create_requirement_set_revisions_table.php
modules/Partners/database/migrations/2027_01_04_000004_seed_default_requirement_sets.php
modules/Partners/database/factories/{RequirementSetFactory,RequirementFactory}.php
modules/Partners/src/Models/{RequirementSet,Requirement,RequirementSetRevision}.php
modules/Partners/src/Enums/{RequirementType,RequirementGroup,PartnerField,CheckType}.php
modules/Partners/src/Requirements/{RequirementResolver,ResolvedRequirement,RequirementRules}.php
modules/Partners/src/Actions/{SaveRequirementSet,SaveRequirement,RetireRequirement,RecordSetRevision}.php
```

**Change**
- Settings (group `partners.requirements`): `partners.requirements.grace_days` (Integer, 30, 7–180): days a live partner has to meet a requirement added after it went live.
- `tests/TestCase.php`: `requirementSet()`. `docs/DATA-MODEL.md` (the three tables as built), `docs/CONFIGURATION.md` §7 (partner onboarding as built), ADR-039.

**Spec**
- `requirement_sets`: `id`, `ulid` unique, `name` varchar(120) unique, `description` varchar(500) nullable, `applies_to` jsonb not null default `{"types":[],"tiers":[],"categories":[],"states":[]}` (term slugs, tier values, state codes; an empty list = any), `priority` integer default 100, `version` integer default 1, `active` boolean default true, timestamps.
- `requirements`: `id`, `ulid` unique, `requirement_set_id` FK cascade, `key` varchar(60) (`^[a-z][a-z0-9_]*$`), `group` text (check: `RequirementGroup`: `business`, `proof`, `paid`, `brand`, `deal`, `team`, `agreement`), `type` text (check: `RequirementType`: `field`, `question`, `training`, `document`, `check`, `bank_account`, `brand`, `locations`, `agreement`), `label` jsonb default `{}` and `why` jsonb default `{}` (locale → text; empty = the lang lines `partners.requirements.defaults.{key}.label|why`), `minutes` smallint default 2 (1–120), `blocking` boolean default true, `waivable` boolean default false, `auto_pass` boolean default false (a passing check passes the task without review), `expires` boolean default false (documents: the partner gives an expiry date), `help_key` varchar(120) nullable, `rules` jsonb default `{}`, `sort` integer default 0, `retired_at` timestamptz nullable, timestamps. Unique (`requirement_set_id`, `key`) where `retired_at is null`.
- `RequirementRules::validate(RequirementType $type, array $rules): array` (throws `ValidationException` `rules`): field → `{fields: [{field: PartnerField, required: bool}]}` (1–6 fields; `PartnerField`: `legal_name`, `trading_name`, `website`, `owner_name`, `owner_role`, `cac_no`, `tin`); question → `{kind: text|yes_no|select, options?: list<string> (2–10, for select), max?: 1–1000}`; training → `{url: https URL}`; document → `{formats: subset of [pdf, jpeg, png, webp], max_mb: 1–10}` (S4.12 also caps it at `partners.documents.max_mb` when a file is uploaded); check → `{check: CheckType (cac, tin, bank_account, nin), fallback_formats: subset as document, fallback_max_mb}`; bank_account → `{}`; brand → `{needs_logo: bool}`; locations → `{min: 1–1000}`; agreement → `{agreement_type: partner}`.
- `RequirementResolver::for(Partner $partner): list<ResolvedRequirement>` — active sets whose every non-empty `applies_to` list holds the partner's type slug, tier, category slug and state; ordered by `priority` desc, then id; for each key the first set's requirement gives type, group, labels, rules and sort; `blocking` is true if any matching set's requirement with that key is blocking; retired requirements are left out; result ordered by group order, then sort. `ResolvedRequirement` (readonly): `key`, `requirementId`, `type`, `group`, `label()`, `why()`, `minutes`, `blocking`, `waivable`, `autoPass`, `expires`, `helpKey`, `rules`, `createdAt` (the earliest `created_at` of the merged rows). One query for sets and requirements together.
- `SaveRequirementSet::handle(User $actor, ?RequirementSet $set, RequirementSetData $data): RequirementSet` and `SaveRequirement::handle(User $actor, RequirementSet $set, ?Requirement $requirement, RequirementData $data): Requirement` and `RetireRequirement::handle(User $actor, Requirement $requirement)`: platform permission `partners.requirements.manage` (`AuthorizationException`), rules validated, in one transaction; each bumps the set's `version` and calls `RecordSetRevision` (snapshot of the set and its unretired requirements as JSON); audit `partners.requirement_set.saved` / `partners.requirement.saved` / `partners.requirement.retired` (meta `set` ulid, `version`, `requirement` key; the changed column names in `after.fields`). A requirement's `key` and `type` cannot change once saved (retire it and add a new one). S4.10 makes these dispatch `ResyncRequirementSet`.
- `requirement_set_revisions`: `id`, `requirement_set_id` FK cascade, `version` integer, `snapshot` jsonb, `changed_by` nullable FK users null on delete, `created_at`. Unique (`requirement_set_id`, `version`).
- Default sets (data migration, inserted once by `name`, labels empty so the lang lines apply): **Standard** (applies to all, priority 100): `business_details` (field: legal_name required, trading_name required, website optional; group business, 3 min), `owner` (field: owner_name, owner_role; business, 1 min), `tax_number` (check tin, auto_pass, fallback pdf/jpeg/png 5 MB; business, 1 min), `cac` (check cac, auto_pass false, fallback pdf/jpeg/png 5 MB; proof, 2 min), `brand` (brand, needs_logo true; brand, 3 min), `locations` (locations, min 1; brand, 5 min), `agreement` (agreement partner; agreement, 8 min). **Regulated businesses** (types `regulated`, priority 110): `licence` (document pdf/jpeg/png 10 MB, expires, proof, 3 min). **Group buy suppliers** (types `group_buy_supplier`, priority 110): `bank_account` (bank_account; paid, 3 min), `supply_capacity` (question text max 500; business, 2 min, blocking). English lines for every default label and why from the prototype checklist ("Business details" / "We filled these in from your CAC number. Check they are right.", "Business owner or director" / "So we know who is responsible for the account.", "Tax number (TIN)" / "We check it against your legal name. It takes a few seconds.", "CAC registration" / "We look up your RC or BN number, so you do not need to upload your certificate.", "Logo and description" / "Members see these on your deals.", "Locations and opening hours" / "Members use these to find you.", "Partner agreement" / "A short summary first, then the full terms. You type your name to sign.", "Business licence" / "Regulated businesses must show a current licence.", "Bank account" / "We pay you into this account. We check the name matches your business.", "Supply capacity" / "How much you can supply each month, so we set fair group buy targets.").

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Requirements/RequirementResolverTest.php` | empty `applies_to` matches everyone · type, tier, category and state each filter · a partner matching two sets gets both, merged by key · higher priority wins rules and labels · blocking if any set says so · retired left out · inactive set left out · ordered by group then sort · one query (`assertQueryCountBelow(3)`) |
| `modules/Partners/tests/Feature/Requirements/SaveRequirementSetTest.php` | creates and edits a set, version goes up, revision snapshot stored · requirement rules validated per type (each bad shape refused) · key and type cannot change · retire bumps the version · staff without permission refused · audit entries with no rule values that look sensitive |
| `modules/Partners/tests/Feature/Requirements/DefaultSetsTest.php` | three default sets with their requirements after migrate · labels come from lang lines · a regulated partner resolves Standard plus licence · a group buy supplier gets the bank account |

**Verify**
```bash
php artisan migrate                              # sets, requirements, revisions, default sets
php artisan test --filter='RequirementResolver|SaveRequirementSet|DefaultSets'   # all pass
composer check                                   # green
```

**Gotchas:** the data migration must not read settings or lang at migration time (labels stay empty; lines are read at display). Never edit it after it has run in production: later default changes are new migrations.

**Commit:** `feat(partners): requirement sets with matching, merging and versions [S4.08]`

---

## S4.09 Requirements builder (admin)

**Goal:** an owner manages requirement sets in Admin → Partners → Requirements: who a set applies to, its requirements with every option, order, and a read-only version history; adding a required document for HMOs takes effect for new HMO applicants at once (PTR-02 first half; the grace for live partners is S4.10). No prototype screen: Filament resource with stock tables and forms, native selects and checkbox lists.

**Create**
```
modules/Partners/src/Data/{RequirementSetData,RequirementData}.php
modules/Partners/src/Panels/Admin/Resources/RequirementSetResource.php
modules/Partners/src/Panels/Admin/Resources/RequirementSetResource/Pages/{ListRequirementSets,CreateRequirementSet,EditRequirementSet,RequirementSetHistory}.php
modules/Partners/src/Panels/Admin/Resources/RequirementSetResource/RelationManagers/RequirementsRelationManager.php
```

**Change**
- `modules/Partners/module.php`: `panels.admin` adds `RequirementSetResource`; help keys `partners.admin.requirements`, `partners.admin.requirements.edit`, `partners.admin.requirements.history`.
- `docs/CONFIGURATION.md` §1 (Partners → Requirements as built).

**Spec**
- Resource (slug `partners/requirements`, nav group Partners, label "Requirements", sort 20, `HELP_KEY`; `canViewAny` = platform `partners.requirements.manage`; no global search). List: name, applies to (summary text such as "Regulated business · Lagos"), requirements count, version, active (badge), updated; 25 a page; filter active.
- Set form: name, description, `applies_to` as four `CheckboxList`s (partner types from `Terms::options`, tiers, categories, states; none ticked = "Everyone", shown as a hint), priority (integer 1–1000, hint "Higher numbers win when two sets ask for the same thing."), active toggle. Saves through `SaveRequirementSet`.
- Requirements relation manager: table (sort, group, label, type, blocking, expires, retired badge), reorder by a native `sort` field (no drag: ADR-023), create and edit forms through `SaveRequirement`: key (create only), type (native select, create only), group (native select), label and why per locale (English required, others optional; `TextInput`/`Textarea` per locale in a section), minutes, blocking, waivable, auto-pass (shown for check only), expires (shown for document only), help key, and the rules fields for the chosen type (shown with `->visible()` on the type; fields: a `CheckboxList` of `PartnerField` with a required list, question kind and options as a `Textarea` one per line, training URL, document formats `CheckboxList` and max MB, check type select with fallback formats and size, locations minimum, brand needs logo). Row action Retire (confirmation: "Retire :label? New partners will not be asked for it. Partners who already sent it keep what they sent.").
- History page (`{record}/history`): versions newest first (version, changed by name, date) with the snapshot shown as a read-only list of requirements per version.
- Copy keys under `partners.admin.requirements.*` (labels as above; "Everyone"; "Applies to"; "Higher numbers win when two sets ask for the same thing.").

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Admin/RequirementSetResourceTest.php` | list for staff with permission (403 without) · create a set for HMOs (category `health_insurance`) and add a blocking document requirement: a new HMO partner's resolver includes it at once, a pharmacy's does not · edit labels per locale · rules fields shown per type · key and type read-only on edit · retire with confirmation · history lists versions with snapshots · native selects only (no `x-data` JavaScript select in the rendered form) · list query count below 10 |

**Verify**
```bash
php artisan test --filter='RequirementSetResource'   # all pass
composer check                                       # green
```
Browser: the builder at 1280 and 360 px, light and dark, keyboard only; headless sweep with no console errors or CSP reports (forms with `->visible()` toggles re-render through Livewire).

**Commit:** `feat(partners): requirements builder in the admin panel [S4.09]`

---

## S4.10 Setup checklist engine

**Goal:** each partner has one row per resolved requirement with a status; one class builds the checklist (groups, progress, minutes left, blocking items, due dates); rows follow set changes, with a grace period and a notice for live partners; "Send for review" works once every blocking task is done, and one task can be sent early (PARTNERS §5 Stage 2, §10).

**Create**
```
modules/Partners/database/migrations/2027_01_04_000005_create_partner_requirements_table.php
modules/Partners/src/Models/PartnerRequirement.php
modules/Partners/src/Enums/RequirementStatus.php          missing, submitted, passed, failed, expired, waived
modules/Partners/src/Checklist/{Checklist,ChecklistGroup,ChecklistTask,TaskHandler,TaskHandlers}.php
modules/Partners/src/Actions/{SyncPartnerRequirements,SubmitPartnerForReview,RequestEarlyReview,SetRequirementStatus}.php
modules/Partners/src/Jobs/ResyncRequirementSet.php
modules/Partners/src/Support/WorkingDays.php
modules/Partners/src/Notifications/{RequirementAdded,ApplicationSubmitted}.php
modules/Partners/src/Events/PartnerSubmitted.php
```

**Change**
- `SubmitPartnerApplication` (S4.05) calls `SyncPartnerRequirements` inside its transaction. `SaveRequirementSet`, `SaveRequirement` and `RetireRequirement` dispatch `ResyncRequirementSet($setId)` after commit.
- Settings: `partners.review_sla_days` (Integer, 2, 1–20, group `partners.requirements`): working days (Monday to Friday, Lagos) promised for a review. It replaces the planned `partners.review_sla_hours` in CONFIGURATION §14 (never built; the copy promises working days).
- `modules/Partners/module.php`: notifications `partners.requirement.added`, `partners.application.submitted`; event `PartnerSubmitted`.
- `docs/DATA-MODEL.md` (`partner_requirements` as built), `docs/CONFIGURATION.md` §14 (rows for every Partners setting so far), ADR-039 "as planned".

**Spec**
- `partner_requirements`: `id`, `ulid` unique, `partner_id` FK partners cascade, `requirement_key` varchar(60), `requirement_id` nullable FK requirements null on delete, `status` text default `missing` (check), `value` text nullable (encrypted cast `encrypted:array`: question answers and task data that has no partner column), `media_id` nullable FK media null on delete (S4.12), `check_id` nullable (FK added in S4.14), `fallback` boolean default false (the task switched to an upload), `expires_at` date nullable, `due_at` timestamptz nullable, `note` varchar(500) nullable (shown to the partner), `completed_by_user_id` nullable FK users null on delete, `submitted_at`, `decided_at`, `early_review_at`, `reminded_days` smallint nullable (S4.13), `applies` boolean default true (false when no set asks for it any more), timestamps. Unique (`partner_id`, `requirement_key`); index (`status`, `expires_at`). `BelongsToPartner`.
- `SyncPartnerRequirements::handle(Partner $partner): void` — resolves; creates missing rows (`due_at` = now + `partners.requirements.grace_days` when the partner `isLive()` and the requirement's `createdAt` is after `went_live_at`, else null); sets `applies = false` on rows no longer resolved and `true` on rows resolved again; updates `requirement_id`; never deletes a row or changes a status. Returns the keys added. `ResyncRequirementSet` (bulk, unique per set) runs it for every partner the set matches (chunks of 200) and, for live partners that got new blocking rows, sends `RequirementAdded` (mail and database to owners: the task labels and due date).
- `TaskHandlers` registry (`register(RequirementType $type, TaskHandler $handler)`); a `TaskHandler` has `url(Partner $partner, ResolvedRequirement $r): string` and `refresh(Partner $partner, PartnerRequirement $row): void` (recomputes a derived status, for brand, locations and agreement). Handlers are added by S4.11 (field, question, training), S4.12 (document), S4.16 (check), S4.17 (bank_account), S4.18 (brand), S4.19 (locations), S4.23 (agreement).
- `Checklist::for(Partner $partner): Checklist` — rows where `applies`, joined to the resolved requirements (one query each), grouped in `RequirementGroup` order; `ChecklistTask`: `key`, `type`, `label`, `why`, `minutes`, `blocking`, `status`, `done` (submitted, passed or waived), `dueAt`, `note`, `fallback`, `url` (null when no handler: shown "Not available yet"), `byStaff` (completed by a staff user). `done()`, `total()`, `minutesLeft()` (sum of not-done minutes), `blockingLeft(): list<ChecklistTask>` (blocking and not done, excluding rows whose `due_at` is in the future and tasks with no URL, which show "Not available yet": a handler not built yet, or the agreement task while no partner agreement is published, S4.23), `canSubmit(): bool` (no blocking left and the partner is editable).
- `SetRequirementStatus::handle(PartnerRequirement $row, RequirementStatus $status, ?User $by = null, ?string $note = null): void` — the one writer of `status` (sets `submitted_at`, `decided_at`, `completed_by_user_id`), audit `partners.requirement.status_changed` (meta `requirement`, `old`, `new`) only for changes by staff or system checks; partner edits are audited by the action that saved the value.
- `SubmitPartnerForReview::handle(User $actor, Partner $partner): void` — `partners.business.manage` at the partner; `canSubmit()` else `ValidationException` `checklist` listing the blocking labels; status `submitted`, `submitted_at` now, `review_due_at` = `WorkingDays::add(now, partners.review_sla_days)` (Lagos, skips Saturday and Sunday; end of that day 17:00); audit `partners.partner.submitted`; after commit `ApplicationSubmitted` (mail to the partner's contact email: "Thanks. We'll review your application within :days working days.") and `PartnerSubmitted` (M5 listens).
- `RequestEarlyReview::handle(User $actor, PartnerRequirement $row)`: the task must be done (submitted) and not yet decided; sets `early_review_at`; audit `partners.requirement.early_review`.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Checklist/SyncPartnerRequirementsTest.php` | apply creates rows for the Standard set · new requirement in a matching set adds a row on resync, a non-matching partner gets none · live partner gets `due_at` = now + grace and owners get `RequirementAdded`; a draft partner gets no due date and no notice · retired requirement sets `applies` false and keeps the row and its value · statuses never changed by sync · job unique per set |
| `modules/Partners/tests/Feature/Checklist/ChecklistTest.php` | groups in order with labels and why · done, total and minutes left · blocking left excludes optional and future-due rows · tasks with no handler have no URL and do not block · one query per part (`assertQueryCountBelow(6)`) |
| `modules/Partners/tests/Feature/Checklist/SubmitForReviewTest.php` | refused with the blocking labels while tasks are left · succeeds when done: status, due date skips a weekend · email to the contact with the days · event dispatched · Business manager allowed, Cashier refused, other partner refused · second submit refused (not editable) |
| `modules/Partners/tests/Unit/WorkingDaysTest.php` | Friday + 2 = Tuesday · Saturday + 1 = Monday · Lagos time zone |
| `modules/Partners/tests/Feature/Checklist/EarlyReviewTest.php` | sets the time and audits · a missing task refused |
| `modules/Partners/tests/Feature/Checklist/PartnerRequirementScopeTest.php` | `assertCannotSeeAcrossPartners(PartnerRequirement::class, …)` · `value` stored encrypted |

**Verify**
```bash
php artisan migrate
php artisan test --filter='SyncPartnerRequirements|ChecklistTest|SubmitForReview|WorkingDays|EarlyReview|PartnerRequirementScope'   # all pass
composer check                                                                                                                    # green
```

**Gotchas:** public holidays are not skipped until business hours arrive with the helpdesk (M9); say so in the setting's help text.

**Commit:** `feat(partners): setup checklist engine and send for review [S4.10]`

---

## S4.11 Checklist home and simple task pages: save and resume

**Goal:** the portal Home shows the setup checklist as in the prototype; field, question and training tasks open a task page where every field saves when the person leaves it (with a Save button too), so a partner can stop and carry on from any device (PTR-01); "Send for review" sits beside the list with the reason it is not yet available. Screen: prototype **Partner portal: Home: setup checklist** (`SCREENS['partner-home']`).

**Create**
```
modules/Partners/src/Panels/Partner/Pages/Task.php                   /tasks/{key}
modules/Partners/src/Checklist/Handlers/{FieldTask,QuestionTask,TrainingTask}.php
modules/Partners/src/Actions/{SaveBusinessField,SaveRequirementAnswer,AcknowledgeTraining,RefreshFieldRequirements}.php
modules/Partners/resources/views/panels/partner/checklist.blade.php
modules/Partners/resources/views/panels/partner/task.blade.php
modules/Partners/resources/views/panels/partner/partials/task-row.blade.php
```

**Change**
- `Home` (S4.04): renders the checklist; Livewire action `submit()` calls `SubmitPartnerForReview`.
- `modules/Partners/module.php`: `panels.partner` adds `Task`; help keys `partners.portal.checklist`, `partners.portal.task`.
- `resources/css/filament/admin/theme.css`: checklist styles from the prototype (`.task`, `.dotm`, progress card) scoped under `.fi-partner-checklist`, with a 200% text check.
- `ui-copy.md` §9 rows below.

**Spec**
- Home while the partner is editable: `h1` `partners.checklist.title` "Get ready to go live", lead `partners.checklist.save_note` "Your progress is saved. You can come back at any time."; progress card `partners.checklist.progress` ":done of :total done" with `x-ui.progress`-like bar (Filament view) and `partners.checklist.minutes_left` "About :minutes minutes left"; one `section` per group (`h2` = group label: `partners.groups.business` "Your business", `proof` "Proof", `paid` "Getting paid", `brand` "Brand and locations", `deal` "Your first deal", `team` "Your team", `agreement` "Agreement") with the tasks as the prototype `task()` row: done dot, title (sr "(done)" / "(to do)"), why, "About :minutes minutes" (`partners.checklist.about`), badge "Needed to go live" (warning) or "Optional", "Needed by :date" (`partners.checklist.due`) when `due_at` is set, "Our team filled this in. Check it is right." when `byStaff`, the note when set, and the action: "Start" / "Change" link to the task URL, or "Not available yet" text. Aside: card "Send for review" with `partners.checklist.left` ":count tasks are still needed: :tasks." and a button that is `aria-disabled="true"` with `aria-describedby` → "You can send once every needed task is done. We review within :days working days." until `canSubmit()`; then a real button. Card "Need a hand?" with `partners.checklist.help` "Talk to the partner team." and `brand('support_email')` (conversations arrive in M8).
- Home after submitting: `x-filament::section` status card `partners.review.submitted` "Thanks. We'll review your application within :days working days." plus `partners.review.due` "We'll review this by :date." (`l j M`, Lagos) and the checklist read-only (no actions).
- `Task` page (`/tasks/{key}`; 404 unless the key is a row of the tenant that `applies`; `canAccess` = `partners.business.manage`; read-only when the partner is not editable): `h1` = task label, the why line, "About :minutes minutes". Field task: a Filament form with one input per `PartnerField` in the rules (`legal_name` "Legal name" 2–200, `trading_name` "Business name members see" 2–150, `website` "Website (optional)" https URL, `owner_name` "Full name of the owner or director" 2–150, `owner_role` native select "Their role" (Owner, Director, Partner, Manager), `cac_no` and `tin` are shown read-only here with "Change on the CAC task" / "Change on the tax number task" links (S4.16 owns them)); each input `->live(onBlur: true)` with `afterStateUpdated` → `SaveBusinessField`; a "Save" button saves all; a saved field shows `partners.task.saved` "Saved" in the hint (polite live region). Question task: one input by kind (text area with counter, yes or no radios, native select) → `SaveRequirementAnswer`. Training task: link "Read: :title" (opens the URL in a new tab with `rel="noopener noreferrer"`) and checkbox "I have read this" → `AcknowledgeTraining`. Back link "Back to your checklist".
- `SaveBusinessField::handle(User $actor, Partner $partner, PartnerField $field, ?string $value): void` — `partners.business.manage`, partner editable (`LogicException` otherwise), validates per field, writes the column, audit `partners.partner.updated` (after: `fields` = [field name]; never the value), then `RefreshFieldRequirements`: every applying field row of the partner becomes `submitted` when all its required fields are filled, else `missing`.
- `SaveRequirementAnswer::handle(User $actor, PartnerRequirement $row, string $answer)`: validated by kind; `value` = `['answer' => …]`; status submitted. `AcknowledgeTraining::handle(User $actor, PartnerRequirement $row)`: status passed.
- Handlers' `url()` = the task page URL.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Portal/ChecklistHomeTest.php` | groups, labels, why, minutes, badges and progress text from the Standard set · Send for review disabled with the reason and the named blocking tasks · enabled when done and submits (Livewire) · after submit: status card with the due date and no actions · "Needed by" and staff notes shown · help key · query count below 15 |
| `modules/Partners/tests/Feature/Portal/FieldTaskTest.php` | setting a field (Livewire `set` on blur) saves it at once and marks "Saved" · a fresh session (another device) shows the saved value · required fields complete → task submitted, cleared → missing · invalid website refused with a message · read-only once submitted · Cashier 403 · another partner's task key 404 · audit holds field names only |
| `modules/Partners/tests/Feature/Portal/QuestionAndTrainingTaskTest.php` | text, yes or no, select answers saved encrypted and mark the task submitted · training tick passes the task · training link has `rel` and opens in a new tab |

**Verify**
```bash
php artisan test --filter='ChecklistHome|FieldTask|QuestionAndTrainingTask'   # all pass
composer check                                                                # green
```
Browser: compare Home with the prototype's Partner portal Home at 1280 and 360 px, light and dark, 200% text (no horizontal scroll); keyboard only; type in a field, tab away, reload: the value is there; headless check that leaving a field sends a Livewire request under the CSP-safe build (M2 note: `wire:model.blur` sends nothing, `live(onBlur: true)` must render `wire:model.live.blur`).

**Gotchas:** if Filament renders `onBlur` as a deferred model in this version, use `->live(debounce: 1000)` instead and record it in PROGRESS.md; do not add JavaScript.

**Commit:** `feat(partners): setup checklist home and task pages with save and resume [S4.11]`

---
## S4.12 Documents: private upload of PDFs and images, task page, downloads

**Goal:** a document task takes a PDF or a photo through a plain multipart form (ADR-033, CSP-safe), stores it privately with the task as owner, keeps the previous file for a while when it is replaced, and lets the partner and permitted staff download it through short-lived signed links (THREAT-MODEL T9, ADR-041).

**Create**
```
modules/Core/src/Media/ImageProcessor.php                       sniff, limits, orientation, resize, WebP
modules/Partners/src/Support/DocumentFile.php                   fromUpload(): checks and contents
modules/Partners/src/Exceptions/DocumentRefused.php             reason: not_allowed, too_large, too_small, unreadable
modules/Partners/src/Actions/UploadPartnerDocument.php
modules/Partners/src/Checklist/Handlers/DocumentTask.php
modules/Partners/src/Http/Controllers/Partner/DocumentController.php      store, show
modules/Partners/src/Http/Controllers/Admin/PartnerDocumentController.php show (staff)
modules/Partners/routes/admin.php
modules/Partners/resources/views/panels/partner/tasks/document.blade.php
```

**Change**
- `modules/Core/src/Media/MediaPurpose.php`: `PARTNER_DOCUMENT = 'partner_document'`.
- `app/Support/Modules/ManifestValidator.php`: `ROUTE_GROUPS` adds `admin`; `AdminPanelProvider` loads it with `->authenticatedRoutes(fn () => self::moduleRoutes('admin'))` (names `filament.admin.*`, URLs `/admin/...`, behind the admin panel's sign-in, MFA and IP allowlist).
- `modules/Partners/routes/partner.php`: POST `/tasks/{key}/document` (`partners.documents.store`, `throttle:web`), GET `/documents/{requirement}` (`partners.documents.show`, `signed`).
- `modules/Partners/routes/admin.php`: GET `/partner-documents/{requirement}` (`partners.documents.staff`, `signed`).
- Settings (group `partners.documents`): `partners.documents.max_mb` (Integer, 10, 1–10; PHP's upload limit is 12 MB since S3.05), `partners.documents.replaced_keep_days` (Integer, 90, 7–365).
- `tests/TestCase.php`: `documentUpload()` (a minimal valid PDF built in the test, or a JPEG from gd).
- `docs/SECURITY.md` §4 (partner documents as built), `docs/ARCHITECTURE.md` §3 (route group `admin`) and §11, `docs/THREAT-MODEL.md` T9 (M4 part), ADR-041.

**Spec**
- `ImageProcessor::process(string $path, int $maxEdge = 2000, int $minEdge = 300, int $maxPixels = 40_000_000, int $quality = 80): ProcessedImage` (readonly: `contents`, `width`, `height`) — sniffed JPEG, PNG or WebP only; header read before decoding (each side at least `$minEdge`, at most `$maxPixels`); JPEG orientation applied (`exif`); long side scaled to `$maxEdge`; WebP out, so metadata and trailing bytes are gone. Throws `UnreadableImage` (reason). Members' `PayslipImage` is left as it is (no change to M3 code).
- `DocumentFile::fromUpload(UploadedFile $file, array $formats, int $maxMb): DocumentFile` (`contents`, `mime`, `extension`, `width`, `height`) — size first (`too_large` with `:mb`); type sniffed with `finfo`: `application/pdf` (and the first five bytes `%PDF-`) when `pdf` is allowed: stored byte for byte (never opened or rendered on the server); `image/jpeg`, `image/png`, `image/webp` when allowed: through `ImageProcessor` (max edge 2400) to WebP; anything else (HEIC, SVG, HTML, Office files, zip) → `not_allowed`.
- `UploadPartnerDocument::handle(User $actor, PartnerRequirement $row, UploadedFile $file, ?CarbonImmutable $expiresOn): Media` — `partners.business.manage` at the row's partner (or platform `partners.partners.manage` for assisted onboarding, S4.24); allowed while the partner is editable or live (live partners replace expiring documents); formats and size from the requirement's rules (a check task in fallback uses `fallback_formats` and `fallback_max_mb`); `expiresOn` required when the requirement `expires`, after today and within 10 years, else `ValidationException` `expires_on`; `StorePrivateFile` (purpose `partner_document`, owner the row, no expiry); the previous media `expireAt(now + partners.documents.replaced_keep_days)`; row `media_id`, `expires_at`, `reminded_days` null, note cleared, status submitted (`SetRequirementStatus`); audit `partners.document.uploaded` (meta `requirement`, `media`, `type` = pdf or image). The client file name is never stored, shown or logged.
- Task page (document): what is on file ("Uploaded :date" and, when set, "Expires :date"), a download link (signed, 5 minutes), and a native form (`enctype="multipart/form-data"`, CSRF): file input `partners.documents.file` "Choose a file" with hint "PDF, JPG or PNG, up to :mb MB." built from the rules (`accept` attribute too), date input `partners.documents.expires_on` "Expiry date" when the requirement expires, button `partners.documents.upload` "Upload". Errors through `x-ui.error-summary`-like Filament section and field messages: `partners.documents.errors.{not_allowed,too_large,too_small,unreadable,expires_on}` ("This file type cannot be used. Upload a PDF, JPG or PNG.", "The file is too large. Upload a file under :mb MB.", "The photo is too small to read. Take it closer.", "We could not read this file. Try another one.", "Enter an expiry date after today."). Success notification `partners.documents.uploaded` "Document uploaded. We'll check it when we review your application."
- Downloads: `PrivateFileResponse::make($media, '{requirement key}.{ext}', inline: false)` (attachment; a PDF never opens inside our origin). Partner route: the row must belong to the tenant and the user hold `partners.business.manage`, else 404. Staff route: platform `partners.checks.view`, else 404. Both audited `partners.document.downloaded` (meta `requirement`, `media`). URLs made with `URL::temporarySignedRoute(…, now()->addMinutes(DocumentController::URL_MINUTES = 5), …)`.

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Feature/Media/ImageProcessorTest.php` | JPEG with orientation comes out upright WebP without EXIF · too small, too many pixels, wrong type refused · long side scaled |
| `modules/Partners/tests/Feature/Documents/DocumentFileTest.php` | PDF kept byte for byte · a file named `.pdf` holding HTML refused · SVG, HEIC and zip refused · image re-encoded to WebP · size limit with the MB in the message |
| `modules/Partners/tests/Feature/Documents/UploadPartnerDocumentTest.php` | stores under `partner_document/Y/m/{ulid}.pdf` on the private disk (`Storage::fake('local')`), never the client name · row submitted with media and expiry · expiry required and after today when the requirement expires · replacing expires the old media in 90 days · format not in the rules refused · read-only once submitted, allowed again when live · Cashier refused · audit without the file name |
| `modules/Partners/tests/Feature/Documents/DocumentDownloadTest.php` | partner owner downloads through a signed URL as an attachment with no-store, nosniff and sandbox CSP · unsigned or expired URL 403 · another partner's row 404 · staff with `partners.checks.view` downloads through the admin route, without it 404 · downloads audited |
| `modules/Partners/tests/Feature/Documents/DocumentTaskPageTest.php` | the form shows allowed types, size and the expiry field when needed · works as a plain multipart post (no JavaScript) · error messages per reason |

**Verify**
```bash
php artisan test --filter='ImageProcessor|DocumentFile|UploadPartnerDocument|DocumentDownload|DocumentTaskPage'   # all pass
composer check                                                                                                   # green
```

**Gotchas:** `finfo` needs `ext-fileinfo` (in the image already; the CI image job lists it from this slice). Do not try to "clean" PDFs on the server: no parser is on the allowlist; the controls are type sniffing, size, private storage and attachment-only download.

**Commit:** `feat(partners): partner document uploads and signed downloads [S4.12]`

---

## S4.13 Document expiry and reminders

**Goal:** documents with an expiry date remind the partner's owners before they expire (30, 14 and 3 days by default), are marked expired the day after, and show on a Documents page with their status and expiry (PARTNERS §8 Business, ARCHITECTURE §8 "document expiry reminders (daily)").

**Create**
```
modules/Partners/src/Jobs/RemindExpiringDocuments.php
modules/Partners/src/Notifications/{DocumentExpiring,DocumentExpired}.php
modules/Partners/src/Panels/Partner/Pages/Documents.php
modules/Partners/resources/views/panels/partner/documents.blade.php
```

**Change**
- Settings (group `partners.documents`): `partners.documents.remind_days` (List of integers, default `[30, 14, 3]`, each 1–120, at most 5).
- `modules/Partners/module.php`: `schedule` `RemindExpiringDocuments` daily 07:20 Africa/Lagos; notifications `partners.document.expiring`, `partners.document.expired` (MESSAGING §6 lists `partners.document_expiring`; the key follows the `module.subject.verb` shape); `panels.partner` adds `Documents`; help key `partners.portal.documents`.
- `docs/MESSAGING.md` §6 (both types as built), `docs/CONFIGURATION.md` §14.

**Spec**
- `RemindExpiringDocuments` (bulk, `onOneServer`, chunks of 500): rows of type document (and check rows in fallback) that `apply`, have `expires_at`, and status submitted, passed or waived. Days left = `expires_at` − today (Lagos). When days left is in `remind_days` and differs from `reminded_days`: `DocumentExpiring` (mail and database, queued on `messages`) to every owner (users with `partners.business.manage` at the partner), holding the partner ulid, the task label and the date; `reminded_days` = days left. When `expires_at` is before today: `SetRequirementStatus` expired by `system` with note `partners.documents.expired_note` "This document expired on :date. Upload a new one."; `DocumentExpired` to owners; audit by system. One log line `partners.documents.reminded` with `{reminded, expired}` counts.
- Notification copy: subject "Action needed: your :document expires on :date" / "Action needed: your :document has expired"; line "Upload a new one in the partner portal so your deals keep running."; button "Open the partner portal" (tenant home URL).
- `Documents` page (nav group `partners.nav.business` "Business", label "Documents", `canAccess` `partners.business.manage`): table of document rows (task label, status badge, uploaded on, expires on with "Expires in :days days" in warning colour within the first reminder window and "Expired" in danger, download action, "Upload a new one" → task page). Empty state `partners.documents.empty` "You have not uploaded any documents yet." Query count bounded.
- Checklist: an expired row shows "Expired on :date" and counts as not done.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Documents/RemindExpiringDocumentsTest.php` | 30, 14 and 3 days before: one reminder each to owners only (time travel) · running twice the same day sends once · a day after expiry: status expired with note, expired notice, audit by system · a new upload resets the reminders · rows that no longer apply skipped · log line has counts and no names · scheduled daily 07:20 Lagos |
| `modules/Partners/tests/Feature/Documents/DocumentsPageTest.php` | lists document tasks with status and expiry badges · download links signed · Cashier 403 · scope (another partner's rows absent) · query count below 10 |

**Verify**
```bash
php artisan test --filter='RemindExpiringDocuments|DocumentsPage'   # all pass
php artisan schedule:list                                           # RemindExpiringDocuments 07:20
composer check                                                      # green
```

**Commit:** `feat(partners): document expiry, reminders and documents page [S4.13]`

---

## S4.14 Identity check interface, fake driver, settings, `partner_checks`, health check

**Goal:** business checks (CAC, TIN, bank account, and director NIN where a set asks for it) sit behind one driver interface picked in settings, with a fake driver for tests and local work; every check is stored with an encrypted, normalised result, its cost and a name match score; with no provider set up (or the fake in production) every check answers "unavailable", so tasks fall back to an upload (INTEGRATIONS §1 and §6, ADR-040).

**Create**
```
modules/Partners/database/migrations/2027_01_05_000003_create_partner_checks_table.php
modules/Partners/database/migrations/2027_01_05_000004_add_check_foreign_key_to_partner_requirements.php
modules/Partners/src/Checks/{CheckDriver,CheckInput,CheckResult,CheckStatus,CheckManager,FakeCheckDriver,NameMatch}.php
modules/Partners/src/Models/PartnerCheck.php
modules/Partners/src/Actions/RunCheck.php
modules/Partners/src/Health/IdentityChecksHealth.php
```

**Change**
- `modules/Partners/src/PartnersServiceProvider.php`: `CheckManager` singleton; `IdentityChecksHealth` tagged `health.checks`.
- Settings (group `partners.checks`, `partners.settings.manage`): `partners.checks.driver` (Select `fake`, `dojah`; default `fake`), `partners.checks.timeout_seconds` (Integer, 5, 1–30), `partners.checks.per_partner_per_day` (Integer, 10, 1–100), `partners.checks.name_pass` (Integer, 85, 50–100), `partners.checks.name_review` (Integer, 60, 0–99; must be below `name_pass`, checked on save with a rule like `MonthsOrder`), `partners.checks.cost_kobo.cac`, `.tin`, `.bank_account`, `.nin` (Money, 0, 0–10000000).
- `tests/TestCase.php`: `fakeChecks()` (binds and returns the fake). `docs/INTEGRATIONS.md` §6 (interface as built), `docs/DATA-MODEL.md` (`partner_checks` as built), ADR-040.

**Spec**
```php
interface CheckDriver
{
    public function name(): string;
    public function supports(CheckType $type): bool;
    public function check(CheckType $type, CheckInput $input): CheckResult; // never throws for a provider answer or a network failure
    /** @return array<string, string> bank code => bank name; [] when unavailable */
    public function banks(): array;
    public function health(): HealthResult;
}
```
- `CheckType`: `cac`, `tin`, `bank_account`, `nin` (S4.08). `CheckInput` (readonly): `number` (normalised RC/BN/IT number, TIN, 10-digit account number or NIN), `?CacType cacType`, `?string bankCode`, `?string name` (to match). `CheckStatus`: `found`, `not_found`, `unavailable`. `CheckResult` (readonly): `status`, `data` (normalised: cac → `legal_name`, `registered_on` (Y-m-d), `address`, `company_status`, `directors` list of `{name, role}`; tin → `tax_name`; bank_account → `account_name`; nin → `full_name`), `providerRef`, `error` (`not_configured`, `unsupported`, `cap`, `timeout`, `http_5xx`, `http_{status}`, `bad_response`), `costKobo`.
- `CheckManager` (Laravel `Manager`): driver from `partners.checks.driver`. In production the `fake` driver answers every check with `unavailable` / `not_configured` and `banks()` empty: a production install without a provider falls back to uploads rather than refusing applications.
- `FakeCheckDriver` (outside production): records calls; `respond(CheckType $type, string $number, CheckResult $result)` for tests; otherwise numbers ending `000` → `not_found`, ending `999` → `unavailable` (`timeout`), else `found` with cac data (`legal_name` = upper-cased input name or "TEST BUSINESS", plus " LIMITED"; `registered_on` two years ago; address "12 Allen Avenue, Ikeja, Lagos"; one director "Test Director"), tin `tax_name` and bank `account_name` = the upper-cased input name; `banks()` six fixed entries (`044` Access Bank, `058` GTBank, `011` First Bank, `033` UBA, `057` Zenith Bank, `999` Test Bank).
- `NameMatch::score(string $a, string $b): int` (0–100) — both upper-cased, transliterated to ASCII, punctuation removed, words in `NameMatch::SUFFIXES` (`LIMITED`, `LTD`, `PLC`, `NIG`, `NIGERIA`, `ENTERPRISE`, `ENTERPRISES`, `COMPANY`, `CO`, `VENTURES`, `SERVICES`, `THE`) dropped, tokens sorted; score = the larger of `similar_text` percent of the joined tokens and the share of tokens in common × 100, rounded. `best(string $name, Partner $partner): int` = the larger score against legal and trading name.
- `partner_checks`: `id`, `ulid` unique, `partner_id` FK partners cascade, `driver` varchar(40), `type` text (check), `input_hash` char(64), `status` text (check), `error` varchar(40) nullable, `result` text nullable (encrypted cast `encrypted:array`; nin results keep only `found`), `name_score` smallint nullable, `provider_ref` varchar(100) nullable, `cost_kobo` bigint default 0 (check >= 0), `requested_by_user_id` nullable FK users null on delete, timestamps. Indexes (`partner_id`, `type`, `id`), (`type`, `input_hash`). `BelongsToPartner`. Kept 6 years after offboarding (SECURITY §6; deletion arrives with offboarding, M7).
- `RunCheck::handle(User|string $actor, Partner $partner, CheckType $type, CheckInput $input): PartnerCheck` — actor holds `partners.business.manage` (or `partners.bank.manage` for bank accounts) at the partner, or staff `partners.partners.manage`, or `system`; past `per_partner_per_day` checks in the Lagos day (cache counter) → a stored `unavailable` row with error `cap` and no driver call; otherwise the driver (timing measured); `name_score` = `NameMatch::best($result name, $partner)` for tin, bank_account and nin; `cost_kobo` from the setting for the type when the driver was called and answered `found` or `not_found`; audit `partners.check.run` (meta `type`, `driver`, `result` = status, `score`; never the number); log `partners.check` with driver, type, status, error and milliseconds only.
- `IdentityChecksHealth` (name `identity_checks`): fake in production → warning "Business checks are not set up. Partners upload documents instead."; otherwise the driver's `health()`, cached 10 minutes (`partners:checks:health`).

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Checks/RunCheckTest.php` | found result stored encrypted with score and cost · not found and unavailable stored with no cost for unavailable · daily cap stores a `cap` row without calling the driver · Cashier refused, staff with permission allowed · audit and log hold no number (log spy) · nin keeps only `found` and the score · scope leak `assertCannotSeeAcrossPartners(PartnerCheck::class, …)` |
| `modules/Partners/tests/Feature/Checks/CheckManagerTest.php` | picks the driver from the setting · fake in production answers unavailable for every type and no banks |
| `modules/Partners/tests/Unit/NameMatchTest.php` | "Adebayo Stores Ltd" vs "ADEBAYO STORES LIMITED" = 100 · word order ignored · a different business below 60 · suffix-only names do not match everything |
| `modules/Partners/tests/Feature/Checks/IdentityChecksHealthTest.php` | warning for the fake in production · driver health cached |
| `modules/Partners/tests/Feature/Checks/CheckSettingsTest.php` | review below pass enforced on save |

**Verify**
```bash
php artisan migrate && php artisan platform:sync
php artisan test --filter='RunCheck|CheckManager|NameMatch|IdentityChecksHealth|CheckSettings'   # all pass
composer check                                                                                  # green
```

**Commit:** `feat(partners): identity check interface, fake driver and stored checks [S4.14]`

---

## S4.15 First real identity-check driver (Dojah)

**Goal:** a real provider answers CAC, TIN, bank account and NIN lookups through the S4.14 interface, with credentials as settings, a sandbox base URL, timeouts, one retry for safe lookups and no personal data in logs; the gate passes with no credentials and no network (`Http::fake()`), as the Termii driver did (ADR-025, ADR-040).

**Create**
```
modules/Partners/src/Checks/Drivers/DojahDriver.php
modules/Partners/tests/Fixtures/dojah/{cac.json,cac_not_found.json,tin.json,account.json,nin.json,banks.json,balance.json}
```

**Change**
- `CheckManager`: `createDojahDriver()`.
- Settings (group `partners.checks`): `partners.checks.dojah.base_url` (Url, `https://api.dojah.io`; the sandbox is `https://sandbox.dojah.io`), `partners.checks.dojah.app_id` (String, empty), `partners.checks.dojah.secret_key` (Secret, empty).
- `docs/INTEGRATIONS.md` §6 (Dojah as built: endpoints, field mapping, errors), `docs/CONFIGURATION.md` §14.

**Spec**
- Every request: `Http::baseUrl(base_url)->timeout(timeout_seconds)->acceptJson()->withHeaders(['AppId' => app_id, 'Authorization' => secret_key])`; `retry(2, 200, when: connection error or 5xx)` (lookups are safe to repeat); empty `app_id` or `secret_key` → `unavailable` / `not_configured` with no request.
- `cac`: GET `/api/v1/kyc/cac/advance` with `rc` (digits without the prefix) and `type` (`COMPANY` for rc, `BUSINESS_NAME` for bn, `INCORPORATED_TRUSTEES` for it). From `entity`: `company_name` → `legal_name`, `registration_date` → `registered_on` (parsed, Y-m-d), `address` (joined with `city` and `state` when present) → `address`, `status` → `company_status`, `affiliates[]` (`name`, `position`) → `directors` (positions holding DIRECTOR, PROPRIETOR or TRUSTEE).
- `tin`: GET `/api/v1/kyc/tin` with `tin`; `entity.taxpayer_name` (else `company_name`) → `tax_name`.
- `bank_account`: GET `/api/v1/general/account` with `account_number` and `bank_code`; `entity.account_name` → `account_name`.
- `nin`: GET `/api/v1/kyc/nin` with `nin`; `first_name`, `middle_name`, `last_name` → `full_name` (used for the score only; RunCheck stores no name).
- `banks()`: GET `/api/v1/general/banks`, `entity[]` (`name`, `code`), cached 24 hours under `partners:checks:dojah:banks`.
- `health()`: GET `/api/v1/balance`; a numeric `entity.wallet_balance` → ok (balance not shown to partners).
- Answers: 200 with an `entity` object → `found`; 404, or 400 whose `error` says not found → `not_found`; 401 and 403 → `unavailable` `http_401` / `http_403`; 5xx or connection failure after retries → `unavailable` (`http_5xx`, `timeout`); 200 without the expected fields → `unavailable` `bad_response`. `providerRef` from a reference field when present. The raw body is never stored or logged.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Checks/DojahDriverTest.php` | each type maps the fixture to normalised data (`Http::fake` per URL, request asserted: path, query, both headers) · RC, BN and IT send the right `type` and strip the prefix · not found · 401 unavailable · 500 retried then unavailable · timeout unavailable · missing fields `bad_response` · no credentials → no request · banks cached for a day · health ok and failing · logs hold no number or name (log spy) · `Http::preventStrayRequests` stays on |

**Verify**
```bash
php artisan test --filter='DojahDriver'   # all pass with no credentials and no network
composer check                            # green
```

**Gotchas:** check the endpoints, query names and response fields against Dojah's published API reference when building this slice (the plan follows it as last read). If the reference differs, follow it, change the fixtures, and record the difference in PROGRESS.md and INTEGRATIONS §6; the interface and the rest of M4 do not change. Commercial terms (ROADMAP: identity check provider contract) are a business task: the driver ships switched off (`fake`).

**Commit:** `feat(partners): dojah identity check driver [S4.15]`

---

## S4.16 CAC and TIN tasks: auto-fill, confirm or correct, risk flags, fallback to upload

**Goal:** with a valid RC or BN number the legal name, registration date, address and directors fill in; the partner confirms or corrects (a correction flags the partner for review); a TIN is checked against the legal name with a score; when the check service is down or cannot find the number, the task switches to a document upload with a plain note, so there is no dead end (PTR-03, PARTNERS §5 "Business checks").

**Create**
```
modules/Partners/src/Checklist/Handlers/CheckTask.php
modules/Partners/src/Actions/{LookUpCac,ConfirmCacLookup,CheckTaxNumber,SwitchToUpload}.php
modules/Partners/resources/views/panels/partner/tasks/cac.blade.php
modules/Partners/resources/views/panels/partner/tasks/tin.blade.php
```

**Change**
- `Task` page: check tasks render by `rules.check` (cac, tin; bank_account is S4.17; nin renders a NIN form calling `RunCheck` and passing on a score at or above `name_pass`, never storing the number).
- Settings (group `partners.checks`): `partners.flags.new_business_months` (Integer, 6, 1–36): a CAC registration younger than this flags `new_business`.
- `docs/PARTNERS.md` §5 Business checks (as built).

**Spec**
- CAC task page: radios `partners.cac.type` "Type of registration" (RC "Company (RC)", BN "Business name (BN)", IT "Incorporated trustees (IT)"), input `partners.cac.number` "Registration number" with hint "As on your CAC certificate, for example RC 1234567.", button `partners.cac.look_up` "Look up" → `LookUpCac::handle(User $actor, Partner $partner, CacType $type, string $number): PartnerCheck` (normalises with `CacNumber`, refuses an invalid shape with "Enter a registration number like RC 1234567", saves `cac_no` and `cac_type` on the partner, `RunCheck`, links the check to the row).
- Found: a key-value list "Legal name", "Registered on", "Address", "Directors" (names and roles; shown to people with `partners.business.manage` only); buttons `partners.cac.confirm` "This is right" and `partners.cac.correct` "Something is wrong". Correcting shows inputs for legal name, address and registration date prefilled. `ConfirmCacLookup::handle(User $actor, PartnerRequirement $row, PartnerCheck $check, ?CacCorrection $correction)`: writes `legal_name`, `registered_address`, `cac_registered_on` (corrected values when given); `owner_name` and `owner_role` from the first director when both are empty; status passed when the requirement `auto_pass` and nothing was corrected, else submitted; corrected → `FlagPartner` `cac_corrected` (detail: check ulid); `registered_on` younger than `new_business_months` → `new_business`; another partner (not offboarded) with the same `cac_no` → `duplicate_cac` (detail: their ulids, via `DuplicateFinder::findByCac`); then `RefreshFieldRequirements`; audit `partners.cac.confirmed` (meta `check`, `corrected`).
- TIN task page: input `partners.tin.number` "Tax number (TIN)" with hint "8 to 14 digits, from your tax certificate." (needs a legal or trading name; with no legal name the page says "Add your legal name first." with a link to the business details task); button "Check" → `CheckTaxNumber::handle(User $actor, PartnerRequirement $row, string $tin)`: `TaxNumber::valid` else "Enter a tax number of 8 to 14 digits"; partner `tin` and `tin_hash` saved; `RunCheck` with the legal name. Found: score ≥ `name_pass` → passed (when `auto_pass`) or submitted; `name_review` ≤ score < `name_pass` → submitted and `FlagPartner` `name_mismatch` (detail: check ulid, score); below `name_review` → failed with note `partners.tin.mismatch` "The name on this tax number does not match your business name. Check the number, or upload your tax certificate." and an "Upload your certificate instead" button. After saving, the page shows the number masked (`TaxNumber::mask`) and the result in words ("Name matches", "Name is close: we'll check it", "Name does not match").
- Not found (either task): note `partners.checks.not_found` "We could not find :number. Check the number and try again, or upload your certificate." with the form again and the button "Upload your certificate instead". Unavailable: `SwitchToUpload::handle(PartnerRequirement $row, string $reason)` sets `fallback` true and note `partners.checks.fallback_note` "We could not check this automatically. Upload your certificate and we'll check it by hand." at once (the PARTNERS §5 copy), and the page shows the S4.12 upload form with the fallback formats. A partner can also choose the upload themselves. A later successful lookup clears `fallback`.
- The checklist row shows the note; a fallback upload marks the task submitted (review by a person in M5).
- Audit and logs never hold the CAC number in full, the TIN or director names (keys `check`, `score`, `corrected`, `result` only).

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Checks/CacTaskTest.php` | valid RC fills legal name, registration date, address and owner from the fake · BN and IT normalised · invalid shape message · confirm passes with auto-pass, submitted without · correction saves the corrected values, flags `cac_corrected` and leaves the task submitted · young registration flags `new_business` · same CAC on another partner flags `duplicate_cac` · not found shows the retry and upload choice · service down switches to upload with the note and the upload works (PTR-03 "no dead end") · directors hidden from a Cashier (403 on the page) |
| `modules/Partners/tests/Feature/Checks/TinTaskTest.php` | matching name passes · close name submitted with `name_mismatch` · different name failed with the note and upload choice · number saved encrypted with hash and shown masked · needs a legal name first · audit has no TIN (masked key and no value) |
| `modules/Partners/tests/Feature/Checks/SwitchToUploadTest.php` | sets fallback and note · later found lookup clears it · fallback upload uses the fallback formats |

**Verify**
```bash
php artisan test --filter='CacTask|TinTask|SwitchToUpload'   # all pass
composer check                                               # green
```
Browser (fake driver): RC ending `999` shows the upload fallback; ending `000` shows not found; any other fills the details.

**Commit:** `feat(partners): CAC and TIN checks with auto-fill and upload fallback [S4.16]`

---

## S4.17 Bank account with name match (can-follow)

**Goal:** a partner that must be paid (group buy suppliers by default) adds one bank account; the account name is looked up and matched to the legal or trading name with a score; the number is stored encrypted with a hash and the last 4 digits; saving needs the password again; all owners are emailed; if the lookup is down, a bank letter upload goes to review (PARTNERS §5 "Getting paid", THREAT-MODEL T12 M4 part, ADR-043).

**Create**
```
modules/Partners/database/migrations/2027_01_06_000001_create_bank_accounts_table.php
modules/Partners/src/Models/BankAccount.php
modules/Partners/src/Enums/BankAccountStatus.php           pending, verified, review, failed, replaced
modules/Partners/src/Actions/SaveBankAccount.php
modules/Partners/src/Checklist/Handlers/BankAccountTask.php
modules/Partners/src/Panels/Partner/Pages/BankAccountPage.php
modules/Partners/src/Notifications/BankAccountChanged.php
modules/Partners/resources/views/panels/partner/bank-account.blade.php
```

**Change**
- `modules/Partners/module.php`: `panels.partner` adds `BankAccountPage` (nav group Business, label "Bank account"); notification `partners.bank_account.changed` (category `security`); help key `partners.portal.bank_account`.
- `docs/DATA-MODEL.md` (`bank_accounts` as built), `docs/SECURITY.md` §2 (re-check for bank changes as built), ADR-043.

**Spec**
- `bank_accounts`: `id`, `ulid` unique, `owner_type` varchar(100), `owner_id` bigint, `bank_code` varchar(10), `bank_name` varchar(100), `account_no` text (encrypted cast), `account_no_hash` char(64), `account_no_last4` char(4), `account_name` varchar(150) nullable, `name_score` smallint nullable, `status` text default `pending` (check), `verified_at` nullable, `check_id` nullable FK partner_checks null on delete, `media_id` nullable FK media null on delete (bank letter), `provider_recipient_ref` varchar(100) nullable (M7), `created_by_user_id` nullable FK users null on delete, timestamps. Partial unique (`owner_type`, `owner_id`) where `status in ('pending','verified','review')`; index (`account_no_hash`). Not scoped by `PartnerScope` (morph owner): read only through `Partner::bankAccount()` (current) inside the tenant.
- `SaveBankAccount::handle(User $actor, Partner $partner, string $bankCode, string $accountNo, string $password): BankAccount` — `partners.bank.manage` at the partner; password checked with `Hash::check` against the actor's (else `ValidationException` `password` "That password is not right."); the partner must be editable, else `ValidationException` "To change your bank account after going live, contact us." (the 24-hour cooling-off and payout hold arrive with payouts, M7); 10 digits (NUBAN) else "Enter a 10-digit account number"; the current account becomes `replaced`; `RunCheck` bank_account with the name; found: `account_name`, `name_score`, status `verified` (≥ `name_pass`, `verified_at` now) / `review` (≥ `name_review`) / `failed`; the `bank_account` row passed / submitted / failed (note "The account name does not match your business name. Check the bank and number, or upload a letter from your bank."); unavailable: status `pending`, row `fallback` and the bank-letter upload (formats pdf, jpeg, png; 5 MB). Audit `partners.bank_account.saved` (meta `status`, `score`, `last4`; never the number). After commit `BankAccountChanged` (mail, queued on `messages`) to every owner and to the contact email: "The bank account for :business was changed to :bank ending :last4. If you did not do this, contact us at once."
- Page: current account ("GTBank ending 6789 · ADEBAYO STORES LTD · Name matches"), form: native select `partners.bank.bank` "Bank" (from `CheckManager` `banks()`; when empty: text input "Bank name" and the upload path), `partners.bank.number` "Account number" (`inputmode="numeric"`, 10 digits), `partners.bank.password` "Your password" with hint "We ask again because this decides where money goes.", button "Check and save". The account number is never shown again in full.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Bank/SaveBankAccountTest.php` | matching name verified and task passed · close name review · different name failed with note · lookup down → pending with upload fallback · number encrypted, hash and last 4 stored · old account replaced (only one current) · wrong password refused · Business manager refused, Partner finance allowed · refused once submitted or live with the contact message · owners and contact emailed with last 4 only · audit has no number |
| `modules/Partners/tests/Feature/Bank/BankAccountPageTest.php` | bank list from the driver · free text and upload when no banks · page hidden from roles without `partners.bank.manage` · another partner's account never shown |

**Verify**
```bash
php artisan migrate
php artisan test --filter='SaveBankAccount|BankAccountPage'   # all pass
composer check                                                # green
```

**Commit:** `feat(partners): bank account with name match [S4.17]`

---
## S4.18 Brands: logo and description, public images, multi-brand

**Goal:** a partner has one or more brands (PARTNERS §14 multi-brand), each with a name, a description per language, categories and a logo that is cropped square and stored as 128 and 256 px WebP on the public disk, served by a cached route; the "Logo and description" task passes when the primary brand has both (DESIGN §3, ADR-041).

**Create**
```
modules/Core/src/Media/StorePublicImage.php
modules/Core/src/Http/Controllers/PublicImageController.php
modules/Partners/src/Data/BrandData.php
modules/Partners/src/Actions/{SaveBrand,UploadBrandLogo,DeleteBrand,MakePrimaryBrand}.php
modules/Partners/src/Checklist/Handlers/BrandTask.php
modules/Partners/src/Panels/Partner/Resources/BrandResource.php
modules/Partners/src/Panels/Partner/Resources/BrandResource/Pages/{ListBrands,CreateBrand,EditBrand}.php
modules/Partners/src/Http/Controllers/Partner/BrandLogoController.php
modules/Partners/resources/views/panels/partner/brand-logo.blade.php
```

**Change**
- `modules/Core/src/Media/ImageProcessor.php`: `square(string $path, int $size, int $minEdge = 128): ProcessedImage` (centre crop, then scale).
- `modules/Core/src/Media/MediaPurpose.php`: `BRAND_LOGO = 'brand_logo'`. `PurgeExpiredMedia`: also deletes each path in `variants` (a logo has two files).
- `modules/Core/routes/web.php`: GET `/m/{media}/{variant}` (`core.media.public`, `throttle:web`; open before setup is not needed).
- `modules/Partners/routes/partner.php`: POST `/brands/{brand}/logo` (`partners.brands.logo`).
- Settings (group `partners.portal`): `partners.brands.max` (Integer, 20, 1–200), `partners.brands.logo_max_mb` (Integer, 2, 1–10).
- `modules/Partners/module.php`: `panels.partner` adds `BrandResource`; help keys `partners.portal.brands`, `partners.portal.brand_edit`.
- `docs/ARCHITECTURE.md` §11 (public images as built), `docs/DATA-MODEL.md` (`media` purposes; `visibility` public now used).

**Spec**
- `StorePublicImage::handle(array $variants, string $purpose, ?Model $owner = null): Media` (`$variants` = name → `ProcessedImage`) — writes `{purpose}/{Y}/{m}/{ulid}-{name}.webp` on the `public` disk, then one `media` row (`visibility` public, `path` = the largest variant, `variants` = name → path). `PublicImageController::show(string $media, string $variant)`: a public media row and a known variant, else 404; streams the file with `Content-Type: image/webp`, `Cache-Control: public, max-age=31536000, immutable` (a new upload is a new ulid), `X-Content-Type-Options: nosniff`. It never serves private media.
- `UploadBrandLogo::handle(User $actor, PartnerBrand $brand, UploadedFile $file): Media` — `partners.brands.manage`; size ≤ `logo_max_mb`; JPEG, PNG or WebP (sniffed); square 256 and 128 variants; the old logo `expireAt(now)`; `logo_media_id`; audit `partners.brand.logo_changed` (meta `brand`, `media`); then `BrandTask::refresh`. SVG logos are refused (`DocumentRefused`-style message "Upload a JPG, PNG or WebP logo.").
- `SaveBrand::handle(User $actor, Partner $partner, ?PartnerBrand $brand, BrandData $data): PartnerBrand` — `partners.brands.manage`; name 2–150 (unique per partner, case-insensitive), slug from the name; description per locale (English 20–500 for the task to pass, others 0–500); categories must be active `partner_category` terms not listed in `partners.apply.restricted_categories`; at most `partners.brands.max` brands; audit `partners.brand.saved` (meta `brand`, `fields`); `BrandTask::refresh`. `MakePrimaryBrand` swaps the primary in one transaction. `DeleteBrand`: not the primary (`LogicException`); its locations keep existing with no brand; audit.
- `BrandTask::refresh`: passed when the primary brand has an English description of at least 20 characters and, if `rules.needs_logo`, a logo; else missing. Allowed while editable or live (PARTNERS §11: description and photos change instantly after going live).
- `BrandResource` (slug `brands`, nav label "Brands", sort 20): list with logo (initials tile when none, DESIGN §3), name, primary badge, categories; form: name, description section per locale (English first, labelled "Description (English)" with counter; others "(optional)"), categories `CheckboxList`; edit page has the logo section: current logo at 128 px with empty `alt` (the name is next to it) and a native multipart form "Choose a logo" / "Upload logo" with hint "Square works best. JPG, PNG or WebP, up to :mb MB." Actions "Make primary", "Delete" (confirmation "Delete :name? Its locations stay, with no brand.").

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Feature/Media/PublicImageTest.php` | stores two variants on the public disk and one row · route serves a variant with long cache and nosniff · private media 404 · unknown variant 404 · purge deletes both files |
| `modules/Partners/tests/Feature/Brands/BrandsTest.php` | create, edit, make primary, delete (not primary) · name unique per partner · restricted and inactive categories refused · max brands · Cashier 403, Business manager allowed · task passes with description and logo, not without · scope leak via the resource (another partner's brand 404) · list query count below 10 |
| `modules/Partners/tests/Feature/Brands/BrandLogoTest.php` | JPEG becomes square 128 and 256 WebP · SVG and too-large refused with messages · old logo expires · plain multipart post works without JavaScript · audit |

**Verify**
```bash
php artisan test --filter='PublicImage|BrandsTest|BrandLogo'   # all pass
composer check                                                 # green
```

**Commit:** `feat(partners): brands with logos and descriptions [S4.18]`

---

## S4.19 Locations: one or many, opening and holiday hours

**Goal:** a partner adds, edits and closes locations with address, state, optional LGA, phone and coordinates, weekly opening hours and holiday hours (PARTNERS §2 "location hours and holiday hours model", PTR-04); duplicates within the partner are refused; the "Locations and opening hours" task passes once enough locations have hours.

**Create**
```
modules/Partners/src/Locations/{OpeningHours,HolidayHours}.php        value objects
modules/Partners/src/Data/LocationData.php
modules/Partners/src/Actions/{SaveLocation,CloseLocation,AddHolidayHours,RemoveHolidayHours}.php
modules/Partners/src/Checklist/Handlers/LocationsTask.php
modules/Partners/src/Panels/Partner/Resources/LocationResource.php
modules/Partners/src/Panels/Partner/Resources/LocationResource/Pages/{ListLocations,CreateLocation,EditLocation}.php
```

**Change**
- Settings (group `partners.locations`): `partners.locations.max` (Integer, 5000, 1–100000).
- `modules/Partners/module.php`: `panels.partner` adds `LocationResource`; help keys `partners.portal.locations`, `partners.portal.location_edit`.
- `docs/PARTNERS.md` §8 Locations (as built: one opening span per day, no overnight spans, typed coordinates; map in M10).

**Spec**
- `OpeningHours`: days `mon`…`sun`, each a list of at most one `[open, close]` pair (`HH:MM`, 24-hour, close after open; an empty list = closed); `fromArray(array): self` (throws `InvalidArgumentException`), `toArray()`, `isOpenAt(CarbonImmutable $at): bool` (Lagos), `summary(): string` ("Mon–Fri 8am to 8pm · Sat 9am to 2pm · Sun closed", ui-copy time format), `hasOpenDay(): bool`. `HolidayHours`: list of `{date: Y-m-d, closed: bool, open?: HH:MM, close?: HH:MM}`, at most 60 entries, dates within a year from today, one per date; `forDate()` wins over the weekly hours in `isOpenAt`.
- `SaveLocation::handle(User $actor, Partner $partner, ?PartnerLocation $location, LocationData $data): PartnerLocation` — `partners.locations.manage` (or staff `partners.partners.manage` for assisted onboarding); allowed while editable or live (instant after going live, PARTNERS §11); name 2–150, address 5–300, state in `NigerianStates::CODES`, LGA 0–80, phone any Nigerian number (`PhoneNumber::tryParse`), lat and lng both or neither and inside Nigeria, brand one of the partner's; the same `address_key` as another location of the partner → `ValidationException` `name` "You already have a location with this name and address."; at most `partners.locations.max`; audit `partners.location.saved` (meta `location`, `fields`); `LocationsTask::refresh`. `CloseLocation` (status closed, confirmation), `AddHolidayHours` / `RemoveHolidayHours` (audited, `partners.location.holiday_saved`).
- `LocationsTask::refresh`: passed when active locations ≥ `rules.min` and each of them `hasOpenDay()`; else missing.
- `LocationResource` (slug `locations`, nav label "Locations", sort 30): table name, brand, state name, address (wrapped), today's hours ("Open today 8am to 8pm" / "Closed today"), status badge; filters state, brand, status (native selects above the table); search by name (`$tableSearch` without `#[Url]`); 25 a page. Form sections: "Where it is" (name, brand select "All brands" default, address textarea, state select, LGA "(optional)", phone "(optional)", latitude and longitude "(optional)" with hint "From a map app: press and hold your shop, then copy the numbers."), "Opening hours" (seven rows: day label, checkbox "Closed", native time inputs "Opens" and "Closes"; header action "Copy Monday to Tuesday–Friday"), and on edit "Holiday hours" (list with Remove, action "Add holiday hours": date, Closed or open and close). Row action "Mark as closed" ("Mark :name as closed? Members will stop seeing it.").

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Unit/OpeningHoursTest.php` | from and to array · close before open refused · two spans refused · `isOpenAt` with a holiday closed and a holiday with short hours · summary text groups days |
| `modules/Partners/tests/Feature/Locations/LocationsTest.php` | create with hours, edit, close · duplicate name and address refused · coordinates outside Nigeria refused, one of the pair refused · brand of another partner refused · allowed when live, refused when submitted · task passes with one location that opens one day · Cashier 403 · another partner's location 404 · list query count below 10 · search term not in the URL |
| `modules/Partners/tests/Feature/Locations/HolidayHoursTest.php` | add and remove, one per date, within a year, at most 60 |

**Verify**
```bash
php artisan test --filter='OpeningHours|LocationsTest|HolidayHours'   # all pass
composer check                                                        # green
```
Browser: the location form at 360 px and 200% text (the seven hour rows reflow), keyboard only, native time inputs.

**Commit:** `feat(partners): locations with opening and holiday hours [S4.19]`

---

## S4.20 CSV and XLSX readers move to Core (can-follow)

**Goal:** the M3 CSV and XLSX readers become a Core service so Partners can read location files without depending on Members; Members behaves exactly as before.

**Create** (moves with `git mv`, namespaces changed)
```
modules/Core/src/Tabular/TableReader.php       was Modules\Members\Lists\ListReader
modules/Core/src/Tabular/CsvReader.php         was Modules\Members\Lists\CsvReader
modules/Core/src/Tabular/XlsxReader.php        was Modules\Members\Lists\XlsxReader
modules/Core/src/Tabular/ZipEntryLimit.php     was Modules\Members\Lists\ZipEntryLimit
modules/Core/src/Tabular/Cell.php              was Modules\Members\Lists\Cell
modules/Core/src/Tabular/UnreadableTable.php   was Modules\Members\Lists\UnreadableList
modules/Core/src/Tabular/TableFormat.php       was Modules\Members\Lists\ListFormat
modules/Core/tests/Unit/Tabular/CsvReaderTest.php    was modules/Members/tests/Unit/CsvReaderTest.php
modules/Core/tests/Unit/Tabular/XlsxReaderTest.php   was modules/Members/tests/Unit/XlsxReaderTest.php
```

**Change**
- Imports only in `modules/Members/src/Actions/UploadMemberList.php`, `Http/Controllers/Union/MemberListUploadController.php`, `Jobs/ProcessMemberList.php`, `Models/MemberList.php` (the `format` cast now `TableFormat`; stored values `csv` and `xlsx` unchanged), `Panels/Union/Resources/MemberListResource/Pages/MapMemberList.php`, `modules/Members/tests/Feature/Lists/UploadXlsxListTest.php`. `ColumnGuesser`, `ListMapping` and `ListProblem` stay in Members.
- The moved tests change only their namespace and imports; every case and assertion stays (regression rule: the total count does not change in this slice).
- `docs/ARCHITECTURE.md` §3 (Core: tabular readers), ADR-032 "As built (S4.20): moved to `Modules\Core\Tabular`".

**Spec**
- No behaviour change: same limits, same cleaning (`Cell::clean`), same `TableFormat::detect()`, same exception messages. `tests/Support/Xlsx.php` stays where it is.
- An arch test keeps modules from reaching into each other: `tests/Arch/ModuleBoundariesTest.php` (extend if present, else create) asserts `Modules\Partners` uses nothing from `Modules\Members`.

**Tests**
| File | Cases |
|---|---|
| moved reader tests | unchanged cases pass under the new namespace |
| every `Members` list test | unchanged and green |
| `tests/Arch/ModuleBoundariesTest.php` | Partners does not depend on Members |

**Verify**
```bash
php artisan test --filter='CsvReader|XlsxReader|MemberList|UploadXlsxList|ModuleBoundaries'   # all pass
composer check                                                                              # green; test count up by the arch case only
```

**Commit:** `refactor(core): move the CSV and XLSX readers to Core [S4.20]`

---

## S4.21 Bulk location import with mapping, validation, duplicates and preview; export (can-follow)

**Goal:** a chain uploads a CSV or XLSX file of locations, maps its columns, sees a preview that says for each row whether it is new, an update (same reference), already listed or has a problem, and saves the good rows in one step; it can download its locations as CSV (PARTNERS §14 bulk locations, PTR-04).

**Create**
```
modules/Partners/database/migrations/2027_01_07_000001_create_location_imports_table.php
modules/Partners/src/Models/LocationImport.php
modules/Partners/src/Enums/{LocationImportStatus,LocationField,LocationRowOutcome,LocationProblem}.php
modules/Partners/src/Locations/{LocationMapping,LocationColumnGuesser,LocationRowValidator,HoursText,LocationPreview}.php
modules/Partners/src/Actions/{UploadLocationImport,MapLocationImport,SaveLocationImport,DiscardLocationImport}.php
modules/Partners/src/Http/Controllers/Partner/{LocationImportController,LocationExportController}.php
modules/Partners/src/Panels/Partner/Resources/LocationResource/Pages/{ImportLocations,MapLocationImport,PreviewLocationImport}.php
modules/Partners/resources/views/panels/partner/locations/{import,map,preview}.blade.php
```

**Change**
- `modules/Core/src/Media/MediaPurpose.php`: `LOCATION_IMPORT = 'location_import'`.
- `modules/Partners/routes/partner.php`: POST `/location-imports` (`partners.locations.import`), GET `/locations/export` (`partners.locations.export`).
- Settings (group `partners.locations`): `partners.locations.import_max_rows` (Integer, 2000, 100–20000), `partners.locations.import_max_mb` (Integer, 5, 1–10).
- `modules/Partners/module.php`: help keys `partners.portal.locations.import`, `.map`, `.preview`.

**Spec**
- `location_imports`: `id`, `ulid` unique, `partner_id` FK partners cascade, `media_id` nullable FK media null on delete, `format` text (check csv, xlsx), `has_header` boolean default true, `mapping` jsonb nullable, `status` text default `uploaded` (check uploaded, mapped, saved, discarded), `row_count`, `created_count`, `updated_count`, `skipped_count` integer default 0, `created_by_user_id` nullable FK users null on delete, `saved_at`, timestamps. `BelongsToPartner`.
- Upload (native multipart form on `ImportLocations`): `TableFormat::detect`, size ≤ `import_max_mb`, private media expiring in 24 hours; more than `import_max_rows` rows → refused "This file has more than :max rows. Split it into smaller files." Fields (`LocationField`): name (required), address (required), state (required), lga, brand, phone, latitude, longitude, hours, reference; `LocationColumnGuesser` matches headers case-insensitively ("name", "location", "branch", "shop"; "address", "street"; "state"; "lga", "local government"; "brand"; "phone", "telephone"; "lat", "latitude"; "lng", "lon", "longitude"; "hours", "opening hours"; "ref", "reference", "code", "id").
- `LocationRowValidator::check(array $cells, LocationMapping $map, Partner $partner): LocationRowResult` — as `SaveLocation`'s rules; state accepts a code or a state name ("Lagos", "Lagos State", "FCT", "Abuja"); brand matched by name to the partner's brands (else `unknown_brand`); hours through `HoursText::parse("Mon-Fri 08:00-18:00; Sat 09:00-14:00; Sun closed")` (day ranges, `closed`, 24-hour or `8am`; else `bad_hours`); empty hours allowed. `LocationProblem`: `missing_name`, `missing_address`, `bad_state`, `unknown_brand`, `bad_phone`, `bad_coordinates`, `bad_hours`, `too_long`. Outcome (`LocationRowOutcome`): `new`, `update` (reference matches an existing location of the partner), `duplicate` (same `address_key` as an existing location without a matching reference, or as an earlier row in the file), `problem`.
- Preview page: totals ("12 new · 3 updates · 2 already listed · 1 with problems"), a table of up to 100 rows (row number, name, state, outcome badge, problem label), and "Showing :count of :total rows." (the full file is checked on save, in the same way); buttons "Save :count locations" and "Discard". The page reads the file once per request (2,000 rows by default).
- `SaveLocationImport::handle(User $actor, LocationImport $import): LocationImport` — `partners.locations.manage`; status `mapped` only (`LogicException`); one transaction; creates `new` rows, updates `update` rows (name, address, state, LGA, brand, phone, coordinates, hours when given), skips duplicates and problems; respects `partners.locations.max`; counts saved; status saved; media `expireAt(now)`; audit `partners.location_import.saved` (meta counts); `LocationsTask::refresh`. `DiscardLocationImport`: status discarded, media expires now.
- Export: CSV (UTF-8 with BOM, header row) of the partner's locations: name, address, state, lga, brand, phone, latitude, longitude, hours (`HoursText::format`), reference, status; every cell that starts with `=`, `+`, `-`, `@`, tab or carriage return is prefixed with `'`; streamed as an attachment `locations.csv` with `no-store`; audit `partners.locations.exported` (meta `count`).

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Unit/HoursTextTest.php` | day ranges, closed days, `8am` and `08:00`, bad text refused, format round trip |
| `modules/Partners/tests/Feature/Locations/LocationImportTest.php` | CSV and XLSX (built with `Tests\Support\Xlsx`) upload, guessed mapping, preview outcomes for new, update, duplicate in file, duplicate of existing, each problem · state names accepted · saving creates and updates in one transaction and skips the rest · too many rows refused · saved and discarded imports cannot be saved again · file expires · Cashier 403 · another partner's import 404 · scope leak `assertCannotSeeAcrossPartners(LocationImport::class, …)` · works as plain posts |
| `modules/Partners/tests/Feature/Locations/LocationExportTest.php` | header and rows · formula cells prefixed · attachment, no-store · audit with the count |

**Verify**
```bash
php artisan migrate
php artisan test --filter='HoursText|LocationImport|LocationExport'   # all pass
composer check                                                        # green
```

**Commit:** `feat(partners): bulk location import with preview, and export [S4.21]`

---

## S4.22 Agreements I: versions, plain summary and what changed (admin)

**Goal:** staff write versions of the partner agreement in Admin → Partners → Agreements: a plain-language summary, the full terms and "what changed", per language, with an effective date; publishing freezes a version for good and, when partners signed an earlier one, tells their owners at least `partners.agreements.notice_days` ahead (PARTNERS §5 Stage 4, PTR-06, ADR-042).

**Create**
```
modules/Partners/database/migrations/2027_01_07_000002_create_agreements_table.php
modules/Partners/database/migrations/2027_01_07_000003_create_agreement_acceptances_table.php
modules/Partners/src/Models/{Agreement,AgreementAcceptance}.php
modules/Partners/src/Enums/AgreementType.php                 partner, union, member_terms, privacy
modules/Partners/src/Agreements/{Agreements,AgreementText}.php
modules/Partners/src/Data/AgreementData.php
modules/Partners/src/Actions/{SaveAgreementDraft,PublishAgreement}.php
modules/Partners/src/Jobs/NotifyAgreementUpdate.php
modules/Partners/src/Notifications/AgreementUpdated.php
modules/Partners/src/Panels/Admin/Resources/AgreementResource.php
modules/Partners/src/Panels/Admin/Resources/AgreementResource/Pages/{ListAgreements,CreateAgreement,EditAgreement,ViewAgreement}.php
```

**Change**
- Settings (group `partners.agreements`): `partners.agreements.notice_days` (Integer, 30, 0–90).
- `modules/Partners/module.php`: `panels.admin` adds `AgreementResource`; notification `partners.agreement.updated`; help keys `partners.admin.agreements`, `partners.admin.agreement_edit`.
- `docs/DATA-MODEL.md` (`agreements`, `agreement_acceptances` as built), ADR-042. The union agreement (M2: `orgs.union_agreement.*` settings and organisation columns) is not moved in M4: the table allows type `union` so a later slice can, with its own migration path.

**Spec**
- `agreements`: `id`, `ulid` unique, `type` text (check), `version` varchar(20) (`^[A-Za-z0-9.-]+$`), `summary` jsonb (locale → text, English required, 50–3000), `body` jsonb (locale → text, English required, at most 100,000), `changes` jsonb default `{}` (locale → text, at most 3000; English required when the type already has a published version), `effective_at` timestamptz, `requires_resign` boolean default true, `published_at` nullable, `published_by` nullable FK users null on delete, `created_by` nullable FK users null on delete, timestamps. Unique (`type`, `version`). Trigger `agreements_published_frozen` (BEFORE UPDATE OR DELETE): refuses a delete of a published row and any change to `type`, `version`, `summary`, `body`, `changes`, `effective_at`, `requires_resign` or `published_at` once `published_at` is set.
- `agreement_acceptances`: `id`, `ulid` unique, `agreement_id` FK agreements restrict, `acceptor_type` varchar(100), `acceptor_id` bigint, `user_id` FK users restrict, `signed_name` varchar(150), `locale` varchar(5), `summary_hash` char(64), `ip` inet nullable, `ua` varchar(255) nullable, `pdf_media_id` nullable FK media null on delete, `created_at` timestamptz default now (no `updated_at`). Unique (`agreement_id`, `acceptor_type`, `acceptor_id`); index (`acceptor_type`, `acceptor_id`, `created_at`). Trigger `agreement_acceptances_append_only`: refuses DELETE, and UPDATE of anything except `pdf_media_id` from null to a value (S4.23 sets it once).
- `Agreements::current(AgreementType $type, ?CarbonImmutable $at = null): ?Agreement` (published, `effective_at` ≤ at, latest `effective_at`), `upcoming(AgreementType $type): ?Agreement` (published, `effective_at` in the future, the soonest), `signedBy(Model $acceptor, Agreement $agreement): ?AgreementAcceptance`.
- `AgreementText::render(string $text): HtmlString` — escapes everything, then: a blank line starts a paragraph, lines starting `- ` become a list, a line starting `## ` becomes an `h3`. No HTML is ever taken from the text. `summaryFor(Agreement, string $locale): string` and `bodyFor()` fall back to English.
- `SaveAgreementDraft::handle(User $actor, ?Agreement $agreement, AgreementData $data): Agreement` — platform `partners.agreements.manage`; only unpublished rows; audit `partners.agreement.saved` (meta `agreement`, `version`).
- `PublishAgreement::handle(User $actor, Agreement $agreement): Agreement` — permission as above; draft only; `effective_at` at least `notice_days` from now when any acceptance of an earlier version of the type exists, else not in the past (`ValidationException` `effective_at` "The new version must start at least :days days from today, so partners have notice."); `published_at`, `published_by`; audit `partners.agreement.published`; after commit `NotifyAgreementUpdate($agreementId)` (bulk, chunks of 200): `AgreementUpdated` (mail and database) to the owners of every partner that signed an earlier version: subject "Our partner agreement is changing on :date", the "what changed" text, "Sign the new version in the partner portal before :date to keep your deals running." when `requires_resign`.
- `AgreementResource` (slug `partners/agreements`, nav group Partners, label "Agreements", sort 30, `canViewAny` = `partners.agreements.manage`): list (type, version, effective, status badge Draft / Published / In force / Replaced, signatures count); form for drafts: type (native select; M4 offers `partner` only), version, summary, body and changes per locale (English required, then "(optional)" sections), effective date and time (Lagos), requires re-signing toggle; view page renders summary and body with `AgreementText` exactly as partners see them; action "Publish" with confirmation stating the effect ("Publish version :version? It cannot be changed after this. Partners who signed an earlier version get an email now and must sign this one by :date.").

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Agreements/AgreementsTest.php` | draft saved and edited · publish freezes it: the trigger refuses an update of the body and a delete (raw query) · notice days enforced only when an earlier version was signed · current and upcoming by effective date · staff without permission 403 · audit entries |
| `modules/Partners/tests/Feature/Agreements/AgreementAcceptanceTableTest.php` | append only: delete and update refused, `pdf_media_id` can be set once from null · unique per agreement and acceptor |
| `modules/Partners/tests/Unit/AgreementTextTest.php` | escapes `<script>` and attributes · paragraphs, lists and headings · locale fallback |
| `modules/Partners/tests/Feature/Agreements/NotifyAgreementUpdateTest.php` | owners of partners that signed an earlier version notified, others not · re-sign line only when required |

**Verify**
```bash
php artisan migrate
php artisan test --filter='AgreementsTest|AgreementAcceptanceTable|AgreementText|NotifyAgreementUpdate'   # all pass
composer check                                                                                         # green
```

**Commit:** `feat(partners): agreement versions with summary and what changed [S4.22]`

---

## S4.23 Agreements II: signing, PDF copy (dompdf), new versions and re-signing

**Goal:** a partner owner reads the plain summary, opens the full terms, types their full name and ticks a box; we record the version, time, address, browser, user and a hash of the summary shown, make a PDF copy with dompdf and email it; staff can never sign for a partner; a new version shows a "what changed" banner and the agreement task asks for a new signature by its effective date (PTR-06, PTR-13, PARTNERS §5 Stage 4, ADR-042, ADR-013).

**Create**
```
modules/Partners/src/Actions/SignPartnerAgreement.php
modules/Partners/src/Agreements/AgreementPdf.php                renders the print view with dompdf
modules/Partners/src/Jobs/{BuildAgreementPdf,ResyncAgreementTasks}.php
modules/Partners/src/Notifications/AgreementSignedCopy.php
modules/Partners/src/Checklist/Handlers/AgreementTask.php
modules/Partners/src/Panels/Partner/Pages/AgreementPage.php
modules/Partners/src/Http/Controllers/Partner/AgreementPdfController.php
modules/Partners/src/Http/Controllers/Admin/AgreementPdfController.php
modules/Partners/resources/views/panels/partner/agreement.blade.php
modules/Partners/resources/views/pdf/agreement.blade.php
```

**Change**
- `composer require dompdf/dompdf:^3.1` (allowlisted, AGENTS.md §4; record the installed version and its dependencies in PROGRESS.md; stop if the dry run fails or pulls a package outside dompdf's own `dompdf/*`, `masterminds/html5` and `sabberworm/php-css-parser`).
- `composer.json` `require`: `ext-dom`, `ext-mbstring`. `scripts/doctor.sh` and the CI `image` job check `dom`, `mbstring` and `fileinfo` (all in the Alpine image's PHP; if one is missing there, add it to `install-php-extensions` in the Dockerfile in this slice).
- `modules/Core/src/Media/MediaPurpose.php`: `AGREEMENT_COPY = 'agreement_copy'`.
- `PublishAgreement` (S4.22) dispatches `ResyncAgreementTasks` after commit.
- `modules/Partners/routes/partner.php`: GET `/agreement/copy/{acceptance}` (`partners.agreements.pdf`, `signed`); `routes/admin.php`: GET `/partner-agreements/{acceptance}` (`partners.agreements.staff_pdf`, `signed`).
- `modules/Partners/module.php`: `panels.partner` adds `AgreementPage` (nav group Business, label "Agreement"); notification `partners.agreement.signed`; help key `partners.portal.agreement`.
- `docs/INTEGRATIONS.md` §11 (PDF as built), `docs/SECURITY.md` §8 (agreement acceptances as built), `docs/CONFIGURATION.md` §4 (signed PDFs keep the brand name they were made with).

**Spec**
- `AgreementPage` (`canAccess` = `partners.portal.access`): `h1` `partners.agreement.title` "Partner agreement"; "Version :version · In force from :date"; when the partner has signed: banner success "Signed by :name on :date." with "Download your signed copy (PDF)" (signed link, 5 minutes; shown to holders of `partners.business.manage` or `partners.agreements.sign`). The summary first (`h2` "The short version", `AgreementText`), then a native `<details>` "Read the full terms" with the body (works without JavaScript). When an upcoming version exists: banner info "A new version starts on :date." with its "What changed" text and the signing form for that version. The signing form (only for `partners.agreements.sign`; others see "Only an owner of :business can sign."): input `partners.agreement.name` "Type your full name to sign" (2–150, `autocomplete="name"`), checkbox `partners.agreement.confirm` "I agree to the partner agreement for :business", button `partners.agreement.button` "Sign the agreement". With no published partner agreement: `partners.agreement.none` "The partner agreement is not ready yet. We'll email you when it is." and no form.
- `SignPartnerAgreement::handle(User $actor, Partner $partner, Agreement $agreement, string $signedName, bool $agreed, string $ip, ?string $ua, string $locale): AgreementAcceptance` — actor type `partner` and `partners.agreements.sign` at the partner via `PartnerAccess` (staff, union and member accounts → `AuthorizationException`, whatever their permissions: PTR-13); agreement published, type partner, current or upcoming; `agreed` true and name 2–150 (`ValidationException`); already signed by this partner → returns that acceptance; inserts the acceptance (`summary_hash` = sha256 of `AgreementText::summaryFor($agreement, $locale)`, `ua` cut to 255); the `agreement` requirement row passed when the signed version is the current one, or the upcoming one while the current is also signed; audit `partners.agreement.signed` (meta `agreement`, `version`; no name, address or browser); after commit `BuildAgreementPdf($acceptanceId)`.
- `AgreementPdf::render(AgreementAcceptance $acceptance): string` — the print view in the signing locale (English fallback) with `brand('name')`, `brand('legal_name')` and `brand('address')` as they are at build time (right after signing), the partner's legal name (else trading name), version and effective date, summary, full terms, and the signature block (signed name, Lagos date and time, user's name, acceptance ulid; no IP address or browser). Dompdf options: `isRemoteEnabled` false, `isPhpEnabled` false, `isJavascriptEnabled` false, `chroot` = the view directory, font and cache directories `storage/framework/dompdf`, default font DejaVu Sans (covers ₦ and the tone-marked letters of the five locales), A4.
- `BuildAgreementPdf` (bulk, unique per acceptance, tries 3): renders, `StorePrivateFile` (purpose `agreement_copy`, owner the acceptance, no expiry), sets `pdf_media_id` once, sends `AgreementSignedCopy` (mail with the PDF attached as `partner-agreement-{version}.pdf`, queued on `messages`) to the signer and the partner's contact email: subject "Your signed :brand partner agreement", line "Here is a copy of the partner agreement you signed on :date. Keep it for your records."
- `AgreementTask`: `url()` = the agreement page when a current partner agreement exists, else null (the task shows "Not available yet" and does not block, S4.10); `refresh()`: passed when the partner signed the current version; when an upcoming version `requires_resign`, a partner who has not signed it gets the row back to missing with `due_at` = its `effective_at` once that date has passed, and a note "Sign the new version by :date." before it. `ResyncAgreementTasks` (bulk) runs `refresh` for partners that signed any version of the type, and a daily schedule entry at 00:20 Lagos runs it too, so a version that comes into force updates tasks on that day.
- Downloads: partner route (the acceptance belongs to the tenant, permission as above, else 404) and staff route (`partners.partners.view`, else 404) stream with `PrivateFileResponse` as an attachment; audited `partners.agreement.downloaded`.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Agreements/SignPartnerAgreementTest.php` | owner signs: acceptance with version, time, address, browser, user, signed name, locale and summary hash · task passed · second sign returns the first · not ticked or short name refused · Business manager sees "Only an owner…" and the action refuses · a staff user holding every platform permission is refused (PTR-13) · audit has no name or address |
| `modules/Partners/tests/Feature/Agreements/AgreementPdfTest.php` | job stores a private PDF (starts `%PDF-`) owned by the acceptance and sets `pdf_media_id` once · the print view (rendered HTML) holds the brand name, version, signed name and acceptance ulid and no IP address · mail with the attachment to signer and contact · a brand rename after signing does not change the stored file · remote resources are not fetched (an `<img src="http://…">` in the body text is escaped text) |
| `modules/Partners/tests/Feature/Agreements/AgreementPageTest.php` | summary shown before the terms, terms in `<details>` · no agreement → "not ready" and no form, the task not blocking · upcoming version banner with what changed and its own form · signed copy link only for permitted roles · download signed, attachment, other partner 404 · staff download with permission |
| `modules/Partners/tests/Feature/Agreements/ResignTest.php` | a published new version that requires re-signing: note before the date, task missing with due date after it (time travel), signing the new version passes it · a version that does not require re-signing leaves the task passed |

**Verify**
```bash
composer require dompdf/dompdf:^3.1 --dry-run   # only dompdf and its own dependencies
composer require dompdf/dompdf:^3.1
php artisan test --filter='SignPartnerAgreement|AgreementPdf|AgreementPage|Resign'   # all pass
composer audit --locked                          # clean
composer check                                   # green
```

**Gotchas:** dompdf supports little CSS (ADR-013): the print view uses plain blocks, tables and inline styles in a nonce-free file that is never served to a browser. Write the font cache outside `public/`. PDFs are compressed, so tests check the rendered HTML for text and the PDF only for its header.

**Commit:** `feat(partners): sign the partner agreement with a PDF copy [S4.23]`

---

## S4.24 Assisted onboarding: staff set up a partner, invite to finish, hand over, waive

**Goal:** partner team staff create a partner in the admin panel, fill in what they know (business details, locations), and send an "Invite to finish" link; the partner owner signs in, sees what is done (marked as filled in by our team), completes the rest and signs the agreement personally; staff see each partner's checklist, flags, documents, checks and signatures, and can waive a waivable task with a note (PTR-13, PARTNERS §14).

**Create**
```
modules/Partners/src/Data/AssistedPartnerData.php
modules/Partners/src/Actions/{CreatePartnerOnBehalf,InviteToFinish,WaiveRequirement}.php
modules/Partners/src/Listeners/MarkPartnerHandedOver.php
modules/Partners/src/Notifications/PartnerInvitedToFinish.php
modules/Partners/src/Panels/Admin/Resources/PartnerResource.php
modules/Partners/src/Panels/Admin/Resources/PartnerResource/Pages/{ListPartners,CreatePartner,ViewPartner,EditPartnerDetails}.php
modules/Partners/src/Panels/Admin/Resources/PartnerResource/RelationManagers/LocationsRelationManager.php
modules/Partners/resources/views/panels/admin/partner-checklist.blade.php
```

**Change**
- `SaveBusinessField` and `SaveLocation`: a staff actor with platform `partners.partners.manage` may save for an `assisted` partner in `draft` (the row's `completed_by_user_id` is the staff user, which the checklist shows as "Our team filled this in."). Documents, checks, the bank account and the agreement stay with the partner.
- `modules/Partners/module.php`: `panels.admin` adds `PartnerResource`; event `Login` → `MarkPartnerHandedOver`; notification `partners.invited_to_finish`; help keys `partners.admin.partners`, `partners.admin.partner_view`, `partners.admin.partner_create`.
- `docs/PARTNERS.md` §14 (as built), `docs/SECURITY.md` §3 (Partner manager role as built), `docs/THREAT-MODEL.md` T13 (M4 part).

**Spec**
- `PartnerResource` (slug `partners`, nav group Partners, label "Partners", sort 10; `canViewAny` = `partners.partners.view`; no global search): list columns trading name, type, state, status badge, assisted, submitted, review due; filters status, type, state, assisted (native, above the table); search by trading name (`$tableSearch` without `#[Url]`); contact email masked in the list; 25 a page; default sort review due, then created.
- View page: details (legal and trading name, type, category, tier, state, CAC number, TIN masked, website, owner, contact name, email and phone shown in full only on this page for `partners.partners.view`), flags (labels with time), the checklist (task, status, note, due, completed by our team, early review), documents (staff download links, S4.12), checks (type, status, score, date; result details shown to `partners.checks.view`), agreement signatures (version, signed name, date, PDF link), team (names, roles, masked emails). Actions: "Edit details" (assisted drafts, `partners.partners.manage`), "Invite to finish" (assisted drafts), "Resend invite", "Waive" on a waivable task (`partners.requirements.waive`).
- `CreatePartnerOnBehalf::handle(User $staff, AssistedPartnerData $data): Partner` — platform `partners.partners.manage`; business name, type, category, state, locations estimate, contact name, email and phone (as the apply form, no password, restricted categories refused with the same message); status `draft`, `assisted` true, `created_by_user_id`; primary brand; `DuplicateFinder` matches flag `duplicate_phone` / `duplicate_name` (no "join" choice: staff see the matches on the view page); `SyncPartnerRequirements`; audit `partners.partner.created_on_behalf`. No user is made.
- `InviteToFinish::handle(User $staff, Partner $partner, string $name, string $email): User` — assisted draft only (`LogicException`); `InvitePartnerUser` with Partner owner (S4.07: new invited account, or an existing partner account gets the role); sends `PartnerInvitedToFinish` instead of `PartnerUserInvited`: subject "Finish setting up :business on :brand", line "Our partner team has started your application. Check what we filled in, add the rest and sign the agreement yourself.", button "Set your password" (`InviteStaff::url`, valid `identity.invitation.valid_hours`), then the portal sign-in link; audit `partners.partner.invited_to_finish` (after: `email` masked). "Resend invite" sends a fresh link to the same invited account.
- `MarkPartnerHandedOver` (listener on `Login`): a partner account holding Partner owner at an assisted partner whose `handed_over_at` is null → set it now, audit `partners.partner.handed_over` (meta `user`). The owner confirms the contact phone on first entry (S4.06 middleware) when staff typed it.
- `WaiveRequirement::handle(User $staff, PartnerRequirement $row, string $note)` — platform `partners.requirements.waive`; the requirement `waivable`; note 5–500; status waived via `SetRequirementStatus`; audit. The partner sees "Not needed: :note".
- PTR-13: staff never sign (S4.23); the view page shows the agreement task as the partner's to do.

**Tests**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Admin/PartnerResourceTest.php` | list for `partners.partners.view` (403 without) · filters · search not in the URL · email masked in the list, full on the view page · flags, checklist, documents, checks and signatures shown · check details hidden without `partners.checks.view` · list query count below 12 |
| `modules/Partners/tests/Feature/Assisted/CreatePartnerOnBehalfTest.php` | creates an assisted draft with brand and requirements, no user · restricted category refused · duplicates flagged · staff without permission refused · audit |
| `modules/Partners/tests/Feature/Assisted/InviteToFinishTest.php` | staff fill business details and a location (rows marked by staff) · invite makes an invited owner and sends the set-password email · the owner sets a password, signs in (MFA), confirms the phone, sees the staff-filled tasks with the note and finishes the rest · handed over time set once and audited · staff cannot sign the agreement; the owner can (PTR-13) · invite refused for a self-applied or submitted partner · resend sends a fresh link |
| `modules/Partners/tests/Feature/Assisted/WaiveRequirementTest.php` | waivable task waived with a note and shown to the partner · not waivable refused · permission needed · audit |

**Verify**
```bash
php artisan test --filter='PartnerResource|CreatePartnerOnBehalf|InviteToFinish|WaiveRequirement'   # all pass
composer check                                                                                     # green
```

**Commit:** `feat(partners): assisted onboarding with invite to finish [S4.24]`

---

## S4.25 Milestone close

**Steps**
1. Fresh clone of the branch into a temp folder with its own database (as in S3.22), `bash scripts/setup-env.sh`, test keys, `composer check` green. Then `composer audit --locked` and `npm audit --omit=dev --audit-level=high` clean.
2. `php artisan migrate:fresh --seed && php artisan cache:clear && php artisan platform:sync && php artisan platform:sync` (the second run changes nothing; terms added 0) and `php artisan audit:verify` → OK. `php artisan schedule:list` lists `RemindExpiringDocuments` (07:20) and `ResyncAgreementTasks` (00:20).
3. Manual smoke at 360 px and 1280 px, light and dark, keyboard only for the apply and confirm pages, JavaScript off once for the apply form (record results in PROGRESS.md), on a scratch database with the fake check driver and fake SMS: apply as a pharmacy (time it: under 3 minutes), try a restricted category, apply again with the same phone and see the duplicate screen (join: the owner approves in Team requests; different business: flags), confirm email (mail log) and phone (fake outbox), set up the authenticator app, fill business details, leave, sign in from a second browser profile and see them kept; CAC lookup (found, `000` not found, `999` service down → upload a PDF), TIN check (match and mismatch), upload a licence with an expiry date in 3 days and run `RemindExpiringDocuments` (then time-travel past it on the scratch database), add a brand with a logo, add two locations and import 20 from a CSV (and an XLSX if S4.21 is done), publish a partner agreement in admin, sign it, receive the PDF (mail log) and open it, send for review and see the due date; in admin build an HMO set with a new required document and see a new HMO applicant get it; create a partner on behalf, invite to finish, finish as the owner in a third profile and sign. Change `brand.name` and check the apply pages, the partner portal, the emails, and that a new PDF shows the new name while the earlier PDF keeps the old one.
4. Headless browser sweep of every new public, partner portal and admin screen under the CSP (no console errors, no CSP reports), at 1280 and 360 px, and at 200% text for the apply, confirm and checklist screens.
5. Security and privacy review of M4 against THREAT-MODEL (T4 partner scope on every partner model and portal page, T9 documents and logos, T12 bank account, T13 fake partners, plus personal and business identifiers in URLs, logs, queued jobs and audit rows: TIN, CAC, account numbers, director names, contact details). Record findings, fixes (as their own commits before this one) and any open questions (Q20 onwards) in DECISIONS.md.
6. Docs match what was built: DATA-MODEL (terms, partners, partner_brands, partner_locations, partner_user, partner_user_locations, partner_access_requests, requirement_sets, requirements, requirement_set_revisions, partner_requirements, partner_checks, bank_accounts, location_imports, agreements, agreement_acceptances, media purposes), ARCHITECTURE §2, §3, §6 (partner scope), §11, SECURITY §1–4, §6, §8, CONFIGURATION §1, §7, §8, §14, INTEGRATIONS §6 and §11, MESSAGING §6 (Partners types as built), PARTNERS §5, §8, §10, §14 (as built and what M5 adds), DESIGN §11 (partner portal screens built), THREAT-MODEL (T4, T9, T12, T13 status and a §5 review line), ui-copy.md §9 `partners.*`, AGENTS.md §5 (`terms:sync`). ADR-037 to ADR-043 get "As built" lines; their status stays as the owner set it.
7. PROGRESS.md: every M4 slice `done` (or a can-follow slice `todo` with its reason) with commit and test count; which environments ran the full gate; milestone status `done`.
8. Pull request from the M4 branch to `main` with the acceptance table, hosted CI (record the run), merge with a merge commit, tag `m4` if the owner has asked for tags by then, as in [README.md](README.md) §8.

**Done when:** all of the above, and the acceptance checks pass.

### M4 acceptance checks
| PRD ID | Check |
|---|---|
| PTR-01 | An applicant applies on a phone (360 px) in under 3 minutes with one form; a restricted category is refused with the reason and nothing stored; a likely duplicate offers "Join your team's account" or "This is a different business"; email and phone are confirmed by code; every checklist field saves when the person leaves it, and signing in from another device shows everything kept. |
| PTR-02 | An owner adds a new required document to a set for HMOs in Admin → Partners → Requirements; a new HMO applicant sees it on the checklist at once; a live HMO (test partner set to live) gets a notice and a due date `partners.requirements.grace_days` ahead, and the task does not block until then; every change is a numbered version with a snapshot. |
| PTR-03 | With a valid RC number, the legal name, registration date, address and directors fill in and the partner confirms or corrects (a correction flags the partner); a TIN and a bank account (S4.17) are matched to the legal name with a score; when the check service is down or the number is not found, the task offers a document upload with a plain note and no dead end; no test touches the network, and the Dojah driver passes the gate with no credentials. |
| PTR-04 | A partner adds brands with logos and descriptions, and locations one at a time with weekly and holiday hours; duplicates are refused; a chain imports locations from CSV or XLSX with column mapping, a preview of new, updated, duplicate and problem rows, and saves in one step (S4.21); locations export as CSV. |
| PTR-06 | Staff publish an agreement version with a plain summary, full terms and what changed, frozen once published; the owner reads the summary first, types their full name and ticks a box; version, time, address, browser, user and the summary hash are recorded in an append-only table; a PDF copy is stored and emailed; a new version is announced `partners.agreements.notice_days` ahead and must be signed by its effective date when it requires re-signing. |
| PTR-13 | Staff create a partner, fill in business details and locations, and send "Invite to finish"; the owner sets a password, sees the tasks staff filled in, completes the rest and signs; the agreement can never be signed by a staff account, whatever its permissions. |
| PTR-08 (M4 part) | Partner users hold one partner-context role per partner (Partner owner, Business manager, Partner finance, Cashier, Developer); a Cashier sees Home only and cannot open business, bank, team or agreement-signing pages; partner roles never grant platform or union permissions; every partner-owned model passes `assertCannotSeeAcrossPartners`. |
| CFG-05 | The roles editor offers partner roles, whose matrix lists only the manifests' `partner_permissions`. |
| CFG-01 | Partners settings (apply, portal, requirements, documents, checks, locations, agreements) are on the generated settings page, validated, audited and revertible. |
| PLT-07 | A brand rename shows on the next request on the apply and confirm pages, the partner portal and partner emails; agreement PDFs made after the rename show the new name and earlier PDFs keep the old one. `scripts/check-terms.sh` passes. |

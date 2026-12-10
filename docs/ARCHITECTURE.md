# Architecture

## 1. Shape

A **modular monolith**: one Laravel app, one database, one codebase, split into modules with clear edges. It is cheap to run, simple to deploy and easy to reason about. Modules talk through Actions (calls) and Events (notifications), never by reaching into each other's tables.

```
          Cloudflare (DNS, TLS, CDN, cache for public pages)
                               │
                       Coolify proxy (Traefik)
                               │
        ┌──────────────────────┼───────────────────────┐
     web (PHP)            worker (Horizon)          scheduler
        │                      │                       │
        └──────────┬───────────┴───────────┬───────────┘
               PostgreSQL 17            Valkey 8
                   │                  (cache, queue, sessions, locks)
            S3-compatible bucket (files, backups)
```

The same Docker image runs as `web`, `worker` and `scheduler`, with a different start command.

## 2. Surfaces and routing

Each surface is a route group with its own middleware. Hosts are settings, so the owner can use one domain with paths or separate subdomains.

| Surface | Default host | Middleware |
|---|---|---|
| Public site, union pages, help centre | `example.ng` | `web`, page cache |
| Member app | main host, paths `/app/*` (own host later) | `web`, `member-app` (as built in M2: `member.no_store` (Cache-Control no-store, private), `member.restore`, `auth`, `member`, `member.device`, `app.pin`), per route (as built in S3.11, never on the group): `member.joined` (`Modules\Members\Http\Middleware\EnsureJoined`: standing `None` is sent to `/app/join/union`; on `/app`) and `member.verified` (`EnsureVerified`: standing `Verified` only, others 403 "No permission"). `/app/unlock` has `member.no_store`, `member.restore`, `auth`, `member` (outside `app.pin`). Sign-in at `/sign-in` and `/sign-in/code` (`guest`). |
| Partner application | `/partners/apply`, `/partners/apply/check`, `/partners/apply/asked`, `/partners/apply/not-eligible`, `/partners/confirm` on the main host | As built (M4 S4.05–S4.07): `web`, `cache.headers:no_store;private` (not on the not-eligible page), `throttle:public-form` on every post, honeypot and minimum fill time; the application waits in the session, so no URL carries personal data (the not-eligible page carries only the category slug). The confirm pages take a partner account, or the session stand-in after an application whose email already had an account (M4 close review); other account types get 403. |
| Public images | `/m/{ulid}/{variant}` on the main host | As built (M4 S4.18): no session, cookie or CSRF middleware; only `public` media with a live row (404 after `expires_at`, M4 close review); logos of partners that are not live are cached for `partners.brands.logo_cache_seconds`, the rest a year, immutable. |
| Partner portal | `/partner` on the main host, or the host in `core.hosts.partner` | Filament panel `partner` (M4 S4.04, `App\Providers\Filament\PartnerPanelProvider`, ADR-038): the same sign-in, CSP-safe scope script and security middleware as the union portal (`Concerns\SharedPanelSetup`); the authenticator app is required while `partners.portal.mfa_required` is on (default), checked on each request by `Modules\Partners\Http\Middleware\RequirePartnerMfa`, so the setting needs no restart. Tenant `Partner` by `ulid` (`/partner/{ulid}`), tenant label "Business", chosen with Filament's tenant menu; the list and the per-request check come from `Modules\Identity\Contracts\TenantDirectory` registered for panel `partner` in `PanelTenants` (`PartnerTenantDirectory`: `PartnerAccess::partnersFor()` / `canEnter()`, 404 otherwise), so Identity does not depend on Partners. `ApplyTenantPartnerContext` (persistent) sets `PartnerContext::partner(tenant)` and clears it in `terminate()`. Pages and widgets from manifests `panels.partner` / `widgets.partner` only (M4: `Home`, help key `partners.portal.home`); no database notifications, registration or global search. Partner accounts only (`type = partner`, active). |
| Union portal | `/union` on the main host, or the host in `core.hosts.union` | Filament panel `union` (M2 S2.10, `App\Providers\Filament\UnionPanelProvider`): the same sign-in (email, password, required authenticator app), CSP-safe scope script and security middleware as admin (`Concerns\SharedPanelSetup`), without the admin IP allowlist. Tenant `Organisation` by `ulid` (`/union/{ulid}`), chosen with Filament's organisation switcher; the list is `OrgAccess::organisationsFor()` and every request checks `OrgAccess::canEnter()` (404 otherwise). `ApplyTenantOrgContext` sets `OrgContext::tree(tenant)` and the permission team. Pages and widgets from manifests `panels.union` / `widgets.union` only (as built, S3.13: the dashboard keeps its empty state until a visible widget implementing `Modules\Orgs\Contracts\DashboardFigures` says it has figures, so Orgs does not read other modules' tables; list pages redeclare `$tableSearch` without `#[Url]` so typed names stay out of the address bar); no database notifications until M8. Union accounts only (`type = union`, active); staff do not get this panel in M2. |
| Admin | `admin.example.ng` | Filament panel `admin`, `2fa`, optional IP allowlist |
| Partner API | `api.example.ng/partner/v1` | `auth:sanctum`, scopes, rate limit, idempotency |
| Webhooks in | `api.example.ng/hooks/{provider}` | Signature check per driver |
| Installer | `/install` | `EnsureInstalled`: every other page redirects here until set up; needs `INSTALL_TOKEN`; 404 once installed |

Members, family members, partner staff, union admins and platform staff are all `users`, told apart by role and organisation membership. One person can hold several roles (a teacher who is also a branch admin) and switch context.

No surface has a brand name in code. Names, logos, colours, hosts and contact details are read from settings on every request ([CONFIGURATION.md](CONFIGURATION.md) §4).

## 3. Modules

```
Core        settings, brand, theme, modules, audit, media, locale, help keys, flags, health, installer, taxonomy terms, tabular readers
Identity    users, sign-in, codes, 2FA, roles, permissions, impersonation, sessions
Orgs        organisation tree, union onboarding, union portal
Members     verification, member lists, matching rules, member card, family members, referrals, privacy tools
Partners    applications, requirements, checks, brands, locations, agreements, staff, health
Offers      offers, targeting, limits, codes, redemptions, saved deals, deal reports, reviews, union services, featured slots
Commerce    products, pricing, orders, payments, refunds, ledger, credits wallet, statements, payouts
Bills       airtime, data, electricity, TV (provider drivers)
GroupBuys   campaigns, price tiers, orders, pickups, pickup passes
Programmes  hardship, scholarship and grant programmes
Messaging   inbox, conversations, broadcasts, templates, channels, preferences, chat and menu flows (WhatsApp, USSD)
Support     helpdesk: requests, queues, SLAs, saved replies, satisfaction
Knowledge   help centre articles, categories, guides, tips
Site        pages, blocks, menus, posts, forms, redirects, SEO, theme
Analytics   events, roll-ups, dashboards, exports
Api         tokens, webhooks out, API docs
```

Offers as built (M5 S5.10, ADR-044): `modules/Offers`, `requires` Core, Identity, Messaging, Orgs, Members and Partners, `can_disable` false, terms `offer_category` (11 categories). Members and Partners never use Offers: Members declares `Modules\Members\Contracts\DealsSurface` (the Deals tab, a Home section, codes on the Card tab and in the saved card page, Me rows; bound to `NoDealsYet`, the M3 placeholders) and Partners declares `Modules\Partners\Contracts\PartnerDeals` (bound to `NoDealsYet`); Offers binds its own implementations in later slices. `tests/Arch/ModuleBoundariesTest.php` keeps Partners, Members and Orgs free of `Modules\Offers`.

### Manifest

Every module has `modules/<Name>/module.php`. The kernel reads all manifests at boot (cached in production) and wires everything. Nothing is registered anywhere else.

```php
return [
    'name' => 'GroupBuys',
    'label' => 'groupbuys.module.label',      // lang key
    'version' => '1.0.0',
    'requires' => ['Commerce', 'Offers', 'Messaging'],
    'can_disable' => true,
    'providers' => [Modules\GroupBuys\GroupBuysServiceProvider::class],
    'routes' => ['web' => 'routes/web.php', 'api' => 'routes/api.php', 'union' => 'routes/union.php', 'partner' => 'routes/partner.php', 'admin' => 'routes/admin.php'],
    'panels' => ['admin' => [...resources], 'union' => [...resources]],
    'settings' => Modules\GroupBuys\Settings\Schema::class,
    'permissions' => ['groupbuys.campaign.view', 'groupbuys.campaign.manage', 'groupbuys.pickup.checkin'],
    'nav' => [['panel' => 'admin', 'group' => 'commerce', 'label' => 'groupbuys.nav', 'icon' => 'users', 'permission' => 'groupbuys.campaign.view']],
    'notifications' => [Modules\GroupBuys\Notifications\TargetMissed::class],
    'events' => [ /* event => [listeners] */ ],
    'schedule' => [['job' => CloseDueCampaigns::class, 'cron' => '*/5 * * * *']],
    'help_keys' => ['groupbuys.list', 'groupbuys.detail', 'groupbuys.checkout'],
    'blocks' => [Modules\GroupBuys\Blocks\OpenCampaigns::class],   // site builder blocks
    'widgets' => ['admin' => [...], 'union' => [...]],             // dashboard widgets
    'webhook_events' => ['groupbuy.closed', 'groupbuy.pickup.completed'],
    'custom_field_entities' => ['groupbuy_campaign'],
    'terms' => ['groupbuy_kind' => [['slug' => 'food', 'name' => 'groupbuys.terms.groupbuy_kind.food', 'sort' => 10]]],
];
```

The admin panel (`app/Providers/Filament/AdminPanelProvider.php`) registers exactly the classes in the enabled modules' `panels.admin` and `widgets.admin` lists. Each page or resource sets its own navigation group, label, sort and access check (its permission), and a `HELP_KEY` constant that the panel renders as a `data-help` marker. Settings pages are generated: one per module with settings (`admin/settings/{module}`), plus Brand.

Route groups (as built, M3 S3.03): `web` and `api` files are loaded by `ModulesServiceProvider` (the `web` and `api` middleware groups). A `union` file is loaded by the union panel (`UnionPanelProvider`, through `SharedPanelSetup::moduleRoutes('union')`) inside Filament's authenticated tenant group, so its routes get the panel middleware (session, CSRF, security headers, `SetLocale`, `throttle:web`), `Authenticate`, the tenant middleware (`ApplyTenantOrgContext`, `EnsureUnionAgreementAccepted`), the name prefix `filament.union.` and the URL prefix `/union/{tenant}` (organisation ulid; another union's ulid is 404). Use it for plain controller routes such as native multipart uploads (ADR-033). Each file is wrapped in `EnsureModuleEnabled` for its module.

A `partner` file (as built, M4 S4.04) is loaded the same way by the partner panel (`PartnerPanelProvider`, `SharedPanelSetup::moduleRoutes('partner')`): panel middleware, `Authenticate`, `ApplyTenantPartnerContext`, the name prefix `filament.partner.` and the URL prefix `/partner/{tenant}` (partner ulid; another partner's ulid is 404).

An `admin` file (as built, M4 S4.12) is loaded by the admin panel (`AdminPanelProvider`, `->authenticatedRoutes(fn () => self::moduleRoutes('admin'))`): panel middleware, the IP allowlist, `Authenticate` (staff with `core.admin.access` and MFA), the name prefix `filament.admin.` and the URL prefix `/admin`. Use it for plain controller routes staff need, such as signed file downloads (Partners: `partners.documents.staff`).

Tabular readers (as built, M4 S4.20): `Modules\Core\Tabular` holds the CSV and XLSX readers that began in Members (S3.03, S3.06): `TableFormat::detect($path)` (sniffed CSV or XLSX, else null) and `->reader()`, the `TableReader` contract (`preview($path, $rows)`, `rows($path)`), `CsvReader`, `XlsxReader` (with the `ZipEntryLimit` stream filter), `Cell::clean()` and `UnreadableTable`. Members keeps its list rules (`ColumnGuesser`, `ListMapping`, `ListProblem`); Partners reads location files with the same readers (S4.21). `tests/Arch/ModuleBoundariesTest.php` checks that Partners uses nothing from Members.

Default taxonomy terms (as built, M4 S4.01): `terms` maps a taxonomy name (`a-z` and `_`) to a list of `{slug, name, sort?, icon?}`, where `slug` is `a-z`, `0-9` and `_`, and `name` is a lang key. A slug may appear once per taxonomy across all manifests (`ModuleLoader` refuses a second one). `terms:sync` (run by `platform:sync`) adds each missing term to the Core `terms` table with its name resolved in every configured locale and `sort` as declared (else its position × 10); it never changes or deletes a stored term. Read them with `Modules\Core\Taxonomy\Terms::options($taxonomy)`.

Disabling a module (Admin → Modules) hides its routes, nav, blocks, widgets and settings, and stops its scheduled jobs. Data is kept. Module routes also carry the `EnsureModuleEnabled` middleware, so a module disabled while routes are cached answers 404 at once; run `php artisan optimize` again after enabling a module on a server with cached routes. Manifests are cached in `bootstrap/cache/modules.php` by `modules:cache` (part of `php artisan optimize`).

## 4. Extension points

| Point | How | Examples |
|---|---|---|
| Events | Laravel events, listed in each manifest | `MemberVerified`, `OfferRedeemed`, `OrderPaid`, `PartnerWentLive` |
| Filters | `Hooks::filter('name', $value, ...$ctx)` for small value changes | `offers.query`, `checkout.methods`, `member.card.fields` |
| Drivers | Laravel Manager pattern. One interface, many drivers, picked in Settings → Integrations. | Payments, bills, SMS, email, WhatsApp, identity checks, storage, search |
| Types | Registries for pluggable kinds | Offer types, redemption methods, verification methods, programme types, broadcast channels, site blocks, dashboard widgets, report types |
| Settings | Typed schema per module (CONFIGURATION.md §2) | Any business value |
| Custom fields | Owner-defined fields on listed entities | Extra partner details, member tags |
| Panels | Filament resources and pages declared in the manifest | |
| API and webhooks | Module routes under the versioned prefix, events in `webhook_events` | |

Rule: a new feature that fits an existing type or driver must use it, not add a parallel path.

## 5. Inside a module

| Layer | Rule |
|---|---|
| Actions | One public `handle()` method. All business rules. Wrapped in a transaction if they write. Called from controllers, Livewire, Filament, jobs, API, WhatsApp flows. |
| Models | Relationships, casts, scopes. No business logic, no HTTP. |
| Data objects | Readonly classes for inputs and outputs of Actions. |
| Policies | Every model with user access. Check permissions plus organisation scope. |
| Livewire | Thin. Validate, call an Action, render. |
| Jobs | Idempotent. Carry IDs, not models. Unique where needed. |
| Events | Past tense. Carry IDs. Listeners queue by default. |

## 6. Organisation scope

Single database. Every row that belongs to a union or partner carries `organisation_id` or `partner_id`. Organisation-owned models use `Modules\Orgs\Concerns\BelongsToOrganisation`, which adds the global `Modules\Orgs\Scopes\OrgScope`. The scope reads `Modules\Orgs\Support\OrgContext` (a scoped singleton) and has three modes (ADR-028):

- **none**: no filter. Console, queue, public and member pages, and admin staff with `orgs.scope.all` (this name replaces `platform.scope.all`: permissions start with a module key).
- **tree**: the current organisation and everything under it (the union portal sets it for its tenant, S2.10).
- **denied**: nothing. Admin staff without `orgs.scope.all` (`ApplyPlatformOrgContext` in the admin panel).

"May this person do X here" is `Modules\Orgs\Support\OrgAccess::allows($user, $permission, $org)`: an organisation role held at the organisation or above, or a platform permission plus `orgs.scope.all`. Platform checks run with no permission team (`App\Support\Permissions\PlatformPermission`), so a role held in an organisation never counts on the platform. Every scoped model has a scope leak test (`assertCannotSeeAcrossScope`). Settings and content cascade platform → union → branch (CONFIGURATION.md §3).

Partner scope (as built, M4 S4.02–S4.03, ADR-037 and ADR-038): partner-owned models (`partners`, `partner_brands`, `partner_locations`, `partner_user`, `partner_access_requests`, `partner_requirements`, `partner_checks`, `location_imports`) use `Modules\Partners\Concerns\BelongsToPartner`, which adds `Modules\Partners\Scopes\PartnerScope` on `partner_id` (`id` for `partners`). The scope reads `Modules\Partners\Support\PartnerContext` (a scoped singleton) in three modes: **none** (console, queue, public pages and the admin panel, where staff are limited by permissions and policies), **partner** (the partner portal sets its tenant in `ApplyTenantPartnerContext`) and **denied** (nothing). "May this person do X for this partner" is `Modules\Partners\Support\PartnerAccess::allows($user, $permission, $partner)`: the partner-context role held on that person's `partner_user` row (never `model_has_roles`), memoised per request; partner roles never grant platform or union permissions, and staff permissions never pass `PartnerAccess`. Staff change a partner's records only through actions that check `partners.partners.manage` on an assisted draft (`SaveBusinessField::staffMay`, PARTNERS §14). `bank_accounts` (morph owner) and `agreement_acceptances` are not scoped: they are read only through their partner inside the tenant. Every partner-owned model has a test with `assertCannotSeeAcrossPartners` (`tests/Concerns/PartnerScopeAssertions.php`), and every partner portal page answers 403 or 404 for another partner's records.

## 7. Money

- All amounts are `bigint` kobo. `Money` value object for maths and formatting.
- Double-entry ledger: `ledger_accounts`, `ledger_transactions`, `ledger_entries`. Every transaction balances to zero, enforced by a database check and a test.
- Accounts: provider clearing (per payment provider), bills float, member credits (per member), partner payable, partner receivable, union share payable, platform revenue, refunds, group buy holding.
- Daily reconciliation job compares the ledger with provider settlement reports and opens a finance task for any difference.
- Idempotency keys on every payment, refund, payout and bill purchase. Provider webhooks and polling both feed one `PaymentSettled` action that is safe to run twice.

## 8. Queues and schedule

| Queue | Priority | Work |
|---|---|---|
| `critical` | 1 | Sign-in codes, payment settlement, bill fulfilment |
| `default` | 2 | Most listeners |
| `messages` | 3 | Email, SMS, WhatsApp, push sends |
| `bulk` | 4 | Broadcast fan-out, imports, exports, roll-ups |

Horizon runs with auto-balancing, 2–6 processes on a 4 vCPU host. Long imports and broadcast fan-out use job batches in chunks of 500.

Scheduled (examples): close due group buys (5 min), retry stuck orders (2 min), SLA timers (1 min), roll-up analytics (hourly and nightly), reconcile ledger (nightly), document expiry reminders (daily), purge expired files (daily), prune logs (weekly), heartbeat (1 min).

## 9. Caching

| What | How | Bust on |
|---|---|---|
| Settings, theme, translations, menus | Valkey, forever. Settings per key and scope, with a per-key index of cached scopes (no cache tags); theme CSS by a hash of its values; translations per locale and group. | Save in admin (`UpdateSetting`, `RevertSetting`, `SaveTranslation`) |
| Module manifests, routes, config, views | Laravel caches, built at deploy | Deploy |
| Public pages (anonymous) | Full HTML in Valkey plus `Cache-Control` for Cloudflare, tagged by page and block | Page or block publish |
| Deals list per audience | 5 minutes, keyed by union and branch | Offer change |
| Dashboards | Roll-up tables, not live queries | Roll-up job |

## 10. Search

Laravel Scout with the database engine on Postgres full-text search (`tsvector` with `simple` config for multilingual text) plus `pg_trgm` for typo-tolerant name matching (unions, partners). Indexed: offers, partners, locations, articles, members (admin only, on hashed and non-sensitive fields). A Meilisearch driver can be added later behind the same interface if needed.

## 11. Files

- Disks: `public` (logos, offer images, site media) and `private` (payslips, partner documents, exports). Either local volume or S3-compatible bucket, set in Settings → Integrations.
- Images are resized to WebP variants on upload (queued). Originals over 2 MB are rejected after a client-side resize attempt.
- Private files are served only through signed, short-lived URLs after a policy check.
- Every file has an owner, purpose and expiry. A daily job deletes expired files.
- As built (M3 S3.03, ADR-033): `Modules\Core\Media`. `StorePrivateFile::handle($contents, $mime, $extension, $purpose, ?$owner, ?$expiresAt, ?$width, ?$height): Media` writes to the `local` disk (`storage/app/private`, `Media::PRIVATE_DISK`) at `{purpose}/{Y}/{m}/{ulid}.{ext}` and then the `media` row (the file is removed if the insert fails; the insert runs in a savepoint). `Media::contents()`, `deleteFile()`, `expireAt($at)` (only ever moves the expiry sooner). `Media` makes no URLs: the route that serves a file checks its owner's policy and signs its own URL with `URL::temporarySignedRoute` (5 minutes), then returns `PrivateFileResponse::make($media, $downloadName, $inline)` (stored type, ASCII file name, `Cache-Control: no-store, private`, `nosniff`, `Content-Security-Policy: default-src 'none'; img-src 'self'; sandbox`). The framework's own signed storage route is off (`serve => false` on the `local` disk). `PurgeExpiredMedia` (queue `bulk`, daily 02:10 Africa/Lagos, one server) deletes expired files and rows in chunks of 500 and logs `media.purged` with counts per purpose only. Uploads are plain `multipart/form-data` forms posted to controller routes (member app routes, or a module's `routes.union` file); Filament and Livewire file upload are not used (ADR-023). The bucket and Settings → Integrations choice arrive with the integrations screen (M10).

- As built (M4 S4.12, ADR-041): Core `ImageProcessor::process($path, $maxEdge = 2000, $minEdge = 300, $maxPixels = 40_000_000, $quality = 80): ProcessedImage` (sniffed JPEG, PNG or WebP; header checked before decoding; JPEG orientation applied; WebP out; refusals are `UnreadableImage` with a reason). Partner documents use purpose `partner_document` (`MediaPurpose::PARTNER_DOCUMENT`): `Modules\Partners\Support\DocumentFile::fromUpload()` checks size and type and `UploadPartnerDocument` stores the file with the task row (`partner_requirements`) as owner; the file it replaces gets an expiry `partners.documents.replaced_keep_days` ahead, so `PurgeExpiredMedia` removes it later. Downloads are attachments only (`PrivateFileResponse::make(..., inline: false)`), named `{requirement key}.{ext}`.

- As built (M4 S4.18, ADR-041), public images: `ImageProcessor::square($path, $size, $minEdge = 128)` crops the centre square and scales it down (never up) to `$size`, WebP out. `StorePublicImage::handle(array $variants, string $purpose, ?Model $owner = null): Media` writes each variant to the `public` disk at `{purpose}/{Y}/{m}/{ulid}-{name}.webp` and records one `media` row (visibility public, `path` the largest variant, `variants` name => path). `PublicImageController::show($media, $variant)` at GET `/m/{media ulid}/{variant}` (`core.media.public`) serves only a public row's known variant (else 404) with `Content-Type: image/webp`, `Cache-Control: public, max-age=31536000, immutable` (a new upload is a new ulid) and `nosniff`; the route drops the session, CSRF cookie and queued cookie middleware, so the response sets no cookie and can be cached by a proxy; `throttle:web` comes with the web group. There is no `/storage` link. `PurgeExpiredMedia` also deletes every path in `variants`. Brand logos use purpose `brand_logo` (`MediaPurpose::BRAND_LOGO`): 256 and 128 px variants, owned by the `partner_brands` row; a replaced logo expires at once.

- As built (M4 S4.21, S4.23): location import files (purpose `location_import`, private, kept 24 hours, never served back) and signed agreement copies (purpose `agreement_copy`, private, made with dompdf on the queue after signing, no expiry and never deleted by any clean-up: a trigger lets `agreement_acceptances.pdf_media_id` go from null to a value once only). Copies download as attachments (no-store, sandbox CSP) through 5-minute signed URLs, for partner people with `partners.business.manage` or `partners.agreements.sign` and staff with `partners.partners.view`; each download is audited.

## 12. Real-time

No websocket server at launch. Inbox badges and partner redemption screens use Livewire polling (`wire:poll.visible`, 20–30 s, paused when hidden). Reverb can be added later as a driver if needed.

## 13. PWA

- Manifest and icons generated from brand settings and served by a route (`/manifest.webmanifest`), not a static file, so a brand change needs no build.
- Service worker is a hand-written file (no build tool plugin), versioned by deploy hash.
- Web push via VAPID keys generated by the installer (optional channel).
- As built (M2 S2.12): `Modules\Core\Http\Controllers\WebManifestController` serves `/manifest.webmanifest` (`application/manifest+json`, `Cache-Control: public, max-age=300`) from `brand('name')`, `brand('short_name')`, `theme.primary` and the paper colour; icons are `/app-icon.svg` (always: a `theme.primary` square with the short name's first letter, `Modules\Core\Theme\AppIcon`) plus `/app-icon-192.png` and `/app-icon-512.png` when `brand.logo` is set (made with GD, cached on the public disk at `app-icons/{sha1(logo path)}-{size}.png`). Headless Chromium reports the app installable with the SVG icon alone. `/sw.js` (`ServiceWorkerController`) fills the template `modules/Core/resources/js/sw.js` with the version (sha1 of `public/build/manifest.json`) and the precache list; `resources/js/app.js` registers it. CSP adds `worker-src 'self'` and `manifest-src 'self'`. These routes and `/offline` work before setup (`EnsureInstalled::OPEN`).
- As built (M3 S3.15, ADR-034): the worker also keeps the offline member card, the only member page it caches, in `member-card-v1` (one entry, `/app/card/offline`, stored only with `X-Card-Cacheable: 1` and served for an offline `/app/card` until `X-Card-Expires`). `Modules\Core\Http\Middleware\ClearOfflineData` (alias `offline.clear`) adds `X-Clear-Offline: card` on `GET /welcome`, `GET /sign-in`, `GET /sign-in/code` and `POST /sign-out`; the worker deletes the card cache on any page load that carries it. `tests/js/sw.test.mjs` (Node built-ins only) runs the rendered `/sw.js` in a `vm` context with fake caches; `ServiceWorkerOfflineCardTest` runs it from Pest. Details in DESIGN §8.

## 14. Chat and menu flows (WhatsApp, USSD)

Webhook → `InboundMessage` → flow engine. Flows are small state machines defined in code (`Modules\Messaging\Flows\BuyData`) with copy from templates, so owners can edit wording. A flow does not know its channel: it returns a prompt and a list of choices, and a channel renderer turns that into a WhatsApp message (buttons or a list) or a USSD screen (numbered lines, 160 characters). Sessions stored in Valkey: 30 minutes for WhatsApp, the length of the network session for USSD. Payments use a hosted checkout link on WhatsApp and wallet balance or a bank USSD code on USSD.

## 15. Observability

- JSON logs to stderr in production (Coolify collects them). Personal data is masked by a log processor (`App\Support\Security\Mask`).
- Health endpoint `/up` for Coolify. Detailed health page in admin.
- Errors: logged, grouped by fingerprint in a `system_errors` table, shown in admin, with a daily email digest to owners. External error tracking can be added by ADR.
- Health checks (`Modules\Core\Health`): database, cache, queue and scheduler heartbeats, Horizon, disk, failed jobs, error groups, mail. `/up` runs the database and cache checks only. Horizon's own dashboard is gated but not linked (ADR-024).
- Module manifest `schedule` items take a `job` or a `command`, a `cron`, an optional `timezone` and, for jobs, optional `queues` (dispatched once per queue). Each runs `onOneServer`.
- Slow query log over 200 ms in production, surfaced on the health page.

## 16. Scalability rules

These keep the app able to grow from one server to many without rewrites.
- **Stateless web.** No local state between requests: sessions, cache, locks and queues in Valkey; files in object storage (or one shared volume while on one server). Any web container can serve any request.
- **One scheduler.** Scheduled tasks use `onOneServer()` and `withoutOverlapping()` so adding servers never runs a task twice.
- **Idempotent work.** Jobs, webhooks and payment handlers are safe to run twice (unique jobs, idempotency keys, database constraints).
- **Bounded queries.** Pagination everywhere, chunked processing, indexes for every filter used in lists, query count tests.
- **Big tables partitioned or pruned.** `events` partitioned by month; `deliveries`, `webhook_deliveries` and logs pruned on schedule.
- **Read replica ready.** Reports and exports use the `pgsql_read` connection name (same server at launch, a replica later through `DB_READ_HOST`).
- **Connection pooling.** Add PgBouncer (transaction mode) when there is more than one app server.
- **Cache stampede protection.** Expensive cached values use `Cache::flexible()` or a lock so only one request rebuilds them.
- **Heavy work off the request.** Imports, exports, PDFs, broadcasts and roll-ups run on the `bulk` queue.
- **Load targets** (PRD §6) are tested with a load test in M10 before the pilot.

## 17. Updates without a terminal

- Coolify builds on a push to `main` or on a milestone tag, as configured (during the build: tags, see [DEPLOYMENT.md](DEPLOYMENT.md) §7). When the `web` container starts, the base image runs `php artisan migrate --force`, then `docker/entrypoint.d/60-platform-sync.sh` runs `platform:sync` and `optimize`. The old worker stops gracefully (Horizon, `stop_grace_period` 60 s) and the new one starts on the new image ([DEPLOYMENT.md](DEPLOYMENT.md) §3).
- The admin panel shows the running version, pending migrations (should be none) and the changelog.
- Data changes that need a one-off script ship as queued "upgrade tasks" that an owner starts from the admin panel and can watch.

# Decisions

Short decision records. Add a new one for any choice that is costly to reverse, any new dependency, or any change to a decision below. Never edit an accepted record; supersede it.

Template:

```
## ADR-NNN Title
Status: proposed | accepted | superseded by ADR-NNN
Context: why we need to decide
Decision: what we chose
Consequences: what it costs and what it rules out
```

---

## ADR-001 Modular monolith
Status: accepted
Context: Many features, a small team, a cheap single server.
Decision: One Laravel app split into modules with manifests (ARCHITECTURE.md §3). No microservices.
Consequences: Simple deploys and debugging. Module boundaries must be kept by review and tests, not by the network.

## ADR-002 PostgreSQL
Status: accepted
Context: Need full-text search, `jsonb` for flexible config and custom fields, strong constraints for the ledger, and partitioning.
Decision: PostgreSQL 17.
Consequences: No separate search engine at launch. Team must know Postgres specifics (check constraints, partial indexes, `tsvector`).

## ADR-003 Valkey and Horizon
Status: accepted
Context: Queues, cache and sessions need to be fast and visible to non-engineers.
Decision: Valkey (Redis protocol) for cache, queues, sessions and locks; Horizon for queue workers and monitoring.
Consequences: One extra small service. Queue health visible in the admin panel without a terminal.

## ADR-004 Filament for back-office panels
Status: proposed (see open question Q1)
Context: The admin, union portal and partner portal need hundreds of tables, forms and filters. Building them by hand would take months. Filament 5 is built on Laravel, Livewire 4 and Alpine, which is our stack.
Decision: Use Filament 5 for the three back-office panels only. The member app, public site and cashier screen are hand-built Blade for speed and size.
Consequences: Much faster delivery; panels load Filament's assets (acceptable on staff and partner devices). We follow Filament's upgrade cycle. Panels are themed from our tokens.

## ADR-005 No websockets at launch
Status: accepted
Context: Real-time adds a service and memory use. Our real-time needs are badges and cashier results.
Decision: Livewire polling on visible pages. Reverb can be added later as a driver.
Consequences: Up to 30 seconds of delay on inbox badges. No always-on connections to manage.

## ADR-006 Installable web app, not native apps
Status: accepted
Context: Most members use low-cost Android phones and pay for data. App store installs are a barrier.
Decision: PWA plus WhatsApp. Native Android only if the PWA falls short on measured needs.
Consequences: One codebase. Some device features are limited (background tasks); none are needed at launch.

## ADR-007 Credits wallet only
Status: accepted (pending legal review)
Context: Holding customer money that can be withdrawn may need a Central Bank of Nigeria licence.
Decision: The wallet holds platform credits only (cashback, refunds, rewards, promotions). They can be spent in the app, not withdrawn. Real money stays with the licensed payment provider.
Consequences: No regulatory licence needed for the wallet at launch. Refunds of card or bank payments go back to the source, not to the wallet, unless the member chooses credits.

## ADR-008 Union records, not national ID, prove membership
Status: accepted
Context: Asking members for NIN or BVN adds cost, friction and privacy risk.
Decision: Membership is proven against union member lists or payslips. National ID checks are used only for partner directors where risk requires.
Consequences: Depends on unions supplying lists. Payslip review creates manual work for unions early on.

## ADR-009 Single database, scoped by organisation
Status: accepted
Context: Unions and partners need data isolation, but separate databases per tenant cost more and complicate reporting.
Decision: One database with `organisation_id` and `partner_id` scoping through global scopes and policies, tested for leaks.
Consequences: A scoping bug could leak data across unions, so scope tests are mandatory for every resource.

## ADR-010 Safe template syntax for editable content
Status: accepted
Context: Owners edit email, SMS and page text. Letting them write Blade would allow running PHP.
Decision: A small sandboxed syntax (variables, filters, if blocks) with declared variables per template.
Consequences: Owners cannot write arbitrary logic in templates, which is intended.

## ADR-011 Business settings in the database, not `.env`
Status: accepted
Context: Owners must configure the platform without a terminal.
Decision: Settings registry with schemas, scopes, revisions and audit (CONFIGURATION.md). `.env` holds only secrets and infrastructure.
Consequences: Every new configurable value needs a definition. Small upfront cost per feature, large saving later.

## ADR-012 First-party analytics
Status: accepted
Context: Third-party trackers add page weight, privacy risk and cross-border transfers.
Decision: Our own events table and daily roll-ups, shown in our dashboards.
Consequences: Fewer ready-made reports. Much lighter pages and simpler privacy compliance.

## ADR-013 Lightweight PDF generation
Status: accepted
Context: Invoices, statements, agreements and promo kits need PDFs. A headless browser would add hundreds of megabytes to the image and use a lot of memory.
Decision: `dompdf/dompdf` with simple print views.
Consequences: Limited CSS support in PDFs. Print views are designed for it.

## ADR-014 Livewire CSP-safe mode
Status: accepted
Context: Standard Alpine needs `unsafe-eval` in the Content Security Policy, which weakens XSS protection.
Decision: Run Livewire 4 with `csp_safe => true` and a nonce-based CSP with `strict-dynamic`. No `unsafe-eval` anywhere.
Consequences: Inline Alpine expressions must stay simple; complex logic lives in `Alpine.data()` components or Livewire methods.

## ADR-015 In-house audit log
Status: accepted
Context: Activity log packages store mutable rows and make tamper evidence hard.
Decision: A small Core audit service writing to an append-only, hash-chained table, called inside the same transaction as the change.
Consequences: A little more code to own. Strong evidence for compliance and investigations.

## ADR-016 Token-protected installer
Status: accepted
Context: A freshly deployed app with an open installer can be claimed by anyone who finds it first.
Decision: The installer requires `INSTALL_TOKEN` from the server environment and disables itself after setup.
Consequences: One extra environment variable during first setup.

## ADR-017 Passbook design direction
Status: accepted
Context: Two directions were prototyped. One kept the first draft's green and amber look. The other, Passbook, used navy ink on warm paper with a yellow highlighter, ruled lists, tickets and slips, and put the member card on the centre tab.
Decision: Passbook. [DESIGN.md](../DESIGN.md) is the rulebook and [design/passbook-prototype.html](design/passbook-prototype.html) is the reference. Tab bar: Home, Deals, Card, Wallet, Me. Group buys live in Deals and on Home.
Consequences: Green is free to mean success only. Stronger contrast in sunlight. The other prototype was removed from the repo.

## ADR-018 System fonts by default
Status: accepted
Context: A self-hosted font costs about 40 KB on first visit, on phones where data is paid for by the megabyte.
Decision: The default font is the system stack. Inter stays as an owner option (`theme.font = inter`).
Consequences: No font download by default. Letter shapes differ by device; sizes and weights do not.

## ADR-019 Hosted CI runs on request during the build
Status: accepted
Context: The repo is private and free CI minutes are limited. Running the pipeline on every push would use them up in the first milestones.
Decision: The local gate (`composer check`) decides whether a slice is done. Hosted CI runs when a pull request targets `main`, when a milestone tag is pushed, or by hand. Two repository variables, `CI_ENABLED` and `CI_EVERY_PUSH`, change this without a code change. M10 has a slice that runs every job and fixes what it finds. Dependency update pull requests start in M10.
Consequences: A problem that only shows on a clean machine is found at the end of a milestone, not per slice. The fresh-clone step in every close slice limits that risk. Making the repo public would lift the limit, but would also publish the contributor instruction files and the plans, so it is not the default (open question Q14).

## ADR-020 One set of scripts for two environments
Status: accepted
Context: Sessions take turns between a cloud workspace (Linux, no containers) and a local Windows computer (Docker). PHP on Windows lacks `pcntl`.
Decision: `scripts/setup-env.sh` gets either environment ready, `scripts/run.sh` runs a command where PHP lives, `scripts/doctor.sh` checks versions. Same versions and the same database engine in both. Git is the only shared state: every slice is committed and pushed, and PROGRESS.md carries a Handover note. See [DEVELOPMENT.md](DEVELOPMENT.md).
Consequences: Every command in a plan goes through `scripts/run.sh`. Nothing may be left in a workspace.

## ADR-021 Launch with every feature we can build
Status: accepted
Context: Some requirements were marked "next" to protect the launch date. The owner wants one launch with the full product, inside 10 milestones.
Decision: Family members (MEM-05), partner reviews (MEM-10), tiered group buy pricing (GRP-05), union services (UNI-08), programme payouts (PRG-02), a USSD menu (MSG-08), security and devices (MEM-11) and point-in-time recovery move into the 10 milestones. Items that wait for something outside our control stay out, each with its reason in [ROADMAP.md](ROADMAP.md): card-linked offers, partner single sign-on, union sites on their own domains, licensed lending and insurance, a native app.
Consequences: Milestones 3, 5, 7, 8 and 10 are larger. Each plan marks must-have and can-follow slices. Features that carry legal or provider risk (programme payouts, USSD, revenue share payouts by transfer) ship behind a setting that is off by default.

## ADR-022 The brand is a setting
Status: accepted
Context: The product will launch under a name that is not yet final, and the owner must be able to change it later without a developer.
Decision: No brand name in code, views, lang files, seeders, tests or infrastructure names. The brand is a group of settings read through `brand()`, `:brand` and `brand.*` template variables. The manifest for the home screen app is a route. An old working name is on the restricted terms list.
Consequences: A rename is a settings change. Things registered outside the platform (sender IDs, domains, approved message templates) still need their own change; the admin panel lists them.

## ADR-023 Filament under the CSP-safe Alpine build
Status: accepted
Context: ADR-014 runs Livewire's CSP-safe build and forbids `'unsafe-eval'`. Filament 5 is written for the standard build: some of its Alpine expressions call `JSON.parse`, use arrow functions or `if` statements, and its JavaScript select cannot be parsed at all. Checked in a headless browser on every admin screen (S1.11).
Decision: Keep the CSP. The admin panel adds one nonce'd script (`resources/views/filament/admin/csp-scope.blade.php`) that gives Alpine a document-scope `JSON` helper (parse and stringify only) and `Alpine.data()` components. Four Filament views are copied to `resources/views/vendor/` with the marked change only; `tests/Feature/Security/FilamentViewOverridesTest.php` pins the hash of each original, so a Filament update that changes one fails the gate. Panel code uses native selects and checkbox lists instead of the JavaScript select. Avatars are inline SVG initials. No broadcast channel. Filament's Wizard renders inline PHP rather than a view, so `App\Support\Filament\CspSafeWizard` (bound in place of `Wizard` in the container) rewrites its three `if` expressions, and `tests/Feature/Security/CspSafeWizardTest.php` pins the hash of `Wizard.php` (found in S1.17: the two-factor set-up modal's Next button did nothing).
Consequences: Each Filament update needs the copied views checked and the browser sweep (S1.11 notes) repeated. Searchable and multiple selects, broadcast notifications and SPA mode are not available in panels until Filament supports the CSP build. Rejected: the standard Livewire build with `'unsafe-eval'` for panel routes only, because the admin panel is the most valuable place to attack.
The union portal (S2.10) shares the scope script and the copied views (`SharedPanelSetup`). Filament's stock organisation switcher (tenant menu, an Alpine dropdown) works under the CSP-safe build without a copied view: checked in a headless browser at 1280 and 360 px, light and dark, by mouse and keyboard (Enter opens and focuses the first organisation, Escape closes), with no console errors or CSP violations. The union approvals queue (S3.12) uses stock Filament table controls with no copied view: row checkboxes and select-all, the bulk action buttons and their modals (confirmation, and a form with a native select and a textarea), table search, native select filters above the table (`FiltersLayout::AboveContent`, not deferred) and pagination all work under the CSP-safe build, checked in a headless browser at 1280 and 360 px, light and dark, by mouse and keyboard (Space ticks a row, Enter opens a bulk action), with no console errors or CSP violations.

## ADR-024 Horizon's dashboard stays behind the CSP
Status: accepted (applies ADR-014 and ADR-023; Q15 asks whether to change it)
Context: Horizon 5 (S1.14) serves its dashboard at `/admin/horizon` as inline assets. They take a CSP nonce (`Horizon::cspNonce()`, set per request by `Modules\Core\Http\Middleware\HorizonCspNonce`), but the Vue app compiles its templates in the browser, which needs `'unsafe-eval'`. A headless Chrome check showed the script blocked and the app not mounting; its Bunny font stylesheet is also blocked.
Decision: Keep the CSP as it is. Horizon is installed and runs the workers; the dashboard route stays gated by `core.health.view` (also outside production) and the admin IP allowlist, but it is not linked from the panel. Queue state is shown on System → Health instead: Horizon running or paused, a heartbeat per queue, failed jobs in 24 hours.
Consequences: No per-job browsing or retry screen in the browser for now; `php artisan horizon:*` and `queue:retry` work on the server. Rejected for now: `'unsafe-eval'` on `/admin/horizon` only (ADR-023 rejected the same for panel routes). Revisit if Horizon ships a build without runtime template compilation, or if Q15 is answered yes.

## ADR-025 Termii is the first SMS driver
Status: accepted (M2 plan; commercial terms still to confirm)
Context: Members sign in with a text-message code from M2 (MEM-01). INTEGRATIONS.md §4 lists Termii and Africa's Talking as candidates. The gate must pass with no credentials and no network.
Decision: SMS sits behind `Modules\Messaging\Sms\SmsDriver` (send, delivery report, health), picked by the `messaging.sms.driver` setting through a Laravel Manager. Two drivers in M2: `fake` (default; records messages; refused in production) and `termii` (JSON HTTP API with the DND route for codes, sender ID and credentials as settings, tested with `Http::fake`). Every send goes through `SmsSender`, which applies a daily cap (`messaging.sms.daily_cap`) and logs only a masked number. Message text is queued in encrypted jobs. No SDK and no new dependency: the Laravel HTTP client is enough.
Consequences: A production install cannot send codes until the owner enters Termii details (the installer and the health page say so). Africa's Talking or another provider is a second driver class behind the same interface, with no change to callers. Delivery reports are parsed but have no route until the `deliveries` table arrives (M8). Rejected: Africa's Talking first (no difference that matters at this stage; Termii is first on the list and Nigerian-focused); sending from a provider SDK (a dependency for one HTTP call).

## ADR-026 Member sessions use device rows with their own token
Status: accepted (M2 plan)
Context: MEM-11 needs a list of where a member is signed in and "sign out one device". SECURITY.md §1 keeps members signed in for 90 days on a trusted device. Laravel's "remember me" has one token per user, so it cannot end one device alone, and server sessions live in Valkey where they cannot be listed per user.
Decision: A `devices` row per browser, found by a hashed long-lived `device` cookie. A code sign-in trusts that device for `identity.member.trusted_days` and sets a hashed `device_token` cookie; a new session is resumed from it. Every member request checks its device row, so a signed-out device is ended on its next request. Every code sign-in trusts the device (no "keep me signed in" box). The app PIN is asked when a session is resumed or after `identity.app_pin.idle_minutes` without a request. Session lifetime stays 720 minutes for everyone.
Consequences: One indexed query per member request. Sign-out of another device takes effect on that device's next request, not instantly (there is nothing to push to). A shared phone stays signed in until the member signs out. Rejected: Laravel remember tokens (cannot end one device); database sessions per user (sessions are in Valkey in production).
As built (M2 S2.06): middleware group `member-app` = `member.restore`, `auth`, `member`, `member.device`. `member.restore` is added to the framework's middleware priority before `auth` (IdentityServiceProvider), because `auth` is in the priority list and would otherwise run first. A device row is found by `device_hash` and the token compared with `hash_equals`; rows for other members on the same browser are separate (unique per user and device hash).

## ADR-027 Organisation tree as a fixed materialised path
Status: accepted (M2 plan)
Context: ORG-01 needs any depth (platform → federation → union → council → branch), and every scoped query in the union portal needs "this organisation and everything under it" cheaply.
Decision: `organisations.path` holds the ancestor ids (`/3/12/40/`) with a `text_pattern_ops` index; subtree queries use `path LIKE` with a bound value. There is no platform row: the platform is `PlatformScope`. A parent is fixed when the organisation is created; M2 has no "move". Federations are tree levels but not settings levels (`SettingScope::TYPES` has no federation), so the settings cascade skips them.
Consequences: Fast subtree reads with no recursive queries. Moving an organisation later needs a path rewrite for the subtree and a settings cache clear for every key, written as its own feature with an ADR. Rejected: recursive CTEs on every scoped query (cost on every portal request); the `ltree` extension (another extension to manage for one column).
As built (M2 S2.08): `CreateOrganisation` takes the id from the sequence and writes `path` and `depth` in the same insert; names are unique under one parent; `Organisation::withinTree()` and `ancestorIds()` read the path; the admin list is ordered by `path` (a subtree stays together because `/` sorts before digits).

## ADR-028 Organisation roles and scope
Status: accepted (M2 plan)
Context: Union and branch admins need roles that apply in their own organisation only (SECURITY.md §2), and every organisation-owned row must be invisible across unions (ADR-009). S1.10 set up spatie/laravel-permission teams on `organisation_id`.
Decision: Roles carry `context` (`platform`, `organisation`, `partner`). Organisation roles are templates (`roles.organisation_id` null) given to a person in one organisation through `model_has_roles.organisation_id`. Modules list in a manifest `org_permissions` key the permissions an organisation role may hold. `Modules\Orgs\Support\OrgAccess::allows` answers "may this person do X here": a role held at the organisation or an ancestor, or a platform permission plus `orgs.scope.all` (this name replaces `platform.scope.all` in ARCHITECTURE.md §6, because permissions must start with a module key). Platform checks run with no team (`PlatformPermission`), so an organisation role never counts on the platform. `OrgScope` has three modes: none (console, queue, public and member pages), tree (the union portal's current organisation and below) and denied (admin staff without `orgs.scope.all`). Every scoped model is tested with `assertCannotSeeAcrossScope`.
Consequences: Role names are never checked in code. A new scoped model must use `BelongsToOrganisation` and add a scope leak test. Member-facing pages are not filtered by `OrgScope`; their access is decided by policies (from M3). Rejected: one role per organisation (thousands of copies of the same role to keep in step).
As built (S2.09): `organisations` itself is scoped (column `id`); its own bookkeeping (ancestors, `isUsable()`, `union()`, unique names and slugs, the `parent` relation used by the settings cascade) reads without the scope, since a branch's union is outside the branch's tree. Changing the tree (`Modules\Orgs\Support\Authorise`) needs the platform permission `orgs.organisations.manage` and, for an existing organisation or a parent, `OrgAccess::allows` there. `UpdateSetting` asks an organisation level (`App\Support\Settings\ScopeAuthorisation`) and uses `PlatformPermission` for the platform. `ApplyPlatformOrgContext` is persistent panel middleware: Livewire runs it before an update rather than around it, so the context is cleared in `terminate()`, not after `$next`.
Scope review (S2.13): the unscoped reads in `Organisation` (ancestors, `union()`, `isUsable()`, `nameTaken()`, `parent()`) do not expose a parent union's or a sibling's data to a branch-scoped person. They only walk up the path (never sideways), return an organisation's own row and never its people or other rows; relations reached from a parent (`children`, `memberships`) stay scoped, so under `tree(branch)` a council's children are the branch alone. Checked surfaces: the union portal has only the dashboard (tenant's own name, type and state), the agreement page and Filament's organisation switcher (`OrgAccess::organisationsFor`: organisations with an `org_user` row only); every tenant URL checks `OrgAccess::canEnter` (404 for the union above, a sibling or another union). The admin panel's organisation, settings and application screens need platform permissions, and staff without `orgs.scope.all` get 404 on organisation pages. No Livewire component in the member app, and no API or JSON route, returns organisation data in M2. Accepted exceptions: the agreement page on a branch or council names its union ("An admin of :union needs to accept the agreement first."), and a future union-portal settings page may show "Inherited from :name" or "Locked by :name" for an ancestor. An ancestor's name is not personal data (SECURITY.md §5), the person already belongs to that organisation, and the cascade only ever reads ancestors, so a sibling's or another union's name or values cannot appear. Tests: `modules/Orgs/tests/Feature/BranchScopeTest.php`.


## ADR-029 Production image on Alpine
Status: accepted (owner, 2026-11-29)
Context: The first hosted build of the production image (M2 pull request) was 685 MB against the 300 MB limit in DEPLOYMENT.md §3. Layer sizes: the official `php:8.4-fpm` Debian image that `serversideup/php:8.4-fpm-nginx` builds on keeps its 347 MB compiler layer (`gcc`, `g++`, `make`), plus 79 MB of Debian and about 70 MB of PHP and libraries; `vendor` is 118 MB and the app under 10 MB. The Debian base alone is over the limit, so no change on our side could meet it.
Decision: The `app` stage uses `serversideup/php:8.4-fpm-nginx-alpine`, the same image family (s6, Nginx on 8080, `/etc/entrypoint.d`, `healthcheck-horizon`, `healthcheck-schedule`) on Alpine, which removes its build tools. `install-php-extensions` adds `intl bcmath gd redis pcntl` as before, and `icu-data-full` is added because Alpine's default ICU data covers English only. The 300 MB limit stays. The CI `image` job also checks WebP in gd, Argon2id, Yoruba ICU data and the two health check scripts.
Consequences: musl instead of glibc in production; development images (docker/dev) and the cloud workspace stay on Debian or Ubuntu, so a musl-only problem shows first in the CI `image` job. Rejected: keeping Debian and raising the limit to about 700 MB (larger pulls and a larger attack surface on every deploy, and the compilers serve no purpose at run time); measuring the compressed size instead (changes what the limit means to make the build pass).

## ADR-030 Member records and proof of membership
Status: accepted (M3 plan)
Context: MEM-02 and MEM-03 need a member record per person, proof by staff number or payslip, and decisions by rules a union sets. Staff numbers are personal data that must be found by exact match; ADR-008 rules out national ID.
Decision: One `members` row per user (unique `user_id`), with status `pending`, `verified`, `rejected`, `lapsed` or `retired`, the person's organisation (branch, or the union when it has no branches) and its union. Every attempt and decision is a `member_verifications` row (method, result, reason, reviewer), at most one open per member. The staff number is stored encrypted and as a keyed hash per union (`Hasher`, purpose `staff_no:{union id}`), so the same number in two unions cannot be linked, and a partial unique index stops two confirmed members of one union sharing a number. The surname is stored as typed, for re-checks. The member ID `{brand code}-{state}-{number}` (a database sequence) and a 16-character random card number are issued at the first confirmation and never rebuilt. Pages ask a person's standing (`MemberAccess::standing`: none, pending, rejected, verified, lapsed, family). Automatic outcomes never tell the person whether their staff number is on the list (an automatic reject says only that the details do not match); submissions are capped per person per day (`members.verification.attempts_per_day`).
Consequences: A person belongs to one union at a time; joining a second union is a later feature. Re-hashing is needed only if a member moves union (the encrypted number allows it). Rejected: a plain staff number column with an index (readable in any database copy); one global hash for all unions (links people across unions); issuing the member ID at sign-up (numbers for people who never join).
As built (S3.02): `Modules\Members\Models\Member`, `MemberAccess::standing()`/`member()` (kept on the request's attributes, keys `members.standing` and `members.member`, per user id; `forget()` after a change), `StaffNumber::normalise()`/`hash()`/`mask()`, `IssueMemberNumbers` (locks the row; the card number is checked against existing ones before it is saved). `member_no_seq` is `OWNED BY members.member_no`, so `migrate:fresh` and `db:wipe` drop it with the table. The `member_verifications` table arrives with the matching rules (S3.07).

## ADR-031 Member lists and matching
Status: accepted (M3 plan)
Context: UNI-03 needs uploaded lists with column mapping and a match report; SECURITY §6 says raw rows are purged when the next list is processed and files deleted after 30 days. Union lists are bulk personal data (THREAT-MODEL §1).
Decision: Each uploaded file is processed into `member_list_rows` holding only the staff number hash (per union, as ADR-030), normalised surname and first name (ASCII, lower case, for exact or close comparison), a normalised branch name, a retired flag and the mapped cells encrypted. Each organisation (union, council or branch) has at most one `active` list; using a new one replaces the old one and deletes its rows in the same transaction. The uploaded file is private and expires 30 days after processing (`members.lists.file_keep_days`). A member is matched against the active lists of their organisation and its ancestors, nearest first. "Schedule re-uploads" is a reminder to the union's list managers every `members.lists.reupload_months`; the platform does not fetch lists from union systems.
Consequences: Close name matching needs readable normalised names, so these are kept in plain text next to a hash; they mean little without the staff number. A union that wants per-branch lists uploads one per branch. Rejected: keeping every list version (more personal data for no use); hashing names too (no typo tolerance); fetching lists automatically (no union system to connect to).

## ADR-032 XLSX member lists without a package
Status: accepted (M3 plan)
Context: UNI-03 says CSV or XLSX. No spreadsheet package is on the dependency allowlist (AGENTS.md §4); the usual one (PhpSpreadsheet) is large and reads far more than we need.
Decision: `Modules\Members\Lists\XlsxReader` reads the first sheet of an `.xlsx` file with PHP's `zip` and `XMLReader` extensions: shared and inline strings, numbers as written, cached formula values, no formula evaluation, no styles, no dates. Limits refuse zip bombs (entry count, per-entry and total uncompressed size) and any DOCTYPE (no external entities). `ext-zip` and `ext-xmlreader` become platform requirements, checked by the doctor script and the CI image job. It is a can-follow slice (S3.06): CSV works without it.
Consequences: About 200 lines to own. Old `.xls` files, password-protected files and sheets other than the first are not read (the union saves as CSV or `.xlsx`). Rejected: PhpSpreadsheet (a large dependency for one sheet); CSV only (unions keep their lists in Excel).
As built (S3.06): `XlsxReader` (limits 200 entries, 100 MB an entry, 200 MB in all, from the central directory) streams each part with `XMLReader::fromStream` (`LIBXML_NONET`, no DTD loading or entity substitution; a DOCTYPE node fails the file) through `ZipEntryLimit`, a stream filter that fails a part once it unpacks to more than it declared (libzip does not stop at the declared size). At most 1,000,000 shared strings are held. `ListFormat::detect()` takes the sniffed XLSX type, or a sniffed `application/zip` that holds `xl/workbook.xml`. Cells are cleaned by `Lists\Cell` (shared with `CsvReader`). Test workbooks are built in the tests with `Tests\Support\Xlsx` (ZipArchive), not committed as binaries.

## ADR-033 Private files and uploads
Status: accepted (M3 plan)
Context: Payslips and member lists are the first uploads (THREAT-MODEL T9). Filament's file upload and Livewire's upload do not work under the CSP-safe build (ADR-023), and the member app must work without JavaScript. ARCHITECTURE §11 asks for an owner, a purpose and an expiry for every file.
Decision: A Core `media` table and `StorePrivateFile` action: files go to the private disk under `{purpose}/{Y}/{m}/{ulid}.{ext}`, never with the client's file name, and a daily `PurgeExpiredMedia` job deletes expired files and rows (counts only in the log). Uploads are plain `multipart/form-data` forms posted to controller routes: member app routes for payslips, and union portal routes from a module's `routes/union.php`, which the union panel loads inside its authenticated tenant group (new manifest route group `union`). Images are checked by sniffed type and size before decoding, then re-encoded to WebP with gd (orientation applied, scaled to 2,000 px, metadata gone); no SVG, HTML, PDF or HEIC. Files are served only by a route that checks the owner's policy, behind a 5-minute signed URL, with `no-store`, `nosniff` and a sandbox CSP.
Consequences: Upload screens in panels are custom pages with a native form instead of Filament fields; no upload progress bar; payslip PDFs and iPhone HEIC files are refused with a clear message (phones send JPEG when the camera is used from the browser). Rejected: Filament `FileUpload` with `'unsafe-eval'` (ADR-023 rejected it); a media library package (not on the allowlist).
As built (S3.03): `Modules\Core\Media` (`Media`, `MediaPurpose`, `StorePrivateFile`, `PrivateFileResponse`, `PurgeExpiredMedia`), manifest route group `union` loaded by `SharedPanelSetup::moduleRoutes()` inside the union panel's authenticated tenant group. The framework's signed storage route for the private disk is switched off (`config/filesystems.php`, `serve => false`), so files leave only through routes that check the owner's policy.

## ADR-034 What the service worker may keep for the offline member card
Status: accepted (M3 plan)
Context: MEM-04 and DESIGN §8 say the member card works offline. Member pages carry personal data and are sent `no-store` (SECURITY §1); a shared phone must not keep a card after sign-out.
Decision: The service worker keeps one page, `/app/card/offline`, in its own cache `member-card-v1`: only when the network response has `X-Card-Cacheable: 1` (sent to confirmed members only), only what the card shows (name, union, branch, member ID, valid-until date, card number and QR), and only until its `X-Card-Expires` time (`members.card.offline_days`). It deletes the copy when that route answers anything else and when a navigation response carries `X-Clear-Offline: card` (welcome, sign-in, the code screen and sign-out). It caches no other member page. The rules are tested by running the rendered worker under Node's built-in test runner with fake caches (no new dependency).
Consequences: Someone holding an unlocked phone that was never signed out can see the card offline for up to 30 days; the card is meant to be shown to others, holds no phone or staff number, and sign-out removes it. Cache Storage does not follow `no-store`, so the rule lives in the worker and is tested there. Rejected: caching `/app/card` itself (it will hold saved deal codes in M5); storing the card in `localStorage` (readable by any script on the origin, no expiry).

## ADR-035 Family members
Status: accepted (M3 plan)
Context: MEM-05: a confirmed member adds family members who sign in with their own phone, use deals and member prices, and cannot see the member's card, wallet, history, messages or settings; removal ends access at once (THREAT-MODEL T26).
Decision: A family member is an ordinary member-type user (sign-in by code, devices, app PIN as in M2) linked by a `dependants` row (member, name, phone hash, relation, status). The invite is claimed when that phone signs in. Their standing is `Family` while the member is confirmed; every member page decides what to show from the standing, never from the dependant row directly. The limit is `members.family_max` per union. A phone can be a live family member of one member only (partial unique index) and cannot belong to someone with their own member record. Removal, and the member lapsing, being rejected or deleting their account, signs out every device of the family user, so access ends on their next request (ADR-026). The phone number is not stored, only its hash.
Consequences: Later milestones (deals, checkout, wallet, inbox) must allow or refuse `Family` explicitly. A family member who later joins their own union stops being a family member. Rejected: family members acting through the member's account (shares the card and wallet); a separate user type (duplicates sign-in and devices).

## ADR-036 Member data export and account deletion
Status: accepted (M3 plan)
Context: MEM-08 and SECURITY §5–6: download my data, delete my account (personal fields anonymised within 30 days, money records kept with a pseudonymous ID), requests tracked with a due date, inactive accounts deleted at 24 months. SECURITY §2 asks for a recent re-check before exports.
Decision: Downloading data and deleting the account need a fresh text-message code for the member's own phone (`members.reauth_minutes`, default 10), using the M2 code actions and limits. Every request is a `data_requests` row with a due date (`members.privacy.request_days`). The export is a JSON file built on the `bulk` queue, stored privately for `members.privacy.export_keep_days` and downloaded only by its owner. Deleting stops the account at once (status `deleted`, every device signed out, family access ended), and a daily job anonymises it: names, phone, email, staff number, surname, PIN and referral code cleared, devices, codes, notifications and consents deleted, files expired; the user row and the member ID and card number stay as pseudonymous references. Inactive member accounts are warned by text at 23 months and anonymised at 24 (settings). Correction requests are handled by staff with `members.data_requests.manage`.
As built (S3.20): re-checks, export, download and correction requests as above; the export is JSON only (no CSV, so no spreadsheet formula risk), staff never receive the file, and the member is told by text without a link. Deletion and anonymisation arrive in S3.21.
As built (S3.21): deletion needs the fresh code check, records a `delete` request (`due_at` = `members.privacy.request_days`), sets the account `deleted`, signs out every device and this browser, withdraws an open proof (the union stops seeing the photo at once), and sends `AccountDeleted` (family access ended, joined referrals voided `account_deleted`). `AnonymiseDeletedAccounts` (daily) anonymises every received request (DATA-MODEL, Anonymisation). Audit rows are append-only and hash-chained, so they are never edited: they hold no names, phone numbers or staff numbers by design (masked keys, ids and reasons only), and after anonymisation they point at a user row with no personal data, so `audit:verify` still passes. Inactive accounts: `WarnAndRemoveInactiveAccounts` (daily) with `members.privacy.inactive_warn_months` (23) and `members.privacy.inactive_delete_months` (24, more than the warning: checked on save), removal 30 days or more after the warning, audited as `system`.
Consequences: The phone number can join again as a new person; their old history is not linked back. A deletion cannot be undone once the job has run (the confirmation says so). Rejected: hard-deleting users (breaks the audit log and future money records); a "deactivate" option instead of deletion (not what NDPA asks for).

---

## Open questions (yes or no)

Answers become ADRs or settings. Until answered, the default in brackets is assumed.

| # | Question | Default |
|---|---|---|
| Q1 | Use Filament 5 for the admin, union and partner portals (ADR-004)? | Yes |
| Q2 | Nigeria only and naira only at launch? | Yes |
| Q3 | Should unions get full white-label sites on their own domains at launch (beyond landing pages on our site)? | No |
| Q4 | Keep the wallet as spend-only credits at launch (ADR-007)? | Yes |
| Q5 | Collect group buy payments up front through the payment provider, with automatic refunds if the target is missed (subject to legal review)? | Yes |
| Q6 | Is hosting on a VPS outside Nigeria acceptable at launch, with cross-border safeguards in place? | Yes |
| Q7 | Allow partners to send reviewed broadcasts to members at launch? | No |
| Q8 | Pay union revenue share automatically by bank transfer (rather than finance marking it paid by hand)? | Built as a setting, off by default (ADR-021) |
| Q9 | Charge partners from day one (rather than free for the first 3 months to build up deals)? | No (free for 3 months) |
| Q10 | Is Saturday 1 May 2027 the launch target? | Yes |
| Q11 | Require an IP allowlist for the admin panel? | No (2FA required, allowlist optional) |
| Q12 | Offer the member app in all five languages from the pilot (rather than English and Pidgin first)? | Yes |
| Q13 | Remove the two contributor instruction files from the repo root at launch? | No (they guide later work; the repo stays private) |
| Q14 | Make the repo public so hosted CI has no minute limit? | No (ADR-019) |
| Q15 | Allow `'unsafe-eval'` on `/admin/horizon` only, so Horizon's own dashboard works (ADR-024)? | No |
| Q16 | Behind Cloudflare, read the member's address from Cloudflare's `CF-Connecting-IP` header (only for requests from Cloudflare's published ranges), so the per-address sign-in code limits and public form limits count people, not Cloudflare's servers? With `TRUSTED_PROXIES=*` the address seen is Cloudflare's edge (M2 S2.13 review). | Yes, built with the Cloudflare set-up in M10; until then run without the Cloudflare proxy or accept shared limits |
| Q17 | Add a daily cap on public union applications across all addresses (each sends an email to the address typed on the form)? Today the limits are 5 an hour per address and the honeypot. | No |
| Q18 | Make the family form's refusal for a number that belongs to a member say the same as any other refusal ("We cannot add this number"), so a confirmed member cannot learn that a number belongs to a member (union membership is sensitive data)? Today the plan's wording says so, and tries are limited by `members.family_adds_per_day` (M3 close review). | No |
| Q19 | Drop the request address and User-Agent from a person's audit rows when their account is anonymised? Audit rows are append-only and hash-chained (ADR-036), so this would need a separate, unchained table for the address and browser. Today they stay for the audit retention period. | No |

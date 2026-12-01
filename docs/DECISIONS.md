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
As built (S4.20): moved to `Modules\Core\Tabular` (`ListReader` is now `TableReader`, `ListFormat` `TableFormat`, `UnreadableList` `UnreadableTable`; the stream filter is registered as `core.zip_entry_limit`), with no change in limits, cleaning or messages, so Partners can read location files without depending on Members.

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

## ADR-037 Partner records and partner scope
Status: accepted (M4 plan)
Context: PTR-01 to PTR-04 need partners, brands and locations; ADR-009 says partner-owned rows carry `partner_id`; partners are not in the organisation tree, so `OrgScope` does not fit; partner types and categories are taxonomies owners can extend (PARTNERS §4), but the taxonomy editor is M10.
Decision: `partners` (status, tier, CAC number, TIN encrypted with a keyed hash, contact details, risk `flags` jsonb, and the columns M5–M7 need), `partner_brands` (multi-brand, one primary) and `partner_locations` (weekly and holiday hours as jsonb, a normalised `address_key` for duplicates). Partner-owned models use `Modules\Partners\Concerns\BelongsToPartner`, a `PartnerScope` read from a scoped `PartnerContext` (none, partner, denied); the partner portal sets the tenant, everything else runs unfiltered and admin pages check platform permissions; every partner-owned model has an `assertCannotSeeAcrossPartners` test. Partner types and categories are rows in a Core `terms` table (taxonomy column, names per locale), declared as defaults in manifests and added by `terms:sync` (never changed or deleted by it). Tier is an enum (standard, trusted, strategic), because each tier has behaviour in code. One email belongs to one kind of account: an email used by a member, union or staff account cannot apply as a partner, and a partner account never takes `users.phone_e164`, which stays unique to member sign-in; the contact phone lives on the partner.
Consequences: A union member who owns a shop applies with a different email from any staff or union account they hold, and their member phone can still be the partner's contact phone. Restricted categories are a setting over category slugs. Rejected: reusing `OrgScope` with partners as organisations (mixes two trees and their roles); a plain `type` text column for partner types (owners could not add one without a deploy).
As built (M4 S4.01, S4.02): terms are `Modules\Core\Taxonomy\Term` rows read through `Terms::options($taxonomy)`; manifests declare defaults under `terms` and `terms:sync` (part of `platform:sync`) only adds. `partners`, `partner_brands` and `partner_locations` as in DATA-MODEL. `Modules\Partners\Support\PartnerContext` is a scoped binding (`none()`, `partner(Partner)`, `denied()`, `mode()`, `partnerId()`); `PartnerScope` filters on `partner_id` (or the model's `partnerScopeColumn()`: `id` for `Partner`) and never fills it. Tests: `$this->partner($attributes, $status)` and `$this->assertCannotSeeAcrossPartners($model, $make)`. The state check repeats `NigerianStates::CODES` in the migrations, so Partners does not depend on Orgs for it. S4.05: the apply form enforces the account rule at validation, case-insensitively and against closed (soft-deleted) accounts too: a partner account's email gets "You already have an account with this email. Sign in instead.", any other kind "This email is already used by another kind of account.". The new account's password is hashed in the controller and stored as that hash; `users.phone_e164` stays empty.
As built (M4 close review, S4.25): staff change a partner's details, brands and locations only on a draft they set up (assisted, not yet handed over) and only with `partners.partners.manage`; the model policies still allow more (ADR-038), but no action reads them for changes.

## ADR-038 Partner users, partner roles and portal sign-in
Status: accepted (M4 plan)
Context: PARTNERS §8 lists editable partner roles (owner, manager, finance, cashier, developer) and SECURITY §2 says partner users see only their partner. spatie/laravel-permission teams are keyed on `organisation_id` (ADR-028), and a role held with team null counts on the platform. SECURITY §1 asks for TOTP for partner owners, finance and developers; cashiers and managers may use a phone code.
Decision: Partner roles are spatie roles with `context = partner` and no organisation (templates: Partner owner, Business manager, Partner finance, Cashier, Developer), held through `partner_user.role_id`, never through `model_has_roles`, so they can never count on the platform or in a union. Manifests list the permissions a partner role may hold in `partner_permissions`; the roles editor shows only those for a partner role. `Modules\Partners\Support\PartnerAccess::allows($user, $permission, $partner)` is the one check. The partner portal is a Filament panel `partner` (`/partner` or `core.hosts.partner`) with the same staff-style sign-in as the union portal: email, password and an authenticator app, required for every partner user while `partners.portal.mfa_required` is on (default). Tenancy goes through an Identity `TenantDirectory` registry, so Identity does not depend on Partners. Applicants confirm their email with an emailed code and the contact phone with the existing sign-in code sender, so every SMS limit and pumping control applies. Phone-code sign-in for cashiers and managers arrives with the cashier screen in M5.
Consequences: Partner role checks cost one query per request per partner (memoised). The platform role "Partner manager" and the partner role "Business manager" are different things with different names. Every partner user needs an authenticator app in M4, which is more than SECURITY §1 asks for managers and cashiers; M5 relaxes it per role. Rejected: a second spatie team key (the package supports one); partner roles as a text column (owners could not edit them, CFG-05).
As built (M4 S4.03): manifest key `partner_permissions` (each also in `permissions`); `PermissionLabels::grouped(RoleContext::Partner)` lists them and `SaveRole` refuses anything else on a partner role. `RolesSeeder` seeds the five templates from `PartnerRoles::TEMPLATES` with context `partner` and never assigns them. `PartnerAccess` memoises per request in a scoped container binding (`PartnerAccess::MEMO`, reset between queued jobs, and started again for each new request object), rather than `once()`, so `PartnerAccess::forget($user)` can drop one person and a queue worker never keeps an old answer.
As built (M4 S4.04): `PartnerPanelProvider` passes `isRequired: true` and sets the MFA middleware to `Modules\Partners\Http\Middleware\RequirePartnerMfa`, which reads `partners.portal.mfa_required` on each request, instead of a closure for `isRequired`: Filament reads that flag only when it registers routes (the set-up route and the middleware on every page), so a closure would freeze the setting at boot (and in a route cache). `User::getTenants()` / `canAccessTenant()` ask `Modules\Identity\Support\PanelTenants` for every panel but `union` (`canAccessTenant` uses the current panel's id); `PartnersServiceProvider` registers `PartnerTenantDirectory` for `partner`. A partner account that accepts an invitation is sent to the partner sign-in.
As built (M4 S4.06): `EnsurePartnerContactConfirmed` is tenant middleware after `ApplyTenantPartnerContext` (persistent), so it runs after the MFA set-up check: a new applicant confirms email and phone, then sets up the authenticator app on the way into the portal. Phone codes for the contact phone reuse `RequestSignInCode` and `sign_in_codes` (checked by `CheckPhoneCode` through the shared `ConsumeCode`); email codes live only in the cache. `PartnerFactory` now makes partners with a confirmed contact phone (`unconfirmed()` for a fresh applicant).
As built (M4 close review, S4.25): the authenticator requirement now covers the module routes of every panel too (uploads, downloads, the bank form; `SharedPanelSetup::moduleRoutes`), not only Filament's own pages. In the S4.25 smoke an applicant confirmed email and phone first and then set up the app; an assisted owner coming from the invitation was also sent to confirm the phone first (the confirm page is outside the panel), then to the app set-up.

## ADR-039 Requirement sets and the setup checklist
Status: accepted (M4 plan)
Context: PTR-02 and PARTNERS §10: owners decide what each kind of partner provides; sets apply by type, tier, category and state and merge; changes apply to new partners at once and to live partners after notice and a grace period; the checklist shows what is left, why, how long and whether it blocks.
Decision: `requirement_sets` (`applies_to` lists, empty = any; `priority`; `version`) with `requirements` (key, group, type, labels and reasons per locale with lang-file defaults, minutes, blocking, waivable, auto-pass, expires, type-specific `rules` validated per type) and `requirement_set_revisions` (a JSON snapshot per version). A partner matching several sets gets requirements merged by key: the highest-priority set gives the rules, blocking if any set says so. Each partner has one `partner_requirements` row per key holding the task's state (missing, submitted, passed, failed, expired, waived), value (encrypted), document, check, due date and note; rows are never deleted when sets change (`applies` false instead). A requirement added after a partner went live gets `due_at` = now + `partners.requirements.grace_days` and a notice, and does not block until then. Task types are pluggable handlers (field, question, training, document, check, bank account, brand, locations, agreement; M5 adds offer). Three default sets ship as a data migration (Standard, Regulated businesses, Group buy suppliers). Review time is promised in working days (`partners.review_sla_days`), replacing the planned `partners.review_sla_hours`.
Consequences: One place to change what partners provide, with history; owners cannot express "either this or that" requirements (a check's upload fallback covers the common case). Public holidays are not skipped in review due dates until business hours arrive in M9. Rejected: a general workflow engine (CONFIGURATION §7 rules it out); copying requirements onto each partner (changes would not reach live partners).

As built (S4.08): sets, requirements and revisions as decided; matching runs in one SQL query (jsonb `@>` with `jsonb_build_array`, the partner's term slugs read by subquery). When several matching sets hold the same key, the row of the highest-priority set (then the lowest set id) wins. Rules are refused when they hold a key the type does not know. The default sets also get their first revision (version 1) in the data migration.

As built (S4.10): as planned. `partner_requirements` holds one row per partner and key; `SyncPartnerRequirements` adds rows, flips `applies` and never changes a status; `ResyncRequirementSet` (bulk, unique per set until it starts) runs after every set change for partners the set matches or that hold one of its rows. Task handlers register per type in the `TaskHandlers` singleton; a type with no handler does not block. Review due dates are working days at 17:00 Lagos (`WorkingDays`).

## ADR-040 Identity-check driver contract, Dojah first
Status: accepted (M4 plan)
Context: PTR-03 and INTEGRATIONS §6: CAC lookup, TIN and bank account name match through providers, NIN only where a set asks for it, and a fallback to upload when a check cannot run. Tests never touch the network; the gate must pass with no credentials. INTEGRATIONS lists Dojah, Prembly, Youverify and Smile ID for business checks and the payment provider for account names.
Decision: `Modules\Partners\Checks\CheckDriver` (`check(type, input): CheckResult`, `supports`, `banks`, `health`) picked by `partners.checks.driver` through a Laravel Manager. Results are `found`, `not_found` or `unavailable` (never an exception for a provider answer or a network failure) with normalised data, a provider reference, an error code and a cost. Every check is a `partner_checks` row with the result encrypted, a keyed hash of the input, a 0–100 name match score against the legal and trading name, and its cost; NIN results keep only found and the score. A daily cap per partner limits cost abuse. Drivers: `fake` (deterministic; in production it answers unavailable, so applications fall back to uploads instead of failing) and `dojah` (first on INTEGRATIONS' list and the only candidate there that covers CAC, TIN, bank account and NIN behind one key: GET lookups with `AppId` and secret-key headers, one retry for connection errors and 5xx, sandbox base URL as a setting), tested with `Http::fake`. Name match pass and review thresholds are settings; a corrected CAC lookup, a close name and a young or duplicate CAC number flag the partner for review (M5).
Consequences: No check result decides alone: below the pass score or after a correction a person reviews. The payment provider's account lookup (M6) can become a second driver for bank accounts without changing callers. Commercial terms with Dojah are a business task (ROADMAP); the driver ships switched off. Rejected: Prembly, Youverify or Smile ID first (no difference that matters before commercial terms; any can be a second driver); calling a provider SDK (a dependency for a few GET requests).
As built (S4.14): the contract, the fake driver, `partner_checks`, `RunCheck` and the health check as decided; the driver setting offers `fake` and `dojah` (the Dojah driver is S4.15). Sanctions screening is not a check type in M4. The daily cap counts every attempt in the Lagos day (a cache counter per partner), including capped ones. `NameMatch` scores the larger of `similar_text` and the share of words in common after dropping company words; a name made only of company words scores 0. Name scores are kept for tax, bank account and NIN answers; a CAC answer is compared field by field in S4.16. The review score must stay below the pass score (`NameScoreOrder`, checked when either is saved).
As built (S4.15): `DojahDriver` as decided, checked against docs.dojah.io on 2026-12-01 (endpoints, headers, fields and errors in INTEGRATIONS §6). Changes from the plan: the CAC query names (`rc_number`, `company_type`) and fields (`date_of_registration`, affiliates' `first_name`/`last_name`/`affiliate_type`) follow the reference; 424 (source down) is retried like a 5xx; 402 (wallet empty) answers unavailable. The app ID and secret key are settings (the secret encrypted, masked and never exported, as CONFIGURATION §10 and the Termii driver do), not `.env` keys, so the owner can rotate them in the admin panel. Unverified: the lookup by tax number (`/api/v1/kyc/tin?tin=`) is no longer in Dojah's reference (it now documents RC number → TIN); confirm it with Dojah before switching the driver on.
As built (M4 close review, S4.25): `partners.checks.dojah.base_url` became `partners.checks.dojah.environment` (live or sandbox, mapped in code); one answered NIN check per task until staff reset it; `partners.checks.per_user_per_day` (5) beside the per-partner cap; flag `checks_not_found` after `partners.checks.not_found_flag_after` (3); the bank's account name is shown only once verified. The TIN lookup endpoint stays unverified and the driver default stays `fake`.

## ADR-041 Partner documents and public images
Status: accepted (M4 plan)
Context: Partner tasks need certificates and licences, which businesses keep as PDFs; ADR-033 refused PDFs for payslips and allows "PDFs only where needed" (SECURITY §4). Brand logos are public and shown on deals; DESIGN §3 asks for 128 and 256 px WebP.
Decision: Document tasks accept PDF, JPEG, PNG and WebP as each requirement allows: the type is sniffed (a PDF must start `%PDF-`), size is limited, images are re-encoded to WebP with a Core `ImageProcessor`, and PDFs are stored byte for byte and never opened or rendered on the server. Files are private (`partner_document`), owned by the task row, downloaded only as attachments (never inline) through 5-minute signed routes that check the partner's permission or the staff permission `partners.checks.view`, with no-store, nosniff and a sandbox CSP. A replaced document is kept for `partners.documents.replaced_keep_days`. Admin download routes come from a new manifest route group `admin`, loaded inside the admin panel's authenticated routes. Logos are cropped square, stored as two WebP variants on the public disk with a public `media` row, and served by `/m/{media}/{variant}` with a one-year immutable cache (a new upload is a new ulid). SVG logos are refused.
Consequences: A harmful PDF could still reach a reviewer's computer; it never runs in our origin, and reviewers open files in their own viewer. Rejected: converting PDFs to images on the server (needs a renderer outside the allowlist); images only (businesses would photograph their PDFs); the framework's `/storage` link for logos (needs a symlink on every server and serves everything on the disk).
As built (S4.12): documents as decided. Photos are re-encoded with a long side of at most 2400 px and must be at least 300 px on each side. The upload limit is the smaller of the requirement's `max_mb` and `partners.documents.max_mb`. Download names are `{requirement key}.{ext}`. A defect found on the way: `SecurityHeaders` wrote the app's policy over a private file's sandbox CSP; it now keeps a policy the response already set (payslips gained it too). Logos follow in S4.18.
As built (S4.18): logos as decided. JPEG, PNG or WebP (sniffed; SVG and anything else refused with "Upload a JPG, PNG or WebP logo.") up to `partners.brands.logo_max_mb` (2) and at least 128 px on each side; 256 and 128 px squares from the centre, never scaled up. The public image route sends no cookies (session, CSRF cookie and queued cookies are dropped on that route) so a year-long immutable cache is safe behind a proxy. The upload is a native multipart form on the brand page (`BrandLogoController`, route `partners.brands.logo`).
As built (M4 close review, S4.25): a public image whose row has expired answers 404 (a replaced logo stops at once), and logos of partners that are not live are cached for `partners.brands.logo_cache_seconds` (3600), not a year.

## ADR-042 Agreements as legal records
Status: accepted (M4 plan)
Context: PTR-06 and PARTNERS §5 Stage 4: versioned terms with a plain summary, typed-name signing with an audit trail (version, time, IP, user, the summary shown), a PDF copy emailed, new versions announced 30 days ahead and re-signed. PTR-13: the agreement is always signed by the partner, never by staff. A signed agreement keeps the brand name it was signed under (CONFIGURATION §4).
Decision: `agreements` (type, version, summary, body and "what changed" per locale, effective date, requires re-signing) are frozen by a database trigger once published, and publishing a version for a type that partners have already signed needs an effective date at least `partners.agreements.notice_days` ahead and emails their owners. `agreement_acceptances` is append-only by trigger (only the PDF reference can be set once) and records the agreement, the partner, the user, the typed name, the locale, the sha256 of the summary shown, the address and the browser (`ua`). Only a partner account holding `partners.agreements.sign` at the partner can sign; staff accounts are refused whatever their permissions. The text is plain (paragraphs, lists, headings), escaped and never HTML. A PDF copy is rendered with dompdf (ADR-013) with remote resources, PHP and JavaScript off, stored privately with no expiry and emailed to the signer and the contact email. The union agreement from M2 is not moved in M4.
Consequences: A wording mistake in a published version needs a new version. Partner owners must sign themselves, even on assisted onboarding. Rejected: rich-text agreements (an XSS surface for a legal page); signing by a tick box alone (PARTNERS asks for the typed name); generating the PDF on each download (the copy must keep the brand and text as signed).
As built (M4 S4.22): `Modules\Partners\Models\{Agreement,AgreementAcceptance}`, `Agreements` (current, upcoming, signedBy, signedEarlier), `AgreementText` (escape first, then blank-line paragraphs, `- ` lists and `## ` headings as h3; English fallback), `SaveAgreementDraft` and `PublishAgreement` (platform `partners.agreements.manage`), job `NotifyAgreementUpdate` (bulk; owners = active Partner owner accounts of partners that signed an earlier published version) and notification `partners.agreement.updated`. Admin → Partners → Agreements (`AgreementResource`). The notice period is counted in Lagos calendar days; with no earlier signature a version may start any time from now. A published version's `published_by` may still change (user deleted), nothing else.
As built (M4 close, S4.25): the smoke signed version 1.0, renamed the brand and signed again: the earlier copy kept the old name and the new copy carried the new one; a re-signing version dated less than `partners.agreements.notice_days` ahead was refused.

## ADR-043 Partner bank accounts
Status: accepted (M4 plan)
Context: Group buy suppliers and partners that sell in the app must give a bank account with an account name match (PARTNERS §5); THREAT-MODEL T12 lists payout fraud through account changes; SECURITY §2 asks for a recent re-check on bank account changes; payouts arrive in M7.
Decision: `bank_accounts` (owner morph, bank code and name, account number encrypted with a keyed hash and the last 4 digits, resolved account name, name score, status pending, verified, review, failed or replaced, a bank letter for the upload fallback). One current account per owner (partial unique index); a new one replaces the old. Saving needs `partners.bank.manage` at the partner and the user's password again; the account name is looked up through the identity-check driver and matched to the legal or trading name (verified, review or failed by the score settings); every change emails all owners and the contact email with the bank and last 4 digits. In M4 the account can be changed only before going live; the owner-only change with a 24-hour cooling-off and held payouts (PARTNERS §11) arrives with payouts in M7.
Consequences: Full account numbers are shown nowhere after saving. Staff see only the last 4 digits until payouts need the number (M7). Rejected: storing the account number in plain text for display (T12); waiting for the payment provider's lookup in M6 (group buy suppliers onboard before then).
As built (M4 S4.17): `Modules\Partners\Models\BankAccount`, `SaveBankAccount` and `UploadBankLetter`, page Business → Bank account (`BankAccountPage`, native forms posted to `BankAccountController`, routes `partners.bank.store` and `partners.bank.letter` limited by the `bank-account` rate limiter, 5 a minute and 20 an hour per person). The password is asked on every save (stricter than SECURITY §2's 10-minute window). Found names score against the legal or trading name with the tax number thresholds: verified (task passed), review (task sent), failed or not found (task failed with a note, the bank letter upload offered). Lookup down, or no bank list from the driver (the bank is then typed by hand and `bank_code` is null): pending, task to do with the bank letter upload (PDF, JPG or PNG, up to 5 MB; fixed, since bank account requirements carry no rules). A letter puts the account in review and sends the task (a person checks it in M5). "All owners" is built as everyone holding `partners.bank.manage` at the partner (Partner owner and Partner finance), so the email reaches whoever could have made the change, plus the contact email once.

## M4 close review

Findings of the read-only security review before S4.25, each fixed in its own commit.

- Staff could change any partner's brands (`SaveBrand::authorise` and the logo, primary and delete paths) and discard any partner's location import with `partners.partners.manage`. Fixed: staff only on an assisted draft, as for locations (S4.24, PARTNERS §14).
- Module routes of the three panels (partner bank form, uploads, document and agreement downloads, location imports; admin staff downloads; union list upload and payslips) did not carry the "authenticator required" middleware, which Filament adds to its own pages only. Fixed in `SharedPanelSetup::moduleRoutes()`; a test checks every signed-in panel route.
- Public images were served after their row expired (a replaced logo stayed up until the purge) and every logo was cached for a year as immutable, even for a partner that is not live yet. Fixed: 404 after `expires_at`; logos of partners that are not live are cached for `partners.brands.logo_cache_seconds` (3600) only (ADR-041 public images).
- `partners.checks.dojah.base_url` let anyone who can edit settings send the Dojah secret key and the numbers being checked to any host. Fixed: `partners.checks.dojah.environment` (live or sandbox) mapped to Dojah's hosts in code, with a data migration. Termii's `messaging.sms.termii.base_url` has the same shape: Q20.
- A partner could pass the apply form's duplicate and restricted-word checks with one name and then change its trading or legal name on the business details task. Fixed: `SaveBusinessField` re-runs both checks on a name change and sets the flags for the reviewer (never blocks).
- The apply duplicate check named the business (and its state) behind any contact phone, confirmed or not, so a stranger could learn which business holds a number. Fixed: only confirmed contact phones match, and a match by phone alone is shown without a name or state ("This phone is already linked to a business on :brand. We'll ask its owner."); name and CAC matches are unchanged.
- Identity checks could be used to look up other people's numbers (NIN re-run with new numbers, the bank's account name shown for any number, only a per-partner cap). Fixed: one answered NIN check per task (staff reset), owner name fixed after it, `partners.checks.per_user_per_day` (5), flag `checks_not_found` after `partners.checks.not_found_flag_after` (3), account name shown only once verified.
- The public partner application said "You already have an account" or "used by another kind of account", so anyone could learn whether an email belongs to a member, union or staff account (SECURITY.md enumeration rule). Fixed: a taken email gets the same "Check your email and phone" page as a new applicant (phone code works, email code never does, nothing is made) and the address is emailed instead. Left over: a taken email never reaches the duplicate-check page and its email code never reaches "too many tries"; both need many tries against the public-form limit to notice.
<!-- end M4 close review -->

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
| Q20 | `messaging.sms.termii.base_url` (M2) is a free address: an admin who can change it could send the Termii API key and members' phone numbers to another host (the Dojah address had the same problem and is now a live/sandbox choice, M4 close review). Fix it by (a) a host allowlist (Termii's published hosts only), or (b) keeping it free but Owner-only, re-authenticated, with a security email to every owner on change? | (a) host allowlist, in M8 with the messaging work |

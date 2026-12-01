# M3 — Members

**Status:** approved (in advance)
**Goal:** a signed-in person finds their union and branch, proves membership by staff number (matched against the union's uploaded member list by rules the union sets) or by a payslip photo (checked by a person at the union), chooses what we send them, and either gets a member card that works offline or sees why not and what to do next; union admins upload lists, map columns and work an approvals queue; confirmed members add family members, invite co-workers, see their (zero) savings record, and download or delete their data.

**Covers:** MEM-02, MEM-03, MEM-04, MEM-05, MEM-06 (zero figures until M6), MEM-07 (rewards recorded as pending; posted in M6), MEM-08 (marketing choices, download my data, delete my account; the full preferences matrix arrives with messaging in M8), MEM-09, UNI-02, UNI-03, and the M3 parts of UNI-01 (members joined, waiting, matched), CFG-01 (the first real union-level settings and a settings page in the union portal) and PLT-07 (new screens and texts read the brand).
**Target week:** 14 Dec – 18 Dec 2026.
**Assumes:** M2 merged (`24198a7`); ADR-008 (union records, not national ID), ADR-009 and ADR-028 (single database, `OrgScope`, `OrgAccess`), ADR-014 and ADR-023 (CSP-safe Livewire and Filament: native selects, no JavaScript select, no Filament or Livewire file upload, no global search), ADR-026 (devices), ADR-027 (organisation tree), ADR-029 (Alpine image with gd and WebP). New decisions recorded with this plan: ADR-030 (member records and proof), ADR-031 (member lists and matching), ADR-032 (XLSX without a package), ADR-033 (private files and uploads), ADR-034 (offline member card), ADR-035 (family members), ADR-036 (data export and account deletion).

Follow the execution protocol in [README.md](README.md) for every slice. Do the slices in order. Commands are written without a prefix; run each through `scripts/run.sh` ([DEVELOPMENT.md](../DEVELOPMENT.md)), except `git`, `node` inside tests, and `bash scripts/*.sh`.

**Must-have slices:** S3.01–S3.05, S3.07, S3.09–S3.12, S3.14–S3.22. **Can-follow slices:** S3.06 (XLSX lists), S3.08 (union portal settings page; until then platform staff set union values at Admin → Organisations → Settings), S3.13 (union members list and dashboard figures). All stay inside M3.

**Order changes from the outline, with reasons.** Outline item 3 (member list import) is split into upload and processing (S3.04), report and activation (S3.05) and XLSX (S3.06), with private files first (S3.03) because both lists and payslips need them. Item 4 (matching rules) is S3.07, with the union settings page split out (S3.08). Item 6 (joining flow) is split into the proof and consent screens (S3.10) and the result screens (S3.11). Item 7 (approvals) is S3.12, with the members list and dashboard figures split out (S3.13). Item 8 is split into the card (S3.14), the offline card (S3.15) and re-check scheduling (S3.16). Item 12 (Home and Me) moves up to S3.17, before family members, referrals and privacy tools, because those three each add a row to the Me screen it builds. Item 11 (privacy tools) is split into S3.20 and S3.21. Every outline item stays in M3.

## Names used across slices

| Thing | Name |
|---|---|
| Module | `Members` (key `members`, made in S2.12). New code under `modules/Members/src/{Actions,Models,Enums,Data,Http,Jobs,Lists,Matching,Notifications,Panels/Union,Panels/Admin,Policies,Settings,Support,Savings,Events,Listeners}`. Union search lives in Orgs (`Modules\Orgs\Support\UnionSearch`); files live in Core (`Modules\Core\Media`). |
| Member routes (main host, group `member-app`) | `/app/join/union`, `/app/join/prove`, `/app/join/prove/payslip`, `/app/join/consent`, `/app/join/pending`, `/app/join/rejected`, `/app/join/done`, `/app/contact`, `/app/card/offline`, `/app/me/family`, `/app/me/invite`, `/app/me/messages`, `/app/me/data` (and below), `/app/me/confirm`. Public: `/j/{code}` (referral). Route names `members.*` as given in each slice. No route carries personal data: only ulids, referral codes (random) and the union search text. |
| Member middleware | `member.joined` (`Http\Middleware\EnsureJoined`, S3.11: a person with no member record is sent from `/app` to `/app/join/union`), `member.verified` (`Http\Middleware\EnsureVerified`, S3.11: confirmed members only, others 403). Both are appended per route, never to the `member-app` group itself. |
| Standing | `Modules\Members\Enums\MemberStanding`: `None`, `Pending`, `Rejected`, `Verified`, `Lapsed`, `Family` (S3.02, `Family` used from S3.18). Read only through `Modules\Members\Support\MemberAccess::standing(User $user): MemberStanding` and `MemberAccess::member(User $user): ?Member` (memoised on the request). |
| Union portal | Pages and resources from the Members manifest `panels.union`; tenant routes from the new manifest key `routes.union` (S3.03), registered inside Filament's authenticated tenant group, so their names are `filament.union.` plus the name in the file and their URLs `/union/{tenant}/...` (`{tenant}` = organisation ulid). Every resource sets `$isScopedToTenant = false` and no global search; access checks use `OrgAccess::allows($user, $permission, Filament::getTenant())`. |
| Permissions | Platform: `members.settings.manage`, `members.data_requests.manage`. Organisation (`org_permissions` and `permissions`): `members.members.view`, `members.approvals.manage`, `members.lists.manage`, `members.settings.manage`. `RolesSeeder` (additive): Union admin gets all four organisation permissions; Branch admin gets `members.members.view` and `members.approvals.manage`; Compliance gets `members.data_requests.manage`. |
| Settings | `modules/Members/src/Settings/Schema.php`, group per slice, permission `members.settings.manage`. Union-level settings use scopes `['platform', 'union']` and `lockable()`. Keys in each slice. |
| Audit actions | `Modules\Members\Audit\MembersAuditAction` (interface like `OrgsAuditAction`), names `members.<subject>.<verb>`. Audit `before`, `after` and `meta` keys never contain the substrings `code`, `tin`, `pin`, `token`, `secret`, `staff_no`, `ippis` or `setting` (they are masked: `Mask::SENSITIVE_KEY`). Words such as `waiting`, `listing`, `existing` and `rating` contain `tin`: do not use them as keys. Use `status`, `reason`, `method`, `member` (ulid), `list` (ulid), `rows`, `value`, `old`, `new`, `count`. |
| Hashes | Staff numbers: `Hasher::hash(StaffNumber::normalise($value), 'staff_no:'.$unionId)` (one key per union, so the same number in two unions does not link). Phones: `PhoneNumber::hash()` as in M2. |
| Queues | `ProcessMemberList`, `RematchAfterListChange`, `BuildDataExport`, `AnonymiseDeletedAccounts`, re-check jobs on `bulk`; member texts on `messages` through `SmsChannel`. |
| Test helpers (`tests/TestCase.php`) | `joinedMember(string $status = 'verified', ?Organisation $branch = null, array $attributes = []): Member` and `asJoinedMember(string $status = 'verified', ?Organisation $branch = null): Member` (S3.02; the second also signs in through `asMember`), `memberList(Organisation $org, list<array{0: string, 1: string, 2?: ?string, 3?: ?string, 4?: bool}> $rows, string $status = 'active'): MemberList` (S3.05; staff number, surname, first name, branch, retired), `payslipUpload(string $type = 'jpeg', int $width = 1200, int $height = 1600): UploadedFile` (S3.09). |
| Migration dates | `2026_12_14_*` to `2026_12_18_*`, numbered as given in each slice. |
| New icons | Member app sprite: copied from the prototype sprite into `resources/svg/icons/` by the slice that first uses them (the sprite build fails on an unused icon): `building` (S3.01), `camera` (S3.10), `clock` (S3.11), `idcard` (S3.14), `gift`, `share` (S3.19), `bell`, `eye`, `download`, `file` (S3.20). Names passed as props go in `resources/svg/dynamic-icons.txt`. Union portal and admin pages use Filament's Heroicons (`Heroicon::OutlinedDocumentText` for member lists, `OutlinedCheckCircle` approvals, `OutlinedUsers` members, `OutlinedCog6Tooth` settings). |

## Slice list

| ID | Slice | Depends on |
|---|---|---|
| S3.01 | Union and branch picker with typo-tolerant search (`pg_trgm`) | M2 |
| S3.02 | Member records, statuses, standing, member numbers and card numbers | S3.01 |
| S3.03 | Private files (`media`), purge job, union portal tenant routes | S3.02 |
| S3.04 | Member list import I: upload, column mapping, processing into hashed rows (CSV) | S3.03 |
| S3.05 | Member list import II: validation report, activation, replacement and purge, re-upload reminders | S3.04 |
| S3.06 | XLSX member lists with an in-house reader (can-follow) | S3.05 |
| S3.07 | Matching rules engine, verifications, auto-approve, approve and reject actions | S3.05 |
| S3.08 | Union portal settings page (can-follow) | S3.07 |
| S3.09 | Payslip evidence: private upload, re-encoding, consent, retention | S3.07 |
| S3.10 | Joining flow I: prove membership (staff number or payslip) and choose what we send you | S3.09 |
| S3.11 | Joining flow II: union is checking, could not confirm you, you're in, contact us, routing by standing | S3.10 |
| S3.12 | Union approvals queue with bulk actions and reasons | S3.11 |
| S3.13 | Union portal members list and dashboard figures (can-follow) | S3.12 |
| S3.14 | Member card and the Card tab (QR, codes ready to show placeholder) | S3.12 |
| S3.15 | Offline member card in the service worker | S3.14 |
| S3.16 | Re-check scheduling: yearly and on list re-upload, grace period, lapse | S3.15 |
| S3.17 | Home with the savings record (zero figures), and the Me screen | S3.16 |
| S3.18 | Family members (MEM-05) | S3.17 |
| S3.19 | Referrals with rewards recorded as pending | S3.18 |
| S3.20 | Privacy tools I: message choices, confirm it's you, download my data, correction requests, data requests in admin | S3.19 |
| S3.21 | Privacy tools II: delete my account, anonymisation, inactive accounts | S3.20 |
| S3.22 | Milestone close: regression, docs, smoke | S3.21 |

---

## S3.01 Union and branch picker with typo-tolerant search

**Goal:** a signed-in person types part of their union's name, even with a typo, picks it from a short list, then picks their branch; the choice is kept in the session for the proof step. A person whose union is missing can tell us its name. Screen: prototype **Find your union** (`SCREENS.union`). Works without JavaScript.

**Create**
```
modules/Core/database/migrations/2026_12_14_000001_enable_pg_trgm_extension.php
modules/Orgs/src/Support/UnionSearch.php
modules/Members/src/Http/Controllers/Join/UnionController.php        show, choose, branch, missing
modules/Members/src/Support/JoinSession.php                         session key members.join
modules/Members/src/Notifications/UnionSuggested.php
modules/Members/resources/views/join/union.blade.php                layouts.flow
```

**Change**
- `modules/Members/routes/web.php` (inside `member-app`): `GET /app/join/union` (`members.join.union`), `POST /app/join/union` (`members.join.union.choose`), `POST /app/join/branch` (`members.join.branch`), `POST /app/join/union/missing` (`members.join.union_missing`, plus `throttle:public-form`).
- `modules/Members/module.php`: `requires: [Core, Identity, Messaging, Orgs]`, `notifications: ['members.union_suggested']`, help key `members.join.union`.
- `modules/Orgs/src/Settings/Schema.php`: `orgs.union_search.min_similarity` (Integer, 30, 10–90, platform, `orgs.organisations.manage`, group `orgs.union_search`): the `pg_trgm` word similarity, in hundredths, a union name must reach.
- `modules/Members/lang/en/members.php`: the copy below. `ui-copy.md` §9: `members.union.*` rows as built.
- `resources/svg/icons/`: `building` (lead tile of each union option).

**Spec**
- Migration: `DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm')`; `down()` drops it only if nothing else uses it (`DROP EXTENSION IF EXISTS pg_trgm`). No index: unions are a few hundred rows; the search reads them with a sequential scan (record the plan with `EXPLAIN` in PROGRESS.md notes).
- `UnionSearch::search(string $query): Collection<int, Organisation>` — trims; fewer than 2 characters → empty. Unions only (`type = union`), status `active`, `agreement_accepted_at` not null, not deleted, every ancestor usable (`isUsable()`). Match when `word_similarity(?, name) >= t` or `word_similarity(?, coalesce(short_name, ''))  >= t` or `name ILIKE ?` (escaped `%query%`), with `t = setting('orgs.union_search.min_similarity') / 100`, bindings only (`whereRaw` with `?`). Order by the greater similarity, then name. At most `UnionSearch::LIMIT = 8`. Runs with `Organisation::unscoped()` (member pages have `OrgContext::none()` anyway). `branchesOf(Organisation $union): Collection<int, Organisation>` — descendants of type branch, usable, ordered by name; empty when the union has none.
- `UnionSearch::label(Organisation $union): string` for the option meta: `members.union.meta` ":state · :count branches" (`trans_choice`, "1 branch"), or "National · :count branches" (`members.union.national`) when `state` is null. Branch counts come from one grouped query for the listed unions (no N+1).
- `JoinSession`: `get(Request): array{union: ?int, branch: ?int}`, `chooseUnion(Request, Organisation)`, `chooseBranch(Request, Organisation)` (must be in `branchesOf` of the chosen union), `forget(Request)`. Key `members.join`. Ids only.
- `GET /app/join/union`: stepper "Step 2 of 3"; `h1` `members.union.title` "Which union are you in?"; a GET form with `x-ui.search` labelled `members.union.search` "Search for your union" (name `q`, `type="search"`, `autocomplete="off"`) and a visible button `members.union.find` "Find"; results as a POST form: `fieldset` with `legend` (sr) `members.union.results` "Unions that match" and one `x-ui.option` (radio `union`, value = ulid, title = name, meta = label) per result, button `members.union.choose` "This is my union". No results for a query → `x-ui.empty-state` `members.union.none` "We cannot find a union called “:query”. Check the spelling, or tell us about it below." After a union is chosen (session), the page shows it as a selected `x-ui.option` with a link `members.union.change` "Change union" (`?change=1` clears it) and, when it has branches, a POST form with `x-ui.select` `members.union.branch` "Your branch" (native select, ordered by name) and footer button `members.union.continue` "Continue" → `/app/join/prove`. A union with no branches: Continue posts with no branch and the union itself becomes the member's organisation (S3.07).
- "My union is not here" (`members.union.missing` and `members.union.missing_body`): a small POST form with `x-ui.input` `members.union.missing_name` "Union name" (2–150) and `x-ui.select` state (optional, `NigerianStates`), button `members.union.missing_send` "Tell us". `UnionSuggested` (database and mail) goes to every active staff user with `orgs.applications.review`; it holds the union name and state only (never the person). Toast `members.union.missing_thanks` "Thanks. We'll get in touch with them." Limited by `throttle:public-form`.
- `POST /app/join/union`: `union` required, must be a ulid returned by `UnionSearch` rules (eligible union) else the field error `members.union.errors.pick` "Choose your union from the list". `POST /app/join/branch`: `branch` required when the union has branches (`members.union.errors.branch` "Choose your branch"), must be one of `branchesOf`.
- A person who already has a member record that is `pending` or `verified` is redirected to `/app` (S3.02 adds the record; here: `MemberAccess::member($user) === null` passes, see S3.02).
- `data-help="members.join.union"`. No brand name typed.

**Tests**
| File | Cases |
|---|---|
| `modules/Orgs/tests/Feature/UnionSearchTest.php` | "teach" finds "Allied Teachers Union" · a typo ("Teachrs") still finds it · short name match · fewer than 2 characters returns nothing · onboarding, suspended and agreement-not-accepted unions are left out · a union under a suspended federation is left out · councils and branches are never results · at most 8 · ordered by similarity · `branchesOf` lists branches at any depth, not councils, ordered by name · the meta label counts branches in one query (`assertQueryCountBelow(4)`) |
| `modules/Members/tests/Feature/Join/UnionPickerTest.php` | needs a signed-in member (guest → `/sign-in`) · shows title, stepper 2 of 3, search label and help key · GET search lists matches as radios · no match shows the empty state with the query escaped · choosing a union stores its id in `members.join` and shows the branch select · a union ulid that is not eligible gets the field error · choosing a branch of another union is refused · Continue with no branch on a union that has branches shows "Choose your branch" · union without branches continues · change union clears the choice · works as plain form posts (no JavaScript) · response is `no-store` |
| `modules/Members/tests/Feature/Join/UnionMissingTest.php` | sends `UnionSuggested` to reviewers with the name and state, not the member's phone or name · validates the name · sixth post in an hour gets 429 |
| `modules/Core/tests/Feature/PgTrgmTest.php` | the extension exists after migrate (`select extname from pg_extension`) |

**Verify**
```bash
php artisan migrate                                   # pg_trgm enabled
php artisan test --filter='UnionSearch|UnionPicker|UnionMissing|PgTrgm'   # all pass
composer check                                        # green; test count up
```
Browser (local, DemoOrganisationsSeeder): sign in, open `/app/join/union` at 360 px, light and dark, keyboard only; search with and without a typo; choose a union and branch. Compare with the prototype's Find your union.

**Gotchas**
- `pg_trgm` is a trusted extension (PostgreSQL 13+): the database owner can create it. If `CREATE EXTENSION` is refused in an environment, stop and report (do not connect as a superuser from the app).
- `word_similarity(a, b)` is not symmetric: the query text goes first.

**Commit:** `feat(members): union and branch picker with typo-tolerant search [S3.01]`

---

## S3.02 Member records, statuses, standing, member numbers and card numbers

**Goal:** a person who joins has one `members` row with a status; confirmed members get a member number `{brand code}-{state}-{number}` and a random card number, issued once and never rebuilt; every member page can ask a person's standing (ADR-030).

**Create**
```
modules/Members/database/migrations/2026_12_14_000002_create_members_table.php
modules/Members/database/factories/MemberFactory.php
modules/Members/src/Models/Member.php
modules/Members/src/Enums/MemberStatus.php            pending, verified, rejected, lapsed, retired
modules/Members/src/Enums/VerificationMethod.php      list_match, payslip, recheck, manual
modules/Members/src/Enums/MemberStanding.php
modules/Members/src/Support/MemberAccess.php
modules/Members/src/Support/StaffNumber.php           normalise, hash, mask
modules/Members/src/Actions/IssueMemberNumbers.php
modules/Members/src/Audit/MembersAuditAction.php
modules/Members/src/Policies/MemberPolicy.php
modules/Members/src/Settings/Schema.php               the Members settings (later slices add theirs)
```

**Change**
- `modules/Members/module.php`: `permissions` and `org_permissions` from the names table (all six), so `permissions:sync` creates them now.
- `database/seeders/RolesSeeder.php`: the role changes in the names table (additive; running twice changes nothing).
- `modules/Members/module.php`: `settings` (the Schema). `modules/Members/src/Settings/Schema.php`: `members.recheck_months` (Integer, 12, 0–60, `['platform', 'union']`, lockable; 0 = never) and `members.retired_access` (Boolean, true, `['platform', 'union']`, lockable), group `members.membership`.
- `tests/TestCase.php`: `joinedMember()`, `asJoinedMember()` (names table).
- ADR-030. `docs/DATA-MODEL.md` (`members` as built; `employer` and `tags` not built in M3).

**Spec**
- `members`: `id`, `ulid` unique, `user_id` FK users cascade on delete, unique; `organisation_id` FK organisations restrict (the branch, or the union when it has no branches); `union_id` FK organisations restrict (denormalised, the organisation's `union()`); `member_no` varchar(24) nullable unique; `card_no` char(16) nullable unique; `staff_no` text nullable (encrypted cast); `staff_no_hash` char(64) nullable; `surname` varchar(80) nullable (as the person typed it); `status` text not null default `pending` (check); `verified_at` timestamptz nullable; `verified_method` text nullable (check, `VerificationMethod`); `verified_by_user_id` nullable FK users null on delete; `recheck_due_at` timestamptz nullable; `meta` jsonb not null default `{}`; timestamps. Indexes (`union_id`, `status`), (`organisation_id`, `status`), (`recheck_due_at`) where `status in ('verified','retired')`. Partial unique (`union_id`, `staff_no_hash`) where `status in ('verified','retired')`: two confirmed members of one union can never share a staff number. Sequence `member_no_seq` start 100001 (`DB::statement`).
- `Member` (`HasUlids`, `BelongsToOrganisation` on `organisation_id`, route key `ulid`, `$fillable` none: Actions use `forceFill`): `user()`, `organisation()` (unscoped; Identity's `User` gets no relation to Members, so Identity stays free of Members: code finds a member with `MemberAccess::member()` or `Member::query()->where('user_id', …)`), `union()` (unscoped), casts (`staff_no` encrypted, status enum, dates immutable). `isConfirmed(): bool` (verified, or retired when `setting('members.retired_access', $this->organisation)` is true).
- `StaffNumber::normalise(string $raw): string` — removes spaces, `-`, `/`, `.` and `_`, upper-cases; when what is left is all digits, removes leading zeros (`"0012 345"` → `"12345"`, `"PSN-00123"` → `"PSN00123"`). `hash(string $raw, Organisation $union): string` (`Hasher`, purpose `staff_no:{union id}`). `mask(string $raw): string` → first 2 and last 2 characters with `•••` between (`48•••21`, prototype), whole value masked when 4 characters or fewer.
- `MemberAccess::standing(User $user)`: no row → `None`; `pending` → `Pending`; `rejected` → `Rejected`; `verified` → `Verified`; `retired` → `Verified` when `retired_access` allows at the member's organisation, else `Lapsed`; `lapsed` → `Lapsed`. (`Family` is added by S3.18.) The result is kept on the request (`$request->attributes`, key `members.standing`) so a page asks once.
- `IssueMemberNumbers::handle(Member $member): void` — only when `member_no` is null: `member_no = sprintf('%s-%s-%06d', brand('code'), $state, nextval('member_no_seq'))` with `$state` = the organisation's `state`, else the union's, else `NG`; `card_no` = 16 characters from Crockford base32 (`0-9A-HJKMNP-TV-Z`, `random_int`), retried on a unique clash. Never changes either value once set (a brand code change applies to new numbers only, CONFIGURATION §4).
- `MemberPolicy`: `view(User $user, Member $member)` — own row, or `OrgAccess::allows($user, 'members.members.view', $member->organisation)`.
- Scope: `Member` uses `BelongsToOrganisation`; in the union portal a union admin sees members of every branch under the union, a branch admin only theirs.
- Audit names declared (used from S3.05): `members.list.uploaded`, `members.list.activated`, `members.list.discarded`, `members.member.verified`, `members.member.rejected`, `members.member.lapsed`, `members.dependant.added`, `members.dependant.removed`, `members.data_request.created`, `members.data_request.completed`, `members.data_request.refused`, `members.account.deletion_requested`, `members.account.anonymised`.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Unit/StaffNumberTest.php` | spaces, dashes and slashes removed · leading zeros removed only for all-digit values · upper-cased · mask `48•••21` and short values · hash differs between two unions and is stable within one |
| `modules/Members/tests/Feature/MemberRecordTest.php` | one row per user (unique) · status check refuses an unknown value · two verified members of one union with the same staff number hash refused by the database · same hash in two unions allowed · `staff_no` stored encrypted (raw column is not the number) |
| `modules/Members/tests/Feature/IssueMemberNumbersTest.php` | number `{code}-{state}-{6 digits}` from the branch's state, union's state, then `NG` · numbers go up · card number is 16 Crockford characters · issuing again changes nothing · a `brand.code` change gives new members the new prefix and leaves old numbers as issued |
| `modules/Members/tests/Feature/MemberStandingTest.php` | none, pending, rejected, verified, lapsed · retired with `retired_access` on (union level) is Verified, off is Lapsed · asked once per request (query count) |
| `modules/Members/tests/Feature/MemberScopeTest.php` | `assertCannotSeeAcrossScope(Member::class, fn (Organisation $org) => joinedMember('pending', $org))` · policy: own row, union admin with `members.members.view` on a branch below, not another union |
| `modules/Members/tests/Feature/MembersPermissionsTest.php` | permissions synced; Union admin, Branch admin and Compliance get their permissions; seeding twice changes nothing; organisation roles can hold the four `org_permissions` |

**Verify**
```bash
php artisan migrate                       # members, member_no_seq
php artisan platform:sync                 # members permissions and settings
php artisan db:seed --class=RolesSeeder   # twice: no change the second time
php artisan test --filter='StaffNumber|MemberRecord|IssueMemberNumbers|MemberStanding|MemberScope|MembersPermissions'   # all pass
composer check                            # green
```

**Gotchas:** `nextval` through `DB::selectOne('select nextval(?) as n', ['member_no_seq'])` (bindings, no `DB::raw`). Read `brand('code')` at issue time, never cache it on the model.

**Commit:** `feat(members): member records, standing, member and card numbers [S3.02]`

---

## S3.03 Private files, purge job and union portal tenant routes

**Goal:** uploaded files are stored on the private disk with an owner, a purpose and an expiry, served only after a policy check through short-lived signed URLs, and deleted by a daily job; union portal modules can add plain routes (for native multipart uploads) inside the tenant (ADR-033).

**Create**
```
modules/Core/database/migrations/2026_12_14_000003_create_media_table.php
modules/Core/src/Media/Media.php                       model
modules/Core/src/Media/MediaPurpose.php                interface of purpose constants (payslip, member_list, data_export)
modules/Core/src/Media/StorePrivateFile.php            action
modules/Core/src/Media/PrivateFileResponse.php         streams a file with safe headers
modules/Core/src/Media/PurgeExpiredMedia.php           job, daily
```

**Change**
- `app/Support/Modules/ManifestValidator.php`: `ROUTE_GROUPS` adds `union`. `app/Providers/ModulesServiceProvider.php` does not load `union` route files; `UnionPanelProvider` does: `->authenticatedTenantRoutes(fn () => self::moduleRoutes('union'))`, a new `SharedPanelSetup::moduleRoutes(string $group): void` that `require`s each enabled module's file (wrapped in `EnsureModuleEnabled` for that module).
- `modules/Core/module.php`: `schedule` adds `PurgeExpiredMedia` daily at 02:10 Africa/Lagos.
- `modules/Core/tests/Unit/ManifestValidatorTest.php`: add a case for the `union` route group.
- ADR-033. `docs/DATA-MODEL.md` (`media` as built), `docs/ARCHITECTURE.md` §3 (`routes.union`) and §11 (files as built), `docs/SECURITY.md` §4 (file uploads as built).

**Spec**
- `media`: `id`, `ulid` unique, `disk` varchar(40), `path` text, `mime` varchar(100), `size` bigint, `width` integer nullable, `height` integer nullable, `variants` jsonb default `{}`, `purpose` varchar(40), `owner_type` varchar(100) nullable, `owner_id` bigint nullable, `visibility` text default `private` (check private, public), `expires_at` timestamptz nullable, timestamps. Indexes (`owner_type`, `owner_id`), (`expires_at`) where `expires_at is not null`. Not organisation-scoped (rows are reached only through their owner).
- `StorePrivateFile::handle(string $contents, string $mime, string $extension, string $purpose, ?Model $owner = null, ?CarbonImmutable $expiresAt = null, ?int $width = null, ?int $height = null): Media` — path `{purpose}/{Y}/{m}/{ulid}.{extension}` on disk `local` (`storage/app/private`; `Media::PRIVATE_DISK`); the uploaded file name is never used; writes the file, then the row (deletes the file if the insert fails).
- `Media` has `contents(): string`, `deleteFile(): void` and `expireAt(CarbonImmutable $at): void` (sets `expires_at` only when the new time is sooner or none is set). `Media` makes no URLs: the route that serves a file makes its signed, short-lived URL (`URL::temporarySignedRoute`), because the policy belongs to the file's owner.
- `PrivateFileResponse::make(Media $media, string $downloadName, bool $inline): StreamedResponse` — headers `Content-Type` = stored mime, `Content-Disposition` inline or attachment with the given ASCII name, `Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; img-src 'self'; sandbox` (so an HTML or SVG file could not run even if one slipped in).
- `PurgeExpiredMedia` (queue `bulk`, `onOneServer`): `chunkById(500)` over rows with `expires_at <= now`; deletes the file (a missing file is fine) then the row; one log line `media.purged` with counts per purpose only (SECURITY §6). Foreign keys that point at `media` are `null on delete` (later slices), so owners keep their rows.
- Union routes: a module's `routes/union.php` is loaded inside the union panel's authenticated tenant group: panel middleware (CSRF, security headers, `SetLocale`), `Authenticate`, the tenant middleware (`ApplyTenantOrgContext`, `EnsureUnionAgreementAccepted`). A request for another union's ulid is 404 (Filament tenancy), as for pages.

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Feature/Media/StorePrivateFileTest.php` | stores under `{purpose}/Y/m/{ulid}.ext` on the private disk (`Storage::fake('local')`), never the client file name · row has owner, purpose, size, mime, expiry · public disk untouched |
| `modules/Core/tests/Feature/Media/PrivateFileResponseTest.php` | no-store, nosniff, sandbox CSP, attachment name · inline mode |
| `modules/Core/tests/Feature/Media/PurgeExpiredMediaTest.php` | deletes expired files and rows, keeps unexpired and null expiry · missing file does not fail · log line has counts per purpose and no paths |
| `tests/Feature/Union/UnionRoutesTest.php` | `SharedPanelSetup::moduleRoutes('union')` requires the `routes/union.php` of each enabled module that declares one and skips disabled modules (a fixture registry from `tests/Fixtures/modules/union-routes`, called inside a plain `Route::group` in the test, then `Route::getRoutes()` checked) · the union panel's route list holds no module route yet (none declared until S3.04). The HTTP behaviour of a real tenant route (tenant admin allowed, guest to `/union/login`, another union's ulid 404, no CSRF 419, disabled module 404) is tested with the first real route in S3.04 (`UploadMemberListTest`). |

**Verify**
```bash
php artisan migrate                        # media created
php artisan test --filter='Media|UnionRoutes|ManifestValidator'   # all pass
php artisan schedule:list                  # PurgeExpiredMedia daily 02:10
composer check                             # green
```

**Gotchas:** Filament registers panel routes once at boot, so a test cannot add a module route afterwards through the panel; test the loader directly as above.

**Commit:** `feat(core): private files with expiry and purge, union portal tenant routes [S3.03]`

---

## S3.04 Member list import I: upload, column mapping, processing (CSV)

**Goal:** a union admin uploads a CSV member list in the union portal with a plain form (no JavaScript, CSP-safe), maps its columns to staff number, surname and the optional fields, and the list is processed in the background into rows that hold a hashed staff number, normalised names and an encrypted copy of the original row (UNI-03, ADR-031). Screens: prototype union portal nav "Member lists" (`deskShell('union')`); no prototype screen for the pages themselves: built from Filament tables and forms.

**Create**
```
modules/Members/database/migrations/2026_12_15_000001_create_member_lists_table.php
modules/Members/database/migrations/2026_12_15_000002_create_member_list_rows_table.php
modules/Members/database/factories/MemberListFactory.php
modules/Members/src/Models/MemberList.php
modules/Members/src/Models/MemberListRow.php
modules/Members/src/Enums/MemberListStatus.php        uploaded, processing, ready, failed, active, replaced, discarded
modules/Members/src/Enums/ListField.php               staff_no, surname, first_name, branch, status
modules/Members/src/Lists/ListReader.php              interface
modules/Members/src/Lists/CsvReader.php
modules/Members/src/Lists/ListFormat.php              enum csv (xlsx in S3.06), fromMime()
modules/Members/src/Lists/ColumnGuesser.php
modules/Members/src/Lists/ListMapping.php             readonly
modules/Members/src/Support/PersonName.php            normalise, matches
modules/Members/src/Actions/UploadMemberList.php
modules/Members/src/Actions/MapMemberList.php
modules/Members/src/Jobs/ProcessMemberList.php
modules/Members/src/Notifications/MemberListProcessed.php
modules/Members/src/Http/Controllers/Union/MemberListUploadController.php
modules/Members/routes/union.php
modules/Members/src/Panels/Union/Resources/MemberListResource.php
modules/Members/src/Panels/Union/Resources/MemberListResource/Pages/{ListMemberLists,UploadMemberList,MapMemberList}.php
modules/Members/resources/views/panels/union/upload-list.blade.php
modules/Members/src/Policies/MemberListPolicy.php
```

**Change**
- `modules/Members/module.php`: `routes.union`, `panels.union: [MemberListResource]`, notifications `members.list.processed`, help keys `members.union.lists`, `members.union.lists.upload`, `members.union.lists.map`.
- Settings (group `members.lists`, platform): `members.lists.max_upload_mb` (Integer, 10, 1–50), `members.lists.max_rows` (Integer, 200000, 1000–1000000).

**Spec**
- `member_lists`: `id`, `ulid` unique, `organisation_id` FK organisations restrict, `uploaded_by` nullable FK users null on delete, `media_id` nullable FK media null on delete, `file_name` varchar(150) (the client file name, shown to the union only; trimmed, control characters removed), `format` text (check csv, xlsx), `has_header` boolean default true, `mapping` jsonb nullable, `row_count` integer default 0, `valid_count` integer default 0, `error_count` integer default 0, `errors` jsonb default `[]` (at most 50 items `{row, problem}`; `problem` is a `ListProblem` value, never a cell value), `matched` integer nullable, `unmatched` integer nullable, `status` text default `uploaded` (check), `effective_at` nullable, `processed_at` nullable, `reminded_at` nullable, `failure` text nullable (a `ListProblem` value), timestamps. Index (`organisation_id`, `status`); partial unique (`organisation_id`) where `status = 'active'`.
- `member_list_rows`: `id`, `member_list_id` FK member_lists cascade, `organisation_id` FK organisations restrict (copy of the list's, for `OrgScope`), `row_number` integer, `staff_no_hash` char(64), `surname_norm` varchar(80), `first_name_norm` varchar(120) nullable, `branch_ref` varchar(120) nullable (normalised), `retired` boolean default false, `raw` text (encrypted array cast: the mapped cells as the union typed them), timestamps. Indexes (`member_list_id`, `staff_no_hash`), (`organisation_id`). No plain staff number anywhere.
- Both models use `BelongsToOrganisation`.
- `PersonName::normalise(string $name): string` — `Transliterator::create('Any-Latin; Latin-ASCII; Lower()')`, keeps `a-z`, single spaces and single hyphens, trims (`"Ọlábísí  Adé-Ògún"` → `"olabisi ade-ogun"`). `PersonName::matches(string $a, string $b, bool $close): bool` — normalised equal; with `$close` also true when one name's space- or hyphen-separated parts include the whole other name (`obi` and `obi-nwosu`), or when both are 5 characters or more and `levenshtein` is 1.
- `CsvReader implements ListReader`: `preview(string $path, int $rows = 5): array{headers: list<string>, rows: list<list<string>>}`, `rows(string $path): Generator<int, list<string>>` (key = 1-based row number in the file). Strips a UTF-8 BOM; detects the delimiter from the first line (comma, semicolon or tab, most frequent); a line that is not valid UTF-8 is converted from Windows-1252; at most 50 columns and 200 characters a cell (longer is cut); blank lines skipped. Uses `SplFileObject` (streams; never loads the file into memory).
- `ColumnGuesser::guess(list<string> $headers): array<string, ?int>` — `staff_no` from "staff no", "staff number", "ippis", "psn", "employee no", "file no"; `surname` from "surname", "last name", "family name"; `first_name` from "first name", "other names", "given name", "forenames"; `branch` from "branch", "station", "location", "lga"; `status` from "status", "category". Case and punctuation ignored. A header can be guessed once.
- Upload page (`UploadMemberList`, Filament page `members/lists/upload`, needs `members.lists.manage` at the tenant): a Blade view with a native form `method="post" enctype="multipart/form-data"` to `filament.union.members.lists.upload`: `@csrf`, a labelled file input (`accept=".csv,text/csv"`; S3.06 adds `.xlsx`), checkbox `members.lists.has_header` "The first row has column names" (checked), button `members.lists.upload_button` "Upload list", hint `members.lists.upload_hint` "A CSV file with one row per member and at least a staff number and a surname. Up to :mb MB." Errors from the session shown in `x-ui.error-summary` style inside the panel (Filament section with the error list) and next to the field.
- `POST /union/{tenant}/member-lists` (`members.lists.upload` in `routes/union.php`, `throttle:web`): `file` required, `file`, max `members.lists.max_upload_mb` × 1024 KB, MIME sniffed with `finfo` as `text/plain` or `text/csv` (S3.06 adds the XLSX type); `MemberListUploadController@store` → `UploadMemberList::handle(User $actor, Organisation $org, UploadedFile $file, bool $hasHeader): MemberList`: `OrgAccess::allows($actor, 'members.lists.manage', $org)`; `StorePrivateFile` (purpose `member_list`, owner the list, no expiry yet); row status `uploaded`; audit `members.list.uploaded` (meta `list` ulid, `format`). Redirects to `MapMemberList`.
- `MapMemberList` (resource page `{record}/map`): shows the first 5 rows in a table (cells escaped) and a Filament form with one native `Select` per `ListField` (options = the file's headers, or "Column 1", "Column 2"… with no header row), prefilled by `ColumnGuesser`; staff number and surname required; the same column cannot be used twice (`members.lists.errors.same_column` "Each column can be used once"); a text input `retired_value` (default "retired") shown in the help text of the status select: rows whose status cell equals it (ignoring case) are marked retired. Action **Process list** → `MapMemberList::handle(User $actor, MemberList $list, ListMapping $mapping): void` (status must be `uploaded`; saves `mapping`; status `processing`; dispatches `ProcessMemberList`).
- `ProcessMemberList` (queue `bulk`, `ShouldBeUnique` on the list id, `tries = 1`, `timeout = 900`): streams rows from the reader for the stored format; per row: staff number `StaffNumber::normalise`, required, at most 30 characters of `A-Z0-9` (problems `staff_no_missing`, `staff_no_invalid`); surname required, at most 80 (`surname_missing`); a staff number seen earlier in the file (`staff_no_duplicate`: the first row is kept). Valid rows are inserted 500 at a time with the query builder (`raw` encrypted with `Crypt::encryptString(json_encode(...))`, because bulk inserts skip casts). More rows than `members.lists.max_rows` → status `failed`, `failure = too_many_rows`, rows deleted. A reader error → `failed`, `failure = unreadable`. Otherwise status `ready`, counts and the first 50 problems saved, `processed_at`, and the file's media `expires_at = processed_at + members.lists.file_keep_days` (S3.05 adds the setting; until then 30 days). `MemberListProcessed` (database and mail) to the uploader: "Your member list is ready to check" or "We could not read your member list".
- `ListMemberLists` (Filament table, `members.lists.manage`): file name, uploaded by (name), uploaded date, rows, status badge, newest first; header action **Upload a member list** (link to the upload page). Nav label `members.union.nav.lists` "Member lists", icon `Heroicon::OutlinedDocumentText`.
- `MemberListPolicy`: `manage(User $user, MemberList $list)` = `OrgAccess::allows($user, 'members.lists.manage', $list->organisation)`.
- Security: the file is never public; cell values never go to logs, audit or `errors`; rows are reachable only through the scoped model; a Branch admin (no `members.lists.manage`) gets 403 on every list page and route.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Unit/PersonNameTest.php` | tone marks and case removed · double spaces · exact match · close: hyphen part, one letter different at 5+ characters, not at 4 · not close when strict |
| `modules/Members/tests/Unit/CsvReaderTest.php` | comma, semicolon and tab files · BOM stripped · Windows-1252 converted · blank lines skipped · long cells cut · preview headers and 5 rows · row numbers |
| `modules/Members/tests/Unit/ColumnGuesserTest.php` | common header names guessed · each header used once · unknown headers give null |
| `modules/Members/tests/Feature/Lists/UploadMemberListTest.php` | union admin uploads a CSV through the form route: private media stored, list `uploaded`, audited, redirected to mapping · too large refused with the size message · an image renamed `.csv` refused by sniffing · Branch admin 403 · guest goes to `/union/login` · another union's tenant 404 · no CSRF 419 |
| `modules/Members/tests/Feature/Lists/MapMemberListTest.php` | guesses shown · staff number and surname required · same column twice refused · Process list dispatches the job (`Queue::fake`) · a list already processing cannot be mapped again |
| `modules/Members/tests/Feature/Lists/ProcessMemberListTest.php` | rows stored with the staff number hash for the union, normalised names, encrypted raw, no plain staff number in any column · missing and invalid staff numbers and surnames counted with row numbers and no cell values in `errors` · duplicates keep the first · retired value marks rows · too many rows fails and stores none · unreadable file fails · uploader notified · media expiry set · 1,200 rows inserted in 3 batches |
| `modules/Members/tests/Feature/Lists/MemberListScopeTest.php` | `assertCannotSeeAcrossScope` for `MemberList` and `MemberListRow` · list table query count below 10 with 20 lists |

**Verify**
```bash
php artisan migrate                                  # member_lists, member_list_rows
php artisan route:list --name=filament.union.members # the upload route under /union/{tenant}
php artisan test --filter='PersonName|CsvReader|ColumnGuesser|MemberList'   # all pass
composer check                                       # green
```
Browser sweep under the CSP (headless Chrome, as in S1.11 notes): upload page, a CSV with headers, mapping with native selects, Process list, the list table at 1280 and 360 px, light and dark; no console errors. Record it.

**Gotchas**
- `Transliterator` needs intl with full ICU data (present in both environments and the Alpine image, ADR-029).
- Livewire is not involved in the upload: a Filament page renders the form, a controller receives it. Do not use `FileUpload` or `WithFileUploads` (ADR-023, ADR-033).

**Commit:** `feat(members): member list upload, column mapping and processing into hashed rows [S3.04]`

---

## S3.05 Member list import II: report, activation, replacement and re-upload reminders

**Goal:** after processing, the union admin sees a validation report and chooses to use or discard the list; using it replaces the organisation's previous list (whose rows are purged at once), re-matches people waiting for that list, and shows how many people on the list have joined; the platform reminds the union to upload a fresh list on a schedule (UNI-03, SECURITY §6).

**Create**
```
modules/Members/src/Enums/ListProblem.php              staff_no_missing, staff_no_invalid, staff_no_duplicate, surname_missing, too_many_rows, unreadable
modules/Members/src/Actions/ActivateMemberList.php
modules/Members/src/Actions/DiscardMemberList.php
modules/Members/src/Actions/CountListMatches.php
modules/Members/src/Jobs/RematchAfterListChange.php     (S3.07 fills the re-match; here it counts)
modules/Members/src/Jobs/RemindListReupload.php
modules/Members/src/Notifications/MemberListReuploadDue.php
modules/Members/src/Panels/Union/Resources/MemberListResource/Pages/ViewMemberList.php
modules/Members/resources/views/panels/union/list-report.blade.php
```

**Change**
- `modules/Members/module.php`: schedule `RemindListReupload` daily 07:40 Africa/Lagos; notifications `members.list.reupload_due`; help key `members.union.lists.report`.
- Settings: `members.lists.file_keep_days` (Integer, 30, 1–90, platform), `members.lists.reupload_months` (Integer, 6, 0–24, `['platform', 'union']`, lockable; 0 = no reminders).
- `tests/TestCase.php`: `memberList()` (names table).
- `docs/SECURITY.md` §6 (member lists as built), `docs/DATA-MODEL.md` (`member_lists`, `member_list_rows` as built).

**Spec**
- `ViewMemberList` (`{record}`): report as a Filament infolist: file name, uploaded by and when, rows read, rows ready, problems (count), and a table of up to 50 problems "Row :row: :problem" (`members.lists.problems.*`: "No staff number", "The staff number has characters we cannot use", "This staff number is on an earlier row", "No surname"). Status `failed` shows `members.lists.failed.*` ("The file has more than :max rows. Split it and upload each part." / "We could not read this file. Save it as CSV (UTF-8) and try again."). Status `ready` shows the actions **Use this list** (confirmation: "Use this list for :org? It replaces the list you uploaded on :date. People waiting for your list are checked again.", or without the second sentence when there is no list) and **Discard** (confirmation). Status `active` shows `matched`/`unmatched`: "`:matched` of the `:rows` people on this list have joined" (`members.lists.matched`).
- `ActivateMemberList::handle(User $actor, MemberList $list): void` — `members.lists.manage`; status must be `ready` (`LogicException` otherwise); in one transaction with `lockForUpdate` on the organisation's lists: the current `active` list (if any) → `replaced`, its rows deleted (`chunkById` delete, 1,000 at a time) and its media `expires_at = now()` when not already sooner; this list → `active`, `effective_at = now()`; audit `members.list.activated` (meta `list` ulid, `rows`, `old` = replaced list ulid or null). After commit dispatches `RematchAfterListChange($list->id)`.
- `DiscardMemberList::handle(User $actor, MemberList $list): void` — statuses `ready` or `failed` only; rows deleted; media `expires_at = now()`; status `discarded`; audit `members.list.discarded`.
- `CountListMatches::handle(MemberList $list): void` — `matched` = number of distinct `staff_no_hash` values in the list's rows that belong to a member of the same union with status verified or retired, in one query; `unmatched = valid_count - matched`.
- `RematchAfterListChange` (queue `bulk`, unique per list): in S3.05 it only runs `CountListMatches`; S3.07 adds the re-match of waiting members and S3.16 the re-check of confirmed ones, each before the count.
- Matching reads only `active` lists (S3.07). At most one active list per organisation (database partial unique index).
- `RemindListReupload`: for each `active` list where `reupload_months` (read at the list's organisation) is not 0 and `effective_at` and `reminded_at` (when set) are both older than that many months: `MemberListReuploadDue` (mail and database: "Time to upload a fresh member list for :org. Your current list is from :date.") to each active union user with an `org_user` row at the list's organisation or an ancestor for whom `OrgAccess::allows(..., 'members.lists.manage', $org)`; then `reminded_at = now()`. Users are found with one query per list plus the permission check (at most 20 lists a run are expected; chunk anyway).
- "Schedule re-uploads" in UNI-03 is met by this reminder: the platform cannot fetch lists from union systems (no integration exists), so a person uploads the new file.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Lists/MemberListReportTest.php` | report shows counts and problem rows without cell values · failed lists show the right message · Use this list and Discard only on ready lists · query count below 12 |
| `modules/Members/tests/Feature/Lists/ActivateMemberListTest.php` | activates and audits · replaces the old list: old rows deleted, old file set to expire now, old status `replaced` · a second active list for the organisation is impossible (database) · a list for a council and one for its union can both be active · not ready refused · Branch admin refused · dispatches `RematchAfterListChange` after commit |
| `modules/Members/tests/Feature/Lists/DiscardMemberListTest.php` | rows deleted, file expires, status discarded, audited · an active list cannot be discarded |
| `modules/Members/tests/Feature/Lists/CountListMatchesTest.php` | counts verified and retired members of the same union only, once per staff number · another union's member with the same number does not count |
| `modules/Members/tests/Feature/Lists/RemindListReuploadTest.php` | reminds after `reupload_months` and not before · once per period · 0 turns it off at the union · only people with `members.lists.manage` there are told · a council admin is told for a council list, not a sibling council's |

**Verify**
```bash
php artisan test --filter='MemberList|ListMatches|RemindListReupload'   # all pass
php artisan schedule:list                                               # RemindListReupload daily 07:40
composer check                                                          # green
```
Browser sweep: report, Use this list confirmation modal, Discard, under the CSP at 360 px. Record it.

**Commit:** `feat(members): member list report, activation with replacement and purge, re-upload reminders [S3.05]`

---

## S3.06 XLSX member lists with an in-house reader (can-follow)

**Goal:** unions can upload the Excel file they already have (UNI-03 says CSV or XLSX). No spreadsheet package is on the allowlist (AGENTS.md §4), so a small reader reads the first sheet of an `.xlsx` file with PHP's own `zip` and `XMLReader` (ADR-032).

**Create**
```
modules/Members/src/Lists/XlsxReader.php
modules/Members/src/Lists/UnreadableList.php           exception with a ListProblem
modules/Members/tests/Fixtures/lists/{members.xlsx,inline-strings.xlsx,two-sheets.xlsx,numbers.xlsx,bomb.xlsx,not-a-zip.xlsx}
```

**Change**
- `ListFormat`: case `Xlsx` (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`, and `application/zip` when the zip holds `xl/workbook.xml`).
- Upload route and page: accept `.xlsx`; hint `members.lists.upload_hint` becomes "A CSV or Excel (.xlsx) file…".
- `composer.json`: `"ext-zip": "*"` and `"ext-xmlreader": "*"` in `require` (platform requirements, not packages). `Dockerfile`: `install-php-extensions` adds `zip` (no change if the base image has it). `.github/workflows/ci.yml` `image` job: also checks `php -m` lists `zip` and `xmlreader`. `scripts/doctor.sh`: checks both extensions.
- ADR-032.

**Spec**
- `XlsxReader implements ListReader`. Opens with `ZipArchive::open($path, ZipArchive::RDONLY)`; not a zip → `UnreadableList(unreadable)`. Refuses (`unreadable`) when: more than 200 entries, any entry's uncompressed size over 100 MB, or the sum over 200 MB (zip bomb limits, from `statIndex`). Reads `xl/workbook.xml` for the first sheet's relationship id, `xl/_rels/workbook.xml.rels` for its path, `xl/sharedStrings.xml` (when present) into a list of strings (rich text runs joined), then streams the sheet with `XMLReader` (`LIBXML_NONET`, no `LIBXML_NOENT`, no DTD loading: a `<!DOCTYPE` node → `unreadable`). Cells: `t="s"` shared string, `t="inlineStr"` inline string, `t="str"` and `t="b"` as text, numbers as written in `<v>` (integers without `.0`; `1.2345E+5` expanded to digits when it is a whole number), dates are left as their number (no date column is mapped). Cell references (`B7`) place values in the right column; missing cells are empty strings. Formulas: the cached `<v>` value is used, the formula is never evaluated. Rows key = the row's `r` attribute. Same column and cell limits as `CsvReader`.
- `preview()` reads the first 6 rows only and stops.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Unit/XlsxReaderTest.php` | shared strings and inline strings · empty cells keep column positions · numbers without `.0` and scientific notation expanded · only the first sheet read · preview stops early · a DOCTYPE in a sheet is refused · too many entries, a large entry and a total over the limit refused · a file that is not a zip refused · long cells cut |
| `modules/Members/tests/Feature/Lists/UploadXlsxListTest.php` | an `.xlsx` uploaded, mapped and processed end to end · a CSV renamed `.xlsx` is read by its sniffed type or refused |

Fixtures are made once with a script outside the repo (or by hand in a spreadsheet program) and committed; `bomb.xlsx` is a small zip whose entry declares a huge size (made with `ZipArchive` and a long run of zeros).

**Verify**
```bash
php -m | grep -E '^(zip|xmlreader)$'          # both listed
php artisan test --filter='Xlsx'              # all pass
composer check                                # green
```

**Commit:** `feat(members): read XLSX member lists without a package [S3.06]`

---

## S3.07 Matching rules engine, verifications, auto-approve, approve and reject

**Goal:** when a person sends their staff number and surname, rules set per union decide: approve at once, send to the union's approvals queue, or reject (MEM-02, MEM-03); every attempt and decision is a `member_verifications` row; approvals issue the member and card numbers and text the person.

**Create**
```
modules/Members/database/migrations/2026_12_16_000001_create_member_verifications_table.php
modules/Members/database/factories/MemberVerificationFactory.php
modules/Members/src/Models/MemberVerification.php
modules/Members/src/Enums/VerificationResult.php       approved, review, rejected, withdrawn
modules/Members/src/Enums/MatchReason.php              matched, surname_close, surname_mismatch, first_name_mismatch, branch_mismatch, not_on_list, no_list, staff_no_in_use, retired_on_list, payslip, recheck_due, not_on_new_list
modules/Members/src/Enums/RejectReason.php             no_match, not_on_list, details_mismatch, payslip_unclear, not_member, recheck_expired
modules/Members/src/Enums/MatchOutcome.php             approve, review, reject
modules/Members/src/Matching/MatchRules.php            readonly, from settings at an organisation
modules/Members/src/Matching/MatchInput.php            readonly
modules/Members/src/Matching/MatchResult.php           readonly
modules/Members/src/Matching/MemberMatcher.php
modules/Members/src/Data/StaffNumberProof.php          readonly
modules/Members/src/Actions/SubmitStaffNumber.php
modules/Members/src/Actions/ApproveMember.php
modules/Members/src/Actions/RejectMember.php
modules/Members/src/Exceptions/ProofRefused.php        reason: too_many_tries, union_not_open, already_confirmed, staff_no_in_use
modules/Members/src/Events/MemberVerified.php
modules/Members/src/Events/MemberRejected.php
modules/Members/src/Notifications/MemberVerifiedNotice.php
modules/Members/src/Notifications/MemberRejectedNotice.php
```

**Change**
- `RematchAfterListChange`: before counting, re-runs `MemberMatcher` for members of the list's tree whose open verification (`result = review`) has reason `not_on_list` or `no_list`; an `approve` outcome calls `ApproveMember` as `'system'`.
- `modules/Members/module.php`: events `MemberVerified => []`, `MemberRejected => []` (listeners come in S3.19); notifications `members.verified`, `members.rejected`.
- Settings (group `members.matching`, scopes `['platform', 'union']`, lockable): `members.verification.auto_approve` (Select `list_match`, `never`; default `list_match`), `members.matching.fields` (MultiSelect `surname`, `first_name`, `branch`; default `['surname']`; the staff number is always matched), `members.matching.surname` (Select `exact`, `close`; default `exact`), `members.matching.on_mismatch` (Select `review`, `reject`; default `review`), `members.matching.not_on_list` (Select `review`, `reject`; default `review`). Platform only: `members.verification.attempts_per_day` (Integer, 5, 1–20).
- `docs/CONFIGURATION.md` §7 (member verification as built) and §14 (the new keys).

**Spec**
- `member_verifications`: `id`, `ulid` unique, `member_id` FK members cascade, `organisation_id` FK organisations restrict (the member's organisation when sent), `method` text (check `VerificationMethod`), `result` text (check), `reason` text nullable (check: `MatchReason` and `RejectReason` values), `member_list_row_id` nullable FK member_list_rows null on delete, `evidence_media_id` nullable FK media null on delete (S3.09), `reviewer_id` nullable FK users null on delete, `note` varchar(500) nullable, `decided_at` timestamptz nullable, timestamps. Indexes (`organisation_id`, `result`, `created_at`), (`member_id`, `created_at`). `BelongsToOrganisation`. At most one open (`review`) row per member: partial unique (`member_id`) where `result = 'review'`.
- `MatchRules::at(Organisation $org): self` reads the five settings at the member's organisation.
- `MemberMatcher::match(MatchInput $input, MatchRules $rules): MatchResult` (no writes). `MatchInput`: union, organisation (branch chain), `staffNoHash`, surname, first name, member id. Steps, in order, each a rule a test can check:
  1. Another member of the same union, not this one, with status verified, retired or pending and the same `staff_no_hash` → `review`, `staff_no_in_use` (never approved automatically).
  2. Active lists = the `active` lists of the organisation and each ancestor up to the union; none → `review`, `no_list`.
  3. The nearest list (organisation first, then upwards) holding a row with the hash gives the row; no row in any → `not_on_list` with outcome from `members.matching.not_on_list`.
  4. Surname: `PersonName::matches($row->surname_norm, $input->surname, close: rules.surname === 'close')`; not exact but close-matching under `close` → reason `surname_close` (approve); not matching → `surname_mismatch`, outcome from `on_mismatch`. When `exact` and the names would be close, the reason is still `surname_close` with outcome `review` (so the union sees "Surname spelt “…” on list").
  5. `first_name` in fields: row and input both have one and they do not match (close rule as surname) → `first_name_mismatch`, outcome `on_mismatch`.
  6. `branch` in fields: row `branch_ref` set and not equal to the normalised name or short name of the member's branch → `branch_mismatch`, outcome `review`.
  7. Row `retired` → `retired_on_list`: approve as retired when `members.retired_access` is on at the organisation, else `review`.
  8. Otherwise `matched` → `approve` when `auto_approve = list_match`, else `review`.
- `SubmitStaffNumber::handle(User $user, StaffNumberProof $proof): MemberVerification` — `$proof`: union, branch (nullable), staff number, first name, surname. Refusals (`ProofRefused`): more than `attempts_per_day` submissions (staff number and payslip together) by this user in the Lagos day (`Cache` counter `members:proof:{user ulid}:{Y-m-d}`, 2 days) → `too_many_tries`; the union not eligible (S3.01 rules) → `union_not_open`; the user's member already `verified` or `retired` → `already_confirmed`. In one transaction: creates or updates the member (`organisation_id` = branch or union, `union_id`, `staff_no`, `staff_no_hash`, `surname`; status `pending`), sets `users.name` to "first surname" (trimmed, at most 120); marks any open verification `withdrawn`; runs the matcher; writes the verification (`method list_match`, result `approved`/`review`/`rejected`, reason, row id); for `approve` calls `ApproveMember` (actor `'system'`); for `reject` calls `RejectMember` with `RejectReason::NoMatch` (actor `'system'`). Returns the verification.
- `ApproveMember::handle(User|string $actor, MemberVerification $verification, ?string $note = null, bool $asRetired = false): Member` — a `User` actor needs `OrgAccess::allows($actor, 'members.approvals.manage', $verification->organisation)`; the verification must be `review` (or the one just written by `SubmitStaffNumber` / re-check as `'system'`); refuses `staff_no_in_use` when another confirmed member of the union has the hash (`ProofRefused`; the database index would also refuse). Then: member status `verified` (or `retired` when `$asRetired` or the reason is `retired_on_list`), `verified_at`, `verified_method` (the verification's method), `verified_by_user_id` (user actor or null), `recheck_due_at = verified_at + recheck_months` (null when 0); `IssueMemberNumbers`; verification `approved`, `reviewer_id`, `decided_at`, `note`; evidence media `expires_at` (S3.09); audit `members.member.verified` (subject member, meta `method`, `reason`); after commit `MemberVerified(memberId)` and `MemberVerifiedNotice`.
- `RejectMember::handle(User|string $actor, MemberVerification $verification, RejectReason $reason, ?string $note = null): Member` — same authorisation; member status `rejected`; verification `rejected` with the reason; audit `members.member.rejected` (meta `reason`); after commit `MemberRejected` and `MemberRejectedNotice`.
- `MemberVerifiedNotice` (database and `SmsChannel`, queue `messages`, category account): `members.sms.verified` ":brand: :union confirmed you. Your member card is ready in the app." `MemberRejectedNotice`: `members.sms.rejected` ":brand: your union could not confirm you yet. Open the app to see why and what you can do." Both under 160 characters with a 12-letter brand and a 40-letter union name; no link.
- What the person is told: automatic outcomes never say whether the staff number exists on the list (that would let someone test numbers): an automatic reject shows `RejectReason::NoMatch` ("your details do not match your union's member list"). Reasons chosen by a union admin are shown as chosen (S3.11).

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Unit/MemberMatcherTest.php` | (pure, with in-memory rows) each step above, in order: staff number in use · no list · not on list review and reject · surname exact, close approved under `close`, close sent to review under `exact`, mismatch review and reject · first name rule only when chosen · branch rule · retired with and without access · matched with auto-approve on and `never` · the nearest list wins over the union's |
| `modules/Members/tests/Feature/Matching/SubmitStaffNumberTest.php` | a matching staff number and surname is approved at once: member verified, numbers issued, text sent, audited as `system` · a mismatch goes to review and sends nothing · an automatic reject sends the rejected text with the no-match reason · the sixth try in a day is refused · an ineligible union refused · a confirmed member refused · resubmitting withdraws the open verification · `users.name` set |
| `modules/Members/tests/Feature/Matching/ApproveRejectMemberTest.php` | union admin approves a review item: verified, audited with the user, `MemberVerified` dispatched · Branch admin of another branch refused · a decided item refused · approving a duplicate staff number refused · approve as retired · reject with each reason, audited, text sent · audit rows hold no staff number and no masked-key names (assert `before`/`after`/`meta` keys) |
| `modules/Members/tests/Feature/Matching/RematchAfterListChangeTest.php` | a person waiting with `not_on_list` is approved when the new list has them · one waiting with `surname_mismatch` is not re-run · counts updated after |
| `modules/Members/tests/Feature/Matching/VerificationScopeTest.php` | `assertCannotSeeAcrossScope(MemberVerification::class, …)` · one open review per member (database) |

**Verify**
```bash
php artisan migrate                          # member_verifications
php artisan test --filter='Matcher|SubmitStaffNumber|ApproveRejectMember|Rematch|VerificationScope'   # all pass
composer check                               # green
```

**Gotchas:** read every rule from settings at the member's organisation (`setting($key, $org)`), never at the union only: a council or branch value can override (CFG-01), unless the union locked it.

**Commit:** `feat(members): matching rules, verifications, auto-approve and decisions [S3.07]`

---

## S3.08 Union portal settings page (can-follow)

**Goal:** union and branch admins change the settings their role allows for their own organisation, see where each value comes from and lock values for the levels below (CFG-01, CONFIGURATION §3). Matches the prototype's union portal nav "Settings".

**Create**
```
modules/Orgs/src/Panels/Union/Pages/SettingsPage.php
```

**Change**
- `modules/Orgs/module.php`: `panels.union` adds `SettingsPage`; help key `orgs.union.settings`.
- `docs/CONFIGURATION.md` §3 (union portal settings page as built).

**Spec**
- `SettingsPage` (Filament page `settings`, nav label `orgs.union.settings.nav` "Settings", icon `Heroicon::OutlinedCog6Tooth`, last in the nav) uses `Modules\Core\Panels\Admin\Pages\Concerns\EditsSettings` with `settingScope()` = the tenant and `settingDefinitions()` = definitions whose scopes allow the tenant's type, whose module is enabled, and for which `OrgAccess::allows($user, $definition->permission, $tenant)`; `canAccess()` = at least one such definition. Empty → the page is not in the nav.
- Saving goes through `UpdateSetting` with the organisation as scope (it already asks `Organisation::userMay`); a value locked above is disabled with "Locked by :name. Levels below cannot change it."; lockable values get "Lock for the levels below" only at a union or council.
- Secret and platform-only definitions never appear (scopes). History and revert work as on the admin page.

**Tests**
| File | Cases |
|---|---|
| `modules/Orgs/tests/Feature/Panels/UnionSettingsPageTest.php` | a Union admin sees the `members.matching.*` settings and saves one at the union (audited, read back at a branch) · a Branch admin without `members.settings.manage` does not see the page (403) · a value locked at the union is disabled at the branch · platform-only settings are not listed · another union's tenant 404 · the page shows "Inherited from the platform" |

**Verify**
```bash
php artisan test --filter=UnionSettingsPage   # all pass
composer check                                # green
```
Browser sweep under the CSP: save, history modal, lock checkbox, 360 px. Record it.

**Commit:** `feat(orgs): settings page in the union portal [S3.08]`

---

## S3.09 Payslip evidence: private upload, re-encoding, consent, retention

**Goal:** a person can prove membership with a photo of their payslip; the photo is checked, re-encoded to WebP with gd (metadata and hidden payloads gone), stored privately, shown only to admins of their organisation through a short-lived signed URL, and deleted `payslip_retention_days` after the union decides (MEM-02, SECURITY §4 and §6, THREAT-MODEL T9). Consent for payslip processing is recorded (SECURITY §5).

**Create**
```
modules/Members/database/migrations/2026_12_16_000002_create_consents_table.php
modules/Members/src/Models/Consent.php
modules/Members/src/Enums/ConsentPurpose.php        deals, union_news, programmes, payslip
modules/Members/src/Enums/ConsentSource.php         joining, settings, payslip
modules/Members/src/Support/ConsentWording.php      version per purpose
modules/Members/src/Actions/RecordConsent.php
modules/Members/src/Support/PayslipImage.php        check and re-encode
modules/Members/src/Exceptions/PayslipRefused.php   reason: not_image, too_large, too_small, too_many_pixels, unreadable
modules/Members/src/Data/PayslipProof.php
modules/Members/src/Actions/SubmitPayslip.php
modules/Members/src/Http/Controllers/Union/PayslipController.php    show (signed)
```

**Change**
- `modules/Members/routes/union.php`: `GET /union/{tenant}/payslips/{verification:ulid}` (`members.payslips.show`, `signed` middleware).
- `ApproveMember` and `RejectMember`: when the verification has evidence, set its media `expires_at = decided_at + members.verification.payslip_retention_days`.
- Settings: `members.verification.payslip_enabled` (Boolean, true, `['platform', 'union']`, lockable), `members.verification.payslip_retention_days` (Integer, 30, 1–90, platform), `members.payslip.max_mb` (Integer, 5, 1–10, platform).
- `tests/TestCase.php`: `payslipUpload()` (`UploadedFile::fake()->image(...)`, gd).
- `docs/SECURITY.md` §4–6 (payslips as built), `docs/DATA-MODEL.md` (`consents` moved under Organisations and members, as built).

**Spec**
- `consents`: `id`, `user_id` FK users cascade, `purpose` text (check), `version` varchar(20), `granted` boolean, `source` text (check), `ip` inet nullable, `created_at` timestamptz default now (no `updated_at`). Index (`user_id`, `purpose`, `id`). A trigger refuses `UPDATE` (append only; a withdrawal is a new row with `granted = false`). `Consent::current(User $user, ConsentPurpose $purpose): bool` = the latest row's `granted`, false when none.
- `ConsentWording::version(ConsentPurpose $purpose): string` — the first 12 hex characters of `sha256` of the English wording shown for that purpose (`members.consent.{purpose}` and its sub-line, after admin overrides), so an edit to the wording gives a new version without a setting.
- `RecordConsent::handle(User $user, ConsentPurpose $purpose, bool $granted, ConsentSource $source, ?string $ip): Consent` — writes a row only when it changes the current value (or there is none and `$granted` is true).
- `PayslipImage::fromUpload(UploadedFile $file): array{0: string, 1: int, 2: int}` (WebP bytes, width, height): size at most `members.payslip.max_mb` (`too_large`); MIME sniffed with `finfo` as `image/jpeg`, `image/png` or `image/webp` (`not_image`: HEIC, PDF, SVG, GIF and anything else); `getimagesize` before decoding: each side at least 300 px (`too_small`) and width × height at most 40,000,000 (`too_many_pixels`); decoded with `imagecreatefromstring` (`unreadable` on failure); JPEG orientation from EXIF applied when `exif_read_data` exists; scaled so the long side is at most `PayslipImage::MAX_EDGE = 2000`; encoded with `imagewebp($image, null, PayslipImage::QUALITY = 80)`. Nothing of the original file is kept.
- `SubmitPayslip::handle(User $user, PayslipProof $proof): MemberVerification` — `$proof`: union, branch, first name, surname, `UploadedFile`, `consented` (bool), ip. Refusals as `SubmitStaffNumber` plus `members.verification.payslip_enabled` off at the organisation → `ProofRefused(payslip_off)` and `consented` false → validation error (the form requires it). Records consent `payslip` (source `payslip`). In one transaction: member created or updated (staff number left as it was), name, open verification withdrawn (its evidence media `expires_at = now`), `StorePrivateFile` (purpose `payslip`, owner the verification, no expiry yet), verification `method payslip`, `result review`, `reason payslip`. A payslip always goes to a person.
- `PayslipController@show`: signed URL (valid 5 minutes, made by the review page in S3.12), and `OrgAccess::allows($user, 'members.approvals.manage', $verification->organisation)` (404 otherwise, also for another union's tenant); evidence missing or expired → 404. `PrivateFileResponse` inline `payslip.webp`.
- The consent copy for the payslip checkbox: `members.verify.payslip_consent` "I agree that my union and :brand can see this photo to check I'm a member." with sub-line `members.verify.payslip_kept` "We delete the photo :days days after your union decides."
- Security: the payslip is never logged, never in a URL that lasts (signed, 5 minutes), never cached (`no-store`); the review page is the only place it is shown.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Unit/PayslipImageTest.php` | JPEG, PNG and WebP become WebP · EXIF data gone (the output has no `Exif` marker) · a 4000 px photo is scaled to 2000 · too small, too many pixels, too large refused · a PDF, an SVG, a GIF and a text file named `.jpg` refused by sniffing · a truncated JPEG is unreadable |
| `modules/Members/tests/Feature/Payslip/SubmitPayslipTest.php` | stores one private WebP with purpose `payslip`, verification in review with reason `payslip`, consent recorded with source `payslip` and the wording version · without consent refused · payslip off at the union refused · counts against the daily tries · resubmitting withdraws the old one and sets its file to expire now |
| `modules/Members/tests/Feature/Payslip/PayslipRetentionTest.php` | approve and reject set `expires_at` to decision + 30 days (setting) · `PurgeExpiredMedia` after that deletes the file and leaves the verification with `evidence_media_id` null |
| `modules/Members/tests/Feature/Payslip/PayslipViewTest.php` | signed URL shows the image to an admin with `members.approvals.manage` there, no-store and nosniff · unsigned or expired signature 403 · admin of another branch 404 · after purge 404 |
| `modules/Members/tests/Feature/ConsentTest.php` | rows are append only (update refused by the database) · `current()` follows the latest row · no duplicate row when nothing changed · version changes when the English wording is overridden |

**Verify**
```bash
php artisan migrate                          # consents
php -r 'var_dump(gd_info()["WebP Support"]);'   # bool(true)
php artisan test --filter='Payslip|Consent'  # all pass
composer check                               # green
```

**Gotchas:** `UploadedFile::fake()->image()` makes real images with gd; for the EXIF case commit a small JPEG fixture with an orientation tag (`modules/Members/tests/Fixtures/payslip-rotated.jpg`). `exif` may be missing in the Alpine image: orientation is then not applied (the photo still shows; record in PROGRESS.md whether the CI `image` job lists `exif`).

**Commit:** `feat(members): payslip evidence with re-encoding, consent and retention [S3.09]`

---
## S3.10 Joining flow I: prove membership and choose what we send you

**Goal:** after choosing a union and branch, the person confirms they are a member with their staff or IPPIS number and surname, or with a payslip photo, then chooses which messages they want, with nothing ticked (MEM-02, MESSAGING §7, SECURITY §5). Screens: prototype **Prove membership** (`SCREENS.prove`) and **Choose what we send you** (`SCREENS.consent`). Both work without JavaScript.

**Create**
```
modules/Members/src/Http/Controllers/Join/ProveController.php      show, store, showPayslip, storePayslip
modules/Members/src/Http/Controllers/Join/ConsentController.php    show, store
modules/Members/src/Http/Requests/StaffNumberRequest.php
modules/Members/src/Http/Requests/PayslipRequest.php
modules/Members/src/Support/ProofMessages.php                      ProofRefused and PayslipRefused to text
modules/Members/resources/views/join/prove.blade.php               layouts.flow
modules/Members/resources/views/join/payslip.blade.php             layouts.flow
modules/Members/resources/views/join/consent.blade.php             layouts.flow
modules/Members/resources/views/join/partials/how-to-confirm.blade.php
```

**Change**
- Routes (`member-app`): `GET|POST /app/join/prove` (`members.join.prove`, `members.join.prove.store`), `GET|POST /app/join/prove/payslip` (`members.join.payslip`, `members.join.payslip.store`, with `permissions-policy:camera=(self)`), `GET|POST /app/join/consent` (`members.join.consent`, `members.join.consent.store`).
- `modules/Members/module.php`: help keys `members.join.prove`, `members.join.payslip`, `members.join.consent`.
- `resources/svg/icons/`: `camera`. `ui-copy.md` §9: the `members.verify.*` and `members.consent.*` rows as built.

**Spec**
- Both proof pages need a union in `JoinSession` (else redirect to `/app/join/union`); a confirmed member is redirected to `/app`.
- `how-to-confirm` partial: the prototype's segmented control drawn as two links styled as `x-ui.segmented` (`role="tablist"` is not used; each link has `aria-current="page"` when current): `members.verify.by_staff_no` "Staff number" → `/app/join/prove`, `members.verify.by_payslip` "Payslip photo" → `/app/join/prove/payslip`. The payslip link is left out when `members.verification.payslip_enabled` is off at the chosen organisation.
- `GET /app/join/prove`: stepper "Step 3 of 3"; `h1` `members.verify.title` "Confirm you're a member", lead `members.verify.body` ":union checks this against its member list."; fields `members.verify.first_name` "First name" (`autocomplete="given-name"`), `members.verify.surname` "Surname" with hint `members.verify.surname_hint` "As your employer spells it" (`autocomplete="family-name"`), `members.verify.staff_no` "Staff or IPPIS number" with hint `members.verify.staff_no_hint` "It is on your payslip" (`autocomplete="off"`, `inputmode="text"`: some numbers have letters); `x-ui.trust-note` `members.verify.private` "Only you and your union can see this."; footer button `members.verify.button` "Send to my union". Fields are prefilled from the person's member row when they try again (never the staff number: the field is empty, its hint then says `members.verify.staff_no_again` "Type it again. We do not show it here.").
- First name is a field the prototype does not show: the member card and greetings need the person's name, and a payslip proof has no list row to take it from. One thing per field (ui-copy §6).
- `StaffNumberRequest`: first name 1–60, surname 1–80, staff number 1–40, each with `members.verify.errors.*` ("Enter your first name", "Enter your surname", "Enter your staff or IPPIS number"). `POST` → `SubmitStaffNumber`; `ProofRefused` → back with the message from `ProofMessages` in the error summary (`too_many_tries` "You've tried a lot of times today. Try again tomorrow, or send a payslip photo.", `union_not_open` "This union is not taking new members here yet. Choose your union again.", `already_confirmed` → redirect to `/app`, `staff_no_in_use` cannot happen here: the matcher sends it to review). Success → `/app/join/consent`, with session `members.join.verification` = the verification id.
- `GET /app/join/prove/payslip`: same heading, lead and name fields; field `members.verify.payslip` "Take a photo of your payslip" with hint `members.verify.payslip_hint` "It must show your union dues. You can cover your pay."; a label styled as an outline button with the camera icon `members.verify.payslip_choose` "Take photo or choose file" for a visually hidden `<input type="file" accept="image/jpeg,image/png,image/webp" capture="environment">` (keyboard: the input stays focusable; focus shows on the label); `x-ui.checkbox` with `members.verify.payslip_consent` and its sub-line (required, not ticked); small text `members.verify.payslip_time` "Your union usually checks a photo within 24 hours."; trust note; footer button "Send to my union". The form is `enctype="multipart/form-data"`.
- `PayslipRequest`: names as above, `payslip` required file (`members.verify.errors.payslip` "Choose a photo of your payslip"), `consent` accepted (`members.verify.errors.consent` "Tick the box to say we can show the photo to your union"). `POST` → `SubmitPayslip`; `PayslipRefused` messages: `not_image` "Send a photo (JPG, PNG or WebP). Other files cannot be checked.", `too_large` "The photo is bigger than :mb MB. Take it again a bit further away.", `too_small` "The photo is too small to read. Take it again closer up.", `too_many_pixels` and `unreadable` "We cannot read this photo. Take it again."
- `GET /app/join/consent` (needs `members.join.verification` in the session, else `/app`): `h1` `members.consent.title` "Choose what we send you", lead `members.consent.body` "Tick what you want. You can change this at any time."; `fieldset` (`legend` sr `members.consent.legend` "Messages you can choose") with three `x-ui.checkbox` items, none ticked: `members.consent.deals` "New deals and group buys" (sub `members.consent.deals_sub` "About 2 messages a week"), `members.consent.union_news` "News from your union" (sub "Sent by :union"), `members.consent.programmes` "Programmes you can apply for" (sub "Such as scholarships"); `x-ui.banner` info `members.consent.always` "We always send messages about your payments and account."; footer `members.consent.button` "Save and continue" (primary) and `members.consent.skip` "Skip for now" (ghost submit button `name="skip"`).
- `POST /app/join/consent`: Save records `granted = true` for each ticked purpose and nothing for the others (`RecordConsent`, source `joining`, the request IP); Skip records nothing. Then forgets `members.join` and `members.join.verification`; redirect by result: approved → `/app/join/done`, review → `/app/join/pending`, rejected → `/app/join/rejected` (S3.11 builds them; tests assert the redirect only).
- `data-help` on each screen. No brand name typed (`:brand` in the consent line only).

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Join/ProveStaffNumberTest.php` | without a chosen union goes to the picker · shows title, stepper 3 of 3, union name in the lead, labels, hints, trust note, help key · empty fields show the summary and field errors linked by `aria-describedby` · a list match goes to consent and the member is verified · a mismatch goes to consent with a review item · too many tries message · the staff number is never echoed back in the HTML on an error or a retry · plain form post works · no-store |
| `modules/Members/tests/Feature/Join/ProvePayslipTest.php` | shows the file input with `accept` and `capture`, the consent box not ticked, the time line · payslip link hidden when the setting is off at the branch · upload without consent refused · a PDF refused with the message · a JPEG stored as WebP, review item, consent row · Permissions-Policy allows the camera on this page only |
| `modules/Members/tests/Feature/Join/ConsentStepTest.php` | nothing ticked by default · Save with two ticked records two consents with source `joining` and versions · Skip records none · redirects by result (approved, review, rejected) · without a verification in the session goes to `/app` |

**Verify**
```bash
php artisan test --filter='ProveStaffNumber|ProvePayslip|ConsentStep'   # all pass
composer check                                                          # green
```
Browser (local, a demo union with an active list): staff number match and mismatch, payslip from a phone-sized window with a JPEG, consent Save and Skip; 360 px, light and dark, keyboard only, JavaScript off once. Compare with the prototype's Prove membership and Choose what we send you.

**Commit:** `feat(members): prove membership by staff number or payslip, and choose messages [S3.10]`

---

## S3.11 Joining flow II: result screens, contact us, routing by standing

**Goal:** the person sees where they stand: their union is checking (with steps and times), their union could not confirm them (with the reason and ways forward), or they are in (with their card); a person who has not joined is sent from Home to the union picker; confirmed-only pages are closed to others (MEM-02 acceptance). Screens: prototype **Your union is checking** (`SCREENS.pending`), **Union could not confirm you** (`SCREENS.rejected`), **You're in** (`SCREENS.verified`), and the Contact us entry point.

**Create**
```
modules/Members/src/Http/Controllers/Join/ResultController.php    pending, rejected, done
modules/Members/src/Http/Controllers/ContactController.php
modules/Members/src/Http/Middleware/EnsureJoined.php              alias member.joined
modules/Members/src/Http/Middleware/EnsureVerified.php            alias member.verified
modules/Members/src/Support/RejectionText.php
modules/Members/resources/views/join/{pending,rejected,done}.blade.php   layouts.flow
modules/Members/resources/views/contact.blade.php                 layouts.app, pushed screen
modules/Members/resources/views/components/member-card.blade.php  x-members::member-card (S3.14 adds the QR)
```

**Change**
- `MembersServiceProvider`: aliases `member.joined`, `member.verified`; `Blade::anonymousComponentPath(module views/components, 'members')` so `x-members::*` components resolve.
- Routes (`member-app`): `GET /app/join/pending` (`members.join.pending`), `GET /app/join/rejected` (`members.join.rejected`), `GET /app/join/done` (`members.join.done`), `GET /app/contact` (`members.contact`). `GET /app` gets `member.joined`.
- `modules/Members/module.php`: help keys `members.join.pending`, `members.join.rejected`, `members.join.done`, `members.contact`.
- **Test change:** `modules/Members/tests/Feature/MemberShellTest.php` — the cases that open `/app` sign in with `asJoinedMember()` instead of `asMember()`, because a member with no record is now sent to the union picker; one case is added: "a member with no record opening `/app` goes to `/app/join/union`". Other tabs keep `asMember()`.
- `resources/svg/icons/`: `clock`. `docs/ARCHITECTURE.md` §2 (`member.joined`, `member.verified` as built). `ui-copy.md` §9 (`members.pending.*`, `members.rejected.*`, `members.verified.*`, `members.contact.*`).

**Spec**
- `EnsureJoined`: standing `None` → redirect `/app/join/union`; everything else passes. `EnsureVerified`: standing `Verified` passes; others 403 (the ui-copy "No permission" page).
- `GET /app/join/pending` (standing `Pending`, else redirect `/app`): tile `clock` (accent, large), `h1` `members.pending.title` "Your union is checking", lead `members.pending.body` "This usually takes less than 24 hours. We'll text you when it's done."; `x-ui.steps` in a card: done `members.pending.step_phone` "Phone number confirmed" (meta the user's `created_at`, "Today, 9:12am" style: `members.when.today` / date), done `members.pending.step_sent` "Details sent to your union" (meta the open verification's `created_at`), now `members.pending.step_list` ":union checks its member list" or `members.pending.step_photo` ":union checks your payslip photo" (meta `members.pending.usually` "Usually less than 24 hours"), todo `members.pending.step_card` "Your member card is ready"; card `members.pending.while_title` "While you wait" with `members.pending.while` "You can look at deals now. You can use them once your union confirms you."; small text `members.pending.wrong` "Sent the wrong details?" with link `members.pending.change` "Change what you sent" (`/app/join/prove`, the union kept in `JoinSession` from the member row); footer outline button `members.pending.deals` "Look at deals" (`/app/deals`).
- `GET /app/join/rejected` (standing `Rejected`): tile `alert` (danger, large), `h1` `members.rejected.title` "Your union could not confirm you", lead `members.rejected.body` "Reason: :reason." from `RejectionText::for(RejectReason)` (`members.rejected.reasons.no_match` "your details do not match your union's member list", `.not_on_list` "your union cannot find you on its member list", `.details_mismatch` "your details do not match your union's records", `.payslip_unclear` "your union could not read your payslip photo", `.not_member` "your union says you are no longer a member", `.recheck_expired` "your union could not confirm you're still a member"); when the union admin wrote a note, it shows under the reason as `members.rejected.note` "Your union says: :note" (escaped); card `members.rejected.what` "What you can do" with a bullet list: `members.rejected.try_again` "Check the number on your payslip and try again.", `members.rejected.send_photo` "Send a payslip photo. A person at your union will check it." (only when payslip is on), `members.rejected.ask_branch` "Ask your branch secretary to add you to the member list."; trust note `members.rejected.not_charged` "You have not been charged. Joining is free." (shield); footer `members.rejected.retry` "Try again with different details" (`/app/join/prove`) and outline `members.rejected.contact` "Contact us" (`/app/contact`).
- `GET /app/join/done` (standing `Verified`): tile `check` (success, large), `h1` `members.verified.title` "You're in, :name!" (first word of `users.name`), lead `members.verified.body` ":union confirmed you. Here's your member card."; `x-members::member-card` (brand mark and name, badge `members.card.confirmed` "Confirmed member", name, union · branch, member ID in mono, valid until; the QR comes in S3.14); trust note with `wifi-off` `members.verified.offline` "Your card works without data. Find it under Card at any time."; footer `members.verified.button` "Start saving" (`/app`).
- Each result page sends a person whose standing does not fit to `/app` (no information about another state is shown).
- `GET /app/contact` (pushed screen, back to the previous member page or `/app/me`): `h1` `members.contact.title` "Contact us"; list items, each only when its brand setting is set: `brand.support_phone` (`tel:` link, `phone_display`), `brand.whatsapp_number` (`https://wa.me/` + digits, opens outside), `brand.support_email` (`mailto:`); empty state `members.contact.none` "Contact details are coming soon." when none is set; trust note `identity.phone.never_ask`. The help centre and contact form replace it in M9.
- Union names on these screens are escaped; no brand name typed.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Join/PendingScreenTest.php` | shows the steps with the union name and times, the list or photo step by method, change link, Look at deals · a verified or rejected member is sent to `/app` · help key |
| `modules/Members/tests/Feature/Join/RejectedScreenTest.php` | each reason's text · an automatic reject never says whether the staff number is on the list · the union's note escaped · payslip line hidden when off · buttons · no-store |
| `modules/Members/tests/Feature/Join/DoneScreenTest.php` | first name in the title, card with member ID and valid-until date, offline line, Start saving · not verified → `/app` |
| `modules/Members/tests/Feature/Join/StandingRoutingTest.php` | no record: `/app` → picker · pending and rejected members reach Home · `member.verified` gives 403 to pending, rejected and lapsed (route registered in the test) |
| `modules/Members/tests/Feature/ContactScreenTest.php` | lists only the contact details that are set · empty state · `tel:`, `mailto:` and WhatsApp links |
| `modules/Members/tests/Feature/MemberShellTest.php` | (changed as above) |

**Verify**
```bash
php artisan test --filter='PendingScreen|RejectedScreen|DoneScreen|StandingRouting|ContactScreen|MemberShell'   # all pass
composer check                                                                                                 # green
```
Browser: the three result screens and contact at 360 px, light and dark. Compare with the prototype.

**Commit:** `feat(members): joining result screens, contact us and routing by standing [S3.11]`

---

## S3.12 Union approvals queue with bulk actions and reasons

**Goal:** union and branch admins see the people waiting for them, why each needs a person, and approve or reject one or many with a reason that is texted to each person (UNI-02). Screen: prototype **Approvals** (`SCREENS['union-approvals']`) and its reject sheet.

**Create**
```
modules/Members/src/Panels/Union/Resources/ApprovalResource.php                   model MemberVerification
modules/Members/src/Panels/Union/Resources/ApprovalResource/Pages/ListApprovals.php
modules/Members/src/Panels/Union/Resources/ApprovalResource/Pages/ReviewApproval.php
modules/Members/resources/views/panels/union/review-approval.blade.php
modules/Members/src/Support/ReasonLabels.php                                       badge text and colour per MatchReason
modules/Members/src/Actions/DecideMany.php
```

**Change**
- `modules/Members/module.php`: `panels.union` adds `ApprovalResource`; help keys `members.union.approvals`, `members.union.approvals.review`.
- `modules/Orgs/src/Panels/Union/Pages/Dashboard.php` and its view: the empty state text becomes `orgs.union.dashboard.empty_members` "Your dashboard fills up as members join." (S3.13 adds figures). **Test change:** `modules/Orgs/tests/Feature/Panels/UnionPanelTest.php` asserts the new text instead of "…Member approvals start here in the next update."
- `ui-copy.md` §9: `members.approvals.*`.

**Spec**
- `ApprovalResource` (nav label `members.union.nav.approvals` "Approvals", icon `Heroicon::OutlinedCheckCircle`, navigation badge = the number of open items in the tenant's tree, one `count` query; `canViewAny`: `members.approvals.manage` at the tenant; `$isScopedToTenant = false`; no global search). Query: `MemberVerification::query()->where('result', 'review')` with `member.user`, `organisation` eager loaded; `OrgScope` limits it to the tenant's tree.
- `ListApprovals`: heading `members.approvals.title` "Approvals", subheading `members.approvals.waiting` ":count people are waiting." (`trans_choice`) plus, when there is an active list, `members.approvals.matched` ":count matched your list and joined on their own." (verified members with `verified_method = list_match` in the tree, one query); info banner `members.approvals.private` "Only you and other admins of your union can see these details. Payslip photos are deleted :days days after you decide." Columns: name (`users.name`), staff number masked (`StaffNumber::mask`, mono; "—" for a payslip with no number), branch (organisation name), sent (`members.approvals.method.list_match` "Staff number" or `.payslip` "Payslip photo"), why it needs you (badge from `ReasonLabels`: `surname_close` and `surname_mismatch` "Surname spelt “:list” on list" (the list row's surname from `raw`, decrypted for this cell only), `first_name_mismatch` "First name differs", `branch_mismatch` "Branch on list: :branch", `not_on_list` "Number not on list", `no_list` "No member list yet", `staff_no_in_use` "Number used by another member", `retired_on_list` "Retired on list", `payslip` "Photo to check", `recheck_due` "Yearly check", `not_on_new_list` "Not on your new list"), waiting (relative time). Default sort oldest first. Filters (native): branch (organisations in the tenant's tree of type branch), reason. Table search on the name column (`searchable()`, `whereLike` on `users.name`). 25 a page. Row action **Review** (link to `ReviewApproval`).
- Bulk actions: **Approve selected** (confirmation `members.approvals.approve_confirm` "Approve :count people? We'll text each of them."), **Reject selected** (modal with a native select `members.approvals.reason` of the four union reasons `not_on_list` "Not on our member list", `details_mismatch` "Details do not match", `payslip_unclear` "Payslip photo is not clear", `not_member` "No longer a member", and an optional note textarea, max 500, `members.approvals.note` "Note to the person (optional)"; confirm button `members.approvals.reject_button` "Reject :count people", cancel "Keep waiting"). At most 100 rows a bulk action (`members.approvals.too_many` above that). `DecideMany::approve(User $actor, Collection $verifications): array{done: int, skipped: int}` and `reject(User $actor, Collection $verifications, RejectReason $reason, ?string $note): array{done: int, skipped: int}` call `ApproveMember` / `RejectMember` per row, each in its own transaction; rows decided by someone else meanwhile, or refused (duplicate staff number), are skipped. Notification afterwards: `members.approvals.approved` ":count members approved. We have sent each of them a text." / `rejected` likewise, plus `members.approvals.skipped` ":count could not be changed. Open them to see why." when any.
- `ReviewApproval` (`{record}`): the person's name, branch, method, sent time, reason badge; the full staff number they typed (decrypted) and, when there is a list row, a side-by-side table `members.approvals.compare` "What they sent" / "Your list" for staff number (same hash, so "Same"), surname, first name, branch (from `raw`), retired; for a payslip, the photo as `<img>` from `URL::temporarySignedRoute('filament.union.members.payslips.show', now()->addMinutes(5), ...)` with alt `members.approvals.payslip_alt` "Payslip photo from :name"; actions **Approve** (and **Approve as retired** when the reason is `retired_on_list` or the union allows retired access), **Reject** (same modal for one person), each with the optional note. After a decision, back to the list with a notification.
- Authorisation: every page and action checks `OrgAccess::allows($user, 'members.approvals.manage', $verification->organisation)` (the record's own organisation, not only the tenant); another union's record ulid gives 404.
- Personal data: the list shows masked staff numbers only; the review page is the one place with the full number and the photo. Nothing is logged.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Panels/ApprovalsListTest.php` | needs `members.approvals.manage` · lists open items in the tenant's tree only, oldest first · masked staff numbers, no full number in the HTML · reason badges · branch filter and name search · nav badge count · matched count line · query count below 15 with 25 items (`assertQueryCountBelow`) |
| `modules/Members/tests/Feature/Panels/ApprovalsBulkTest.php` | approve 3 selected: verified, texts sent, audited · reject 2 with a reason and a note: texts, audit · a row decided meanwhile is skipped and counted · more than 100 refused · a Branch admin's bulk action ignores rows outside their branch (the scoped query never returns them) |
| `modules/Members/tests/Feature/Panels/ReviewApprovalTest.php` | shows what they sent next to the list row · shows the payslip with a signed URL that works for 5 minutes · approve and reject from the page · approve as retired · another union's verification ulid 404 · a Branch admin cannot open a sibling branch's item (404) |
| `modules/Orgs/tests/Feature/Panels/UnionPanelTest.php` | (changed as above) |

**Verify**
```bash
php artisan test --filter='Approvals|ReviewApproval|UnionPanel'   # all pass
composer check                                                    # green
```
Browser sweep under the CSP (headless Chrome): list, filters, search, select rows, bulk approve and the reject modal with its native select, review page with a payslip image; 1280 and 360 px, light and dark; no console errors. If the table's row checkboxes or bulk action menu fail under the CSP-safe build, fix as in ADR-023 (a copied view with a pinned hash), never with `'unsafe-eval'`. Record it.

**Commit:** `feat(members): union approvals queue with bulk approve and reject [S3.12]`

---

## S3.13 Union portal members list and dashboard figures (can-follow)

**Goal:** union and branch admins see who has joined in their tree, and the union dashboard shows the first real figures: confirmed members, waiting, matched on their own (UNI-01 in part, UNI-02). Matches the prototype's union portal nav "Members" and "Overview".

**Create**
```
modules/Members/src/Panels/Union/Resources/MemberResource.php                (view only)
modules/Members/src/Panels/Union/Resources/MemberResource/Pages/ListMembers.php
modules/Members/src/Panels/Union/Widgets/MembershipStats.php
modules/Members/src/Support/MembershipCounts.php
```

**Change**
- `modules/Members/module.php`: `panels.union` adds `MemberResource`; `widgets.union: [MembershipStats]`; help key `members.union.members`.
- `modules/Orgs/resources/views/panels/union/dashboard.blade.php`: renders the dashboard's widgets above the empty state; the empty state shows only when there are no confirmed members.

**Spec**
- `MemberResource` (`members.members.view`, nav `members.union.nav.members` "Members", icon `Heroicon::OutlinedUsers`): columns name, member ID (mono), branch, status badge (`members.status.*`: "Confirmed", "Waiting", "Not confirmed", "Lapsed", "Retired"), confirmed date, next check (`recheck_due_at`); filters status and branch (native); name search; 25 a page; no create, edit or delete; no staff numbers, no phone numbers.
- `MembershipCounts::for(Organisation $root): array{confirmed: int, waiting: int, matched: int, joined_this_month: int}` — one query with `count(*) filter (where …)` over `members` in the tree, plus one over open verifications; cached 5 minutes per organisation (`members:counts:{id}`), forgotten by `ApproveMember`/`RejectMember` for the member's ancestors.
- `MembershipStats` (Filament stats widget, `members.members.view`): "Confirmed members", "Waiting for you" (links to Approvals when the person has `members.approvals.manage`), "Joined this month", "Matched your list on their own". Money saved, top categories and revenue share come with M5–M7.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Panels/UnionMembersListTest.php` | needs `members.members.view` · tree only (union admin sees branches, Branch admin only theirs) · no staff or phone numbers in the HTML · filters and search · query count below 12 with 25 members |
| `modules/Members/tests/Feature/Panels/MembershipStatsTest.php` | counts per status in the tree only · cached and forgotten on a decision · widget hidden without the permission |

**Verify**
```bash
php artisan test --filter='UnionMembersList|MembershipStats'   # all pass
composer check                                                 # green
```

**Commit:** `feat(members): union members list and membership figures on the dashboard [S3.13]`

---

## S3.14 Member card and the Card tab

**Goal:** a confirmed member opens the centre Card tab and sees their member card with a QR code and the code as text, the "Ready to show" section (empty until saved deals in M5), and when their union checks again (MEM-04). Screen: prototype **Card (centre tab)** (`SCREENS.card`, `cardBody`, `memberCard`).

**Create**
```
modules/Members/src/Support/CardQr.php                       SVG from bacon/bacon-qr-code
modules/Members/src/Data/CardView.php                        readonly: what a card shows
modules/Members/src/Http/Controllers/CardController.php       show, offline
modules/Members/resources/views/card/show.blade.php           layouts.app, tab
modules/Members/resources/views/card/offline.blade.php        layouts.app, tab (S3.15 caches it)
modules/Members/resources/views/card/partials/body.blade.php
```

**Change**
- `composer.json`: `bacon/bacon-qr-code` (allowlisted, AGENTS.md §4). First `composer require --dry-run bacon/bacon-qr-code`; it must resolve against PHP 8.4. If it does not, **stop** (blocker).
- `x-members::member-card`: props `card` (`CardView`), `qr` (an `HtmlString` from `CardQr`) and `size` (`full` on the Card tab: no QR inside the card, the QR sits in its own box below as in `cardBody`; `mini` on the done screen of S3.11: the small QR inside the card, as in the prototype's `qrmini`).
- Routes: `GET /app/card` now `CardController@show` (`members.card`, unchanged name); `GET /app/card/offline` (`members.card.offline`, `member.verified`).
- `TabController::card()` removed (its view `tabs/card.blade.php` stays for standings without a card).
- `resources/css/components.css`: port `.mcard`, `.mcard-top`, `.mcard-name`, `.mcard-grid`, `.qrbox`, `.qrmini`, `.lbl` from the prototype.
- `resources/svg/icons/`: `idcard`. `DESIGN.md` §5 (`member-card` as built). `ui-copy.md` §9 (`members.card.*`).

**Spec**
- `CardView::for(Member $member): self` — `name` (`users.name`), `union` (name), `branch` (name, or null when the member is at the union), `memberNo`, `cardNo` (grouped 4-4-4-4 for display), `validUntil` (`recheck_due_at` formatted `30 Oct 2027`, or `members.card.no_end` "No end date" when null), `retired` (bool). Nothing else: no phone, no staff number.
- `CardQr::svg(string $cardNo): HtmlString` — `Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd()))->writeString($cardNo)`, the XML prolog removed, `role="img"` and `aria-label` (`members.card.qr_label` "Member QR code") added, `class="qr"`. The QR holds the card number only (16 random characters; no name or number that says who the person is). Output has no `style` attribute and no script (asserted), so it fits the CSP.
- `GET /app/card` by standing: `Verified` → `h1` `members.card.title` "Your card", the member card (panel header with brand mark letter and `brand('name')`, badge "Confirmed member" or `members.card.retired` "Retired member", name, union · branch, member ID and valid until), a card with the QR in `.qrbox`, the card number in mono and `members.card.show` "Show this when a shop or your union asks for your member card."; trust note `members.card.offline` "Your card works without data." (`wifi-off`); section `members.card.ready` "Ready to show" with `members.card.ready_body` "Codes for the deals you saved. Open one at the till." and `x-ui.empty-state` `members.card.ready_empty` "Deals you save show here, ready to open at the till." (M5 fills it); small text `members.card.recheck` "Your union checks your membership again each year. Next check: :date." (left out when there is no end date). `Pending` → the existing empty state plus link `members.card.see_progress` "See where your union is" (`/app/join/pending`). `Rejected` → empty state `members.card.rejected` "Your union could not confirm you, so there is no card yet." with link to `/app/join/rejected`. `Lapsed` → `members.card.lapsed` "Your card has stopped. Confirm you're still a member to use it again." with link to `/app/join/prove`. `None` → the empty state with a link `members.card.join` "Join your union" (`/app/join/union`). (`Family` in S3.18.)
- `GET /app/card/offline`: the same card body without the "Ready to show" section, plus `members.card.saved_at` "Saved :date. Open the app with data to update it." Response headers (S3.15 relies on them): `X-Card-Cacheable: 1` and `X-Card-Expires` (unix seconds, now + `members.card.offline_days`). Standing not `Verified` → 404 with neither header.
- Settings: `members.card.offline_days` (Integer, 30, 1–365, platform, group `members.card`).

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Unit/CardQrTest.php` | SVG with role and label, no `<?xml`, no `style=`, no `<script` · the same card number gives the same SVG and another number a different one · the SVG text contains no name or member ID |
| `modules/Members/tests/Feature/Card/CardTabTest.php` | verified: card with name, union, branch, member ID, valid until, QR and the card number as text · retired badge · ready-to-show empty state · re-check line and its absence · pending, rejected, lapsed and no-record states with their links · tab bar marks Card current · no phone or staff number in the HTML · no-store · query count below 8 |
| `modules/Members/tests/Feature/Card/OfflineCardRouteTest.php` | verified gets 200 with both headers and the saved line · expiry header = now + setting · pending, rejected, lapsed get 404 without the headers |
| `modules/Members/tests/Feature/Card/BrandOnCardTest.php` | renaming `brand.name` shows on the card on the next request; the mark letter follows `brand.short_name` |

**Verify**
```bash
composer require --dry-run bacon/bacon-qr-code   # resolves
npm run build && npm run budget                  # CSS under budget
php artisan test --filter='CardQr|CardTab|OfflineCardRoute|BrandOnCard'   # all pass
composer check                                   # green
```
Browser: Card tab at 360 px light and dark; scan the QR with a phone camera app (it reads the card number). Compare with the prototype's Card (centre tab).

**Commit:** `feat(members): member card with QR on the Card tab [S3.14]`

---

## S3.15 Offline member card in the service worker

**Goal:** the member card opens with no data connection, and the copy kept on the phone is the smallest one possible, kept only while it is valid and removed at sign-out (MEM-04 "works offline", DESIGN §8, SECURITY §1, ADR-034).

**Create**
```
modules/Core/src/Http/Middleware/ClearOfflineData.php      alias offline.clear: adds X-Clear-Offline: card
tests/js/sw.test.mjs                                       node:test harness for the service worker
modules/Core/tests/Feature/ServiceWorkerOfflineCardTest.php
```

**Change**
- `modules/Core/resources/js/sw.js`: the offline card rules below (the existing rules are unchanged).
- `modules/Core/src/CoreServiceProvider.php`: alias `offline.clear`.
- `offline.clear` on: `GET /welcome` (Members), `GET /sign-in`, `GET /sign-in/code` and `POST /sign-out` (Identity routes; the middleware lives in Core, which both modules require).
- `resources/js/app.js`: when the page has `<meta name="offline-card" content="/app/card/offline">` and a service worker controls the page, `fetch(content, {credentials: 'same-origin'})` once after `load` (errors ignored).
- `modules/Members/resources/views/card/show.blade.php`: that meta tag, only for standing `Verified`.
- `docs/DESIGN.md` §8 and `docs/ARCHITECTURE.md` §13 (what the service worker caches, as built), `docs/SECURITY.md` §1 (the offline card).

**Spec** (rules the harness checks)
1. Cache name `member-card-v1`, holding at most one entry, keyed `/app/card/offline`. The app shell cache (`app-shell-{version}`) never holds a member page; `activate` keeps `member-card-v1` (it is not an `app-shell-*` cache).
2. A non-navigation `GET /app/card/offline`: network first. Response 200 with `X-Card-Cacheable: 1` → stored (replacing the old copy). Any other status (404, 401, 403, a redirect followed to another page) → the cache is deleted. Network error → nothing changes.
3. Any same-origin navigation whose network response carries `X-Clear-Offline: card` → the card cache is deleted before the response is returned.
4. A navigation to `/app/card` that fails (offline) → the stored copy when its `X-Card-Expires` is later than now, else the cached `/offline` page. A navigation to any other member page that fails → `/offline` (as in M2).
5. Never: caching `/app/card` itself or any other member page, caching anything under `/admin`, `/union`, `/livewire`, `/install`, `/sign-in`, writing while offline.
- `ClearOfflineData`: adds the header to the response (after `$next`); idempotent.
- The card copy holds only what `CardView` shows (name, union, branch, member ID, valid until, card number, QR). It is stored by the browser's Cache Storage, which does not follow `Cache-Control: no-store` (that header covers the HTTP cache and back-forward cache, which stay off for member pages).
- `tests/js/sw.test.mjs` (Node 22 built-ins only: `node:test`, `node:assert`, `node:vm`; global `Request`, `Response`, `Headers`): reads the rendered worker from the file in env `SW_FILE`, runs it in a `vm` context with a fake `self` (captures `install`, `activate`, `fetch` listeners), a fake `caches` (in-memory `CacheStorage` with `open`, `match`, `delete`, `keys`, `put`) and a stub `fetch`; one test per rule above.
- `ServiceWorkerOfflineCardTest`: renders `/sw.js` to a temp file and runs `node --test tests/js/sw.test.mjs` with `SW_FILE` set (`Process`, 60 s timeout); asserts exit code 0. Plus: `/welcome`, `/sign-in`, `/sign-in/code` and the sign-out response carry `X-Clear-Offline: card`; `/app/card` has the meta tag only for a verified member.

**Tests**
| File | Cases |
|---|---|
| `tests/js/sw.test.mjs` | stores the card on 200 with the header · ignores 200 without it · deletes on 404 and on a redirect to `/sign-in` · keeps the copy on a network error · deletes on a navigation with `X-Clear-Offline` · offline `/app/card` gets the copy before expiry and `/offline` after · offline `/app/me` gets `/offline` · `/admin` and `/union` never intercepted · `activate` keeps `member-card-v1` and drops old `app-shell-*` |
| `modules/Core/tests/Feature/ServiceWorkerOfflineCardTest.php` | the harness passes · headers on the four routes · meta tag only for verified |
| `modules/Core/tests/Feature/ServiceWorkerTest.php` | unchanged, still green |

**Verify**
```bash
node --version                                     # v22 or later
php artisan test --filter='ServiceWorker'          # all pass (runs node --test)
npm run build && npm run budget                    # JS under budget
composer check                                     # green
```
Browser (Chromium, local): sign in as a verified member, open Card, DevTools → Application → Cache Storage shows `member-card-v1` with one entry; go offline, reload `/app/card`: the card shows with the saved line; go online, sign out: the entry is gone. Record it.

**Gotchas:** the worker is served with `no-cache`, so a new version installs on the next visit; the harness must test the rendered file (with `__VERSION__` and `__PRECACHE__` filled in), not the template.

**Commit:** `feat(members): member card works offline, removed at sign-out [S3.15]`

---

## S3.16 Re-check scheduling

**Goal:** membership is checked again on a schedule (default yearly) and when the union uploads a new list, as the union chooses; a member who is not on the new list or not re-confirmed keeps their card for a grace period while the union decides, then their card stops and they can confirm again (MEM-04 re-check, MEM-09).

**Create**
```
modules/Members/src/Actions/RecheckMember.php
modules/Members/src/Actions/LapseMember.php
modules/Members/src/Jobs/RecheckDueMembers.php            daily
modules/Members/src/Jobs/LapseOverdueRechecks.php         daily
modules/Members/src/Notifications/RecheckDueNotice.php
modules/Members/src/Notifications/MemberLapsedNotice.php
```

**Change**
- `RematchAfterListChange`: when `members.recheck_on_list_upload` is on at the list's organisation, runs `RecheckMember` (source `list`) for every confirmed member in the list's tree whose `verified_method` is `list_match` or `recheck`, before counting.
- `modules/Members/module.php`: schedule `RecheckDueMembers` daily 03:20 and `LapseOverdueRechecks` daily 03:50 (Africa/Lagos); notifications `members.recheck_due`, `members.lapsed`.
- Settings (scopes `['platform', 'union']`, lockable, group `members.membership`): `members.recheck_on_list_upload` (Boolean, true), `members.recheck_grace_days` (Integer, 30, 7–180).
- Home and Card status lines for an open re-check (S3.17 shows it on Home; here on the Card tab): `members.card.rechecking` "Your union is checking your membership again. Your card still works."
- `docs/CONFIGURATION.md` §14, `docs/MESSAGING.md` §6 (types as built).

**Spec**
- `RecheckMember::handle(Member $member, string $source): MemberVerification` (`$source` `due` or `list`; actor `'system'`): member must be confirmed and have no open review (else returns the open one). Runs `MemberMatcher` with the member's stored hash and surname: outcome `approve` (reason `matched` or `surname_close` under `close`, or `retired_on_list`) → verification `method recheck`, `result approved`, member `recheck_due_at` moved on by `recheck_months` from now, status kept (retired stays retired; a list row marked retired turns a verified member retired); otherwise an open review row `method recheck` with reason `not_on_new_list` (source list, not on it), the matcher's mismatch reason, or `recheck_due` (no list, or the member was confirmed by payslip), and `RecheckDueNotice` ("`members.sms.recheck_due`: :brand: :union is checking your membership again. Your card still works. Open the app if they ask for a payslip photo."). The member stays confirmed while the review is open.
- `RecheckDueMembers`: confirmed members with `recheck_due_at <= now()` and no open review, `chunkById(500)`, each `RecheckMember('due')`. `recheck_months = 0` at the organisation → `recheck_due_at` is null, never picked.
- `LapseOverdueRechecks`: open reviews with `method recheck` older than `members.recheck_grace_days` (at the member's organisation) → `LapseMember`: member `lapsed`, the review `rejected` with `RejectReason::RecheckExpired`, audit `members.member.lapsed` (meta `reason`), `MemberLapsedNotice` (`members.sms.lapsed`: ":brand: :union could not confirm you're still a member, so your card has stopped. Open the app to confirm again."). A union admin approving the review before then keeps the member confirmed (`ApproveMember` moves `recheck_due_at`).
- A lapsed member sees the lapsed card state and can prove again (`SubmitStaffNumber` and `SubmitPayslip` accept lapsed members; numbers stay as issued).
- Retired members (MEM-09): `members.retired_access` off at the organisation → standing `Lapsed` at once (S3.02 rule); turning it on again restores access with no other change.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Recheck/RecheckMemberTest.php` | still on the list: approved, next check moved on, no text · not on the new list: open review `not_on_new_list`, text sent, still confirmed · payslip member with no list: `recheck_due` review · a row marked retired turns the member retired · an open review is not duplicated |
| `modules/Members/tests/Feature/Recheck/RecheckDueMembersTest.php` | picks only due confirmed members · `recheck_months` 0 at the union means never · chunked |
| `modules/Members/tests/Feature/Recheck/RecheckOnListUploadTest.php` | activating a list re-checks list-matched members of that tree when on · off at the union: nothing · payslip members are not re-checked by a list |
| `modules/Members/tests/Feature/Recheck/LapseOverdueRechecksTest.php` | lapses after the grace days, not before · text and audit · approving in time keeps the member confirmed · lapsed member can prove again and keeps the member ID |
| `modules/Members/tests/Feature/Recheck/RetiredAccessTest.php` | retired member confirmed with access on, lapsed standing with it off, back on restores |

**Verify**
```bash
php artisan test --filter='Recheck|Lapse|RetiredAccess'   # all pass
php artisan schedule:list                                  # both jobs listed
composer check                                             # green
```

**Commit:** `feat(members): yearly and list re-checks with a grace period [S3.16]`

---

## S3.17 Home with the savings record, and the Me screen

**Goal:** Home greets the member, shows their union and branch, their standing when there is something to do, and the savings record with real figures (all zero until purchases and deals exist: M5, M6) (MEM-06); Me shows who they are and the settings list in the prototype's order. Screens: prototype **Home** (`SCREENS.home`, the `book` section) and **Me** (`meBody`).

**Create**
```
modules/Members/src/Savings/SavingsSource.php          interface: summary(User $user): SavingsSummary
modules/Members/src/Savings/SavingsSummary.php         readonly: Money $thisMonth, Money $sinceJoining, list<SavingsMonth> $months
modules/Members/src/Savings/SavingsMonth.php           readonly: string $label, Money $saved
modules/Members/src/Savings/NoSavingsYet.php           zeros, bound until M6
modules/Members/src/Support/MeMenu.php                 rows of the Me screen
resources/views/components/ui/bar-chart.blade.php      hand-written SVG bars + table
modules/Members/resources/views/partials/standing-card.blade.php
```

**Change**
- `MembersServiceProvider`: binds `SavingsSource` to `NoSavingsYet`.
- `TabController::home()` and `me()`, `tabs/home.blade.php`, `tabs/me.blade.php`.
- `resources/css/components.css`: port `.book`, `.stamp`, `.book-foot`, `.bars` from the prototype.
- `DESIGN.md` §5 (`bar-chart` as built). `ui-copy.md` §9 (`members.home.*`, `members.me.*`).

**Spec**
- `NoSavingsYet::summary()`: `thisMonth` and `sinceJoining` `Money::kobo(0)`; `months` = the last 6 calendar months up to this one in Africa/Lagos, labels the short month name in the app locale (`Jun`… via `Carbon::translatedFormat('M')`), each 0. M6 binds a source that reads orders and redemptions.
- `x-ui.bar-chart` props `items` (list of `{label, value: int, display: string}`), `caption`: inline SVG (`viewBox` 0 0 264 84, `aria-hidden`), one bar per item with a 4 px minimum height, only the last bar at full ink with its value label, a `<title>` per bar, and a `table.sr` with a caption and rows (DESIGN §9: charts have a table). No inline `style` (heights are SVG attributes).
- Home (`Verified` and every other standing that reaches Home): `h1` `members.home.hello` "Hello, :name" (first word of `users.name`; `members.home.hello_anon` when null); muted line ":union · :branch" when there is a member row. `standing-card` partial: `Pending` → card `members.home.pending` "Your union is checking your details." link "See where it is"; `Rejected` → `members.home.rejected` "Your union could not confirm you." link "See what you can do"; `Lapsed` → `members.home.lapsed` "Your card has stopped." link "Confirm you're still a member"; an open re-check → `members.card.rechecking`. Then the savings book: micro `members.home.saved_month` "You saved this month", display figure `money()->format()` in `.hl` (`₦0`), `members.home.saved_total` ":amount saved since you joined", the bar chart (caption `members.home.chart_caption` "Money saved by month"), foot `members.home.wallet` "Wallet balance :amount" (₦0, the wallet arrives in M6) and link `members.home.history` "See history" (`/app/wallet`). The prototype's "Pay less for", "Closing soon" and "Near you" sections come with M5–M7 and are left out.
- `MeMenu::for(User $user): array{account: list<MenuRow>, settings: list<MenuRow>}` (`MenuRow` readonly: key, icon, title, meta, href). Account rows in prototype order, each added by its slice: `card` (Verified: "Member card", meta member ID, `/app/card`), `family` (S3.18), `invite` (S3.19). Settings rows: `messages` (S3.20), `security` ("Security and devices", meta device count, existing), `data` (S3.20), `language` (existing), and the appearance radios and sign-out button stay as built in M2.
- Me: header row with `x-ui.avatar` (initials of `users.name`), name (`h2`; "Your account" when null), ":union · :branch", badge by standing (`members.status.badge.verified` "Confirmed member" success, `.retired` "Retired member" success, `.pending` "Waiting for your union" info, `.rejected` "Not confirmed" warning, `.lapsed` "Card stopped" warning; none for `None`); then the two lists from `MeMenu` (the account list only when it has rows), appearance, sign out. The prototype's Help rows (help centre, messages) arrive in M8 and M9.
- Home and Me together run at most 8 queries for a verified member.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/HomeScreenTest.php` | greeting with first name and union · zero figures as `₦0` · 6 month labels ending this month in Lagos time · chart has the table for screen readers and no inline style · standing card per standing (pending, rejected, lapsed, re-check) · Hausa locale month labels · query count below 8 |
| `modules/Members/tests/Feature/MeScreenTest.php` | avatar initials, name, union line and badge per standing · Member card row only when verified · settings rows in order · sign out still works · query count below 8 |
| `tests/Feature/Components/BarChartTest.php` | bars per item, last bar labelled, minimum height for zero, `aria-hidden` SVG, table with caption |
| `modules/Members/tests/Unit/NoSavingsYetTest.php` | zeros and six months across a year boundary |

**Verify**
```bash
npm run build && npm run budget                      # under budget
php artisan test --filter='HomeScreen|MeScreen|BarChart|NoSavingsYet|MemberShell'   # all pass
composer check                                       # green
```
Browser: Home and Me at 360 px, light and dark, 200% text. Compare with the prototype's Home (savings book) and Me.

**Commit:** `feat(members): home with the savings record and the Me screen [S3.17]`

---
## S3.18 Family members (MEM-05)

**Goal:** a confirmed member adds family members by phone number, up to a limit their union sets; a family member signs in with their own phone and can use deals and member prices, but never sees the member's card, wallet, history, messages or settings; removing them ends their access at once (MEM-05 acceptance, THREAT-MODEL T26, ADR-035). No prototype screen for the list: built from the prototype's list, form and sheet patterns (Security and devices, Invite a co-worker) and the copy in ui-copy §9.

**Create**
```
modules/Members/database/migrations/2026_12_17_000001_create_dependants_table.php
modules/Members/database/factories/DependantFactory.php
modules/Members/src/Models/Dependant.php
modules/Members/src/Enums/DependantStatus.php           invited, active, removed
modules/Members/src/Enums/DependantRelation.php         spouse, child, parent, other
modules/Members/src/Enums/DependantRemoval.php          by_member, joined, member_ended
modules/Members/src/Data/FamilyInvite.php
modules/Members/src/Actions/AddFamilyMember.php
modules/Members/src/Actions/RemoveFamilyMember.php
modules/Members/src/Actions/ClaimFamilyInvite.php
modules/Members/src/Listeners/ClaimFamilyInviteOnSignIn.php    on Illuminate\Auth\Events\Login, not queued
modules/Members/src/Listeners/EndFamilyAccess.php              on MemberLapsed, MemberRejected, account deletion
modules/Members/src/Events/MemberLapsed.php
modules/Members/src/Exceptions/FamilyRefused.php               reason: limit_reached, phone_is_member, phone_taken, own_phone, family_off
modules/Members/src/Notifications/FamilyInvitedNotice.php      SMS on demand
modules/Members/src/Notifications/FamilyRemovedNotice.php
modules/Members/src/Http/Controllers/FamilyController.php      index, store, remove
modules/Members/src/Policies/DependantPolicy.php
modules/Members/resources/views/family/index.blade.php          layouts.app, pushed screen
```

**Change**
- `MemberStanding`: `Family` used. `MemberAccess::standing()`: a user with no member row (or a rejected one) and an `active` dependant row whose member is confirmed → `Family`; `MemberAccess::familyOf(User $user): ?Member` (the member who added them).
- `LapseMember` dispatches `MemberLapsed`. Manifest events: `Login => [ClaimFamilyInviteOnSignIn]`, `MemberLapsed => [EndFamilyAccess]`, `MemberRejected => [EndFamilyAccess]`.
- `SubmitStaffNumber` and `SubmitPayslip`: a family member who sends their own proof has their dependant rows removed (`joined`) in the same transaction.
- Card tab: `Family` → empty state `members.card.family` "The member card belongs to :name, who added you. You can use deals with your own phone." Me: the `Family` user gets no account rows, no family or invite rows; a badge `members.status.badge.family` "Family member".
- Routes (`member-app`, plus `member.verified`): `GET /app/me/family` (`members.family`), `POST /app/me/family` (`members.family.store`), `POST /app/me/family/{dependant:ulid}/remove` (`members.family.remove`).
- `MeMenu`: account row `family` "Family members", meta `members.family.meta` ":count of :max added".
- Settings: `members.family_max` (Integer, 4, 0–10, `['platform', 'union']`, lockable; 0 = family members off).
- `docs/SECURITY.md` §1 and §3 (family members as built), `docs/DATA-MODEL.md` (`dependants`), `docs/THREAT-MODEL.md` T26.

**Spec**
- `dependants`: `id`, `ulid` unique, `member_id` FK members cascade, `user_id` nullable FK users null on delete (set when they first sign in), `name` varchar(80), `phone_hash` char(64), `relation` text (check), `status` text default `invited` (check), `invited_at`, `activated_at` nullable, `removed_at` nullable, `removed_reason` text nullable (check), timestamps. Unique (`member_id`, `phone_hash`); partial unique (`phone_hash`) where `status in ('invited','active')`: one phone can be a live family member of one member only. The phone number itself is not stored.
- `AddFamilyMember::handle(Member $member, FamilyInvite $invite): Dependant` — `$invite`: name (1–80), `PhoneNumber` (Nigerian mobile, `PhoneNumberRule`), relation. Refusals (`FamilyRefused`): `family_max` at the member's organisation is 0 → `family_off`; live rows (invited and active) at the limit → `limit_reached`; the phone is the member's own → `own_phone`; the phone belongs to a user with a member row that is pending, verified, retired or lapsed → `phone_is_member`; a live row elsewhere → `phone_taken` (the message does not say whose). A removed row for the same phone and member is reused (status back to `invited`). Audit `members.dependant.added` (subject the dependant, meta `relation`; no name, no phone). After commit `FamilyInvitedNotice` to the number on demand (`Notification::route('sms', $e164)`): `members.sms.family_invited` ":brand: :name added you as a family member. Sign in at :host with this number to use member deals." (`:host` = the app host from `config('app.url')`, as text; no path).
- `ClaimFamilyInvite::handle(User $user): ?Dependant` (run by the `Login` listener for member-type users): finds an `invited` row by `phone_hash`, its member confirmed → sets `user_id`, `active`, `activated_at`. A user who has their own pending or confirmed member row is not claimed.
- `RemoveFamilyMember::handle(Member $member, Dependant $dependant, DependantRemoval $reason): void` — own dependant (policy); status `removed`, `removed_at`, `removed_reason`; when it has a `user_id`, every device of that user gets `signed_out_at = now` and `token_hash = null` (`TrackMemberDevice` ends their session on the next request, ADR-026); audit `members.dependant.removed` (meta `reason`); `FamilyRemovedNotice` to the family user when `by_member` (`members.sms.family_removed` ":brand: :name removed you as a family member. You can no longer use member deals here."). `EndFamilyAccess` runs it with `member_ended` for every live row of a member who lapsed, was rejected or deleted their account.
- Family screen (pushed, back to `/app/me`): `h1` `members.family.title` "Family members", lead `members.family.body` "Add up to :max people. They can use deals and buy at member prices. They cannot see your wallet or history."; a ruled `x-ui.list` of live rows: name, meta relation and status (`members.family.status.invited` "Invited · Not signed in yet", `.active` "Can use deals"), trailing outline small button `members.family.remove` "Remove" in a POST form (no-JS) with an `x-ui.sheet` confirmation when JavaScript runs: `members.family.remove_title` "Remove :name?" and `members.family.remove_body` "They can no longer use member deals. You can add them again later." (buttons "Remove :name" / "Keep"); a card `members.family.what` "What family members can and cannot do" with two short lists (`members.family.can.*`: "Use deals at shops", "Buy airtime, data and bills at member prices"; `members.family.cannot.*`: "See your member card", "See your wallet or history", "See your messages or settings"); the add form (shown below the limit): `members.family.name` "Their name", `members.family.phone` "Their phone number" (`type="tel"`, prefix `+234`, hint "Like 0803 412 7756"), `members.family.relation` "They are your" (native select: "Husband or wife", "Child", "Parent", "Other family"), button `members.family.add` "Add a family member"; at the limit: `members.family.limit` "You have added :max family members. Remove one to add someone else."; `x-ui.trust-note` `members.family.trust` "We text them to say you added them. We never show them your details."
- Rules a test can check (MEM-05 acceptance): a family user's standing is `Family`; `/app/card` shows the family empty state, never the member's card; `/app/me/family` and `/app/me/invite` are 403 for them (`member.verified`); the Me screen shows none of the member's rows; the wallet and inbox pages that arrive later use the same standing (M6, M8 plans must keep this). Deals and member prices are M5 and M6: their plans read `MemberAccess::standing()` and allow `Family`.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Family/AddFamilyMemberTest.php` | adds and texts the number with the member's first name and host, no link path · stores only the phone hash · limit from the union setting · 0 turns it off · own phone, a member's phone and a phone already added elsewhere refused · removed then added again reuses the row · audited without name or phone |
| `modules/Members/tests/Feature/Family/FamilySignInTest.php` | the invited person signs in with their phone (fake SMS code): row active, standing Family · Card shows the family state, not the member's card · family and invite pages 403 · Me shows the family badge and no member rows · a person with their own confirmed member row is not claimed |
| `modules/Members/tests/Feature/Family/RemoveFamilyMemberTest.php` | removal ends the family user's session on the next request (`SignsInOnDevices`) and texts them · another member's dependant 404 · member lapses or is rejected: every family member's access ends · a family member who proves their own membership is removed with `joined` |
| `modules/Members/tests/Feature/Family/FamilyScreenTest.php` | list, statuses, what they can and cannot do, add form below the limit, limit message at it · no-JS remove form · help key · query count below 8 |

**Verify**
```bash
php artisan migrate                           # dependants
php artisan test --filter='Family'            # all pass
composer check                                # green
```
Browser: two browser profiles: the member adds the second phone; the second signs in (fake outbox), sees deals and no card; the member removes them; the second is bounced. 360 px, light and dark.

**Commit:** `feat(members): family members with limits and removal that ends access [S3.18]`

---

## S3.19 Referrals with rewards recorded as pending

**Goal:** a confirmed member shares an invite link; a co-worker who joins through it and is confirmed counts as a referral with a reward recorded as pending for both, at the amount set by the owner, with abuse checks (MEM-07, THREAT-MODEL T15). Rewards are paid into wallets in M6 (`reward_tx_id`). Screen: prototype **Invite a co-worker** (`SCREENS.invite`).

**Create**
```
modules/Members/database/migrations/2026_12_17_000002_create_referrals_table.php
modules/Members/database/migrations/2026_12_17_000003_add_referral_columns_to_members_table.php
modules/Members/src/Models/Referral.php
modules/Members/src/Enums/ReferralStatus.php            joined, confirmed, rewarded, void
modules/Members/src/Enums/ReferralVoid.php              same_device, cap, referrer_ended, account_deleted
modules/Members/src/Support/ReferralCookie.php          name ref, encrypted, 30 days
modules/Members/src/Actions/EnsureReferralCode.php
modules/Members/src/Actions/AttachReferral.php
modules/Members/src/Listeners/ConfirmReferral.php       on MemberVerified
modules/Members/src/Listeners/VoidReferrals.php         on MemberLapsed (S3.21 adds AccountDeleted)
modules/Members/src/Http/Controllers/ReferralController.php    open (/j/{code}), invite (screen)
modules/Members/resources/views/invite.blade.php        layouts.app, pushed screen
```

**Change**
- Routes: `GET /j/{code}` (`members.referral.open`, web, `throttle:referral-open`, code `[0-9A-HJKMNP-TV-Z]{8}`), `GET /app/me/invite` (`members.invite`, `member-app` + `member.verified`).
- `MembersServiceProvider`: named limiter `referral-open` (30 a minute per address).
- `ProveController@store` and `@storePayslip`: after a successful submission, `AttachReferral` with the `ref` cookie value (then the cookie is forgotten).
- Manifest events: `MemberVerified => [ConfirmReferral]`, `MemberLapsed` adds `VoidReferrals`.
- `MeMenu`: account row `invite` "Invite a co-worker", meta `members.invite.meta` "You both get :amount", only when `members.referrals_enabled`.
- Settings (platform, group `members.referrals`): `members.referrals_enabled` (Boolean, true), `members.referral_reward_kobo` (Money, 20000, 0–10000000), `members.referral.max_per_month` (Integer, 20, 1–1000).
- `resources/svg/icons/`: `gift`, `share`. `docs/DATA-MODEL.md` (`referrals`, members columns), `docs/THREAT-MODEL.md` T15 (M3 part as built).

**Spec**
- `members` add: `referral_code` char(8) nullable unique, `referred_by_member_id` nullable FK members null on delete.
- `referrals`: `id`, `ulid` unique, `referrer_member_id` FK members cascade, `referred_user_id` FK users cascade unique (one referral per person, ever), `status` text default `joined` (check), `void_reason` text nullable (check), `reward_kobo` bigint not null (the amount when recorded, for each side), `reward_tx_id` bigint nullable (the M6 ledger transaction; no FK until the ledger exists), `confirmed_at` nullable, timestamps. Index (`referrer_member_id`, `status`, `created_at`).
- `EnsureReferralCode::handle(Member $member): string` — 8 Crockford base32 characters (`random_int`), retried on a clash, set once. No name or number in the code (personal data never in URLs).
- `GET /j/{code}`: referrals on, a confirmed member holds the code → queue the `ref` cookie (encrypted, HttpOnly, SameSite Lax, 30 days) and redirect to `/welcome`; any other case redirects to `/welcome` with no cookie (same response, so codes cannot be tested).
- `AttachReferral::handle(Member $referred, string $code): ?Referral` — ignored (null) when: referrals off, the code is unknown or its member not confirmed, it is the person's own code, or the person already has a referral row. Otherwise `referred_by_member_id` set and a `referrals` row `joined` with `reward_kobo = members.referral_reward_kobo`. Void at once, still recorded, when: the referrer and the referred user share a `devices.device_hash` (`same_device`), or the referrer already has `max_per_month` rows created this Lagos month (`cap`).
- `ConfirmReferral` (on `MemberVerified`, queued on `default`): the referred member's `joined` row → `confirmed`, `confirmed_at` (a void row stays void). `VoidReferrals` (on `MemberLapsed`): the lapsed member's `joined` rows as referrer become void `referrer_ended`; S3.21 also runs it on `AccountDeleted` with `account_deleted`.
- Rewards are not money yet: no ledger entry, no wallet. M6 posts a reward for each confirmed row when the referred member makes a first purchase (the condition in CONFIGURATION §7), sets `reward_tx_id` and `rewarded`.
- Invite screen (pushed, back to `/app/me`): tile `gift` (accent, large), `h2` `members.invite.title` "You both get :amount", lead `members.invite.body` "When a co-worker joins and makes a first purchase, we add :amount to each wallet."; card with `members.invite.your_link` "Your invite link", `x-ui.copy-row` with the full link (`url('/j/'.$code)`), a link styled as primary button with the share icon `members.invite.share` "Share on WhatsApp" (`https://wa.me/?text=` + URL-encoded `members.invite.message` "Join me on :brand. Union members save on airtime, data and shopping: :link"); card `x-ui.key-value`: `members.invite.joined` "Joined" (rows not void), `members.invite.confirmed` "Confirmed by their union", `members.invite.waiting` "Rewards waiting" (confirmed × reward, `money()`); small text `members.invite.rules` "Your co-worker must be in a union that works with us. 1 reward for each person." Hidden (404) when referrals are off.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Referrals/ReferralLinkTest.php` | a good code sets the cookie and redirects to welcome · unknown code, unconfirmed referrer and referrals off give the same redirect with no cookie · the route is limited (31st request 429) · the code has no name in it |
| `modules/Members/tests/Feature/Referrals/AttachReferralTest.php` | joining with the cookie records `joined` with the reward amount · own code ignored · second referral for a person ignored · same device recorded as void · the 21st this month recorded as void (cap) · the cookie is forgotten |
| `modules/Members/tests/Feature/Referrals/ConfirmReferralTest.php` | confirmed when the union approves · a void row stays void · referrer lapses: joined rows void · no ledger or wallet rows exist |
| `modules/Members/tests/Feature/Referrals/InviteScreenTest.php` | link, copy row, WhatsApp link encoded, counts and rewards waiting · family users and unconfirmed members 403 · off → 404 · query count below 8 |

**Verify**
```bash
php artisan migrate                           # referrals, members columns
php artisan test --filter='Referral|InviteScreen'   # all pass
composer check                                # green
```

**Commit:** `feat(members): referrals with pending rewards and abuse checks [S3.19]`

---

## S3.20 Privacy tools I: message choices, confirm it's you, download my data, correction requests, data requests in admin

**Goal:** members change their message choices at any time (as easy as giving them), download a file of their data, and ask for a correction; sensitive member actions ask for a fresh text-message code; compliance staff see every data request with its due date (MEM-08, SECURITY §5, THREAT-MODEL T3 re-checks, ADR-036). Screens: prototype **Your data** (`SCREENS.privacy`) and the joining **Choose what we send you** pattern.

**Create**
```
modules/Members/database/migrations/2026_12_18_000001_create_data_requests_table.php
modules/Members/src/Models/DataRequest.php
modules/Members/src/Enums/DataRequestType.php          export, delete, correct
modules/Members/src/Enums/DataRequestStatus.php        received, in_progress, completed, refused
modules/Members/src/Support/MemberReauth.php           session key members.reauth_at
modules/Members/src/Http/Controllers/ConfirmController.php       show, send, check
modules/Members/src/Http/Controllers/ConsentsController.php      show, store
modules/Members/src/Http/Controllers/PrivacyController.php       show, who, export, download, correct, storeCorrection
modules/Members/src/Actions/RequestDataExport.php
modules/Members/src/Actions/BuildDataExport.php                  used by the job
modules/Members/src/Jobs/BuildDataExportJob.php
modules/Members/src/Actions/RequestCorrection.php
modules/Members/src/Actions/DecideDataRequest.php
modules/Members/src/Notifications/DataExportReady.php
modules/Members/src/Panels/Admin/Resources/DataRequestResource.php (+ List and View pages)
modules/Members/resources/views/me/{messages,privacy,who,correct,confirm}.blade.php
```

**Change**
- Routes (`member-app`): `GET|POST /app/me/messages` (`members.consents`, `.store`), `GET /app/me/data` (`members.privacy`), `GET /app/me/data/who` (`members.privacy.who`), `POST /app/me/data/export` (`members.privacy.export`), `GET /app/me/data/exports/{dataRequest:ulid}` (`members.privacy.download`), `GET|POST /app/me/data/correct` (`members.privacy.correct`, `.store`), `GET /app/me/confirm` (`members.confirm`), `POST /app/me/confirm/send`, `POST /app/me/confirm` (`members.confirm.check`).
- `modules/Members/module.php`: `panels.admin: [DataRequestResource]`; notifications `members.data_export.ready`; help keys `members.me.messages`, `members.privacy`, `members.privacy.who`, `members.privacy.correct`, `members.confirm`, `members.admin.data_requests`.
- `MeMenu`: settings rows `messages` "Choose what we send you" (meta `members.me.messages_meta` "Deals, union news, programmes") first and `data` "Your data" (meta "Download or delete") after security.
- Settings (platform, group `members.privacy`): `members.privacy.request_days` (Integer, 30, 1–30: the due date for a request), `members.privacy.export_keep_days` (Integer, 7, 1–30), `members.reauth_minutes` (Integer, 10, 1–60). These replace the catalogue's `privacy.data_request_days` (the key prefix must be the module key); `docs/CONFIGURATION.md` §14 is updated.
- `resources/svg/icons/`: `bell`, `eye`, `download`, `file`.
- ADR-036. `docs/SECURITY.md` §1 (member re-checks), §5 (rights as built), `docs/DATA-MODEL.md` (`data_requests` moved under Organisations and members, as built), `docs/THREAT-MODEL.md` T3, T18.

**Spec**
- `data_requests`: `id`, `ulid` unique, `user_id` FK users cascade, `type` text (check), `status` text default `received` (check), `details` text nullable (encrypted cast: the member's correction text, max 1,000), `due_at` timestamptz, `completed_at` nullable, `handled_by` nullable FK users null on delete, `note` varchar(1000) nullable (staff reply), `file_media_id` nullable FK media null on delete, timestamps. Indexes (`status`, `due_at`), (`user_id`, `created_at`). Platform data (no `OrgScope`).
- `MemberReauth`: `fresh(Request $request): bool` (`members.reauth_at` within `members.reauth_minutes`), `require(Request $request, string $back): ?RedirectResponse` (to `/app/me/confirm?back=` a local path, checked with `SameHostBack`). Confirm page (`layouts.flow`): `h1` `members.confirm.title` "Check it's you", lead `members.confirm.body` "We'll text a code to :phone. Enter it to carry on." (`phone_display`), button `members.confirm.send` "Send code" → `RequestSignInCode` for the member's own phone (same limits as sign-in); then `x-ui.code-input` and `members.confirm.button` "Confirm" → `CheckSignInCode`; the returned user must be the signed-in user (else sign out, as a mismatch should never happen); sets `members.reauth_at` and redirects to `back`. Refusals and failures use `SignInMessages`. The code SMS text is the M2 sign-in text (it says it is a code for this phone).
- Message choices (`/app/me/messages`, pushed screen): the three marketing checkboxes from the joining step, ticked from `Consent::current`, Save → `RecordConsent` (source `settings`) for each change (ticking or unticking); toast `members.consents.saved` "Saved. We'll send you only what you ticked."; banner `members.consent.always`. The categories × channels table of the prototype's Choose what we send you arrives with preferences in M8 and replaces this page.
- Your data (`/app/me/data`, pushed screen): `x-ui.list` rows: `members.privacy.download` "Download my data" (meta `members.privacy.download_meta` "We make a file for you, usually within a few minutes", a POST button), the latest export when ready (`members.privacy.ready` "Your file is ready until :date", link to download), `members.privacy.who` "Who can see my data" (meta "You, your union and us. Shops see your first name only.", link to `/app/me/data/who`), `members.privacy.correct` "Ask us to correct something" (link); a card `members.privacy.delete_title` "Delete my account" with `members.privacy.delete_body` "We delete your details within 30 days. By law we keep payment records for 6 years, without your name." and an outline button "Delete my account" (S3.21 builds the action; this slice links to `/app/me/data/delete`, 404 until then); small text `members.privacy.questions` "Questions about your data? Write to our data protection officer from Contact us." (link `/app/contact`).
- Who can see my data (`/app/me/data/who`): plain-language page from lang keys: what we hold (phone, name, union, branch, member ID, staff number, payslip photo until 30 days after the decision), who sees it (you; admins of your union and branch: name, branch, masked staff number, your payslip while they decide; our staff when helping you; shops: your first name only, from M5), how long (SECURITY §6 periods, read from settings where they are settings).
- `RequestDataExport::handle(User $user): DataRequest` — needs `MemberReauth::fresh` (the controller redirects first); refused (`members.privacy.export_recent` "You asked for your data in the last day. Your file is on this page when it's ready.") when a request of type export was made in the last 24 hours; row `export`, `received`, `due_at = now + request_days`; audit `members.data_request.created` (meta `type`); dispatches `BuildDataExportJob` (queue `bulk`).
- `BuildDataExport::handle(DataRequest $request): void` — a JSON document (pretty printed, UTF-8): `account` (name, phone national format, language, theme, joined date), `membership` (union, branch, member ID, card number, status, confirmed date, next check, staff number in full: it is the person's own data), `verifications` (method, result, reason, dates; no photos), `consents` (purpose, granted, version, source, date), `devices` (label, kind, last used; no addresses), `family` (name, relation, status), `referrals` (counts and statuses), `data_requests` (type, status, dates). Stored with `StorePrivateFile` (purpose `data_export`, owner the request, `expires_at = now + export_keep_days`), request `completed`, `completed_at`; audit `members.data_request.completed`; `DataExportReady` (database and SMS: `members.sms.export_ready` ":brand: your data file is ready. In the app go to Me, then Your data. It is there for :days days.").
- Download: own request (policy), `completed`, file not expired; needs `MemberReauth::fresh`; `PrivateFileResponse` attachment `my-data.json`.
- `RequestCorrection::handle(User $user, string $details): DataRequest` — `correct`, `received`, encrypted details; at most 3 open correction requests; audit `members.data_request.created`; toast `members.privacy.correct_sent` "We've got your request. We'll reply by text within :days days." Staff are told through the admin list (no email in M3).
- `DataRequestResource` (admin, nav group "People", label "Data requests", `members.data_requests.manage`, platform permission; `PlatformPermission` check): table type, status badge, due date with an "Overdue" badge, received date, member masked phone (`Mask::phone`), handled by; filters type and status (native); view page shows the correction details (decrypted) and actions for `correct` rows: **Mark in progress**, **Complete** (note required), **Refuse** (note required) → `DecideDataRequest::handle(User $actor, DataRequest $request, DataRequestStatus $status, ?string $note)` (audit `members.data_request.completed` or `.refused`, meta `type`); the member gets the note by SMS (`members.sms.request_answered` ":brand: we've answered your data request. Open the app: Me, then Your data."). Export and delete rows are read-only there (they run by themselves). Opening the list needs no re-authentication (it is not an export: no file leaves the platform); decisions are audited.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Privacy/MessageChoicesTest.php` | shows current choices · unticking records a withdrawal row · ticking records a grant · no change, no row · source `settings` |
| `modules/Members/tests/Feature/Privacy/ConfirmItsYouTest.php` | export without a fresh check goes to the confirm page with `back` · sends a code to the member's phone (fake SMS) · the right code sets the check and returns to `back` · an outside `back` is refused · the check runs out after `reauth_minutes` |
| `modules/Members/tests/Feature/Privacy/DataExportTest.php` | request recorded with due date and audited · the job writes the JSON with each section, the full staff number and no device addresses, private media expiring after 7 days, texts the member · a second request within a day refused · download needs the check, is own only (another member's ulid 404), attachment and no-store · after expiry 404 |
| `modules/Members/tests/Feature/Privacy/CorrectionRequestTest.php` | stored encrypted with a due date · at most 3 open · audited |
| `modules/Members/tests/Feature/Privacy/DataRequestResourceTest.php` | needs `members.data_requests.manage` (Compliance has it) · masked phone in the list · overdue badge · complete and refuse need a note, audit, text the member · export rows have no actions · query count below 10 with 25 requests |
| `modules/Members/tests/Feature/Privacy/PrivacyScreenTest.php` | rows, ready file link, who-can-see page text with settings values, help keys |

**Verify**
```bash
php artisan migrate                          # data_requests
php artisan test --filter='Privacy|MessageChoices|ConfirmItsYou|DataExport|CorrectionRequest|DataRequestResource'   # all pass
composer check                               # green
```
Browser: message choices, download my data with the confirm step (fake outbox), the JSON file, the admin data requests list under the CSP. 360 px, light and dark.

**Commit:** `feat(members): message choices, confirm it's you, download my data and data requests [S3.20]`

---

## S3.21 Privacy tools II: delete my account, anonymisation, inactive accounts

**Goal:** a member deletes their account in two steps; it stops working at once and their personal details are removed by a daily job within the promised 30 days, keeping only what the law requires without their name; accounts unused for 24 months are warned, then removed the same way (MEM-08, SECURITY §6, ADR-036). Screen: prototype **Your data** delete card and its `delete` sheet.

**Create**
```
modules/Members/src/Actions/DeleteMemberAccount.php
modules/Members/src/Actions/AnonymiseAccount.php
modules/Members/src/Jobs/AnonymiseDeletedAccounts.php      daily
modules/Members/src/Jobs/WarnAndRemoveInactiveAccounts.php daily
modules/Members/src/Events/AccountDeleted.php
modules/Members/src/Notifications/InactiveAccountWarning.php
modules/Members/resources/views/me/delete.blade.php         layouts.flow
```

**Change**
- Routes (`member-app`): `GET /app/me/data/delete` (`members.privacy.delete`), `POST /app/me/data/delete` (`members.privacy.delete.store`).
- `modules/Members/module.php`: schedule `AnonymiseDeletedAccounts` daily 04:10 and `WarnAndRemoveInactiveAccounts` daily 04:40 (Africa/Lagos); events `AccountDeleted => [EndFamilyAccess, VoidReferrals]` (`EndFamilyAccess` finds the member by user id; `VoidReferrals` uses reason `account_deleted` for this event); notifications `members.inactive_warning`; help key `members.privacy.delete`.
- Settings (platform, group `members.privacy`): `members.privacy.inactive_warn_months` (Integer, 23, 6–119), `members.privacy.inactive_delete_months` (Integer, 24, 12–120; must be more than the warning: a rule on save). They replace the catalogue's `privacy.inactive_delete_months`.
- `docs/SECURITY.md` §6 (as built), `docs/DATA-MODEL.md` (what anonymisation clears).

**Spec**
- Delete page (no-JS fallback for the sheet; the sheet on Your data posts to the same route): `h1` `members.delete.title` "Delete your account?", body `members.delete.body` "You will lose your member card, saved deals and wallet balance. This cannot be undone." (the wallet sentence is kept; the balance is ₦0 until M6), the family line when the member has family members `members.delete.family` "Your family members will no longer be able to use member deals."; buttons `members.delete.confirm` "Delete account" (danger, POST) and `members.delete.keep` "Keep account" (outline, back to `/app/me/data`). Needs `MemberReauth::fresh` first.
- `DeleteMemberAccount::handle(User $user, Request $request): DataRequest` — in one transaction: `data_requests` row `delete`, `received`, `due_at = now + 30 days` (`members.privacy.request_days`); user status `deleted`; every device signed out (`signed_out_at`, `token_hash` null); audit `members.account.deletion_requested`; after commit `AccountDeleted(userId)`; then `SignOutMember` for this browser. The response goes to `/welcome` with toast `members.delete.done` "Your account will be deleted within 30 days." A deleted user cannot sign in (M2: `deleted` is `AccountClosed`).
- `AnonymiseAccount::handle(User $user): void` — in one transaction: `users`: `name`, `email`, `phone_e164`, `phone_hash`, `app_pin_hash`, `remember_token` null, `locale` default, `deleted_at = now`, status stays `deleted`; `members`: `staff_no`, `staff_no_hash`, `surname`, `referral_code` null, `meta` `{}`, status `lapsed` (member ID and card number kept: they are not personal on their own and are pseudonymous references for later money records); every evidence and export `media` of the user's verifications and requests: `expires_at = now` (purged by the media job); `member_verifications.note` null; `devices`, `sign_in_codes` (by `user_id`), database `notifications` and `consents` of the user deleted (consent proof is no longer needed once nothing is sent; `consents` refuses updates, not deletes); `dependants` rows where the user is the family member: `user_id` null, status removed; `dependants` rows the member added: `name` set to `''`, status removed; `data_requests.details` null; the delete request `completed`. Audit `members.account.anonymised` (subject the user, no personal data in the entry). The phone number can then be used to make a new account.
- `AnonymiseDeletedAccounts`: delete requests `received` (any age: the 30 days are a promise, the job runs daily), `chunkById(100)`, each `AnonymiseAccount`. One log line `members.anonymised` with the count.
- `WarnAndRemoveInactiveAccounts` (member-type users with status active only; staff, union and partner users are never touched). Inactive since = `last_seen_at`, or `created_at` when null. A warning is a database notification of type `InactiveAccountWarning` (sent by SMS and stored), so "warned" means such a notification created after the inactive-since time. Rules: inactive for `inactive_warn_months` and not warned → send `InactiveAccountWarning` (`members.sms.inactive_warning` ":brand: you have not used your account for a long time. Sign in within 30 days or we will delete it."); inactive for `inactive_delete_months` and warned at least 30 days ago → a `delete` data request row (`received`) and `AnonymiseAccount` at once. Signing in updates `last_seen_at` (M2), so a later warning time is needed again. `chunkById(500)`; one log line with the two counts.
- Money records: none exist in M3. M6 keeps orders and ledger rows (6 years) pointing at the anonymised `users.id` (SECURITY §6 "money records kept with a pseudonymous ID").

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/Privacy/DeleteAccountTest.php` | needs the confirm step · deleting signs out every device and this browser, records the request, audits, ends family access and voids joined referrals · the deleted phone cannot sign in · no-JS page and the sheet post to the same route |
| `modules/Members/tests/Feature/Privacy/AnonymiseAccountTest.php` | clears every listed field (assert each column) · keeps member ID and card number · payslip and export files purged by the media job afterwards · devices, codes, notifications and consents gone · family rows on both sides cleared · request completed · audit entry has no name, phone or staff number · the same phone can sign up again as a new member |
| `modules/Members/tests/Feature/Privacy/InactiveAccountsTest.php` | warned once at 23 months · not removed before 30 days after the warning · removed at 24 months after the warning · signing in after the warning stops removal · staff and union users never touched |

**Verify**
```bash
php artisan test --filter='DeleteAccount|AnonymiseAccount|InactiveAccounts'   # all pass
php artisan schedule:list                                                      # both jobs listed
composer check                                                                 # green
```

**Commit:** `feat(members): delete my account, anonymisation and inactive accounts [S3.21]`

---

## S3.22 Milestone close

**Steps**
1. Fresh clone of the branch into a temp folder with its own database (as in S2.13), `bash scripts/setup-env.sh`, test keys, `composer check` green. Then `composer audit --locked` and `npm audit --omit=dev --audit-level=high` clean.
2. `php artisan migrate:fresh --seed && php artisan cache:clear && php artisan platform:sync && php artisan platform:sync` (second run changes nothing) and `php artisan audit:verify` → OK. `php artisan schedule:list` lists the new jobs.
3. Manual smoke at 360 px in light and dark, keyboard only for the member screens, JavaScript off once for the joining flow (record results in PROGRESS.md), on a scratch database: as a union admin upload a CSV (and an XLSX if S3.06 is done) with 20 rows, map, check the report, use it; set the union's matching rule to `close` on the union settings page (or the admin organisation settings page if S3.08 is not done); as a new member (fake outbox) pick the union with a typo, prove with a listed staff number and surname (approved at once, text in the outbox, card shown), with a wrong surname (review), with a payslip photo (review); approve one and reject one with a reason from the approvals queue (bulk and single, payslip shown); see the rejected screen with the reason and ways forward; open the card offline (DevTools offline) and check the cache is gone after sign-out; add a family member and sign in as them in a second profile, then remove them; open an invite link in a third profile and join; change message choices; download my data (confirm step); delete an account and run `AnonymiseDeletedAccounts`; activate a new list and see a missing member get a re-check review. Change `brand.name` and `brand.code` and check: the joining screens, the member card (name, mark letter), new member IDs use the new code and old ones do not change, the confirmed, rejected, family, re-check and export texts (fake outbox), the union portal pages and the list emails.
4. Headless browser sweep of every new union portal and admin screen under the CSP (no console errors, no CSP reports), at 1280 and 360 px.
5. Docs match what was built: DATA-MODEL (members, member_verifications, member_lists, member_list_rows, media, consents, data_requests, dependants, referrals), ARCHITECTURE §2, §3, §10, §11, §13, SECURITY §1, §3–6, CONFIGURATION §3, §7, §14, MESSAGING §6 and §7 (types and consent as built), INTEGRATIONS §11 (QR as built), DESIGN §5, §8, THREAT-MODEL (T9, T15, T18, T26 status; review the threat table for M3 changes), ui-copy.md §9, AGENTS.md §5 (no new commands unless one was added).
6. PROGRESS.md: every M3 slice `done` with commit and test count; which environments ran the full gate; milestone status `done`.
7. Pull request from the M3 branch to `main` with the acceptance table, hosted CI (record the run), merge with a merge commit, tag `m3` if the owner has asked for tags by then, as in [README.md](README.md) §8.

**Done when:** all of the above, and the acceptance checks pass.

### M3 acceptance checks
| PRD ID | Check |
|---|---|
| MEM-02 | A person finds their union by part of its name, even with a typo, and picks a branch. A staff number and surname that match an active list row of their union are approved at once; a mismatch goes to the union's approvals queue; a payslip photo always goes to a person and is deleted automatically 30 days (setting) after the decision. A person the union cannot confirm sees the reason and can try again, send a payslip photo or contact us. |
| MEM-03 | Per union (and below, unless locked): auto-approve on a list match or never; surname exact or close; first name and branch rules; mismatch and not-on-list each go to review or reject. A staff number used by another member always goes to a person. |
| MEM-04 | A confirmed member has a card with name, union, branch, member ID `{brand code}-{state}-{number}`, valid-until date and a QR of a random card number, on the centre Card tab with a "Ready to show" section; the card opens offline from the one copy the service worker keeps, which is removed at sign-out and after `members.card.offline_days`. Membership is checked again yearly (setting) and when the union uploads a new list (setting), with a grace period before the card stops. |
| MEM-05 | A confirmed member adds up to `members.family_max` family members by phone; each signs in with their own phone, gets the Family standing, and cannot see the member's card, family, invite or settings pages; removing them ends their session on the next request. A phone can be a live family member of one member only. |
| MEM-06 | Home shows money saved this month, since joining and the last 6 months (₦0 until purchases and deals exist), with a chart that has a table for screen readers. |
| MEM-07 | A confirmed member shares an invite link with a random code; a co-worker who joins through it and is confirmed is recorded as a referral with the reward amount pending for both; own code, a second referral, the same device and more than the monthly cap do not earn. No money moves until M6. |
| MEM-08 | Members choose marketing messages (nothing ticked at joining), change them at any time, download a JSON file of their data after a code re-check, ask for a correction, and delete their account after a code re-check; personal details are removed by the daily job; inactive accounts are warned at 23 months and removed at 24. Compliance staff see every request with its due date. |
| MEM-09 | Retired members on the list are confirmed as retired and keep access when their union allows (`members.retired_access`); turning it off stops the card. |
| UNI-02 | Union and branch admins see waiting people for their own tree only, with masked staff numbers, why each needs a person, and the payslip on the review page; they approve or reject one or many with a reason, and each person gets a text. |
| UNI-03 | A union admin uploads a CSV (and XLSX, S3.06) list, maps its columns, sees a validation report with row numbers and no personal data, uses it (replacing and purging the previous list) and sees how many people on it have joined; rows hold only a hashed staff number, normalised names and an encrypted copy; the file is deleted 30 days after processing; the platform reminds the union to upload a fresh list every `members.lists.reupload_months`. |
| UNI-01 (members) | The union dashboard shows confirmed members, waiting, joined this month and matched on their own, for the union's tree only (S3.13). |
| CFG-01 | Members settings set at union level apply to its councils and branches, can be locked there, and union admins change them in the union portal (S3.08). |
| PLT-07 | A brand rename shows on the next request in the joining screens, the member card, the member texts and the union portal pages; a `brand.code` change applies to new member IDs only. `scripts/check-terms.sh` passes. |

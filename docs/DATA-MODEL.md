# Data model

PostgreSQL 17. This is the launch schema at table level. Migrations are the final word; update this file in the same PR.

## Conventions

- `id` bigint identity (internal). `ulid` char(26) unique for URLs, API and anything shown outside the app. Never expose `id`.
- `created_at`, `updated_at` on every table. `deleted_at` only where listed (soft delete).
- Money: `*_kobo bigint`. Percentages: `*_bps integer` (basis points, 1500 = 15%).
- Enums: `text` with a check constraint, mirrored by a PHP enum.
- `meta jsonb` holds custom field values (`CFG-06`). Index specific keys with expression indexes when queried.
- Encrypted columns (Laravel encrypted cast) are marked 🔒. Searchable encrypted values get a `*_hash` column (HMAC-SHA256 with a separate key) for exact lookups.
- Foreign keys always, with explicit `on delete` behaviour.
- Organisation-owned tables have `organisation_id`; partner-owned tables have `partner_id`.
- No table, column, index or database name contains a brand. The databases are `app` and `app_test`.

## Core

| Table | Key columns |
|---|---|
| `settings` | key, scope_type (platform, union, council, branch), scope_id, value jsonb (sensitive values as `{"enc": …}`), locked (bool, default false), version, updated_by (users, null on delete), orphaned_at (set by `settings:sync` when no module declares the key any more). Unique (key, scope_type, scope_id) NULLS NOT DISTINCT. |
| `setting_revisions` | setting_id (cascade on delete), value jsonb, version, changed_by (users, null on delete), created_at |
| `modules` | name (unique), enabled (default true), version, installed_at. One row per module, written by `platform:sync`; the admin toggle flips `enabled`. |
| `features` | Pennant's table (name, scope, value). The rule an owner sets for a flag (module default, on, off, or chosen users) is the row with scope `__rule`; other rows are values Pennant stored and are cleared when the rule changes. |
| `translations` | locale, key (full key `group.item`, unique with locale), value, status (draft, reviewed; text + check), updated_by. Overrides lang files; cached per locale and group. |
| `media` | As built (M3 S3.03, ADR-033): id, ulid (unique), disk varchar(40) (`local` = `storage/app/private`), path text (`{purpose}/{Y}/{m}/{ulid}.{ext}`; never the client's file name), mime varchar(100) (sniffed), size bigint (bytes), width and height integer nullable (images), variants jsonb (default `{}`), purpose varchar(40) (`Modules\Core\Media\MediaPurpose`: payslip, member_list, data_export), owner_type varchar(100) nullable and owner_id bigint nullable (morph to the owning row), visibility (private, public; default private; text + check), expires_at nullable, timestamps. Indexes (owner_type, owner_id), (expires_at) where expires_at is not null. Not scoped by `OrgScope`: rows are reached only through their owner, whose policy decides. Foreign keys to `media` from other tables are null on delete. Rows and files whose `expires_at` has passed are deleted by `PurgeExpiredMedia` (daily 02:10 Lagos). |
| `audit_logs` | ulid, actor_id (users, restrict on delete), actor_label, action, subject_type, subject_id, before jsonb, after jsonb, meta jsonb, organisation_id, ip inet, ua, created_at (timestamptz, microseconds), prev_hash, hash (both char(64), SHA-256 hex; `hash` covers `prev_hash` and the row's canonical JSON, checked by `audit:verify`). `subject_type` and `subject_id` are nullable text (a model's morph class and key, or a name such as `module` / `Blog`). Append only (trigger refuses UPDATE, and DELETE or TRUNCATE unless `app.audit_purge` is `on`), hash-chained. |
| `help_keys` | key (unique), module, surface, description, last_seen_at. Written from manifest `help_keys` by `platform:sync`. |
| `field_definitions` | entity, key, label (lang key), type, options jsonb, rules jsonb, visibility (who can see/edit), sort, organisation_id (null = platform) |
| `terms` | As built (M4 S4.01, ADR-037): id, ulid (unique), taxonomy varchar(40) (`partner_type`, `partner_category`; later offer categories and tags), slug varchar(80), name jsonb (locale → text), parent_id (terms, restrict on delete, nullable), sort integer (default 0), icon varchar(40) nullable, active boolean (default true), meta jsonb (default `{}`), timestamps. Unique (taxonomy, slug); index (taxonomy, active, sort). There is no `taxonomies` table: the taxonomy is a column. Default terms come from module manifests (`terms`) through `terms:sync`, which only adds. Platform data, not scoped. |
| `system_errors` | fingerprint (unique; sha1 of class, file and line, or of class and a group key for `CspViolation`), class, message (masked, 1,000 chars), file, line, count, first_seen_at, last_seen_at, resolved_at, reopened_at (set when a resolved group happens again; feeds the digest), sample jsonb (masked, last occurrence) |
| `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens` | Laravel defaults. Cache and queues run on Valkey in production; the tables are there for the database drivers. |
| `upgrade_tasks` | name, status, progress, log, started_by |

## Identity

| Table | Key columns |
|---|---|
| `users` | ulid, type (staff, member, partner, union; text + check), name (nullable: members have none until they join in M3; staff forms require it), phone_e164 (unique, nullable for staff), phone_hash, email (nullable, unique), email_verified_at, password (nullable for phone-only members), locale, status (invited, active, suspended, deleted; text + check), app_pin_hash (nullable), theme (auto, light, dark), app_authentication_secret 🔒, app_authentication_recovery_codes 🔒 (staff MFA: TOTP secret and recovery codes, Filament app authentication; required for staff), remember_token, last_seen_at, deleted_at. Index (type, status). |
| `devices` | ulid (unique), user_id (users, cascade on delete), device_hash char(64) (`Hasher::hash(device cookie, 'device')`), token_hash char(64) nullable (`Hasher::hash(device_token cookie, 'device_token')`; null once signed out), kind (android, iphone, ipad, windows, mac, linux, other; text + check), label (Android model name from `ua`, such as "TECNO KI5k"; nullable), last_ip inet (never shown), last_place (not filled in M2), trusted_until, last_seen_at (updated every `identity.device.seen_every_minutes`), signed_out_at, timestamps. Unique (user_id, device_hash); index (user_id, signed_out_at). One row per browser a member has signed in on (ADR-026). |
| `sign_in_codes` | ulid (unique), phone_hash char(64), user_id (users, nullable, cascade on delete; set when the phone already has an account), code_hash char(64) (`Hasher::hash(code, 'sign_in_code:'.ulid)`; the code is never stored), channel (sms, whatsapp; text + check), attempts smallint (default 0), ip inet, expires_at, used_at, timestamps. Indexes (phone_hash, id), (created_at). Only the latest row for a phone counts. Deleted after 24 hours (PurgeSignInCodes, hourly). |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | spatie/laravel-permission, with `organisation_id` team scoping. `organisation_id` is nullable (null = platform-wide) and references `organisations` (restrict on delete, M2 S2.09); the pivots use a unique index with NULLS NOT DISTINCT instead of the package's composite primary key. `roles.context` (platform, organisation, partner; default platform; text + check): organisation roles are templates (`roles.organisation_id` null) held in one organisation through `model_has_roles.organisation_id` (ADR-028). |
| `partner_user` | As built (M4 S4.03, ADR-038): id, partner_id (partners, cascade), user_id (users, cascade), role_id (roles, restrict on delete; a role with context `partner`, not a role text), status (active, removed; default active; text + check), all_locations boolean (default true), invited_by_user_id (users, null on delete), timestamps. Unique (partner_id, user_id); index (user_id, status). `PartnerUser` uses `BelongsToPartner`. Removing a person keeps the row as `removed`; adding them again reactivates it. |
| `partner_user_locations` | As built (M4 S4.03): partner_user_id (partner_user, cascade), location_id (partner_locations, cascade), primary key both. The locations of a person whose `all_locations` is false; used from M5 (staff per location). |
| `partner_access_requests` | As built (M4 S4.07): id, ulid (unique), partner_id (partners, cascade), name varchar(120), email text (encrypted cast), email_hash char(64) (`Hasher`, purpose `partner_access_email`), status (pending, approved, declined; default pending; text + check), decided_by_user_id (users, null on delete), decided_at, role_id (roles, null on delete; the role given on approval), note varchar(500), timestamps. Partial unique (partner_id, email_hash) where status = 'pending'; index (partner_id, status). `PartnerAccessRequest` uses `BelongsToPartner`. A pending request older than `partners.access_requests.expire_days` is expired (shown, never decided); asking again opens it from that day. |
| `sessions`, `personal_access_tokens` | Laravel defaults (sessions in Valkey in production). The database sessions table stores the User-Agent header as `ua` (`App\Support\Session\DatabaseSessionHandler`). |
| `impersonations` | staff_id, user_id, reason, started_at, ended_at |
| `data_requests` | As built (M3 S3.20): id, ulid (unique), user_id (users, cascade), type (export, delete, correct; text + check), status (received, in_progress, completed, refused; default received; text + check), details 🔒 text nullable (encrypted cast: the member's correction text, at most 1,000 characters), due_at (created + `members.privacy.request_days`), completed_at, handled_by (users, null on delete), note varchar(1000) nullable (staff reply, shown to the member on Your data), file_media_id (media, null on delete; the export file, purpose `data_export`, owner the request, expiring after `members.privacy.export_keep_days`), timestamps. Indexes (status, due_at), (user_id, created_at). Platform data: no organisation_id, no `OrgScope`. |

## Organisations and members

| Table | Key columns |
|---|---|
| `organisations` | As built (M2 S2.08, ADR-027): id, ulid (unique), parent_id (organisations, nullable, restrict on delete; never changes), path text (ancestor ids and its own, `/3/12/40/`; index with `text_pattern_ops` for subtree `LIKE`), depth smallint (number of ancestors), type (federation, union, council, branch; text + check), name varchar(150), short_name varchar(30), slug varchar(80) unique, state char(2) (ISO 3166-2:NG, 36 states and FC; check), lga varchar(80), status (onboarding, active, suspended; default onboarding; text + check), revenue_share_bps (M7), agreement_version, agreement_accepted_at, agreement_accepted_by (users, null on delete), agreement_signed_name (S2.11), meta jsonb (default `{}`), timestamps, deleted_at. Unique (parent_id, name) NULLS NOT DISTINCT. There is no platform row: the platform is `PlatformScope`. Settings for an organisation live in `settings` with `scope_type` = its type and `scope_id` = its id; federations hold none. |
| `org_user` | As built (M2 S2.09): id, organisation_id (organisations, restrict on delete), user_id (users, cascade on delete), title varchar(80) nullable, is_primary boolean (default false), timestamps. Unique (organisation_id, user_id); index (user_id). The person's roles there are in `model_has_roles` with that organisation_id. Scoped by `OrgScope`. |
| `organisation_applications` | As built (M2 S2.11): id, ulid (unique), details jsonb (name, short_name, state, members_estimate, message), contact_name varchar(120), contact_title varchar(80) nullable, contact_email varchar(254), contact_phone_e164 varchar(16) nullable, status (submitted, approved, rejected; default submitted; text + check), reviewer_id (users, null on delete), decided_at, decision_note text, organisation_id (organisations, restrict on delete; the union made on approval), timestamps. Index (status, created_at). Platform data: not scoped by `OrgScope`. Contact details are kept only here and in the invited union account, never logged; the admin list masks the email. |
| `members` | As built (M3 S3.02): id, ulid (unique), user_id (users, cascade on delete; unique: one record per person), organisation_id (organisations, restrict; the branch, or the union when it has no branches), union_id (organisations, restrict; denormalised `union()` of the organisation), member_no varchar(24) nullable unique (issued as `{brand code}-{state}-{number}` from sequence `member_no_seq`, start 100001, owned by the column; stored as issued, never rebuilt), card_no char(16) nullable unique (Crockford base32, random), staff_no 🔒 text nullable (encrypted cast), staff_no_hash char(64) nullable (`Hasher`, purpose `staff_no:{union id}`), surname varchar(80) nullable (as typed), status (pending, verified, rejected, lapsed, retired; default pending; text + check), verified_at, verified_method (list_match, payslip, recheck, manual; text + check, nullable), verified_by_user_id (users, null on delete), recheck_due_at, meta jsonb, timestamps. Indexes (union_id, status), (organisation_id, status), (recheck_due_at) where status in (verified, retired); partial unique (union_id, staff_no_hash) where status in (verified, retired). Scoped by `OrgScope` on organisation_id. Referrals (S3.19): referral_code char(8) nullable unique (8 random Crockford base32 characters, set once by `EnsureReferralCode`; no name or number), referred_by_member_id (members, null on delete). Not built in M3: employer, tags. |
| `member_verifications` | As built (M3 S3.07, ADR-030): id, ulid, member_id (members, cascade), organisation_id (organisations, restrict; the member's organisation when sent, for `OrgScope`), method text (check: list_match, payslip, recheck, manual), result text (check: approved, review, rejected, withdrawn), reason text nullable (check: a `MatchReason` or `RejectReason` value), member_list_row_id nullable (member_list_rows, null on delete), evidence_media_id nullable (media, null on delete; S3.09), reviewer_id nullable (users, null on delete), note varchar(500) nullable, decided_at timestamptz nullable, timestamps. Indexes (organisation_id, result, created_at), (member_id, created_at); partial unique (member_id) where result = 'review': one open attempt per member. |
| `consents` | As built (M3 S3.09): id, user_id (users, cascade on delete), purpose (deals, union_news, programmes, payslip; text + check), version varchar(20) (`ConsentWording::version`: 12 hex characters), granted boolean, source (joining, settings, payslip; text + check), ip inet nullable, created_at timestamptz (default now; no updated_at). Index (user_id, purpose, id). Append only: a trigger refuses `UPDATE`; a withdrawal is a new row with granted false. `Consent::current($user, $purpose)` is the latest row's granted (false when none). Written only by `RecordConsent`. Not scoped by `OrgScope` (a person's own record). |
| `member_lists` | As built (M3 S3.04, ADR-031): id, ulid (unique), organisation_id (organisations, restrict), uploaded_by (users, null on delete), media_id (media, null on delete), file_name varchar(150) (the client's name, control characters removed; shown to the union only), format (csv, xlsx; text + check), has_header boolean (default true), mapping jsonb nullable (`staff_no`, `surname`, `first_name`, `branch`, `status` column indexes, `retired_value`), row_count, valid_count, error_count integer (default 0), errors jsonb (default `[]`; at most 50 `{row, problem}`, problem a `ListProblem` value, never a cell value), matched and unmatched integer nullable, status (uploaded, processing, ready, failed, active, replaced, discarded; default uploaded; text + check), effective_at, processed_at, reminded_at, failure text nullable (`ListProblem`), timestamps. Index (organisation_id, status); partial unique (organisation_id) where status = active. Scoped by `OrgScope`. S3.05: `ActivateMemberList` sets active and `effective_at` (the old active list becomes replaced), `DiscardMemberList` sets discarded (from ready or failed), `CountListMatches` fills matched and unmatched (after `RematchAfterListChange`), `RemindListReupload` sets reminded_at. |
| `member_list_rows` | As built (M3 S3.04, ADR-031): id, member_list_id (member_lists, cascade), organisation_id (organisations, restrict; the list's, for `OrgScope`), row_number integer (1-based record number in the file), staff_no_hash char(64) (`StaffNumber::hash` for the list's union), surname_norm varchar(80), first_name_norm varchar(120) nullable, branch_ref varchar(120) nullable (`PersonName::normalise`), retired boolean (default false), raw 🔒 text (the mapped cells as typed, `encrypted:array`), timestamps. Indexes (member_list_id, staff_no_hash), (organisation_id). No plain staff number anywhere. As built (S3.05): deleted in chunks of 1,000 when the next list replaces the list or the list is discarded. |
| `dependants` | member_id, user_id (nullable until they sign in), name, phone_hash, relation (spouse, child, parent, other), status (invited, active, removed), invited_at, removed_at. Unique (member_id, phone_hash). Called "family members" on screen. As built (S3.18): also `ulid` (unique), `activated_at`, `removed_reason` (by_member, joined, member_ended), timestamps; check constraints on relation, status and removed_reason; partial unique index on `phone_hash` where status is invited or active (one live family member per phone); index (user_id, status). `member_id` cascades, `user_id` is set null on delete. No `organisation_id`: rows belong to the member and are read only through the member or `MemberAccess::familyOf()`. The phone number itself is never stored. |
| `referrals` | As built (M3 S3.19): id, ulid (unique), referrer_member_id (members, cascade), referred_user_id (users, cascade; unique: one referral per person, ever), status (joined, confirmed, rewarded, void; default joined; text + check), void_reason (same_device, cap, referrer_ended, account_deleted; nullable, text + check), reward_kobo bigint (the amount for each side when recorded, from `members.referral_reward_kobo`; check >= 0), reward_tx_id bigint nullable (the M6 ledger transaction; no foreign key until the ledger exists), confirmed_at, timestamps. Index (referrer_member_id, status, created_at). No organisation_id: read through the referrer. |

**Anonymisation (as built, M3 S3.21, ADR-036).** `AnonymiseAccount` runs for a `delete` data request (daily job) or an inactive account, in one transaction: `users` name, email, phone_e164, phone_hash, app_pin_hash, remember_token null, locale the default, status `deleted`, `deleted_at` set (the row stays: audit rows and later money records point at it); `members` staff_no, staff_no_hash, surname, referral_code null, meta `{}`, status `lapsed` (member_no and card_no kept as pseudonymous references); `member_verifications.note` and `member_list_row_id` null (the union's list row keeps its encrypted copy, but nothing leads back to it; M3 close review); the person's payslip and export `media` expire at once (`PurgeExpiredMedia` deletes the files); `devices`, stored `sessions` (database driver), `sign_in_codes` (by user id or phone hash), database `notifications` and `consents` deleted; `dependants` on both sides: name `''`, phone_hash replaced with a random value (the column is not nullable), status removed, and `user_id` null where the person was the family member; a `joined` referral the person came through becomes `void` (`account_deleted`); `data_requests` details and note null, the delete request `completed`. `audit_logs` rows are never changed. Audited as `members.account.anonymised` by `system`, with no personal data. The phone number can then make a new account, not linked to the old one.

## Partners

| Table | Key columns |
|---|---|
| `partners` | As built (M4 S4.02, ADR-037): id, ulid (unique), trading_name varchar(150), legal_name varchar(200) nullable, type_term_id and category_term_id (terms, restrict on delete), state char(2) (check: the 37 codes), locations_estimate integer (default 1, check 1–100000), status (draft, submitted, in_review, changes_requested, approved, live, paused, suspended, offboarded; text + check, default draft), tier (standard, trusted, strategic; text + check, default standard), cac_no varchar(20) nullable (normalised, `CacNumber`), cac_type (rc, bn, it; text + check) nullable, cac_registered_on date, registered_address varchar(300), tin 🔒 (encrypted cast), tin_hash char(64) (`TaxNumber::hash`), website, owner_name, owner_role (owner, director, partner, manager; text + check), contact_name varchar(120), contact_email varchar(254), contact_phone_e164 varchar(16), contact_phone_hash char(64), contact_phone_confirmed_at, flags jsonb (default `[]`; `{flag, at, detail}` written only by `FlagPartner`, detail holds ulids, numbers and status words), health_score smallint, health_band (M7), account_manager_id (users, null on delete), commission_model jsonb (M7), submitted_at, review_due_at, went_live_at, assisted boolean (default false), created_by_user_id (users, null on delete), handed_over_at, meta jsonb, timestamps, deleted_at. Indexes (status, review_due_at), (contact_phone_hash), (cac_no), (tin_hash), GIN `partners_trading_name_trgm` on lower(trading_name). Scoped by `PartnerScope` on `id`. |
| `partner_brands` | As built (M4 S4.02): id, ulid (unique), partner_id (partners, cascade on delete), name varchar(150), slug varchar(80), logo_media_id (media, null on delete), description jsonb (locale → text, at most `PartnerBrand::DESCRIPTION_MAX` = 500 characters each), category_term_ids jsonb (default `[]`; partner_category term ids, checked by the writing action), is_primary boolean (default false), timestamps. Unique (partner_id, slug); partial unique (partner_id) where is_primary. Scoped by `PartnerScope`. |
| `partner_locations` | As built (M4 S4.02): id, ulid (unique), partner_id (partners, cascade on delete), brand_id (partner_brands, null on delete), name varchar(150), address varchar(300), state char(2) (check), lga varchar(80), lat and lng numeric(9,6) (check: both null, or both set inside lat 4–14 and lng 2.5–15), phone_e164 varchar(16), hours jsonb (default `{}`), holiday_hours jsonb (default `[]`), status (active, closed; text + check), external_ref varchar(80), address_key char(40) (sha1 of the normalised name, address and state, set on every save), timestamps. Partial unique (partner_id, external_ref) where external_ref is not null; indexes (partner_id, address_key), (state). Scoped by `PartnerScope`. |
| `requirement_sets` | As built (M4 S4.08, ADR-039): id, ulid (unique), name varchar(120) unique, description varchar(500), applies_to jsonb (default `{"types":[],"tiers":[],"categories":[],"states":[]}`: partner type slugs, tier values, category slugs, state codes; an empty list = any), priority integer (default 100), version integer (default 1, bumped by every change), active boolean (default true), timestamps. Platform data, not partner-owned. Three default sets come from a data migration (Standard, Regulated businesses, Group buy suppliers). |
| `requirements` | As built (M4 S4.08): id, ulid (unique), requirement_set_id (requirement_sets, cascade), key varchar(60) (check `^[a-z][a-z0-9_]*$`), group (business, proof, paid, brand, deal, team, agreement; text + check), type (field, question, training, document, check, bank_account, brand, locations, agreement; text + check), label jsonb and why jsonb (locale → text; default `{}` = the lang lines `partners.requirements.defaults.{key}.label\|why`), minutes smallint (default 2, check 1–120), blocking (default true), waivable (default false), auto_pass (default false), expires (default false), help_key varchar(120), rules jsonb (default `{}`, shape per type: `RequirementRules`), sort integer (default 0), retired_at, timestamps. Unique (requirement_set_id, key) where retired_at is null. Key and type never change once saved. |
| `requirement_set_revisions` | As built (M4 S4.08): id, requirement_set_id (requirement_sets, cascade), version integer, snapshot jsonb (`{set: {...}, requirements: [unretired rows]}`), changed_by (users, null on delete), created_at. Unique (requirement_set_id, version). Written by `RecordSetRevision` on every change; never updated. |
| `partner_requirements` | As built (M4 S4.10): id, ulid unique, partner_id (partners, cascade), requirement_key varchar(60), requirement_id (requirements, null on delete), status text default missing (check: missing, submitted, passed, failed, expired, waived), value text (encrypted array: answers and task data with no partner column), media_id (media, null on delete; S4.12), check_id (partner_checks, null on delete; S4.14), fallback boolean default false, expires_at date, due_at timestamptz, note varchar(500), completed_by_user_id (users, null on delete), submitted_at, decided_at, early_review_at timestamptz, reminded_days smallint (S4.13), applies boolean default true, timestamps. Unique (partner_id, requirement_key); index (status, expires_at). `BelongsToPartner`. Rows made and kept in step by `SyncPartnerRequirements` (never deleted); status written by `SetRequirementStatus`. |
| `partner_checks` | As built (M4 S4.14, ADR-040): id, ulid unique, partner_id (partners, cascade), driver varchar(40), type text (check: cac, tin, bank_account, nin), input_hash char(64) (keyed hash of type and number, `Hasher` purpose `partner_check`), status text (check: found, not_found, unavailable), error varchar(40), result text (encrypted array: normalised data; a NIN keeps only `found`), name_score smallint (0–100, check), provider_ref varchar(100), cost_kobo bigint default 0 (check >= 0), requested_by_user_id (users, null on delete), timestamps. Indexes (partner_id, type, id), (type, input_hash). `BelongsToPartner`. Written only by `RunCheck`. `partner_requirements.check_id` references it (null on delete). Kept 6 years after offboarding (SECURITY §6; deletion arrives with offboarding, M7). |
| `agreements` | type (partner, union, member_terms, privacy), version, body per locale, effective_at, requires_resign (bool) |
| `agreement_acceptances` | agreement_id, acceptor_type, acceptor_id, user_id, ip, ua, signed_name, created_at. Append only. |
| `partner_reviews` | partner_id, reviewer_id, checklist jsonb, decision, message, sla_due_at, decided_at |
| `change_requests` | subject_type, subject_id, fields jsonb (before/after), status, reviewer_id |
| `partner_health_events` | partner_id, type, weight, reason, source_type, source_id, expires_at |
| `appeals` | partner_id, subject_type, subject_id, message, status, decided_by |
| `bank_accounts` | owner_type, owner_id, bank_code, account_no 🔒, account_no_last4, account_name, verified_at, provider_recipient_ref |

## Offers

| Table | Key columns |
|---|---|
| `offers` | ulid, partner_id, brand_id, audience (members, organisations), type (instore_static, instore_rotating, qr_scan, online_code, online_link, member_price, referral), title per locale jsonb, summary, terms, discount_type (percent, amount, fixed_price, freebie), discount_bps, discount_kobo, max_discount_kobo, min_spend_kobo, status (draft, in_review, scheduled, live, paused, ended), starts_at, ends_at, schedule jsonb (days and hours), limits jsonb (per member, per day, total, budget), targeting jsonb (unions, branches, states, tags, location ids), featured_until, version, meta, deleted_at |
| `offer_codes` | offer_id, code (static or pooled unique codes), assigned_member_id, assigned_at, used_at |
| `offer_locations` | offer_id, location_id |
| `offer_union_rules` | organisation_id, offer_id or category_term_id, mode (show, hide) |
| `redemptions` | ulid, offer_id, member_id, location_id, partner_user_id, method, code_used, order_id, amount_kobo (bill amount if captured), discount_kobo, status (claimed, confirmed, reversed), redeemed_at. Index (offer_id, member_id). |
| `saved_offers` | member_id, offer_id |
| `offer_reviews` | ulid, member_id, partner_id, location_id, redemption_id (unique), rating (1–5), comment, status (pending, published, rejected), moderated_by, published_at, partner_reply, replied_at |
| `service_enquiries` | organisation_id, offer_id, requested_by, message, status (new, contacted, won, lost), conversation_id. For union services. |
| `featured_slots` | surface, position, offer_id, starts_at, ends_at, paid_kobo |

## Commerce and bills

| Table | Key columns |
|---|---|
| `products` | type (airtime, data, electricity, tv, voucher, groupbuy_item), provider_driver, provider_code, name, face_value_kobo, member_price_kobo, cost_kobo, active, meta |
| `pricing_rules` | product_type, provider, network, member_discount_bps, platform_margin_bps, priority, active |
| `orders` | ulid, user_id, member_id, type, status (pending, paid, fulfilling, fulfilled, failed, refunding, refunded), subtotal_kobo, discount_kobo, credits_kobo, total_kobo, saved_kobo, payload jsonb (number, meter, smartcard), fulfilment jsonb (token, provider ref), idempotency_key |
| `payments` | ulid, order_id, driver, method, amount_kobo, fee_kobo, status, provider_ref, raw jsonb, settled_at |
| `refunds` | payment_id, amount_kobo, reason, status, provider_ref |
| `ledger_accounts` | code, type (asset, liability, revenue, expense), owner_type, owner_id, currency |
| `ledger_transactions` | ulid, type, reference_type, reference_id, memo, posted_at |
| `ledger_entries` | transaction_id, account_id, amount_kobo (signed). Sum per transaction = 0 (deferred constraint trigger). |
| `statements` | owner_type (partner, organisation), owner_id, period, opening_kobo, lines jsonb, closing_kobo, media_id, status |
| `invoices` | partner_id, number, period, lines jsonb, total_kobo, vat_kobo, status (draft, issued, paid, overdue, void), due_at, paid_at |
| `payouts` | owner_type (partner, organisation, member), owner_id, reference_type, reference_id, bank_account_id, amount_kobo, status, provider_ref, requested_by, approved_by (must differ from requested_by) |
| `reconciliations` | driver, date, expected_kobo, actual_kobo, difference_kobo, status, notes |

## Group buys and programmes

| Table | Key columns |
|---|---|
| `groupbuy_campaigns` | ulid, organisation_id (scope), supplier_partner_id, product details jsonb, unit_price_kobo, market_price_kobo, tiers jsonb (list of min_qty and unit_price_kobo, highest price first), final_unit_price_kobo (set at close), target_qty, max_qty, deposit_bps, closes_at, status (draft, open, target_met, closed, missed, fulfilled, cancelled) |
| `groupbuy_pickups` | campaign_id, location (text + lat/lng), slots jsonb |
| `groupbuy_orders` | campaign_id, member_id, qty, order_id, pickup_id, paid_unit_price_kobo, tier_credit_kobo (difference returned as wallet credit at close), pickup_code (unique), status, checked_in_at |
| `programmes` | ulid, type (hardship, scholarship, grant, custom), name, organisation_id, form_definition jsonb, eligibility jsonb, review_steps jsonb, budget_kobo, opens_at, closes_at, status |
| `programme_applications` | programme_id, member_id, answers jsonb 🔒, status, step, decided_by, amount_kobo, decided_at, payout_id (nullable) |

## Messaging

| Table | Key columns |
|---|---|
| `notifications` | Laravel database notifications (in-app items), `data` jsonb. Created in M1 for the admin panel; `category` and `archived_at` arrive with messaging (M8). |
| `conversations` | ulid, subject, type (support, partner, union, system), status, last_message_at |
| `conversation_participants` | conversation_id, participant_type, participant_id, role, last_read_at, muted |
| `messages` | conversation_id, sender_type, sender_id, body, attachments jsonb, internal (bool), created_at |
| `templates` | key, channel (email, sms, whatsapp, inapp, push), locale, subject, body, variables jsonb, version, provider_template_id (WhatsApp), status |
| `broadcasts` | ulid, owner_type (platform, organisation, partner), owner_id, name, category, channels jsonb, audience jsonb (rules), content jsonb per channel per locale, send_at, status (draft, pending_approval, approved, scheduled, sending, sent, cancelled), approved_by, stats jsonb |
| `broadcast_recipients` | broadcast_id, user_id, status. Created in chunks at send time. |
| `deliveries` | message_type, message_id, user_id, channel, provider, provider_ref, status (queued, sent, delivered, opened, clicked, failed, bounced, complained), error, cost_kobo, timestamps per status |
| `preferences` | user_id, category, channel, enabled |
| `suppressions` | channel, address_hash, reason (bounce, complaint, unsubscribe), created_at |
| `segments` | name, owner_type, owner_id, rules jsonb, cached_count, counted_at |
| `flow_sessions` | channel (whatsapp, ussd), phone_hash, provider_session_ref, flow, state jsonb, expires_at (Valkey in production; table for audit only) |

## Support and knowledge

| Table | Key columns |
|---|---|
| `help_requests` | ulid, number, requester_id, requester_type (member, partner, union, guest), organisation_id, partner_id, subject, channel (app, email, whatsapp, phone, staff), queue_id, assignee_id, status (new, open, waiting_on_requester, waiting_on_partner, solved, closed), priority, type (question, problem, complaint_partner, billing, verification, other), related_type, related_id, sla_policy_id, first_response_due_at, resolution_due_at, first_responded_at, solved_at, satisfaction (1–5), tags jsonb, meta |
| `help_request_messages` | request_id, author_type, author_id, body, internal (bool), attachments jsonb, channel, created_at |
| `queues` | name, audience, members (advisor ids) jsonb, routing (round_robin, least_busy, manual), business_hours_id |
| `sla_policies` | name, conditions jsonb, first_response_minutes, resolution_minutes, business_hours_id |
| `business_hours` | timezone, schedule jsonb, holidays jsonb |
| `saved_replies` | title, body per locale, scope, shortcut |
| `automation_rules` | trigger, conditions jsonb, actions jsonb, active, sort |
| `articles` | ulid, category_id, audience (public, members, partners, unions, staff), status (draft, in_review, published, archived), slug, title, body, summary per locale (via `article_translations`), help_keys jsonb, related_ids jsonb, version, published_at, review_due_at, author_id |
| `article_translations` | article_id, locale, title, summary, body, status, search_vector tsvector |
| `article_revisions` | article_id, locale, body, author_id, created_at |
| `article_feedback` | article_id, helpful (bool), comment, user_id (nullable), created_at |
| `article_categories` | parent_id, audience, name per locale, slug, icon, sort |
| `guides` | key, type (tip, tour, banner, checklist), audience, help_key or route, steps jsonb (help key + content per locale), conditions jsonb, status, priority |
| `guide_progress` | user_id, guide_id, step, completed_at, dismissed_at |

## Site

| Table | Key columns |
|---|---|
| `pages` | ulid, site (main, union:{id}), parent_id, slug, path (unique per site), template, status, title, seo jsonb, blocks jsonb per locale, published_blocks jsonb, published_at, scheduled_at, author_id |
| `page_revisions` | page_id, blocks jsonb, author_id, created_at |
| `global_sections` | key (header, footer, announcement), blocks jsonb per locale |
| `menus`, `menu_items` | location; label per locale, link (page or URL), parent_id, sort, visibility |
| `posts` | news and stories: title, slug, excerpt, body blocks, cover_media_id, published_at, tags |
| `forms`, `form_submissions` | definition jsonb, actions (email, request, webhook), spam settings; submission data 🔒, ip |
| `redirects` | from_path, to_path, code (301, 302), hits |

## Analytics and API

| Table | Key columns |
|---|---|
| `events` | name, user_id, organisation_id, partner_id, props jsonb, session_hash, created_at. Partitioned by month. Raw rows kept 13 months. |
| `daily_metrics` | date, metric, dimension_type, dimension_id, value bigint. Unique (date, metric, dimension_type, dimension_id). |
| `webhook_endpoints` | partner_id, url, secret 🔒, events jsonb, active, failure_count |
| `webhook_deliveries` | endpoint_id, event, payload jsonb, attempt, status_code, response_ms, next_retry_at |
| `webhook_inbox` | driver, event_id (unique per driver), signature_ok, payload jsonb, received_at, processed_at, error |
| `idempotency_keys` | key, scope, request_hash, response jsonb, expires_at |
| `api_clients` | partner_id, name, token via Sanctum, scopes jsonb, ip_allowlist jsonb, last_used_at |

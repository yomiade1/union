# Configuration

The platform owner configures the product from the admin panel. This file defines how that works and what is configurable. If a value could reasonably change, it belongs here, not in code.

## 1. What owners can change without code

| Area | Admin location | Examples |
|---|---|---|
| Brand | Settings → Brand | Name, short name, code prefix, tagline, logo, icons, contact details, social links, legal entity, address. Domains are under Settings → System. |
| Theme | Appearance → Theme | Ink, link and highlighter colours, radius, font, default light or dark, email header |
| Public site | Site → Pages, Menus, Posts, Forms, Redirects | Every page, block, menu, footer, SEO, union landing pages |
| Copy | Content → Translations | Any string in any locale |
| Messages | Content → Templates | Email, SMS, WhatsApp, in-app and push templates |
| Help | Help → Articles, Guides, Help keys | Articles, tips, tours, banners |
| Rules | Settings per module | Verification, limits, fees, pricing, SLAs, approvals, timings |
| Partners | Partners → Partners, Requirements, Agreements (M4); Checklists, Commission models (M5, M7) | What partners must provide, the agreement they sign, partners staff set up on their behalf, how they are reviewed and charged |
| People and access | People → Roles | Roles, permissions, staff |
| Data shape | Settings → Custom fields, Taxonomies | Extra fields, categories, tags, partner types |
| Integrations | Settings → Integrations | Providers and their credentials |
| Features | Settings → Modules, Feature flags | Turn modules and features on or off |
| System | System → Health, Backups, Maintenance, Upgrade tasks | Run backups, see health, maintenance mode |

As built (M4 S4.09), Admin → Partners → Requirements (`/admin/partners/requirements`, permission `partners.requirements.manage`): a list of requirement sets (name, who it applies to in words such as "Regulated business · Lagos" or "Everyone", unretired requirement count, version, active badge, last change; 25 a page; filter by status). The set form has name, description, priority (1–1000, "Higher numbers win when two sets ask for the same thing."), an active toggle and four checkbox lists for partner types, tiers, categories and states (none ticked means everyone). The edit page lists the set's requirements: add, change (key and type read-only once saved) and retire with a confirmation; each has a checklist section, minutes, order (a number; no drag), help key, needed-to-go-live, waivable, pass-when-the-check-passes (checks) and has-an-expiry-date (documents), the settings for its type (details to ask for and which are required; kind of answer, choices and length; link to read; file types and size; check to run with the upload fallback; fewest locations; logo needed) and a label and reason for each language (English needed unless the key has a built-in line). Retired requirements stay in the list with a badge. The History page shows every version newest first with who changed it, when, and the set and its requirements as they were. Every change goes through `SaveRequirementSet`, `SaveRequirement` or `RetireRequirement`, so new applicants get it at once; live partners follow in S4.10.

As built (M5 S5.02): below the requirements, the edit page lists the set's **review checklist** (what reviewers check before deciding; ADR-046): add, change (key read-only once saved) and retire with the confirmation "Retire this item? Reviews opened from now on will not ask for it."; each item has a key, an order number, what to check per language (English 3–150 characters needed) and help for reviewers per language (up to 300). Items merge by key across the sets that match a partner like requirements (highest priority wins). Changes go through `SaveReviewItem` and `RetireReviewItem`, bump the set version, and the History page lists the checklist of each version. The default sets hold: Standard — business is real and matches its CAC record, contact phone and email confirmed, first deal is clear and fair, risk flags checked; Regulated businesses — licence is valid and in date; Group buy suppliers — can supply the quantities promised.

## 2. Settings registry

Each module declares its settings in `src/Settings/Schema.php`:

```php
SettingDefinition::make('groupbuys.refund_window_days')
    ->type('integer')->default(5)->rules(['min:1', 'max:30'])
    ->group('groupbuys.refunds')            // admin form section
    ->label('groupbuys.settings.refund_window')  // lang key
    ->help('groupbuys.settings.refund_window')   // help key
    ->scopes(['platform', 'union'])         // where it can be set
    ->permission('groupbuys.settings.manage')
    ->sensitive(false)                      // true = encrypted, masked in UI and exports
    ->public(false);                        // true = safe to send to the browser
```

| Feature | Detail |
|---|---|
| Types | string, text, rich_text, integer, money (kobo), percent (bps), boolean, select, multiselect, json, duration, time, date, colour, media, url, email, phone, list, key_value, secret |
| Generated UI | Admin forms are built from definitions, grouped by module and group. No hand-built settings pages. |
| Read | `setting('groupbuys.refund_window_days', $org)` returns the resolved value (see §3). Cached. |
| Write | Only through `UpdateSetting` action: validates, saves a revision, writes the audit log, busts cache, fires `SettingChanged`. |
| History | Every change kept in `setting_revisions`. One-click revert. |
| Sync | `settings:sync` (run automatically on deploy) adds new definitions and flags removed ones. Values are never deleted automatically. |

## 3. Scope cascade

Resolution order: **branch → council → union → platform → code default**. A level can only set a value if the definition allows that scope and the parent has not locked it. The admin UI shows where the current value comes from ("Inherited from platform") and a reset link.

Union admins see only settings their role allows, for their own organisation.

As built (M2 S2.08): organisations are setting levels (`Modules\Orgs\Models\Organisation` implements `SettingScope`); the chain is the organisation, its ancestors, then the platform. Federations are in the tree but hold no settings: no definition allows the `federation` scope, so the cascade skips them. A definition's `scopes` list where it can be set; `lockable()` definitions get a "Lock for the levels below" checkbox, and a value locked at a level wins over every value below it and blocks saving below (`SettingLocked`). `SettingsRepository::source($key, $scope)` names the level whose value wins (null for the default). Settings pages show "Set here", "Inherited from :name" or "Using the default" per field, and "Locked by :name. Levels below cannot change it." on a field locked above. Platform staff edit an organisation's settings at Admin → Unions → Organisations → Settings; the page lists every definition whose scopes allow the organisation's type. The cached value is per (key, level, id) and the cascade reads the ancestors when it fills the cache: safe only because a parent never changes (ADR-027).


As built (M3 S3.08): union, council and branch admins change settings in the union portal at Settings (`Modules\Orgs\Panels\Union\Pages\SettingsPage`, `/union/{tenant}/settings`, last in the nav). The page lists every definition whose scopes allow the current organisation's type, whose module is on, which is not a secret, and whose permission the person holds there through `OrgAccess::allows` (a role at a level above counts); with none, the page is not in the nav and answers 403. Values are saved at the organisation through `UpdateSetting` (audited). Each field says "Set here", "Inherited from :name" (an organisation above, or the platform) or "Using the default"; a value locked above is read-only with "Locked by :name. Levels below cannot change it." The "Lock for the levels below" checkbox is offered at a union or council only. History and "Use this version" work as on the admin page (only revisions at this organisation). `EditsSettings` has two hooks for this: `maySetting($definition)` (default: the permission through the gate) and `offersLocks()` (default true). With the launch settings only union-level values exist (`members.*` scopes platform and union), so council and branch admins see no Settings page yet.
## 4. Brand and theme

### The brand is data, not code

The platform has no name in code (AGENTS.md rule 2, PRD `PLT-07`). The owner types the name in the installer and can change it at any time in Settings → Brand. A change needs no code change, no build and no deploy, and shows on the next request.

| Setting | Use |
|---|---|
| `brand.name` | The name people see. Page titles, top bar, emails, text messages, PDFs, panels. |
| `brand.short_name` | 12 characters or fewer. Home screen app name, brand mark letter when there is no logo. |
| `brand.code` | 2 to 4 capital letters. Prefix for member IDs, pickup codes and online codes. A change applies to new IDs only; IDs already issued stay as issued. |
| `brand.tagline`, `brand.legal_name`, `brand.address` | Site footer, emails, invoices, agreements |
| `brand.support_email`, `brand.support_phone`, `brand.whatsapp_number`, `brand.social` | Help screens, emails, site footer |
| `brand.logo`, `brand.logo_dark` | Uploading a logo makes favicons, home screen icons (192, 512, maskable), the email header and the social share image |

How code uses it:

| Where | How |
|---|---|
| PHP and Blade | `brand('name')`, `brand('short_name')`, `brand('code')` and so on. Never `config('app.name')`. |
| Lang files | The `:brand` and `:brand_short` placeholders, filled in for every string. Never a typed name. |
| Message templates | `{{ brand.name }}`, `{{ brand.support_phone }}` and the other `brand.*` variables, available in every template |
| Home screen app (PWA) | `/manifest.webmanifest` is a route that reads the brand and theme settings. Installed apps pick up a change the next time the phone checks the manifest. |
| Emails and text messages | Sender name and the first word of each SMS come from `brand.name` at send time |
| PDFs | Rendered at request time from brand settings. A PDF already made (a signed agreement, an issued invoice) keeps the name it was made with. As built (M4 S4.23): the signed partner agreement copy is made once, right after signing, with `brand.name`, `brand.legal_name` and `brand.address` as they are then, and stored; it is never made again. |
| Infrastructure | Database names, cache and cookie prefixes, queue names and image names are neutral (`app`). `APP_NAME` is a fallback that no person sees. |

What a rename cannot do from inside the platform, and so the admin panel lists as a checklist when `brand.name` changes:
- SMS sender ID (registered with the SMS provider)
- WhatsApp display name and approved templates that contain the old name (resubmit them)
- Email sending domain and "from" address (DNS)
- Website and app domains (DNS and Settings → System)
- Printed material: promo kits, counter stickers (generate them again)

Checks that keep it this way:
- `scripts/check-terms.sh` fails if an old product name appears anywhere in the repo.
- `tests/Feature/BrandPlaceholderTest.php` fails if a lang file holds a name instead of `:brand`.
- Each milestone's close slice changes `brand.name` on a seeded install and checks the new screens, emails and PDFs of that milestone show the new name.

### Theme

- Theme tokens (DESIGN.md §2) are settings (`theme.*`): `theme.primary` (ink), `theme.link`, `theme.accent` (highlighter), `theme.radius`, `theme.font` (`system` or `inter`), `theme.default_mode` (`auto`, `light` or `dark`). On save, the theme compiler works out the soft, strong and text-on colours, checks contrast, and writes a small CSS variables block (cached) that layouts inline in `<head>`. Filament panels receive the same colours at boot.
- Colours for meaning (success, warning, danger, info, focus) are fixed and cannot be themed.
- Live preview: the theme editor shows a button set, a deal row, the member card and an email, in light and dark, with the contrast ratio beside each colour, before saving.
- Unions can override logo and highlighter colour on their landing page only, if `theme.union_overrides` is on.

## 5. Site builder

Pages are made of **blocks**. A block is a PHP class with a schema (fields) and a Blade view. Modules can add blocks through their manifest.

| Core blocks | |
|---|---|
| Layout | Section, Columns (2–4), Spacer, Divider |
| Content | Heading, Rich text, Image, Image and text, Quote, List, Accordion (FAQ), Table, Video embed (lite, click to load) |
| Marketing | Hero, Feature grid, Steps, Stats, Logo wall (partners), Testimonial (real, consented only), Call to action, Announcement |
| Dynamic | Deals by category, Featured deals, Open group buys, Partner directory, Union directory, News list, Help search, Help category, Join form, Contact form, Custom form, Map of locations |
| Union pages | Union header, Branch list, Union stats, Union leader message |

Features:
- Draft, preview (shareable signed link), schedule, publish, revisions with compare and restore.
- Per-locale content with fallback to English.
- SEO per page: title, description, social image, canonical, noindex. Automatic sitemap and robots.
- Templates: pick a page template (Default, Landing, Article, Union). Templates fix structure; blocks fill it.
- Menus (header, footer, member app "More" menu) with drag ordering.
- Redirects with hit counts. 404 log suggests redirects.
- Forms builder: fields, validation, spam protection (honeypot plus time check, optional Turnstile), actions on submit (email, create help request, webhook, add to segment).
- Custom code: a "head snippet" and "custom CSS" field, only for the `site.code.manage` permission (off by default), with a warning.
- Everything is cached as full HTML for anonymous visitors (ARCHITECTURE.md §9).

## 6. Copy and templates

**Translations:** the editor lists every lang key with English, each locale, status (missing, draft, reviewed) and where it appears. Overrides are stored in `translations` and win over files. Import and export as CSV for translators. A line is `missing` in a locale when that locale has no line or still holds the English stand-in (the copies of the framework files in `lang/{pcm,ha,yo,ig}` start that way); `lang:missing` lists them per module. CSV columns are `key,locale,value,status`; an import is checked in full first (the key must exist in English, `:placeholders` must match) and saves nothing if any row fails. The language for a request comes from the signed-in user, then the `locale` cookie (`GET /locale/{code}`), then `Accept-Language`, then `core.default_locale`, limited to `core.locales`.

**Templates:** email, SMS, WhatsApp, in-app and push templates per locale.
- Admin-editable text never runs as Blade or PHP. It uses a small safe template syntax: `{{ member.first_name }}`, `{{ order.total | money }}`, `{{ date | date }}`, `{% if %}…{% endif %}`. Only variables declared by the template's notification type are available. Unknown variables fail validation on save.
- Each template shows the variables, a live preview with sample data, a character counter for SMS, and "send a test to me".
- WhatsApp templates sync with the provider's approval status.

## 7. Rules and workflows

There is no general workflow engine (too heavy). Instead, each process has a configurable rule set:

| Process | What owners configure |
|---|---|
| Member verification | Matching fields and strictness, auto-approve rules, evidence types allowed, re-check period, payslip retention days, per union overrides |
| Partner onboarding | Requirement sets by partner type, tier and category; review checklists; SLA; who can approve; which field changes need re-review (PARTNERS.md) |
| Offer guardrails | Minimum discount, maximum days live, terms that need review, image rules, auto-approve for trusted partners |
| Pricing | Pricing rules for bills (member discount, platform margin by product, network, provider) |
| Commission | Commission models: percent of sale, fee per redemption, monthly listing fee, featured slot prices, referral fees, minimums, VAT |
| Revenue share | Union share percent, which revenue lines count, statement day, payout threshold, pay by transfer on or off |
| Referrals | Reward amounts, conditions (first purchase), caps |
| Group buys | Deposit percent, refund window, minimum target, who can create, price tiers on or off |
| Family members | How many a member can add, what they can use, per union overrides |
| Reviews | On or off, who moderates, whether partners can reply |
| Union services | On or off per union, who can send an enquiry |
| Broadcasts | Who needs approval, quiet hours, frequency caps per member, allowed channels per owner type |
| Helpdesk | Queues, routing, business hours, holidays, SLA policies, automation rules (when X and Y, do Z), satisfaction survey |
| Programmes | Form, eligibility, review steps, decision templates, budget |
| Data retention | Retention period per data type, within the limits in SECURITY.md §6 |

As built (M3 S3.07), member verification: `Modules\Members\Matching\MemberMatcher` decides approve, review or reject for a staff number and names, from the `active` member lists of the member's organisation and each level above it up to the union, nearest first (the nearest list holding the staff number gives the row). The rules come from `MatchRules::at($org)`, read with `setting($key, $org)` at the member's own organisation, so the cascade and locks apply. Steps, in order: the staff number is used by another verified, retired or pending member of the union (review, `staff_no_in_use`); no active list (review, `no_list`); not on any list (`members.matching.not_on_list`); surname exact, or close when `members.matching.surname` is `close` (a close name under `exact` goes to review as `surname_close`; a different one follows `members.matching.on_mismatch`); first name and branch only when chosen in `members.matching.fields` (first name follows `on_mismatch`, branch goes to review); retired on the list (approve as retired while `members.retired_access` is on, else review); otherwise matched. `members.verification.auto_approve` = `never` turns every approve into review. Every attempt is a `member_verifications` row; `SubmitStaffNumber` counts attempts per person per Lagos day (`members.verification.attempts_per_day`, staff number and payslip together) and decides approve and reject outcomes at once as `system`. An automatic reject is always `no_match`, so a person never learns whether a staff number is on the list (ADR-031). When a list comes into use, `RematchAfterListChange` re-runs the matcher for people in the list's tree waiting with `no_list` or `not_on_list` and approves those who now match.

As built (M3 S3.16), re-checks: `RecheckMember` (as `system`) runs the same matcher for a confirmed member who was confirmed from a list. Still matching: the re-check is approved at once with no text and `recheck_due_at` moves on by `members.recheck_months` (a row marked retired makes the member retired; a retired member stays retired). Otherwise an open review (method `recheck`, reason `not_on_new_list` when a new list does not hold them, the matcher's reason, or `recheck_due` when there is no list or they were confirmed by payslip) and a text; the member stays confirmed. `RecheckDueMembers` (daily 03:20 Lagos) re-checks members whose `recheck_due_at` has come (never when `members.recheck_months` is 0 at their organisation); `RematchAfterListChange` re-checks list-confirmed members of the list's tree when `members.recheck_on_list_upload` is on; `LapseOverdueRechecks` (daily 03:50 Lagos) lapses members whose re-check stayed open past `members.recheck_grace_days` (`LapseMember`: review rejected `recheck_expired`, audit `members.member.lapsed`, text). A union admin who approves the review in time keeps the member confirmed.

As built (M4 S4.08), partner onboarding requirements (ADR-039): what a partner must provide is data in `requirement_sets` and `requirements`. `RequirementResolver::for($partner)` takes the unretired requirements of every active set whose non-empty `applies_to` lists all hold the partner's type slug, tier, category slug and state (one query), merges them by key (the highest-priority set, then the lowest set id, gives type, group, labels, rules and sort; blocking if any set's row blocks; `createdAt` is the earliest row) and orders them by group (business, proof, paid, brand, deal, team, agreement) then sort. Labels and reasons left empty use the lang lines `partners.requirements.defaults.{key}.label|why`. `SaveRequirementSet`, `SaveRequirement` and `RetireRequirement` (platform permission `partners.requirements.manage`) check names, `applies_to` values and the rules for each type (`RequirementRules`), keep a requirement's key and type fixed, bump the set's version and store a revision snapshot in the same transaction; audit entries name the changed columns, never their values. Default sets (data migration): Standard for everyone (business details, owner, tax number, CAC, brand, locations, agreement), Regulated businesses (licence document with expiry) and Group buy suppliers (bank account, supply capacity). `partners.requirements.grace_days` is read by the checklist from S4.10.

As built (M4 S4.10), the setup checklist: each partner has one `partner_requirements` row per resolved key (`SyncPartnerRequirements`, run at apply and by `ResyncRequirementSet` on the `bulk` queue after every set, requirement or retire change, for partners the set matches or that hold one of its rows). Rows are never deleted and sync never changes a status; a row no set asks for any more has `applies` false. A row added for a live partner whose requirement was created after it went live gets a due date `partners.requirements.grace_days` ahead and does not block until then; its owners get `RequirementAdded` (mail and in-app). `Checklist::for($partner)` builds the groups, progress, minutes left and the blocking tasks (needed, not done, with a task page, not given extra time); a type with no task handler shows "Not available yet" and does not block. "Send for review" (`SubmitPartnerForReview`, partner permission `partners.business.manage`) needs no blocking task left and an editable partner; it sets status submitted and `review_due_at` = `partners.review_sla_days` working days ahead, emails the contact and dispatches `PartnerSubmitted`. One sent task can be asked for early review (`RequestEarlyReview`).

Automation rules (helpdesk and partner onboarding) use a simple format: trigger, conditions (all or any), actions. Triggers and actions are registered by modules, so the list grows without core changes.

## 8. Custom fields and taxonomies

- Field definitions on: members, partners, locations, offers, organisations, help requests, programme applications.
- Field types: text, number, date, select, multiselect, boolean, file, phone, email, URL.
- Visibility: who can see and edit (role based). Optional: show on member card, show to partner, required at onboarding.
- Stored in `meta` jsonb. Filterable in admin tables and segments.
- Taxonomies: offer categories, partner types, tags, programme types. Names per locale, icons from the sprite, sort order, nesting.
- As built (M4 S4.01): until the taxonomy editor arrives (CFG-09, M10), terms are the defaults that module manifests declare (`terms`), added to the `terms` table by `terms:sync` (part of `platform:sync`). The sync only adds missing terms, so names an owner changes later are kept. Partners declares `partner_type` (6 terms) and `partner_category` (15 terms).

## 9. Roles and permissions

- Permissions are declared by modules (`module.resource.action`). Owners cannot create permissions, only roles that bundle them.
- Default roles are seeded (SECURITY.md §3) and can be edited or copied.
- Roles can be platform-wide or scoped to an organisation or partner.
- The roles screen shows a matrix and a "what can this role do" plain-language summary.

## 10. Integrations

Each driver declares its own settings (credentials, mode, options) and a "Test connection" action. Credentials are stored encrypted and shown masked. Owners can set a primary and a fallback provider where the driver type allows it (SMS, email, bills). See [INTEGRATIONS.md](INTEGRATIONS.md).

## 11. Modules and feature flags

- Modules page: enable or disable, version, dependencies, link to settings.
- Feature flags (Pennant): on, off, percentage rollout, or for chosen unions, partners or users. Used for gradual launches and pilots.
- Built so far (S1.11): modules define flags with `app(Modules\Core\Flags\FeatureFlags::class)->define($name, $labelKey, $default)` in their service provider; Admin → Feature flags sets each to the module default, on, off or chosen users (audited). Percentage rollout and union or partner targeting come with organisations and partners.

## 12. Moving configuration between environments

Settings, templates, translations, roles, requirement sets, taxonomies and site pages can be exported as a signed JSON bundle and imported elsewhere (for example, staging to production). Import shows a diff and applies in one transaction. Secrets are never exported.

## 13. What still needs a terminal or Coolify

- First server and Coolify setup, DNS, and environment secrets (DEPLOYMENT.md).
- Restoring a full backup onto a new server.
- Investigating crashes the health page cannot explain.

Everything else, including running upgrade tasks, clearing caches, retrying failed jobs, rotating integration keys and taking backups, is in the admin panel.

## 14. Settings catalogue (launch defaults)

Selected settings. Full list is generated at `/admin/settings/catalogue`.

| Key | Default | Scope |
|---|---|---|
| `brand.name`, `brand.short_name`, `brand.code` | set in the installer | platform |
| `core.installed_at` | set when the installer finishes; while empty every page goes to `/install` | platform |
| `core.mail.test_skipped` | false; true when the owner skipped the installer's test email (System → Health warns) | platform |
| `theme.primary`, `theme.link`, `theme.accent` | `#14213D`, `#1D42C2`, `#FFD21F` | platform |
| `theme.radius`, `theme.font`, `theme.default_mode` | 10, `system`, `auto` | platform |
| `identity.code_length` | 6 | platform |
| `identity.code_ttl_minutes` | 10 | platform |
| `identity.code_max_attempts` | 5 | platform |
| `identity.code_resend_seconds` | 60 | platform |
| `identity.code.daily_cap_per_phone` | 10 (1–50) codes per phone in 24 hours | platform |
| `identity.code.per_ip_per_hour` | 20 (1–1000) | platform |
| `identity.code.per_ip_range_per_day` | 100 (1–10000), per IPv4 /24 or IPv6 /48 | platform |
| `identity.code.checks_per_ip_per_minute` | 10 (1–100) | platform |
| `identity.code.allowed_regions` | `['NG']` (two-letter country codes) | platform |
| `identity.email_code.daily_cap` | 10 (1–50) email confirmation codes one person may be sent in 24 hours (partner sign-up, S4.06) | platform |
| `identity.code.whatsapp_enabled` | false (needs a WhatsApp sender, M8) | platform |
| `identity.member.trusted_days` | 90 (1–365) days a code sign-in trusts the device | platform |
| `identity.device.seen_every_minutes` | 5 (1–60) minutes between `devices.last_seen_at` updates | platform |
| `identity.staff_2fa_required` | true | platform |
| `members.verification.auto_approve` | `list_match` (`list_match`, `never`): approve people at once when the matcher says so; `never` sends everyone to the approvals queue (S3.07) | platform, union (lockable) |
| `members.matching.fields` | `['surname']` (`surname`, `first_name`, `branch`): details that must match the list; the staff number always does (S3.07) | platform, union (lockable) |
| `members.matching.surname` | `exact` (`exact`, `close`): close allows one letter different in names of 5 letters or more, or one part of a double name (S3.07) | platform, union (lockable) |
| `members.matching.on_mismatch` | `review` (`review`, `reject`): what happens when the staff number is on the list but a chosen name does not match (S3.07) | platform, union (lockable) |
| `members.matching.not_on_list` | `review` (`review`, `reject`): what happens when no active list holds the staff number (S3.07) | platform, union (lockable) |
| `members.verification.attempts_per_day` | 5 (1–20) proofs (staff number and payslip together) one person may send in a Lagos day (S3.07) | platform |
| `members.verification.payslip_enabled` | true: people may prove membership with a payslip photo; off, the payslip option is hidden and refused (`payslip_off`) at that organisation (S3.09) | platform, union (lockable) |
| `members.verification.payslip_retention_days` | 30 (1–90) days a payslip photo is kept after the union decides, then purged by `PurgeExpiredMedia` (S3.09) | platform |
| `members.card.offline_days` | 30 (1–365) days the saved member card works without data: `X-Card-Expires` on `/app/card/offline` (S3.14; the service worker uses it in S3.15) | platform |
| `members.payslip.max_mb` | 5 (1–10) MB, largest payslip photo (S3.09) | platform |
| `members.recheck_months` | 12 (0–60; 0 = never). Platform and union, lockable at the platform (S3.02) | union |
| `members.retired_access` | true: retired members keep member access; off, they count as lapsed. Platform and union, lockable at the platform (S3.02) | union |
| `members.recheck_on_list_upload` | true: when a list comes into use, confirmed members of its tree who were confirmed from a list (`list_match` or `recheck`) are checked again against it; off at the list's organisation, nothing. Platform and union, lockable (S3.16) | union |
| `members.recheck_grace_days` | 30 (7–180) days an open re-check waits for the union before the member's card stops (`LapseOverdueRechecks`), read at the member's organisation. Platform and union, lockable (S3.16) | union |
| `members.lists.max_upload_mb` | 10 (1–50) MB, largest member list file a union may upload (S3.04) | platform |
| `members.lists.max_rows` | 200000 (1000–1000000) rows; a longer list fails with "too many rows" and keeps none (S3.04) | platform |
| `members.lists.file_keep_days` | 30 (1–90) days an uploaded list file is kept after it is read, then purged by `PurgeExpiredMedia` (S3.05) | platform |
| `members.lists.reupload_months` | 6 (0–24) months after a list comes into use before the people who manage lists are asked for a fresh one, then again each period; 0 = no reminders (S3.05) | platform, union (lockable) |
| `members.referrals_enabled` | true: confirmed members see "Invite a co-worker" and invite links set the `ref` cookie; off, the Me row is hidden, `/app/me/invite` is 404 and links set nothing (S3.19) | platform |
| `members.referral_reward_kobo` | 20000 (0–10000000) kobo recorded for each side of a referral when it is made (`referrals.reward_kobo`); paid into wallets in M6 after the first purchase (S3.19) | platform |
| `members.referral.max_per_month` | 20 (1–1000) referrals one member may record in a Lagos month; later ones are recorded as void (`cap`) (S3.19) | platform |
| `members.family_max` | 4 (0–10) family members a confirmed member may add; 0 turns family members off (the Me row and add form are hidden). Live rows (invited and active) count. Read at the member's organisation. Platform and union, lockable (S3.18) | union |
| `members.family_adds_per_day` | 6 (1–50) times a member may try to add a family member in a Lagos day, refused tries included (each addition sends a text, and a refusal says whether a number belongs to a member). Platform (M3 close review) | platform |
| `identity.app_pin_enabled` | true (members may turn on an app PIN; off hides the row, 404s the PIN routes and never asks) | platform |
| `identity.app_pin.max_attempts` | 5 (3–10) wrong PINs before the PIN locks | platform |
| `identity.app_pin.lock_minutes` | 15 (1–1440) | platform |
| `identity.app_pin.idle_minutes` | 15 (1–1440) minutes without a request before the PIN is asked again | platform |
| `offers.rotating_code_minutes` | 30 | platform |
| `offers.min_discount_bps` | 500 | platform |
| `offers.auto_approve_trusted` | true | platform |
| `offers.reviews_enabled` | true | platform |
| `offers.union_services_enabled` | true | union |
| `commerce.checkout.methods` | transfer, card, ussd, credits | platform |
| `commerce.pending_timeout_minutes` | 10 | platform |
| `commerce.auto_refund_after_minutes` | 30 | platform |
| `groupbuys.deposit_bps` | 10000 | union |
| `groupbuys.refund_window_days` | 5 | platform |
| `groupbuys.tiers_enabled` | true | platform |
| `orgs.revenue_share_auto_payout` | false | platform |
| `orgs.applications.reply_days` | 5 (1–60) working days promised on the union application form and in its emails | platform |
| `orgs.union_agreement.version`, `orgs.union_agreement.summary` | `draft-1`; empty (the portal shows placeholder text until M4) | platform |
| `orgs.union_search.min_similarity` | 30 (10–90): the `pg_trgm` word similarity, in hundredths, a union name or short name must reach to be listed in the member union search (a name that contains the search text is always listed) | platform |
| `core.forms.min_fill_seconds`, `core.forms.per_ip_per_hour` | 3 (0–60); 5 (1–1000) posts per address an hour on public forms (`throttle:public-form`) | platform |
| `core.hosts.union` | empty (the union portal is at `/union` on the main host) | platform |
| `core.hosts.partner` | empty (the partner portal is at `/partner` on the main host) | platform |
| `partners.apply.restricted_categories` | betting, lending, alcohol (partner category slugs): an application in one of these categories is refused kindly and nothing is stored. The settings form labels each slug with its category term name (`optionsFromTerms()`: current locale, English fallback) | platform |
| `partners.apply.restricted_words` | bet, casino, loan shark (2–40 characters each): a business name holding one as a word of its own is flagged `restricted_words` for review, never refused | platform |
| `partners.duplicates.min_similarity` | 60 (30–95): how close (pg_trgm similarity, in hundredths) a business name must be to an existing partner's in the same state for the apply flow to offer "Join your team's account" (S4.07) | platform |
| `partners.access_requests.expire_days` | 14 (1–60): days a request to join a partner's team waits for an owner before it expires | platform |
| `partners.requirements.grace_days` | 30 (7–180): days a live partner has to meet a requirement added after it went live; the requirement does not block until then (ADR-039, used from S4.10) | platform |
| `partners.portal.mfa_required` | true: every partner portal user sets up an authenticator app before using the portal (read on each request) | platform |
| `partners.brands.max` | 20 (1–200): the most brands one partner can have (S4.18) | platform |
| `partners.brands.logo_max_mb` | 2 (1–10): the largest brand logo upload, in MB (S4.18) | platform |
| `partners.brands.logo_cache_seconds` | 3600 (0–86400): how long browsers and proxies may keep a logo of a partner that is not live yet; a live partner's logo is cached a year as immutable (M4 close review) | platform |
| `partners.locations.max` | 5000 (1–100000): the most open locations one partner can have; closed locations do not count (S4.19) | platform |
| `partners.locations.import_max_rows` | 2000 (100–20000): the most rows (after the header) in one location import file (S4.21) | platform |
| `partners.locations.import_max_mb` | 5 (1–10): the largest location import file, in MB; never more than PHP accepts (S4.21) | platform |
| `partners.agreements.notice_days` | 30 (0–90): when partners signed an earlier version, a new agreement version must start at least this many days (Lagos dates) after it is published (S4.22) | platform |
| `programmes.payouts_enabled` | false | platform |
| `partners.review_sla_days` | 2 (1–20): working days (Monday to Friday, Lagos) promised for a review; the due date is 17:00 on the last day. Replaces the planned `partners.review_sla_hours` (never built). Public holidays are not skipped until business hours arrive in M9 (S4.10) | platform |
| `partners.documents.max_mb` | 10 (1–10): the largest partner document upload in MB; a requirement's own `max_mb` can only be lower. PHP accepts 12 MB (S4.12) | platform |
| `partners.documents.replaced_keep_days` | 90 (7–365): days a replaced partner document is kept before the daily purge removes it (S4.12) | platform |
| `partners.documents.remind_days` | `[30, 14, 3]` (a list of whole numbers, each 1–120, at most 5): days before a partner document's expiry date when the people who manage the business are reminded by email and in the portal; the day after the date the task is marked expired (daily job `RemindExpiringDocuments`, 07:20 Lagos, S4.13). A list setting holds whole numbers when its definition calls `integerItems()` | platform |
| `partners.checks.driver` | `fake` (`fake`, `dojah`): the business identity-check driver; the fake answers every check as unavailable in production, so tasks fall back to an upload (S4.14, ADR-040) | platform |
| `partners.checks.timeout_seconds` | 5 (1–30): seconds to wait for the check provider | platform |
| `partners.checks.per_partner_per_day` | 10 (1–100): checks one partner can run in a Lagos day; past it a check is stored as unavailable (`cap`) without calling the provider | platform |
| `partners.checks.per_user_per_day` | 5 (1–100): the most identity checks one person can run in a Lagos day, whichever partners they act for; past it the driver is not called and the row says `cap` (M4 close review) | platform |
| `partners.checks.not_found_flag_after` | 3 (1–20): not-found answers for one partner before it is flagged `checks_not_found` for review (M4 close review) | platform |
| `partners.checks.name_pass` | 85 (50–100): name match score that passes | platform |
| `partners.checks.name_review` | 60 (0–99): name match score that goes to review; must be below `name_pass` (checked when either is saved) | platform |
| `partners.checks.cost_kobo.cac`, `.tin`, `.bank_account`, `.nin` | 0 (money, up to ₦100,000): what one check of the type costs, recorded on each check the provider answered | platform |
| `partners.checks.dojah.environment` | `live` (select: live, sandbox): which Dojah service the driver calls, mapped in code to `https://api.dojah.io` and `https://sandbox.dojah.io`, so the secret key and the numbers can never be sent to another host. Replaced the free `partners.checks.dojah.base_url` in the M4 close review (a saved sandbox address was carried over) | platform |
| `partners.checks.dojah.app_id` | empty (up to 100 characters): the App ID from the Dojah dashboard | platform |
| `partners.checks.dojah.secret_key` | empty (secret: encrypted, masked, never exported or logged): the Dojah secret key. Without the app ID and the key every Dojah check answers unavailable (`not_configured`) and no request is sent | platform |
| `partners.flags.new_business_months` | 6 (1–36): a CAC registration younger than this many months flags the partner `new_business` for review when the CAC lookup is confirmed (S4.16) | platform |
| `partners.health.pause_below` | 40 | platform |
| `messaging.sms.driver` | `fake` (`fake`, `termii`; the fake is refused in production) | platform |
| `messaging.sms.sender_id` | empty (3–11 letters, numbers or spaces) | platform |
| `messaging.sms.termii.base_url` | `https://api.ng.termii.com` (copy it from the Termii dashboard) | platform |
| `messaging.sms.termii.api_key`, `messaging.sms.termii.secret_key` | empty (secret) | platform |
| `messaging.sms.timeout_seconds` | 5 (1–30) | platform |
| `messaging.sms.daily_cap` | 2000 (1–1000000); sending stops for the day when reached, and staff with `core.health.view` get one notice that day | platform |
| `messaging.sms.test_skipped` | false; true when the owner skipped the installer's test text message or chose Set up later (System → Health warns) | platform |
| `messaging.quiet_hours` | 21:00–07:00 | platform |
| `messaging.max_marketing_per_week` | 3 | platform |
| `messaging.union_broadcast_approval` | true | platform |
| `messaging.ussd_enabled` | false | platform |
| `support.first_response_target` | 4 working hours | platform |
| `support.csat_enabled` | true | platform |
| `site.page_cache_minutes` | 60 | platform |
| `members.privacy.request_days` | 30 (1–30) days to answer a data request: its due date (S3.20; replaces `privacy.data_request_days`, since a key starts with its module key) | platform |
| `members.privacy.export_keep_days` | 7 (1–30) days a "Download my data" file can be downloaded before `PurgeExpiredMedia` removes it (S3.20) | platform |
| `members.reauth_minutes` | 10 (1–60) minutes a text-message code check ("Check it's you") lasts before downloading data or sending a data request (S3.20) | platform |
| `members.privacy.inactive_warn_months` | 23 (6–119) months unused before a member account is warned by text (S3.21) | platform |
| `members.privacy.inactive_delete_months` | 24 (12–120) months unused before a warned member account is anonymised; must be more than the warning months, checked on save (S3.21; replaces `privacy.inactive_delete_months`) | platform |

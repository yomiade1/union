# M5 — Partners II and offers

**Status:** approved (in advance)
**Goal:** a partner sent for review is picked up from a queue sorted by due time, checked on one screen against a checklist set per requirement set, and approved (by two people when the risk calls for it), asked for changes on exact fields and tasks, or rejected with a reason and a date it may apply again; a live partner's legal changes wait for review; partner owners invite staff and give each person a role and the shops they work at; partners build deals with a live member preview, guardrails and a cost estimator, deals go live after review (or at once for trusted partners within the guardrails), and live deals cannot be made worse without notice; members find deals by category, search and distance, save them, show a rotating 6-digit code (or its QR) at the till, even offline from the Card tab, and a cashier checks it in about a second on a basic phone; members can say a deal was not honoured and review a shop after using a deal; unions hide deals or categories from their members and send enquiries about deals aimed at the union itself.

**Covers:** PTR-05, PTR-07, PTR-08 (staff per location, the cashier screen, phone-code sign-in for cashier roles), OFR-01 to OFR-07, UNI-04, UNI-08, MEM-04 (codes for saved deals on the Card tab), MEM-10, and CFG-01 (Offers settings, new Partners settings), CFG-05 (new partner and union permissions in the roles editor), PLT-07 (new screens, emails and PDFs read the brand).
**Target week:** 11 Jan – 15 Jan 2027 (README). S5.01–S5.08 are planned for the first two days; the can-follow slices take whatever time is left.
**Assumes:** M4 merged (`63acb25`); ADR-009 (single database), ADR-013 (dompdf), ADR-014 and ADR-023 (CSP-safe Livewire and Filament: native selects, no Filament repeater, no JavaScript select, no Filament or Livewire file upload, no global search), ADR-028 (role contexts), ADR-033 (private files, native multipart uploads), ADR-034 (what the service worker keeps), ADR-035 (family members), ADR-037 to ADR-043 (partners as built in M4). New decisions written with this plan, all `proposed (M5 plan)`: ADR-044 (Offers module and the deals surfaces), ADR-045 (rotating deal codes), ADR-046 (partner review rounds, checklists and decisions), ADR-047 (changes after going live, partners and deals), ADR-048 (phone-code sign-in for cashier roles), ADR-049 (deal reports and shop reviews before the helpdesk).

Follow the execution protocol in [README.md](README.md) for every slice. Do the slices in order. Commands are written without a prefix; run each through `scripts/run.sh` ([DEVELOPMENT.md](../DEVELOPMENT.md)), except `git` and `bash scripts/*.sh`.

**Must-have slices:** S5.01–S5.06, S5.08, S5.10–S5.23, S5.25–S5.27, S5.31. **Can-follow slices** (still inside M5): S5.07 (changes after going live: no partner is live before the pilot), S5.09 (phone-code sign-in for cashier roles: cashiers can use email, password and the authenticator until then), S5.24 (featured slots: Home and Deals work without them), S5.28 (referral deals: needs a new consent purpose), S5.29 (deal images: the prototype's deal rows use logos and stubs, not photos), S5.30 (go-live launch kit PDFs).

**Order changes from the outline, with reasons.** Outline item 1 (review workspace) is split into the review data and checklist engine (S5.01), the checklist items in the requirements builder (S5.02), the queue with assignment and SLA timers (S5.03) and the reviewer's one screen (S5.04). Item 2 (decisions) is split into approve and reject (S5.05) and request changes (S5.06). Item 3 is S5.07. Staff per location (outline item 7) moves up to S5.08, together with the team invitations M4 left for M5, because the cashier screen needs people tied to locations; phone-code sign-in for cashiers (deferred from M4, ADR-038) is S5.09. Item 4 is split into the module and tables (S5.10) and the rules engine with no UI (S5.11). Item 5 is split into the builder with the "Your first deal" task (S5.12) and the shared deal components with the live preview (S5.13). Offer review and going live (S5.14) is not named in the outline but PARTNERS §11 and §5 Stage 5 need it before members see anything. Item 6 is split into the code engine (S5.15) and the member side (S5.20 in-store, S5.22 online). Item 7 is split into the cashier screen (S5.16) and the redemptions list (S5.17). Item 8 is split: union offer rules (UNI-04, S5.18) come before the deals list because the list must apply them; then the deals list (S5.19), deal details and the code sheet (S5.20), saved deals with the Card tab codes (S5.21), online deals (S5.22) and featured slots (S5.24). Changes to live deals (S5.23) come after saved deals, because a worse change must tell the members who saved the deal. Items 9, 10 and 11 are S5.25, S5.26 and S5.27. The referral type (S5.28) and deal images (S5.29) are split out of items 4 and 5 as can-follow. Item 12 is S5.30. Every outline item stays in M5.

**Left for later milestones (named so nothing is lost):** member price deals sold in the app (type `member_price`: the builder offers it as "Available when in-app sales start" and refuses it; M6 Commerce); fees in the cost estimator from commission models and featured slot invoicing (M7: M5 records `paid_kobo` only); confirming online-link orders by API, webhook or monthly upload, and checking codes by API (M7 Partner API: M5 records link taps as `claimed`); partner dashboard, insights and the health score that deal reports and reviews feed (PTR-09, PTR-10, M7); "Ask a question" as a conversation and the inbox that shows the new in-app notifications (M8: M5 writes `database` notifications and links "Ask a question" to the brand support email); deal reports as helpdesk requests (M9 links each `deal_reports` row to a help request, ADR-049); the 5-minute staff guide article and quiz (M9); member tags in targeting (custom fields, M10), the map of locations (M10), a queued offline "save deal" (M10 PWA pass), the partner directory and union landing pages (M10 site builder); a bank account change after going live (owner only, cooling-off, held payouts: M7, ADR-043); a new owner by platform review with evidence when no owner can approve (M7 with appeals).

## Names used across slices

| Thing | Name |
|---|---|
| Modules | Partners gains `src/{Reviews,Changes,Contracts}`. New module `Offers` (key `offers`, made in S5.10 with `module:make`; `requires: [Core, Identity, Messaging, Orgs, Members, Partners]`, `can_disable: false`). Code under `modules/Offers/src/{Actions,Audit,Codes,Contracts,Data,Enums,Events,Exceptions,Http,Jobs,Listeners,Models,Notifications,Panels/Admin,Panels/Partner,Panels/Union,Policies,Rules,Settings,Support,View}`. Partners, Members and Orgs use nothing from Offers: Offers fills their contracts (`Modules\Members\Contracts\DealsSurface`, `Modules\Partners\Contracts\PartnerDeals`) and registers its task handler in `TaskHandlers` (ADR-044). `tests/Arch/ModuleBoundariesTest.php` gains the three cases. |
| Member app routes (`member-app` group, `member.no_store` first) | `/app/deals` stays `members.deals` (Members' `TabController::deals` renders `DealsSurface::tab()`); Offers adds `/app/deals/saved` (`offers.saved`), `/app/deals/near` (POST `offers.near`, `offers.near.clear`), `/app/deals/{offer}` (`offers.deal`), POST `/app/deals/{offer}/save` (`offers.save`), POST `/app/deals/{offer}/code` (`offers.code.open`) and GET `/app/deals/{offer}/code` (`offers.code`), POST `/app/deals/{offer}/go` (`offers.go`, online links), GET/POST `/app/deals/{offer}/report` (`offers.report`, `.store`), GET/POST `/app/redemptions/{redemption}/review` (`offers.review`, `.store`). `{offer}` and `{redemption}` are ulids; no URL carries a phone, name or location. |
| Partner portal | Nav after M5: Home, Deals (S5.12), Check a code (S5.16), Redemptions (S5.17), Reviews (S5.26), Union services (S5.27), Brands, Locations, Team (S5.08, Team requests becomes a tab of it), Business (Documents, Bank account, Agreement). Plain routes from `routes/partner.php` (names `filament.partner.*`, URLs `/partner/{tenant}/...`): the cashier screen `/partner/{tenant}/check` (`offers.check`, `layouts.cashier`, `permissions-policy:camera=(self)`), the deal preview `/partner/{tenant}/deals/{offer}/preview` (`offers.preview`, `frame-ancestors 'self'`). Access checks use `PartnerAccess::allows($user, $permission, Filament::getTenant())`. |
| Admin | Partners group: Reviews (S5.03, slug `partners/reviews`), Change requests (S5.07, slug `partners/changes`), then Partners, Requirements, Agreements as in M4. New group `offers.nav.offers` "Deals": Deals (S5.14, slug `offers`), Shop reviews (S5.26, slug `offers/reviews`), Deal reports (S5.25, slug `offers/reports`), Featured (S5.24, slug `offers/featured`). Every new Partners admin resource is registered **before** `PartnerResource` in the manifest, so `/admin/partners/{record}` does not catch its URLs. |
| Union portal | Deals for my members (S5.18, slug `deals`), Union services (S5.27, slug `services`). |
| Scopes | Partner-owned Offers models use `BelongsToPartner` (`offers`, `offer_versions`, `offer_codes`, `redemptions`, `offer_code_claims`, `offer_reviews`, `deal_reports`). `offer_union_rules` uses `BelongsToOrganisation`. `service_enquiries` uses both (each scope is `none` on the other surface). `saved_offers` has neither: read only through the member's user (404 otherwise), like `dependants`. `partner_reviews`, `review_requests`, `review_items` and `change_requests` are platform data read in the admin panel, and through the partner (tenant) for the parts a partner sees. Every scoped model has its leak test. |
| Permissions | Partners platform, new: `partners.reviews.assign`, `partners.reviews.decide`, `partners.changes.review` (`partners.applications.review` = work the queue and the checklist). Offers platform: `offers.offers.view`, `offers.offers.review`, `offers.offers.manage`, `offers.reviews.moderate`, `offers.reports.manage`, `offers.featured.manage`, `offers.settings.manage`. Offers partner context (`partner_permissions`): `offers.deals.manage`, `offers.codes.check`, `offers.redemptions.view`, `offers.redemptions.reverse`, `offers.reviews.reply`, `offers.enquiries.answer`. Offers organisation context (`org_permissions`): `offers.union_rules.manage`, `offers.services.view`, `offers.services.enquire`. |
| Roles (`RolesSeeder`, safe to run again; an existing install runs `php artisan db:seed --class=RolesSeeder` once, noted in PROGRESS and DEPLOYMENT §5) | Partner owner: all partner permissions. Business manager: + `offers.deals.manage`, `offers.codes.check`, `offers.redemptions.view`, `offers.redemptions.reverse`, `offers.reviews.reply`, `offers.enquiries.answer`. Partner finance: + `offers.redemptions.view`. Cashier: + `offers.codes.check` (sees only redemptions they checked). Developer: unchanged. Platform Partner manager: + the three new Partners permissions, `offers.offers.view`, `offers.offers.review`, `offers.offers.manage`, `offers.reports.manage`. Content editor: + `offers.reviews.moderate`, `offers.featured.manage`. Support advisor: + `offers.reports.manage`. Union admin: + the three Offers organisation permissions; Branch admin: + `offers.services.view`. |
| Settings | Partners: groups `partners.review`, `partners.changes`, `partners.team` (platform). Offers: `modules/Offers/src/Settings/Schema.php`, permission `offers.settings.manage`; groups `offers.codes`, `offers.guardrails`, `offers.estimator`, `offers.deals`, `offers.reviews`, `offers.reports`, `offers.services`, `offers.featured`; labels under `core.settings.groups.offers_*`. Platform scope unless a slice says union. The catalogue names in CONFIGURATION §14 (`offers.rotating_code_minutes`, `offers.min_discount_bps`, `offers.auto_approve_trusted`, `offers.reviews_enabled`, `offers.union_services_enabled`) are kept as written. |
| Audit actions | `Modules\Partners\Audit\PartnersAuditAction` gains `partners.review.*`, `partners.change_request.*`, `partners.team.*`; new `Modules\Offers\Audit\OffersAuditAction` (`offers.<subject>.<verb>`). Before, after and meta keys never contain a substring `Mask::SENSITIVE_KEY` masks: `pass`, `token`, `secret`, `code`, `otp`, `pin`, `cookie`, `staff_no`, `ippis`, `tin`, `account_no`, `bvn`, `nin`, `api_key`, `authoris`. Words that contain one and so must never be keys in M5: `rating`, `targeting`, `rotating`, `counting`, `reporting`, `posting`, `printing`, `routing`, `listing`, `setting`, `starting`, `waiting`, `repeating`, `accepting`, `continue`, `estimating` (`tin`); `scanning`, `opening`, `running`, `planning`, `owning`, `winning`, `meaning` (`nin`); `shopping`, `pinned`, `opinion`, `mapping` (`pin`); `passed`, `bypass` (`pass`); `codes`, `code_used`, `promo_code`, `barcode` (`code`). Use `status`, `reason`, `decision`, `round`, `items`, `items_ok`, `items_failed`, `fields`, `tasks`, `partner`, `offer`, `version`, `location`, `user`, `member`, `redemption`, `review`, `report`, `enquiry`, `role`, `stars`, `method`, `window`, `audience`, `amount_kobo`, `discount_bps`, `count`, `rows`, `slot`, `surface`, `old`, `new`, `type`. Free text (review notes, change notes, reasons typed by people, comments, enquiries) is never written to the audit log: only `note_set: true` or its length. |
| Hashes and masks | Rotating code secrets are derived, never stored: `hex2bin(Hasher::hash($offer->code_salt.':'.$user->ulid, 'offer_code_secret'))` (`code_salt` 🔒, random per offer). Codes are never stored, logged or audited; `redemptions.code_window` holds the window number only. Pool codes (S5.22) are encrypted with a keyed hash (`Hasher` purpose `offer_pool_code`) for duplicate checks. Referral leads (S5.28): name and phone encrypted, phone hash `PhoneNumber::hash()`. Partners see a member as first name and card ending (`CardEnding::of($member)`: last 4 of `card_no`; a family member shows "Family of card ending 1234"). Logs hold ulids, statuses and counts only. |
| Queues | Partner, member and staff emails and in-app notifications on `messages`; `GoLiveScheduledDeals`, `EndDueDeals`, `ApplyDueDealChanges`, `PurgeCodeClaims`, `NotifySavers` on `bulk`; `RemindDueReviews` on `default`. Code checks run in the request, never queued. |
| Test helpers (`tests/TestCase.php`, `tests/Concerns/OfferHelpers.php`) | `submittedPartner(array $attributes = []): Partner` (S5.01: every blocking task passed or waived, agreement signed, sent for review, round open), `asReviewer(array $permissions = ['core.admin.access', 'partners.partners.view', 'partners.applications.review', 'partners.reviews.decide']): User` (S5.01), `livePartner(array $attributes = []): Partner` (S5.05: live, one open location in Lagos with weekday hours), `offer(Partner $partner, array $attributes = [], string $status = 'live'): Offer` (S5.10; type `instore_rotating`, 15% off, category `medicine`, every location), `asCashier(Partner $partner, ?PartnerLocation $location = null): User` (S5.16: Cashier at that location only, signed in, tenant set), `codeFor(User $user, Offer $offer, int $windowOffset = 0): string` (S5.15), `atWindowStart(int $offset = 0): void` (S5.15: travel to the start of a code window, so tests never straddle a boundary), `assertCannotSeeAcrossPartners` / `assertCannotSeeAcrossScope` for every new scoped model. Existing helpers are unchanged. |
| Migration dates | `2027_01_11_*` (S5.01–S5.09), `2027_01_12_*` (S5.10–S5.15), `2027_01_13_*` (S5.16–S5.21), `2027_01_14_*` (S5.22–S5.27), `2027_01_15_*` (S5.28–S5.30), numbered as given in each slice. Never edit an M4 migration: changed check constraints are dropped and added again in a new migration. |
| Icons | Member sprite gains `pin`, `store`, `flag`, `external`, `star` (S5.19–S5.26; `star` is new, drawn in the prototype's line style; dynamic names listed in `dynamic-icons.txt`). Panels use Heroicons: `OutlinedClipboardDocumentList` reviews, `OutlinedArrowPath` change requests, `OutlinedUsers` team, `OutlinedTag` deals, `OutlinedQrCode` check a code, `OutlinedReceiptPercent` redemptions, `OutlinedStar` shop reviews, `OutlinedFlag` deal reports, `OutlinedSparkles` featured, `OutlinedBriefcase` union services, `OutlinedEyeSlash` deals for my members. |
| Copy | `modules/Offers/lang/{en,pcm,ha,yo,ig}/offers.php` and more lines in `partners.php`; `en` complete, other locales stubbed with the English line. The planned keys `partners.redeem.*` in ui-copy §9 (never built) become `offers.check.*` (the cashier screen lives in Offers); ui-copy.md is changed in S5.16. Member copy says "deal" and "code", never "offer", "redeem" or "OTP"; partner portal copy may say "offer" and "discount" (ui-copy §4). |
| Money | Integer kobo (`*_kobo bigint`) and basis points (`*_bps integer`). **No money moves in M5**: nothing posts to a ledger, charges, pays or refunds. `redemptions.discount_kobo` and `amount_kobo` are records of what the till did; `featured_slots.paid_kobo` is the agreed price, invoiced in M7. `member_price` deals are refused until M6. |

## Choices the owner must approve

Approved in advance by the owner on 2026-12-10: the recommended option is taken for each of the 14 choices below.

Each is expensive to reverse and the docs are silent or open. Recommendation first.

1. **Offers as its own module** that fills contracts in Members and Partners, rather than offers inside Partners (ADR-044). Recommend yes: ARCHITECTURE §3 already lists the module, and the boundary tests keep Partners, Members and Orgs free of it.
2. **How a typed 6-digit rotating code finds its member** (ADR-045): opening "Show my code" while online records a short claim, and the till checks only the codes of claimed member-deal pairs at that partner; an offline member's code is found by the QR (which names the person) or by the cashier typing the card ending. Recommend yes: a search over every saved pair would make a random 6-digit guess succeed far too often.
3. **Offline codes for 12 hours ahead** (`offers.codes.offline_hours`, 0–48) in the saved card page, rather than putting the code secret on the phone (ADR-045). Recommend yes.
4. **Deal limits count per person**, so a family member has their own count, rather than per household (ADR-044). Recommend per person: the family limit (`members.family_max`) already bounds sharing.
5. **A new partner status `rejected`**, and re-applying means the same record goes back to draft after `partners.review.reapply_days` (ADR-046). Recommend yes: the checks, documents and history stay together.
6. **Two-person approval** for partner types `national_brand` and `regulated`, the `strategic` tier and the flags `duplicate_cac`, `restricted_words`, `cac_corrected`, `checks_not_found` (settings; ADR-046). Recommend these defaults.
7. **Change rules as platform settings** (`partners.changes.review_fields`, `partners.changes.review_new_state`) rather than per requirement set (ADR-047). Recommend settings: PARTNERS §11 is one table, not per type.
8. **A worse change to a live deal** waits until the later of the end of the current limit period and `offers.worse_notice_days` (14) after members who saved it are told (ADR-047). Recommend yes.
9. **Phone-code sign-in only for roles whose permissions all sit in a cashier allowlist** (`partners.portal.access`, `offers.codes.check`); Business manager keeps email, password and the authenticator (ADR-048). Recommend yes: SECURITY §1 says managers may use a phone code, but Business manager can change business details and deals.
10. **Deal reports as `deal_reports` rows in Offers with a small admin list**, linked to help requests when the helpdesk arrives in M9, rather than building `help_requests` now (ADR-049). Recommend yes.
11. **Shop reviews need a confirmed redemption** (checked at the till, or a link tap confirmed by the partner); self-reported static-code use does not unlock a review (ADR-049). Recommend yes.
12. **Static codes are not checked at the till**; a cashier records one only by scanning or typing the member's card, and only deals within `offers.static_max_discount_bps` / `_kobo` may use them (ADR-045). Recommend yes.
13. **"Near me" keeps the browser's location rounded to 2 decimal places in the session for `offers.near.keep_minutes` (30)**, never in a URL, the database or a log; without it, deals sort by the member's branch LGA, then state (ADR-044). Recommend yes.
14. **Featured slots are editorial in M5**: a paid slot records its agreed price and shows the label "Promoted", invoiced in M7 (ADR-044). Recommend yes.

## Risks

| Risk | Effect | Plan |
|---|---|---|
| 31 slices in one target week | M5 runs into M6's week | Must-have and can-follow marked; the six can-follow slices are self-contained; README allows a slip into the readiness month. |
| Rotating codes are wrong at the till (phone clock wrong, boundary between windows, cashier offline) | Members refused in front of a queue; trust lost | Current and previous windows accepted, next window within `offers.codes.drift_seconds`; tests travel to window edges (`atWindowStart`); the code sheet shows time left; the result screen always says what to do next; card-ending fallback. |
| Code guessing or replay by a dishonest cashier (T14) | Fake redemptions burn members' limits and partner budgets | Claims keep the candidate set small; per-cashier and per-location wrong-code limits; one redemption per person, deal and window; reversals audited; anomaly alerts in M7. |
| The live preview drifts from the member app (PTR-05 "exactly") | Partners publish deals that look different | Preview and member pages render the same Blade components; a test compares the component HTML in both. |
| CSP-safe Filament limits (no repeater, no JavaScript select) make the builder awkward | Slow slices | Builder sections are plain fields saved on blur (the M4 checklist pattern); lists (locations, unions) are native multi-selects or checkbox lists; the preview is a plain page in an iframe. |
| The eligibility query and the deals list get slow with targeting, union rules and limits | Deals tab misses the DESIGN §12 budget | One query with indexed jsonb containment; the list is cached per union, branch and category for `offers.deals.cache_seconds`; per-member limits are checked on the deal page, not the list; `assertQueryCountBelow` on every list. |
| Existing installs keep old partner role templates | Cashiers cannot open the new screen on staging | `RolesSeeder` is idempotent; the step is in PROGRESS, DEPLOYMENT §5 and the S5.31 smoke. |
| `BarcodeDetector` missing (iOS Safari, Firefox) | No camera scan | The camera button shows only when the browser has it; typing always works (PARTNERS §6). |
| Adding a generated column to the M3 `members` table | A long lock on a big table later | Added now, while the table is small, in a Members migration (S5.15); never on an existing production table without a plan. |

## Slice list

| ID | Slice | Depends on |
|---|---|---|
| S5.01 | Review rounds and review checklists: data and engine | M4 |
| S5.02 | Review checklist items in the requirements builder (admin) | S5.01 |
| S5.03 | Review queue: assignment, SLA timers, reminders | S5.02 |
| S5.04 | Reviewer workspace: one screen, checklist, task decisions | S5.03 |
| S5.05 | Decisions I: approve (two-person), reject with re-apply wait, going live | S5.04 |
| S5.06 | Decisions II: request changes on fields and tasks, send again | S5.05 |
| S5.07 | Changes after going live: change rules and change requests (can-follow) | S5.06 |
| S5.08 | Team: invitations, roles, staff per location | S5.07 (S5.06 if S5.07 waits) |
| S5.09 | Phone-code sign-in for cashier roles (can-follow) | S5.08 |
| S5.10 | Offers module, offer tables, offer categories, permissions, surface contracts | S5.09 (S5.08 if S5.09 waits) |
| S5.11 | Offer rules: limits, schedule, eligibility, guardrails, cost estimator | S5.10 |
| S5.12 | Offer builder in the partner portal and the "Your first deal" task | S5.11 |
| S5.13 | Deal components and the live preview | S5.12 |
| S5.14 | Offer review, scheduling, going live with the partner, versions | S5.13 |
| S5.15 | Rotating codes engine: secrets, windows, claims, redemptions, replay and rate limits | S5.14 |
| S5.16 | Cashier "Check a code" screen with location picker and camera scan | S5.15 |
| S5.17 | Redemptions in the partner portal: list, export, reverse | S5.16 |
| S5.18 | Union offer rules: "Deals for my members" | S5.17 |
| S5.19 | Member deals list: categories, search, near me | S5.18 |
| S5.20 | Deal details and the code sheet (in-store) | S5.19 |
| S5.21 | Saved deals, codes ready on the Card tab (offline too), new-deal alerts | S5.20 |
| S5.22 | Online deals: code pools and tracked links | S5.21 |
| S5.23 | Changes to live deals: better now, worse after notice | S5.22 |
| S5.24 | Featured slots on Home and Deals (can-follow) | S5.23 |
| S5.25 | Telling us about a deal that was not honoured | S5.24 (S5.23 if S5.24 waits) |
| S5.26 | Reviews of shops after a redemption | S5.25 |
| S5.27 | Union services: deals for unions and enquiries | S5.26 |
| S5.28 | Referral deals with consent (can-follow) | S5.27 |
| S5.29 | Deal images (can-follow) | S5.28 (S5.27 if S5.28 waits) |
| S5.30 | Go-live launch kit PDFs (can-follow) | S5.29 (S5.27 if both wait) |
| S5.31 | Milestone close | S5.30 |

If a can-follow slice is skipped for time, mark it `todo` with the reason in PROGRESS.md and carry on with the dependency in brackets. Nothing in a must-have slice reads what a can-follow slice builds: without S5.07 a live partner's legal fields stay read-only with "Contact us to change this" (the M4 behaviour for bank accounts); without S5.09 every partner user signs in with email, password and the authenticator; without S5.24 Home and Deals show no featured row; without S5.28 the builder lists the referral type as "Available later"; without S5.29 deals show the brand logo; without S5.30 the "You're live" email has no PDF links.

---

## S5.01 Review rounds and review checklists: data and engine

**Goal:** each time a partner is sent for review a review round opens with its due time; what reviewers check is a list of items set per requirement set and merged like requirements; the partner status can be `rejected` (PTR-07, ADR-046).

**PRD:** PTR-07.

**Create**
```
modules/Partners/database/migrations/2027_01_11_000001_create_review_items_table.php
modules/Partners/database/migrations/2027_01_11_000002_create_partner_reviews_table.php
modules/Partners/database/migrations/2027_01_11_000003_add_rejected_to_partner_status.php
modules/Partners/database/factories/{ReviewItemFactory,PartnerReviewFactory}.php
modules/Partners/src/Models/{ReviewItem,PartnerReview}.php
modules/Partners/src/Enums/{ReviewDecision,ReviewItemResult,RejectReason}.php
modules/Partners/src/Reviews/{ReviewChecklist,ResolvedReviewItem}.php
modules/Partners/src/Actions/OpenReviewRound.php
modules/Partners/src/Listeners/OpenReviewOnSubmit.php
tests/Concerns/ReviewHelpers.php
```

**Change**
- `PartnerStatus`: case `Rejected = 'rejected'` with label; `isEditable()` unchanged (draft, changes_requested).
- `RecordSetRevision`: the snapshot also holds the set's unretired review items.
- `modules/Partners/module.php`: `PartnerSubmitted` → `OpenReviewOnSubmit`.
- `tests/TestCase.php`: `use ReviewHelpers` (`submittedPartner()`, `asReviewer()`).
- `docs/DATA-MODEL.md` (`review_items`, `partner_reviews`, partner status), ADR-046.

**Migrations**
- `review_items`: `id`, `ulid` unique, `requirement_set_id` FK cascade, `key` varchar(60) (check `^[a-z][a-z0-9_]*$`), `label` jsonb not null (locale → text, `en` required by check), `help` jsonb default `{}`, `sort` integer default 0, `retired_at` timestamptz null, timestamps. Partial unique (`requirement_set_id`, `key`) where `retired_at is null`. Platform data.
- `partner_reviews`: `id`, `ulid` unique, `partner_id` FK partners cascade, `round` smallint not null (1, 2, … per partner), `status` text default `open` (check `open`, `decided`, `withdrawn`), `reviewer_id` FK users null on delete, `assigned_at` timestamptz null, `started_at` timestamptz null, `sla_due_at` timestamptz not null, `reminded_at` timestamptz null, `checklist` jsonb default `{}` (item key → `{result: pass|fail|null, note: text≤500, by: user ulid, at}`), `decision` text null (check `approved`, `changes_requested`, `rejected`), `reason` text null (check: `RejectReason` values), `message` text null (≤2000, shown to the partner), `first_approved_by` FK users null on delete, `first_approved_at` timestamptz null, `decided_by` FK users null on delete, `decided_at` timestamptz null, timestamps. Unique (`partner_id`, `round`); partial unique (`partner_id`) where `status = 'open'`; index (`status`, `sla_due_at`), (`reviewer_id`, `status`). `BelongsToPartner`.
- `add_rejected_to_partner_status`: drop and add `partners_status_check` with `rejected`; add `partners.reapply_after` date null.

**Spec**
- `ReviewChecklist::for(Partner $partner): list<ResolvedReviewItem>` — the unretired items of every set `RequirementResolver` matches for the partner (one query), merged by key (highest priority set wins label and help; sort, then key). `ResolvedReviewItem` (key, label(locale), help(locale)). Default items come from a data migration in S5.02.
- `OpenReviewRound::handle(Partner $partner): PartnerReview` — refuses (`LogicException`) unless the partner is `submitted`; withdraws nothing (a second call returns the open round); round = last + 1; `sla_due_at` = the partner's `review_due_at`; checklist keys from `ReviewChecklist::for` with null results; carries forward every `pass` result and note from the last decided round whose decision was `changes_requested` (PTR-07: other approved data needs no second look). Audit `partners.review.opened` (meta `partner`, `round`).
- `OpenReviewOnSubmit` (queued on `default`, after commit) calls `OpenReviewRound` and, in S5.03, assignment.
- `RejectReason`: `not_eligible`, `could_not_confirm`, `restricted`, `duplicate`, `incomplete`, `other`; labels `partners.review.reasons.*`.
- `PartnerReview::isOverdue()`, `items()` (resolved items with results), `allAnswered()`, `allPassed()`.

**Settings:** none yet.
**Permissions:** `partners.reviews.assign`, `partners.reviews.decide` (manifest `permissions`), granted to Partner manager in `RolesSeeder`.
**Copy:** `partners.status.rejected` "Not accepted", `partners.review.reasons.*` ("We cannot list this kind of business", "We could not confirm your business", "This kind of deal or business is restricted", "This business already has an account", "Some details were missing", "Another reason").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Reviews/ReviewChecklistTest.php` | items of matching sets merged by key, highest priority wins · retired items left out · English fallback · one query (`assertQueryCountBelow(2)`) |
| `modules/Partners/tests/Feature/Reviews/OpenReviewRoundTest.php` | submitting opens round 1 with the due time · a second submit after changes opens round 2 and keeps earlier passes · only one open round (database refuses a second) · not submitted → `LogicException` · audit has no free text |
| `modules/Partners/tests/Feature/Reviews/PartnerReviewScopeTest.php` | `assertCannotSeeAcrossPartners(PartnerReview::class, ...)` |
| `modules/Partners/tests/Feature/PartnerRecordTest.php` | + `rejected` accepted by the check; unknown still refused |

**Verify**
```bash
php artisan migrate                                                       # three migrations
php artisan test --filter='ReviewChecklist|OpenReviewRound|PartnerReviewScope|PartnerRecord'   # all pass
composer check                                                            # green; above 2144
```

**Done when:** sending for review opens a round with checklist keys and due time; the status check takes `rejected`; gate green.

**Commit:** `feat(partners): review rounds and review checklists [S5.01]`

---

## S5.02 Review checklist items in the requirements builder (admin)

**Goal:** owners add, change, order and retire review checklist items per requirement set, with the same versions and history as requirements (PARTNERS §10).

**PRD:** PTR-07, PTR-02 (builder).

**Create**
```
modules/Partners/database/migrations/2027_01_11_000004_seed_default_review_items.php
modules/Partners/src/Data/ReviewItemData.php
modules/Partners/src/Actions/{SaveReviewItem,RetireReviewItem}.php
modules/Partners/src/Panels/Admin/Resources/RequirementSetResource/RelationManagers/ReviewItemsRelationManager.php
```

**Change**
- `RequirementSetResource::getRelations()` adds `ReviewItemsRelationManager` after requirements; the history page lists item changes.
- `docs/CONFIGURATION.md` §1 (review checklists as built).

**Spec**
- `SaveReviewItem::handle(User $staff, RequirementSet $set, ReviewItemData $data, ?ReviewItem $item = null): ReviewItem` — `partners.requirements.manage`; key fixed once saved; English label 3–150 required, other locales optional, help ≤300; in one transaction bumps the set version and records a revision (`RecordSetRevision`); audit `partners.review_item.saved` (meta `set`, `key`, `fields` changed). `RetireReviewItem` sets `retired_at`, same versioning, audit `.retired`.
- Data migration: items on the default sets — Standard: `identity_confirmed` "Business is real and matches its CAC record", `contact_reached` "Contact phone and email confirmed", `deal_fair` "First deal is clear and fair", `no_flags_open` "Risk flags checked"; Regulated businesses: + `licence_valid` "Licence is valid and in date"; Group buy suppliers: + `supply_capacity` "Can supply the quantities promised". Each with revision.
- Relation manager: table key, label, sort, retired badge; form key, sort, `label.{locale}`, `help.{locale}`; retire with confirmation "Retire this item? Reviews opened from now on will not ask for it."; Livewire-lazy like requirements.

**Copy:** `partners.admin.review_items.*` (title "Review checklist", columns, form labels, the retire confirmation, empty "No checklist items. Reviewers will decide without a checklist.").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Admin/ReviewItemsTest.php` | add, change, retire bump the version and write a revision snapshot holding items · key fixed · label English required · permission denied (403 and action refusal) · default items present after migrate · audit keys allowed |

**Verify**
```bash
php artisan migrate                           # default items seeded
php artisan test --filter=ReviewItems         # all pass
composer check                                # green
```

**Done when:** a set's checklist is edited in admin with history; gate green.

**Commit:** `feat(partners): review checklist items per requirement set [S5.02]`

---

## S5.03 Review queue: assignment, SLA timers, reminders

**Goal:** Admin → Partners → Reviews lists open rounds sorted by due time with SLA badges and filters; new rounds are assigned round robin or left for a person to take; reviewers are reminded before the due time and managers are told when one is overdue (PARTNERS §5 Stage 5).

**PRD:** PTR-07.

**Create**
```
modules/Partners/src/Actions/{AssignReview,TakeReview}.php
modules/Partners/src/Reviews/ReviewAssigner.php                  round robin
modules/Partners/src/Jobs/RemindDueReviews.php
modules/Partners/src/Notifications/{ReviewAssigned,ReviewDueSoon,ReviewOverdue}.php
modules/Partners/src/Panels/Admin/Resources/ReviewResource.php
modules/Partners/src/Panels/Admin/Resources/ReviewResource/Pages/ListReviews.php
```

**Change**
- `OpenReviewOnSubmit`: assigns through `ReviewAssigner` when `partners.review.assignment` is `round_robin`.
- `modules/Partners/module.php`: `panels.admin` adds `ReviewResource` **before** `PartnerResource`; schedule `RemindDueReviews` every 15 minutes; notifications `partners.review.assigned`, `.due_soon`, `.overdue`; help key `partners.admin.reviews`.
- `docs/PARTNERS.md` §5 Stage 5 (queue as built), `docs/MESSAGING.md` §6.

**Spec**
- `ReviewResource` (slug `partners/reviews`, nav sort 5, badge = open rounds overdue or due today; `canViewAny` = `partners.applications.review`): columns business, type, state, round, reviewer ("Not assigned"), flags (count with labels in the tooltip text), due ("Due in 3 hours", "Overdue by 1 day" as a danger badge), sent; filters (native, above the table) type, state, reviewer (me, nobody, a person), flags (any of the high-risk flags), overdue; default sort `sla_due_at` asc; 25 a page; row opens the workspace (S5.04). Header action "Take the next one" (`TakeReview`). No search in the URL.
- `ReviewAssigner::next(): ?User` — active staff holding `partners.applications.review`, ordered by the oldest `assigned_at` of their last assignment (never assigned first), then id; runs under a cache lock so two submissions at the same moment never pick the same person.
- `AssignReview::handle(User $actor, PartnerReview $review, User $reviewer)` — `partners.reviews.assign`; the reviewer must hold `partners.applications.review`; sets `reviewer_id`, `assigned_at`; audit `partners.review.assigned` (meta `review`, `user`); notifies the reviewer (`partners.review.assigned`, mail and database). `TakeReview::handle(User $reviewer, ?PartnerReview $review = null)` — takes the named round when unassigned, or the open round with the earliest due time and no reviewer; status `in_review` on the partner and `started_at` on the round.
- `RemindDueReviews` (default queue): rounds open, assigned, due within `partners.review.warn_hours` and `reminded_at` null → `ReviewDueSoon` to the reviewer once; rounds overdue and not reminded since they went overdue → `ReviewOverdue` once to staff holding `partners.reviews.assign`. Logs counts only.

**Settings:** `partners.review.assignment` (select `round_robin`, `manual`; default `round_robin`), `partners.review.warn_hours` (4, 1–48).
**Copy:** `partners.admin.reviews.*` (nav "Reviews", columns, "Not assigned", "Due in :time", "Overdue by :time", "Take the next one", "Assign", "Nothing to review. New applications show here."), `partners.mail.review_assigned.*`, `.review_due_soon.*`, `.review_overdue.*` (business name, type and due time only).

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Reviews/ReviewQueueTest.php` | list sorted by due · filters · overdue badge · 403 without permission · list query count below 12 · search not in the URL |
| `modules/Partners/tests/Feature/Reviews/AssignReviewTest.php` | round robin spreads three submissions over three reviewers · manual setting leaves it unassigned · assign needs `partners.reviews.assign` · reviewer without review permission refused · take next picks earliest due · audit |
| `modules/Partners/tests/Feature/Reviews/RemindDueReviewsTest.php` | due soon reminded once · overdue told to assigners once · nothing for decided rounds |

**Verify**
```bash
php artisan test --filter='ReviewQueue|AssignReview|RemindDueReviews'   # all pass
php artisan schedule:list                                             # RemindDueReviews every 15 minutes
composer check                                                        # green
```

**Done when:** a sent partner appears in the queue, assigned per the setting, with SLA badges and reminders; gate green.

**Commit:** `feat(partners): review queue with assignment and SLA reminders [S5.03]`

---

## S5.04 Reviewer workspace: one screen, checklist, task decisions

**Goal:** a reviewer sees everything about a partner on one screen (details, check results with scores, documents, flags, the first deal's preview once offers exist, history), answers each checklist item pass or fail with a note, and passes or fails the tasks waiting for a person (fallback uploads, documents, bank accounts in review) (PARTNERS §5 Stage 5).

**PRD:** PTR-07.

**Create**
```
modules/Partners/src/Contracts/PartnerDeals.php                  firstDealsPreview(Partner): ?Htmlable (bound to NoDealsYet)
modules/Partners/src/Support/NoDealsYet.php
modules/Partners/src/Actions/{AnswerReviewItem,DecideTask}.php
modules/Partners/src/Panels/Admin/Resources/ReviewResource/Pages/ReviewPartner.php
modules/Partners/resources/views/panels/admin/review-workspace.blade.php
```

**Change**
- `ReviewResource::getPages()` adds `review` (`{record}` = round ulid, HELP_KEY `partners.admin.review_workspace`).
- `PartnersServiceProvider`: binds `PartnerDeals` to `NoDealsYet` (Offers rebinds in S5.13).
- `SaveBankAccount` status `review` and `UploadBankLetter`: decided here by `DecideTask` (bank account `verified` or `failed`).

**Spec**
- Page (uses `KeepsRecordOutOfSnapshot`): header with business name, status, round, due badge, reviewer, actions (Approve, Request changes, Reject: S5.05 and S5.06; disabled with the reason until then). Sections: Details (as M4's `ViewPartner`, TIN masked), Flags (label, when, detail in words), Checks (type, status, score, date; answers for `partners.checks.view`), Tasks (every needed task with status, note, document link, "Pass" and "Needs a fix" buttons on `submitted` rows), Bank account (bank, last 4, score, letter link; Pass/Fail when `review`), Agreement (version signed), First deals (`PartnerDeals::firstDealsPreview`, "No deals yet." until S5.13), Checklist (each item: label, help, Pass / Fail radios, note; saves on change), History (earlier rounds: decision, reason label, date, reviewer; and the partner's audit entries by action and date only).
- `AnswerReviewItem::handle(User $reviewer, PartnerReview $review, string $key, ?ReviewItemResult $result, ?string $note)` — `partners.applications.review`; round open; key in the round's checklist; note required (5–500) for `fail`; writes `checklist.{key}` with by and at; the first answer sets `started_at` and partner `in_review`; no audit per answer (the decision audits the counts).
- `DecideTask::handle(User $reviewer, PartnerRequirement $row, bool $ok, ?string $note)` — `partners.applications.review`; row `submitted` only (`LogicException` otherwise); ok → `passed`, else `failed` with the note (required, 5–500, shown to the partner); through `SetRequirementStatus` (audited there); a bank account task also sets the bank account `verified`/`failed` (`verified_at`).
- Only the assigned reviewer, or a person with `partners.reviews.assign`, may answer or decide on an assigned round; anyone with the review permission may on an unassigned round (and takes it).

**Copy:** `partners.admin.review.*` (section titles, "Pass", "Needs a fix", "Fail", "Note", "Write what must change. The partner sees this.", "No deals yet.", "Earlier reviews", decision labels, "Approve", "Request changes", "Reject", "Only the assigned reviewer can change this round.").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Reviews/ReviewWorkspaceTest.php` | shows details, flags, checks with scores, tasks, documents, checklist, history · TIN masked, answers hidden without `partners.checks.view` · record attributes not in the Livewire snapshot · 403 without permission · query count below 40 |
| `modules/Partners/tests/Feature/Reviews/AnswerReviewItemTest.php` | pass and fail saved with by and at · fail needs a note · unknown key refused · decided round refused · another person's assigned round refused · first answer sets in_review |
| `modules/Partners/tests/Feature/Reviews/DecideTaskTest.php` | fallback upload passed · failed with note shown on the partner's checklist · bank account in review verified and failed · not submitted refused · audit through SetRequirementStatus |

**Verify**
```bash
php artisan test --filter='ReviewWorkspace|AnswerReviewItem|DecideTask'   # all pass
composer check                                                          # green
```

**Done when:** a reviewer completes the checklist and the waiting tasks on one screen; gate green.

**Commit:** `feat(partners): reviewer workspace with checklist and task decisions [S5.04]`

---

## S5.05 Decisions I: approve (two-person), reject with re-apply wait, going live

**Goal:** a reviewer approves a partner whose checklist and tasks are all done, and the partner goes live (or waits for a second approver when the risk rules say so); or rejects it with a reason and a message, and the partner can start again after the wait; the partner sees its status with the SLA date, what reviewers check, and "You're live" (PARTNERS §5 Stages 5 and 6).

**PRD:** PTR-07.

**Create**
```
modules/Partners/src/Actions/{ApprovePartner,RejectPartner,StartAgain}.php
modules/Partners/src/Reviews/TwoPersonRule.php
modules/Partners/src/Events/PartnerWentLive.php                  partnerId
modules/Partners/src/Notifications/{PartnerLive,PartnerRejected,SecondApprovalNeeded}.php
modules/Partners/resources/views/panels/partner/review-status.blade.php
modules/Partners/resources/views/panels/partner/live.blade.php
tests/Concerns/ReviewHelpers.php                                 + livePartner()
```

**Change**
- `ReviewPartner` page: Approve and Reject actions; Home (partner portal) shows the review status card while `submitted`/`in_review`, the rejection card, or the "You're live" panel (the dashboard replaces it in M7).
- `modules/Partners/module.php`: event `PartnerWentLive` (listeners added by Offers in S5.14); notifications `partners.live`, `partners.review.rejected`, `partners.review.second_needed`.
- `docs/PARTNERS.md` §5 Stages 5 and 6 (as built), `docs/SECURITY.md` §2 (two-person approval), `docs/THREAT-MODEL.md` T13.

**Spec**
- `TwoPersonRule::needed(Partner $partner): bool` — type slug in `partners.review.two_person_types`, or tier in `partners.review.two_person_tiers`, or any flag in `partners.review.two_person_flags`.
- `ApprovePartner::handle(User $reviewer, PartnerReview $review): PartnerReview` — `partners.reviews.decide`; round open; refuses with `ValidationException` key `review` when: a checklist item is unanswered or failed (`partners.admin.review.errors.checklist`), a needed task is not passed or waived (`.tasks`, listing them), no agreement version in force is signed (`.agreement`). Two-person: when needed and `first_approved_by` is null → set it (and at), audit `partners.review.first_approved`, notify holders of `partners.reviews.decide` but the first (`SecondApprovalNeeded`), round stays open; when `first_approved_by` is the same person → refused (`.same_person`). Otherwise: round `decided` with `approved`, `decided_by/at`; partner `live`, `went_live_at` now (kept if already set), `review_due_at` null; audit `partners.review.approved` (meta `partner`, `round`, `items_ok`, `two_person` bool); `PartnerWentLive` after commit; `PartnerLive` to the contact email and active Partner owner accounts (mail and database): subject "You're live on :brand", the lines of `partners.live.*`, links to the portal (and the launch kit when S5.30 is done).
- `RejectPartner::handle(User $reviewer, PartnerReview $review, RejectReason $reason, string $message): void` — `partners.reviews.decide`; message 20–2000 required ("Never a silent rejection"); round `decided` `rejected`; partner `rejected`, `reapply_after` = Lagos today + `partners.review.reapply_days`; audit `partners.review.rejected` (meta `partner`, `round`, `reason`, `note_set`); `PartnerRejected` to the same people (reason label, message, the date they can start again, "Ask a question" to `brand('support_email')`).
- `StartAgain::handle(User $actor, Partner $partner)` — `partners.business.manage` at the partner; status `rejected` and today ≥ `reapply_after` (else `ValidationException` `partner` "You can start again on :date."); status `draft`, tasks kept as they are (failed ones stay failed with their note); audit `partners.partner.started_again`.
- Partner Home cards (prototype "Home: setup checklist" aside): `submitted`/`in_review` → "We'll review this by :date." (existing `partners.review.due`), "What we check" list of the round's checklist labels, "Ask a question" (mailto support email); `rejected` → reason label, message, "You can start again on :date" or the "Start again" button; `live` → the "You're live" panel (`partners.live.title`, three launch steps).

**Settings:** `partners.review.two_person_types` (multiselect of `partner_type` terms; default `national_brand`, `regulated`), `partners.review.two_person_tiers` (multiselect tier; default `strategic`), `partners.review.two_person_flags` (multiselect `PartnerFlag`; default `duplicate_cac`, `restricted_words`, `cac_corrected`, `checks_not_found`), `partners.review.reapply_days` (30, 0–365).
**Copy:** `partners.live.*` ("You're live! Members can now see your deals." (existing title), "Print your counter sticker", "Show your cashiers how to check codes", "Add your next deal"), `partners.review.rejected_*`, `partners.review.start_again*`, `partners.review.checking` "What we check", `partners.admin.review.errors.*`, `partners.mail.live.*`, `.rejected.*`, `.second_needed.*`.

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Reviews/ApprovePartnerTest.php` | approve makes the partner live and fires `PartnerWentLive` · unanswered or failed item refused · open task refused, listing tasks · unsigned agreement refused · two-person: first approval waits and notifies, same person refused, second person makes it live · rule by type, tier and flag · permission denied · audit · emails name the brand |
| `modules/Partners/tests/Feature/Reviews/RejectPartnerTest.php` | reason and message required · partner rejected with re-apply date · email holds reason and date · start again refused before the date, allowed after, tasks kept · permission denied |
| `modules/Partners/tests/Feature/Portal/ReviewStatusCardTest.php` | in review card shows the date and the checklist labels · rejection card · live panel · Cashier sees the cards without actions |

**Verify**
```bash
php artisan test --filter='ApprovePartner|RejectPartner|ReviewStatusCard'   # all pass
composer check                                                            # green
```

**Done when:** a sent partner can be approved (one or two people) and go live, or be rejected with a reason and start again later; gate green.

**Commit:** `feat(partners): approve and reject partners with two-person approval [S5.05]`

---

## S5.06 Decisions II: request changes on fields and tasks, send again

**Goal:** a reviewer picks the exact business fields and tasks that need a change, with a note on each; the partner sees only those items, highlighted with the note, fixes them and sends again; everything else stays approved (PTR-07 acceptance).

**PRD:** PTR-07.

**Create**
```
modules/Partners/database/migrations/2027_01_11_000005_create_review_requests_table.php
modules/Partners/src/Models/ReviewRequest.php
modules/Partners/src/Data/ChangeItem.php                          target type, key, note
modules/Partners/src/Actions/{RequestChanges,ResolveReviewRequests}.php
modules/Partners/src/Notifications/ChangesRequested.php
```

**Change**
- `ReviewPartner`: "Request changes" modal with checkbox lists for tasks (needed rows) and business fields (`PartnerField` cases) and one note field per ticked item (native inputs, shown for ticked items with the existing CSP-safe Alpine `x-show`).
- `Checklist`/`ChecklistTask`: a task with an open review request shows the note and "Needs a change" first in its group; Home shows "We need a few changes before you can go live" (`partners.review.changes`) with the list.
- Task page (field tasks): the field with an open request shows the note above the control.
- `SubmitPartnerForReview`: from `changes_requested` it refuses while a request is open (`partners.review.requests_open`); sending again keeps `review_due_at` = `partners.review_sla_days` working days ahead and opens the next round (S5.01 carries passes forward).
- `SaveBusinessField`, `SetRequirementStatus` (partner side): call `ResolveReviewRequests` after a change.

**Migrations:** `review_requests`: `id`, `ulid` unique, `partner_review_id` FK cascade, `partner_id` FK partners cascade, `target` text (check `task`, `field`), `key` varchar(60), `note` varchar(500) not null, `resolved_at` timestamptz null, timestamps. Index (`partner_id`, `resolved_at`). `BelongsToPartner`.

**Spec**
- `RequestChanges::handle(User $reviewer, PartnerReview $review, list<ChangeItem> $items, ?string $message = null): void` — `partners.reviews.decide`; 1–30 items; each task key a needed row of the partner, each field a `PartnerField`; note 5–500 each; round `decided` `changes_requested`; partner `changes_requested`; every ticked task row → `failed` with the note via `SetRequirementStatus` (a field item marks the task that owns the field); audit `partners.review.changes_requested` (meta `partner`, `round`, `tasks` keys, `fields` names, `note_set`); `ChangesRequested` (mail and database) to people with `partners.business.manage`: subject "We need a few changes before you can go live", the item labels (never the notes in the email: "Open the partner portal to see what to change.").
- `ResolveReviewRequests::handle(Partner $partner): int` — a task request is resolved when its row is done again (submitted, passed or waived); a field request when the field's value changed since the request (`updated_at` of the change audit); returns how many resolved.
- Rows not named stay as they are: the PTR-07 acceptance test asserts their status and `decided_at` do not change through the whole cycle.

**Copy:** `partners.review.changes` (existing), `partners.review.change_note` "What to change: :note", `partners.review.needs_change` "Needs a change", `partners.review.requests_open` "Change the highlighted items first.", `partners.admin.review.request_*` (modal title, "Business details", "Tasks", "Note for the partner", errors), `partners.mail.changes_requested.*`.

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Reviews/RequestChangesTest.php` | PTR-07: two fields requested → the partner sees only those two items with notes; the other tasks keep passed and are not re-sent · notes required · unknown key refused · permission denied · audit has keys and no notes · email has labels, no notes |
| `modules/Partners/tests/Feature/Reviews/SendAgainTest.php` | send refused while a request is open · changing the field resolves it · re-sent opens round 2 with earlier passes carried · same reviewer kept when still active |
| `modules/Partners/tests/Feature/Reviews/ReviewRequestScopeTest.php` | `assertCannotSeeAcrossPartners(ReviewRequest::class, ...)` |

**Verify**
```bash
php artisan migrate
php artisan test --filter='RequestChanges|SendAgain|ReviewRequestScope'   # all pass
composer check                                                          # green
```

**Done when:** the PTR-07 acceptance row passes in a test; gate green.

**Commit:** `feat(partners): request changes on exact fields and tasks [S5.06]`

---

## S5.07 Changes after going live: change rules and change requests (can-follow)

**Goal:** a live partner changes description, photos, hours and locations in the same state at once; a change to a field in `partners.changes.review_fields` (legal name, CAC, partner type by default) or a location in a new state waits as a change request that staff approve or decline (PARTNERS §11, ADR-047).

**PRD:** PTR-07 (change requests), PARTNERS §11.

**Create**
```
modules/Partners/database/migrations/2027_01_11_000006_create_change_requests_table.php
modules/Partners/database/migrations/2027_01_11_000007_add_pending_to_location_status.php
modules/Partners/src/Models/ChangeRequest.php
modules/Partners/src/Enums/ChangeRequestStatus.php                pending, approved, declined, withdrawn
modules/Partners/src/Changes/ChangeRules.php                      needsReview(Partner, field): bool; newState(Partner, state): bool
modules/Partners/src/Actions/{OpenChangeRequest,DecideChangeRequest,WithdrawChangeRequest}.php
modules/Partners/src/Notifications/ChangeRequestDecided.php
modules/Partners/src/Panels/Admin/Resources/ChangeRequestResource.php
modules/Partners/src/Panels/Admin/Resources/ChangeRequestResource/Pages/{ListChangeRequests,ViewChangeRequest}.php
```

**Change**
- `SaveBusinessField`: for a `live` or `paused` partner, a field the rules name opens a change request instead of saving (the task page shows "Sent for review: :value" and "Withdraw"); other fields save as before. Partner type and category change only through a staff-approved request.
- `SaveLocation`: for a live partner, a new location in a state where the partner has no open location is saved with status `pending` and a change request (when `partners.changes.review_new_state` is on); members never see `pending` locations.
- `LocationStatus`: case `Pending`; `partner_locations_status_check` re-added with `pending`.
- Manifest: `panels.admin` adds `ChangeRequestResource` before `PartnerResource`; permission `partners.changes.review`; notification `partners.change_request.decided`.

**Migrations:** `change_requests`: `id`, `ulid` unique, `partner_id` FK cascade, `subject_type` varchar(100), `subject_id` bigint (the partner or a location), `fields` text (encrypted array: `{field: {before, after}}`), `status` text default `pending` (check), `requested_by` FK users null on delete, `reviewer_id` FK users null on delete, `decided_at` timestamptz null, `note` varchar(500) null, timestamps. Partial unique (`subject_type`, `subject_id`) where `status = 'pending'` (one open request per subject: a new change replaces the pending one); index (`status`, `created_at`). `BelongsToPartner`.

**Spec**
- `DecideChangeRequest::handle(User $staff, ChangeRequest $request, bool $approve, ?string $note)` — `partners.changes.review`; pending only; approve applies the fields through the same code paths with the staff actor allowed by this action only (CAC re-runs `DuplicateFinder::findByCac` and flags; a name change re-runs the name checks as in M4), or sets the location `active`; decline needs a note (5–500); audit `partners.change_request.decided` (meta `partner`, `fields` names, `decision`); `ChangeRequestDecided` to people with `partners.business.manage`.
- Admin list: business, what (field labels or "New location in :state"), asked by, when, status; filters status; view page shows before and after (TIN masked both sides).

**Settings:** `partners.changes.review_fields` (multiselect of `legal_name`, `trading_name`, `cac`, `tax_number`, `type`, `category`, `owner_name`; default `legal_name`, `cac`, `type`), `partners.changes.review_new_state` (true).
**Copy:** `partners.changes.*` ("Sent for review: :value", "We'll check this change and email you.", "Withdraw", "New location in :state", admin columns and decisions, mail subject "Your change to :business was :decision").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Changes/ChangeRulesTest.php` | live partner legal name → request, value unchanged · description and hours save at once · not live → saves as before · setting changes the list · one pending per subject, new change replaces it |
| `modules/Partners/tests/Feature/Changes/DecideChangeRequestTest.php` | approve applies and re-runs checks and flags · decline needs a note · new-state location pending then active · permission denied · audit without values · pending locations hidden from members (checked again in S5.19) |
| `modules/Partners/tests/Feature/Changes/ChangeRequestScopeTest.php` | leak test |

**Verify**
```bash
php artisan migrate
php artisan test --filter='ChangeRules|DecideChangeRequest|ChangeRequestScope'   # all pass
composer check                                                                 # green
```

**Done when:** §11 rows for business fields and locations behave as the table says; gate green.

**Commit:** `feat(partners): change requests after going live [S5.07]`

---

## S5.08 Team: invitations, roles, staff per location

**Goal:** a partner owner sees the team (name, role, shops, status, last sign-in), invites people by email with a role and the shops they work at, changes a person's role or shops, and removes them; adding a Partner owner emails every owner; the "Invite staff" task works (PARTNERS §8 Team, PTR-08).

**PRD:** PTR-08.

**Create**
```
modules/Partners/src/Actions/{ChangePartnerUser,RemovePartnerUser,SetPartnerUserLocations}.php
modules/Partners/src/Support/LocationAccess.php                   locationsFor(User, Partner): Collection; allows(User, Partner, PartnerLocation): bool
modules/Partners/src/Notifications/PartnerOwnerAdded.php
modules/Partners/src/Panels/Partner/Pages/Team.php
modules/Partners/resources/views/panels/partner/team.blade.php
modules/Partners/src/Checklist/Handlers/TeamTask.php
```

**Change**
- `InvitePartnerUser` takes `bool $allLocations = true, array $locationIds = []`; `AddPartnerUser` the same; both refuse locations of another partner.
- `TeamRequests` becomes a tab of Team (route kept; nav entry removed; the badge moves to Team).
- `RequirementType`: case `Team = 'team'`; `requirements_type_check` re-added (migration `2027_01_11_000008_add_team_to_requirement_type.php`); data migration `2027_01_11_000009_add_team_task_to_standard_set.php` adds optional `invite_staff` (group `team`, not blocking) to the Standard set with a revision. `TeamTask` passes when the partner has another active person.
- `docs/PARTNERS.md` §8 (Team as built), `docs/SECURITY.md` §2 (location subset).

**Spec**
- `Team` page (slug `team`, nav sort 60, HELP_KEY `partners.portal.team`; open to `partners.team.manage`): table name, role, shops ("All shops" or names, up to 3 then "+ :count"), status (Active, Invited, Removed), last sign-in (relative); emails masked; actions Invite (name, email, role select of partner roles, "Works at all shops" checkbox, shops checkbox list), Change (role, shops), Remove (confirmation "Remove :name? They can no longer sign in to :business.").
- `ChangePartnerUser::handle(User $actor, PartnerUser $row, ?Role $role, ?bool $allLocations, array $locationIds)` — `partners.team.manage`; the actor must hold every permission of the new role (as `AddPartnerUser`); a person cannot change their own role; the last active Partner owner cannot lose the role; giving Partner owner sends `PartnerOwnerAdded` (security, mail) to every other active owner and the contact email ("New owner" with existing owner approval: PARTNERS §11); audit `partners.team.changed` (meta `user`, `role`, `count` of shops). `PartnerAccess::forget()` and `LocationAccess` memo cleared.
- `RemovePartnerUser` — status `removed`, `partner_user_locations` kept for history; the person's sessions for the partner panel end at the next request (`PartnerAccess` refuses removed rows); last owner refused; audit `partners.team.removed`.
- `LocationAccess::locationsFor($user, $partner)` — open locations of the partner when `all_locations`, else the joined ones that are open; one query per request (memo like `PartnerAccess`).

**Settings:** `partners.team.max` (200, 1–5000): active people per partner.
**Copy:** `partners.team.*` (title "Team", columns, "All shops", "+ :count more", "Invite someone", "Works at all shops", "Shops", role hint "What they can do depends on the role.", errors "You cannot change your own role.", "A business needs at least one owner.", "You can only give a role whose permissions you hold.", "Your team is full (:max people)."), `partners.mail.owner_added.*` (subject "Security: :name is now an owner of :business").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/Team/TeamPageTest.php` | lists people with roles and shops, emails masked · Cashier and Business manager without `partners.team.manage` get 403 · query count below 15 |
| `modules/Partners/tests/Feature/Team/InviteWithLocationsTest.php` | invite with chosen shops stores them · another partner's location refused · team max |
| `modules/Partners/tests/Feature/Team/ChangePartnerUserTest.php` | change role and shops · own role refused · last owner kept · new owner emails other owners · role above the actor refused · audit |
| `modules/Partners/tests/Feature/Team/LocationAccessTest.php` | all shops vs subset · closed shops left out · removed person has none · one query |
| `modules/Partners/tests/Feature/Checklist/TeamTaskTest.php` | optional task passes when a second person is active · never blocks |

**Verify**
```bash
php artisan migrate
php artisan test --filter='TeamPage|InviteWithLocations|ChangePartnerUser|LocationAccess|TeamTask'   # all pass
composer check                                                                                     # green
```

**Done when:** owners manage people, roles and shops; a cashier is tied to chosen shops; gate green.

**Commit:** `feat(partners): team page with roles and staff per location [S5.08]`

---

## S5.09 Phone-code sign-in for cashier roles (can-follow)

**Goal:** a person whose partner role only checks codes signs in to the partner portal with their phone and a 6-digit text code, without a password or authenticator, and can open only the cashier screen and their own checks; everyone else keeps email, password and the authenticator (SECURITY §1, ADR-048).

**PRD:** PTR-08.

**Create**
```
modules/Partners/database/migrations/2027_01_11_000010_add_phone_to_partner_user_table.php
modules/Partners/src/Support/PhoneSignIn.php                      ALLOWED permissions; eligible(PartnerUser): bool
modules/Partners/src/Actions/{SetStaffPhone,RequestStaffCode,SignInStaffByCode}.php
modules/Partners/src/Http/Controllers/StaffSignInController.php   /partner/sign-in/phone, /partner/sign-in/phone/code
modules/Partners/resources/views/staff-sign-in/{phone,code}.blade.php
modules/Partners/src/Http/Middleware/LimitPhoneSessions.php
```

**Change**
- Migration: `partner_user.phone_e164` varchar(16) null, `phone_hash` char(64) null; partial unique (`partner_id`, `phone_hash`) where `phone_hash is not null`; index (`phone_hash`).
- Team page: "Phone for code sign-in" on people whose role is eligible (`PhoneSignIn::eligible`); `InvitePartnerUser` can invite an eligible role by phone with no email (account with `email` null, `type` partner, active; a text with the sign-in address and no code).
- `RequirePartnerMfa`: a session started by phone code (session key `partners.phone_session` = partner_user id) skips the authenticator; `LimitPhoneSessions` (panel middleware) allows such a session only the cashier routes, the redemptions page filtered to the person, sign-out, and the portal home redirect to `/check`; anything else 403. If the person's role stops being eligible, the session ends at the next request.
- Partner sign-in page: link "Sign in with your phone (cashiers)".

**Spec**
- `PhoneSignIn::ALLOWED = ['partners.portal.access', 'offers.codes.check']`; eligible when every permission of the person's role is in the list.
- `RequestStaffCode::handle(PhoneNumber $phone, string $ip)` — always answers the same ("If this phone belongs to a cashier, we sent a code."), sends only when an active eligible `partner_user` holds the hash; uses `RequestSignInCode` (every limit, region and pumping rule of M2 applies; codes are shared by phone hash, so a code proves the phone whichever page asked for it).
- `SignInStaffByCode::handle(PhoneNumber $phone, string $code, Request $request): User` — `ConsumeCode`; logs in the partner account of the eligible row on the `web` guard, regenerates the session, sets `partners.phone_session`; when one phone is a cashier at several partners, the tenant menu lists only those rows; audit `partners.team.phone_sign_in` (meta `user`); the new-device rule of M2 is not applied (partner accounts have no member devices) but the login is audited like staff sign-ins.
- Rate limits: `throttle:sign-in-code` (existing) on both POSTs.

**Settings:** `partners.portal.phone_sign_in` (true).
**Copy:** `partners.staff_sign_in.*` (title "Sign in to check codes", phone label, "Send code", "If this phone belongs to a cashier, we sent a code.", code page as `identity.sign_in.*`), `partners.team.phone*`, `partners.sms.staff_invited` (":brand: :business added you to check member codes. Sign in at :host with this phone.").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Partners/tests/Feature/StaffSignIn/PhoneSignInTest.php` | eligible cashier signs in with a code and lands on Check a code · same answer for an unknown phone, nothing sent · ineligible role gets no code · wrong code limits · session limited to the cashier routes (403 elsewhere) · role widened ends the session · rate limit |
| `modules/Partners/tests/Feature/Team/PhoneInviteTest.php` | invite by phone for an eligible role only · duplicate phone at one partner refused · text has no code |
| `tests/Feature/Security/PanelMfaRoutesTest.php` | + phone sessions pass only the allowed routes |

**Verify**
```bash
php artisan migrate
php artisan test --filter='PhoneSignIn|PhoneInvite|PanelMfaRoutes'   # all pass
composer check                                                     # green
```

**Gotchas:** the cashier routes arrive in S5.16; until then the allowed list names the routes and the test stubs one. If S5.09 is done after S5.16, test the real routes.

**Done when:** a cashier signs in by phone and can only check codes; gate green.

**Commit:** `feat(partners): phone-code sign-in for cashier roles [S5.09]`

---

## S5.10 Offers module, offer tables, offer categories, permissions, surface contracts

**Goal:** the Offers module exists with its tables, categories, settings shell, audit names, copy, permissions and role grants; Members and Partners expose contracts the module fills, so neither depends on Offers (ADR-044).

**PRD:** OFR-01 (types), OFR-02, OFR-03 (columns), PTR-08 (roles).

**Create**
```
modules/Offers/module.php
modules/Offers/src/OffersServiceProvider.php
modules/Offers/src/Settings/Schema.php
modules/Offers/src/Audit/OffersAuditAction.php
modules/Offers/routes/{web.php,partner.php,admin.php}
modules/Offers/lang/{en,pcm,ha,yo,ig}/offers.php
modules/Offers/database/migrations/2027_01_12_000001_create_offers_table.php
modules/Offers/database/migrations/2027_01_12_000002_create_offer_locations_table.php
modules/Offers/database/migrations/2027_01_12_000003_create_offer_versions_table.php
modules/Offers/database/factories/{OfferFactory,OfferVersionFactory}.php
modules/Offers/src/Models/{Offer,OfferVersion}.php
modules/Offers/src/Enums/{OfferType,OfferStatus,OfferAudience,DiscountType,LimitPeriod}.php
modules/Offers/src/Policies/OfferPolicy.php
modules/Members/src/Contracts/DealsSurface.php                    tab(Request): Response; homeSection(User): ?Htmlable; cardCodes(User): ?Htmlable; offlineCardCodes(User): ?Htmlable; meRows(User): list<MenuRow>
modules/Members/src/Support/NoDealsYet.php                        the M3 placeholders
tests/Concerns/OfferHelpers.php
```

**Change**
- `composer.json` autoload maps `Modules\Offers\` and `Modules\Offers\Database\Factories\`.
- `TabController::deals` returns `DealsSurface::tab($request)`; Home and Card views call `homeSection` / `cardCodes`; `/app/card/offline` calls `offlineCardCodes` (all render nothing new with `NoDealsYet`).
- `database/seeders/RolesSeeder.php` and `PartnerRoles::TEMPLATES`: grants in "Names used across slices".
- `tests/Arch/ModuleBoundariesTest.php`: Partners, Members and Orgs use nothing from `Modules\Offers`.
- `docs/DATA-MODEL.md` Offers (as built), `docs/ARCHITECTURE.md` §3 (Offers manifest and contracts), ADR-044.

**Migrations**
- `offers`: `id`, `ulid` unique, `partner_id` FK partners cascade, `brand_id` FK partner_brands null on delete, `audience` text default `members` (check `members`, `organisations`), `type` text (check `instore_static`, `instore_rotating`, `qr_scan`, `online_code`, `online_link`, `member_price`, `referral`), `category_term_id` FK terms restrict (taxonomy `offer_category`), `title` jsonb, `summary` jsonb default `{}`, `terms` jsonb default `{}`, `exclusions` jsonb default `{}` (locale → text; `en` required in `title` by check), `discount_type` text (check `percent`, `amount`, `fixed_price`, `freebie`), `discount_bps` integer null (check 1–10000), `discount_kobo` bigint null (check > 0), `max_discount_kobo` bigint null, `min_spend_kobo` bigint null, `normal_price_kobo` bigint null (for `fixed_price`), `status` text default `draft` (check `draft`, `in_review`, `changes_requested`, `scheduled`, `live`, `paused`, `ended`, `rejected`), `review_note` varchar(500) null, `starts_at`, `ends_at` timestamptz null, `schedule` jsonb default `{}` (`OpeningHours` shape: day → [from, to]; empty = whenever the shop is open), `limits` jsonb default `{}` (`per_member` {count, period}, `per_day`, `total`, `budget_kobo`), `targeting` jsonb default `{"unions":[],"branches":[],"states":[]}` (organisation ulids and state codes; empty = everyone), `all_locations` boolean default true, `estimate_spend_kobo` bigint null (the partner's average bill, used by the estimator and the budget), `code_salt` text not null (encrypted; 16 random bytes hex), `static_code` text null (encrypted; `instore_static` only), `link_url` varchar(500) null (`online_link`), `featured_until` timestamptz null, `version` integer default 1, `sent_at`, `approved_at`, `went_live_at`, `ended_at` timestamptz null, `approved_by` FK users null on delete, `created_by` FK users null on delete, `meta` jsonb default `{}`, timestamps, `deleted_at`. Checks: percent → `discount_bps` set; amount → `discount_kobo`; fixed_price → `discount_kobo` (the member price) and `normal_price_kobo`; `ends_at > starts_at`. Indexes (`partner_id`, `status`), (`status`, `starts_at`), (`status`, `ends_at`), (`category_term_id`, `status`), GIN on `targeting`.
- `offer_locations`: `offer_id` FK cascade, `location_id` FK partner_locations cascade, primary key both (used when `all_locations` is false).
- `offer_versions`: `id`, `offer_id` FK cascade, `partner_id` FK cascade, `version` integer, `snapshot` jsonb (every member-facing column), `status` text (check `current`, `pending`, `applied`, `declined`), `change` text null (check `better`, `worse`, `review`, `neutral`), `applies_at` timestamptz null, `created_by` FK users null on delete, `decided_by` FK users null on delete, timestamps. Unique (`offer_id`, `version`). `BelongsToPartner`.

**Spec**
- Manifest: `requires` as above; `can_disable: false`; `terms` `offer_category` (`medicine`, `food`, `transport`, `school`, `health`, `phone_data`, `household`, `clothing`, `services`, `union_services`, `other`; names `offers.terms.offer_category.*`, no icons in M5); permissions, `partner_permissions`, `org_permissions`; help keys added by later slices.
- `Offer` (`HasUlids`, `SoftDeletes`, `BelongsToPartner`, nothing fillable): `partner()`, `brand()`, `category()`, `locations()` (effective: every open location of the partner when `all_locations`, else the joined open ones; never `pending` or `closed`), `title(?locale)`, `isLive()`, `isEditable()` (draft, changes_requested), `savingText()` ("15% off", "₦500 off", "₦3,500", "Free :item") via `Modules\Offers\Support\SavingText`.
- `OfferType::cashierChecked()` (rotating, qr_scan), `::online()`, `::available()` (all but `member_price`; `referral` only while `offers.referral.enabled` is on, a setting S5.28 adds: until then it is refused).
- `OfferPolicy`: partner people through `PartnerAccess` (`offers.deals.manage` to change); staff `offers.offers.view` / `offers.offers.manage`.
- Helper `offer(Partner $partner, array $attributes = [], string $status = 'live'): Offer`.

**Settings:** groups declared; keys come with later slices.
**Copy:** `offers.module.label` "Deals", `offers.nav.offers` "Deals", the category names ("Medicine", "Food", "Transport", "School", "Health", "Phone and data", "Household", "Clothing", "Services", "For unions", "Other"), enum labels `offers.type.*` (partner portal: "In-store code that changes", "QR scan at the till", "Same code for everyone", "Online code", "Online link", "Sold in the app", "Call back"), `offers.status.*`, `offers.permissions.*`.

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/OffersModuleTest.php` | registered, cannot be disabled · categories after `platform:sync` · lang files in five locales · permissions and partner/org permissions synced · role templates hold the grants |
| `modules/Offers/tests/Feature/OfferRecordTest.php` | discount checks per type · ends after starts · `code_salt` encrypted · soft delete · effective locations leave out closed and pending |
| `modules/Offers/tests/Feature/OfferScopeTest.php` | `assertCannotSeeAcrossPartners` for `Offer`, `OfferVersion` |
| `modules/Members/tests/Feature/DealsSurfaceTest.php` | default binding renders the M3 placeholders on Deals, Home and Card (existing tests unchanged) |
| `tests/Arch/ModuleBoundariesTest.php` | + three boundary cases |

**Verify**
```bash
php artisan module:make Offers                  # then remove example files not listed
php artisan migrate && php artisan platform:sync   # "Terms synced (11 added)"
php artisan test --filter='OffersModule|OfferRecord|OfferScope|DealsSurface|ModuleBoundaries'   # all pass
composer check                                  # green
```

**Gotchas:** `RolesSeeder` gives Admin every permission: harmless as in M4 (`PartnerAccess` never reads `model_has_roles`). Keep the old M3 placeholder copy keys (`members.deals.empty`, `members.card.ready_*`) used by `NoDealsYet`.

**Done when:** the module, tables, categories, permissions and contracts exist; member screens unchanged; gate green.

**Commit:** `feat(offers): offers module, tables, categories and surface contracts [S5.10]`

---

## S5.11 Offer rules: limits, schedule, eligibility, guardrails, cost estimator

**Goal:** one tested place answers "can this person use this deal here, now?", "which deals can this person see?", "does this deal pass the guardrails?" and "what will it cost the partner?", with no UI (OFR-02, OFR-03, PTR-05, ADR-044).

**PRD:** OFR-02, OFR-03, PTR-05 (guardrails, estimator).

**Create**
```
modules/Offers/src/Rules/{OfferSchedule,OfferLimits,Targeting}.php            value objects with fromArray/toArray and validation (InvalidOffer)
modules/Offers/src/Rules/Eligibility.php                         visibleTo(User): Builder; usableBy(User, Offer, ?PartnerLocation, CarbonImmutable): UseCheck
modules/Offers/src/Rules/{UseCheck,UseRefusal}.php               refusal reasons enum
modules/Offers/src/Rules/{Guardrails,GuardrailResult,Guardrail}.php
modules/Offers/src/Rules/CostEstimator.php                       estimate(Offer|OfferDraft, int $members, int $avgSpendKobo): Estimate
modules/Offers/src/Support/MemberAudience.php                    for(User): ?Audience (union id, organisation path, state, lga; family → the adding member's)
modules/Offers/src/Exceptions/InvalidOffer.php
```

**Spec**
- `MemberAudience::for($user)`: `MemberAccess::standing`: `Verified` (and retired) and `Family` see deals; `Pending` sees deals but cannot use them (members.pending.while); others none. Audience = the member's organisation (family: the adding member's), its union and ancestor ids, state and LGA.
- `Eligibility::visibleTo($user)` — offers `live`, `audience = members`, now within `starts_at`/`ends_at`, partner `live` (paused partners' deals hidden), targeting matches (each non-empty list must hold the audience: union ulid in `unions`, any ancestor or own organisation ulid in `branches`, state in `states`), not hidden by an `offer_union_rules` row on the audience's organisation or ancestors (S5.18 adds the table; until then the clause is absent), at least one effective location open (or online type); budget and total not reached (`meta.stopped` set by S5.15). One query, indexed.
- `Eligibility::usableBy($user, $offer, $location, $at)` → `UseCheck` (ok, or `UseRefusal`: `not_member`, `pending`, `not_live`, `not_started`, `ended`, `not_here` (location not in effective locations), `closed_now` (schedule days/hours and the location's hours in Lagos time), `member_limit` (per member and period: day, week (Mon–Sun Lagos), month, ever), `day_limit`, `total_limit`, `budget_reached`). Limits count `redemptions` with status `confirmed` or `claimed` for that person (choice 4) (table in S5.15; until then counts are 0 with a test double).
- `Guardrails::check(OfferDraft $draft, Partner $partner): GuardrailResult` (errors block sending, warnings show): errors — percent below `offers.min_discount_bps`, amount below `offers.min_discount_kobo`, static type above `offers.static_max_discount_bps`/`_kobo`, `ends_at` beyond `offers.max_days_live`, `member_price` type, title empty or over 80, terms over `offers.guardrails.terms_max_chars`, category in `offers.guardrails.exclusions_categories` with no exclusions; warnings — terms mostly capitals (over 60% upper-case letters), "terms apply" with no terms, words in `offers.guardrails.review_words`, discount over 50% ("Can you keep this up? Members come back for deals they can rely on."). Each result has a key, the field and a message key.
- `CostEstimator::estimate(...)`: discount per use = percent × avg spend (capped by `max_discount_kobo`, and 0 under `min_spend_kobo`), amount, or normal minus member price; monthly cost = uses × per use; fees = uses × `offers.estimator.fee_per_redemption_kobo`; member spend = uses × avg spend. Avg spend default: the partner's `estimate_spend_kobo`, else the category's confirmed redemptions with a bill amount over 90 days when there are at least 20, else `offers.estimator.avg_spend_kobo`. All integers (kobo), rounding half up once at the end.

**Settings:** `offers.min_discount_bps` (500, 100–5000), `offers.min_discount_kobo` (20000, 0–10000000), `offers.static_max_discount_bps` (1000), `offers.static_max_discount_kobo` (50000), `offers.max_days_live` (365, 7–730), `offers.guardrails.terms_max_chars` (600, 100–4000), `offers.guardrails.exclusions_categories` (multiselect `offer_category`; default `medicine`, `health`), `offers.guardrails.review_words` (list; default "guaranteed", "free money", "no questions asked"), `offers.estimator.members` (200, 1–100000), `offers.estimator.avg_spend_kobo` (800000), `offers.estimator.fee_per_redemption_kobo` (0).
**Copy:** `offers.refusals.*` (member and cashier wording for each `UseRefusal`), `offers.guardrails.*` (each message, for example "The discount must be at least :min.", "Add what is not included. Members must know before they pay for medicine."), `offers.estimate.*` ("If :members members use this deal each month with an average spend of :spend, it will cost you about :cost in discounts plus :fees in fees. Members like these spend about :member_spend with you.", "No fees during your free period." when fees are 0).

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Unit/Rules/OfferScheduleTest.php` | days and hours in Lagos time · empty = shop hours · holiday hours of the location win |
| `modules/Offers/tests/Unit/Rules/GuardrailsTest.php` | every error and warning case · English messages exist |
| `modules/Offers/tests/Unit/Rules/CostEstimatorTest.php` | the PARTNERS example (200 × ₦8,000 × 15% = ₦240,000) · cap, minimum spend, fixed price · integers only |
| `modules/Offers/tests/Feature/Rules/EligibilityTest.php` | visible by union, branch (ancestor), state · paused partner hidden · not started and ended hidden · family sees the member's deals · pending sees, cannot use · each refusal reason · query count for `visibleTo` (one query) |
| `modules/Offers/tests/Feature/Rules/AvgSpendTest.php` | category average used only with 20 or more bills · fallback order |

**Verify**
```bash
php artisan test --filter='OfferSchedule|Guardrails|CostEstimator|Eligibility|AvgSpend'   # all pass
composer check                                                                          # green
```

**Done when:** rules are tested without UI; gate green.

**Commit:** `feat(offers): eligibility, limits, guardrails and cost estimator [S5.11]`

---

## S5.12 Offer builder in the partner portal and the "Your first deal" task

**Goal:** a partner with `offers.deals.manage` creates a deal from a category template, chooses type and discount, terms, exclusions, locations, schedule, limits and unions, sees guardrails inline and the cost estimate, saves as a draft (every field saves when the person leaves it), duplicates, pauses or ends a deal; "Your first deal" on the checklist is done when one deal is sent (PARTNERS §5 Stage 3, PTR-05).

**PRD:** PTR-05, OFR-01, OFR-02, OFR-03.

**Create**
```
modules/Offers/src/Data/OfferDraft.php
modules/Offers/src/Actions/{CreateOffer,SaveOfferField,SendOfferForReview,DuplicateOffer,PauseOffer,ResumeOffer,EndOffer}.php
modules/Offers/src/Support/OfferTemplates.php                    templates per category (lang keys and defaults)
modules/Offers/src/Panels/Partner/Resources/OfferResource.php    slug deals
modules/Offers/src/Panels/Partner/Resources/OfferResource/Pages/{ListOffers,CreateOffer,BuildOffer}.php
modules/Offers/resources/views/panels/partner/builder.blade.php
modules/Offers/src/Checklist/OfferTask.php                       TaskHandler for type offer
modules/Offers/src/Events/{OfferPublished,OfferStopped}.php
modules/Partners/database/migrations/2027_01_12_000004_add_offer_to_requirement_type.php
modules/Partners/database/migrations/2027_01_12_000005_add_first_deal_to_default_sets.php
```

**Change**
- `RequirementType`: case `Offer = 'offer'`; `RequirementRules` accepts `{min: int}`; check re-added. Data migration: requirement `first_deal` (group `deal`, type `offer`, blocking, minutes 10, rules `{min: 1}`) on Standard and Group buy suppliers, with revisions.
- `OffersServiceProvider::boot`: registers `OfferTask` in `TaskHandlers` (`url()` = the builder, `refresh()` passes when at least `min` deals are `in_review`, `scheduled` or `live`, or sent with the application).
- `SubmitPartnerForReview`: the partner's draft deals that pass the guardrails are sent with it (`SendOfferForReview` with `withApplication: true`), through an event `PartnerSubmitted` listener in Offers (Partners stays unaware).

**Spec**
- Builder page (slug `deals/{record}/build`, HELP_KEY `offers.portal.builder`): left column sections — Basics (template select, brand select, category, title, summary), Type and saving (type radios; `member_price` disabled with "Available when in-app sales start"; discount type and value; maximum discount; minimum spend; normal price for fixed price; static code for static type; link for online link), Terms (terms, exclusions per locale: English required, others in a "Other languages" section), Where (all shops checkbox, shops checkbox list, open shops only), When (starts, ends as native `datetime-local` read as Lagos time; days and hours like location hours: one span a day, "Copy Monday to Tuesday–Friday"), Limits (per member count and period, per day, total, budget in naira with the 80% warning note), Who (unions and branches: native multi-selects of active unions and their branches; states checkbox list; "All unions" when none), Estimate (members per month and average spend inputs, the estimate sentence, updated on blur). Right column: guardrail list (errors and warnings with links to fields) and the preview (S5.13; a placeholder card until then). Footer: "Send for review" (disabled with the reason while errors remain), "Schedule" (trusted partners within guardrails, S5.14), "Save as draft" note "Every change is saved."
- `SaveOfferField::handle(User $actor, Offer $offer, string $field, mixed $value): Offer` — `offers.deals.manage` at the offer's partner; editable statuses only (live deals change through S5.23); validates the one field with the rules of `OfferDraft`; audit `offers.offer.updated` (meta `offer`, `fields`) at most once a minute per field per person (cache key) to keep the log readable.
- `SendOfferForReview::handle(User $actor, Offer $offer, bool $withApplication = false)` — guardrail errors refuse (`ValidationException` keyed by field); a partner not yet live: status `in_review` held until the partner is approved (`meta.with_application`); a live partner: `in_review` with `sent_at`; audit `offers.offer.sent`.
- Pause, resume (live ↔ paused), end (`ended`, `ended_at`; confirmation "End this deal? Members can no longer use it."), duplicate (a new draft with a copy of every field, title "Copy of …"), each audited. Pause and end fire `OfferStopped(offerId, status)` after commit (S5.21 tells savers; `EndDueDeals` fires it too).
- List page (slug `deals`, nav sort 10): title, type, status badge, dates, uses this month (from S5.15, 0 until then), budget used %; filters status; "Create a deal".

**Settings:** none new.
**Permissions:** `offers.deals.manage` (partner).
**Copy:** `offers.builder.*` (section titles from PARTNERS §5 Stage 3, field labels and hints, "Every change is saved.", "Available when in-app sales start", the template names "15% off all medicines", "₦500 off intercity tickets", "10% off foodstuff over ₦5,000", "20% off school books and uniforms"), `offers.portal.*` (list, empty "No deals yet. Create your first deal." with the button), `partners.requirements.defaults.first_deal.label|why` ("Your first deal" / "Members see it when you go live.").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Portal/OfferBuilderTest.php` | create from a template fills title and discount · each field saves on blur and audits · guardrail error blocks Send with the message by the field · member price disabled and refused · another partner's offer 404 · Cashier and Partner finance get 403 · record not in the snapshot |
| `modules/Offers/tests/Feature/Portal/OfferLifecycleTest.php` | send, pause, resume, end, duplicate · live deal not editable here · audit keys allowed |
| `modules/Offers/tests/Feature/Checklist/OfferTaskTest.php` | first deal task blocks Send for review until a deal is sent · sending the application sends passing drafts · the task links to the builder |
| `modules/Offers/tests/Feature/Portal/OfferListTest.php` | list and filter · query count below 12 |

**Verify**
```bash
php artisan migrate
php artisan test --filter='OfferBuilder|OfferLifecycle|OfferTask|OfferList'   # all pass
composer check                                                              # green
```

**Tests that change (setup only, never an assertion):** the data migration puts a blocking `first_deal` task on the Standard and Group buy supplier sets, and `OfferTask` handles it, so every earlier test that sends a partner for review through those sets must mark it done, as M4 did for `brand` and `locations`: the tests found by `grep -rl 'SubmitPartnerForReview\|send_for_review\|submittedPartner' modules/Partners/tests tests` gain one call to the new helper `markTaskDone($partner, 'first_deal')` (TestCase). `submittedPartner()` does it itself. The commit body lists each changed file.

**Done when:** a partner builds and sends a deal with guardrails and estimate; the first-deal task works; gate green.

**Commit:** `feat(offers): offer builder with guardrails and the first deal task [S5.12]`

---

## S5.13 Deal components and the live preview

**Goal:** the member deal row, deal ticket, deal details and coupon are Blade components used by the member app and by a preview page that the builder shows next to the form, switching between the phone deal page and the list row; the reviewer workspace shows the same preview (PTR-05 "matches the member app exactly").

**PRD:** PTR-05.

**Create**
```
resources/views/components/ui/{stub,ticket,coupon,result,countdown,logo}.blade.php     DESIGN §5
modules/Offers/resources/views/components/{deal-row,deal-ticket,deal-details,deal-where}.blade.php
modules/Offers/src/View/DealView.php                             for(Offer, ?User, ?locale): DealView (title, saving text, partner, logo url or initials, kind, facts, where)
modules/Offers/src/Http/Controllers/Partner/PreviewController.php
modules/Offers/resources/views/preview.blade.php                 layouts.app without tab bar, a "Preview" banner
modules/Offers/src/Support/OffersPartnerDeals.php                implements Partners\Contracts\PartnerDeals
```

**Change**
- `routes/partner.php`: GET `deals/{offer}/preview?view=page|row` (`offers.preview`); response header `Content-Security-Policy` with `frame-ancestors 'self'` (the app policy otherwise; `SecurityHeaders` keeps a response's own policy since M4).
- Builder right column: `<iframe title="Preview of the deal for members">` with `src` carrying the offer's `updated_at` timestamp, so a saved field reloads it; buttons "Phone" and "List" (links changing `view`).
- Component gallery (`/admin/ui`): the six new `x-ui` components in both themes.
- `OffersServiceProvider` binds `PartnerDeals` to `OffersPartnerDeals` (the workspace's "First deals" section).

**Spec**
- Prototype screens: "Deals" (deal row: stub, title, partner, kind and distance, save button), "Deal details and code" (ticket with saving and "About ₦1,020 saved on a ₦6,800 bill" when the partner's average spend is known, How to use it, Details, Where), "Show this at the till" (coupon). Classes and markup follow the prototype; no inline styles.
- The preview renders as a member of the first targeted union would see it, with sample member "Ada" and card ending "0000"; codes show "000 000" and no QR.
- `DealView` is the only place that formats deals for members; S5.19–S5.22 use it.

**Copy:** `offers.deal.*` ("How to use it" steps, "Details", "Ends", "Use", ":count times a :period", "Not included", "Open", "Where", "Online shop", "They call you", "About :amount saved on a :bill bill"), `offers.preview.*` ("Preview: members see this", "Phone", "List").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Portal/PreviewTest.php` | preview HTML of the row and ticket equals the member components' HTML for the same offer (string compare after removing the banner) · framed only by self · another partner's offer 404 · Cashier 403 |
| `tests/Feature/Ui/ComponentsTest.php` | stub, ticket, coupon, result, countdown, logo render their states; countdown not announced every second (`aria-live` off) |
| `modules/Offers/tests/Unit/DealViewTest.php` | saving text per discount type · facts lines · initials when no logo |
| `modules/Partners/tests/Feature/Reviews/ReviewWorkspaceTest.php` | + first deals preview shown |

**Verify**
```bash
php artisan test --filter='Preview|ComponentsTest|DealView|ReviewWorkspace'   # all pass
npm run build && npm run budget                                              # within budgets
composer check                                                               # green
```

**Done when:** the builder shows a preview that matches the member components; gate green.

**Commit:** `feat(offers): deal components and live preview in the builder [S5.13]`

---

## S5.14 Offer review, scheduling, going live with the partner, versions

**Goal:** staff review sent deals in Admin → Deals and approve (live now or at the start time) or send back with a note; trusted partners' deals within the guardrails go live without review; a new partner's first deals go live when the partner is approved; scheduled deals start and ended deals stop on time; every approval keeps a version (PARTNERS §11, PTR-05).

**PRD:** PTR-05, OFR-01, OFR-03 (schedule).

**Create**
```
modules/Offers/src/Actions/{ApproveOffer,ReturnOffer,RejectOffer,PublishOffer}.php
modules/Offers/src/Listeners/GoLiveWithPartner.php               on PartnerWentLive
modules/Offers/src/Jobs/{GoLiveScheduledDeals,EndDueDeals}.php
modules/Offers/src/Notifications/OfferDecided.php
modules/Offers/src/Panels/Admin/Resources/OfferResource.php
modules/Offers/src/Panels/Admin/Resources/OfferResource/Pages/{ListOffers,ViewOffer}.php
```

**Change**
- Manifest: listener `PartnerWentLive` → `GoLiveWithPartner`; schedule `GoLiveScheduledDeals` and `EndDueDeals` every 5 minutes; notification `offers.offer.decided`; help keys.
- `SendOfferForReview`: a `trusted` partner with no guardrail warnings and `offers.auto_approve_trusted` on → `PublishOffer` at once (audit says `auto`).

**Spec**
- `PublishOffer::handle(Offer $offer, User|string $by)` — writes `offer_versions` (status `current`, the snapshot) and bumps `version`; `starts_at` in the future → `scheduled`, else `live` with `went_live_at`; `approved_at/by`; fires `OfferPublished(offerId)` after commit when the deal goes live (S5.21 listens). `GoLiveScheduledDeals` fires it too.
- `ApproveOffer::handle(User $staff, Offer $offer)` — `offers.offers.review`; `in_review` only; a partner not live → refused ("Approve the partner first; its first deals go live with it."); guardrail errors re-checked; then `PublishOffer`; audit `offers.offer.approved`; `OfferDecided` to people with `offers.deals.manage`.
- `ReturnOffer::handle(User $staff, Offer $offer, string $note)` — note 5–500; status `changes_requested`, `review_note`; partner sees the note at the top of the builder. `RejectOffer` — `rejected` with a note, cannot be sent again (duplicate to try again).
- `GoLiveWithPartner` — the partner's deals `in_review` with `meta.with_application` → `PublishOffer` by the approving reviewer (PARTNERS §5 Stage 5 "Approve: partner and first deals go live").
- `GoLiveScheduledDeals` (`scheduled` whose `starts_at` passed → `live`), `EndDueDeals` (`live`/`paused` whose `ends_at` passed → `ended`); idempotent; log counts.
- Admin list (slug `offers`, nav group Deals, sort 10, `offers.offers.view`): partner, title, type, status, sent, due (`sent_at` + `offers.review_sla_days` working days); filters status, type, category; default status `in_review` by sent. View page: the preview (same components), guardrail results, the partner's flags and health band (null until M7), versions with what changed; actions Approve, Send back, Reject.

**Settings:** `offers.auto_approve_trusted` (true), `offers.review_sla_days` (1, 1–10).
**Copy:** `offers.admin.*` (list, view, actions, errors), `offers.mail.decided.*` ("Your deal :title is live", "… starts on :date", "We need a change to :title", "We cannot list :title").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Admin/OfferReviewTest.php` | approve live and scheduled · partner not live refused · send back shows the note in the builder · reject · permission denied · audit · list query count below 12 |
| `modules/Offers/tests/Feature/GoLiveWithPartnerTest.php` | approving the partner publishes the first deals with versions · drafts not sent stay drafts |
| `modules/Offers/tests/Feature/AutoApproveTest.php` | trusted, no warnings → live without review · warning → review · setting off → review |
| `modules/Offers/tests/Feature/ScheduleJobsTest.php` | scheduled goes live on time · ended on time · running twice changes nothing |

**Verify**
```bash
php artisan test --filter='OfferReview|GoLiveWithPartner|AutoApprove|ScheduleJobs'   # all pass
php artisan schedule:list                                                          # both jobs every 5 minutes
composer check                                                                     # green
```

**Done when:** deals go live through review, with the partner or automatically for trusted partners; gate green.

**Commit:** `feat(offers): offer review, scheduling and versions [S5.14]`

---

## S5.15 Rotating codes engine: secrets, windows, claims, redemptions, replay and rate limits

**Goal:** a member's code for a deal changes every `offers.rotating_code_minutes`, cannot be computed without the server key, is accepted at the till for the current and previous window only, works once per window, and cannot be guessed at the till; every use is a redemption row that enforces the deal's limits (PARTNERS §6, OFR-06, THREAT-MODEL T14, ADR-045).

**PRD:** OFR-01, OFR-03, OFR-06.

**Create**
```
modules/Offers/database/migrations/2027_01_12_000006_create_redemptions_table.php
modules/Offers/database/migrations/2027_01_12_000007_create_offer_code_claims_table.php
modules/Members/database/migrations/2027_01_12_000008_add_card_last4_to_members_table.php
modules/Offers/src/Models/{Redemption,CodeClaim}.php
modules/Offers/src/Enums/{RedemptionStatus,RedemptionMethod,CheckOutcome}.php
modules/Offers/src/Codes/{RotatingCode,CodeSecret,CodeWindow,QrPayload,CardEnding}.php
modules/Offers/src/Actions/{ClaimCode,CheckCode,RecordRedemption,AddBillAmount}.php
modules/Offers/src/Codes/{CheckResult,CashierLimiter}.php
modules/Offers/src/Jobs/PurgeCodeClaims.php
modules/Offers/src/Events/{DealRedeemed,BudgetWarning}.php
```

**Migrations**
- `redemptions`: `id`, `ulid` unique, `offer_id` FK offers restrict, `partner_id` FK partners cascade, `member_id` FK members null on delete (the card owner; for family, the adding member), `user_id` FK users null on delete (who used it), `location_id` FK partner_locations null on delete, `partner_user_id` FK partner_user null on delete (the cashier), `method` text (check `rotating`, `qr`, `static`, `pool`, `link`, `referral`), `code_window` bigint null, `amount_kobo` bigint null (bill before the deal, check ≥ 0), `discount_kobo` bigint not null default 0 (check ≥ 0), `estimated` boolean default false (discount from the average, not a bill), `status` text default `confirmed` (check `claimed`, `confirmed`, `reversed`), `reversed_reason` text null (check `mistake`, `member_left`, `wrong_deal`, `other`), `reversed_by` FK users null on delete, `reversed_at` timestamptz null, `redeemed_at` timestamptz not null default now, timestamps. Partial unique (`offer_id`, `user_id`, `code_window`) where `code_window is not null and status <> 'reversed'` (replay); indexes (`offer_id`, `user_id`, `redeemed_at`), (`partner_id`, `redeemed_at`), (`location_id`, `redeemed_at`), (`partner_user_id`, `redeemed_at`). `BelongsToPartner`.
- `offer_code_claims`: `id`, `offer_id` FK cascade, `partner_id` FK cascade, `user_id` FK users cascade, `code_window` bigint, `expires_at` timestamptz, `created_at`. Unique (`offer_id`, `user_id`, `code_window`); index (`partner_id`, `expires_at`). `BelongsToPartner`.
- `members.card_last4` char(4) generated always as (`right(card_no, 4)`) stored, index (`card_last4`) — Members migration; `Member` hides nothing new.

**Spec**
- `CodeSecret::for(User $user, Offer $offer): string` (32 raw bytes) = `hex2bin(Hasher::hash($offer->code_salt.':'.$user->ulid, 'offer_code_secret'))`. Never stored, never sent to a browser, never logged. Rotating `code_salt` (`RotateOfferCodes`, staff `offers.offers.manage`, audited) voids every code of the deal at once.
- `CodeWindow::at(CarbonImmutable $t): int` = `intdiv($t->timestamp, period)` with period = `offers.rotating_code_minutes` × 60 read once per request; `startOf(int)`, `endOf(int)`.
- `RotatingCode::at(string $secret, int $window): string` — RFC 4226 dynamic truncation of `hash_hmac('sha256', pack('J', $window), $secret, true)`, 6 digits, left-padded. Test vectors from RFC 6238 Appendix B (SHA-256 seed, 8 digits truncated to the 6 low digits).
- **Windows accepted:** current `w`, previous `w-1`; next `w+1` only when now is within `offers.codes.drift_seconds` of `startOf(w+1)` (a phone clock ahead). Nothing older: a cashier checking later than the previous window gets "This code is too old" (CheckOutcome `expired`).
- `ClaimCode::handle(User $user, Offer $offer, CarbonImmutable $now): string` — called when the member opens "Show my code" online (S5.20); `usableBy` must allow it now (except location, unknown until the till); upserts a claim for `w` (expires `endOf(w+1)`); returns the code. One claim per person, deal and window.
- `CheckCode::handle(User $cashier, Partner $partner, PartnerLocation $location, string $input, ?string $cardEnding = null): CheckResult` — the cashier needs `offers.codes.check` at the partner and the location in `LocationAccess::locationsFor` (else `AuthorizationException`); `CashierLimiter` refuses first when locked. Input normalised (digits only for a typed code; a QR payload `D1.{user ulid}.{6 digits}` parsed by `QrPayload`). Candidates:
  1. QR: that user, the partner's live `cashierChecked()` deals usable at the location.
  2. Typed with no card ending: the claims of this partner whose `expires_at` is ahead (users × deals), at most `offers.codes.max_candidates` (500; beyond that the screen asks for the card ending).
  3. Typed with a card ending (4 characters, Crockford base32, upper-cased): members with that `card_last4` and their active family users who saved or claimed one of the partner's live rotating deals.
  For each candidate compute codes for the accepted windows (`hash_equals`). Exactly one match → `RecordRedemption`; none → outcome `not_valid` and a limiter strike; two or more (vanishingly rare) → outcome `need_card` (no strike) asking for the card ending.
- `RecordRedemption::handle(...)`: in a transaction with `SELECT … FOR UPDATE` on the offer row: `usableBy` at the location and now (refusal → outcome with the reason, no row); replay → outcome `used` with the earlier row's time and, when it was this partner, the location name; discount = amount types exactly, percent from the bill when given later, else `estimate_spend_kobo` × bps capped (`estimated` true); budget: when the sum of `discount_kobo` of non-reversed rows reaches `limits.budget_kobo` the offer gets `meta.stopped = budget` and `BudgetWarning` fires once at `offers.budget_warn_percent`; `DealRedeemed(redemptionId)` after commit; returns outcome `accepted` with first name, card ending (or "Family of card ending …"), the saving text and the deal title.
- `AddBillAmount::handle(User $cashier, Redemption $r, int $amountKobo)` — the same cashier, within `offers.codes.bill_edit_minutes`; recomputes `discount_kobo`, `estimated` false.
- `CashierLimiter` (Valkey): `offers:codes:fail:user:{partner_user id}` counts `not_valid` and `expired` in `offers.codes.lock_minutes`; at `offers.codes.cashier_fails` the cashier is paused for `offers.codes.lock_minutes` (outcome `paused`); `offers:codes:fail:location:{id}:{Lagos hour}` at `offers.codes.location_fails_per_hour` pauses the location for the rest of the hour and emails holders of `offers.deals.manage` once ("Many codes did not work at :location"). Plus `throttle:code-check` (60 a minute per cashier). Static and pool methods are not typed at the till.
- Logs: outcome and ulids only; never the typed input, a code or a card ending. Audit: none per check (redemptions are the record); reversals audited (S5.17).
- `PurgeCodeClaims` (hourly, bulk): deletes expired claims.

**Settings:** `offers.rotating_code_minutes` (30, 5–60), `offers.codes.drift_seconds` (120, 0–600), `offers.codes.cashier_fails` (5, 3–20), `offers.codes.lock_minutes` (10, 1–60), `offers.codes.location_fails_per_hour` (30, 5–500), `offers.codes.max_candidates` (500, 50–5000), `offers.codes.bill_edit_minutes` (10, 1–60), `offers.budget_warn_percent` (80, 50–99).
**Copy:** `offers.check.outcomes.*` (accepted "Code accepted", "Give :name :saving.", "Member card ending :ending · :deal"; not valid "This code is not valid" / "Do not give the deal yet." / "Ask the member to refresh the code in their app, then try again."; used "This code was already used" / "Used today at :time at this shop." / "Each code works once. Ask the member to show a new code."; expired "This code is too old"; need card "Type the last 4 characters of the member's card"; paused "Too many codes did not work. Wait :minutes minutes or ask your manager."; each `UseRefusal` for the till).

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Unit/Codes/RotatingCodeTest.php` | RFC 6238 SHA-256 vectors · 6 digits padded · different users and deals give different codes · salt rotation changes codes |
| `modules/Offers/tests/Feature/Codes/CheckCodeTest.php` | claimed code accepted in its window and the previous one · next window only within drift · two windows back refused as too old · replay in the same window refused with time · new window works again · QR payload · card ending finds an offline member's code · two matches ask for the card · location outside the cashier's shops refused · Cashier of another partner refused · limits (per member period, per day, total, budget stop with one warning) · schedule closed now · family member accepted, shown as family · nothing logged but outcome and ulids (log spy) |
| `modules/Offers/tests/Feature/Codes/CashierLimiterTest.php` | five wrong codes pause the cashier for the lock time · location hourly pause and one email · accepted codes do not count |
| `modules/Offers/tests/Feature/Codes/GuessTest.php` | with 300 open claims at a partner, the candidate set `CheckCode` builds holds at most 300 pairs, so one random try matches with probability at most 300 × 3 / 10^6 (asserted from the candidate and window counts) · the limiter stops a cashier after 5 wrong tries and a shop after `offers.codes.location_fails_per_hour` · a typed code with no claim and no card ending never matches an offline member |
| `modules/Offers/tests/Feature/RedemptionScopeTest.php` | leak tests for `Redemption`, `CodeClaim` |
| `modules/Members/tests/Feature/CardLast4Test.php` | generated column follows `card_no`; index used |

**Verify**
```bash
php artisan migrate
php artisan test --filter='RotatingCode|CheckCode|CashierLimiter|GuessTest|RedemptionScope|CardLast4'   # all pass
composer check                                                                                       # green
```

**Gotchas:** freeze time with `atWindowStart()` in every code test; Postgres `right()` on a null `card_no` is null (pending members have none). `pack('J')` is big-endian 64-bit, as RFC 4226 counts.

**Done when:** the engine passes its security tests; gate green.

**Commit:** `feat(offers): rotating codes with claims, windows, replay and rate limits [S5.15]`

---

## S5.16 Cashier "Check a code" screen with location picker and camera scan

**Goal:** a cashier opens Check a code on a basic Android phone, sees the shop (remembered on this device), types the 6 numbers or scans the QR, and gets the result in about a second, with an optional bill amount after; it works without JavaScript except the camera (PARTNERS §6, PTR-08 acceptance).

**PRD:** PTR-08, OFR-06.

**Create**
```
resources/views/layouts/cashier.blade.php
modules/Offers/src/Http/Controllers/Partner/CashierController.php   show, check, bill, location
modules/Offers/resources/views/cashier/{show,result}.blade.php
resources/js/cashier-scan.js                                     Alpine data 'cashierScan' (BarcodeDetector), imported by app.js
modules/Offers/src/Panels/Partner/Pages/CheckCodeLink.php        nav item to /check
```

**Change**
- `routes/partner.php`: GET `check` (`offers.check`), POST `check` (`offers.check.store`, `throttle:code-check`), POST `check/{redemption}/bill` (`offers.check.bill`), POST `check/location` (`offers.check.location`); group middleware `permissions-policy:camera=(self)`.
- `SecurityServiceProvider`: limiter `code-check` (60 a minute per user).
- ui-copy.md §9: `partners.redeem.*` replaced by `offers.check.*` (never built).
- `docs/PARTNERS.md` §6 (cashier screen as built), `docs/DESIGN.md` §4 (`layouts.cashier` as built).

**Spec**
- Prototype "Check a code (cashier)": shop tile with name and address and "Signed in as :first", "Change" (a native select of `LocationAccess::locationsFor`, posted; remembered in an encrypted cookie `cashier_location` per tenant, 90 days; a single shop is chosen automatically; no shop → "You do not work at any shop of :business yet. Ask your manager."); the field "Member's code" (`inputmode="numeric"`, `autocomplete="off"`, `maxlength="7"`, monospace 32 px, hint "6 numbers from the member's phone"); "Check code" (56 px); "Scan the QR code" only when `'BarcodeDetector' in window` and it lists `qr_code`: opens the rear camera in a `<video>`, fills the hidden `qr` field and submits; "Type the card ending" field shown when the outcome asks for it; "Checked today at this shop: :count" (the cashier's own confirmed rows today, Lagos).
- Result: `x-ui.result` success with the name, saving and card ending, then "Bill before the deal (optional)" (naira input) and "Check another code"; danger with the reason and what to do, and "Try again". Each result is a full page (POST → redirect → GET with the result id in the session, not the URL).
- No Filament on this page; `layouts.cashier` uses the app CSS (DESIGN §4: hand-built, phone first) and the panel's session, MFA and tenant middleware (module route group).
- Offline: the page has the offline bar; a failed POST shows "You're offline. Write down the code and the time, then check it within :minutes minutes." (the previous-window rule).
- Accessibility: result has `role="status"` / `role="alert"` and takes focus; 44 px targets; works at 360 px and 200% text.

**Settings:** none new.
**Copy:** `offers.check.*` (title "Check a member's code", "Member's code", hint, "Check code", "Scan the QR code", "Change", "Signed in as :name", "Checked today at this shop: :count", "Bill before the deal", "Check another code", "Try again", camera errors "We cannot open the camera. Type the code instead.", the offline line).

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Portal/CashierScreenTest.php` | PTR-08: a Cashier checks codes only at their own shop; another shop's code refused; billing, team and business pages 403 · location remembered in the cookie and limited to allowed shops · accepted page shows name, saving, ending · bill amount within the window updates the discount; after it refused · each refusal message · works without JavaScript (plain form) · camera permission header only on these routes · rate limit 60 a minute · MFA and tenant checks (`PanelMfaRoutesTest` lists the routes) |
| `tests/js/cashier-scan.test.mjs` (Node built-ins, run from Pest like the service worker test) | no BarcodeDetector → button hidden · a detected QR fills and submits |

**Verify**
```bash
php artisan test --filter='CashierScreen|PanelMfaRoutes'   # all pass
npm run build && npm run budget                          # within the JS budget
composer check                                           # green
```

**Done when:** a cashier can check a code at 360 px with JavaScript off, and scan where the browser can; gate green.

**Commit:** `feat(offers): cashier check-a-code screen with camera scan [S5.16]`

---

## S5.17 Redemptions in the partner portal: list, export, reverse

**Goal:** partner people see redemptions filtered by date, shop, deal and cashier with first name and card ending only, export them as CSV, and reverse one with a reason; cashiers see only their own (PARTNERS §7, §8, T14).

**PRD:** PTR-08, OFR-03 (counts).

**Create**
```
modules/Offers/src/Actions/ReverseRedemption.php
modules/Offers/src/Panels/Partner/Resources/RedemptionResource.php       slug redemptions
modules/Offers/src/Panels/Partner/Resources/RedemptionResource/Pages/ListRedemptions.php
modules/Offers/src/Http/Controllers/Partner/RedemptionExportController.php
```

**Spec**
- List (nav sort 30, HELP_KEY `offers.portal.redemptions`): time (Lagos), shop, deal, member ("Ada · card ending 7Q4K"), cashier first name, bill, discount ("about" when estimated), status; filters date range (native dates), shop, deal, cashier, status; 25 a page; `offers.redemptions.view` sees all; a person with only `offers.codes.check` sees their own (`partner_user_id`), at their shops.
- `ReverseRedemption::handle(User $actor, Redemption $r, ReverseReason $reason, ?string $note)` — `offers.redemptions.reverse`, or the cashier who checked it within `offers.codes.bill_edit_minutes`; confirmed only; status `reversed`, reason, by, at; the window may be used again; audit `offers.redemption.reversed` (meta `redemption`, `offer`, `reason`, `note_set`). Budget stop is lifted when the sum drops below the cap.
- Export (GET, attachment, never stored): the filtered rows, UTF-8 with BOM, formula-safe like the M4 location export, columns as the list; audit `offers.redemptions.exported` (meta `count`); `offers.redemptions.view` only.

**Copy:** `offers.redemptions.*` (title "Redemptions", columns, filters, "Reverse", reasons "Given by mistake", "The member left without the deal", "Wrong deal", "Another reason", confirmation "Reverse this redemption? It no longer counts for the member's limits.", "Download as CSV").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Portal/RedemptionListTest.php` | first name and card ending only (no phone, no surname) · filters · cashier sees own only · Partner finance sees all, cannot reverse · another partner's rows never listed · query count below 12 |
| `modules/Offers/tests/Feature/Portal/ReverseRedemptionTest.php` | reverse with reason frees the window and the limits · cashier's own within minutes · after refused · audit |
| `modules/Offers/tests/Feature/Portal/RedemptionExportTest.php` | CSV columns and BOM · formula cells escaped · permission · audit count |

**Verify**
```bash
php artisan test --filter='RedemptionList|ReverseRedemption|RedemptionExport'   # all pass
composer check                                                                # green
```

**Done when:** partners can see, export and reverse redemptions with masked member details; gate green.

**Commit:** `feat(offers): redemptions list, export and reversal [S5.17]`

---

## S5.18 Union offer rules: "Deals for my members"

**Goal:** a union admin sees the deals and categories offered to their members and hides a category or a single deal (opt-out by default); hidden deals vanish for members of that union and the branches under it (UNI-04).

**PRD:** UNI-04.

**Create**
```
modules/Offers/database/migrations/2027_01_13_000001_create_offer_union_rules_table.php
modules/Offers/src/Models/OfferUnionRule.php
modules/Offers/src/Actions/{HideForMembers,ShowForMembers}.php
modules/Offers/src/Panels/Union/Pages/DealsForMembers.php
modules/Offers/resources/views/panels/union/deals.blade.php
```

**Change:** `Eligibility::visibleTo` adds the rule clause (S5.11 left it out); deals list cache keys include a rules version per organisation (bumped by the actions).

**Migrations:** `offer_union_rules`: `id`, `organisation_id` FK organisations cascade, `offer_id` FK offers cascade null, `category_term_id` FK terms cascade null, `mode` text default `hide` (check `hide`, `show`; M5 writes `hide` only, ADR-044), `created_by` FK users null on delete, timestamps. Check exactly one of offer and category; unique (`organisation_id`, `offer_id`) and (`organisation_id`, `category_term_id`) (NULLS DISTINCT). `BelongsToOrganisation`.

**Spec**
- Page (union portal, slug `deals`, HELP_KEY `offers.union.deals`; `offers.union_rules.manage` via `OrgAccess`): categories with live deal counts and a "Shown"/"Hidden" toggle each; below, deals visible to this organisation's members (partner, title, category, ends) with Hide/Show; a deal or category hidden above (a parent union for a council) shows "Hidden by :name" read-only. Confirmation on hide: "Hide :title from your members? They will not see it in Deals."
- Actions audit `offers.union_rule.saved` (meta `audience` = organisation ulid, `offer` or `type` = category slug, `status` hidden/shown); members' deals caches cleared for the tree.

**Copy:** `offers.union.*` (title "Deals for my members", intro "Members see every deal unless you hide it.", "Shown", "Hidden", "Hidden by :name", "Hide", "Show", confirmation, empty "No deals for your members yet.").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Union/DealsForMembersTest.php` | hiding a category hides its deals for the union and its branches, not for other unions · hiding one deal · show again · hidden above is read-only · permission denied · another union's page 404 · query count |
| `modules/Offers/tests/Feature/Union/OfferUnionRuleScopeTest.php` | `assertCannotSeeAcrossScope(OfferUnionRule::class, ...)` |

**Verify**
```bash
php artisan migrate
php artisan test --filter='DealsForMembers|OfferUnionRuleScope|Eligibility'   # all pass
composer check                                                              # green
```

**Done when:** UNI-04 works and the eligibility query honours it; gate green.

**Commit:** `feat(offers): union rules for which deals members see [S5.18]`

---

## S5.19 Member deals list: categories, search, near me

**Goal:** the Deals tab lists the deals a member may see, as stub rows with partner and distance, with category chips, a search box, the group buys row placeholder hidden until M7, and "Nearest first" by the browser's location (if allowed) or the member's branch (OFR-04).

**PRD:** OFR-04.

**Create**
```
modules/Offers/src/Support/{OffersDealsSurface,DealsQuery,NearMe}.php
modules/Offers/src/Http/Controllers/Member/{DealsController,NearController}.php
modules/Offers/resources/views/member/{deals,partials/deal-list}.blade.php
modules/Offers/database/migrations/2027_01_13_000002_add_search_to_offers_table.php
```

**Change**
- `OffersServiceProvider` binds `DealsSurface` to `OffersDealsSurface` (tab and Home "Near :place" section with 3 deals).
- Icons `pin`, `store`, `external` added to the sprite.
- Search: `offers.search` tsvector (`simple` config) generated from English and current-locale titles, partner trading name and brand names; GIN index; plus a trigram index on `lower(partner trading name)` is already on partners (M4).

**Spec**
- `/app/deals?category={slug}&q={text}&page=n` (no location in the URL): chips "All" + categories with at least one visible deal (aria-pressed, tick when on), search ("Search shops and deals"), result count `role="status"`, list of `x-offers::deal-row` (20 a page, "Show more" link), empty states ("No deals match. Try another word." / `members.deals.empty`).
- Pending members see the list with the banner `members.pending.while`; standing None is sent to join (existing `member.joined` rule); family see the member's deals.
- Near me: "Nearest first" posts the browser position (`navigator.geolocation`, progressive enhancement; without JavaScript the button posts nothing and sorts by branch) to `offers.near`; `NearMe::remember()` rounds to 2 decimals and keeps it in the session for `offers.near.keep_minutes`; never stored, logged or sent to partners. Distance: nearest effective location with coordinates (haversine in SQL with bound parameters through the query builder, no `DB::raw`), shown as "1.2 km away"; without a position: same LGA first, then same state, then others, shown as "In :lga" / "In :state". Online deals show "Online".
- Cache: the visible offer ids per (union, organisation, category, locale) for `offers.deals.cache_seconds` (`Cache::flexible`), invalidated by offer status changes and union rules; search and near are not cached.
- Performance: list query count below 10; deals page within the DESIGN §12 budgets.

**Settings:** `offers.deals.cache_seconds` (300, 0–3600), `offers.deals.per_page` (20, 10–50), `offers.near.keep_minutes` (30, 5–240).
**Copy:** `offers.deals.*` (search label and placeholder, ":count results", "Nearest first", "All", ":distance away", "In :place", "Online", "Show more", empty states, "Near :place" Home heading, "All deals").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Member/DealsListTest.php` | lists visible deals only (targeting, union rules, paused partner, pending location, ended) · category chips and filter · search by partner and title, in Pidgin title too · pending banner · family sees the member's deals · query count below 10 · cache cleared on a status change |
| `modules/Offers/tests/Feature/Member/NearMeTest.php` | position rounded and kept in the session only (not in URL, logs or database) · expires · sorted by distance · branch LGA and state fallback · clear |
| `modules/Members/tests/Feature/HomeTest.php` | + "Near :place" section with 3 deals |

**Verify**
```bash
php artisan migrate
php artisan test --filter='DealsList|NearMe|HomeTest'   # all pass
npm run build && npm run budget                       # within budgets
composer check                                        # green
```

**Done when:** OFR-04 works at 360 px, keyboard only and with JavaScript off; gate green.

**Commit:** `feat(offers): member deals list with categories, search and near me [S5.19]`

---

## S5.20 Deal details and the code sheet (in-store)

**Goal:** a member opens a deal (ticket, how to use it, details, where with "Open now"), taps "Show my code" and sees the coupon with the 6-digit code in two groups, the QR, the time left and their name and card ending; static deals show the shared code; the report link sits under the deal (prototype "Deal details and code", "Show this at the till").

**PRD:** OFR-01, OFR-06.

**Create**
```
modules/Offers/src/Http/Controllers/Member/{DealController,CodeController}.php
modules/Offers/resources/views/member/{deal,code}.blade.php
modules/Offers/src/View/CouponView.php
resources/js/countdown.js                                         Alpine data 'countdown' (text only, reloads the page at zero)
```

**Spec**
- `/app/deals/{offer}` (`offers.deal`): 404 unless visible to the person; the ticket, `x-offers::deal-details`, where (effective locations, "Open now" / "Closed now" / "Opens at :time" from location and deal hours, distance when known), the save button (S5.21), the report link (S5.25), and the primary button by type: rotating and qr — "Show my code" (a POST form to `offers.code.open`); static — the shared code in a `copy-row` with "Show your member card too."; online types — S5.22. When `usableBy` refuses (limits, closed now), the button is replaced by the reason ("You've used this deal 2 times today. You can use it again tomorrow.").
- `offers.code.open` (POST): `ClaimCode`, then redirect to `offers.code` (GET). The code page (also used as the sheet's no-JavaScript page): `x-ui.coupon` with the code (`aria-label` spelled digit by digit), the QR (inline SVG through `CardQr`'s renderer, payload `QrPayload::for($user, $code)`), "New code in 24:10" (`x-ui.countdown`, updates each second visually, announced only at 1 minute and at zero; at zero it reloads, which claims the next window), the member's name and card ending (family: their own first name and "Family of card ending …"). `Cache-Control: no-store` (member pages already are).
- Pending members: the code button is replaced by `members.pending.while`.
- Codes are computed server-side only; the page never holds the secret.

**Copy:** `offers.coupon.*` (existing: show, new_code_in, used, open), `offers.coupon.name_line` ":name · Card ending :ending", `offers.coupon.family_line`, `offers.deal.open_now|closed_now|opens_at`, `offers.static.*` ("Show this code and your member card.").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Member/DealPageTest.php` | details, where with open status, saving line · not visible → 404 · limits replace the button with the reason · pending sees, cannot open a code · static shows the shared code · query count below 15 |
| `modules/Offers/tests/Feature/Member/CodePageTest.php` | opening creates a claim and shows the code the till accepts (round trip with `CheckCode`) · QR payload decodes to the user and code · countdown text · family line · no secret or salt in the HTML · no-store header |

**Verify**
```bash
php artisan test --filter='DealPage|CodePage'   # all pass
npm run build && npm run budget                # within budgets
composer check                                 # green
```

**Done when:** a member can show a code that the cashier screen accepts; gate green.

**Commit:** `feat(offers): deal details and code sheet [S5.20]`

---

## S5.21 Saved deals, codes ready on the Card tab (offline too), new-deal alerts

**Goal:** a member saves a deal (toggle with `aria-pressed`), finds it under Me → Saved deals, sees saved in-store deals on the Card tab "Ready to show" with a "Show code" button, and can show codes offline from the saved card for the next `offers.codes.offline_hours`; when a saved partner adds a deal, or a saved deal is paused or ends, the member is told in the app (OFR-05, MEM-04).

**PRD:** OFR-05, MEM-04.

**Create**
```
modules/Offers/database/migrations/2027_01_13_000003_create_saved_offers_table.php
modules/Offers/src/Models/SavedOffer.php
modules/Offers/src/Actions/{SaveDeal,UnsaveDeal}.php
modules/Offers/src/Http/Controllers/Member/SavedController.php
modules/Offers/resources/views/member/{saved,partials/card-codes,partials/offline-codes}.blade.php
modules/Offers/src/Listeners/{TellSaversAboutNewDeal,TellSaversDealStopped}.php
modules/Offers/src/Jobs/NotifySavers.php
modules/Offers/src/Notifications/{SavedPartnerNewDeal,SavedDealStopped}.php
resources/js/offline-codes.js                                    Alpine data 'offlineCodes' (picks the window by the phone clock)
```

**Change**
- `OffersDealsSurface::cardCodes` / `offlineCardCodes`; Me menu row `saved` (icon `bookmark`, "Saved deals") through `MeMenu` (Members reads the row from `DealsSurface::meRows()`, a new contract method with an empty default).
- Service worker: no change (the saved card page already holds the card; the codes ride in it, ADR-034 as extended by ADR-045). `X-Card-Expires` stays `members.card.offline_days`; the codes inside end earlier.
- Manifest: events `OfferPublished` → `TellSaversAboutNewDeal`; `OfferStopped` → `TellSaversDealStopped`; notifications `offers.saved_partner_new_deal` (category deals, `database`), `offers.saved_deal.stopped` (category service, `database`).

**Migrations:** `saved_offers`: `id`, `user_id` FK users cascade, `offer_id` FK offers cascade, `partner_id` FK partners cascade, `created_at`. Unique (`user_id`, `offer_id`); index (`partner_id`), (`offer_id`). No scope: read through the user.

**Spec**
- `SaveDeal::handle(User $user, Offer $offer)` — visible to the person; at most `offers.saved.max`; idempotent; `UnsaveDeal`. POST `offers.save` with `saved=1|0`, redirect back (`SameHostBack`) with the toast `offers.saved.done`; the button is a form, so it works without JavaScript.
- Saved deals page: rows (stub, title, partner and kind), "New" badge on deals published since the member last opened the page (session time), ended deals shown greyed with "This deal has ended" and a remove button; the note "We tell you when a shop you saved has a new deal." with link to Me → Choose what we send you; empty state.
- Card tab "Ready to show": saved `cashierChecked()` and static deals usable now (any location), each with "Show code" (POST like the deal page); others listed under "Not available now" with the reason.
- Offline codes: `/app/card/offline` includes, for each saved rotating deal, `<script type="application/json" id="offline-codes">` with `{offer ulid: {title, partner, saving, windows: {window: code}}}` for windows from now to now + `offers.codes.offline_hours` (0 = none and the card says "Go online to show deal codes."); `offline-codes.js` shows the code for the phone's current window, "New code in :time", and after the last window "Go online to get new codes." The JSON never holds a secret. The QR shown offline uses the same payload, so the till finds the member without a claim.
- `NotifySavers` (bulk, chunks of 500): savers of the partner's other deals, once per partner a day per person (cache), only when the person has a current `deals` consent (M3 `Consent::current`); stopped-deal notices go to savers of that deal regardless (service).

**Settings:** `offers.saved.max` (50, 10–500), `offers.codes.offline_hours` (12, 0–48).
**Copy:** `offers.saved.*` (existing done and empty; "Saved deals", "Save deal", "Saved", "New", "This deal has ended", "Remove", the note), `members.card.ready*` (existing), `offers.card.not_now`, `offers.card.offline_*`, `offers.notify.new_deal` (":partner has a new deal: :title"), `offers.notify.stopped` (":title has ended" / "… is paused for now").

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Member/SavedDealsTest.php` | save and unsave without JavaScript · max · invisible deal refused · saved list with New and ended · another person's saves never shown · query count |
| `modules/Offers/tests/Feature/Member/CardCodesTest.php` | Card tab lists saved in-store deals usable now · reason for the others · family member sees their own saves |
| `modules/Offers/tests/Feature/Member/OfflineCodesTest.php` | offline card holds codes for exactly the configured hours · codes match `RotatingCode` for each window · no secret, salt or other person's codes · 0 hours → none · `tests/js/offline-codes.test.mjs` picks the right window and shows the expiry message |
| `modules/Offers/tests/Feature/NotifySaversTest.php` | new deal tells savers with deals consent only, once a day · stopped deal tells its savers · queued with ids only |

**Verify**
```bash
php artisan migrate
php artisan test --filter='SavedDeals|CardCodes|OfflineCodes|NotifySavers|ServiceWorker'   # all pass
npm run build && npm run budget                                                          # within budgets
composer check                                                                           # green
```

**Done when:** OFR-05 and the MEM-04 codes on the Card tab work online and offline; gate green.

**Commit:** `feat(offers): saved deals, card codes offline and saver alerts [S5.21]`

---

## S5.22 Online deals: code pools and tracked links

**Goal:** a partner uploads a pool of unique codes (CSV) for an online deal and each member gets one ("Your code. It works once."), or sets a link that members open through a first-party redirect that records the tap; both show "You are leaving :brand" (prototype "Online deal", OFR-01).

**PRD:** OFR-01.

**Create**
```
modules/Offers/database/migrations/2027_01_14_000001_create_offer_codes_table.php
modules/Offers/src/Models/OfferCode.php
modules/Offers/src/Actions/{UploadCodePool,AssignPoolCode,OpenDealLink}.php
modules/Offers/src/Http/Controllers/Partner/CodePoolController.php     native multipart upload
modules/Offers/src/Http/Controllers/Member/OnlineController.php
modules/Offers/resources/views/member/online.blade.php
```

**Migrations:** `offer_codes`: `id`, `offer_id` FK cascade, `partner_id` FK cascade, `value` text (encrypted), `value_hash` char(64) (`Hasher` purpose `offer_pool_code`), `user_id` FK users null on delete, `assigned_at` timestamptz null, `redemption_id` FK redemptions null on delete, timestamps. Unique (`offer_id`, `value_hash`); partial index (`offer_id`) where `user_id is null`. `BelongsToPartner`.

**Spec**
- Builder (online code type): "Upload codes" (CSV through Core `TableReader`, one code per row, 4–40 characters `[A-Za-z0-9-]`, duplicates in the file and against the pool skipped, at most `offers.online.max_pool_rows` a file; the file is never kept: read and discarded in the request); shows "Codes left: :count"; Send for review needs at least one code.
- `AssignPoolCode::handle(User $user, Offer $offer): OfferCode` — the person's existing code, or the next free one with `FOR UPDATE SKIP LOCKED`; limits apply (one per person per limit period); writes a `claimed` redemption (method `pool`) and links it; none left → the deal stops (`meta.stopped = codes`) and the page says "All codes have been given out."; partners get `offers.pool.low` at 10% left (once).
- `OpenDealLink::handle(User $user, Offer $offer): string` — POST `offers.go`: records a `claimed` redemption (method `link`, at most one a day per person and deal) and redirects (303) to `link_url` (https only, validated at save: no credentials, no private hosts); the member page shows the "leaving" banner before the button.
- Confirmation of link and pool redemptions by the partner (API, webhook, monthly upload) is M7; until then they stay `claimed` and do not unlock reviews.

**Settings:** `offers.online.max_pool_rows` (10000, 100–100000).
**Copy:** `offers.online.*` (existing leaving lines; "Use this code when you pay on the shop's website.", "Your code. It works once.", "Go to :partner", "All codes have been given out."), builder `offers.builder.pool_*`, `offers.mail.pool_low.*`.

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Online/CodePoolTest.php` | upload skips duplicates and bad rows, reports counts · codes stored encrypted, never in logs · another partner cannot upload · each member gets one code, the same on return · concurrent assignment never gives one code twice · pool empty stops the deal · low warning once |
| `modules/Offers/tests/Feature/Online/DealLinkTest.php` | tap records one claimed redemption a day and redirects 303 · non-https or private link refused at save · leaving banner shown |
| `modules/Offers/tests/Feature/Online/OfferCodeScopeTest.php` | leak test |

**Verify**
```bash
php artisan migrate
php artisan test --filter='CodePool|DealLink|OfferCodeScope'   # all pass
composer check                                               # green
```

**Done when:** both online types work end to end in the member app; gate green.

**Commit:** `feat(offers): online deals with code pools and tracked links [S5.22]`

---

## S5.23 Changes to live deals: better now, worse after notice

**Goal:** a partner edits a live deal; a better change (bigger discount, longer, more shops, fewer limits) applies at once; a worse change (smaller discount, new exclusions, fewer shops, tighter limits, shorter) applies at the later of the end of the current limit period and `offers.worse_notice_days` after the members who saved it are told; other wording changes go to review (PARTNERS §3 principle 8, §11, ADR-047).

**PRD:** OFR-03, PTR-05, PARTNERS §11.

**Create**
```
modules/Offers/src/Rules/ChangeClassifier.php                    classify(array $before, array $after): OfferChange (better, worse, review, neutral) with reasons
modules/Offers/src/Actions/{ProposeOfferChange,ApplyOfferChange}.php
modules/Offers/src/Jobs/ApplyDueDealChanges.php
modules/Offers/src/Notifications/SavedDealWorse.php
```

**Change:** the builder on a live deal edits a pending version (`offer_versions` status `pending`) instead of the offer; a banner says what will happen ("This makes the deal better for members. It changes as soon as you save." / "This makes the deal worse for members. It changes on :date, after we tell the members who saved it." / "We'll check this change before it shows."); admin Deals view lists pending versions with Approve for `review` changes.

**Spec**
- `ChangeClassifier`: per field rules (discount up, max discount up, minimum spend down, end later, more locations, more days or hours, looser limits, budget up → better; the opposite → worse; title, summary, terms, exclusions added or reworded, category, type → review; nothing member-facing → neutral). Mixed better and worse → worse. Any review field → review (and if worse too, the worse date applies after approval).
- `ProposeOfferChange::handle(User $actor, Offer $offer, OfferDraft $draft)` — guardrails as for new deals; better/neutral → `ApplyOfferChange` now; worse → `applies_at` as above, `SavedDealWorse` to savers (service category, database; "From :date, :title changes: :what"); review → `in_review` on the version (the live deal keeps running unchanged) unless the partner is trusted within guardrails (`offers.auto_approve_trusted`).
- `ApplyOfferChange` writes the snapshot to the offer, bumps `version`, marks the version `applied`; audit `offers.offer.changed` (meta `offer`, `version`, `type` better/worse/review, `fields`). `ApplyDueDealChanges` (every 15 minutes, bulk) applies worse versions whose `applies_at` passed. Pausing and ending are not changes (members are told at once, S5.21).

**Settings:** `offers.worse_notice_days` (14, 0–60).
**Copy:** `offers.changes.*` (the three banners, admin "Pending change", "What changes"), `offers.notify.worse`.

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Unit/Rules/ChangeClassifierTest.php` | each field both ways · mixed → worse · wording → review |
| `modules/Offers/tests/Feature/LiveChangesTest.php` | better applies at once with a version · worse waits until the later date and savers are told · review keeps the live deal unchanged until approved · trusted auto-approve · job applies on time, twice is safe · audit |

**Verify**
```bash
php artisan test --filter='ChangeClassifier|LiveChanges'   # all pass
php artisan schedule:list                                 # ApplyDueDealChanges every 15 minutes
composer check                                            # green
```

**Done when:** a live deal can never get worse without notice; gate green.

**Commit:** `feat(offers): better and worse changes to live deals [S5.23]`

---

## S5.24 Featured slots on Home and Deals (can-follow)

**Goal:** staff place deals in a fixed number of slots on Home and at the top of Deals for a date range, as editorial picks or promoted placements with an agreed price recorded for M7 billing (OFR-07, ADR-044).

**PRD:** OFR-07.

**Create**
```
modules/Offers/database/migrations/2027_01_14_000002_create_featured_slots_table.php
modules/Offers/src/Models/FeaturedSlot.php
modules/Offers/src/Actions/SaveFeaturedSlot.php
modules/Offers/src/Panels/Admin/Resources/FeaturedSlotResource.php   (+ Pages List/Create/Edit)
```

**Migrations:** `featured_slots`: `id`, `ulid` unique, `surface` text (check `home`, `deals`), `position` smallint (1–10), `offer_id` FK offers cascade, `kind` text (check `editorial`, `promoted`), `paid_kobo` bigint default 0 (check ≥ 0; promoted only), `starts_at`, `ends_at` timestamptz, `created_by` FK users null on delete, timestamps. No two slots on one surface and position may overlap in time: checked in the action under a lock and by a test (a database exclusion constraint would need the `btree_gist` extension).

**Spec:** `SaveFeaturedSlot` (`offers.featured.manage`): position ≤ `offers.featured.home_slots` / `deals_slots`, a live deal, no overlap, audit `offers.featured.saved` (meta `slot`, `surface`, `offer`, `amount_kobo`). Member rendering: only deals visible to the person (eligibility, union rules), in position order, then the normal list without duplicates; promoted rows carry the badge "Promoted", editorial "Featured".
**Settings:** `offers.featured.home_slots` (2, 0–6), `offers.featured.deals_slots` (3, 0–10).
**Copy:** `offers.featured.*` ("Featured", "Promoted", admin labels, overlap error).

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Admin/FeaturedSlotsTest.php` | save, overlap refused, slot limit, permission, audit · Home and Deals show them in order with the right badge · invisible deal skipped · no duplicate in the list |

**Verify**
```bash
php artisan migrate
php artisan test --filter=FeaturedSlots   # all pass
composer check                           # green
```

**Done when:** OFR-07 works on both surfaces; gate green.

**Commit:** `feat(offers): featured slots on home and deals [S5.24]`

---

## S5.25 Telling us about a deal that was not honoured

**Goal:** from a deal, a member says what went wrong (the shop would not give the deal, was closed, the price was different, something else) with an optional shop and note; it becomes a deal report staff answer in Admin → Deals → Deal reports, which M7 health and M9 helpdesk build on (prototype "Tell us what went wrong", ADR-049).

**PRD:** SUP-05 (record only; helpdesk M9), PARTNERS §1 (deals not honoured).

**Create**
```
modules/Offers/database/migrations/2027_01_14_000003_create_deal_reports_table.php
modules/Offers/src/Models/DealReport.php
modules/Offers/src/Enums/{ReportKind,ReportStatus}.php
modules/Offers/src/Actions/{ReportDeal,DecideDealReport}.php
modules/Offers/src/Http/Controllers/Member/ReportController.php
modules/Offers/resources/views/member/report.blade.php            the sheet's no-JavaScript page
modules/Offers/src/Notifications/{DealReportReceived,DealReportAnswered}.php
modules/Offers/src/Panels/Admin/Resources/DealReportResource.php  (+ Pages List/View)
```

**Migrations:** `deal_reports`: `id`, `ulid` unique, `partner_id` FK cascade, `offer_id` FK offers null on delete, `location_id` FK partner_locations null on delete, `redemption_id` FK redemptions null on delete, `user_id` FK users null on delete, `kind` text (check `not_given`, `closed`, `price_different`, `other`), `note` text null (encrypted, ≤1000), `status` text default `open` (check `open`, `upheld`, `dismissed`), `decided_by` FK users null on delete, `decided_at` timestamptz null, `answer` varchar(1000) null, `help_request_id` bigint null (M9), timestamps. Index (`partner_id`, `status`, `created_at`), (`status`, `created_at`). `BelongsToPartner`.

**Spec**
- `ReportDeal::handle(User $user, Offer $offer, ReportKind $kind, ?PartnerLocation $location, ?string $note)`: the person can see the deal; at most `offers.reports.per_day` a day per person and one open report per person and deal (`ValidationException` `report`); links the person's latest redemption of the deal in the last 7 days; notifies holders of `offers.reports.manage` (database and mail: partner, deal, kind; never the note); member sees `offers.report.sent` ("We check every report with the shop. We reply within 4 working hours.").
- `DecideDealReport` (`offers.reports.manage`): upheld or dismissed with an answer (5–1000) sent to the member in the app (`DealReportAnswered`, service, database); audit `offers.deal_report.decided` (meta `report`, `partner`, `status`); event `DealReportUpheld(reportId)` declared for M7 health (no listener).
- Admin list: partner, deal, kind, shop, when, status, linked redemption (yes/no); the note shows on the view page only; filters status, partner. Partners do not see reports in M5 (M7 health shows confirmed ones with reasons).

**Settings:** `offers.reports.per_day` (3, 1–20).
**Copy:** `offers.report.*` (existing link, title, sent; the four kinds from the prototype, "Which shop?", "Tell us more (optional)", "Send report", "Cancel", errors "You've already told us about this deal. We'll reply soon.", "You've sent a lot of reports today. Try again tomorrow."), admin labels, `offers.notify.report_answered`.

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Member/ReportDealTest.php` | report saved with kind, shop and linked redemption · note encrypted and not in the email or logs · one open per deal · daily cap · invisible deal 404 · works without JavaScript |
| `modules/Offers/tests/Feature/Admin/DealReportsTest.php` | list, decide, member told, event fired on upheld · permission denied · audit without note |
| `modules/Offers/tests/Feature/DealReportScopeTest.php` | leak test |

**Verify**
```bash
php artisan migrate
php artisan test --filter='ReportDeal|DealReports|DealReportScope'   # all pass
composer check                                                     # green
```

**Done when:** a report is made, answered and ready for M7 and M9; gate green.

**Commit:** `feat(offers): reports of deals that were not honoured [S5.25]`

---

## S5.26 Reviews of shops after a redemption

**Goal:** after a confirmed redemption a member is asked "How was :partner?", gives 1 to 5 stars and an optional comment; staff moderate before it shows; it shows with the first name only; the partner replies once and the reply is moderated too (MEM-10, THREAT-MODEL T27, ADR-049).

**PRD:** MEM-10.

**Create**
```
modules/Offers/database/migrations/2027_01_14_000004_create_offer_reviews_table.php
modules/Offers/src/Models/OfferReview.php
modules/Offers/src/Enums/ReviewStatus.php                         pending, published, rejected
modules/Offers/src/Actions/{WriteReview,ModerateReview,ReplyToReview,ModerateReply}.php
modules/Offers/src/Http/Controllers/Member/ReviewController.php
modules/Offers/resources/views/member/review.blade.php
modules/Offers/src/Panels/Admin/Resources/ShopReviewResource.php        (+ Pages List)
modules/Offers/src/Panels/Partner/Resources/ShopReviewResource.php      slug reviews (+ Pages List)
modules/Offers/src/Notifications/{ReviewPublished,ReviewReplied,ReviewReceived}.php
resources/svg/icons/star.svg
```

**Migrations:** `offer_reviews`: `id`, `ulid` unique, `user_id` FK users null on delete, `partner_id` FK cascade, `offer_id` FK offers null on delete, `location_id` FK partner_locations null on delete, `redemption_id` FK redemptions cascade unique, `stars` smallint (check 1–5), `comment` varchar(1000) null, `status` text default `pending` (check), `reject_reason` text null (check `personal_data`, `abusive`, `not_about_shop`, `spam`, `other`), `moderated_by` FK users null on delete, `published_at` timestamptz null, `reply` varchar(1000) null, `reply_status` text null (check `pending`, `published`, `rejected`), `replied_at` timestamptz null, `reply_moderated_by` FK users null on delete, timestamps. Index (`partner_id`, `status`, `published_at`), (`status`, `created_at`). `BelongsToPartner`.

**Spec**
- `WriteReview::handle(User $user, Redemption $r, int $stars, ?string $comment)`: the person's own redemption, `confirmed`, within `offers.reviews.window_days`, `offers.reviews_enabled` on, none yet (unique); comment trimmed, control characters removed, phone numbers and emails refused ("Do not include phone numbers or email addresses."); status pending; `ReviewReceived` to holders of `offers.reviews.moderate`. Entry points: a "How was :partner?" row on Home for the latest unreviewed redemption in the window, and a link on the deal page; `/app/redemptions/{redemption}/review` 404 for anyone else's.
- Star input: five native radios styled with the `star` icon, legend "Stars", labels "1 star" … "5 stars"; works without JavaScript.
- `ModerateReview` (`offers.reviews.moderate`): publish or reject with a reason; published → `ReviewPublished` to the member (database) and visible on the deal page ("Ada · ★★★★☆ · 2 days ago", average and count per partner, published only); audit `offers.review.moderated` (meta `review`, `status`, `reason`, `stars`).
- `ReplyToReview` (partner, `offers.reviews.reply`, once, published reviews only, `offers.reviews.partner_reply` on) → reply pending; `ModerateReply` publishes it (`ReviewReplied` to the member) or rejects.
- Partner Reviews page (nav sort 40): published reviews with first name only, stars, comment, reply state; average; filters stars and shop; "Reply".
- Event `ReviewPublished(reviewId)` declared for M7 health (no listener).

**Settings:** `offers.reviews_enabled` (true), `offers.reviews.window_days` (30, 1–90), `offers.reviews.partner_reply` (true).
**Copy:** `offers.review.*` (existing title and sent; "Stars", ":count star(s)", "Tell others what it was like (optional)", "Send review", "Do not include phone numbers or email addresses.", reject reasons, "Reply", "Your reply is checked before it shows.", "Reply from :partner"), admin and portal labels.

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Member/WriteReviewTest.php` | only after a confirmed redemption of one's own, once, within the window · claimed (link, pool) refused · phone or email in the comment refused · setting off hides it · Home prompt |
| `modules/Offers/tests/Feature/Admin/ModerateReviewsTest.php` | publish and reject with reason · only published show · first name only · average · permission · audit (key `stars`, never `rating`) |
| `modules/Offers/tests/Feature/Portal/ReplyToReviewTest.php` | one reply, moderated before it shows · Cashier 403 · another partner's review 404 |
| `modules/Offers/tests/Feature/OfferReviewScopeTest.php` | leak test |

**Verify**
```bash
php artisan migrate
php artisan test --filter='WriteReview|ModerateReviews|ReplyToReview|OfferReviewScope'   # all pass
npm run build                                                                          # sprite has star
composer check                                                                         # green
```

**Done when:** MEM-10 works with moderation and one moderated reply; gate green.

**Commit:** `feat(offers): moderated shop reviews after a redemption [S5.26]`

---

## S5.27 Union services: deals for unions and enquiries

**Goal:** partners create deals aimed at unions themselves (office supplies, venues, printing); union admins see them in the union portal's Union services page and send an enquiry; the partner sees and answers enquiries in its own Union services page and marks them contacted, won or lost (UNI-08).

**PRD:** UNI-08.

**Create**
```
modules/Offers/database/migrations/2027_01_14_000005_create_service_enquiries_table.php
modules/Offers/src/Models/ServiceEnquiry.php
modules/Offers/src/Enums/EnquiryStatus.php                        new, contacted, won, lost
modules/Offers/src/Actions/{SendEnquiry,UpdateEnquiry}.php
modules/Offers/src/Panels/Union/Pages/UnionServices.php
modules/Offers/src/Panels/Partner/Resources/EnquiryResource.php   slug union-services (+ Pages List/View)
modules/Offers/src/Notifications/{EnquiryReceived,EnquiryUpdated}.php
```

**Change:** builder: audience "Union members" / "Unions themselves" (S5.10 column); union-audience deals use category `union_services`, skip member targeting, limits and codes, and show "Ask for a quote" instead of a code.

**Migrations:** `service_enquiries`: `id`, `ulid` unique, `organisation_id` FK organisations cascade, `partner_id` FK partners cascade, `offer_id` FK offers null on delete, `requested_by` FK users null on delete, `message` text (encrypted, 10–2000), `contact_name` varchar(120), `contact_phone_e164` varchar(16) null, `contact_email` varchar(254) null (given on the form, with the line "We share these details with :partner so they can reply."), `status` text default `new` (check), `partner_note` varchar(1000) null, `conversation_id` bigint null (M8), timestamps. Index (`partner_id`, `status`), (`organisation_id`, `created_at`). `BelongsToOrganisation` and `BelongsToPartner`.

**Spec**
- Union page (slug `services`, HELP_KEY `offers.union.services`; `offers.services.view`; hidden and 404 when `offers.union_services_enabled` is off at the union): live union-audience deals (partner, title, saving, where) and "Ask for a quote" (`offers.services.enquire`): message, contact name, phone or email (one required). Below: the union's enquiries with status.
- `SendEnquiry`: at most `offers.enquiries.per_day` per organisation; `EnquiryReceived` to partner people with `offers.enquiries.answer` (mail and database: union name, deal title, a link; never the contact details in the email); audit `offers.enquiry.sent` (meta `enquiry`, `partner`, `offer`).
- Partner page (nav sort 50): enquiries with union, deal, date, status; view shows message and contact details (the union chose to share them); `UpdateEnquiry` sets status and note; `EnquiryUpdated` to the asker (database and mail); audit `offers.enquiry.updated` (meta `enquiry`, `status`).

**Settings:** `offers.union_services_enabled` (true; platform and union, lockable), `offers.enquiries.per_day` (5, 1–50).
**Copy:** `offers.services.*` (union title "Union services", intro "Deals for your union's own needs: office supplies, venues, printing.", "Ask for a quote", form labels, sharing line, statuses "New", "Contacted", "Won", "Lost", empty states), partner labels, mail lines.

**Tests (write first)**
| File | Cases |
|---|---|
| `modules/Offers/tests/Feature/Union/UnionServicesTest.php` | lists union-audience deals only · enquiry saved and the partner told without contact details in the email · daily cap · setting off at the union → 404 · Branch admin sees, cannot send · another union's enquiries never shown |
| `modules/Offers/tests/Feature/Portal/EnquiriesTest.php` | partner sees its enquiries with contact details · status update tells the asker · Cashier 403 · another partner 404 · audit |
| `modules/Offers/tests/Feature/ServiceEnquiryScopeTest.php` | `assertCannotSeeAcrossScope` and `assertCannotSeeAcrossPartners` |
| `modules/Offers/tests/Feature/Member/DealsListTest.php` | + union-audience deals never shown to members |

**Verify**
```bash
php artisan migrate
php artisan test --filter='UnionServices|Enquiries|ServiceEnquiryScope|DealsList'   # all pass
composer check                                                                    # green
```

**Done when:** UNI-08 works from deal to enquiry to answer; gate green.

**Commit:** `feat(offers): union services with enquiries [S5.27]`

---

## S5.28 Referral deals with consent (can-follow)

**Goal:** for referral deals (HMOs, insurers, schools), a member asks to be called back and agrees, in words they see, to share their name and phone with that partner; the partner sees the lead and records the outcome (PARTNERS §6 Referral, §7 data sharing).

**PRD:** OFR-01.

**Create**
```
modules/Members/database/migrations/2027_01_15_000001_add_partner_contact_to_consent_purpose.php
modules/Offers/database/migrations/2027_01_15_000002_create_referral_leads_table.php
modules/Offers/src/Models/ReferralLead.php
modules/Offers/src/Actions/{AskForCallBack,RecordLeadOutcome}.php
modules/Offers/src/Panels/Partner/Resources/LeadResource.php      slug call-backs
```

**Spec:** consent purpose `partner_contact` added to the `consents` check and `ConsentPurpose` (Members), recorded with source `deal` (also added) and the wording hash of `offers.referral.consent` (":partner can call you on :phone about this deal. We share your name and phone only with them."); `referral_leads`: `ulid`, `offer_id`, `partner_id`, `user_id`, `redemption_id` (a `claimed` row, method `referral`), `name` and `phone_e164` encrypted, `phone_hash`, `status` (new, contacted, joined, not_interested), `noted_at`, timestamps; `BelongsToPartner`; one open lead per person and deal; partner people with `offers.deals.manage` see leads (name and phone in full: consented), record the outcome (`joined` confirms the redemption); withdrawing the consent in Me hides the person's open leads' phone from the partner. Settings `offers.referral.enabled` (true).
**Copy:** `offers.referral.*`.
**Tests:** `modules/Offers/tests/Feature/Referral/CallBackTest.php` (consent recorded with the wording version · nothing shared without the tick · partner sees only its leads · outcome confirms · withdrawal hides the phone · leak test).
**Verify:** `php artisan migrate`; `php artisan test --filter=CallBack` (all pass); `composer check` (green).
**Done when:** referral deals work with explicit consent; gate green.
**Commit:** `feat(offers): referral deals with consent to share contact details [S5.28]`

---

## S5.29 Deal images (can-follow)

**Goal:** a partner uploads a photo for a deal, cropped to 16:9 and 1:1 WebP variants, shown on the deal page and (when data saver is off) in the list (PARTNERS §5 Stage 3, DESIGN §3).

**PRD:** PTR-05.

**Create:** `modules/Core/src/Media/ImageProcessor.php` (+ `cover($path, $width, $height, $minWidth)`), `MediaPurpose::OFFER_IMAGE`, `modules/Offers/src/Actions/UploadOfferImage.php`, `modules/Offers/src/Http/Controllers/Partner/OfferImageController.php` (native multipart), migration `2027_01_15_000003_add_image_to_offers_table.php` (`image_media_id` FK media null on delete).
**Spec:** JPEG, PNG or WebP sniffed, up to `offers.images.max_mb` (3), at least 800 × 450; variants `wide` 1200 × 675 and 600 × 338, `square` 400 and 200, public disk via `StorePublicImage`; a replaced image expires at once; `srcset`, `loading="lazy"`, `alt` = the deal title; hidden under `Save-Data` and the data saver setting; preview shows it.
**Tests:** `modules/Core/tests/Unit/Media/ImageCoverTest.php`, `modules/Offers/tests/Feature/Portal/OfferImageTest.php` (types, sizes, variants, replace, data saver, permission).
**Verify:** `php artisan test --filter='ImageCover|OfferImage'`; `composer check`.
**Done when:** deals can carry a photo within the budgets; gate green.
**Commit:** `feat(offers): deal images with 16:9 and square variants [S5.29]`

---

## S5.30 Go-live launch kit PDFs (can-follow)

**Goal:** a live partner downloads a counter sticker and a poster with a QR code ("Union members save here") and a one-page cashier quick guide, each made with dompdf from the brand settings; the "You're live" email and portal panel link to them (PARTNERS §5 Stage 6).

**PRD:** PTR-07 (go live), PLT-07.

**Create:** `modules/Partners/src/LaunchKit/LaunchKitPdf.php` (`sticker`, `poster`, `cashier_guide`), print views `modules/Partners/resources/views/pdf/{sticker,poster,cashier-guide}.blade.php`, `modules/Partners/src/Http/Controllers/Partner/LaunchKitController.php` (GET `launch-kit/{kind}`, attachment), public short link route `/s/{partner ulid}` (`partners.shop`, web, no session) redirecting to the member deals list filtered to the partner (sign-in required there).
**Spec:** made on request (not stored: they hold no signature), `brand('name')`, logo and colours at request time; QR to `/s/{ulid}` (no personal data); A6 sticker, A4 poster, A4 guide (steps from the cashier screen copy); remote resources off as in ADR-042; live or paused partners only; `partners.portal.access`; audit `partners.launch_kit.downloaded` (meta `type`).
**Tests:** `modules/Partners/tests/Feature/Portal/LaunchKitTest.php` (three PDFs start `%PDF-` · HTML holds the brand name and the short link · not live → 404 · short link redirects · a brand rename shows on the next download).
**Verify:** `php artisan test --filter=LaunchKit`; `composer check`.
**Done when:** live partners download the kit; gate green.
**Commit:** `feat(partners): go-live launch kit PDFs [S5.30]`

---

## S5.31 Milestone close

**Steps**
1. Fresh clone of the branch into a temp folder with its own database (as in S4.25), `bash scripts/setup-env.sh`, test keys, `composer check` green. Then `composer audit --locked` and `npm audit --omit=dev --audit-level=high` clean.
2. `php artisan migrate:fresh --seed && php artisan cache:clear && php artisan platform:sync && php artisan platform:sync` (second run changes nothing; terms added 0), `php artisan db:seed --class=RolesSeeder` twice (no change the second time), `php artisan audit:verify` → OK. `php artisan schedule:list` lists `RemindDueReviews` (15 min), `GoLiveScheduledDeals` and `EndDueDeals` (5 min), `ApplyDueDealChanges` (15 min), `PurgeCodeClaims` (hourly).
3. Manual smoke at 360 px and 1280 px, light and dark, keyboard only for the member deal pages and the cashier screen, JavaScript off once for the deals list, deal page, code page and cashier screen (record results in PROGRESS.md), on a scratch database with the fake SMS and check drivers: a partner builds a first deal from a template (guardrail below the minimum blocks Send; the preview matches the member page), sends the application; in admin the round is assigned round robin, the reviewer answers the checklist, passes a fallback upload, requests changes on two fields (the partner sees only those two), the partner fixes and sends again (earlier passes kept), a regulated partner needs a second approver, approval makes the partner and its first deal live; a rejected partner starts again after the wait (time-travel on the scratch database); the owner invites a cashier for one shop (and, if S5.09 is done, the cashier signs in by phone); a member of a targeted union finds the deal by category, search and "Nearest first", saves it, opens "Show my code", and the cashier accepts it at the right shop, refuses it at another shop and on second use; the member's phone goes offline and shows a code from the Card tab that the cashier finds by QR and by card ending; five wrong codes pause the cashier; the union admin hides the category and the member no longer sees it; a worse change to the live deal waits and savers are told; the member reports a deal and reviews the shop, staff moderate, the partner replies once; a union sends a union-services enquiry and the partner answers. Change `brand.name` and check the deals pages, the cashier screen, the partner and member notices, the review emails and (S5.30) the launch kit.
4. Headless browser sweep of every new member, partner portal, union portal and admin screen under the CSP (no console errors, no CSP reports; the preview iframe framed only by self), at 1280 and 360 px, and at 200% text for the deals list, deal page, code page, Card tab and cashier screen.
5. Security and privacy review of M5 against THREAT-MODEL (T4 partner and union scope on every new model and page; T13 review decisions and two-person approval; T14 code guessing, replay, location binding, reversals; T27 reviews; personal data in URLs, logs, queued jobs and audit rows: codes, card endings, locations, review comments, report notes, enquiry contacts, leads). Record findings, fixes (as their own commits before this one) and open questions (Q21 onwards) in DECISIONS.md under "M5 close review".
6. Docs match what was built: DATA-MODEL (review_items, partner_reviews, review_requests, change_requests, partners status and reapply_after, partner_user phone, offers and every Offers table, members.card_last4, consents purposes), ARCHITECTURE §2 (cashier and preview routes), §3 (Offers module, contracts), §6 (new scoped models), §9 (deals cache as built), SECURITY §1 (phone sign-in), §2 (location subset, two-person approval), §4 (code rate limits), CONFIGURATION §1, §7, §14 (every new setting), MESSAGING §6 (new types as built), PARTNERS §5, §6, §8, §11 (as built), DESIGN §4, §5, §11 (new screens and components), THREAT-MODEL (T4, T13, T14, T27 status and a §5 review line), INTEGRATIONS (none), DEPLOYMENT §5 (the `RolesSeeder` step), ui-copy.md §9 (`offers.*`, `partners.*` as built), AGENTS.md §5 (no new commands unless built). ADR-044 to ADR-049 get "As built" lines; their status stays as the owner set it.
7. PROGRESS.md: every M5 slice `done` (or a can-follow slice `todo` with its reason) with commit and test count; which environments ran the full gate; milestone status `done`.
8. Pull request from the M5 branch to `main` with the acceptance table, hosted CI (record the run), merge with a merge commit, tag `m5` if the owner has asked for tags by then, as in [README.md](README.md) §8.

**Done when:** all of the above, and the acceptance checks pass.

### M5 acceptance checks
| PRD ID | Check |
|---|---|
| PTR-05 | A partner builds a deal from a category template with type, discount, terms, exclusions, shops, schedule, limits and unions; every field saves on blur; the live preview's deal row and deal page are the member app's own components (test compares the HTML); a percent below `offers.min_discount_bps` (or an amount below `offers.min_discount_kobo`) cannot be sent, with "The discount must be at least :min." by the field; the cost estimate reproduces PARTNERS §5's example (200 × ₦8,000 × 15% ≈ ₦240,000). |
| PTR-07 | A sent partner is in the review queue with its due time, assigned round robin; the reviewer answers a checklist set on its requirement set and passes waiting tasks on one screen; "Request changes" on two fields shows the partner only those two items with notes and other approved data is not re-sent; rejection needs a reason and a message and the partner can start again after `partners.review.reapply_days`; a regulated partner needs two different approvers; approval makes the partner and its first deals live; (S5.07) a live partner's legal-name change waits for staff. |
| PTR-08 | Owners invite people with a role and the shops they work at; a cashier account checks codes for its own shops only and gets 403 on billing, team and business pages; (S5.09) a cashier signs in by phone code and can open only the cashier screen. |
| OFR-01 | In-store rotating code, QR scan, static code, online code from a pool and online link work end to end; member price is refused until M6; (S5.28) referral asks for consent before sharing a name and phone. |
| OFR-02 | A deal aimed at one union, a branch or a state is seen only by members there (family members see what the member sees); the cashier's shop must be one of the deal's shops. |
| OFR-03 | Per member (day, week, month, ever), per day, total and budget limits stop use with the reason; the budget warns at 80% once and stops at 100%; days and hours follow Lagos time and the shop's holiday hours; scheduled deals start and end on time. |
| OFR-04 | Deals list with category chips, search (also in another locale's title) and nearest first by browser location (kept rounded in the session only) or by branch LGA and state; works at 360 px with JavaScript off. |
| OFR-05 | Save and unsave without JavaScript; Saved deals under Me; saved in-store deals ready on the Card tab; a saved partner's new deal and a saved deal that ends are told in the app (deals consent respected). |
| OFR-06 | Codes change every `offers.rotating_code_minutes`; the till accepts the current and previous window (next within the drift), each once; a typed code needs a claim or the card ending, so random guesses fail and five wrong codes pause the cashier; offline codes from the saved card work for `offers.codes.offline_hours` and are found by QR or card ending; no secret leaves the server. |
| OFR-07 | (S5.24) Staff place deals in Home and Deals slots for dates; members see only those they may use, labelled Featured or Promoted. |
| UNI-04 | A union admin hides a category or a deal and it disappears for the union's members and branches, not for other unions; a hide set above shows as read-only below. |
| UNI-08 | A union admin asks a partner for a quote on a union-services deal; the partner sees it with the shared contact details and records contacted, won or lost; the asker is told. |
| MEM-04 | The Card tab shows the codes for saved deals, one tap from the centre tab, online and offline. |
| MEM-10 | Only a confirmed redemption unlocks one review; staff moderate before it shows with the first name only; the partner replies once, moderated. |
| CFG-01 | Offers settings and the new Partners settings are on the generated pages, validated, audited and revertible; `offers.union_services_enabled` is set per union. |
| CFG-05 | The roles editor offers the new partner permissions for partner roles and the new union permissions for organisation roles. |
| PLT-07 | A brand rename shows on the next request on the deals pages, the cashier screen, partner and member notices and (S5.30) the launch kit. `scripts/check-terms.sh` passes. |

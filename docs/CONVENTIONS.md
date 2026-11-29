# Conventions

## 1. PHP

- `declare(strict_types=1);` in every file. Pint with the Laravel preset. Larastan level 8 with no baseline growth.
- Classes are `final` unless built for extension. Use `readonly` properties and constructor promotion. Native enums for every fixed set.
- Return types and parameter types everywhere. No `mixed` unless unavoidable.
- No helpers that hide queries (`auth()->user()->partner->offers` in a view is a bug). Load data in the component or controller.
- Names: Actions are verbs (`ApproveMember`), events are past tense (`MemberApproved`), jobs are verbs plus `Job` only if needed to avoid a clash, Livewire components are nouns (`DealsList`), policies `{Model}Policy`.
- Exceptions: domain exceptions per module (`OfferLimitReached`) carrying a lang key for the user message. Never show raw exception text to users.
- Dates: store UTC, display in `Africa/Lagos`. Use `CarbonImmutable`.
- Money: `Money` value object. Never do arithmetic on raw integers outside it.

## 2. Database and Eloquent

- `Model::shouldBeStrict()` outside production (no lazy loading, no silent attribute discards, no missing attributes).
- Every foreign key indexed. Composite indexes for real query patterns, added with the query, not "just in case".
- Migrations: one change per migration, always have `down()` for local use, never edit a migration after it has run in production. No database `enum` types; use `text` plus a check constraint.
- Large tables (`events`, `deliveries`, `audit_logs`, `ledger_entries`) are append-only. `events` is partitioned by month.
- Use `chunkById` or lazy collections for anything over 1,000 rows. Never `->get()` an unbounded query.
- Transactions in Actions that write more than one row. Use `lockForUpdate` for balances, limits and stock (group buy quantities, offer budgets).
- Counting for UI badges: cached counters or roll-ups, not `COUNT(*)` on big tables per request.

## 3. Livewire, Blade and Alpine

- Prefer plain Blade. Use Livewire only for screens that need server round trips (search-as-you-type, multi-step forms, live counts). Use Alpine for purely client-side behaviour (toggles, tabs, sheets, countdowns).
- Livewire public properties: small and scalar. Mark IDs `#[Locked]`. Use `#[Computed]` for derived data. Never put models with relations or large arrays in state.
- `wire:model.blur` or `.live.debounce.400ms` only where needed. Lazy-load below-the-fold components (`#[Lazy]`) with skeletons.
- Every Livewire action is authorised inside the action, not only on mount.
- Blade components get data through props. No queries in Blade. No inline styles except CSS variables. No `@php` blocks with logic.
- Alpine: small inline `x-data` objects; shared behaviour as `Alpine.data()` registrations in `resources/js/app.js`. No other JS libraries.
- Livewire runs in CSP-safe mode (`csp_safe => true`, ADR-014). Inline Alpine expressions must be simple: no arrow functions, template literals, object spread or dynamic property access. Put that logic in `Alpine.data()` components (use getters) or Livewire methods.
- Admin panels (Filament) run under the same CSP (ADR-023): use `->native()` selects and `CheckboxList` for several choices, never the searchable or multiple JavaScript select. Logic that a panel view needs goes in `resources/views/filament/admin/csp-scope.blade.php`. A changed Filament view is copied to `resources/views/vendor/` with its hash pinned in `FilamentViewOverridesTest`.
- Forms work without JavaScript where the flow allows it (progressive enhancement), especially sign-in and checkout fallbacks.

## 4. CSS

- Tailwind CSS 4 utilities mapped to design tokens (DESIGN.md §2). No hard-coded hex colours in templates. Component styles are ported from the reference prototype ([design/passbook-prototype.html](design/passbook-prototype.html)), not invented.
- Component classes only in `resources/css/components.css` and only for repeated patterns used in more than three places.
- No unused CSS in the build (Tailwind's content scanning). One stylesheet for the member app and site; Filament ships its own for panels.

## 5. Performance

Budgets are in DESIGN.md §12. How they are enforced:

| Check | Where |
|---|---|
| JS and CSS gzip size per entry, Inter Latin font file | `npm run budget` (`scripts/budget.mjs`, limits in `budgets.json`) inside `composer check`, fails the gate. The Filament theme entry is back-office only and not counted. |
| Query count per request | `assertQueryCountBelow(n)` in feature tests for every list and dashboard screen |
| N+1 | Strict mode in tests (lazy loading throws) |
| Response time | Feature test timing warnings over 300 ms locally; production slow-request log over 500 ms |
| Lighthouse | Run on staging for Home, Deals, Checkout and Partner check code in the M10 performance pass and before each release; results recorded in PROGRESS.md |
| Image weight | Upload pipeline limits and WebP variants |

Other rules:
- Cache reads that repeat across requests (settings, menus, translations, taxonomies). Never cache per-user personal data in shared caches.
- Paginate everything. Cursor pagination for feeds and logs.
- Defer non-critical work to queues (emails, analytics events, image processing, webhooks out).
- HTTP caching: hashed asset filenames with a 1 year immutable cache; public pages with `s-maxage` for Cloudflare; private pages `no-store`.

## 6. Localisation

- Every user-facing string in `modules/<Name>/lang/en/*.php`. Keys are `module.screen.element`.
- Use named placeholders (`:amount`) and `trans_choice` for plurals. Never build sentences from fragments.
- Never type the brand name in a lang file. Write `:brand`; it is filled in for every string.
- Money, dates and numbers through formatting helpers, never by string concatenation.
- New keys: English written to ui-copy.md standards; other locales get the English value marked `untranslated` until translated (`lang:missing` lists them).

## 7. Testing

- Pest. Feature tests for every Action and every route or Livewire action, including permission denial and organisation scope leaks (a union admin cannot see another union's member).
- Unit tests for value objects, rule engines (verification matching, pricing rules, health score, TOTP codes, template renderer) and the ledger.
- Fakes for every driver. Tests never touch the network.
- Browser smoke tests for: member join and proof, buy data, redeem a code as cashier, partner apply to submit, admin approve partner, send a broadcast. They are added in M10; the browser test plugin needs a decision record first (AGENTS.md rule 6). Until then, Livewire and HTTP feature tests cover these flows.
- Tests run on PostgreSQL 17 (same as production) with Valkey, in every environment: local containers, cloud workspace and hosted CI. No SQLite for tests (behaviour differs).
- Coverage floor: Actions 90%, overall 75%. Coverage is a guide, not a goal.
- Money tests: every ledger transaction type has a test that checks entries balance and account totals.

## 8. API conventions

- JSON:API-style resources, snake_case attributes, ULIDs as IDs, ISO 8601 UTC times, money as `{ "amount_kobo": 168000, "currency": "NGN" }`.
- Errors: `{ "errors": [{ "code": "offer_limit_reached", "title": "...", "detail": "...", "field": "..." }] }` with matching HTTP status.
- Breaking changes need a new version path. Additive changes are allowed within a version.

## 9. The gate and hosted CI

**The gate** is `composer check`, run locally through `scripts/run.sh`. It decides whether a slice is done. In order:
1. `composer validate`
2. `scripts/check-terms.sh`: fails if a restricted term appears in any tracked file or file name outside the two contributor instruction files at the repo root. The term list is kept in the contributor rules file. The git hooks run the same check on staged changes, commit messages and the commit author name.
3. Pint (test mode), Larastan
4. Pest in parallel with Postgres and Valkey
5. `npm run build` and `npm run budget`

**Hosted CI** (GitHub Actions) repeats the gate on a clean machine and adds `composer audit`, `npm audit --omit=dev`, a secret scan over the full history, the terms check over the pull request's commit messages, and an image build with a vulnerability scan. To save minutes on a private repo it runs only when a pull request targets `main`, when a milestone tag is pushed, or when started by hand (ADR-019). Two repository variables control it: `CI_ENABLED=false` switches it off; `CI_EVERY_PUSH=true` runs it on every push.

## 10. Review checklist

- Does it meet the PRD acceptance criteria?
- Is every new value configurable through settings, and every string a lang key?
- Is the brand read from settings everywhere (`brand()`, `:brand`), with no name typed in?
- Does the screen match the reference prototype in light and dark?
- Are permissions and organisation scope checked and tested?
- Any N+1, unbounded queries or big Livewire state?
- Does it touch money? Ledger entries balance? Idempotent?
- Personal data: minimised, encrypted where marked, kept out of logs?
- Is the copy plain and correct (ui-copy.md)?
- Accessible: labels, focus, contrast, keyboard?
- Docs updated?

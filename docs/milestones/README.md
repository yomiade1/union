# Milestones

The build is split into 10 milestones. Each milestone is split into **slices**: small, ordered pieces of work, each with exact files, tests, checks and a commit. A slice is about half a day to a day of work.

| Milestone | Dates | Status | Plan |
|---|---|---|---|
| M1 Foundation | 2 Nov – 13 Nov 2026 | approved | [M1-foundation.md](M1-foundation.md) |
| M2 Identity and organisations | 16 Nov – 27 Nov | outline | below |
| M3 Members | 30 Nov – 11 Dec | outline | below |
| M4 Partners I: onboarding | 14 Dec – 8 Jan (break 24 Dec – 3 Jan) | outline | below |
| M5 Partners II and offers | 11 Jan – 22 Jan 2027 | outline | below |
| M6 Commerce | 25 Jan – 5 Feb | outline | below |
| M7 Money out, group buys, partner health, API | 8 Feb – 19 Feb | outline | below |
| M8 Messaging | 22 Feb – 5 Mar | outline | below |
| M9 Support | 8 Mar – 19 Mar | outline | below |
| M10 Site, programmes, analytics, hardening | 22 Mar – 2 Apr | outline | below |

Progress is tracked in [PROGRESS.md](PROGRESS.md).

## Execution protocol

This protocol applies when someone says "complete milestone N", "do milestone N", "continue milestone N" or "next slice".

### 1. Orient (every session, every time)
1. Read `AGENTS.md`, this file, the milestone plan and `PROGRESS.md`. Do not rely on memory of earlier sessions.
2. Run `git status` and `git log --oneline -15`.
3. Run `composer check` (from S1.03 onwards). If it is not green **before you change anything**, stop and fix that first as its own commit (`fix: restore green build`), or report a blocker. Never build on a red base.

### 2. Plan gate
- If the milestone file does not exist or its status is `outline`: **do not write code.** Write the plan with [TEMPLATE.md](TEMPLATE.md), using the outline below and the linked docs. Check it against the "Definition of ready" (§5). Commit it as `docs(plan): MN plan` with status `proposed`, then stop and ask a person to approve it.
- Only a person changes a plan's status to `approved`. Work starts only on `approved` plans.

### 3. Pick the slice
- Work on the branch `milestone/mN` (create from `main` if missing).
- The next slice is the first one in PROGRESS.md that is not `done`.
- If a slice is `in_progress` or `blocked`, read its notes. Finish or unblock it first. Never skip a slice.

### 4. Do the slice
1. Set it to `in_progress` in PROGRESS.md.
2. Re-read the slice and every doc section it links.
3. Write the tests listed in the slice first. Run them and check they fail for the expected reason (missing class, wrong value), not because of a typo.
4. Write the code. Follow the names, paths and signatures in the slice exactly. If the slice does not say, follow AGENTS.md and CONVENTIONS.md.
5. Run the slice's **Verify** commands. All must give the expected results.
6. Run the full gate: `composer check`. Everything green, including every earlier test.
7. Check the regression rules (§6).
8. Update any doc the slice names, and PROGRESS.md (status `done`, date, total test count from Pest's summary, notes).
9. Commit everything for the slice in one commit, using the slice's commit message. The commit body lists the Verify results in one line each.
10. If a remote exists, push and wait for CI to pass before the next slice. If CI fails, fix it in a new commit on the same slice before moving on.
11. Tell the person in one line: slice done, tests passing, anything they should know.

### 5. Definition of ready (for writing plans)
A slice is ready only if it has: a goal; the exact files to create or change; class, method and table names; behaviour stated as rules a test can check; a list of test files and cases; Verify commands with expected results; a commit message; dependencies on earlier slices; no open questions. Anything a junior developer would have to guess is not ready.

### 6. Regression rules
- Never delete, skip, weaken or rewrite an existing test to make it pass. Fix the code. The only exception is a slice that explicitly changes that behaviour and says which test changes.
- The total test count never goes down (compare with the last row in PROGRESS.md).
- Never edit a migration from an earlier slice. Add a new migration.
- Never lower a budget, the Larastan level or coverage, and never add `@phpstan-ignore`, `->skip()`, `markTestSkipped` or `todo()` without a decision record in DECISIONS.md.
- Do not change files outside the slice's scope unless it is needed to fix a defect the slice exposes. Say so in the commit body.
- Do not add dependencies outside the allowlist in AGENTS.md §4.
- Do not change public names (routes, setting keys, permission names, lang keys, help keys, table and column names) from earlier slices without a migration path written in the slice.

### 7. Stop and ask when
- Verify or the gate still fails after 3 real attempts with different fixes.
- The slice is unclear, or contradicts another doc.
- It needs a dependency, credential, paid service or external account you do not have.
- You see a security or data protection risk the slice did not cover.

When stopping: set the slice to `blocked` in PROGRESS.md with what you tried and what you need. Commit work in progress only on the milestone branch with the prefix `wip:`. Never merge a red branch. Then report to the person.

### 8. Finish the milestone
Run the milestone's close slice. Open a PR from `milestone/mN` to `main` with the acceptance checks table filled in. Merge only when CI is green and a person approves. Tag `mN`.

## Outlines (to be planned in full before starting)

### M2 Identity and organisations
1. SMS channel interface, fake driver and first real driver (INTEGRATIONS.md §4), with the test-send step added to the installer
2. Phone utilities: E.164 parsing (`propaganistas/laravel-phone`), formatting, `phone_hash`
3. Member sign-in with codes: request, verify, resend, limits, SMS pumping protection, WhatsApp fallback hook (no driver yet)
4. Member sessions: trusted device, session list, sign out everywhere, new-device notice
5. Organisation tree (`organisations`), `SettingScope` for organisations, settings cascade with locks
6. Organisation-scoped roles (permission teams), `OrgScope` global scope, scope leak test helper
7. Union applications and onboarding (form, agreement acceptance placeholder, admin invite)
8. Union portal panel shell (Filament `union` panel), org switcher, union dashboard placeholder
9. Member app layout shell (PWA manifest, service worker skeleton, tab bar, offline banner)
10. Close: regression, docs, tag

### M3 Members
1. Union and branch picker with typo-tolerant search (`pg_trgm`)
2. Member records, statuses, member numbers and card numbers
3. Member list import: upload, column mapping, validation report, hashed rows, scheduled re-upload
4. Matching rules engine (configurable per union) and auto-approve
5. Payslip evidence: private upload, re-encoding, retention purge
6. Union approvals queue with bulk actions and reasons
7. Member card (QR, offline in service worker), re-check scheduling
8. Referrals with rewards recorded as pending (ledger arrives in M6)
9. Privacy tools: consents, download my data, delete my account, data requests
10. Home screen with saved-money placeholder figures from real (zero) data
11. Close

### M4 Partners I: onboarding
1. Partner, brand, location and partner-user tables and policies
2. Apply flow with duplicate detection and restricted categories
3. Requirement sets and requirements builder (admin)
4. Setup checklist engine (status per requirement, blocking rules, save and resume)
5. Identity check interface, fake driver, first real driver; CAC, TIN and bank account checks with fallback to upload
6. Documents with expiry and reminders
7. Locations: single, multiple, CSV/XLSX bulk import with preview
8. Agreements: versions, plain summary, signing, PDF copy (dompdf)
9. Assisted onboarding and "invite to finish"
10. Partner portal panel shell (Filament `partner` panel) with checklist home
11. Close

### M5 Partners II and offers
1. Review workspace, configurable checklists, SLA timers, assignment
2. Decisions: approve, request changes (field-level), reject with re-apply wait; two-person approval
3. Change requests after going live (rules table from PARTNERS.md §11)
4. Offers: types, discount fields, limits, schedule, targeting, versions
5. Offer builder with live preview, guardrails and cost estimator
6. Rotating codes (TOTP per member and offer) and other redemption methods
7. Cashier "Check a code" screen, staff roles per location, camera scan with fallback
8. Member deals list, filters, near me, saved deals, union offer rules, featured slots
9. Go-live launch kit (sticker and poster PDFs)
10. Close

### M6 Commerce
1. Ledger: accounts, transactions, entries, balance constraint trigger, posting API
2. Payments interface, fake driver, primary and fallback drivers, webhook inbox
3. Orders and checkout (bank transfer, card, USSD, credits)
4. Bills interface and drivers: airtime, data, electricity, TV; network detection
5. Pricing rules engine
6. Fulfilment, auto-retry, auto-refund, member messages
7. Credits wallet and history; referral rewards posted
8. Receipts (in-app, email, share image)
9. Daily reconciliation and finance tasks
10. Close

### M7 Money out, group buys, partner health, API
1. Commission models and monthly partner invoices with VAT
2. Statements and payouts (approval, transfers through the payment driver)
3. Union revenue share statements
4. Group buy campaigns, tiers (single price at launch), joining, deposits
5. Target met or missed handling, automatic refunds, pickups and QR check-in
6. Partner health score, events, bands, warnings, appeals
7. Partner API (tokens, scopes, idempotency, rate limits) and API docs page
8. Webhooks out with signing, retries, delivery log
9. Offboarding and data export
10. Close

### M8 Messaging
1. Channel interface; in-app channel; email channel with inbound and bounce handling
2. Notification types registry, templates and safe template renderer (ADR-010)
3. Template editor with preview, variables and test send
4. Inbox and conversations with polling badges
5. Preferences, categories, consent, suppressions, one-click unsubscribe
6. Segments and audience builder with live counts
7. Broadcasts: content per channel and locale, approval, scheduling, quiet hours, frequency caps
8. Sending pipeline, rate limits, delivery tracking, stats, pause and cancel
9. WhatsApp driver and flows (buy airtime and data, deals, help)
10. Web push channel (off by default)
11. Close

### M9 Support
1. Article categories, articles, translations, revisions, snippets, review dates
2. Help centre per audience with full-text search, feedback, no-result logging
3. Contact us with suggestions and deflection tracking; My requests
4. Helpdesk core: requests, messages, statuses, assignment, collision warning
5. Queues, routing, business hours and holidays, SLA policies and timers
6. Saved replies, merge and split, escalate to partner, impersonation
7. Automation rules engine (triggers, conditions, actions)
8. Email and WhatsApp channels in; satisfaction survey
9. Help keys content: tips, tours, banners, checklists, help panel
10. Support reports
11. Close

### M10 Site, programmes, analytics, hardening
1. Pages, blocks registry, core blocks, revisions, preview and schedule
2. Menus, global sections, posts, redirects, sitemap, SEO, page cache
3. Forms builder with spam protection and actions
4. Union landing pages and promo kit PDFs
5. Programmes module (off by default): forms, eligibility, reviews, decisions
6. Analytics events (partitioned), roll-ups, dashboards for owner, unions and partners, funnels
7. Config bundle export and import
8. Performance pass: Lighthouse, query counts, caching review, load test (PRD §6 targets)
9. Accessibility audit fixes; translations complete (`lang:missing --fail` in CI)
10. Security pass: external penetration test fixes, restore drill, incident tabletop
11. Close and pilot readiness review

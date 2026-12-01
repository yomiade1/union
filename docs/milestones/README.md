# Milestones

The build is split into **10 milestones, no more**. Each milestone is split into **slices**: small, ordered pieces of work, each with exact files, tests, checks and a commit. A slice is about half a day to a day of work.

| Milestone | Target week | Status | Plan |
|---|---|---|---|
| M1 Foundation | 30 Nov – 4 Dec 2026 | done | [M1-foundation.md](M1-foundation.md) |
| M2 Identity and organisations | 7 Dec – 11 Dec | done | [M2-identity.md](M2-identity.md) |
| M3 Members | 14 Dec – 18 Dec | done | [M3-members.md](M3-members.md) |
| M4 Partners I: onboarding | 21 Dec – 8 Jan (break 24 Dec – 3 Jan) | done | [M4-partners-onboarding.md](M4-partners-onboarding.md) |
| M5 Partners II and offers | 11 Jan – 15 Jan 2027 | proposed | [M5-partners-offers.md](M5-partners-offers.md) |
| M6 Commerce | 18 Jan – 22 Jan | outline | below |
| M7 Money out, group buys, partner health, API | 25 Jan – 29 Jan | outline | below |
| M8 Messaging | 1 Feb – 5 Feb | outline | below |
| M9 Support | 8 Feb – 12 Feb | outline | below |
| M10 Site, programmes, analytics, hardening | 15 Feb – 26 Feb | outline | below |

Weeks are targets. A milestone is done when its close slice passes. Progress is tracked in [PROGRESS.md](PROGRESS.md).

Sessions take turns between a cloud workspace and a local computer. Read [../DEVELOPMENT.md](../DEVELOPMENT.md) first: it says how to get either one ready and how to hand over.

## Execution protocol

This protocol applies when someone says "complete milestone N", "do milestone N", "continue milestone N" or "next slice".

### 1. Orient (every session, every time)
1. Do the session start steps in [DEVELOPMENT.md](../DEVELOPMENT.md) §3: hooks on, fetch, check out the branch, pull, clean tree, `bash scripts/setup-env.sh`.
2. Read `AGENTS.md`, this file, the milestone plan and `PROGRESS.md` (including the Handover note and Environment notes). Do not rely on memory of earlier sessions: the last session may have run somewhere else.
3. Run `git status` and `git log --oneline -15`.
4. Run `scripts/run.sh composer check` (from S1.03 onwards). If it is not green **before you change anything**, stop and fix that first as its own commit (`fix: restore green build`), or report a blocker. Never build on a red base.

Every command in a plan runs through `scripts/run.sh` (for example `scripts/run.sh php artisan migrate`). Plans write commands without the prefix to stay readable. Git commands are the exception: run them directly.

### 2. Plan gate
- If the milestone file does not exist or its status is `outline`: **do not write code.** Write the plan with [TEMPLATE.md](TEMPLATE.md), using the outline below and the linked docs. Check it against the "Definition of ready" (§5). Commit it on `milestone/mN` as `docs(plan): MN plan` with status `proposed`, push, then stop and ask a person to approve it.
- Only a person changes a plan's status to `approved`. Work starts only on `approved` plans.
- A person may approve in advance by saying so in the request ("plan and build milestone N"). Then write the plan, check it against §5, set the status to `approved (in advance)`, commit, push, and carry on with the first slice in the same session.
- A plan may not add a milestone. If the outline does not fit, say which slices are must-have and which can follow, and keep them all inside this milestone.

### 3. Pick the slice
- Work on the branch `milestone/mN`. Create it from `main` if it is missing. If milestone N−1 has an open pull request that is not merged, stop and ask: do not branch from an old `main`.
- The next slice is the first one in PROGRESS.md that is not `done`.
- If a slice is `in_progress` or `blocked`, read its notes and the Handover note. Finish or unblock it first. Never skip a slice.

### 4. Do the slice
1. Set it to `in_progress` in PROGRESS.md.
2. Re-read the slice and every doc section it links. For a screen, open the reference prototype and find the matching screen.
3. Write the tests listed in the slice first. Run them and check they fail for the expected reason (missing class, wrong value), not because of a typo.
4. Write the code. Follow the names, paths and signatures in the slice exactly. If the slice does not say, follow AGENTS.md and CONVENTIONS.md.
5. Run the slice's **Verify** commands. All must give the expected results.
6. Run the full gate: `composer check`. Everything green, including every earlier test.
7. Check the regression rules (§6).
8. Update any doc the slice names, and PROGRESS.md (status `done`, date, where it ran, total test count from Pest's summary, notes, Handover note).
9. Commit everything for the slice in one commit, using the slice's commit message. The commit body lists the Verify results in one line each. No trailers.
10. `git push`. The local gate is what makes the slice done; hosted CI is not run per slice (ADR-019).
11. Tell the person in one line: slice done, tests passing, anything they should know.

### 5. Definition of ready (for writing plans)
A slice is ready only if it has: a goal; the exact files to create or change; class, method and table names; behaviour stated as rules a test can check; a list of test files and cases; Verify commands with expected results; a commit message; dependencies on earlier slices; the prototype screen it matches (for UI); no open questions. Anything a junior developer would have to guess is not ready.

### 6. Regression rules
- Never delete, skip, weaken or rewrite an existing test to make it pass. Fix the code. The only exception is a slice that explicitly changes that behaviour and says which test changes.
- The total test count never goes down (compare with the last row in PROGRESS.md).
- Never edit a migration from an earlier slice. Add a new migration.
- Never lower a budget, the Larastan level or coverage, and never add `@phpstan-ignore`, `->skip()`, `markTestSkipped` or `todo()` without a decision record in DECISIONS.md.
- Do not change files outside the slice's scope unless it is needed to fix a defect the slice exposes. Say so in the commit body.
- Do not add dependencies outside the allowlist in AGENTS.md §4.
- Do not change public names (routes, setting keys, permission names, lang keys, help keys, table and column names) from earlier slices without a migration path written in the slice.
- Never bypass the git hooks or `scripts/check-terms.sh`.
- Never force-push, amend or squash commits that are on the remote.

### 7. Stop and ask when
- Verify or the gate still fails after 3 real attempts with different fixes.
- The slice is unclear, or contradicts another doc.
- It needs a dependency, credential, paid service or external account you do not have.
- The environment cannot be made ready (a package source is unreachable, a required version is missing).
- You see a security or data protection risk the slice did not cover.

When stopping: set the slice to `blocked` in PROGRESS.md with what you tried and what you need, and update the Handover note. Commit work in progress only on the milestone branch with the prefix `wip:`, and push it. Never merge a red branch. Then report to the person.

### 8. Finish the milestone
1. Run the milestone's close slice.
2. Open a pull request from `milestone/mN` to `main` with the acceptance checks table filled in. This starts hosted CI.
3. If CI is green, report and wait for a person to approve the merge. A person may approve in advance by saying so in the request ("complete milestone N and merge it").
4. If CI is red, fix it on the milestone branch in new commits. If CI cannot run (no minutes, or `CI_ENABLED` is `false`), say so, record "CI not run" in PROGRESS.md, and rely on the fresh-clone gate from the close slice.
5. Merge with a merge commit (no squash, so slice commits stay). Tag `mN` on `main`. Push the tag.
6. Update the status table at the top of this file and PROGRESS.md.

## Outlines (to be planned in full before starting)

Every outline assumes the earlier milestones are merged. UI slices match the reference prototype and DESIGN.md.

### M2 Identity and organisations
1. SMS channel interface, fake driver and first real driver (INTEGRATIONS.md §4), with the test-send step added to the installer
2. Phone utilities: E.164 parsing (`propaganistas/laravel-phone`), formatting, `phone_hash`
3. Member sign-in with codes: request, check, resend, limits, SMS pumping protection, WhatsApp fallback hook (no driver yet). Screens: phone number with error summary, enter the code.
4. Member sessions and devices: trusted device, device list, sign out one or everywhere, new-device notice, app PIN (MEM-11). Screen: security and devices.
5. Organisation tree (`organisations`), `SettingScope` for organisations, settings cascade with locks
6. Organisation-scoped roles (permission teams), `OrgScope` global scope, scope leak test helper
7. Union applications and onboarding (form, agreement acceptance placeholder, admin invite)
8. Union portal panel shell (Filament `union` panel), org switcher, union dashboard placeholder
9. Member app layout shell: PWA manifest from brand settings, service worker skeleton, top bar, five-tab bar with the centre Card tab, offline bar, welcome and language screen, dark theme setting
10. Close: regression, docs, tag

### M3 Members
1. Union and branch picker with typo-tolerant search (`pg_trgm`)
2. Member records, statuses, member numbers and card numbers (prefix from `brand('code')`)
3. Member list import: upload, column mapping, validation report, hashed rows, scheduled re-upload
4. Matching rules engine (configurable per union) and auto-approve
5. Payslip evidence: private upload, re-encoding, retention purge
6. Joining flow end to end: prove membership, choose what we send you (consent, nothing ticked), union is checking, could not confirm you (reason and ways forward), you're in
7. Union approvals queue with bulk actions and reasons
8. Member card and the Card tab (QR, offline in service worker, codes ready to show placeholder), re-check scheduling
9. Family members (MEM-05): invite by phone, limits, what they can and cannot do, removal
10. Referrals with rewards recorded as pending (ledger arrives in M6)
11. Privacy tools: consents, download my data, delete my account, data requests
12. Home with the savings record, real (zero) figures, and the Me screen
13. Close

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
8. Member deals list with saving stubs, filters, near me, deal details and code sheet, online deal, saved deals, codes ready to show on the Card tab, union offer rules, featured slots
9. Telling us about a deal that was not honoured (opens a help request record; helpdesk UI arrives in M9; feeds partner health in M7)
10. Reviews of shops after a redemption (MEM-10): rating, comment, moderation queue, partner reply
11. Union services (UNI-08): deals aimed at the union itself, enquiry flow, union portal screen
12. Go-live launch kit (sticker and poster PDFs)
13. Close

### M6 Commerce
1. Ledger: accounts, transactions, entries, balance constraint trigger, posting API
2. Payments interface, fake driver, primary and fallback drivers, webhook inbox
3. Orders and checkout (bank transfer, card, USSD, credits). Screens: checkout slip, pay by bank transfer, checking your payment, success.
4. Bills interface and drivers: airtime, data, electricity, TV; network detection; meter and smartcard name check
5. Pricing rules engine
6. Fulfilment, auto-retry, auto-refund, member messages
7. Credits wallet and history; referral rewards posted; Wallet tab
8. Receipts (in-app, email, share image)
9. Daily reconciliation and finance tasks
10. Close

### M7 Money out, group buys, partner health, API
1. Commission models and monthly partner invoices with VAT
2. Statements and payouts (approval, transfers through the payment driver)
3. Union revenue share statements, and payouts by transfer behind a setting (off by default)
4. Group buy campaigns, joining, deposits
5. Tiered pricing (GRP-05): price drops as more join; members who paid more get the difference back as wallet credit when the campaign closes
6. Target met or missed handling, automatic refunds, pickups, pickup pass and QR check-in
7. Partner health score, events, bands, warnings, appeals (uses deal reports and reviews from M5)
8. Partner API (tokens, scopes, idempotency, rate limits) and API docs page
9. Webhooks out with signing, retries, delivery log
10. Offboarding and data export
11. Close

### M8 Messaging
1. Channel interface; in-app channel; email channel with inbound and bounce handling
2. Notification types registry, templates and safe template renderer (ADR-010). `brand.*` variables in every template.
3. Template editor with preview, variables and test send
4. Inbox and conversations with polling counts
5. Preferences, categories, consent, suppressions, one-click unsubscribe
6. Segments and audience builder with live counts
7. Broadcasts: content per channel and locale, approval, scheduling, quiet hours, frequency caps
8. Sending pipeline, rate limits, delivery tracking, stats, pause and cancel
9. Flow engine, WhatsApp driver and flows (buy airtime and data, deals, help)
10. USSD driver and menu on the same flow engine (MSG-08), off by default
11. Web push channel (off by default)
12. Close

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
5. Programmes module (off by default): forms, eligibility, reviews, decisions, and payouts through the ledger and payment driver (PRG-02)
6. Custom fields, taxonomies editor and the integrations screen (CFG-06, CFG-07, CFG-09)
7. Analytics events (partitioned), roll-ups, dashboards for owner, unions and partners, funnels
8. Config bundle export and import; brand rename checklist screen
9. Point-in-time recovery: WAL archiving, restore steps, restore drill
10. Full hosted CI run on every job (tests, audits, secret scan, image scan), dependency update config, and fixes for anything found
11. Performance pass: Lighthouse, query counts, caching review, load test (PRD §6 targets)
12. Accessibility audit fixes; translations complete (`lang:missing --fail` in the gate)
13. Security pass: threat model review, rate limit and fraud rule load test, incident tabletop
14. Close and pilot readiness review

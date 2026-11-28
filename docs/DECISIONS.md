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
| Q8 | Pay union revenue share automatically by bank transfer (rather than finance marking it paid by hand)? | No (manual first) |
| Q9 | Charge partners from day one (rather than free for the first 3 months to build up deals)? | No (free for 3 months) |
| Q10 | Is Saturday 1 May 2027 the launch target? | Yes |
| Q11 | Require an IP allowlist for the admin panel? | No (2FA required, allowlist optional) |
| Q12 | Offer the member app in all five languages from the pilot (rather than English and Pidgin first)? | Yes |

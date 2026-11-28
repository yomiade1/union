# Roadmap

Build starts **Monday 2 November 2026**. Ten two-week milestones (M1–M10). Detailed, executable plans live in [milestones/](milestones/README.md); M1 is fully planned, later milestones are planned in full before they start. Pilot with one union in April 2027. Suggested public launch: **Saturday 1 May 2027 (Workers' Day)**.

Each milestone ends with a demo on staging and a deploy to production behind feature flags. "Done" means the Definition of Done in AGENTS.md §9.

## Sprint plan

| Milestone | Dates | Goal | Main PRD IDs |
|---|---|---|---|
| M1 | 2 Nov – 13 Nov | **Foundation.** Repo, CI, Docker image, module system, settings registry with generated forms, audit log, security baseline, staff sign-in with required MFA, roles and permissions, admin panel shell, theme tokens and components, 5 locales, health page, installer. | PLT-01–06, CFG-01, CFG-02, CFG-05, CFG-08 |
| M2 | 16 Nov – 27 Nov | **Identity and organisations.** SMS driver, member phone code sign-in, member sessions, organisation tree and scoped settings and roles, union onboarding, union portal shell, member app shell. | MEM-01, ORG-01–02, UNI-01 (shell) |
| M3 | 30 Nov – 11 Dec | **Members.** Union picker, verification by list match and payslip, member list import with mapping, rules, approvals queue, member card (offline), referrals, privacy tools. | MEM-02–04, MEM-06–09, UNI-02–03 |
| M4 | 14 Dec – 23 Dec, 4 Jan – 8 Jan | **Partners I.** Apply flow, setup checklist, requirements builder, business checks drivers, documents, brands and locations (with bulk import), agreements and signing. | PTR-01–04, PTR-06, PTR-13 |
| — | 24 Dec – 3 Jan | Holiday break. Production freeze. | |
| M5 | 11 Jan – 22 Jan | **Partners II and offers.** Review workspace, change requests, offer builder with preview and guardrails, offer types, targeting, limits, rotating codes, cashier screen, partner staff roles, deals list, saved deals, union offer rules. | PTR-05, PTR-07–08, OFR-01–07, UNI-04 |
| M6 | 25 Jan – 5 Feb | **Commerce.** Ledger, payments driver (primary and fallback), checkout, bills drivers (airtime, data, electricity, TV), pricing rules, receipts, credits wallet, auto-retry and refund, reconciliation. | COM-01–07, WAL-01–02 |
| M7 | 8 Feb – 19 Feb | **Money out and group buys.** Partner invoices, statements, payouts, union revenue share statements, group buy campaigns, pickups and check-in, partner health score, appeals, partner API and webhooks. | PTR-09–12, PTR-14, GRP-01–04, UNI-07, API-01–03 |
| M8 | 22 Feb – 5 Mar | **Messaging.** Inbox, conversations, notification types and templates editor, preferences and consent, broadcasts with audience builder, approval and scheduling, email and SMS drivers, delivery tracking, WhatsApp flows. | MSG-01–07, CFG-04, UNI-05 |
| M9 | 8 Mar – 19 Mar | **Support.** Help centre with audiences, article workflow, helpdesk with queues, SLAs, automation, saved replies, email and WhatsApp in, satisfaction, help keys, tips, tours, help panel. | KB-01–02, SUP-01–05, HLP-01 |
| M10 | 22 Mar – 2 Apr | **Site, programmes, analytics, hardening.** Site builder blocks, union landing pages, forms, redirects, promo kit PDFs, programmes module, analytics events and dashboards, funnels. Performance pass, accessibility audit, penetration test, restore drill. | CFG-03, CFG-06–07, CFG-09, ORG-03, UNI-06, PRG-01, ANL-01–03 |
| Pilot | 5 Apr – 28 Apr | Closed pilot with one union (2–3 branches), 20–40 partners live, real money with limits. Daily triage, weekly releases. Translations reviewed with members. | |
| Launch | 1 May 2027 | Public launch. Marketing site live, press, union events. | |

## Before the pilot (business tasks, not engineering)

These run alongside the sprints and can block the pilot:
- First union agreement signed and member list format agreed (Sprint 2 needs a sample file).
- Payment provider and bills provider accounts approved, with live keys (Sprint 5).
- SMS sender ID and WhatsApp Business account approved (Sprint 7).
- Identity check provider contract (Sprint 3).
- 20–40 launch partners recruited in essential categories, near pilot branches.
- Legal: terms, privacy notice, partner and union agreements, NDPC registration, DPIA (SECURITY.md §9).
- Professional translators booked for Pidgin, Hausa, Yorùbá and Igbo (from Sprint 7).
- Help centre: 40 launch articles written (members 20, partners 15, unions 5).

## After launch (next)

In rough order, decided by pilot data: family members (MEM-05), partner reviews (MEM-10), tiered group buy pricing (GRP-05), union services (UNI-08), programme payouts (PRG-02), WAL archiving for point-in-time recovery, USSD channel, partner single sign-on, licensed lending and insurance partners, card-linked offers, native Android app only if the PWA falls short.

## Risks

| Risk | Effect | Plan |
|---|---|---|
| Provider approvals take longer than planned | Sprints 5 and 7 cannot go live | Start applications in week 1; build on sandbox and fakes |
| Union member lists are messy or late | Verification falls back to payslips, more manual work | Flexible column mapping, fuzzy matching, manual queue sized for it |
| Scope is too big for 20 weeks | Pilot slips | Feature flags; anything not ready ships after the pilot. Partners, verification and airtime/data are the must-haves. |
| Translation quality | Members misunderstand money or safety text | Native-speaker review with members in the pilot |
| Wallet or group buy funds treated as regulated activity | Legal exposure | Credits only (ADR-007), legal review of group buy flow before Sprint 6 |

# Roadmap

The build is **10 milestones (M1–M10)**, no more. Each one is a set of ordered slices with tests. Detailed, executable plans live in [milestones/](milestones/README.md): M1 is fully planned and approved; each later milestone is planned in full before it starts.

A milestone is done when its close slice passes, not when a date arrives. The weeks below are targets. The build is done in sessions that take turns between a cloud workspace and a local computer ([DEVELOPMENT.md](DEVELOPMENT.md)).

Build starts **Monday 30 November 2026**. Pilot with one union in April 2027. Public launch: **Saturday 1 May 2027 (Workers' Day)**.

Every feature in [PRD.md](PRD.md) marked **L** ships at launch. That is every feature we know how to build today (ADR-021). Each milestone ends with a demo on staging and a deploy to production behind feature flags. "Done" means the Definition of Done in AGENTS.md §9.

## Milestones

| Milestone | Target week | Goal | Main PRD IDs |
|---|---|---|---|
| M1 | 30 Nov – 4 Dec | **Foundation.** Environment scripts for local and cloud, quality gate, module system, settings registry with generated forms, audit log, security baseline, staff sign-in with required MFA, roles and permissions, admin panel shell, brand settings, Passbook tokens and components, 5 locales, health page, installer, production image. | PLT-01–07, CFG-01, CFG-02, CFG-05, CFG-08 |
| M2 | 7 Dec – 11 Dec | **Identity and organisations.** SMS driver, member phone code sign-in, member sessions, devices and app PIN, organisation tree and scoped settings and roles, union onboarding, union portal shell, member app shell with the five-tab bar. | MEM-01, MEM-11, ORG-01–02, UNI-01 (shell) |
| M3 | 14 Dec – 18 Dec | **Members.** Union picker, proof by list match and payslip, message choices while joining, member list import with mapping, rules, approvals queue, "could not confirm you" recovery, member card and Card tab (offline), family members, referrals, privacy tools, Home. | MEM-02–09, UNI-02–03 |
| M4 | 21 Dec – 23 Dec, 4 Jan – 8 Jan | **Partners I.** Apply flow, setup checklist, requirements builder, business checks drivers, documents, brands and locations (with bulk import), agreements and signing, assisted onboarding. | PTR-01–04, PTR-06, PTR-13 |
| — | 24 Dec – 3 Jan | Holiday break. No sessions. | |
| M5 | 11 Jan – 15 Jan | **Partners II and offers.** Review workspace, change requests, offer builder with preview and guardrails, offer types, targeting, limits, rotating codes, cashier screen, partner staff roles, deals list, saved deals, reporting a deal that was not honoured, reviews of shops, union offer rules, union services. | PTR-05, PTR-07–08, OFR-01–07, UNI-04, UNI-08, MEM-10 |
| M6 | 18 Jan – 22 Jan | **Commerce.** Ledger, payments driver (primary and fallback), checkout, pay by bank transfer, bills drivers (airtime, data, electricity, TV), pricing rules, receipts, credits wallet, auto-retry and refund, reconciliation. | COM-01–07, WAL-01–02 |
| M7 | 25 Jan – 29 Jan | **Money out and group buys.** Partner invoices, statements, payouts, union revenue share statements and payouts, group buy campaigns with tiered pricing, pickups, pickup pass and check-in, partner health score, appeals, partner API and webhooks, offboarding. | PTR-09–12, PTR-14, GRP-01–05, UNI-07, API-01–03 |
| M8 | 1 Feb – 5 Feb | **Messaging.** Inbox, conversations, notification types and templates editor, preferences and consent, broadcasts with audience builder, approval and scheduling, email and SMS drivers, delivery tracking, WhatsApp flows, USSD menu, web push. | MSG-01–08, CFG-04, UNI-05 |
| M9 | 8 Feb – 12 Feb | **Support.** Help centre with audiences, article workflow, helpdesk with queues, SLAs, automation, saved replies, email and WhatsApp in, satisfaction, help keys, tips, tours, help panel. | KB-01–02, SUP-01–05, HLP-01 |
| M10 | 15 Feb – 26 Feb | **Site, programmes, analytics, hardening.** Site builder blocks, union landing pages, forms, redirects, promo kit PDFs, programmes with payouts, custom fields, taxonomies, integrations screen, analytics events and dashboards, funnels, config bundles, point-in-time recovery. Full CI run and fixes, performance pass, accessibility audit, security pass, restore drill. | CFG-03, CFG-06–07, CFG-09, ORG-03, UNI-06, PRG-01–02, ANL-01–03 |
| Readiness | 1 Mar – 2 Apr | External penetration test and fixes. Translations reviewed by native speakers. Provider accounts live. Launch partners and help articles loaded. Legal sign-off. No new features. | |
| Pilot | 5 Apr – 28 Apr | Closed pilot with one union (2–3 branches), 20–40 partners live, real money with limits. Daily triage, weekly releases. | |
| Launch | 1 May 2027 | Public launch. Marketing site live, press, union events. | |

M10 is two weeks because it carries the hardening work. If a milestone runs over, the next one starts later; the readiness month absorbs the slip. Scope does not move to an eleventh milestone.

## Before the pilot (business tasks, not engineering)

These run alongside the milestones and can block the pilot:
- **The brand.** Final name, logo, colours, domain, SMS sender ID and WhatsApp display name. The name is entered in the installer and can be changed later in Settings → Brand; sender IDs and WhatsApp names need provider approval, so start early.
- First union agreement signed and member list format agreed (M3 needs a sample file).
- Payment provider and bills provider accounts approved, with live keys (M6).
- SMS sender ID, WhatsApp Business account and USSD short code approved (M8). USSD codes can take months; the menu ships switched off until the code is live.
- Identity check provider contract (M4).
- 20–40 launch partners recruited in essential categories, near pilot branches.
- Legal: terms, privacy notice, partner and union agreements, NDPC registration, DPIA (SECURITY.md §9). Legal review of group buy money handling before M7 and of programme payouts before M10.
- Professional translators booked for Pidgin, Hausa, Yorùbá and Igbo (from M8).
- Help centre: 40 launch articles written (members 20, partners 15, unions 5).

## After launch

Not in the 10 milestones, because each needs something we do not have yet (ADR-021):

| Item | What it is waiting for |
|---|---|
| Card-linked offers (OFR-08) | A card scheme or bank partner |
| Partner single sign-on | A first partner that asks for it; needs a new dependency and an ADR |
| Union sites on their own domains | A decision on open question Q3 |
| Licensed lending and insurance products | Licensed partners. Referral deals cover this at launch. |
| Native Android app | Only if the installable web app falls short on measured needs (ADR-006) |

## Risks

| Risk | Effect | Plan |
|---|---|---|
| Provider approvals take longer than planned | A channel or payment method cannot go live | Start applications in week 1; build on sandbox and fakes; every driver has a switch |
| Union member lists are messy or late | Proof of membership falls back to payslips, more manual work | Flexible column mapping, fuzzy matching, manual queue sized for it |
| Scope is large for 10 milestones | A milestone runs over | Feature flags; each milestone plan marks must-have and can-follow slices; the readiness month absorbs slips. Partners, membership proof and airtime and data are the must-haves. |
| Sessions in two environments drift apart | Tests pass in one place and fail in the other | One set of scripts, same versions, same database engine, gate run at the start of every session (DEVELOPMENT.md) |
| Hosted CI is run rarely | A problem is found late | The local gate runs on every slice; CI runs on each milestone pull request; M10 has a full CI slice |
| Translation quality | Members misunderstand money or safety text | Native-speaker review with members in the pilot |
| Wallet, group buy funds or programme payouts treated as regulated activity | Legal exposure | Credits only (ADR-007); legal review before M7 and M10; each ships behind a switch |
| The brand changes late | Rework | The name is never in code (AGENTS.md rule 2). A rename is a settings change. |

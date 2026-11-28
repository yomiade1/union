# Union member benefits platform

> **The platform has no name in code.** The owner sets the brand (name, logo, colours, contact details) in the admin panel under Settings → Brand, and can change it at any time with no code change and no deploy.

A member-benefits platform for Nigerian trade union members. Members save money on everyday spending (airtime, data, bills, medicine, transport, food and school costs) through negotiated partner deals and group buys. Unions get a free benefit for their members plus a share of revenue. Partners (businesses) get access to millions of confirmed workers.

It is one Laravel application. It serves:

| Surface | Who | Built with |
|---|---|---|
| Public site and union landing pages | Everyone | Blade, CMS blocks |
| Member app (installable web app, PWA) | Members | Blade, Livewire, Alpine |
| Union portal | Union and branch admins | Back-office panel |
| Partner portal | Partner owners and staff | Back-office panel |
| Admin | Platform owner and staff | Back-office panel |
| WhatsApp chat and USSD menu | Members | Messaging channels |
| Partner API | Partners and integrators | REST and webhooks |

## Principles

1. **Configure, don't code.** The platform owner can change the brand, content, the public site, theme, copy, rules, fees, workflows, roles, templates and integrations from the admin panel. A terminal is only needed for first setup and troubleshooting.
2. **Lean by default.** Every dependency, query, byte of JavaScript and screen must earn its place. See the budgets in [docs/CONVENTIONS.md](docs/CONVENTIONS.md).
3. **Plain language.** All copy follows [ui-copy.md](ui-copy.md).
4. **Extensible.** Features are modules. New modules plug in without changing core code. See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).
5. **Cheap to run.** Runs on one small VPS with Coolify. See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Documents

| File | What it covers | Read when |
|---|---|---|
| [AGENTS.md](AGENTS.md) | Rules, commands and workflow for contributors | Before any work |
| [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) | Getting an environment ready (local or cloud), sessions and handover | Before any work |
| [DESIGN.md](DESIGN.md) | Design system, components, budgets | Building UI |
| [docs/design/passbook-prototype.html](docs/design/passbook-prototype.html) | Clickable reference prototype (open in a browser) | Building UI |
| [ui-copy.md](ui-copy.md) | Voice, word list, copy patterns, key strings | Writing any text |
| [docs/PRD.md](docs/PRD.md) | Product requirements and acceptance criteria | Planning a feature |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | System design, modules, extension points | Before writing code |
| [docs/DATA-MODEL.md](docs/DATA-MODEL.md) | Tables, keys, relationships | Writing migrations |
| [docs/CONFIGURATION.md](docs/CONFIGURATION.md) | Settings registry, brand, site builder, theming, no-code tools | Anything configurable (most things) |
| [docs/PARTNERS.md](docs/PARTNERS.md) | Partner onboarding and the partner portal | Partner features |
| [docs/SUPPORT.md](docs/SUPPORT.md) | Help centre, helpdesk, in-context help | Support features |
| [docs/MESSAGING.md](docs/MESSAGING.md) | Inbox, conversations, broadcasts, notifications, WhatsApp, USSD | Communication features |
| [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md) | Payments, bills, SMS, email, WhatsApp, USSD, identity checks | Third-party work |
| [docs/SECURITY.md](docs/SECURITY.md) | Auth, roles, data protection, audit | Always |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Coolify setup, environment, backups, updates | Operations |
| [docs/CONVENTIONS.md](docs/CONVENTIONS.md) | Code style, testing, performance budgets | Writing code |
| [docs/ROADMAP.md](docs/ROADMAP.md) | The 10 milestones, pilot and launch | Planning |
| [docs/milestones/](docs/milestones/README.md) | Milestone plans, slices, execution protocol, progress | Building |
| [docs/THREAT-MODEL.md](docs/THREAT-MODEL.md) | Assets, attackers, threats and controls | Security reviews |
| [docs/DECISIONS.md](docs/DECISIONS.md) | Decision records and open questions | Before changing direction |

## Quick start

```bash
git clone <repo> platform && cd platform
bash scripts/setup-env.sh           # services, PHP, Node, .env, git hooks (safe to repeat)
scripts/run.sh composer setup       # install, key, migrate, seed
scripts/run.sh composer dev         # serve, queue, vite, logs
```

Open `http://localhost:8000/install` to run the setup wizard. It creates the platform owner and sets the brand.

`scripts/setup-env.sh` and `scripts/run.sh` arrive with milestone 1, slice S1.01. Until then the repo holds docs only. See [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md).

## Glossary

| Term | Meaning |
|---|---|
| Platform owner | The company running the platform. Has full control. |
| Brand | The name, logo, colours and contact details members see. Set by the owner. Never in code. |
| Organisation | A union, a council, a branch, or the platform itself. They form a tree. |
| Member | A confirmed union member using the member app. |
| Family member | A person a member adds, with limited access. |
| Partner | A business offering deals. Has one or more brands and locations. |
| Offer | A deal a partner gives members. Members see the word "deal". |
| Redemption | One use of an offer. |
| Group buy | Members pool orders to unlock a lower price. |
| Programme | An application-based benefit, such as a hardship fund or scholarship. |
| Union service | A deal for the union itself (office supplies, venues, printing). |
| Broadcast | One message sent to many people, in the app, by email, or both. |
| Help key | A stable ID on a screen or field that links to help content. |
| Kobo | 1/100 of a naira. All money is stored in kobo. |
| Slice | One small, ordered piece of a milestone, with its own tests and commit. |

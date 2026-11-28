# Solida

> **Solida is a working name.** The real brand is set in the admin panel (Settings → Brand) and is never hard-coded.

Solida is a member-benefits platform for Nigerian trade union members. Members save money on everyday spending (airtime, data, bills, medicine, transport, food and school costs) through negotiated partner offers and group buys. Unions get a free benefit for their members plus a share of revenue. Partners (businesses) get access to millions of verified workers.

It is one Laravel application. It serves:

| Surface | Who | Built with |
|---|---|---|
| Public site and union landing pages | Everyone | Blade, CMS blocks |
| Member app (installable web app, PWA) | Members | Blade, Livewire, Alpine |
| Union portal | Union and branch admins | Back-office panel |
| Partner portal | Partner owners and staff | Back-office panel |
| Admin | Platform owner and staff | Back-office panel |
| WhatsApp chat | Members | Messaging channel |
| Partner API | Partners and integrators | REST and webhooks |

## Principles

1. **Configure, don't code.** The platform owner can change content, the public site, theme, copy, rules, fees, workflows, roles, templates and integrations from the admin panel. A terminal is only needed for first setup and troubleshooting.
2. **Lean by default.** Every dependency, query, byte of JavaScript and screen must earn its place. See the budgets in [docs/CONVENTIONS.md](docs/CONVENTIONS.md).
3. **Plain language.** All copy follows [ui-copy.md](ui-copy.md).
4. **Extensible.** Features are modules. New modules plug in without changing core code. See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).
5. **Cheap to run.** Runs on one small VPS with Coolify. See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Documents

| File | What it covers | Read when |
|---|---|---|
| [AGENTS.md](AGENTS.md) | Rules, commands and workflow for contributors | Before any work |
| [DESIGN.md](DESIGN.md) | Design system, components, budgets | Building UI |
| [ui-copy.md](ui-copy.md) | Voice, word list, copy patterns, key strings | Writing any text |
| [docs/PRD.md](docs/PRD.md) | Product requirements and acceptance criteria | Planning a feature |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | System design, modules, extension points | Before writing code |
| [docs/DATA-MODEL.md](docs/DATA-MODEL.md) | Tables, keys, relationships | Writing migrations |
| [docs/CONFIGURATION.md](docs/CONFIGURATION.md) | Settings registry, site builder, theming, no-code tools | Anything configurable (most things) |
| [docs/PARTNERS.md](docs/PARTNERS.md) | Partner onboarding and the partner portal | Partner features |
| [docs/SUPPORT.md](docs/SUPPORT.md) | Help centre, helpdesk, in-context help | Support features |
| [docs/MESSAGING.md](docs/MESSAGING.md) | Inbox, conversations, broadcasts, notifications | Communication features |
| [docs/INTEGRATIONS.md](docs/INTEGRATIONS.md) | Payments, bills, SMS, email, WhatsApp, identity checks | Third-party work |
| [docs/SECURITY.md](docs/SECURITY.md) | Auth, roles, data protection, audit | Always |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Coolify setup, environment, backups, updates | Operations |
| [docs/CONVENTIONS.md](docs/CONVENTIONS.md) | Code style, testing, performance budgets | Writing code |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Build plan from 2 Nov 2026 to launch | Planning |
| [docs/milestones/](docs/milestones/README.md) | Milestone plans, slices, execution protocol, progress | Building |
| [docs/THREAT-MODEL.md](docs/THREAT-MODEL.md) | Assets, attackers, threats and controls | Security reviews |
| [docs/DECISIONS.md](docs/DECISIONS.md) | Decision records and open questions | Before changing direction |

## Quick start (local)

```bash
git clone <repo> solida && cd solida
cp .env.example .env
docker compose up -d          # app, postgres, valkey, mailpit
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
npm ci && npm run dev
```

Open `http://localhost:8000/install` to run the setup wizard. It creates the platform owner and sets the brand.

## Glossary

| Term | Meaning |
|---|---|
| Platform owner | The company running the platform. Has full control. |
| Organisation | A union, a council, a branch, or the platform itself. They form a tree. |
| Member | A verified union member using the member app. |
| Partner | A business offering deals. Has one or more brands and locations. |
| Offer | A deal a partner gives members. |
| Redemption | One use of an offer. |
| Group buy | Members pool orders to unlock a lower price. |
| Programme | An application-based benefit, such as a hardship fund or scholarship. |
| Broadcast | One message sent to many people, in the app, by email, or both. |
| Help key | A stable ID on a screen or field that links to help content. |
| Kobo | 1/100 of a naira. All money is stored in kobo. |

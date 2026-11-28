# Product requirements

Status: draft for build. Owner: product. Each requirement has an ID used in branches, commits and tests.

## 1. Problem and goals

Nigerian workers' pay has not kept up with prices. Unions have millions of organised, verified members but few benefits outside the workplace. Businesses want loyal customers with steady incomes. No platform connects them.

| Goal | Launch target (first 6 months after launch) |
|---|---|
| Members verified | 100,000 |
| Monthly active members | 25% of verified |
| Money saved by members | ₦250m total |
| Live partners | 150 (40 or more in essential categories) |
| Unions signed | 3 or more |
| Contribution margin | Break even at month 6 |
| Help requests solved without a person | 40% (help centre deflection) |

## 2. Users

| Persona | Needs |
|---|---|
| **Member** (teacher, nurse, LGA worker; Android, low data; English or a Nigerian language) | Save money on essentials, quickly, without being scammed |
| **Union admin / branch admin** | A benefit that makes membership worth it, easy member approval, proof of value, revenue share, a way to message members |
| **Partner owner** (pharmacy chain, bus company, HMO, food supplier, school supplier) | New customers, easy setup, control over deals and costs, clear numbers, fast help |
| **Partner staff** (cashier, branch manager) | Check a member code in seconds |
| **Platform staff** (admin, partner manager, support advisor, content editor, finance) | Run everything from one place without engineers |
| **Platform owner** | Configure the whole product, see the business, stay compliant |

## 3. Launch scope

In scope at launch: everything in §4 marked **L**. That is every feature we know how to build today (ADR-021). Marked **F** is future: it waits for something we do not have yet, and the reason is in [ROADMAP.md](ROADMAP.md).

Out of scope at launch: lending, insurance underwriting, holding member money beyond credits (see ADR-007), native apps, card-linked offers, partner single sign-on, real-time websockets.

## 4. Requirements

### Platform and configuration (`PLT`, `CFG`)
| ID | Requirement | Phase |
|---|---|---|
| PLT-01 | Web setup wizard on first run: owner account, brand, domains, mail and SMS test. No terminal needed after deploy. | L |
| PLT-02 | Module system: modules can be turned on and off in the admin panel. | L |
| PLT-03 | Five locales (en, pcm, ha, yo, ig). Members pick a language. Every string can be overridden in the admin panel. | L |
| PLT-04 | System health page: queues, failed jobs, scheduler heartbeat, disk, database size, mail and SMS status, last backup. | L |
| PLT-05 | Audit log of every admin, config, money and permission change, with before and after values. | L |
| PLT-06 | Maintenance mode and announcement banner from the admin panel. | L |
| PLT-07 | The brand (name, short name, code prefix, logo, colours, contact details) is set in the admin panel. It can be changed at any time with no code change and no deploy. No brand name exists in code. | L |
| CFG-01 | Settings registry with generated admin forms, scoped platform → union → branch. See CONFIGURATION.md. | L |
| CFG-02 | Theme editor (ink, link and highlighter colours, radius, font, default light or dark) with live preview and contrast check. | L |
| CFG-03 | Site builder: pages from blocks, menus, header, footer, SEO, redirects, forms, news posts. | L |
| CFG-04 | Template editor for email, SMS, WhatsApp and in-app messages, per locale, with preview and test send. | L |
| CFG-05 | Roles and permissions editor. | L |
| CFG-06 | Custom fields on members, partners, offers, organisations and requests. | L |
| CFG-07 | Integrations screen: choose and set up providers (payments, SMS, email, bills, identity checks, storage). Credentials encrypted. | L |
| CFG-08 | Feature flags screen. | L |
| CFG-09 | Categories, tags and taxonomies editor. | L |

**Acceptance (CFG-01):** an owner changes "group buy refund window" in the admin panel; the change applies without deploy, is audited, and can be reverted to any earlier value.

**Acceptance (PLT-07):** an owner changes the brand name in Settings → Brand. On the next request the new name shows in the member app, page titles, the home screen app name, emails, text messages, PDFs and all three panels. Nothing is deployed. The old name appears nowhere except in documents already signed or sent. The admin panel lists what must be changed outside the platform (SMS sender ID, WhatsApp display name, sending domain).

### Organisations and union portal (`ORG`, `UNI`)
| ID | Requirement | Phase |
|---|---|---|
| ORG-01 | Organisation tree: platform → federation (optional) → union → state council → branch. Any depth. | L |
| ORG-02 | Union onboarding: application form, agreement acceptance, admin invitation. | L |
| ORG-03 | Union landing page on the public site (`/u/{slug}`) built with the site builder. | L |
| UNI-01 | Union dashboard: members joined, active, money saved, top categories, revenue share. | L |
| UNI-02 | Approve or reject members who did not match automatically. Bulk actions. | L |
| UNI-03 | Upload member lists (CSV or XLSX) with column mapping and match report. Schedule re-uploads. | L |
| UNI-04 | Choose which offer categories or offers its members see (opt out model by default). | L |
| UNI-05 | Send broadcasts to its own members (may need platform approval, configurable). | L |
| UNI-06 | Promo kit: printable posters and flyers with a branch QR join link, generated as PDF. | L |
| UNI-07 | Revenue share statements, monthly, downloadable. | L |
| UNI-08 | Union services: B2B deals for the union itself (office supplies, venues, printing). | L |

### Members (`MEM`)
| ID | Requirement | Phase |
|---|---|---|
| MEM-01 | Join with phone number and SMS code. WhatsApp code as fallback. | L |
| MEM-02 | Pick union and branch; prove membership by staff or IPPIS number (auto-match to member list) or payslip photo (manual review). | L |
| MEM-03 | Rules decide auto-approve, review or reject (configurable per union). | L |
| MEM-04 | Digital member card with QR, works offline, one tap away on the centre tab with the codes for saved deals. Re-check yearly or on list re-upload (configurable). | L |
| MEM-05 | Family members: a confirmed member can add up to N family members (configurable) with limited access. | L |
| MEM-06 | Home shows money saved this month, the total since joining and the last 6 months. | L |
| MEM-07 | Invite a co-worker with a referral reward (configurable). | L |
| MEM-08 | Notification and privacy settings, download my data, delete my account. | L |
| MEM-09 | Retired members keep access if their union allows. | L |
| MEM-10 | Leave a review of a partner after a redemption (moderated). | L |
| MEM-11 | Security and devices: see where you are signed in, sign out one device or everywhere, optional app PIN, notice on a new device. | L |

**Acceptance (MEM-02):** a member whose staff number and surname match an uploaded list row is approved instantly; a mismatch goes to the union approvals queue; a payslip photo is deleted automatically N days after a decision (setting, default 30). A member the union cannot confirm sees the reason and can try again, send a payslip photo or contact us.

**Acceptance (MEM-05):** a member adds a family member by phone number. The family member signs in with their own phone, can use deals and buy at member prices, and cannot see the member's wallet, history, card or messages. Removing them ends their access at once. The member cannot add more than the limit.

### Offers (`OFR`)
| ID | Requirement | Phase |
|---|---|---|
| OFR-01 | Offer types: in-store code (static or rotating), QR scan by partner, online code, online link, member price purchase (sold in app), referral (lead to partner, e.g. HMO or insurer). | L |
| OFR-02 | Targeting: unions, branches, states, locations, member tags. | L |
| OFR-03 | Limits: per member, per day, total, budget cap, schedule, days and hours. | L |
| OFR-04 | Deals list with category filters, search, near me (by branch or location permission). | L |
| OFR-05 | Save a deal. Saved in-store deals show on the Card tab, ready to open at the till. Alert when a saved partner has a new deal. | L |
| OFR-06 | Rotating codes change every N minutes (setting). Partner checks them in the portal or by API. | L |
| OFR-07 | Featured placement (paid or editorial), configurable slots on Home and Deals. | L |
| OFR-08 | Card-linked offers (automatic discount when paying with a linked card). | F |

### Commerce, bills and wallet (`COM`, `WAL`)
| ID | Requirement | Phase |
|---|---|---|
| COM-01 | Buy airtime and data at member prices for any number. | L |
| COM-02 | Pay electricity (prepaid token shown and sent by SMS) and TV subscriptions. | L |
| COM-03 | Checkout: bank transfer (with its own screen: account number, exact amount, time left), card, USSD, wallet credits. Payment provider is swappable. | L |
| COM-04 | Receipts in app, by email and shareable image for WhatsApp. | L |
| COM-05 | Double-entry ledger for all money movements. Daily reconciliation against providers. | L |
| COM-06 | Pricing rules: platform margin and member discount per product and provider (configurable). | L |
| COM-07 | Failed or stuck purchases auto-retry, then auto-refund, with member messages at each step. | L |
| WAL-01 | Credits wallet: cashback, refunds, referral rewards, promo credit. Spend only, no withdrawals (ADR-007). | L |
| WAL-02 | History with savings per line and filters. | L |

### Group buys (`GRP`)
| ID | Requirement | Phase |
|---|---|---|
| GRP-01 | Admin or union creates a group buy: product, supplier partner, price tiers, target, close date, pickup points and slots. | L |
| GRP-02 | Members join and pay in full or a deposit (configurable). | L |
| GRP-03 | Target met: supplier is notified with a pickup list. Missed: automatic refunds. | L |
| GRP-04 | Pickup pass (QR and code) in the app; check-in by QR at the pickup point (union office). | L |
| GRP-05 | Tiered pricing: price drops as more join. Everyone pays the final price: members who paid more get the difference as wallet credit when the campaign closes. | L |

**Acceptance (GRP-05):** a campaign has tiers at 100, 200 and 400 joined. A member joins at the first price. When the campaign closes at 250 joined, every order is priced at the second tier and the first member's wallet gets the difference, with ledger entries that balance.

### Programmes (`PRG`)
| ID | Requirement | Phase |
|---|---|---|
| PRG-01 | Generic application programmes: hardship fund, scholarship, grant. Form builder, eligibility rules, review steps, decision messages. | L (off by default) |
| PRG-02 | Programme payouts recorded in the ledger, paid by bank transfer through the payment provider, with a second approver. | L (off by default) |

### Partners (`PTR`)
Full detail in [PARTNERS.md](PARTNERS.md). Summary:
| ID | Requirement | Phase |
|---|---|---|
| PTR-01 | Self-serve application with save and resume | L |
| PTR-02 | Requirements builder: owners set what each partner type must provide | L |
| PTR-03 | Business checks (CAC, TIN, bank account name match) through identity check providers | L |
| PTR-04 | Brands, locations, opening hours, bulk location import | L |
| PTR-05 | Offer builder with live member preview and guardrails | L |
| PTR-06 | Agreements: versioned terms, click-to-sign with audit trail | L |
| PTR-07 | Review queue with checklists, SLAs and change requests | L |
| PTR-08 | Staff accounts and roles, redemption screen for cashiers | L |
| PTR-09 | Partner dashboard: views, saves, redemptions, revenue, member feedback | L |
| PTR-10 | Account health score with reasons and appeals | L |
| PTR-11 | Billing: commission invoices, statements, payouts for in-app sales | L |
| PTR-12 | Partner API and webhooks | L |
| PTR-13 | Assisted onboarding: staff can set up on behalf and hand over | L |
| PTR-14 | Offboarding and data export | L |

### Messaging (`MSG`)
Detail in [MESSAGING.md](MESSAGING.md).
| ID | Requirement | Phase |
|---|---|---|
| MSG-01 | In-app inbox for members, partners and union admins | L |
| MSG-02 | Conversations (two-way threads) between members/partners/unions and the platform | L |
| MSG-03 | Broadcasts: audience builder, channels in-app, email or both, schedule, preview, test send, approval | L |
| MSG-04 | Notification preferences by category. Transactional messages cannot be turned off. | L |
| MSG-05 | Delivery tracking: sent, delivered, opened, clicked, failed, bounced | L |
| MSG-06 | Extra channels as drivers: SMS, WhatsApp, web push | L (off by default) |
| MSG-07 | WhatsApp chat flows: airtime, data, deals, group buys, help | L |
| MSG-08 | USSD menu on the same flows: airtime, data, wallet balance, member ID, help | L (off by default) |

### Support (`SUP`, `KB`, `HLP`)
Detail in [SUPPORT.md](SUPPORT.md).
| ID | Requirement | Phase |
|---|---|---|
| KB-01 | Help centre with audiences: public, members, partners, union admins, staff only | L |
| KB-02 | Article editor with drafts, review, versions, translations, related articles, feedback | L |
| SUP-01 | Contact form with article suggestions before sending | L |
| SUP-02 | Helpdesk: queues, assignment rules, SLAs, saved replies, internal notes, merge, tags | L |
| SUP-03 | Channels: in-app, email in, WhatsApp | L |
| SUP-04 | Satisfaction rating after solve | L |
| SUP-05 | Complaint about a partner links to partner health | L |
| HLP-01 | Help keys on screens and fields; owners attach tips, articles and guided tours without code | L |

### Analytics (`ANL`)
| ID | Requirement | Phase |
|---|---|---|
| ANL-01 | First-party event tracking. No third-party trackers by default. | L |
| ANL-02 | Dashboards for owner, unions, partners. Daily roll-ups. CSV export. | L |
| ANL-03 | Funnel reports: join → verified → first purchase; partner apply → live. | L |

### API (`API`)
| ID | Requirement | Phase |
|---|---|---|
| API-01 | Partner REST API (versioned), token scopes, rate limits, idempotency | L |
| API-02 | Signed webhooks with retries and a delivery log | L |
| API-03 | API docs page generated from route definitions | L |

## 5. Beating the market

| Capability | Union Savings (Canada) | Union Plus (US) | This platform |
|---|---|---|---|
| Free for unions and members | Yes | Yes | Yes |
| Discount codes and coupons | Yes | Yes | Yes, plus rotating codes that cannot be shared |
| Unions choose which offers | Yes | Partly | Yes, by category or single offer |
| Promo materials | Order by email | Some | Generated instantly per branch, with QR |
| Union services (B2B) | Yes | No | Yes |
| Hardship help, scholarships | No | Yes | Yes, configurable programmes |
| Financial products | Some | Credit card, mortgage, insurance | Referral deals at launch, licensed partners later |
| Everyday essentials (airtime, bills) | No | No | Yes, in app |
| Group buying | No | No | Yes |
| WhatsApp and USSD | No | No | Yes |
| Family members | No | Partly | Yes |
| Local languages | English, French | English | 5 Nigerian languages |
| Union dashboard and revenue share | Limited | No self-serve | Yes, live |
| Partner self-serve onboarding | Contact form | Contact form | Full self-serve with checks |
| Help centre and in-context help | FAQ page | FAQ page | Yes |
| Member advocacy against bad partners | No | Yes | Yes, linked to partner health |

## 6. Non-functional requirements

| Area | Requirement |
|---|---|
| Performance | DESIGN.md §12 budgets |
| Availability | 99.5% monthly. Planned work announced 24 hours ahead. |
| Scale (single VPS) | 250k members, 50 requests per second peak, 2 million messages per month |
| Recovery | At most 15 minutes of data loss (WAL archiving, built in M10), restore within 4 hours. |
| Privacy | NDPA 2023 and GAID 2025. See SECURITY.md. |
| Accessibility | WCAG 2.2 AA |
| Browser support | Last 2 versions of Chrome, Samsung Internet, Opera, Firefox, Safari. Basic use in Opera Mini. |

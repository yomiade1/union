# Help centre, helpdesk and in-context help

Three parts that share one content store: the **help centre** (articles), the **helpdesk** (requests answered by people), and **in-context help** (tips, tours and help links on screens). Requirements `KB-*`, `SUP-*`, `HLP-*`.

## 1. Audiences

Every article, guide, queue and saved reply has an audience. Access is checked by policy.

| Audience | Who sees it | Where |
|---|---|---|
| Public | Everyone | Public help centre (`/help`), indexed by search engines |
| Members | Signed-in members | Member app Help, plus public if also marked public |
| Partners | Partner users (optionally by role) | Partner portal Help |
| Unions | Union and branch admins | Union portal Help |
| Staff | Platform staff (optionally by role) | Admin Help: internal processes, playbooks, policies |

An article can have more than one audience. Staff articles are never visible outside the admin panel.

## 2. Help centre

### Content
- Categories (nested, per audience) with icons.
- Articles: title, summary (shown in search results and tips), body (rich text with callouts, steps, images, tables), related articles, help keys, tags.
- Translations per locale, with fallback to English and a "Not yet in your language" note.
- Workflow: draft → in review → published → archived. Reviewers are set per category. Scheduled publishing.
- Revisions with compare and restore.
- Review dates: each article has an owner and a "check by" date (default 6 months). Overdue articles are listed for their owners.
- Reusable snippets (for example, "how refunds work") inserted into many articles, edited once.

### Reading
- Search: Postgres full-text across title, summary and body, ranked, with typo-tolerant matching on titles. Searches with no results are logged for content gaps.
- "Did this help?" Yes or no, with an optional comment on "no". Low-rated articles are flagged.
- Each article ends with "Still need help? Contact us", which carries the article ID into the request.
- Public articles: clean URLs, structured data for FAQ pages, cached as static HTML.
- Member app: articles load fast with no images unless needed, and the most-read articles are cached offline.

## 3. Helpdesk

### Getting help (requester side)
1. **Contact us** form: pick a topic (owners set topics per audience), type the question. As they type, matching articles appear ("These might answer your question"). Deflections are counted.
2. Related item picker: an order, redemption, deal, partner or group buy. This links the request and gives advisors context.
3. Confirmation with the expected reply time from the SLA ("We usually reply within 4 working hours").
4. **My requests**: list and thread view. Replies by in-app message and, if the requester chooses, email or WhatsApp.

### Channels in
| Channel | How |
|---|---|
| In-app (member app, partner and union portals) | Contact form, replies in thread |
| Email | Inbound email through the email driver's inbound webhook (or IMAP polling as a fallback). Replies thread by a token in the reply-to address. |
| WhatsApp | "Talk to a person" in the WhatsApp flow opens a request. Advisor replies are sent as WhatsApp messages within the 24-hour window, or by template after it. |
| Public form | Guests (for example, would-be partners) can open a request with email and phone. |
| Staff | Advisors can open a request for a caller (phone support). |

### Working requests (advisor side, admin panel)
- **Views:** My requests, Unassigned, Due soon, Breached, By queue, Waiting on partner, and saved custom views.
- **Request screen:** thread, requester profile (member status, union, recent orders and redemptions), linked items, previous requests, internal notes, tags, priority, type, status, assignee, SLA timers.
- **Saved replies** with variables, per locale, searchable by shortcut (`/refund`).
- **Article insert:** search the help centre and insert a link or summary.
- **Collision warning:** shows when another advisor is viewing or typing.
- **Merge** duplicate requests. **Split** a thread into a new request.
- **Escalate to partner:** a "waiting on partner" state that opens a linked conversation with the partner, with its own timer. Partner replies appear in the request.
- **Bulk actions:** assign, tag, close, with confirmation.
- **Impersonate** (view as the member) only with permission, reason recorded, banner shown, read-only by default.

### Routing and SLAs
- Queues per audience or topic (Members, Partners, Unions, Payments, Verification).
- Routing: round robin, least busy, or manual. Skills by language (an advisor who speaks Hausa gets Hausa requests first).
- SLA policies by conditions (audience, topic, priority, partner tier): first response and resolution targets, in business hours with Nigerian public holidays (editable list).
- Timers pause on "waiting on requester". Warnings at 75% of the target. Breaches are shown on the dashboard and can trigger automation.

### Automation rules
Trigger, conditions, actions (CONFIGURATION.md §7).
- Triggers: request created, updated, message received, SLA warning, SLA breached, no reply for N hours.
- Actions: assign, set queue, set priority, add tag, send saved reply, notify, close, escalate to partner, link to partner health.
- Example: "When a request of type `complaint_partner` is solved with outcome `upheld`, add a partner health event."
- Example: "When waiting on requester for 72 hours, send a reminder; after 7 days, close."

### Satisfaction
After a request is solved, the requester is asked "How did we do?" (1 to 5, optional comment) in the thread and, if enabled, by email. Results by advisor, queue and topic.

### Reports
First response time, resolution time, SLA hit rate, volume by topic and channel, backlog, satisfaction, deflection rate, top search terms with no results, articles that lead to the most requests.

## 4. In-context help

### Help keys
Every screen and important field has a stable help key, written into the markup:

```blade
<section data-help="offers.builder.discount"> … </section>
<x-ui.field name="discount" help="offers.builder.discount" />
```

- Keys follow `module.screen.part`. They are listed in the manifest and gathered by `php artisan help:keys` (and on the admin Help keys page) with the screen they appear on and whether any content is attached.
- Keys are stable. Renaming one needs a mapping so attached content follows.

### What owners attach to a key (no code)
| Type | Shows as |
|---|---|
| Article link | "?" icon next to the field or section; opens the article summary in a sheet with "Read more" |
| Tip | Short text (under 200 characters) in a popover |
| Tour | A sequence of steps, each anchored to a help key, with Next, Back and Skip |
| Banner | A message at the top of a screen (for example, a change notice) |
| Checklist | A "get started" list (used for partner and union onboarding) |
| Empty-state help | Replaces the default empty-state text with tailored guidance |

Each guide has: audience, conditions (role, locale, partner type, union, first visit, feature flag, date range), priority, and frequency (once, until dismissed, always).

### Rules for guides
- At most one tour or banner at a time per screen. Tours never start on their own during a payment or a form submission.
- All guides are dismissible and can be found again under Help → Guides.
- Progress is stored per user (`guide_progress`).
- Tours are keyboard accessible, trap focus in the current step, and are announced to screen readers.
- The tour component is plain Alpine, under 3 KB. No third-party tour library.

### Help panel
Every surface has a Help button that opens a side panel (desktop) or sheet (mobile) showing:
1. Articles attached to help keys on the current screen.
2. A search box scoped to the user's audience.
3. "Contact us", pre-filled with the current screen.

## 5. Permissions (examples)

`knowledge.article.view_staff`, `knowledge.article.edit`, `knowledge.article.publish`, `knowledge.guide.manage`, `support.request.view`, `support.request.reply`, `support.request.assign`, `support.request.view_all_queues`, `support.settings.manage`, `support.impersonate`.

## 6. Acceptance checks

| ID | Check |
|---|---|
| KB-01 | A partner-only article is not reachable by a member, by URL or by search. |
| KB-02 | A Hausa member sees the Hausa version; if missing, the English version with a note. |
| SUP-01 | Typing "refund" in Contact us shows the refunds article before sending; if the member closes the form after reading it, a deflection is recorded. |
| SUP-02 | An SLA timer pauses while waiting on the requester and resumes on their reply. |
| SUP-03 | An email reply to a request notification lands in the same thread. |
| SUP-05 | An upheld partner complaint lowers that partner's health score with a visible reason. |
| HLP-01 | An owner attaches a 3-step tour to the offer builder from the admin panel, and partners see it on their next visit, with no deploy. |

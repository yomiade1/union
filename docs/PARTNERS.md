# Partner onboarding and partner portal

Enterprise-grade, self-serve partner onboarding, included at launch. Requirements `PTR-01` to `PTR-14`.

## 1. Goals

| Measure | Target |
|---|---|
| Time from "Apply" to submitted (standard partner) | Median under 30 minutes, can be split over several visits |
| Time from submitted to live | Median under 2 working days. 90% within the SLA. |
| Applications completed after starting | Over 60% |
| Partners live after 90 days | Over 85% still active |
| Partner satisfaction with onboarding | 4.5 out of 5 or higher |
| Deals not honoured (member reports) | Under 1% of redemptions |

## 2. What we take from the best, and what we avoid

| Platform | Best at | Weakness | We take | We avoid |
|---|---|---|---|---|
| Shopify | Fast sign-up, setup checklist on the home screen, sensible defaults, friendly language | Costs pile up through add-ons | The setup checklist, defaults that work on day one | Paid add-ons for basics |
| Amazon Seller Central | Strong business checks, account health dashboard, clear performance numbers | Opaque suspensions, cluttered UI, slow and scripted help | Account health with live metrics | Surprise suspensions, unexplained decisions, maze-like menus |
| Stripe Connect onboarding | Progressive questions, save and resume, a clear list of what is still needed and by when | Little room for human judgement | The requirements list with due dates and reasons | Rejecting good businesses on automated checks alone |
| Paystack / Flutterwave business onboarding | Local checks: CAC, TIN, bank account name match | Document re-uploads, unclear status | Instant local checks with auto-fill | Asking for the same document twice |
| Airbnb hosting | Step-by-step listing builder with live preview and quality tips | Long flows | Live preview and inline tips in the offer builder | Forcing every step in a fixed order |
| Uber Eats / Glovo merchant | Menu and location setup, simple order tablet | High commission, little control | Simple cashier screen, multi-location setup | Locking partners into costly terms |
| Groupon merchant | Reach and volume | Deep discounts that hurt partner margins and bring one-time bargain hunters | Reach | Pushing unsustainable discounts. We show cost estimates and coach on fair, repeatable deals. |
| Google Business Profile | Location details, hours, holiday hours | Weak human support | Location hours and holiday hours model | No way to reach a person |
| Square | Simple staff roles and permissions per location | | Staff roles per location | |

## 3. Principles

1. **Ask only what is needed, when it is needed.** Apply in under 3 minutes. Ask for a bank account only if the partner will receive payouts.
2. **Check, don't ask.** Look things up (CAC, bank account name) and fill in for the partner. Upload documents only when a lookup fails.
3. **Always show what's left and why.** One checklist, plain reasons, time estimates, due dates.
4. **Save everything, always.** Every field saves on change. Partners can leave and come back from any device.
5. **No surprises.** Every decision comes with a reason and a way to fix or appeal. Warnings before actions.
6. **People when it matters.** Every screen has help. Larger partners get a named account manager.
7. **Fair deals win.** Help partners design deals they can sustain. Show the cost before they publish.
8. **Protect members.** A live deal cannot be made worse until its current period ends.

## 4. Partner types and tiers

Partner types and tiers are taxonomies (owners can add more). Each maps to a requirement set (§10).

| Type | Example | Extra requirements |
|---|---|---|
| Local business | One pharmacy, one restaurant | Basic set |
| Chain | Pharmacy chain, supermarket | Bulk locations, location managers |
| National brand | Telco, bank, bus company | Account manager, API access, two-person approval |
| Online only | E-commerce store | Website check, online codes or links |
| Regulated | HMO, insurer, lender, school | Licence upload and check (for example NHIA, NAICOM, CBN or state ministry), compliance contact |
| Group buy supplier | Rice or oil wholesaler | Supply capacity, delivery terms, bank account required |

| Tier | Effect |
|---|---|
| Standard | Self-serve, reviewed by the partner team |
| Trusted | Earned after 90 days with health above 80. Offer changes can auto-approve. |
| Strategic | Named account manager, custom commission, priority help |

## 5. The journey

### Stage 0: Discover
A "For partners" page built in the site builder, with:
- A reach estimator: pick a category and state, see rounded verified member counts from live data (for example "about 12,000 members in Lagos").
- How it works, costs in plain numbers, real partner stories (consented), and an "Apply" button.

### Stage 1: Apply (under 3 minutes)
Fields: business name, partner type, main category, state, number of locations, contact name, phone, email, password (or phone code).
On submit:
- Duplicate check (phone, email, business name similarity, later CAC number). If it looks like an existing partner, offer "Join your team's account" (request access from the owner) instead of creating a duplicate.
- Restricted category screen (owner-configured list, for example betting, unlicensed lending, alcohol promotions). Ineligible applicants see why, kindly.
- Account created. Email and phone confirmed by code. Lands on the setup checklist.

As built (M4 S4.05–S4.07 and the M4 close review): one form at `/partners/apply` (works without JavaScript; a pharmacy applied by keyboard at 360 px in the S4.25 smoke). A restricted category (`partners.apply.restricted_categories`) goes to "We cannot list this kind of business" and stores nothing. The duplicate check runs on the trading name (similarity, `partners.duplicates.min_similarity`), the CAC number when given and the contact phone, but a phone matches only when that partner has confirmed it, and a match by phone alone is shown without a name or state ("This phone is already linked to a business on :brand. We'll ask its owner."). "Join your team's account" sends the owners a request they answer in Team requests (choosing the role); "This is a different business" carries on and flags the partner (`duplicate_phone`, `duplicate_name` or `duplicate_cac`) for the reviewer. An email that already has an account gets the same "Check your email and phone" page as a new one, nothing is made, and the address is emailed instead. The new account then confirms its email and the contact phone by code, sets up the authenticator app and lands on the checklist; the name and restricted-word checks run again whenever the trading or legal name changes later.

### Stage 2: Setup checklist (partner home until live)
A Shopify-style checklist, grouped, with progress. Each task shows: what it is, why we need it, about how long it takes, and whether it blocks going live.

| Group | Tasks (example, standard set) |
|---|---|
| Your business | Business details (auto-filled from CAC lookup) · Business owner or director · Tax number |
| Proof | CAC check passes, or CAC certificate upload · Licence (regulated types only) |
| Getting paid | Bank account with name match (only if selling in app, group buy supplier, or receiving payouts) |
| Brand and locations | Logo and description · Locations and opening hours (one, many, or CSV import) |
| Your first deal | Offer builder (Stage 3) |
| Your team | Invite staff (optional, not blocking) |
| Agreement | Partner agreement (Stage 4) |

Tasks can be done in any order. "Send for review" becomes available once every blocking task is complete. Partners can also send a single task for early review (useful for a licence that may take time).

**Business checks.** Using an identity check driver (INTEGRATIONS.md §6):
- CAC: enter RC or BN number → legal name, registration date, address, and directors filled in. Partner confirms or corrects (corrections flag for review).
- TIN: checked against the legal name.
- Bank account: account name resolved through the payment provider and matched to the legal or trading name (fuzzy match, score shown to reviewers).
- Director ID (NIN) check: only for tiers or types that require it.
- If a check service is down or fails, the task switches to document upload with a note: "We could not check this automatically. Upload your certificate and we'll check it by hand."

As built (M4 S4.16): check tasks (`RequirementType::Check`, handler `CheckTask`) open at `/partner/{ulid}/tasks/{key}` and render by `rules.check`. **CAC** (`LookUpCac`): radios Company (RC) / Business name (BN) / Incorporated trustees (IT) and the number ("As on your CAC certificate, for example RC 1234567."); the number is normalised with `CacNumber` and saved on the partner (`cac_no`, `cac_type`), then checked. Found: legal name, registration date, address and directors (only people with `partners.business.manage` can open the page) with "This is right" and "Something is wrong" (legal name, address and registration date, prefilled). `ConfirmCacLookup` saves them, sets the first director as owner when no owner is given, passes the task when the requirement auto-passes and nothing was corrected (else sends it), and flags for review: `cac_corrected`, `new_business` (registered within `partners.flags.new_business_months`, default 6) and `duplicate_cac` (another partner, not offboarded, with the number). **Tax number** (`CheckTaxNumber`): needs the legal name first ("Add your legal name first." with a link to Business details); 8 to 14 digits, saved encrypted with its keyed hash and shown masked (`1234•••01`); the name on the answer is scored against the legal and trading names: at or above `partners.checks.name_pass` passes (auto-pass) or is sent, from `partners.checks.name_review` it is sent with `name_mismatch`, below it fails with "The name on this tax number does not match your business name. Check the number, or upload your tax certificate." The page says "Name matches", "Name is close: we'll check it" or "Name does not match". **NIN** (`CheckIdentityNumber`, only where a set asks): 11 digits, checked once and never kept. **Not found**: "We could not find :number. Check the number and try again, or upload your certificate." with the form again. **Unavailable** (service down, not set up, daily cap): `SwitchToUpload` sets `fallback` and the note at once and the page shows the upload form with the requirement's `fallback_formats` and `fallback_max_mb`; "Upload your certificate instead" does the same by choice. A fallback upload sends the task for a person to check (M5); a later lookup that finds the number clears the fallback. Every new lookup puts the task back to do until it is confirmed or scored. Audits hold the check ulid, `corrected`, `score` and `tax_number_set` only; never the CAC number in full, the tax number or director names.

### Stage 3: Offer builder
A split screen: form on the left, live member preview on the right (deal card, deal details, coupon), switching between phone and list views.
- Start from a template for the category ("15% off all medicines", "₦500 off intercity tickets").
- Choose the type and redemption method (§6).
- Discount, minimum spend, maximum discount, exclusions, terms. Inline guardrails: below minimum discount, unclear terms (too long, all caps, "terms apply" with no terms), missing exclusions for regulated goods.
- **Cost estimator:** "If 200 members use this deal each month with an average spend of ₦8,000, it will cost you about ₦240,000 in discounts plus ₦X in fees. Members like these spend about ₦Y with you." Uses category averages from real data once available.
- Locations, schedule, days and hours, per member and total limits, budget cap (deal pauses when reached, with a warning at 80%).
- Union targeting: all partner unions by default; choose specific unions, states or branches.
- Images: upload, auto-crop to 16:9 and 1:1, checked for size.
- Save as draft, send for review, or schedule.

As built (M5 S5.12): Deals in the partner portal (`/partner/{ulid}/deals`, `offers.deals.manage`): the list (status, dates, uses this month, budget used; filter by status; pause, resume, end, copy) and **Create a deal** from a template ("15% off all medicines", "₦500 off intercity tickets", "10% off foodstuff over ₦5,000", "20% off school books and uniforms", or a deal of your own). The builder saves every input when the person leaves it: basics, type and saving (member price shown as "Available when in-app sales start"), terms and what is not included (other languages folded away), shops, dates and days in Lagos time, limits, unions, branches and states, and the cost estimate; guardrail errors and warnings show beside the form and **Send for review** stays off while errors remain. A partner that is not live yet holds a sent deal with its application, and the blocking "Your first deal" task (`first_deal`, Standard and Group buy suppliers) passes once a deal is sent; sending the application also sends every draft that passes the guardrails.

### Stage 4: Agreement
- A plain-language summary first (what you agree to, what we agree to, fees, how to leave), then the full terms (expandable).
- Partner types its full name and ticks a box. We record version, time, IP, user and the summary shown. A PDF copy is emailed.
- New versions: partners are told 30 days ahead (setting), see a "what changed" summary, and sign in the portal. Signing can be required to keep deals live after the effective date.

### Stage 5: Review
**Partner view:** status card with the SLA clock ("We'll review this by Thursday 5 Nov"), what reviewers are checking, and "Ask a question" (opens a conversation).

**Reviewer workspace (admin):**
- One screen: partner details, check results with scores, documents viewer, risk flags (duplicate signals, name mismatch, restricted keywords, new business under 6 months), offer preview, history.
- Configurable checklist per requirement set. Each item: pass, fail, note.
- Decisions:
  - **Approve:** partner and first deals go live (or at their scheduled time).
  - **Request changes:** pick the exact fields or tasks and write a note on each. The partner sees only those items, highlighted, with the note. Everything else stays approved.
  - **Reject:** reason code plus message. The partner can re-apply after N days (setting). Never a silent rejection.
- Two-person approval for national brands, regulated types and high-risk flags (setting).
- Queue: sorted by SLA due time, filters by type, state, reviewer, flags. Assignment rules like the helpdesk (round robin or manual).

As built (M5 S5.01–S5.03, ADR-046): each send for review opens a review round (`partner_reviews`: round number, due time, reviewer, checklist answers, decision); a new round keeps the passes of the last round that asked for changes. Review checklists are items per requirement set (Admin → Partners → Requirements → a set → Review checklist), merged by key like requirements. Admin → Partners → Reviews (`/admin/partners/reviews`, permission `partners.applications.review`) lists open rounds sorted by due time: business, type, state, round, reviewer ("Not assigned"), flags (count, labels on hover), due ("Due in 3 hours", or a red "Overdue by 1 day"), sent; native filters above the table for type, state, reviewer (me, nobody, a person), any high-risk flag (duplicate CAC, restricted words, CAC corrected, checks found nothing) and overdue; a search by business name that never goes into the address bar; the nav badge counts rounds overdue or due today. New rounds go to reviewers in turn (`partners.review.assignment` `round_robin`: the reviewer whose last assignment is oldest) or wait (`manual`); "Take the next one" starts the earliest-due unassigned round and moves the partner to In review; staff with `partners.reviews.assign` use Assign on a row. Every 15 minutes `RemindDueReviews` tells a reviewer once when their round is due within `partners.review.warn_hours` (4) and tells the staff who assign reviews once when a round goes overdue.

The reviewer workspace (S5.04, `/admin/partners/reviews/{round}`, opened from a row): the round (status, number, due badge, reviewer), details (tax number masked), flags with their detail in words, checks with scores (answers only for `partners.checks.view`), every task with its status, note and document link, with **Pass** and **Needs a fix** (a note the partner sees) on tasks waiting for a person (`DecideTask`; a bank account in review becomes confirmed or failed with its task), the bank account (bank, last 4, name match, letter link), agreement signatures, first deals (filled by Offers in S5.13; "No deals yet." until then), the review checklist (Pass or Fail per item with a note, saved on change; a fail needs a note of 5–500 characters; the first answer moves the partner to In review) and history (earlier rounds, and the partner's audit actions by date only). Only the assigned reviewer, or someone with `partners.reviews.assign`, works on an assigned round; on an unassigned round the first person to answer takes it.

Decisions (S5.05): **Approve** in the workspace needs `partners.reviews.decide`, every checklist item passed, every needed task passed or waived and the partner agreement in force signed (each refusal says which); the partner goes live (`went_live_at`), the round is decided and `PartnerWentLive` fires; the contact email and owners get "You're live on :brand". When the two-person rule applies (settings `partners.review.two_person_types`, `_tiers`, `_flags`) the first approval is saved and the other deciders are told; a different person must approve. **Reject** needs a reason (`RejectReason`) and a message of 20–2000 characters; the partner becomes Not accepted with `reapply_after` = today + `partners.review.reapply_days` (30) and is told the reason, the message and the date. The partner home shows "We'll review this by …" with "What we check" (the round's checklist labels) and "Ask a question" while in review; after a rejection the reason, the message and "You can start again on …" or **Start again** (people with `partners.business.manage`), which puts the same record back to draft with its tasks as they were.

Request changes (S5.06): the workspace's **Request changes** (`partners.reviews.decide`) lists every task of the partner and every business field one of its tasks holds; each ticked item needs a note of 5–500 characters (1–30 items, an optional message). The round is decided `changes_requested`, the partner becomes Changes requested, and only the named tasks (and the tasks holding the named fields) go to Needs changes with the notes; every other task keeps its status and decision date. Each item is a `review_requests` row. The partner home shows "We need a few changes before you can go live" with each item and its note; those tasks come first in their group with "Needs a change", and a field task shows the note above the field. A task request closes when the task is done again; a field request when the field is saved (the CAC and tax numbers: when their check task is done again). "Send for review" is refused with "Change the highlighted items first." while any request is open; sending again opens the next round with the earlier checklist passes carried and gives it to the same reviewer while they can still review. The email ("We need a few changes before you can go live") names the items, never the notes.

### Stage 6: Go live
- "You're live" screen and email with a launch kit:
  - A 5-minute staff guide (help centre article and optional short quiz).
  - Printable counter sticker and poster with a QR code: "Union members save here".
  - Cashier quick guide for checking codes.
- Account manager (strategic tier) gets a first-week check-in task.
- Partner appears in the deals list, partner directory and relevant union pages.

As built (S5.05): a live partner's home shows "You're live! Members can now see your deals." with three next steps (print your counter sticker, show your cashiers how to check codes, add your next deal) until the dashboard arrives in M7; the launch kit PDFs follow in S5.30.

### Stage 7: Operate and grow
The partner home switches from checklist to dashboard (§8).

## 6. Redemption methods

| Method | How it works | Best for |
|---|---|---|
| Rotating code | Member shows a code that changes every N minutes (TOTP from a secret tied to member and offer). Cashier types it in the portal or scans the QR. Valid for current and previous window. | Most in-store deals |
| QR scan | Cashier scans the member's QR with the portal (camera through the browser `BarcodeDetector`, typed code fallback) | Busy tills |
| Static code | Same code for everyone, member shows member card. Lower security, allowed only for low-value deals (setting). | Small businesses without a phone at the till |
| Unique online codes | Partner uploads a pool of codes, or generates them by API. Each member gets one. | E-commerce |
| Tracked link | Member taps through. Partner confirms orders by API, webhook or monthly upload. | E-commerce, referrals |
| Member price (in-app) | Member pays in the app. Partner fulfils (voucher, ticket, service) and confirms. Platform settles to partner minus commission. | Tickets, vouchers, HMO plans |
| Referral | Member asks to be contacted (with explicit consent to share name and phone). Partner records the outcome. | HMOs, insurers, lenders, schools |
| POS or API | Partner's own system checks codes through the API | National brands |

**Cashier screen (partner portal, "Check a code"):** one big input, numeric keypad, camera button, location picker remembered per device. Result in one second: green "Code accepted. Give 15% off." with the member's first name and card last 4 digits, or red with the reason and what to do. Optional bill amount field (gives better data and enables spend-based limits). Works on a basic Android phone with a slow connection. If offline, the cashier can note the code and confirm within the code's grace period.

## 7. Data sharing with partners

- Partners never see member phone numbers or emails unless the member opts in (referral deals, or "share my contact with this partner").
- Redemption lists show first name, card number last 4 digits, time, location and amount.
- Reviews show first name only. A partner can reply once to each review. Replies are moderated like reviews.
- Insights are aggregated with a minimum group size of 20 (no small-group breakdowns that could identify people).

## 8. Partner portal

| Section | Contents |
|---|---|
| Home | Checklist (before live), then: this month's redemptions, member spend (where captured), views, saves, health score, tasks, messages |
| Deals | List, builder, duplicate, schedule, pause, performance per deal, version history |
| Check a code | Cashier screen |
| Redemptions | Filterable list, export, reverse a redemption (with reason) |
| Locations | List, map, hours, holiday hours, bulk import and export |
| Group buys | (Suppliers) campaigns, quantities, pickup lists, fulfilment confirmation |
| Insights | Trends, top locations, repeat members, union and state breakdown (aggregated) |
| Reviews | What members said after using a deal (first name only), average rating, reply to a review |
| Union services | (If offered) deals aimed at unions themselves, enquiries from unions |
| Health | Score, what affects it, how to improve, appeals |
| Billing | Invoices, statements, payouts, payment methods, commission plan |
| Team | Staff, roles, location access, sign-in activity |
| Business | Profile, documents and their expiry, agreements, bank account |
| Developers | API keys, scopes, webhooks, delivery log, API docs (visible to owner and developer roles) |
| Messages | Inbox and conversations with the platform |
| Help | Partner help centre, contact us, my requests |

As built (M4 S4.19), Locations: the list shows name, brand ("All brands" when none), state, address, today's hours ("Open today 8am to 8pm" or "Closed today", holiday hours included) and status, with state, brand and status filters as native selects above the table and a name search kept out of the address bar; 25 a page. A location has a name (2 to 150), an optional brand of the partner's own, an address (5 to 300), a state, an optional LGA (up to 80), an optional Nigerian phone and optional typed coordinates (both or neither, inside Nigeria: latitude 4 to 14, longitude 2.5 to 15; the map arrives in M10). Weekly hours allow **one opening span per day** in 24-hour time, closing after opening on the same day (**no overnight spans**); "Copy Monday to Tuesday–Friday" fills the weekdays. Holiday hours (edit page) are dated entries, closed all day or with other hours, from today to a year ahead, one per date, at most 60; they win over the weekly hours on that date. The same name and address as another open location of the partner is refused, and a partner has at most `partners.locations.max` open locations (5000). "Mark as closed" hides a location from members; it no longer counts for the task. Adding and changing locations is allowed while the application is editable and is instant after going live (§11); it is refused while in review. The "Locations and opening hours" task passes when the partner has at least `rules.min` open locations and each opens on at least one day. Audit `partners.location.saved`, `.closed`, `.holiday_saved`.

Partner roles (editable): Owner, Manager (all but billing and team), Finance (billing only), Cashier (check codes and own redemptions only), Developer (Developers section only).

As built (M4): the portal has Home (the checklist with "Send for review" and, once sent, the review date), the task pages (`/partner/{ulid}/tasks/{key}`), Brands, Locations (with import and CSV export), Team requests, and a Business group with Documents, Bank account and Agreement. Roles as seeded: Partner owner (all seven partner permissions), Business manager (portal, business, brands, locations), Partner finance (portal, bank), Cashier and Developer (portal only until M5 and M7). A Cashier sees Home and the agreement (read only: no signing form, no copy) and gets 403 on the task, documents, brands, locations, bank and team pages. M5 adds Deals, Check a code, Redemptions and the review results; Insights, Health, Billing, Team management and Developers follow in M7 to M10.

Team as built (M5 S5.08, PTR-08): Team (`/partner/{ulid}/team`, `partners.team.manage`) lists everyone on the business: name, masked email, role, shops ("All shops", or up to three names then "+ n more"), status (Active, Invited until they set up the account, Removed) and last sign-in; Team requests is a tab of it (its badge moved to Team). **Invite someone** takes a name, email, role and either "Works at all shops" or a list of the business's open shops; **Change** sets role and shops; **Remove** asks "Remove :name? They can no longer sign in to :business." and ends their access at the next request (their shop list is kept for history). Nobody changes their own role or removes themselves, a business always keeps one active Partner owner, and only a role whose every permission the person holds can be given. Someone becoming an owner (by invite or change, by a partner person) emails the other owners and the contact email ("Security: :name is now an owner of :business"). At most `partners.team.max` (200) active people. The Standard set gains the optional "Invite your staff" task (`invite_staff`, type `team`), passed while a second person is active. `LocationAccess::locationsFor($user, $partner)` gives the open shops a person works at (one query per request), for the cashier screen (S5.16). Cashier sign-in by phone (S5.09): on the Team page, people whose role can only check codes get **Phone** (set or clear the phone for code sign-in), and Invite someone takes a phone instead of an email for such a role (an account with no email; the text says where to sign in and holds no code). The partner sign-in page links to "Sign in with your phone (cashiers)"; see SECURITY §1.

## 9. Account health

A score from 0 to 100, recalculated daily and on events.

| Signal | Example weight |
|---|---|
| Member reports "deal not honoured" (confirmed after review) | −10 each, fades after 90 days |
| Complaint upheld | −5 |
| Average reply time to member or platform messages | −0 to −10 |
| Expired documents or licence | −15 until fixed |
| Overdue invoice | −10 after 14 days |
| Offer accuracy (wrong hours, closed location reports) | −3 each |
| Published member review of 4 or 5 | +1, capped |
| Published member review of 1 or 2 | −1, capped; never more than a confirmed "deal not honoured" report |

Weights, fade times and bands are settings. Default bands: Good 80+, Fair 60–79, At risk 40–59, Paused below 40.

Rules:
- Every point change shows the reason, the source and how to fix it.
- At "At risk", the partner gets a warning and 14 days (setting) to fix things before anything is paused.
- Pausing affects deals only, never access to the portal, invoices or data.
- Immediate suspension only for fraud, legal or safety reasons, always with a written reason and an appeal path.
- Appeals go to a different reviewer than the one who made the decision.

## 10. Requirements builder (owner configuration)

Admin → Partners → Requirements.
- **Requirement sets** apply by partner type, tier, category and state. A partner can match several; their requirements merge.
- **Requirement types:** field, document (with allowed formats and size), automated check (driver and type), agreement, bank account, training (article plus optional quiz), custom question.
- Options per requirement: blocking or not, expires (with reminder schedule), who can waive, review needed or auto-pass on check success, help article.
- Versioned. Changing a set applies to new partners immediately and to existing live partners only after a grace period with notice.
- **Review checklists** and **change rules** (which fields trigger re-review) are configured here too.

As built (M4 S4.08–S4.10): sets and requirements are data (`requirement_sets`, `requirements`); every save makes a numbered version with a full snapshot (`requirement_set_revisions`, History page); a set applies when every non-empty list in `applies_to` holds the partner's value. Types built: field, question, training, document, check, brand, locations, bank account and agreement, each with a task handler (a needed task whose type has no handler blocks "Send for review"). A new requirement reaches draft partners at once and live partners with a notice and a due date `partners.requirements.grace_days` ahead; it does not block them before that date (S4.25 smoke: an HMO set's new document). Review checklists and change rules arrive in M5 (PTR-07).

## 11. Changes after going live

| Change | Effect |
|---|---|
| Description, photos, hours, new location in same state | Instant |
| New deal | Review (auto-approve for trusted tier if within guardrails) |
| Better deal (larger discount, longer, more locations) | Instant |
| Worse deal (smaller discount, new exclusions) | Applies from the next period or after 14 days' notice to members who saved it (setting) |
| Legal name, CAC, partner type | Review |
| Bank account | Owner only, with 2FA, 24-hour cooling-off (setting), emails to all owners, payouts held until done |
| New owner | Existing owner approval, or platform review with evidence |

As built (M5 S5.07, ADR-047): a live (or paused) partner's field tasks stay open. Website and owner's role save at once, and so does any field not in `partners.changes.review_fields` (default legal name, CAC number, partner type; the list may also name trading name, tax number, category and owner's name). A field on that list opens a change request instead (`change_requests`, values encrypted): the value stays as it was, the task page shows "We'll check this change and email you." with "Sent for review: …" under the field and **Withdraw**. One pending request per business (or location); a later change is merged into it, and changing a field back drops it. Type and category have no partner-side input and change only through a request. The CAC and tax number check tasks stay read-only once live ("Contact us to change this"). A new location, or a location moved to another state, in a state where the partner has no open location is saved Waiting for our check (`pending`, never shown to members) with a request, while `partners.changes.review_new_state` is on. Admin → Partners → Change requests (`/admin/partners/changes`, `partners.changes.review`, pending first, nav badge counts pending) shows each field now and asked for (tax number masked) or the new location; **Approve** writes the values (a new name gets the name and restricted-word checks again, a new CAC number the duplicate check) or opens the location; **Decline** needs a note of 5–500 characters for the business and closes a pending location. The people who manage the business get "Your change to :business was approved/declined"; the audit holds field names and the decision, never values or notes.

## 12. Billing and payouts

- Commission models (CONFIGURATION.md §7) attached per partner, with defaults by type.
- Monthly invoice on day 1 (setting): redemption fees, listing fee, featured slots, referral fees, minus credits. VAT at the rate in settings (7.5% by default). Pay by transfer (virtual account per partner) or card.
- In-app sales (member price, group buys): settled to the partner's bank account on a schedule (T+N, setting) minus commission, with a statement for each payout.
- Disputes: partner can dispute an invoice line. Goes to finance as a help request with SLA.
- All flows go through the ledger (ARCHITECTURE.md §7).

## 13. Communication

- Partner inbox and conversations (MESSAGING.md).
- Platform broadcasts to partners (all, by type, tier, state or health band).
- Partner help centre audience and helpdesk queue with its own SLA.
- Account manager shown in the portal for strategic partners.
- Weekly email summary (optional): redemptions, health, tasks.

## 14. Assisted, bulk and enterprise onboarding

- **On behalf:** partner team members create a partner, fill in what they know, then send an "Invite to finish" link. The partner owner signs in, sees what's done, completes the rest and signs the agreement personally.

  As built (M4 S4.24): Admin → Partners → Partners lists every partner (type, state, status, set up by our team, sent, review due; filters above the table; search by business name, never in the address bar; contact email masked) for `partners.partners.view`. "Set up a partner" (`partners.partners.manage`) takes the apply form's fields without a password (same rules and messages; a restricted category is refused with the not-eligible words; an email of another kind of account is refused) and makes a draft marked `assisted`, with its primary brand and checklist and no account; partners it may duplicate are flagged `duplicate_phone` / `duplicate_name` for the reviewer. While it is a draft, staff fill in the business details and owner ("Edit details", through `SaveBusinessField`) and locations (the page's Locations list, through `SaveLocation`); tasks they complete show the partner "Our team filled this in. Check it is right.". The CAC and tax numbers, documents, the bank account and the agreement stay with the partner. "Invite to finish" adds a Partner owner (a new invited account, or the role for an existing partner account) and emails "Finish setting up :business on :brand" with a set-password link (`identity.invitation.valid_hours`) and the portal sign-in; "Resend invite" sends a fresh link while the owner has not set a password. The owner's first sign-in sets `handed_over_at` once (audited); they confirm the contact phone our team typed on first entry. The partner page shows the details (contact email and phone in full; tax number masked), flags, the checklist with "Waive" on waivable tasks (`partners.requirements.waive`, a note of 5 to 500 characters that the partner sees as "Not needed: …"), documents (staff downloads for `partners.checks.view`), checks (answers only for `partners.checks.view`), agreement signatures with their PDF copies and the team (emails masked). Staff never sign the agreement: its task is always the partner's (PTR-13). Audit: `partners.partner.created_on_behalf`, `partners.partner.invited_to_finish`, `partners.partner.handed_over`, `partners.requirement.waived`.
- **Bulk locations:** CSV or XLSX import with column mapping, address validation, duplicate detection and a preview before saving.

  As built (M4 S4.21): Locations → "Import from a file" takes a CSV or XLSX file (sniffed from its contents; up to `partners.locations.import_max_mb` and `partners.locations.import_max_rows` rows), kept privately for 24 hours. Every step is a plain form, so it works without JavaScript. The map page shows the first 5 rows and a select per detail, guessed from the header names: name, address and state are needed; LGA, brand (matched by name to the partner's brands), phone, latitude and longitude, hours (one line, `Mon-Fri 08:00-18:00; Sat 9am-2pm; Sun closed`) and a reference are optional. The state may be a code or a name ("Lagos", "Lagos State", "FCT", "Abuja"). The preview gives totals ("12 new · 3 updates · 2 already listed · 1 with problems") and the first 100 rows with their result: **new**; **update** (the reference of one of the partner's locations: name, address and state change, and the other details when the file gives them); **already listed** (the same name and address as an open location, or as an earlier row of the file); or **problem** (with the reason). "Save N locations" checks the whole file again and saves the new and update rows in one transaction, unless they would take the partner past `partners.locations.max`; the file expires at once when saved or discarded. "Download as CSV" gives every location (UTF-8 with a byte order mark, the same columns plus status, state by name, phone in national format) as an attachment that is never stored; a cell starting `=`, `+`, `-`, `@`, tab or carriage return gets an apostrophe in front, which the import removes again. Audit `partners.location_import.saved` (counts) and `partners.locations.exported` (count). Needs `partners.locations.manage`.
- **Multi-brand:** one partner account, many brands, each with its own deals and locations.

  As built (M4 S4.18): a partner has one or more brands (name, description per locale, logo as a public WebP image, primary flag); locations can belong to a brand or to all brands. Deals per brand arrive with offers in M5.
- **API onboarding:** national brands can create and update locations and offers by API, subject to the same review rules.
- **Single sign-on** for large partners: next phase.

What M5 adds to onboarding: the review workspace, decisions (approve, request changes, reject) and two-person approval, so a partner sent for review in M4 waits as `submitted` until then; changes after going live (§11).

## 15. Offboarding

- Partner pauses or ends deals at any time. Members who saved them are told.
- Closing the account: open invoices and payouts settled first, deals ended with notice (7 days, setting), data export offered (deals, redemptions, invoices).
- Records kept for the legal retention period, then deleted (SECURITY.md §6).
- Reactivation within 12 months restores the account and history.

## 16. Acceptance checks

| ID | Check |
|---|---|
| PTR-01 | An applicant can apply on mobile in under 3 minutes, leave at any step, and resume from another device with nothing lost. |
| PTR-02 | An owner adds a new required document for HMOs in the admin panel; new HMO applicants see it at once; live HMOs get notice and a grace period. |
| PTR-03 | With a valid RC number, legal name and directors are filled in automatically; if the check service is down, the task falls back to upload with no dead end. |
| PTR-05 | The live preview matches the member app exactly; publishing a deal below the minimum discount is blocked with a clear message. |
| PTR-07 | "Request changes" on two fields shows the partner only those two items, with notes; other approved data does not need resubmitting. |
| PTR-08 | A cashier account can check codes for its own location only and cannot see billing. |
| PTR-10 | A partner falling to "At risk" gets a warning with reasons and fixes; deals pause only after the grace period. |
| PTR-11 | Invoice totals equal the ledger entries for the period to the kobo. |
| PTR-12 | A partner can check and confirm a code by API with an idempotency key; repeated calls do not double-count. |
| PTR-13 | A staff-created partner can be handed over; the agreement is always signed by the partner, never by staff. |

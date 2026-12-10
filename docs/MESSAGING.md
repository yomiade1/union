# Messaging and communication

Requirements `MSG-01` to `MSG-08`. One module (`Messaging`) handles every message the platform sends or receives.

## 1. Three kinds of message

| Kind | What it is | Example |
|---|---|---|
| **Notification** | The system tells one person about something that happened to them | "Data sent", "Your union confirmed you", "New invoice" |
| **Conversation** | A two-way thread between people | Member ↔ platform, partner ↔ platform, union admin ↔ platform |
| **Broadcast** | One message to many people | "New pharmacy deals in Kano", "Rice group buy now open", "Agreement update for partners" |

Help requests (SUPPORT.md) are conversations with extra fields. They use the same message storage and channels.

## 2. Categories

Every notification type and broadcast has a category. Categories decide whether people can opt out.

| Category | Opt out? | Examples |
|---|---|---|
| `security` | No | Sign-in codes, new device sign-in, bank account changed |
| `transactional` | No | Receipts, refunds, payment problems, group buy result |
| `account` | No | Verification result, agreement changes, account health warnings |
| `service` | Yes (some channels) | Replies to your request, saved deal changed |
| `deals` | Yes | New deals, featured deals, deals near you |
| `union_news` | Yes | Messages from your union |
| `partner_news` | Yes (partners) | Platform news for partners |
| `programmes` | Yes | Programme opening, deadlines |

Owners can add categories. Non-optional categories are fixed in code.

## 3. Channels

All channels implement one interface (`Channel::send(Message, Recipient): DeliveryResult`) and are drivers chosen in Settings → Integrations.

| Channel | Launch | Notes |
|---|---|---|
| In-app | On | Stored in `notifications` or `messages`. Shown in the inbox. Free. |
| Email | On | SMTP or provider API driver. Inbound for replies. |
| SMS | On for security and critical transactional; off for broadcasts by default | Cost per message shown before sending |
| WhatsApp | On for flows and transactional templates; broadcasts optional | Needs approved templates outside the 24-hour window |
| Web push | Off by default | VAPID. Only after the member allows notifications. |
| USSD | Off by default | A menu, not a message channel: members dial a short code. See §9a. |

As built (M2): only SMS has a driver so far. Every text goes through `Modules\Messaging\Sms\SmsSender` (or the encrypted `SendSms` job, or the `sms` notification channel `SmsChannel`, which calls `toSms()`); drivers `fake` (tests and local, refused in production) and `termii` (INTEGRATIONS.md §4), chosen with `messaging.sms.driver`. `messaging.sms.daily_cap` stops all sending for the Lagos day and tells staff with `core.health.view` once (§8). Log lines hold the masked number, never the text. The sign-in code and the new-device notice are the only texts in M2; neither has a link (THREAT-MODEL T17). The general `Channel` interface, preferences and fallback arrive in M8.

**Fallback:** a notification type can list channels in order with a fallback rule. Example: sign-in code → SMS, then WhatsApp if SMS fails within 30 seconds.

## 4. Inbox

One inbox per person, in the member app, partner portal and union portal.
- Tabs: **All**, **Messages** (conversations), **Updates** (notifications and broadcasts).
- Unread count on the messages button in the top bar, updated by polling every 30 seconds while visible.
- Items show icon, title, first line, time, and a link to the related item.
- Swipe or button to archive. Mark all as read.
- Conversations: thread view, text and attachments (images and PDF, size-limited), read status, "We usually reply within…" note from the SLA.
- Members cannot message partners or each other directly at launch (safety and spam). Partners reach members only through deals and approved broadcasts.

## 5. Broadcasts

### Who can send
| Owner | Audience allowed | Approval |
|---|---|---|
| Platform staff | Anyone | Optional second approver (setting) |
| Union admin | Own union's members (and branches below) | Platform approval by default (setting) |
| Partner | Members who saved or used their deals, in aggregate, through deals channel only | Always reviewed. Off by default (setting). |

### Building a broadcast
1. **Name and category.**
2. **Audience:** rules builder over member and partner fields, joined with AND or OR groups. Fields include union, branch, state, LGA, language, status, verified date, last active, purchases in the last N days, saved categories, tags, custom fields, partner type, tier, health band. Live count (cached, refreshed on change). Save as a segment for reuse. Exclusions (for example, "messaged in the last 3 days").
3. **Channels:** in-app, email, or both. SMS, WhatsApp or push if enabled. The send screen shows estimated cost for paid channels.
4. **Content** per channel and locale:
   - In-app: title, body (short rich text), optional image, button (link to a deal, group buy, page or article).
   - Email: subject, preheader, body (blocks: text, image, button, deal card), plain-text version generated and editable.
   - SMS: 160-character counter, segment count, cost.
   - WhatsApp: pick an approved template and fill its variables.
   - Missing translations fall back to English, with a warning before sending.
5. **Preview** as a sample recipient from the audience. **Send test** to yourself or a list.
6. **Schedule:** now or later. Quiet hours (default 9pm to 7am) push sends to the next allowed time. Optional send in batches over N hours.
7. **Approval** if required. Approvers see content, audience, count and cost. They can approve, reject with a note, or edit.

### Sending pipeline
1. At send time, the audience query is frozen into `broadcast_recipients` in chunks of 500 (job batch on the `bulk` queue).
2. Each recipient is checked against preferences, suppressions, frequency caps (`messaging.max_marketing_per_week`) and channel availability (has email, has allowed push).
3. One delivery job per recipient per channel on the `messages` queue, rate-limited per driver (setting, for example 20 emails per second).
4. Provider webhooks update `deliveries` (delivered, opened, clicked, bounced, complained). Links are wrapped for click tracking (first-party redirect, no third-party trackers). Open tracking uses a pixel only in email and can be turned off.
5. Broadcast stats update live on the broadcast page. Sending can be paused or cancelled; unsent deliveries stop.

### Results
Recipients, sent, delivered, opened, clicked, failed, unsubscribed per channel and locale, plus conversions (for example, group buy joins within 7 days) where the button links to a trackable item.

## 6. Notification types

Each module declares its notification types in the manifest:

```php
NotificationType::make('commerce.order.fulfilled')
    ->category('transactional')
    ->channels(['inapp', 'email'])          // defaults, owners can change optional ones
    ->variables(['member.first_name', 'order.product', 'order.total', 'order.saved', 'order.receipt_url'])
    ->template('commerce.order_fulfilled');  // default templates per locale ship with the module
```

Owners can edit templates and change which channels a type uses (except removing in-app from security, transactional and account types).

Every template can use the brand variables: `brand.name`, `brand.short_name`, `brand.support_phone`, `brand.support_email`, `brand.whatsapp_number`. Default templates never contain a typed name. Sender names are read from `brand.name` at send time.

Launch types (examples): `identity.code`, `identity.new_device`, `members.verified`, `members.rejected`, `members.recheck_due`, `commerce.order.fulfilled`, `commerce.order.failed`, `commerce.refund.sent`, `offers.saved_partner_new_deal`, `groupbuys.joined`, `groupbuys.target_met`, `groupbuys.missed`, `groupbuys.pickup_reminder`, `groupbuys.price_dropped`, `members.family.invited`, `members.family.removed`, `offers.review.published`, `offers.review.replied`, `orgs.service_enquiry.received`, `programmes.payout.sent`, `partners.application.received`, `partners.review.changes_requested`, `partners.live`, `partners.document_expiring`, `partners.health.warning`, `partners.invoice.issued`, `support.request.replied`, `support.request.solved`, `orgs.statement.ready`, `programmes.decision`.

As built (M3 S3.16), membership re-checks: `members.recheck_due` (`Modules\Members\Notifications\RecheckDueNotice`, text `members.sms.recheck_due`) when a re-check opens a review for the union, and `members.lapsed` (`MemberLapsedNotice`, text `members.sms.lapsed`) when the grace days pass and the card stops. Both are account messages on `database` and `SmsChannel`, queued on `messages`, with no link (THREAT-MODEL T17), holding the member id only. A re-check that still matches the list sends nothing.

As built (M3 S3.18), family members: `members.family.invited` (`Modules\Members\Notifications\FamilyInvitedNotice`, text `members.sms.family_invited`) goes on demand to the number a member added (`Notification::route('sms', ...)`; the number is not stored, so the queued job is encrypted), naming the member by first name and the app's host with no path; `members.family.removed` (`FamilyRemovedNotice`, text `members.sms.family_removed`, `database` and `SmsChannel`) goes to the family user when the member removes them (not when the member lapses or is rejected, or when they join on their own). Both queued on `messages`.

As built (M3 S3.20), data requests: `members.data_export.ready` (`Modules\Members\Notifications\DataExportReady`, text `members.sms.export_ready` with the days the file is kept) when a "Download my data" file is built, and `members.data_request.answered` (`DataRequestAnswered`, text `members.sms.request_answered`) when staff complete or refuse a correction request. Both are account messages on `database` and `SmsChannel`, queued on `messages`, with no link (THREAT-MODEL T17), holding the request id only. Message choices from Me (`/app/me/messages`) record consents with source `settings`; M8's preferences replace that page.

As built (M3 S3.21), inactive accounts: `members.inactive_warning` (`Modules\Members\Notifications\InactiveAccountWarning`, text `members.sms.inactive_warning`), an account message with no link and no data. `WarnAndRemoveInactiveAccounts` writes the `database` row at once (it is the record that the person was warned) and sends the text through `SendSms` on `messages`.

As built (M3, all Members types in the manifest): `members.union_suggested` (mail and database to staff who review union applications: the union name and state only), `members.list.processed` and `members.list.reupload_due` (mail and database to the union's list managers: list ulid and counts, no cell values), `members.verified` and `members.rejected` (`MemberVerifiedNotice`, `MemberRejectedNotice`: account texts on `database` and `SmsChannel`, queued on `messages`; the rejection text says to open the app and never carries the reason or a note), plus the re-check, family, data request and inactive-account types above. Every queued member notification carries only ids; texts start with `brand.name` read at send time (checked with a brand rename in the M3 smoke).

As built (M4 S4.13), partner documents: `partners.document.expiring` (`Modules\Partners\Notifications\DocumentExpiring`) when a document's days left match `partners.documents.remind_days` (30, 14 and 3 by default; one per value), and `partners.document.expired` (`DocumentExpired`) the day after its expiry date, when the task goes back to to do. Mail and database, queued on `messages`, to active partner accounts holding `partners.business.manage` at the partner (not Cashier or Developer). Each holds the partner ulid, the task label and the date only; subject "Action needed: your :document expires on :date" / "… has expired", one line and a button to the partner portal home. MESSAGING's earlier name `partners.document_expiring` follows the `module.subject.verb` shape as built. Sent by the daily `RemindExpiringDocuments` job (07:20 Lagos), which logs counts only.

As built (M4 S4.17), partner bank accounts: `partners.bank_account.changed` (`Modules\Partners\Notifications\BankAccountChanged`, category security, THREAT-MODEL T12) on every save of a partner's bank account. Mail only, queued on `messages`, to active partner accounts holding `partners.bank.manage` at the partner (Partner owner, Partner finance) and to the partner's contact email (once, when it is not one of them). Holds the business name, the bank name and the last 4 digits only: subject "Security: the bank account for :business was changed", line "The bank account for :business was changed to :bank ending :last4. If you did not do this, contact us at once."

As built (M4 S4.22), agreement updates: `partners.agreement.updated` (`Modules\Partners\Notifications\AgreementUpdated`), sent by `NotifyAgreementUpdate` (queue `bulk`, 200 partners at a time) after a partner agreement version is published, to the active Partner owner accounts of every partner that signed an earlier published version. Mail and database, queued on `messages`: subject "Our partner agreement is changing on :date", the version and date, the "what changed" text in the reader's language (English when not written), and "Sign the new version in the partner portal before :date to keep your deals running." when the version must be signed again; the database entry holds the partner, agreement ulid, version and start date only.

As built (M5 S5.03), the partner review queue: `partners.review.assigned` (`ReviewAssigned`) to a reviewer given a round (by the round robin or by staff); `partners.review.due_soon` (`ReviewDueSoon`) once to the reviewer when the round is due within `partners.review.warn_hours`; `partners.review.overdue` (`ReviewOverdue`) once to active staff holding `partners.reviews.assign` when a round is past its due time. Mail and database, queued on `messages`; each holds the round ulid, the business name, its type and the due time only: subjects "Review :business by :due", "Due soon: review :business by :due", "Overdue: review of :business", one line and a button to Admin → Partners → Reviews.

As built (M5 S5.05), partner decisions: `partners.live` (`PartnerLive`, mail to the contact email, mail and database to active Partner owners: "You're live on :brand" with the three next steps and a link to the portal); `partners.review.rejected` (`PartnerRejected`, same people: the reason label, the reviewer's message, the date the business can start again and the support email; the database entry leaves the message out); `partners.review.second_needed` (`SecondApprovalNeeded`, mail and database to the other staff holding `partners.reviews.decide`: business name, type and due time). Queued on `messages`.

As built (M4, all Partners types in the manifest; every one is queued on `messages` and holds no TIN, CAC, account or document numbers): `partners.application.received` (`PartnerApplicationReceived`, mail and database to staff who review partner applications: the partner's ulid, trading name, type and state, never contact details); `partners.apply.email_in_use` (`PartnerApplyEmailInUse`, mail on demand to an email someone used on the application when it already has an account: a sign-in link for a partner account, a neutral note for any other kind; M4 close review); `partners.access.requested` (`PartnerAccessRequested`, mail and database to the partner's owners: the person's name and masked email, a link to Team requests) and `partners.access.declined` (`PartnerAccessDeclined`, mail on demand to the address they gave, with the owner's note); `partners.user.invited` (`PartnerUserInvited`, mail: a signed link to set a password, or the sign-in link for an existing partner account); `partners.application.submitted` (`ApplicationSubmitted`, mail to the contact email: the trading name and the promised working days); `partners.requirement.added` (`RequirementAdded`, mail and database to the owners of a live partner: the task labels and the due date); `partners.document.expiring` and `partners.document.expired` (above); `partners.bank_account.changed` (above, category security); `partners.agreement.updated` (above); `partners.agreement.signed` (`AgreementSignedCopy`, mail to the signer and the contact email with the PDF attached as `partner-agreement-{version}.pdf`); `partners.invited_to_finish` (`PartnerInvitedToFinish`, mail to the owner staff invited, with a signed set-password link). All use the brand name of the moment they are sent (PLT-07, checked in the S4.25 smoke).

## 7. Preferences and consent

- Preferences screen: categories × channels, with clear wording (ui-copy.md `messaging.prefs.*`). Non-optional categories are shown as "always on" with a reason.
- Marketing categories (`deals`, `union_news`, `programmes`) need consent, recorded in `consents` with the wording version. Asked once during joining, in plain words, not pre-ticked. As built (M3 S3.09, S3.10, S3.20): `consents` is append-only (trigger); `RecordConsent` writes a row only when the choice changes, with the wording hash (`ConsentWording::version`), the source (joining, settings, payslip) and the address; "Choose what we send you" at joining has nothing ticked, and Me → Choose what we send you changes it at any time. The payslip consent is recorded the same way. The M8 preferences screen reads these rows.
- Every marketing email has one-click unsubscribe (`List-Unsubscribe` and `List-Unsubscribe-Post` headers) and a footer link to preferences. SMS marketing includes "Reply STOP to stop" where the provider supports it.
- Unsubscribes, bounces and complaints go to `suppressions` and are honoured across all broadcasts.

## 8. Deliverability and cost

- Email: SPF, DKIM and DMARC set up through the installer checklist (DEPLOYMENT.md §6). Separate sending subdomains for transactional and marketing mail. Hard bounces suppressed at once; soft bounces after 3.
- SMS: sender ID registered with the provider. Templates for codes kept short. DND (do-not-disturb) rules respected through the provider's transactional route.
- Daily spend caps per paid channel (setting). Sending stops and owners are alerted when a cap is reached.
- Delivery costs recorded per delivery for reporting.

## 9. WhatsApp

- Uses the official WhatsApp Business Platform through a driver (Meta Cloud API directly or a business solution provider).
- Inbound messages run through flows (ARCHITECTURE.md §14) or open a help request.
- Outside the 24-hour customer service window, only approved templates can be sent. Templates are created in the admin panel, submitted for approval through the driver, and their status is synced.
- Opt-in is recorded before any non-transactional WhatsApp message.

## 9a. USSD menu

For members with no data or no smartphone. Requirement `MSG-08`. Off by default (`messaging.ussd_enabled`); it needs a short code from a USSD provider.

- Uses a driver (INTEGRATIONS.md §8) and the same flow engine as WhatsApp (ARCHITECTURE.md §14). A flow returns a prompt and choices; the USSD renderer prints numbered lines within 160 characters and pages longer lists with "0. More".
- Menu at launch: 1. Buy airtime · 2. Buy data · 3. Wallet balance · 4. My member ID · 5. Help.
- The member is known by the phone number the network sends. A number that is not a confirmed member gets one screen: how to join.
- Buying uses wallet balance, or ends with a bank USSD code or payment link sent by text message. No card or bank details are typed into the menu.
- Any step that spends money asks for the app PIN. Members without a PIN are told to set one in the app.
- Sessions end when the network ends them. Nothing is half-bought: an order is only created on the final confirm step, with an idempotency key from the session.
- Copy comes from templates, per locale, written to ui-copy.md. No personal data beyond first name and member ID is shown.

## 10. Acceptance checks

| ID | Check |
|---|---|
| MSG-01 | A member sees a new receipt in the inbox within 30 seconds of payment, with the unread badge updated. |
| MSG-03 | A union admin's broadcast to one branch waits for platform approval, then sends in-app and by email only to verified members of that branch who allow `union_news`. |
| MSG-04 | Turning off `deals` emails stops deal broadcasts by email but not receipts. |
| MSG-05 | A hard-bounced email address is suppressed and skipped by the next broadcast. |
| MSG-06 | With SMS turned off for broadcasts, the channel cannot be picked in the builder. |
| MSG-07 | A member can buy data entirely in WhatsApp using a payment link and gets the receipt in WhatsApp and in-app. |
| MSG-08 | With the fake USSD driver, a confirmed member with wallet balance buys airtime in the menu after entering the app PIN; a wrong PIN buys nothing; a number that is not a member sees how to join; with the setting off the menu answers "not available". |

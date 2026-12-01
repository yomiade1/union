# Integrations

Every third-party service sits behind a driver interface (ARCHITECTURE.md §4). Sender names, sender IDs and display names are settings or come from `brand.name`; no driver has a name written into it. Owners pick and set up providers in Settings → Integrations, with a "Test connection" button. Code never calls a provider SDK outside its driver class. Provider names below are candidates to confirm commercially; none is hard-wired.

## 1. Rules for every driver

- Implements the module's interface and a `health(): HealthResult` method.
- Declares its settings (credentials as `secret`, encrypted).
- Has a **sandbox mode** and a **fake** driver used in tests and local development. No real network calls in tests.
- Every outbound call: timeout (5 s default), retries with backoff for safe operations only, idempotency key where the provider supports it, and a structured log line with no personal data.
- Every inbound webhook: signature verified, stored raw in `webhook_inbox` before processing, processed by an idempotent job, replay-safe.
- Costs per call recorded where the provider charges per use.

## 2. Payments (`Commerce\Payments`)

Interface: `initiate(Order, Method): Checkout`, `verify(ref): PaymentStatus`, `refund(Payment, amount): RefundResult`, `virtualAccount(Owner): Account`, `resolveAccount(bankCode, accountNo): AccountName`, `transfer(Payout): TransferResult`, `parseWebhook(Request): Event`.

| Candidates | Use |
|---|---|
| Paystack | Primary: card, bank transfer, USSD, transfers out, account name lookup |
| Flutterwave | Fallback provider |
| Monnify | Option for dedicated virtual accounts (partner invoices) |

Card data never touches our servers (hosted or inline provider checkout only), keeping PCI scope minimal.

## 3. Bills (`Bills`)

Interface: `catalogue(type): Product[]`, `validate(type, customerRef): Customer` (meter or smartcard name), `purchase(Order): Fulfilment`, `status(ref)`, `balance(): Money`.

| Candidates | Use |
|---|---|
| VTpass, Interswitch Quickteller (Bills), Flutterwave Bills, Baxi | Airtime, data, electricity (all DisCos), TV |

- Primary and fallback provider per product type. Automatic switch when the primary fails health checks or for a single failed order (setting).
- Low float alert when provider balance drops below a setting.
- Network detection from number prefix, with the member able to override (ported numbers).

## 4. SMS (`Modules\Messaging\Sms`)

Built in M2 (S2.01, ADR-025).

```php
interface SmsDriver
{
    public function name(): string;
    public function send(SmsMessage $message): SmsResult;              // never throws for a provider refusal
    public function parseDeliveryReport(Request $request): ?SmsDeliveryReport; // null when the signature or body is not valid
    public function health(): HealthResult;
}
```

- `SmsMessage`: `to` (E.164), `text` (1–480 characters), `route` (`SmsRoute::Transactional` or `Marketing`).
- `SmsResult`: `sent`, `providerRef`, `error` (`not_configured`, `timeout`, `http_5xx`, `http_{status}`, `no_message_id`).
- `SmsManager` picks the driver in `messaging.sms.driver`. The `fake` driver records messages and is refused in production (`SmsNotConfigured`).
- `SmsSender::send($toE164, $text, $route)` is the only way to send. It stops at `messaging.sms.daily_cap` messages a day (Africa/Lagos day; `SmsCapReached`), counts only messages the driver accepted, and logs `sms.sent` or `sms.failed` with the driver, the route, a masked number and the provider reference. Never the text. `available()` says whether a send would be refused.
- `Modules\Messaging\Jobs\SendSms` sends from the queue, encrypted (the text can hold a code). It retries a timeout or a provider 5xx (3 tries, after 5 s and 30 s) and nothing else.
- `SmsChannel` is a Laravel notification channel: `toSms($notifiable)` text to `routeNotificationFor('sms')`.
- Locally, `php artisan sms:fake-outbox` prints the fake driver's last 20 messages (local only).

| Driver | Use |
|---|---|
| `fake` | Default. Tests and local work. Nothing is sent. |
| `termii` | First real driver. Codes go by Termii's `dnd` channel (reaches DND numbers; Termii must turn it on for the account), marketing by `generic` (not delivered to DND numbers, and not to MTN numbers from 8 pm to 8 am). |
| Africa's Talking | Candidate second driver, behind the same interface. |

Termii (checked against developers.termii.com in S2.01): `POST {base_url}/api/sms/send` with JSON `api_key`, `to` (international form without `+`), `from` (sender ID), `sms`, `type: plain`, `channel`; the reply has `message_id` (and `message_id_str`, which the driver prefers). `GET {base_url}/api/get-balance?api_key=…` gives `balance` and `currency` for the health check. Event reports are signed in `X-Termii-Signature` with HMAC SHA512 of the body and the account's secret key; `DELIVERED` maps to delivered, `Message Failed`, `Rejected`, `Expired` and `DND Active on Phone Number` to failed, anything else to unknown. The base URL is shown on each account's Termii dashboard. There is no route for reports until the `deliveries` table (M8).

Settings (`messaging.sms.*`): `driver`, `sender_id`, `termii.base_url`, `termii.api_key` (secret), `termii.secret_key` (secret), `timeout_seconds`, `daily_cap`. See [CONFIGURATION.md](CONFIGURATION.md) §14.

## 5. Email (`Messaging\Channels\Email`)

Laravel mail drivers: SMTP, Amazon SES, Postmark, Mailgun, Resend. Inbound parse webhook for replies where the provider supports it, IMAP polling otherwise. Bounce and complaint webhooks feed `suppressions`.

## 6. Identity and business checks (`Partners\Checks`, `Members\Checks`)

Interface: `check(type, input): CheckResult` with types `cac`, `tin`, `nin`, `bank_account`, `sanctions`.

| Candidates | Use |
|---|---|
| Dojah, Prembly, Youverify, Smile ID | CAC lookup, TIN, NIN (only where required), sanctions screening |
| Payment provider `resolveAccount` | Bank account name match (cheapest option) |

Members are not asked for NIN or BVN at launch. Membership is proven by union records (ADR-008).

As built (M4 S4.14, ADR-040), partners: `Modules\Partners\Checks\CheckDriver` with `name()`, `supports(CheckType)`, `check(CheckType, CheckInput): CheckResult` (never throws for a provider answer or a network failure), `banks(): array<code, name>` and `health(): HealthResult`. `CheckType`: `cac`, `tin`, `bank_account`, `nin` (sanctions screening is not built in M4). `CheckInput`: normalised `number`, `cacType` (rc, bn, it), `bankCode`, `name` to match. `CheckResult`: `status` (`found`, `not_found`, `unavailable`), normalised `data` (cac: `legal_name`, `registered_on` Y-m-d, `address`, `company_status`, `directors` [{name, role}]; tin: `tax_name`; bank_account: `account_name`; nin: `full_name`), `providerRef`, `error` (`not_configured`, `unsupported`, `cap`, `timeout`, `http_5xx`, `http_{status}`, `bad_response`), `costKobo`. `CheckManager` (Laravel Manager, singleton) picks the driver from `partners.checks.driver` (`fake`; `dojah` arrives in S4.15). `FakeCheckDriver`: in production every check is `unavailable` / `not_configured` and `banks()` is empty, so tasks fall back to uploads; elsewhere it records calls, answers what `respond()` set, numbers ending `000` not found, ending `999` unavailable (`timeout`), else found with names made from the input name (CAC legal name + " LIMITED", registered two years ago, "12 Allen Avenue, Ikeja, Lagos", one director "Test Director"), and lists six banks (`044` Access Bank, `058` GTBank, `011` First Bank, `033` UBA, `057` Zenith Bank, `999` Test Bank). `RunCheck` stores every check in `partner_checks` (input as a keyed hash, result encrypted, NIN keeping only `found`), scores tax, account and NIN names against the legal and trading names with `NameMatch` (0–100), records `partners.checks.cost_kobo.{type}` when the provider answered, stops at `partners.checks.per_partner_per_day` checks a Lagos day (a stored `cap` row, no call), audits `partners.check.run` (type, driver, result, score) and logs `partners.check` with driver, type, status, error and milliseconds only. System → Health shows "Business checks" (`IdentityChecksHealth`): a warning for the fake in production, otherwise the driver's health kept 10 minutes. Tests use `$this->fakeChecks()`.

As built (M4 S4.15), the Dojah driver (`Modules\Partners\Checks\Drivers\DojahDriver`, `partners.checks.driver` = `dojah`). Checked against Dojah's API reference (docs.dojah.io) on 2026-12-01. Settings `partners.checks.dojah.environment` (`live` → `https://api.dojah.io`, `sandbox` → `https://sandbox.dojah.io`; the hosts are fixed in code since the M4 close review), `.app_id` and `.secret_key` (secret). Every request is a GET with headers `AppId` and `Authorization` (the secret key as-is, no `Bearer`), `Accept: application/json`, timeout and connect timeout `partners.checks.timeout_seconds`, and one retry 200 ms later after a connection failure, a 5xx or a 424 (lookups are safe to repeat). Without an app ID or secret key nothing is sent: checks answer `unavailable` / `not_configured`, `banks()` is empty and health fails.

| Check | Request | Mapping |
|---|---|---|
| `cac` | `/api/v1/kyc/cac/advance?rc_number={digits without RC/BN/IT}&company_type={COMPANY, BUSINESS_NAME or INCORPORATED_TRUSTEES}` | `entity.company_name` → `legal_name`; `date_of_registration` (ISO date-time; `registration_date` also read) → `registered_on` Y-m-d; `address`, `city`, `state` joined → `address`; `status` (or `company_status`, when given; the advance sample has none) → `company_status`; `affiliates[]` whose `affiliate_type` holds DIRECTOR, PROPRIETOR or TRUSTEE → `directors` `{name: first_name [middle_name] last_name, role: director/proprietor/trustee}` (shareholders and secretaries dropped) |
| `tin` | `/api/v1/kyc/tin?tin={digits}` (**unverified**, see below) | `entity.taxpayer_name`, else `entity.company_name` → `tax_name` (**unverified**) |
| `bank_account` | `/api/v1/general/account?account_number=…&bank_code=…` | `entity.account_name` → `account_name` |
| `nin` | `/api/v1/kyc/nin?nin=…` (basic tier) | `entity.first_name`, `middle_name`, `last_name` → `full_name` (for the score only; `RunCheck` keeps no name) |
| `banks()` | `/api/v1/general/banks` | `entity[]` `{name, code}` → code ⇒ name, kept 24 hours under `partners:checks:dojah:banks` (an empty or failed list is not kept) |
| `health()` | `/api/v1/balance` | ok when `entity.wallet_balance` is numeric (Dojah sends it as a string); 401/403 "rejected"; anything else "unreachable". The balance is not shown |

Answers: 200 with an `entity` object → `found` (`providerRef` from a `reference` field when present); 404, or 400 whose `error` says not found → `not_found`; 5xx after the retry → `unavailable` `http_5xx`; any other status (401, 402 wallet empty, 403, 424 after the retry, 429, other 400s) → `unavailable` `http_{status}`; connection failure after the retry → `timeout`; 200 without the expected fields → `bad_response`. The driver logs nothing and keeps no response body; `RunCheck` logs driver, type, status, error and milliseconds only.

Differences from the M4 plan, found in the reference: the CAC query is `rc_number` and `company_type` (the plan had `rc` and `type`); the registration date is `date_of_registration`; affiliates carry `first_name`/`last_name` and `affiliate_type` (the plan had `name` and `position`, still read when present); `wallet_balance` is a string. Dojah also answers 402 (wallet empty) and 424 (the government source is down; retried). **Unverified:** the reference no longer documents a lookup by tax number: its "Lookup TIN" page is `GET /api/v1/kyc/cac/tin?rc_number=&company_type=`, which returns the TIN (`entity.tax_id`) for an RC number. The sandbox still lists a TIN test value (`18609323-0001`), so the driver keeps the plan's `/api/v1/kyc/tin?tin=` with `taxpayer_name`/`company_name`; confirm it with Dojah before switching the driver on. Until then a TIN check that Dojah answers 404 or 400 shows "not found", and anything else falls back to the certificate upload.

## 7. WhatsApp (`Messaging\Channels\WhatsApp`)

Interface: `sendText`, `sendTemplate`, `sendInteractive` (buttons, lists), `submitTemplate`, `templateStatus`, `parseWebhook`.
Candidates: Meta WhatsApp Cloud API directly, or a business solution provider.

## 8. USSD (`Messaging\Channels\Ussd`)

Interface: `parseRequest(Request): UssdRequest` (session ref, phone, text typed so far, network), `respond(UssdScreen): Response` (continue or end).

| Candidates | Use |
|---|---|
| Africa's Talking, Termii | Short code and session callbacks |

The driver only translates between the provider's callback format and the flow engine (MESSAGING.md §9a). A fake driver replays scripted sessions in tests. The short code is a business task and can take months; the feature ships switched off.

## 9. Web push

`minishlink/web-push` with VAPID keys created by the installer. Subscriptions stored per device.

## 10. Storage

Local disk (Docker volume) or any S3-compatible bucket: Cloudflare R2, Backblaze B2, Hetzner Object Storage, AWS S3. Private and public buckets separate. Backups go to a different bucket and account from live files.

## 11. Other

| Need | Approach |
|---|---|
| Spam protection on public forms | Honeypot plus timing check by default. Cloudflare Turnstile optional. |
| Maps and locations | Nigerian states and LGAs seeded locally. Partners drop a pin on a lightweight map (OpenStreetMap tiles, loaded only on that screen) or enter coordinates. No paid maps API at launch. As built (M4 S4.19, S4.21): latitude and longitude are optional typed fields (and import columns); no map is loaded yet. |
| PDF (statements, invoices, promo kits, agreements) | `dompdf/dompdf`, rendering simple Blade print views, queued. No headless browser in the image (keeps it small). As built (M4 S4.23): dompdf 3.1.6 with `dompdf/php-font-lib` 1.0.2, `dompdf/php-svg-lib` 1.0.2, `masterminds/html5` 2.12.0 and `sabberworm/php-css-parser` 9.5.0; needs `ext-dom` and `ext-mbstring` (in `composer.json`, `scripts/doctor.sh` and the CI image check). `Modules\Partners\Agreements\AgreementPdf` renders `partners::pdf.agreement` (a plain print view with its own style block, never served to a browser) with remote files, PHP and JavaScript off, `chroot` set to the print view's folder, the font cache in `storage/framework/dompdf` (outside `public/`, git-ignored) and DejaVu Sans (bundled with dompdf: covers ₦ and tone-marked letters), A4. `BuildAgreementPdf` (queue `bulk`, unique per signature, 3 tries) stores it as private media (purpose `agreement_copy`, never expires) and mails it as an attachment read from the private disk at send time. |
| QR codes | `bacon/bacon-qr-code`, SVG output. As built (M3 S3.14): 3.1.1 (with `dasprid/enum`; needs `ext-iconv`). `Modules\Members\Support\CardQr::svg($cardNo)` draws the member card's QR inline (role `img`, labelled), holding only the random card number, never a name, phone or member ID. |
| Exchange rates | Not needed (naira only). |

## 12. Webhooks out (Partner API)

- Events listed in module manifests (`webhook_events`), for example `redemption.created`, `redemption.reversed`, `offer.approved`, `offer.paused`, `invoice.issued`, `payout.sent`, `groupbuy.closed`.
- Payload: `{ id, type, created_at, data }`. Header `X-Signature: t=timestamp,v1=hmac_sha256(secret, t.body)`.
- Retries with exponential backoff for 24 hours (8 attempts). Endpoint disabled after 3 days of failures, with an email to the partner.
- Delivery log with request, response code and time, and a "Resend" button in the partner portal.

## 13. Partner API

- REST, JSON, versioned path (`/partner/v1`). JSON:API-style resources using Laravel's built-in support.
- Sanctum tokens with scopes: `offers:read`, `offers:write`, `locations:write`, `redemptions:read`, `redemptions:write`, `codes:check`, `invoices:read`.
- `Idempotency-Key` header required on all POST requests.
- Rate limit per token (setting, default 120 per minute). Optional IP allowlist per token.
- Docs generated from route definitions and request classes, served in the partner portal, with examples.

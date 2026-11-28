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

## 4. SMS (`Messaging\Channels\Sms`)

Interface: `send(to, text, route): Result`, `parseDeliveryReport(Request)`.

| Candidates | Use |
|---|---|
| Termii, Africa's Talking | Primary and fallback. Transactional (DND-exempt) route for codes. |

## 5. Email (`Messaging\Channels\Email`)

Laravel mail drivers: SMTP, Amazon SES, Postmark, Mailgun, Resend. Inbound parse webhook for replies where the provider supports it, IMAP polling otherwise. Bounce and complaint webhooks feed `suppressions`.

## 6. Identity and business checks (`Partners\Checks`, `Members\Checks`)

Interface: `check(type, input): CheckResult` with types `cac`, `tin`, `nin`, `bank_account`, `sanctions`.

| Candidates | Use |
|---|---|
| Dojah, Prembly, Youverify, Smile ID | CAC lookup, TIN, NIN (only where required), sanctions screening |
| Payment provider `resolveAccount` | Bank account name match (cheapest option) |

Members are not asked for NIN or BVN at launch. Membership is proven by union records (ADR-008).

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
| Maps and locations | Nigerian states and LGAs seeded locally. Partners drop a pin on a lightweight map (OpenStreetMap tiles, loaded only on that screen) or enter coordinates. No paid maps API at launch. |
| PDF (statements, invoices, promo kits, agreements) | `dompdf/dompdf`, rendering simple Blade print views, queued. No headless browser in the image (keeps it small). |
| QR codes | `bacon/bacon-qr-code`, SVG output. |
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

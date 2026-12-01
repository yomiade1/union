# Security and data protection

The platform holds personal data about workers, their unions and money. Treat every change as security-relevant.

## 1. Sign-in

| User | Method | Second factor |
|---|---|---|
| Member | Phone number + 6-digit code (SMS, WhatsApp fallback). Optional 4–6 digit app PIN for quick unlock on a trusted device. | Code is the factor. New device triggers a code and a notification. |
| Family member | Phone number + 6-digit code, after a member adds them | Code is the factor. Access ends at once when the member removes them. |
| Member on USSD | The phone number the network sends | App PIN for any step that spends money |
| Partner owner, finance, developer | Email + password, or email link | TOTP 2FA required (setting) |
| Partner cashier, manager | Phone + code, or email + password | Optional |
| Union admin | Email + password | TOTP 2FA required |
| Platform staff | Email + password | TOTP 2FA required. Optional IP allowlist for admin. |

- Passwords: Argon2id, minimum 10 characters, checked against a breached-password list (k-anonymity API, optional) and common patterns. No forced rotation.
- Codes: stored hashed, single use, 10 minute expiry, 5 attempts, resend after 60 seconds, per-phone and per-IP rate limits, and a daily cap per phone. SMS pumping protection: block premium and unexpected country prefixes, cap codes per IP range.
  - As built (M2 S2.04, `RequestSignInCode` and `CheckSignInCode`; every limit is a setting, CONFIGURATION §14): 6 digits from `random_int`; stored as a keyed hash (HASH_KEY, purpose `sign_in_code:<ulid>`), compared with `hash_equals`, never logged or audited, sent only in the encrypted `SendSms` job on the `critical` queue. Only the latest code for a phone counts. Requests are refused, in this order and with nothing stored or sent: a country outside `identity.code.allowed_regions` (NG), a number that is not a mobile, a resend within 60 seconds, 10 codes for the phone in 24 hours, 20 an hour from one IP address, 100 a day from one /24 (IPv4) or /48 (IPv6) network, and text messages unavailable (not set up, or the SMS daily cap reached). Limits count only requests that pass every check. Checks: 10 a minute per IP address, then 5 wrong tries per code (the count is saved even though the check fails). The same answer whether or not an account exists. WhatsApp codes are off until a sender is set up (M8). Codes are deleted after 24 hours.
- App PIN: 4 to 6 digits, stored hashed (Argon2id), 5 wrong tries lock it for 15 minutes, never sent to a partner or a provider. It is a convenience lock and the USSD spend check, not a replacement for the code.
  - As built (M2 S2.07): optional; Me → Security and devices → App PIN. 4 to 6 digits, not one digit repeated or a straight run (1111, 1234, 6543); `users.app_pin_hash` holds only the Argon2id hash; the PIN is never logged or audited. Changing or turning it off needs the current PIN. Wrong tries are counted in the cache per member (`identity:pin:<ulid>`); at `identity.app_pin.max_attempts` (5) the PIN locks for `identity.app_pin.lock_minutes` (15). The `app.pin` middleware (last in `member-app`) sends a member with a PIN to `/app/unlock` when the session was resumed on a trusted device or no member page was opened for `identity.app_pin.idle_minutes` (15); a code sign-in counts as unlocked. "Forgot your PIN?" signs out; the PIN is removed only after the next code sign-in, so someone holding an unlocked phone cannot remove it without the code. `identity.app_pin_enabled` off hides it everywhere.
- Sessions: Valkey, HTTP-only, Secure, SameSite=Lax cookies. Members stay signed in 90 days on a trusted device (setting); staff 12 hours idle. "Sign out everywhere" for all users. Session list with device and last activity.
  - As built for members (M2 S2.06, ADR-026): every code sign-in records the browser in `devices` and trusts it for `identity.member.trusted_days` (90). Two encrypted, HttpOnly, SameSite=Lax cookies (Secure when sessions are): `device` (40 random characters, 5 years, kept on sign-out so the browser is recognised) and `device_token` (64 random characters, until `trusted_until`); the database holds only keyed hashes of both. A guest on a member page with both cookies is signed back in (`member.restore`) when the token matches (`hash_equals`), the trust has not run out, the device is not signed out and the account is an active member; otherwise the token cookie is forgotten. Every member request checks the session's device row (`member.device`): a signed-out device or another member's row ends the session ("You were signed out on this device."). Members can sign out one device or every other device (Me → Security and devices; the remember token is rotated too); sign-out here forgets the token. A new device for a member who already has one sends a text message (no link) and an inbox notice. Session lifetime stays 720 minutes; members stay signed in through the device token. Member pages (`member-app` and `/app/unlock`) are sent with `Cache-Control: no-store, private` (`IdentityServiceProvider::NO_STORE`), so the browser keeps them neither on disk nor in the back-forward cache: Back after sign-out or a PIN lock shows nothing (M2 S2.13).
  - Offline member card (M3 S3.15, ADR-034): the one exception. Cache Storage does not follow `no-store`, so the service worker itself keeps only `/app/card/offline` (what the card shows: name, union, branch, member ID, valid-until date, card number and QR; no phone or staff number), only when the server sends `X-Card-Cacheable: 1` (confirmed members), and only until `X-Card-Expires` (`members.card.offline_days`, default 30). The copy is deleted when that page answers anything else (lapsed, rejected, signed out) and when the welcome screen, a sign-in screen or sign-out answers with `X-Clear-Offline: card`. A phone that is never signed out can show the card offline until it expires.
- Family members (M3 S3.18, ADR-035), as built: an ordinary member-type user who signs in with their own phone and code (devices and app PIN as for members). A confirmed member adds them by name, phone and relation (`AddFamilyMember`, up to `members.family_max` at the member's organisation, 0 = off; at most `members.family_adds_per_day` tries a day, refused tries included, so the add form cannot be used to send many texts or to test which numbers belong to members); `dependants` keeps only the phone's keyed hash, never the number, and the audit entry holds only the relation. There is no invite link or token: the invite is claimed when that phone signs in (`ClaimFamilyInviteOnSignIn` on `Login`, code or trusted device), only while the member is confirmed and only for a person with no member record of their own (or a rejected one); one phone is a live family member of one member only (partial unique index), and a phone that belongs to someone with their own pending, confirmed or lapsed record is refused. The invite text (encrypted queued job, `messages`) names the member by first name and the app's host only, no path. Removal by the member, or the member lapsing or being rejected (`EndFamilyAccess`; account deletion too, S3.21), signs out every device of the family user (`signed_out_at`, token cleared), so `member.device` ends their session on the next request; a family member who sends their own proof is removed as `joined` and keeps their session.
- Member re-checks ("Check it's you", M3 S3.20, ADR-036), as built: `MemberReauth` keeps the time of the last check in the session (`members.reauth_at`); it is fresh for `members.reauth_minutes` (10). Downloading my data, asking for the file and asking for a correction send a member without a fresh check to `/app/me/confirm?back=<path>` (a path on this host only, else `/app/me/data`); the page sends a code to the member's own phone with `RequestSignInCode` (the sign-in limits apply) and checks it with `CheckSignInCode`; a code that resolves to a different account signs the session out. The code text is the sign-in text.
- Partner sign-up (M4 S4.05, S4.06, ADR-038), as built: the public form `/partners/apply` (no-store, `throttle:public-form`, Honeypot after validation) makes a partner-type account with the typed email and a password hashed in the controller (`Password::defaults()`); one email belongs to one kind of account, so an email any user holds (closed accounts too) is refused; the account never takes `users.phone_e164`, and the contact phone lives on the partner. The person is signed in on the `web` guard and must then confirm both on `/partners/confirm` (no-store; guests go to the partner sign-in, other kinds of account get 403). Email: `SendEmailCode` keeps only a keyed hash of the code (purpose `email_code:<ulid>`) with the attempts in the cache (`identity:email_code:<ulid>`) for `identity.code_ttl_minutes`; the plain code is only in the encrypted mail job on `critical`, never logged or audited; refused within `identity.code_resend_seconds` of the last code or past `identity.email_code.daily_cap` (10) codes in 24 hours; `CheckEmailCode` compares with `hash_equals`, spends the code after `identity.code_max_attempts` wrong tries and sets `email_verified_at` (audit `identity.email.confirmed`). Phone: the code is sent with `RequestSignInCode`, so every sign-in limit, the SMS daily cap and pumping protection apply; `CheckPhoneCode` applies the sign-in per-IP check limit and uses the code with `ConsumeCode` (shared with `CheckSignInCode`), never making or signing in a user; `ConfirmContactPhone` needs `partners.business.manage` at the partner. Until both are confirmed, `EnsurePartnerContactConfirmed` sends every partner portal tenant page to `/partners/confirm` on any device; people without `partners.business.manage` (a cashier) are held back only by their own email.
- Recovery: members by phone code; if the phone number changed, by union re-check or support with evidence. Staff 2FA recovery codes, reset only by another owner.
- Impersonation: permission-gated, reason required, banner shown, read-only by default, all actions audited, time-limited (30 minutes).

## 2. Authorisation

- Permissions declared by modules (`module.resource.action`), grouped into editable roles (spatie/laravel-permission with organisation teams).
- Every controller action, Livewire action, Filament resource, API route and job that acts for a user checks a policy. Policies check both permission and scope (organisation or partner). Tests cover denial cases.
- Code checks permissions, never role names.
- Union admins see only their organisation tree. Partner users see only their partner (and location subset for cashiers).
- Roles have a context (`roles.context`: platform, organisation, partner). An organisation role is held in one organisation and counts there and in everything under it (`OrgAccess::allows`); it never counts on the platform, because platform checks run with no organisation (`PlatformPermission`). An organisation role may hold only the permissions modules list in their manifest `org_permissions`. Platform staff act on an organisation only with `orgs.scope.all` as well; in the admin panel, staff without it see no organisation rows (ADR-028).
- Partner roles (`roles.context = partner`, templates with no organisation) are held through `partner_user.role_id`, never through `model_has_roles`, so they never count on the platform or in a union (ADR-038). As built (M4 S4.03): `PartnerAccess::allows($user, $permission, $partner)` is the one check: an active partner-type account with an active `partner_user` row at the partner whose role holds the permission, at a partner that is not offboarded or deleted; one query per person and partner per request (`PartnerAccess::forget($user)` after a change in the same request). Platform staff never pass it: they act through admin pages and platform permissions (`partners.partners.view`, `partners.partners.manage`). A partner role may hold only the permissions modules list in their manifest `partner_permissions`; the roles editor shows only those for a partner role. Policies `PartnerPolicy` (view: `partners.portal.access` at the partner or platform `partners.partners.view`; update: `partners.business.manage` while the partner is draft or changes requested, or platform `partners.partners.manage`), `PartnerBrandPolicy` and `PartnerLocationPolicy` (create, update, delete: `partners.brands.manage` / `partners.locations.manage` at the partner, or platform `partners.partners.manage`). People join a partner only through `AddPartnerUser` (system, staff with `partners.partners.manage`, or a partner person with `partners.team.manage` who holds every permission of the role).
- Sensitive actions need recent re-authentication (password or code within 10 minutes): bank account changes, role changes, exports, API key creation, payouts, impersonation.

## 3. Default roles

| Role | Scope | Can |
|---|---|---|
| Owner | Platform | Everything, including roles, integrations, system |
| Admin | Platform | Everything except roles, integrations and system settings |
| Partner manager | Platform | Partner applications, reviews, offers, health, partner messages. As seeded (M4 S4.03): admin access, `partners.partners.view`, `partners.partners.manage`, `partners.applications.review`, `partners.requirements.waive`, `partners.checks.view`. |
| Support advisor | Platform | Help requests, member and partner lookup (masked), saved replies |
| Support lead | Platform | Advisor plus queues, SLAs, automation, impersonation |
| Content editor | Platform | Site, help centre, guides, templates, translations |
| Finance | Platform | Orders, payments, refunds (with limit), ledger, invoices, payouts, reconciliation |
| Compliance | Platform | Audit log, data requests, consents, checks, exports approval (partner identity checks: `partners.checks.view`, S4.03) |
| Union admin | Organisation (seeded, M2) | Union portal for own union tree: portal, dashboard, team, agreement |
| Branch admin | Organisation (seeded, M2) | Union portal for own branch: portal and dashboard (approvals and members from M3) |
| Partner owner, manager, finance, cashier, developer | Partner | See PARTNERS.md §8. As seeded (M4 S4.03, context `partner`, editable): **Partner owner** (portal, business, brands, locations, sign agreements, bank account, team), **Business manager** (portal, business, brands, locations), **Partner finance** (portal, bank account), **Cashier** and **Developer** (portal only until M5 and M7). |
| Member | Self | Member app |
| Family member | Self | Deals, member prices and their own orders. Not the member's wallet, history, card, messages or settings. As built (S3.18): standing `Family` from `MemberAccess::standing()`; the Card tab shows only the member's first name, Me shows a "Family member" badge and none of the member's rows, and `member.verified` pages (family, invite) answer 403. Later wallet, history and inbox pages must refuse `Family` explicitly. |

Refunds above a limit (setting) and all payouts (partner, union revenue share, programme) need a second approver who is not the person who asked for the payout.

## 4. Application security

| Threat | Control |
|---|---|
| XSS | Blade escaping everywhere. Rich text sanitised on save with an allowlist (no scripts, no inline handlers, no `style` except allowed properties). Admin template syntax is not Blade (CONFIGURATION.md §6). |
| Content injection | Content Security Policy with nonces, `frame-ancestors 'none'` (except allowed embeds), no inline scripts without nonce. Strict headers: HSTS, `X-Content-Type-Options`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera only on the cashier and payslip screens). |
| CSRF | Laravel CSRF on all state-changing web routes. Webhooks excluded and signature-checked instead. |
| SQL injection | Query builder and Eloquent bindings only. `DB::raw` with user input is banned (Larastan rule). |
| Mass assignment | `$fillable` only, never `$guarded = []`. Data objects into Actions. |
| File uploads | Size limits, MIME sniffing (not extension), images re-encoded to WebP (strips metadata and payloads), PDFs only where needed, no user-uploaded SVG or HTML, private disk for documents, filenames replaced with ULIDs. As built (M3 S3.03, ADR-033): uploads are native multipart forms to CSRF-protected controller routes (no Filament or Livewire upload); every file has a `media` row with an owner, purpose and expiry and is stored on the private disk under `{purpose}/{Y}/{m}/{ulid}.{ext}`; it is served only by a route that checks the owner's policy, behind a 5-minute signed URL, with `no-store`, `nosniff` and a sandbox CSP (`PrivateFileResponse`); the framework's signed storage route is off; `PurgeExpiredMedia` deletes expired files daily and logs counts only. Size and type limits are registered settings per upload (member lists S3.04, payslips S3.09). Payslip photos as built (S3.09, THREAT-MODEL T9): at most `members.payslip.max_mb` (5); the type is sniffed with `finfo` and only JPEG, PNG and WebP are taken (HEIC, PDF, SVG, GIF and anything else are refused); the header is read before decoding (each side at least 300 px, at most 40,000,000 pixels); gd decodes it, applies the JPEG orientation (`exif`, in the image since S3.09), scales the long side to at most 2000 px and encodes WebP at quality 80 (`Modules\Members\Support\PayslipImage`), so EXIF, GPS, comments and trailing bytes are gone and nothing of the original is kept; it is stored as `payslip/{Y}/{m}/{ulid}.webp` with the verification as owner and shown only on the union review page through `GET /union/{tenant}/payslips/{verification}` (`signed`, 5 minutes, `members.approvals.manage` at the member's organisation, otherwise 404), inline, `no-store`. File names and contents are never logged. |
| SSRF | Partner webhook URLs must be HTTPS, resolve to public IPs (private, loopback and link-local ranges blocked, checked again at send time), no redirects followed. |
| Open redirects | Redirect targets checked against an allowlist of own hosts. |
| Brute force and abuse | Rate limits per route group (sign-in, codes, checkout, code checks by cashiers, API), with lockouts and alerts. |
| Enumeration | Same response for "phone not found" and "code sent". Rotating offer codes not guessable (TOTP from per member-offer secrets). |
| Fraud | Velocity limits on purchases, referrals (one reward per confirmed member, device and phone checks), redemptions (per member per day per offer). One review per redemption, moderated before it shows. Family member limits per member. Alerts for unusual patterns to the finance queue. |
| Dependencies | `composer audit` and `npm audit` in CI, weekly dependency update PRs, lockfiles committed. |
| Secrets | Only in Coolify environment variables. Integration credentials encrypted in the database with `APP_KEY`-derived keys. Key rotation documented (DEPLOYMENT.md §9). |

### Platform integrity
- Installer protected by `INSTALL_TOKEN` and disabled after setup (THREAT-MODEL T1).
- Audit log is append-only at the database level and hash-chained; `audit:verify` detects changes (T19).
- CSP with per-request nonces and Livewire CSP-safe mode, so `unsafe-eval` is never allowed (ADR-014).
- Supply chain: pinned CI actions, Dependabot, `composer audit`, `npm audit`, secret scanning, container image scanning (T20, T21).
- Production refuses destructive database commands and refuses to boot with debug on or keys missing.

## 5. Data protection (Nigeria)

The platform is a data controller under the **Nigeria Data Protection Act 2023 (NDPA)** and the **NDPA General Application and Implementation Directive 2025 (GAID)**. With more than 50,000 members expected, plan for the highest registration and audit tier. Legal counsel must confirm the points below before launch.

| Duty | How we meet it |
|---|---|
| Registration and annual compliance audit | Register with the Nigeria Data Protection Commission (NDPC). Annual compliance audit report through a licensed audit service provider. |
| Data Protection Officer | Appoint a DPO. Contact shown in the privacy notice and help centre. Semi-annual report feeds the record of processing. |
| Record of processing activities | Kept in the admin panel (Compliance → Processing records), generated from module declarations of what data each module holds and why, then reviewed by the DPO. |
| Lawful basis | Contract (account, purchases), legitimate interest with a written assessment (fraud prevention, service messages), consent (marketing, sharing contact with partners, payslip processing). |
| Data protection impact assessment | Required before launch (financial services, e-commerce, large-scale processing, vulnerable people). Template in `docs/` once written; repeat for major new features. |
| Privacy notice | Plain language, all five languages, layered (short summary, then full). Versioned; changes notified. |
| Consent | Not pre-ticked, granular, recorded with wording version in `consents`, as easy to withdraw as to give. As built (S3.09): `consents` is append only (a trigger refuses updates; a withdrawal is a new row with `granted` false); `RecordConsent` writes a row only when the value changes; the version is the first 12 hex characters of the sha256 of the English line and sub-line after admin overrides (`ConsentWording`), so changed wording gets a new version. The payslip checkbox records purpose `payslip` (source `payslip`) before the photo is stored. |
| Rights (access, correction, deletion, portability, objection) | Self-service in the member app (download my data, delete my account, preferences) plus a request flow tracked in `data_requests` with a due date (setting, 30 days default). As built (S3.20): Me → Choose what we send you ticks the three message choices as they stand and records each change as a new `consents` row (source `settings`), so withdrawing is as easy as giving. Me → Your data: **Download my data** (one a day, after a fresh code check) records an `export` request and builds a JSON file on the `bulk` queue holding only the requester's own data (account, membership with their full staff number, verifications without photos, consents, devices without addresses, family members they added, referral counts, their data requests), stored privately for `members.privacy.export_keep_days` (7) and downloaded only by its owner as a no-store attachment after a fresh check; a text says it is ready (no link). No CSV is produced. **Ask us to correct something** (fresh check, at most 3 open) stores the words encrypted; Compliance (`members.data_requests.manage`) answers it in Admin → People → Data requests (Mark in progress, Complete or Refuse with a reply), the member is texted to open the app and reads the reply on Your data. Every request, file, download and decision is audited (`members.data_request.*`, meta `type` only). Who can see my data is a plain-language page with the retention periods read from settings. |
| Breach notification | Incident runbook: contain, assess, notify the NDPC within 72 hours of becoming aware where required, and tell affected people without undue delay where there is high risk. Breach log in admin. |
| Vulnerable people | GAID names people in financial difficulty and with low digital literacy. Plain language, no dark patterns, no pressure selling, extra care in hardship programmes (applications visible only to named reviewers). |
| Cross-border transfer | If the server or any provider is outside Nigeria, this is a cross-border transfer. Use providers with adequate safeguards and contracts, list them in the privacy notice, and keep a transfer record. Prefer providers that can store data in Nigeria or Africa where cost allows (DECISIONS.md, open question Q6). |
| Processors | Data processing agreements with every provider holding personal data (payments, SMS, email, WhatsApp, checks, storage, hosting). |

## 6. Data minimisation and retention

| Data | Kept for (default, setting) |
|---|---|
| Payslip photos | Deleted 30 days after the verification decision. As built (S3.09): `ApproveMember` and `RejectMember` set the photo's `expires_at` to the decision time plus `members.verification.payslip_retention_days` (30, 1–90); a newer proof withdraws the open one and its photo expires at once; `PurgeExpiredMedia` (daily 02:10 Lagos) deletes the file and its row, and the verification keeps no link (`evidence_media_id` null on delete). A union can turn payslip proof off (`members.verification.payslip_enabled`, platform + union, lockable) |
| Member list uploads (raw rows) | As built (S3.05): rows deleted at once when the next list is put into use (the old list becomes `replaced`) or the list is discarded; the file expires then too, and otherwise `members.lists.file_keep_days` (30) after it is read. Only the union's own screens show the file name; the report shows row numbers and problem names, never cell values. The union is reminded to upload a fresh list every `members.lists.reupload_months` (6) |
| Sign-in codes | 24 hours |
| Orders, payments, ledger, invoices | 6 years after the transaction year (tax and accounting), then deleted |
| Partner business check records | 6 years after offboarding |
| Help requests | 3 years after solved |
| Raw analytics events | 13 months; roll-ups have no personal data |
| Audit logs | 6 years |
| Inactive member accounts | Warned at 23 months of inactivity, deleted or anonymised at 24 months. As built (S3.21): `WarnAndRemoveInactiveAccounts` (daily 04:40 Lagos) reads `members.privacy.inactive_warn_months` (23) and `members.privacy.inactive_delete_months` (24); unused since = `last_seen_at` (every sign-in) or `created_at`; the text goes once per unused spell, and an account is removed only when warned at least 30 days before. Member accounts only; staff, union and partner users are never touched. Removal is the same as a deletion (below), audited as `system` |
| Deleted accounts | Personal fields anonymised within 30 days; money records kept with a pseudonymous ID. As built (S3.21): "Delete my account" needs a fresh code check; the account stops at once (status `deleted`, every device signed out, this browser signed out, an open proof withdrawn, family access ended, joined referrals voided) and a `delete` data request is recorded. `AnonymiseDeletedAccounts` (daily 04:10 Lagos) runs `AnonymiseAccount` for every received request: what it clears is listed in DATA-MODEL (Anonymisation). The user row, member ID and card number stay as pseudonymous references. Audit rows are never changed: they never hold names, phone numbers or staff numbers (only ids, reasons and the request's address and browser), so they stay for their 6 years pointing at the anonymised user id, and `audit:verify` still passes |
| Backups | 30 days rolling (deletions take effect in backups when they expire) |

A daily job enforces retention and logs what it removed (counts only).

## 7. Encryption

- TLS 1.2+ everywhere (Cloudflare to origin with a strict, valid certificate).
- Database disk encryption where the VPS provider offers it. Backups encrypted before upload.
- Column encryption (🔒 in DATA-MODEL.md) for staff numbers, TIN, bank account numbers, 2FA secrets, programme answers, form submissions, webhook secrets.
- Exact-match lookup on encrypted values through HMAC hashes with a separate key.

## 8. Logging and audit

- Audit log (append only) for: sign-ins by staff and partners, role and permission changes, settings changes, impersonation, exports, refunds, payouts, bank account changes, verification decisions, partner decisions, data requests, broadcasts sent.
- Application logs never contain personal data, tokens, codes or full phone numbers (masked: `0803****756`). A log processor enforces masking and a test checks it.
- Exports of personal data need the `*.export` permission, re-authentication and are audited. Large exports need compliance approval (setting).

## 9. Before launch

- [ ] DPIA completed and signed by the DPO
- [ ] NDPC registration done
- [ ] Privacy notice, terms, partner and union agreements reviewed by counsel
- [ ] Processor agreements signed
- [ ] External penetration test, findings fixed
- [ ] Restore drill from backup completed and timed
- [ ] Incident and breach runbook tested in a tabletop exercise
- [ ] Rate limits and fraud rules load-tested

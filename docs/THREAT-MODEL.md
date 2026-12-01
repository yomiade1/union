# Threat model

What we protect, who might attack it, and the controls that stop them. Review at the end of every milestone and before launch. Controls are linked to the milestone that builds them.

## 1. What we protect

| Asset | Why it matters |
|---|---|
| Member personal data (phone, name, union, staff number, payslips) | Workers' privacy; NDPA duties; scam target |
| Money flows (payments, refunds, payouts, credits, group buy funds) | Direct theft |
| Partner business data and bank accounts | Payout fraud |
| Staff and owner accounts | Full platform control |
| Configuration (settings, templates, site, roles) | Can redirect money or messages, deface the site |
| Messaging channels (SMS, email, WhatsApp) | Phishing members in our name; cost abuse |
| Audit log | Evidence; must not be altered |
| Union member lists | Bulk personal data |

## 2. Who might attack

| Actor | Likely goal |
|---|---|
| Outside attacker | Data theft, account takeover, defacement, ransom |
| Fraudster posing as a member | Free credits, referral rewards, discounts without membership |
| Fraudster posing as a partner | Fake business to collect payouts or member data |
| Dishonest cashier or partner staff | Fake redemptions, reuse of codes |
| Compromised or careless staff | Data export, refunds to self, config changes |
| SMS pumping operator | Run up code-sending costs |
| Scammer outside the platform | Pretend to be us to members (phishing) |

## 3. Threats and controls (STRIDE)

| # | Threat | Surface | Control | Built in |
|---|---|---|---|---|
| T1 | Someone claims a fresh deploy before the owner | Installer | `INSTALL_TOKEN`, lock after install, throttling | M1 S1.15 |
| T2 | Staff account takeover | Admin | Argon2id, breached-password check, required MFA, lockout, IP allowlist option, new-device email, sign-in audit | M1 S1.10, M2 (M4 close review: the authenticator requirement now also covers module routes of all three panels, such as uploads, downloads and the partner bank form; a test checks every signed-in panel route) |
| T3 | Member account takeover (SIM swap, code theft) | Member app | Codes hashed, short-lived, limited attempts; new-device notice; sensitive actions re-check; "We will never call for this code" | M2 (built: codes S2.04; trusted devices, new-device text and notice, sign out one or everywhere S2.06; optional app PIN with lockout S2.07; member pages sent no-store S2.13. Sensitive-action re-checks arrive with the actions, M3 on; as built S3.20: downloading my data, asking for the file and asking for a correction need a text-message code for the member's own phone entered in the last `members.reauth_minutes` (10), with the sign-in code limits; a code that resolves to another account ends the session) |
| T4 | Cross-union or cross-partner data leak | All scoped data | Single scoping layer, policies, mandatory scope-leak tests per resource | M2 onward (built: `OrgScope`, `OrgAccess`, `assertCannotSeeAcrossScope` for `organisations` and `org_user` S2.09; union portal tenant checks S2.10; scope review S2.13, ADR-028; M3: `members`, `member_lists`, `member_list_rows`, `member_verifications` use `BelongsToOrganisation` with scope-leak tests; `consents`, `data_requests`, `dependants`, `referrals` and payslip `media` have no organisation and are read only through their owner (404 otherwise); every union portal page and route is checked against another union's records in the M3 close review; M4: `partners`, `partner_brands`, `partner_locations`, `partner_user`, `partner_access_requests`, `partner_requirements`, `partner_checks` and `location_imports` use `BelongsToPartner` (`PartnerScope`, ADR-037) with `assertCannotSeeAcrossPartners` tests; `bank_accounts` and `agreement_acceptances` are read only through their partner inside the tenant; partner roles live on `partner_user`, never count on the platform or in a union, and staff permissions never pass `PartnerAccess`; every partner portal page and module route answers 403 or 404 for another partner (M4 close review, and the S4.25 smoke: a Cashier got 403 on the task, documents, brands, locations, bank and team pages)) |
| T5 | Privilege escalation through roles | Admin, portals | Permissions declared in code, Owner-only role edits, re-auth, audit | M1 S1.10–S1.11 |
| T6 | XSS through editable content | Site builder, templates, articles | Escaping, HTML sanitiser allowlist, safe template syntax, CSP with nonces and no `unsafe-eval` | M1 S1.09, M8, M9, M10 |
| T7 | CSRF, clickjacking | Web | Laravel CSRF, `frame-ancestors 'none'`, SameSite cookies | M1 S1.09 |
| T8 | SQL injection | All | Bindings only, `DB::raw` banned in modules (arch test) | M1 S1.03 |
| T9 | Malicious uploads | Payslips, documents, images | MIME sniffing, re-encoding, private disk, no SVG/HTML uploads, signed short-lived URLs | M3 (as built: payslips sniffed, size and pixel limits checked before decoding, re-encoded to WebP without metadata, S3.09; member lists sniffed as CSV or XLSX, row, column, cell and unpacked-size limits, no DTD or entities, S3.04 and S3.06, ADR-032; files only on the private disk, served through owner-checked routes with no-store, nosniff and a sandbox CSP, payslips behind 5-minute signed URLs, ADR-033), M4 (as built S4.12, ADR-041: partner documents sniffed with finfo, PDFs must start `%PDF-` and are never opened or rendered on the server, photos re-encoded to WebP by `ImageProcessor`, HEIC, SVG, HTML, Office files and zip refused; private disk, client file names never stored; attachment-only downloads through 5-minute signed URLs for the partner and for staff with `partners.checks.view`, each audited; the app's CSP no longer overwrites a private file's sandbox policy; logos S4.18: JPEG, PNG or WebP only, sniffed, re-encoded to 128 and 256 px WebP squares, served from `/m/{ulid}/{variant}` without cookies, 404 once the row expires (M4 close review); location imports S4.21: CSV or XLSX sniffed with the M3 limits, kept 24 hours, never served back; agreement copies S4.23: made on the server from escaped text, attachment-only through 5-minute signed URLs) |
| T10 | SSRF through partner webhooks | API | HTTPS only, public IPs only (checked at send time), no redirects | M7 |
| T11 | Payment tampering, double spend | Checkout, webhooks | Server-side amounts, provider verification, signed webhooks, idempotency keys, ledger balance constraint, reconciliation | M6 |
| T12 | Payout fraud through bank account change | Partner portal | Owner only, MFA, 24-hour cooling-off, emails to all owners, payouts held, account name match | M4, M7 (as built M4 S4.17, ADR-043: only people with `partners.bank.manage` (Partner owner, Partner finance), behind the authenticator (also on the bank form's own route since the M4 close review), the password asked again on every save, `bank-account` rate limiter, account number encrypted with a keyed hash and shown only as the last 4 digits, the bank's account name shown only once verified (M4 close review), name match with a score and a bank-letter fallback for review, an email on every change to everyone who can change it and the contact email, and changes only before going live. Cooling-off and held payouts arrive with payouts in M7.) |
| T13 | Fake partners | Onboarding | CAC/TIN/bank checks, review, two-person approval for higher risk, health score. As built (M4): checks through the driver with a document fallback (S4.14–S4.17; since the M4 close review not usable as a lookup: one answered NIN check per task until staff reset it, the owner's name fixed after it, a daily cap per person as well as per partner, a review flag after repeated not-found answers, and the bank's account name shown only once verified), duplicate flags (phone, name, CAC; the name and restricted-word checks run again when the trading or legal name changes, M4 close review), restricted categories and words; staff-assisted partners (S4.24) are marked `assisted`, record who set them up and when the owner took over, never let staff sign the agreement, and audit every waiver | M4–M5 |
| T14 | Code sharing and fake redemptions | Offers | Rotating TOTP codes, per-member limits, location-bound cashier accounts, reversals audited, anomaly alerts | M5 |
| T15 | Referral and credit abuse | Wallet | One reward per verified member, device and phone checks, velocity limits, credits not withdrawable | M3 (as built S3.19: one referral row per person ever (unique referred user); own code ignored; the referrer must be confirmed; a shared device hash between referrer and referred records the row as void `same_device`; more than `members.referral.max_per_month` rows in a Lagos month are void `cap`; a referrer who lapses voids their joined rows; codes are random (no names in URLs), the link answers the same for every code and is limited to 30 a minute per address; the reward is only recorded, never posted), M6 (post rewards after the first purchase, credits not withdrawable) |
| T16 | SMS pumping | Sign-in | Per-phone, per-IP, per-range limits, prefix blocklist, daily caps, spend alerts | M2 (built in S2.03 and S2.04: allowed regions and mobile-only, per-phone daily cap, per-IP hourly and per-/24 or /48 daily limits, SMS daily cap with a notice to staff. Behind Cloudflare the per-IP and per-range limits need the real client address: open question Q16) |
| T17 | Phishing in our name | Members | Consistent sender IDs, DMARC enforcement, no links in code SMS, help article on scams | M2 (built: one sender ID setting, no links in the code or new-device texts, "We will never call" in both), M8 (DMARC, scam article) |
| T18 | Insider data export | Admin | Export permission, re-auth, compliance approval for large exports, audit, masked lookups | M3 (as built S3.20: staff see data requests with `members.data_requests.manage` (Compliance) only, the member's phone masked, the correction text only on the view page; staff never download a member's file (only its owner can, after a fresh code check, as a no-store attachment); every request, file, download and decision is audited without the member's words), M10 |
| T19 | Audit tampering | Audit log | Append-only trigger, hash chain, `audit:verify`, backups | M1 S1.07 |
| T20 | Secrets leak | Repo, logs | Secret scanning in CI, env-only secrets, encrypted credentials, log masking | M1 S1.04, S1.06 |
| T21 | Vulnerable dependency or image | Build | `composer audit`, `npm audit`, Dependabot, image scanning, pinned actions | M1 S1.04, S1.16 |
| T22 | Denial of service | Public endpoints | Cloudflare, rate limits per route group, queues for heavy work, page cache | M1 S1.09, M10 |
| T23 | Data loss | Database, files | Hourly backups, versioned buckets, quarterly restore drill | M1 S1.16, M10 |
| T24 | Broadcast abuse (spam to members) | Messaging | Approval rules, frequency caps, quiet hours, spend caps, suppressions | M8 |
| T25 | Someone with a member's phone or a spoofed number spends through USSD | USSD menu | App PIN on every spend step, lockout after 5 tries, wallet balance only, per-day spend limit, signed provider callbacks, off by default | M8 |
| T26 | Family member access used to share benefits widely | Members | Limit per member (setting), phone must be unique across members, no access to wallet or card, removal ends sessions, unusual counts flagged | M3 (as built S3.18: `members.family_max` per union, live rows count; `members.family_adds_per_day` tries a day (M3 close review); partial unique index on the phone hash for live rows; a member's own phone or a member's phone refused; standing `Family` never shows the card, wallet, history, messages or settings; removal and the member lapsing or being rejected sign out every device of the family user. Flagging unusual counts waits for the fraud alerts in M7.) |
| T27 | Fake or paid-for reviews; partners pressuring members | Reviews | One review per confirmed redemption, moderation before publishing, first name only, partner reply moderated, reports feed health | M5, M7 |
| T28 | Programme payout fraud (false application, insider approval) | Programmes | Eligibility rules, named reviewers, second approver who is not the requester, account name match, ledger entries, audit, off by default | M10 |
| T29 | Tiered group buy price manipulated by fake joins | Group buys | Paid orders only count towards a tier, refunds reverse the count, final price fixed at close inside one transaction | M7 |
| T30 | A brand change used to pass off as another organisation | Admin | `core.brand.manage` permission, re-authentication, audit with before and after, email to all owners | M1 |

## 4. Security tests every milestone must add

- Permission denied for every new action, page and API route.
- Scope leak test for every scoped model (helper from M2: `$this->assertCannotSeeAcrossScope(Model::class, fn (Organisation $org) => ...)` in `tests/Concerns/OrgScopeAssertions.php`; it checks tree, a branch's tree, denied and none).
- Rate limit test for every new public or sign-in endpoint.
- Input validation test for every upload.
- Audit entry test for every admin, money or config change.
- Masking test where new personal data fields are logged or shown in lists.

## 5. Reviews

- M4 close (S4.25): the threat table was reviewed for M4 changes (T2, T4, T9, T12, T13 updated) against SECURITY.md and ADR-037 to ADR-043: partner scope on every partner model and portal page, documents, logos and import files, the bank account, fake partners, and personal and business identifiers (TIN, CAC, NIN, account numbers, director names, contact details) in URLs, logs, queued jobs and audit rows. Found and fixed before the close (DECISIONS "M4 close review"): module routes without the authenticator requirement; staff able to change any partner's brands and locations; expired public images still served and every logo cached for a year; a free Dojah address that could send the secret key and numbers anywhere; name checks skipped when a partner renamed itself; the duplicate check naming the business behind any phone; identity checks usable as lookups; and the apply form telling whether an email had an account. Found in the S4.25 smoke and sweep and fixed: setup-env failing on a fresh clone, the confirm page scrolling sideways at 200% text, a 32 px table cell target. The smoke's audit rows, logs and request paths held no full phone number, email, TIN, CAC or account number. Left open: Q20 (Termii's free address).
- M3 close (S3.22): the threat table was reviewed for M3 changes (T4, T9, T15, T18, T26 updated) against SECURITY.md and ADR-030 to ADR-036: scope leaks on every new model and union portal page, private files, personal data in URLs, logs, queued jobs and audit rows, uploads, the service worker, family and referral abuse, export contents and anonymisation. Found and fixed: the family form could be used to send many texts and to test which numbers belong to members (now `members.family_adds_per_day`, refused tries counted); anonymisation left the verification's link to the union's list row and stored database sessions (now cleared). Left open: Q18 (the family refusal still says a number belongs to a member), Q19 (address and browser in a deleted person's audit rows).
- M2 close (S2.13): the threat table was reviewed for M2 changes (T3, T4, T16, T17 updated). Found and fixed: member pages were sent `no-cache` and could be kept in the back-forward cache (now `no-store`). Left open: Q16 (client address behind Cloudflare), Q17 (a cap on union applications across all addresses).

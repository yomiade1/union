# M2 — Identity and organisations

**Status:** approved (in advance)
**Goal:** members sign in with a phone number and a text-message code on a device they can see and sign out of, the organisation tree exists with settings that cascade and lock by level, union admins reach their own union in the union portal and nothing else, and the member app has its shell (installable, five tabs, offline bar, welcome and language).

**Covers:** MEM-01, MEM-11, ORG-01, ORG-02, CFG-01 (union, council and branch scopes), CFG-05 (organisation roles), and the M2 parts of PLT-01 (SMS test in the installer), PLT-03 (language on the welcome screen) and PLT-04 (SMS status on the health page). UNI-01 gets its portal and a placeholder dashboard only (figures arrive with members in M3).
**Target week:** 7 Dec – 11 Dec 2026.
**Assumes:** M1 merged (`053b34d`); ADR-004 (Filament for panels), ADR-009 (single database scoped by organisation), ADR-014 and ADR-023 (CSP-safe Livewire and Filament: native selects, no JavaScript select or file upload in panels), ADR-020 (two environments); the open-question defaults in [DECISIONS.md](../DECISIONS.md) (Nigeria only, naira only). New decisions recorded with this plan: ADR-025 (first SMS driver), ADR-026 (member devices and sessions), ADR-027 (organisation tree), ADR-028 (organisation roles and scope).

Follow the execution protocol in [README.md](README.md) for every slice. Do the slices in order. Commands are written without a prefix; run each through `scripts/run.sh` ([DEVELOPMENT.md](../DEVELOPMENT.md)), except `git` and `bash scripts/*.sh`.

**Must-have slices:** S2.01–S2.06, S2.08–S2.13. **Can-follow slice:** S2.07 (app PIN; optional for members, still inside M2).

**Order changes from the outline, with reasons.** Outline item 1 is split: the SMS channel (S2.01) comes first, the installer's test-send step (S2.03) comes after the phone utilities (S2.02) because the test number is parsed with them. Outline item 3 is split into the code logic (S2.04) and the screens (S2.05); outline item 4 into devices and the security screen (S2.06) and the app PIN (S2.07). Outline items 7 and 8 swap (S2.10 portal shell, S2.11 applications and onboarding): the invited union admin lands in the portal, and the agreement step is a portal page. Every outline item stays in M2.

## Names used across slices

| Thing | Name |
|---|---|
| New modules | `Messaging` (key `messaging`, S2.01), `Orgs` (key `orgs`, S2.08), `Members` (key `members`, S2.12). Each made with `module:make`, each with `lang/{en,pcm,ha,yo,ig}`. |
| Member routes (main host) | `/welcome`, `/sign-in`, `/sign-in/code`, `/sign-out`, `/app`, `/app/deals`, `/app/card`, `/app/wallet`, `/app/me`, `/app/me/security`, `/app/me/security/pin`, `/app/unlock`. Member app hosts on their own domain are not in M2. |
| Member route middleware group | `member-app` (registered in `IdentityServiceProvider`). S2.05: `['auth', 'member']`. S2.06: `['member.restore', 'auth', 'member', 'member.device']`. S2.07 appends `app.pin`. |
| Union portal | Filament panel `union`, path `/union` (or the host in `core.hosts.union`), tenant `Organisation` by `ulid`. |
| Test helpers (added to `tests/TestCase.php`) | `fakeSms(): FakeSmsDriver` (S2.01), `member(array $attributes = []): User` (S2.05), `asMember(?User $user = null): User` (S2.06), `organisationTree(): array` (S2.08), `orgUser(Organisation $org, array $permissions): User` and `asUnionAdmin(Organisation $org, array $permissions = []): User` (S2.09/S2.10), `assertCannotSeeAcrossScope(string $model, Closure $make)` (S2.09, via `tests/Concerns/OrgScopeAssertions.php`). |
| Migration dates | `2026_12_07_*` onwards, one date per slice, numbered `000001` up. |

## Slice list

| ID | Slice | Depends on |
|---|---|---|
| S2.01 | SMS channel: interface, fake driver, Termii driver, daily cap | M1 |
| S2.02 | Phone utilities: E.164 parsing, formatting, `phone_hash` | S2.01 |
| S2.03 | Installer SMS test-send step and SMS health check | S2.02 |
| S2.04 | Sign-in codes: request, check, resend, limits, SMS pumping protection, WhatsApp hook | S2.03 |
| S2.05 | Sign-in screens: phone number (error summary), enter the code; member accounts | S2.04 |
| S2.06 | Member sessions and devices: trusted device, device list, sign out one or everywhere, new-device notice | S2.05 |
| S2.07 | App PIN (MEM-11): set, unlock, lockout, forgot PIN | S2.06 |
| S2.08 | Organisation tree, organisations as setting scopes, cascade with locks in the admin panel | S2.07 |
| S2.09 | Organisation-scoped roles, `org_user`, `OrgAccess`, `OrgScope`, scope leak helper | S2.08 |
| S2.10 | Union portal panel shell, organisation switcher, dashboard placeholder | S2.09 |
| S2.11 | Union applications and onboarding: form, admin invite, agreement acceptance placeholder | S2.10 |
| S2.12 | Member app shell: manifest, service worker, top bar, five tabs, offline bar, welcome and language, theme choice | S2.11 |
| S2.13 | Milestone close: regression, docs, tag | S2.12 |

---

## S2.01 SMS channel: interface, fake driver, Termii driver, daily cap

**Goal:** the platform can send a text message through a driver chosen in settings. Tests use a fake that records messages; nothing touches the network. Termii is the first real driver (ADR-025).

**Create**
```
modules/Messaging/** (module:make Messaging)
modules/Messaging/module.php
modules/Messaging/src/MessagingServiceProvider.php
modules/Messaging/src/Settings/Schema.php
modules/Messaging/src/Sms/SmsDriver.php              interface
modules/Messaging/src/Sms/SmsMessage.php             readonly: to (E.164), text, route
modules/Messaging/src/Sms/SmsRoute.php               enum: Transactional, Marketing
modules/Messaging/src/Sms/SmsResult.php              readonly: sent, providerRef, error
modules/Messaging/src/Sms/SmsDeliveryReport.php      readonly: providerRef, status (delivered, failed, unknown)
modules/Messaging/src/Sms/SmsManager.php             Illuminate\Support\Manager
modules/Messaging/src/Sms/SmsSender.php              the only entry point for sending
modules/Messaging/src/Sms/SmsNotConfigured.php       exception
modules/Messaging/src/Sms/SmsCapReached.php          exception
modules/Messaging/src/Sms/SmsChannel.php             Laravel notification channel (toSms)
modules/Messaging/src/Sms/Drivers/FakeSmsDriver.php
modules/Messaging/src/Sms/Drivers/TermiiSmsDriver.php
modules/Messaging/src/Jobs/SendSms.php
modules/Messaging/src/Console/SmsFakeOutboxCommand.php   sms:fake-outbox
modules/Messaging/lang/{en,pcm,ha,yo,ig}/messaging.php
```

**Change**
- `tests/TestCase.php`: `setUp()` calls `Http::preventStrayRequests()` and binds the fake SMS driver; add `fakeSms(): FakeSmsDriver` (returns the bound instance).
- `docs/INTEGRATIONS.md` §4: the interface as built, Termii as the first driver, the settings, the daily cap.
- `docs/CONFIGURATION.md` §14: the `messaging.sms.*` settings.

**Spec**
- Manifest: `name: Messaging`, `requires: [Core]`, `can_disable: false` (sign-in needs it), `providers`, `settings`, `permissions: []`. The provider registers `SmsManager` and `SmsSender` as singletons and the `sms:fake-outbox` command.
- `SmsDriver`:
  ```php
  public function name(): string;
  public function send(SmsMessage $message): SmsResult;          // never throws for a provider refusal; returns sent=false
  public function parseDeliveryReport(Request $request): ?SmsDeliveryReport; // null when the signature or body is not valid
  public function health(): HealthResult;                          // Modules\Core\Health\HealthResult
  ```
- `SmsMessage`: constructor checks `to` matches `/^\+[1-9][0-9]{7,14}$/` (S2.02 adds full parsing at the callers) and `text` is 1–480 characters; otherwise `InvalidArgumentException`.
- `SmsManager extends Manager`: `getDefaultDriver()` returns `setting('messaging.sms.driver')`. `createFakeDriver()`, `createTermiiDriver()`. In production the fake driver is refused: `driver()` throws `SmsNotConfigured` when the default is `fake` and `app()->isProduction()`.
- `SmsSender`:
  - `send(string $toE164, string $text, SmsRoute $route = SmsRoute::Transactional): SmsResult` — throws `SmsNotConfigured` (see above) or `SmsCapReached` when today's count (Africa/Lagos day) has reached `messaging.sms.daily_cap`. The count lives in cache key `messaging:sms:count:{Y-m-d}` (expires after 2 days) and goes up by 1 only when the driver returns `sent=true`.
  - `available(): bool` — false when `SmsNotConfigured` or `SmsCapReached` would be thrown.
  - Writes one log line per send: `sms.sent` or `sms.failed` with `driver`, `route`, `to` masked (`Mask::phone`), `provider_ref`, `error`. Never the text.
- `SendSms` job: `implements ShouldQueue, ShouldBeEncrypted` (the text holds codes), carries `to`, `text`, `route` (no models), queue set by the caller, `tries = 3`, `backoff = [5, 30]`, retries only when `SmsResult::$sent` is false with error `timeout` or `http_5xx` (it throws `SmsSendFailed` so the queue retries with the backoff); other failures are not retried, and `SmsNotConfigured` or `SmsCapReached` fail the job at once.
- `SmsChannel` (notification channel): calls `$notification->toSms($notifiable)` (string) and `$notifiable->routeNotificationFor('sms')` (E.164), then `SmsSender::send`. A notifiable with no number is skipped.
- `FakeSmsDriver`: keeps sent messages in memory (`sent(): list<SmsMessage>`), and outside testing also in cache key `messaging:sms:fake_outbox` (last 20, 1 hour) for local sign-in. `assertSentTo(string $e164, ?Closure $check = null)`, `assertNothingSent()`, `assertSentCount(int)`, `failNext(string $error = 'fake')`. `health()`: ok outside production with message key `messaging.health.sms.fake`.
- `TermiiSmsDriver` (Laravel HTTP client, `timeout` = `messaging.sms.timeout_seconds`, no retries inside the driver):
  - `send`: `POST {base_url}/api/sms/send` with JSON `{"api_key", "to" (E.164 without "+"), "from" (sender ID), "sms", "type": "plain", "channel": "dnd" for Transactional or "generic" for Marketing}`. HTTP 200 with a `message_id_str` or `message_id` → `sent=true, providerRef` (that id as a string); HTTP 200 without either → `error=no_message_id`. The `dnd` channel must be turned on for the account by Termii. Missing API key or sender ID → `sent=false, error=not_configured` with no request. Connection timeout → `error=timeout`; HTTP 5xx → `error=http_5xx`; other status → `error=http_{status}`. The response body is never logged.
  - `health`: `GET {base_url}/api/get-balance?api_key=…`. 200 → ok `messaging.health.sms.ok` with metrics `balance` and `currency`; connection error → failed `messaging.health.sms.unreachable`; 401 → failed `messaging.health.sms.rejected`; other → failed `messaging.health.sms.unreachable`. Not configured → failed `messaging.health.sms.not_configured`.
  - `parseDeliveryReport`: valid only when header `X-Termii-Signature` equals `hash_hmac('sha512', raw body, messaging.sms.termii.secret_key)` (`hash_equals`). Maps `message_id` and `status`, ignoring case (`DELIVERED` → delivered; `Message Failed`, `Rejected`, `Expired`, `DND Active on Phone Number` → failed; others, such as `Message Sent`, → unknown). No route is added in M2: delivery tracking arrives with the `deliveries` table in M8.
- Settings (`modules/Messaging/src/Settings/Schema.php`, platform scope, group `messaging.sms`, permission `core.system.manage`):
  | Key | Type | Default | Rules |
  |---|---|---|---|
  | `messaging.sms.driver` | Select | `fake` | `fake`, `termii` |
  | `messaging.sms.sender_id` | String | null | `regex:/^[A-Za-z0-9 ]{3,11}$/` |
  | `messaging.sms.termii.base_url` | Url | `https://api.ng.termii.com` | `url:https`. The owner copies it from their Termii dashboard. |
  | `messaging.sms.termii.api_key` | Secret | null | |
  | `messaging.sms.termii.secret_key` | Secret | null | for delivery report signatures |
  | `messaging.sms.timeout_seconds` | Integer | 5 | 1–30 |
  | `messaging.sms.daily_cap` | Integer | 2000 | 1–1000000. Sending stops for the day when reached (MESSAGING.md §8). |
- `sms:fake-outbox`: prints the fake outbox (time, masked number, text) in `local` only; in any other environment it prints "Only in local" and exits 1. It is how a developer signs in locally.
- Lang (`messaging.php`): `module.label` "Messages", settings labels, `health.sms.*` ("Test driver: text messages are not sent", "Text messages are not set up", "The provider refused the API key", "We cannot reach the text message provider").
- Security: credentials are Secret settings (encrypted, never shown). The message text is encrypted in the queue. No log line holds a full number or the text.

**Tests** (`modules/Messaging/tests/`)
| File | Cases |
|---|---|
| `Unit/SmsMessageTest.php` | accepts E.164 · rejects a local number · rejects empty and over-480 text |
| `Feature/FakeSmsDriverTest.php` | records messages · `assertSentTo` with a check · `failNext` returns sent=false once |
| `Feature/TermiiSmsDriverTest.php` | (`Http::fake`) posts the documented JSON with channel `dnd` for transactional and `generic` for marketing · returns the `message_id` · not configured sends no request · timeout and 5xx and 400 map to the error codes · health ok with balance, 401 rejected · delivery report with a good signature parsed, bad signature null · no request leaves the test (`preventStrayRequests`) |
| `Feature/SmsSenderTest.php` | uses the driver in `messaging.sms.driver` · fake refused in production (`SmsNotConfigured`) · daily cap reached throws `SmsCapReached` and `available()` is false · failed sends do not count · log line has the masked number and no text (log spy) |
| `Feature/SendSmsJobTest.php` | job is encrypted (`ShouldBeEncrypted`) · retried on timeout, not on `http_400` |
| `Feature/SmsChannelTest.php` | a notification with `toSms` is sent to `routeNotificationForSms` · no number, nothing sent |
| `Feature/SmsFakeOutboxCommandTest.php` | prints in local · exits 1 in production |
| `Feature/MessagingModuleTest.php` | module registered, cannot be disabled |

**Verify**
```bash
composer dump-autoload                 # Modules\Messaging\ loads
php artisan platform:sync              # messaging settings synced, no errors
php artisan test --filter=Sms          # all pass
composer check                         # green; total test count up
```

**Gotchas**
- Checked against developers.termii.com in S2.01: the endpoints, JSON fields, the `X-Termii-Signature` HMAC SHA512 header and the base URL format (shown on each account's dashboard) match. Corrected here: the reply also has `message_id_str`, report statuses are upper case and include `Message Failed` and `DND Active on Phone Number`. Check Termii's current API reference for the field names, the base URL format and the signature header before writing the driver. If they differ from this spec, follow Termii's reference, keep the interface, and record the difference in PROGRESS.md notes.
- `Http::preventStrayRequests()` in `TestCase::setUp()` must not break M1 tests; none of them call out. If one fails, it was calling the network: stop and report.

**Commit:** `feat(messaging): SMS channel with fake and Termii drivers and a daily cap [S2.01]`

---

## S2.02 Phone utilities

**Goal:** one value object parses, formats, masks and hashes phone numbers, and the rest of the code uses only it.

**Create**
```
app/Support/Phone/PhoneNumber.php
app/Support/Phone/InvalidPhoneNumber.php
app/Support/Phone/Rules/PhoneNumberRule.php
```

**Change**
- `composer.json`: `propaganistas/laravel-phone` (allowlisted). First run `composer require --dry-run propaganistas/laravel-phone`; it must resolve against Laravel 13 and PHP 8.4. If it does not, **stop** (blocker): do not add `giggsey/libphonenumber-for-php` directly without an ADR.
- `app/helpers.php`: `phone_display(?string $e164): string`.
- `app/Support/Settings/SettingType.php`: `Phone`'s base rules become `string` and `new PhoneNumberRule(regions: [], mobileOnly: false)` (the E.164 regex is dropped from validation, because `UpdateSetting` validates before it casts and the regex would refuse `0803 412 7756`); `cast()` normalises a valid input to E.164 (so `0803 412 7756` is stored as `+2348034127756`), and leaves a value already in E.164 form unparsed.
- `modules/Identity/src/Models/User.php`: `phone(): ?PhoneNumber`, `setPhone(PhoneNumber $phone): void` (sets `phone_e164` and `phone_hash` together), `scopeWherePhone(Builder $query, PhoneNumber $phone)` (by `phone_hash`), `routeNotificationForSms(): ?string` (`phone_e164`). `phone_e164` and `phone_hash` stay out of `$fillable`.
- `modules/Core/lang/en/core.php`: `phone.invalid` "Enter a phone number like 0803 412 7756", `phone.region` "Enter a Nigerian mobile number", `phone.mobile` "Enter a mobile number. We cannot send a code to a landline."

**Spec**
- `PhoneNumber` (final, readonly; wraps libphonenumber through the package):
  - `parse(string $input, string $defaultRegion = 'NG'): self` — accepts spaces, dashes and brackets; `0803 412 7756`, `08034127756`, `8034127756`, `+2348034127756`, `2348034127756` and `+234 (0) 803 412 7756` all give `+2348034127756`. Throws `InvalidPhoneNumber` for anything libphonenumber does not call valid.
  - `tryParse(string $input, string $defaultRegion = 'NG'): ?self`, `fromE164(string $e164): self`.
  - `e164(): string`, `national(): string` (`0803 412 7756`, ui-copy.md §5), `international(): string` (`+234 803 412 7756`), `region(): string` (`NG`), `isMobile(): bool` (type MOBILE or FIXED_LINE_OR_MOBILE), `hash(): string` (`Hasher::hash($this->e164(), self::HASH_PURPOSE)`, `HASH_PURPOSE = 'phone'`), `masked(): string` (`0803****756`), `equals(self $other): bool`.
- `PhoneNumberRule implements ValidationRule`: `__construct(array $regions = ['NG'], bool $mobileOnly = true)`. Messages are the three `core.phone.*` keys above. An empty list of regions accepts any region.
- `phone_display('+2348034127756')` → `0803 412 7756`; null → `''`. Foreign numbers show in international format.
- Every later slice stores `phone_e164` and looks up by `phone_hash` through `PhoneNumber`. No other code formats or hashes phone numbers.

**Tests**
| File | Cases |
|---|---|
| `tests/Unit/PhoneNumberTest.php` | each input form above gives the same E.164 · `national()` and `international()` · `masked()` is `0803****756` · a Lagos landline (`0201 234 5678`) is not mobile · `0803` and `abc` throw · `+447400123456` has region GB (`+447700900123` is in Ofcom's drama range, which libphonenumber calls invalid) · `hash()` equals `Hasher::hash('+2348034127756', 'phone')` and differs from another purpose · `equals` |
| `tests/Feature/PhoneNumberRuleTest.php` | Nigerian mobile passes · landline fails with the mobile message · UK number fails with the region message · rubbish fails with the format message |
| `tests/Feature/PhoneSettingTest.php` | `brand.support_phone` saved as `0803 412 7756` is stored as `+2348034127756` · `+2340000000` rejected |
| `tests/Feature/PhoneMaskingTest.php` | a log message holding `+2348034127756` and `0803 412 7756` writes masked values |
| `modules/Identity/tests/Feature/UserPhoneTest.php` | `setPhone` fills both columns · `wherePhone` finds by hash · `phone_display` |

**Verify**
```bash
composer require --dry-run propaganistas/laravel-phone   # resolves
php artisan test --filter=Phone                          # all pass
composer check                                           # green
```

**Gotchas:** run the M1 settings tests before changing `SettingType::Phone`. If an existing test saves a phone number libphonenumber calls invalid, stop and report; do not edit the test. The mask regex in `Mask::PHONE` matches the national form without spaces; if `0803 412 7756` with spaces is not masked, extend `Mask::PHONE` (this slice owns that change) rather than the test.

**Commit:** `feat(core): phone number parsing, formatting, masking and hashing [S2.02]`

---

## S2.03 Installer SMS test-send step and SMS health check

**Goal:** the owner sets up text messages in the installer and sends a test (PLT-01), and the health page shows whether text messages work (PLT-04).

**Create**
```
modules/Core/src/Install/Steps/Sms.php
modules/Messaging/src/Health/SmsCheck.php
modules/Messaging/src/Notifications/SmsDailyCapReached.php
```

**Change**
- `modules/Core/src/Install/InstallWizard.php`: `STEPS = ['token', 'environment', 'owner', 'brand', 'mail', 'sms', 'finish']`; Livewire properties `smsProvider` (`termii` or `later`), `smsApiKey`, `smsSenderId`, `smsBaseUrl`, `smsTestPhone`; actions `saveSms()`, `sendSmsTest()`, `confirmSms(bool $received)`. The progress stored in session key `core.install` never holds the API key (it is saved as a setting at once).
- `modules/Core/resources/views/install/wizard.blade.php`: the SMS step (native select, password input for the key, `x-ui.field` for each field, the help key `core.install.wizard.sms`).
- `modules/Core/module.php`: help key `core.install.wizard.sms`.
- `modules/Core/src/Install/Steps/Mail.php`: drop "The SMS test arrives in M2" from the class comment.
- `modules/Core/src/Health/HealthRunner.php`: after its own list, also runs every class tagged `health.checks` in the container. `MessagingServiceProvider` tags `SmsCheck`.
- `modules/Messaging/src/Sms/SmsSender.php`: the first `SmsCapReached` of a day notifies (`Cache::add('messaging:sms:cap_notified:{Y-m-d}', …)`) every active staff user with `core.health.view` with `SmsDailyCapReached` (mail and database).
- `modules/Messaging/src/Settings/Schema.php`: `messaging.sms.test_skipped` (Boolean, default false, `core.system.manage`).
- `modules/Core/lang/en/core.php` (`install.sms.*`) and `modules/Messaging/lang/en/messaging.php` (health and notification copy). `docs/CONFIGURATION.md` §14 and `docs/DEPLOYMENT.md` (installer steps).

**Spec**
- `Sms` step:
  - `describe(): array{provider: string, sender_id: ?string, base_url: string, api_key_set: bool}` from settings.
  - `save(string $provider, ?string $apiKey, ?string $senderId, ?string $baseUrl): void` — `termii`: requires sender ID and base URL, and an API key unless one is already saved; saves `messaging.sms.driver=termii`, `sender_id`, `termii.base_url`, `termii.api_key` with `UpdateSetting` actor `installer`. `later`: saves `messaging.sms.driver=fake` and `messaging.sms.test_skipped=true`, then the wizard moves to Finish.
  - `sendTest(PhoneNumber $to): SmsResult` — sends `messaging.sms.test` (":brand: this is a test message. Text messages are set up.") now, not queued, through `SmsSender`. At most 3 test sends per installer session (session counter); each also counts against the `install` limiter (`NamedLimiter`).
  - `confirmSms(true)` saves `messaging.sms.test_skipped=false`; `confirmSms(false)` ("Skip for now") saves `true`. Both go to Finish. "Skip for now" is offered before and after a test send. The mail step's confirm and skip actions now go to `sms` instead of `finish`.
- `SmsCheck` (name `sms`): failed when `SmsNotConfigured` (fake in production, or Termii without key or sender ID) with message "Text messages are not set up. Members cannot sign in until you set them up in Settings → Messaging."; failed when the driver's `health()` fails (result cached 10 minutes, key `messaging:sms:health`); warning when `messaging.sms.test_skipped` is true or today's cap is reached; ok otherwise (fake outside production is ok with the test-driver message).
- Copy (`core.install.sms.*`, from ui-copy.md patterns): title "Set up text messages"; body "Members sign in with a code we send by text message."; provider "Text message provider" (options "Termii", "Set up later"); `api_key` "API key"; `sender_id` "Sender ID", hint "The name members see as the sender. 3 to 11 letters or numbers. Register it with Termii first."; `base_url` "Termii base URL", hint "Copy it from your Termii dashboard."; `test_phone` "Phone number for a test message"; button "Send test message"; sent "We sent a test message to :phone. Did you get it?"; yes "Yes, it came"; skip "Skip for now"; later "Members cannot sign in until text messages work. You can set them up later in Settings → Messaging."; failed "We could not send the test message. Check the API key and sender ID, then try again."
- Security: the API key field is a password input, empty on return, and never put back into Livewire state after saving.

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Feature/InstallSmsStepTest.php` | (`notInstalled()`) the step comes after mail · Termii details saved as settings, API key encrypted, not in the session · test sent to the typed number through the fake driver (number parsed with `PhoneNumber`) · failed send shows the failed message · a fourth test send refused · "Yes, it came" clears `test_skipped` · "Skip for now" and "Set up later" set it · bad sender ID shows a field error |
| `modules/Core/tests/Feature/InstallTest.php` | **Test change (this slice changes the step order):** in the full happy path and in "keeps a warning when the test email is skipped", the step after the mail step is now `sms` instead of `finish`; each then calls `confirmSms(false)` (Skip for now) and asserts `finish`. The happy path also asserts `messaging.sms.test_skipped` is true. No other assertion changes. |
| `modules/Messaging/tests/Feature/SmsHealthTest.php` | fake outside production ok · fake in production failed · Termii not configured failed · Termii 401 failed · skipped test warning · cap reached warning · the check shows on `/admin/health` |
| `modules/Messaging/tests/Feature/SmsDailyCapTest.php` | reaching the cap notifies `core.health.view` staff once a day |

**Verify**
```bash
php artisan test --filter='Install|SmsHealth|SmsDailyCap'   # all pass
composer check                                              # green
```
Then in a browser (`notInstalled` local database, or a fresh `migrate:fresh --seed`): walk the installer to the SMS step at 360 px, choose Termii with fake values, check the field errors and that "Set up later" reaches Finish. Record it in PROGRESS.md.

**Gotchas:** the wizard is Livewire under the CSP-safe build: native select, no complex Alpine. Use `wire:model.live.blur` where a server hook is needed (PROGRESS.md notes).

**Commit:** `feat(core): SMS set-up and test message in the installer, SMS health check [S2.03]`

---

## S2.04 Sign-in codes

**Goal:** the rules of MEM-01 and SECURITY.md §1 for codes, as Actions with tests, before any screen.

**Create**
```
modules/Identity/database/migrations/2026_12_08_000001_create_sign_in_codes_table.php
modules/Identity/database/migrations/2026_12_08_000002_make_users_name_nullable.php
modules/Identity/src/Models/SignInCode.php
modules/Identity/src/Codes/CodeChannel.php              enum: Sms, WhatsApp
modules/Identity/src/Codes/CodeRefusal.php              enum (below)
modules/Identity/src/Codes/CodeFailure.php              enum (below)
modules/Identity/src/Codes/CodeRequestRefused.php       exception: reason, retryAfter (?int seconds)
modules/Identity/src/Codes/CodeCheckFailed.php          exception: reason, attemptsLeft (?int)
modules/Identity/src/Codes/IssuedCode.php               readonly: ulid, expiresAt, resendAt, channel
modules/Identity/src/Codes/WhatsAppCodeSender.php       interface
modules/Identity/src/Codes/UnavailableWhatsAppCodeSender.php
modules/Identity/src/Actions/RequestSignInCode.php
modules/Identity/src/Actions/CheckSignInCode.php
modules/Identity/src/Jobs/PurgeSignInCodes.php
app/Support/Security/IpRange.php
```

**Change**
- `modules/Identity/module.php`: `requires: [Core, Messaging]`; `notifications` adds `identity.code`; `schedule` adds `PurgeSignInCodes` hourly (`'15 * * * *'`).
- `modules/Identity/src/Settings/Schema.php`: the code settings below (group `identity.codes`).
- `modules/Identity/src/IdentityServiceProvider.php`: binds `WhatsAppCodeSender` to `UnavailableWhatsAppCodeSender`.
- `docs/DATA-MODEL.md` (`sign_in_codes`, `users.name` nullable), `docs/SECURITY.md` §1 (limits as built), `docs/THREAT-MODEL.md` (T3, T16 built in M2 S2.04).

**Spec**
- `sign_in_codes`: `id`, `ulid` char(26) unique, `phone_hash` char(64) not null, `user_id` nullable FK users cascade on delete, `code_hash` char(64) not null, `channel` text not null (check `sms`, `whatsapp`), `attempts` smallint not null default 0, `ip` inet nullable, `expires_at` timestamptz, `used_at` timestamptz nullable, timestamps. Indexes (`phone_hash`, `id`), (`created_at`).
- `users.name` becomes nullable (members have no name until joining in M3). Staff keep a name (the invite and installer forms require it).
- `code_hash` = `Hasher::hash($code, 'sign_in_code:'.$ulid)`. The plain code exists only in memory and in the encrypted `SendSms` job.
- Settings (platform scope, permission `core.system.manage`; keys from CONFIGURATION.md §14 where listed there):
  | Key | Type | Default | Rules |
  |---|---|---|---|
  | `identity.code_length` | Integer | 6 | 4–8 |
  | `identity.code_ttl_minutes` | Integer | 10 | 1–60 |
  | `identity.code_max_attempts` | Integer | 5 | 3–10 |
  | `identity.code_resend_seconds` | Integer | 60 | 30–600 |
  | `identity.code.daily_cap_per_phone` | Integer | 10 | 1–50 |
  | `identity.code.per_ip_per_hour` | Integer | 20 | 1–1000 |
  | `identity.code.per_ip_range_per_day` | Integer | 100 | 1–10000 |
  | `identity.code.checks_per_ip_per_minute` | Integer | 10 | 1–100 |
  | `identity.code.allowed_regions` | List | `['NG']` | items `regex:/^[A-Z]{2}$/` |
  | `identity.code.whatsapp_enabled` | Boolean | false | |
- `RequestSignInCode::handle(PhoneNumber $phone, string $ip, CodeChannel $channel, string $locale): IssuedCode`. Checks in this order; the first that fails throws `CodeRequestRefused` and nothing is stored or sent:
  1. region not in `identity.code.allowed_regions` → `RegionNotAllowed`
  2. `! $phone->isMobile()` → `NotMobile`
  3. latest code for the phone created less than `code_resend_seconds` ago → `ResendTooSoon` (retryAfter = seconds left)
  4. codes for the phone in the last 24 hours ≥ `daily_cap_per_phone` → `DailyCapPhone`
  5. `RateLimiter` key `identity:code:ip:{ip}` at `per_ip_per_hour` per hour → `IpLimited` (retryAfter)
  6. `RateLimiter` key `identity:code:range:{IpRange::of($ip)}` at `per_ip_range_per_day` per day → `RangeLimited`
  7. channel `Sms` and `! SmsSender::available()` → `SmsUnavailable`; channel `WhatsApp` and (`whatsapp_enabled` false or `! WhatsAppCodeSender::available()`) → `ChannelUnavailable`
  
  Then, in a transaction: insert the row (`user_id` of the user found by `wherePhone`, or null), hit both limiter keys, and after commit dispatch `SendSms` on queue `critical` with `identity.sms.code` in `$locale` (":brand: your code is :value. It expires in :minutes minutes. We will never call to ask for this code."), or call `WhatsAppCodeSender::send($phone->e164(), $code, $locale)`. The same happens whether or not an account exists (no enumeration, SECURITY.md §4).
- `IpRange::of(string $ip): string` — IPv4 `/24` (`102.89.34.0/24`), IPv6 `/48`.
- `WhatsAppCodeSender`: `available(): bool`, `send(string $toE164, string $code, string $locale): bool`. `UnavailableWhatsAppCodeSender::available()` is false and `send()` throws `LogicException`. M8 binds the real sender.
- `CheckSignInCode::handle(PhoneNumber $phone, string $code, string $ip, string $locale): User`:
  1. `RateLimiter` key `identity:code:check:{ip}` at `checks_per_ip_per_minute` → `TooManyChecks` (attemptsLeft null).
  2. In a transaction, lock the **latest** row for the phone (`lockForUpdate`). Older rows never count. None, or `used_at` set → `NoCode`. `expires_at` past → `Expired`. `attempts ≥ code_max_attempts` → `TooManyAttempts`.
  3. Hash mismatch → `attempts + 1` (committed), then `Wrong` with attemptsLeft, or `TooManyAttempts` if that was the last try.
  4. Match → `used_at = now()`; find the user by `wherePhone` (including soft-deleted). None → create `type member, status active, name null, locale $locale` with `setPhone`. Soft-deleted → `AccountClosed`. Status suspended → `AccountSuspended`. Type not member → `NotMemberAccount` (staff, union and partner users sign in by email in M2).
  
  The failure is thrown **after** the transaction commits, so the attempt count is saved. Comparison uses `hash_equals`.
- `CodeRefusal` cases: `RegionNotAllowed`, `NotMobile`, `ResendTooSoon`, `DailyCapPhone`, `IpLimited`, `RangeLimited`, `SmsUnavailable`, `ChannelUnavailable`. `CodeFailure` cases: `NoCode`, `Expired`, `Wrong`, `TooManyAttempts`, `TooManyChecks`, `AccountSuspended`, `AccountClosed`, `NotMemberAccount`. Each case has `messageKey(): string` (S2.05 writes the copy).
- `PurgeSignInCodes`: deletes rows with `created_at` older than 24 hours (SECURITY.md §6), logs `identity.codes.purged` with the count only.
- Codes are digits from `random_int`, left-padded to `code_length`.

**Tests** (`modules/Identity/tests/Feature/`)
| File | Cases |
|---|---|
| `RequestSignInCodeTest.php` | sends one SMS to the E.164 number with the brand name, the code and the never-call line · stored hash is not the code · resend before 60 s refused with seconds left · after 60 s a new code is sent and the old one no longer works · daily cap per phone · per-IP hourly cap · two IPs in one /24 share the range cap · `+447700900123` refused (region) · landline refused · SMS unavailable (cap reached) refused and nothing stored · WhatsApp refused by default · WhatsApp with a fake sender bound and the setting on sends through it and stores channel `whatsapp` · known phone links `user_id`, unknown leaves it null, the result is the same · job pushed on `critical` (Queue::fake) · no log line holds the code (log spy) |
| `CheckSignInCodeTest.php` | right code creates a member (type, status, phone columns, locale) and marks the code used · second use fails `NoCode` · wrong code counts and reports attempts left · fifth wrong code gives `TooManyAttempts` and the right code is then refused · expired after 10 minutes (`travel`) · existing member returned, no duplicate · suspended refused · soft-deleted refused · staff phone refused · per-IP check limit |
| `PurgeSignInCodesTest.php` | deletes rows older than 24 hours only · logs the count |
| `tests/Unit/IpRangeTest.php` | IPv4 /24 · IPv6 /48 |

**Verify**
```bash
php artisan migrate                       # sign_in_codes created
php artisan test --filter=SignInCode      # all pass
composer check                            # green
```

**Gotchas:** `RateLimiter` keys hit only after every check passes, so refused requests do not use up a person's allowance. Do not use the `throttle` middleware for these limits as well; it would count twice.

**Commit:** `feat(identity): sign-in codes with limits, SMS pumping protection and a WhatsApp hook [S2.04]`

---

## S2.05 Sign-in screens and member accounts

**Goal:** a person types their phone number, gets a code by text message, types it and is signed in as a member (MEM-01). Screens match the prototype's **Phone number** and **Enter the code** and work without JavaScript.

**Create**
```
modules/Identity/src/Http/Controllers/SignIn/PhoneController.php    show, store
modules/Identity/src/Http/Controllers/SignIn/CodeController.php     show, store, resend, whatsapp
modules/Identity/src/Http/Middleware/EnsureMember.php               alias `member`
modules/Identity/src/Actions/SignInMember.php
modules/Identity/resources/views/sign-in/phone.blade.php            layouts.flow
modules/Identity/resources/views/sign-in/code.blade.php             layouts.flow
resources/views/components/ui/code-input.blade.php
```

**Change**
- `modules/Identity/routes/web.php` (middleware `guest`, except resend and whatsapp which need the session): `GET /sign-in` (`identity.sign_in`), `POST /sign-in`, `GET /sign-in/code` (`identity.sign_in.code`), `POST /sign-in/code`, `POST /sign-in/code/resend`, `POST /sign-in/code/whatsapp`.
- `modules/Identity/src/IdentityServiceProvider.php`: alias `member`; middleware group `member-app` = `['auth', 'member']`.
- `bootstrap/app.php`: `redirectGuestsTo(fn () => route('identity.sign_in'))`, `redirectUsersTo('/app')`.
- `modules/Identity/src/Listeners/RecordSignIn.php`: no audit entry for `UserType::Member` (SECURITY.md §8 audits staff and partner sign-ins); `last_seen_at` is still updated.
- `resources/views/components/ui/input.blade.php`: optional `prefix` prop that renders `.inputgroup` with `<span class="pre" aria-hidden="true">`.
- `resources/svg/dynamic-icons.txt`: nothing new (icons are literal in these views).
- `modules/Identity/module.php`: help keys `identity.sign_in.phone`, `identity.sign_in.code`.
- `ui-copy.md` §9: move `members.phone.*` and `members.code.*` to the Security (`identity.*`) table as `identity.phone.*` and `identity.code.*` (same English; the screens belong to Identity, and `identity.phone.never_ask` and `identity.code.never_call` are already there), and add the error keys below.
- `tests/TestCase.php`: `member(array $attributes = []): User` (active member with a phone).
- `docs/ARCHITECTURE.md` §2 (member surface: main host, `/app`, group `member-app` instead of `auth:member`).

**Spec**
- `GET /sign-in`: prototype **Phone number**. `layouts.flow`, stepper "Step 1 of 3", `h1` `identity.phone.title` "What's your phone number?", lead `identity.phone.body`, field label `identity.phone.label` "Phone number", hint `identity.phone.hint` "Like 0803 412 7756", `x-ui.input type="tel" inputmode="tel" autocomplete="tel-national" prefix="+234"`, `x-ui.trust-note` with `identity.phone.never_ask`, footer button `identity.phone.button` "Send code". `data-help="identity.sign_in.phone"`.
- `POST /sign-in`: `phone` required (`identity.phone.empty` "Enter your phone number"), `PhoneNumberRule(regions: setting('identity.code.allowed_regions'))`. Then `RequestSignInCode` with the request IP and locale. Success: session `identity.sign_in` = `['phone' => e164]`, redirect to `/sign-in/code`. Refused: back with the error on `phone` and the input kept. Errors show in `x-ui.error-summary` (focused) and next to the field (`aria-invalid`, `aria-describedby`), as in the prototype's `submitPhone()`.
- `GET /sign-in/code`: without `identity.sign_in` in the session, redirect to `/sign-in`. Prototype **Enter the code**: stepper 1 of 3, `h1` `identity.code.title` "Enter the code", lead `identity.code.sent_to` "Sent to :phone" with `phone_display`, link `identity.code.change` "Change number" (`/sign-in`), label `identity.code.label` "6-digit code" (`:length`-digit when the setting differs), `x-ui.code-input`, resend form (`identity.code.resend_in` "Send a new code in :time" with the `countdown` Alpine component; the button `identity.code.resend` "Send a new code" is always in the HTML for no-JS use), WhatsApp link `identity.code.by_whatsapp` only when `identity.code.whatsapp_enabled` and `WhatsAppCodeSender::available()`, `x-ui.banner` info with `identity.code.never_call`, footer button `identity.code.button` "Continue".
- `x-ui.code-input` (DESIGN.md §5 `code-input`): props `id`, `name`, `length`; one `<input class="mono" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="{length}">` inside `.otp` with `length` decorative boxes (`aria-hidden`). Pasting works (it is one input).
- `POST /sign-in/code`: `code` required (`identity.code.empty` "Enter the code we sent you"), digits only. `CheckSignInCode`, then `SignInMember`, then forget `identity.sign_in` and `redirect()->intended('/app')` (the member app arrives in S2.12; tests assert the redirect target only).
- `SignInMember::handle(Request $request, User $member): void`: `Auth::login($member)`, `$request->session()->regenerate()`, session `identity.signed_in_at` = now. S2.06 adds the device.
- `POST /sign-in/code/resend`: `RequestSignInCode` (channel SMS) for the session phone; success toast `identity.code.resent` "We sent you a new code."; refusal shown on `code`. `POST /sign-in/code/whatsapp`: same with channel WhatsApp, toast `identity.code.sent_whatsapp` "We sent the code to your WhatsApp."
- Messages (`identity.errors.*`), from ui-copy.md §6 where it has them:
  | Reason | English |
  |---|---|
  | `Wrong` | That code is not right. Check the text message and try again. |
  | `Expired` | That code has expired. We can send you a new one. |
  | `NoCode` | We do not have a code for this number. Send a new code. |
  | `TooManyAttempts` | You've tried too many times. Send a new code. |
  | `TooManyChecks`, `IpLimited` | `core.errors.too_many_tries` (minutes from retryAfter) |
  | `ResendTooSoon` | Wait :seconds seconds, then ask for a new code. |
  | `DailyCapPhone`, `RangeLimited` | You've asked for a lot of codes today. Try again tomorrow, or contact us. |
  | `RegionNotAllowed` | Enter a Nigerian mobile number |
  | `NotMobile` | Enter a mobile number. We cannot send a code to a landline. |
  | `SmsUnavailable`, `ChannelUnavailable` | We cannot send codes right now. Try again in a few minutes. If it keeps happening, contact us. |
  | `AccountSuspended` | Your account is paused. Contact us to find out why. |
  | `AccountClosed`, `NotMemberAccount` | You cannot sign in here with this number. Contact us if you think you should be able to. |
- `EnsureMember`: no user → `AuthenticationException`; user not `member` → 403 (ui-copy "No permission"); member not active → sign out, invalidate the session, redirect to `/sign-in` with `identity.errors.AccountSuspended`.
- Security: CSRF on every POST; the phone lives only in the encrypted session; limits are in the Actions (S2.04), so the routes carry `throttle:web` only.

**Tests**
| File | Cases |
|---|---|
| `modules/Identity/tests/Feature/SignIn/PhoneScreenTest.php` | shows the title, lead, label, hint, `+234`, trust note, button, stepper and help key · empty number shows the summary and the field error, linked by `aria-describedby` · `0803` shows the format message · valid number sends one SMS and redirects to the code screen · a refusal (resend too soon) shows its message · a signed-in member is sent to `/app` · works as a plain form post with no JavaScript |
| `.../SignIn/CodeScreenTest.php` | without the session goes to `/sign-in` · shows "Sent to 0803 412 7756", change link, never-call banner · code input has `autocomplete="one-time-code"`, `inputmode="numeric"` and `maxlength` from the setting · right code signs in, changes the session id and redirects to the intended URL or `/app` · wrong code shows the message in the summary · expired message · resend too soon shows the wait · resend after the wait sends a new code · WhatsApp link hidden by default, shown and working with a fake sender and the setting on · suspended member refused |
| `.../EnsureMemberTest.php` | (route registered in the test on `member-app`) guest goes to `/sign-in` · staff 403 · suspended member signed out with the message · member 200 |
| `.../SignInAuditTest.php` | add a case: a member sign-in writes no audit entry (staff cases unchanged) |
| `tests/Feature/Components/CodeInputTest.php` | one input, attributes above, boxes match `length` and are `aria-hidden` |
| `tests/Feature/Components/InputPrefixTest.php` | `prefix` renders the input group and the prefix is `aria-hidden` |

**Verify**
```bash
php artisan test --filter='SignIn|EnsureMember|CodeInput|InputPrefix'   # all pass
composer check                                                         # green
```
Browser (local, fake driver): `/sign-in` at 360 px, light and dark, keyboard only: empty submit focuses the summary; send code; read it with `php artisan sms:fake-outbox`; enter it; land on `/app` (404 until S2.12 is expected). Compare with the prototype's Phone number and Enter the code screens. Record in PROGRESS.md.

**Commit:** `feat(identity): member sign-in with phone number and code [S2.05]`

---

## S2.06 Member sessions and devices

**Goal:** members stay signed in on their phone, see where they are signed in, sign out one device or every other device at once, and get a notice when a new device signs in (MEM-11, SECURITY.md §1). Screen: prototype **Security and devices**, without the app PIN row (S2.07).

**Create**
```
modules/Identity/database/migrations/2026_12_09_000001_create_devices_table.php
modules/Identity/src/Models/Device.php
modules/Identity/src/Enums/DeviceKind.php               android, iphone, ipad, windows, mac, linux, other
modules/Identity/src/Support/DeviceLabel.php            parses the User-Agent header
modules/Identity/src/Support/DeviceCookies.php          cookie names and makers
modules/Identity/src/Actions/RegisterDevice.php
modules/Identity/src/Actions/ResumeTrustedDevice.php
modules/Identity/src/Actions/SignOutDevice.php
modules/Identity/src/Actions/SignOutEverywhere.php
modules/Identity/src/Actions/SignOutMember.php
modules/Identity/src/Events/NewDeviceSignedIn.php
modules/Identity/src/Listeners/SendNewDeviceNotice.php
modules/Identity/src/Notifications/NewDeviceNotice.php
modules/Identity/src/Http/Middleware/RestoreMemberSession.php   alias `member.restore`
modules/Identity/src/Http/Middleware/TrackMemberDevice.php      alias `member.device`
modules/Identity/src/Http/Controllers/SecurityController.php    show, signOutDevice, signOutEverywhere
modules/Identity/src/Http/Controllers/SignOutController.php
modules/Identity/src/Policies/DevicePolicy.php
modules/Identity/resources/views/security/devices.blade.php      layouts.app, pushed screen
```

**Change**
- `member-app` group = `['member.restore', 'auth', 'member', 'member.device']`.
- `SignInMember`: calls `RegisterDevice` and queues the device and token cookies.
- Routes (`member-app`): `GET /app/me/security` (`identity.security`), `POST /app/me/security/devices/{device:ulid}/sign-out`, `POST /app/me/security/sign-out-everywhere`, `POST /sign-out` (`identity.sign_out`, `auth`).
- `modules/Identity/module.php`: events `NewDeviceSignedIn => [SendNewDeviceNotice]`, notifications `identity.new_device`, help key `identity.security.devices`.
- Settings: `identity.member.trusted_days` (Integer, 90, 1–365), `identity.device.seen_every_minutes` (Integer, 5, 1–60).
- `tests/TestCase.php`: `asMember(?User $user = null): User` (signs in through `SignInMember`, so a device exists).
- ADR-026. `docs/DATA-MODEL.md` (`devices` as built), `docs/SECURITY.md` §1 (sessions as built).

**Spec**
- `devices`: `id`, `ulid` unique, `user_id` FK users cascade on delete, `device_hash` char(64), `token_hash` char(64) nullable, `kind` text (check, values of `DeviceKind`), `label` text nullable (model name only, such as "TECNO KI5k"), `last_ip` inet nullable, `last_place` text nullable (not filled in M2: no location lookup), `trusted_until` timestamptz nullable, `last_seen_at` timestamptz, `signed_out_at` timestamptz nullable, timestamps. Unique (`user_id`, `device_hash`). Index (`user_id`, `signed_out_at`).
- Cookies (`DeviceCookies`, encrypted by `EncryptCookies`, HttpOnly, SameSite Lax, Secure in production): `device` = 40 random characters, 5 years, set when missing on any member route or sign-in; `device_token` = 64 random characters, expires at `trusted_until`. Rows store only `Hasher::hash(value, 'device')` and `Hasher::hash(value, 'device_token')`.
- `RegisterDevice::handle(User $member, Request $request): array{0: Device, 1: string}` (device and plain token): finds or creates the row for (`user_id`, device hash); sets `kind` and `label` from `DeviceLabel`, `last_ip`, `last_seen_at`, `trusted_until = now + identity.member.trusted_days`, a new token hash, `signed_out_at = null`. A new row for a member who already has at least one other row dispatches `NewDeviceSignedIn(userId, deviceId)`. Session key `identity.device` = device id.
- Every code sign-in trusts the device (no "remember me" box: ADR-026).
- `ResumeTrustedDevice::handle(Request $request): ?User`: with no signed-in user and both cookies present, finds the row by device hash, checks `hash_equals` on the token hash, `trusted_until` in the future, `signed_out_at` null, user an active member. Then `Auth::login`, session regenerate, `identity.device` set, `identity.resumed` = true. Anything else returns null and forgets `device_token`.
- `RestoreMemberSession` runs `ResumeTrustedDevice` for guests. `TrackMemberDevice` for signed-in members: loads the row in `identity.device`; missing, `signed_out_at` set, or another user's → sign out, invalidate the session, redirect to `/sign-in` with toast `identity.devices.signed_out_here` "You were signed out on this device."; otherwise updates `last_seen_at` and `last_ip` when older than `identity.device.seen_every_minutes`.
- `SignOutDevice::handle(User $member, Device $device): void` (policy `DevicePolicy::signOut`: own device, not already signed out): `signed_out_at = now`, `token_hash = null`. The other browser is signed out on its next request (`TrackMemberDevice`) and cannot resume (no token).
- `SignOutEverywhere::handle(User $member, Device $current): int` signs out every other device of the member (count returned) and rotates `remember_token`. Toast `identity.devices.signed_out_others` "Signed out on all other devices."
- `SignOutMember::handle(Request $request): void`: signs out the current device, `Auth::logout()`, invalidates the session, regenerates the token, forgets `device_token` (keeps `device`). Redirect `/sign-in` (S2.12 changes it to `/welcome`).
- `DeviceLabel::parse(string $ua): array{kind: DeviceKind, label: ?string}`: Android → model from `Android NN; MODEL)` or `MODEL Build/` (`label`), `iPhone`, `iPad`, `Windows`, `Macintosh`, `Linux`, else `other`. Shown as `label ?? __('identity.devices.kind.{kind}')` ("Android phone", "iPhone", "iPad", "Windows computer", "Mac", "Linux computer", "Phone or computer").
- `NewDeviceNotice` (via `database` and `SmsChannel`, queued on `messages`): `toSms` = `identity.sms.new_device` ":brand: new sign-in on :device at :time. Not you? In the app go to Me, then Security and devices, and choose Sign out everywhere." (under 160 characters with a 12-letter brand; no link, THREAT-MODEL T17). Database data: device ulid and label only.
- Security and devices screen (prototype `SCREENS.security`): pushed screen, `x-ui.top-bar` with back to `/app/me` and title `identity.devices.title`; section `identity.devices.where` with `x-ui.list`: this device first with `x-ui.badge` `identity.devices.this` (success) and meta "`label` · Active now" (`identity.devices.active_now`), then other devices not signed out, ordered by `last_seen_at` desc, meta `identity.devices.last_used` "Last used :date" (`30 Oct 2026` format) and an outline small button `identity.devices.sign_out` "Sign out" (a POST form). Then button `identity.devices.sign_out_all` (POST form; shown only when there is another device) and the info banner `identity.devices.unknown`. Place is not shown (no `last_place` in M2). Toast after each action from the prototype: "Signed out of :device." (`identity.devices.signed_out_one`).
- Security: device and token values never reach the database or logs in plain form; the sign-out routes check the policy (another member's device ulid → 403); `last_ip` is never shown.

**Tests** (`modules/Identity/tests/`)
| File | Cases |
|---|---|
| `Unit/DeviceLabelTest.php` | Tecno, Samsung, iPhone, iPad, Windows, Mac and unknown strings |
| `Feature/DeviceTest.php` | sign-in creates one device with hashed cookie values · same browser again reuses the row · first device sends no notice · second device dispatches `NewDeviceSignedIn` |
| `Feature/TrustedDeviceTest.php` | a new session with both cookies signs the member back in · after `trusted_days` it does not · a wrong token does not, and the token cookie is forgotten · a suspended member is not resumed |
| `Feature/SignOutTest.php` | sign out one device: that browser is bounced on its next request and cannot resume · cannot sign out another member's device (403) · sign out everywhere keeps this device and signs out the rest · sign out here ends the session and forgets the token |
| `Feature/NewDeviceNoticeTest.php` | SMS sent to the member's number with the device label and no link · stored as a database notification · queued on `messages` |
| `Feature/SecurityScreenTest.php` | needs a signed-in member · lists this device with the badge and others with sign-out buttons · hides "Sign out everywhere" with one device · help key · query count below 8 with 10 devices (`assertQueryCountBelow`) |

**Verify**
```bash
php artisan migrate                                                # devices created
php artisan test --filter='Device|SignOut|Security'                # all pass
composer check                                                     # green
```
Browser: sign in in two browser profiles; the second triggers the notice (fake outbox); sign out the first from the second; the first is bounced. 360 px, dark theme, keyboard. Compare with the prototype's Security and devices screen.

**Gotchas:** session lifetime stays 720 minutes for everyone (S1.09); members stay signed in through the device token, not a longer session. Keep the `device` cookie on sign-out so the same phone is recognised and gets no new-device notice next time.

**Commit:** `feat(identity): member devices, trusted sign-in, sign out one or everywhere, new-device notice [S2.06]`

---

## S2.07 App PIN

**Goal:** a member can turn on a 4 to 6 digit app PIN that is asked when the app opens after a while (MEM-11, SECURITY.md §1). It is a convenience lock, not a replacement for the code. Screens: the App PIN row on **Security and devices**; "App PIN" from DESIGN.md §11 has no prototype screen, so the set and unlock screens use the **Enter the code** screen's layout (flow layout, one numeric field, banner).

**Create**
```
modules/Identity/src/Actions/SetAppPin.php
modules/Identity/src/Actions/RemoveAppPin.php
modules/Identity/src/Actions/CheckAppPin.php
modules/Identity/src/Support/AppPinRules.php
modules/Identity/src/Exceptions/AppPinLocked.php
modules/Identity/src/Http/Middleware/RequireAppPin.php       alias `app.pin`
modules/Identity/src/Http/Controllers/AppPinController.php   edit, update, destroy
modules/Identity/src/Http/Controllers/UnlockController.php   show, store, forgot
modules/Identity/resources/views/security/pin.blade.php      layouts.flow
modules/Identity/resources/views/unlock.blade.php            layouts.flow
```

**Change**
- `member-app` group appends `app.pin`. Routes: `GET|POST /app/me/security/pin` (`identity.pin.edit`), `POST /app/me/security/pin/remove`, `GET|POST /app/unlock` (`identity.unlock`, `auth` + `member` only), `POST /app/unlock/forgot`.
- `security/devices.blade.php`: first list item "App PIN" (`identity.pin.label`, meta `identity.pin.hint` "Ask for a 4-digit PIN when the app opens"), trail "On" or "Off" (`identity.pin.on` / `identity.pin.off`), linking to the PIN screen. The prototype draws a switch; a link keeps it working without JavaScript (the PIN must be typed anyway).
- `CodeController::store`: when the session has `identity.reset_pin`, call `RemoveAppPin` with `force: true` after `SignInMember` and redirect to the PIN screen with toast `identity.pin.set_new` "Set a new PIN."
- Settings: `identity.app_pin_enabled` (Boolean, true, CONFIGURATION.md §14), `identity.app_pin.max_attempts` (Integer, 5, 3–10), `identity.app_pin.lock_minutes` (Integer, 15, 1–1440), `identity.app_pin.idle_minutes` (Integer, 15, 1–1440).
- Help keys `identity.security.pin`, `identity.unlock`.

**Spec**
- `AppPinRules::validate(string $pin): ?string` returns a lang key or null: not 4–6 digits (`identity.pin.errors.length` "Enter 4 to 6 numbers"); all the same digit or a straight run up or down, such as 1111, 1234, 6543 (`identity.pin.errors.weak` "Choose a PIN that is harder to guess"). The length limits are SECURITY.md §1's, held as constants `MIN_LENGTH = 4`, `MAX_LENGTH = 6`.
- `SetAppPin::handle(User $member, string $pin, string $confirm, ?string $current): void` — when a PIN exists, `$current` must check (`CheckAppPin`); `$pin === $confirm` else `identity.pin.errors.mismatch` "The two PINs do not match"; stores `Hash::make($pin)` (Argon2id) in `users.app_pin_hash`; session `identity.pin_ok_at` = now.
- `RemoveAppPin::handle(User $member, ?string $current, bool $force = false): void` — needs the current PIN unless `$force` (only after a code sign-in).
- `CheckAppPin::handle(User $member, string $pin): bool` — cache counter `identity:pin:{user ulid}`; at `max_attempts` wrong tries throws `AppPinLocked(retryAfter)` until `lock_minutes` pass; a right PIN clears the counter. Never logged.
- `RequireAppPin`: when `identity.app_pin_enabled`, the member has a PIN, and session `identity.pin_ok_at` is missing (a resumed session, S2.06) or older than `idle_minutes`, redirect to `/app/unlock` (intended URL kept). Every request that passes refreshes `identity.pin_ok_at`.
- Unlock screen: `h1` `identity.unlock.title` "Enter your app PIN", one `inputmode="numeric" autocomplete="off"` field (not one-time-code), button `identity.unlock.button` "Unlock", link-button `identity.unlock.forgot` "Forgot your PIN? Sign in with a code". Wrong: `identity.unlock.wrong` "That PIN is not right. You have :count tries left." Locked: `core.errors.too_many_tries` plus the forgot button.
- Forgot: `SignOutMember`, then session `identity.reset_pin` = true, redirect `/sign-in`. The PIN is removed only after the code is checked (an attacker with the phone unlocked cannot remove it without the code).
- PIN screen: when none set, fields "New PIN" and "Type it again"; when set, also "Current PIN", plus a "Turn off app PIN" form (current PIN required). Copy keys `identity.pin.new`, `identity.pin.confirm`, `identity.pin.current`, `identity.pin.save` "Save PIN", `identity.pin.turn_off` "Turn off app PIN", `identity.pin.saved` "Your app PIN is on.", `identity.pin.removed` "Your app PIN is off."
- With `identity.app_pin_enabled` false the row is hidden, the routes answer 404 and the middleware does nothing.

**Tests** (`modules/Identity/tests/`)
| File | Cases |
|---|---|
| `Unit/AppPinRulesTest.php` | 3 and 7 digits rejected · letters rejected · 1111, 1234, 6543, 0000 rejected · 4831 and 590274 pass |
| `Feature/AppPinTest.php` | set stores an Argon2id hash, never the PIN · mismatch refused · change needs the current PIN · turn off needs the current PIN · setting off hides the row and 404s the routes |
| `Feature/UnlockTest.php` | resumed session with a PIN goes to unlock, then to the intended page · idle over 15 minutes asks again, under does not · wrong PIN shows tries left · fifth wrong PIN locks for 15 minutes (`travel`) · forgot signs out, and after a code sign-in the PIN is gone and the PIN screen opens · member without a PIN is never asked |

**Verify**
```bash
php artisan test --filter='AppPin|Unlock'   # all pass
composer check                              # green
```
Browser: turn the PIN on, close the browser, reopen `/app/me/security` (resumed session asks for the PIN), wrong PIN five times, forgot path. 360 px, dark, keyboard.

**Commit:** `feat(identity): optional app PIN with idle lock and code reset [S2.07]`

---

## S2.08 Organisation tree, setting scopes and the cascade with locks

**Goal:** platform staff build the organisation tree (ORG-01) in the admin panel, and set or lock settings at union, council and branch level, with each value showing where it comes from (CFG-01, CONFIGURATION.md §3).

**Create**
```
modules/Orgs/** (module:make Orgs)
modules/Orgs/module.php
modules/Orgs/src/OrgsServiceProvider.php
modules/Orgs/database/migrations/2026_12_10_000001_create_organisations_table.php
modules/Orgs/database/factories/OrganisationFactory.php
modules/Orgs/src/Models/Organisation.php
modules/Orgs/src/Enums/OrganisationType.php        federation, union, council, branch
modules/Orgs/src/Enums/OrganisationStatus.php      onboarding, active, suspended
modules/Orgs/src/Data/OrganisationData.php         readonly
modules/Orgs/src/Actions/CreateOrganisation.php
modules/Orgs/src/Actions/UpdateOrganisation.php
modules/Orgs/src/Actions/SetOrganisationStatus.php
modules/Orgs/src/Exceptions/InvalidOrganisationParent.php
modules/Orgs/src/Support/NigerianStates.php        the 36 states and FCT (ISO 3166-2:NG codes)
modules/Orgs/src/Audit/OrgsAuditAction.php
modules/Orgs/src/Policies/OrganisationPolicy.php
modules/Orgs/src/Panels/Admin/Resources/OrganisationResource.php
modules/Orgs/src/Panels/Admin/Resources/OrganisationResource/Pages/{ListOrganisations,CreateOrganisation,EditOrganisation,OrganisationSettings}.php
modules/Orgs/database/seeders/DemoOrganisationsSeeder.php   local smoke only, not called by DatabaseSeeder
app/Support/Settings/LabelledScope.php            interface: settingScopeLabel(): string
tests/Fixtures/modules/org-settings/**            a fixture module with union, council and branch settings
```

**Change**
- `app/Support/Settings/SettingsRepository.php`: `source(string $key, SettingScope $scope): ?SettingScope` — the level whose stored value wins (a locked ancestor first, then the nearest stored value), or null for the default. `lockedAbove()` unchanged.
- `modules/Core/src/Panels/Admin/Pages/Concerns/EditsSettings.php`: `protected function settingScope(): SettingScope` (default `new PlatformScope`) used by `fillSettings`, `save`, `resetSetting`, `settingHistory`, `keysSetHere`, `secretsSet`; for lockable definitions a native checkbox "Lock for the levels below" (`core.settings.lock`) saved as `UpdateSetting(..., lock: true)`; a field locked above is disabled with "Locked by :name. Levels below cannot change it." (`core.settings.locked_by`).
- `modules/Core/src/Panels/SettingsFormBuilder.php`: the "Inherited from platform" line uses `source()`: "Inherited from :name" (`core.settings.inherited_from`), "Set here", or "Default" (`core.settings.default`). Names from `LabelledScope` (`Organisation` returns its name; `PlatformScope` returns `core.settings.levels.platform` "the platform").
- ADR-027. `docs/DATA-MODEL.md` (`organisations` as built; no platform row), `docs/CONFIGURATION.md` §3 (federations hold no settings; locks).

**Spec**
- Manifest: `name: Orgs`, `requires: [Core, Identity]`, `can_disable: false`, `panels.admin: [OrganisationResource]`, permissions `orgs.organisations.view`, `orgs.organisations.manage` (more in S2.09–S2.11), help keys `orgs.admin.organisations`, `orgs.admin.organisation_settings`.
- `organisations`: `id`, `ulid` unique, `parent_id` nullable FK organisations restrict on delete, `path` text not null, `depth` smallint not null, `type` text not null (check), `name` varchar(150), `short_name` varchar(30) nullable, `slug` varchar(80) unique, `state` char(2) nullable (check against the 37 codes), `lga` varchar(80) nullable, `status` text not null default `onboarding` (check), `revenue_share_bps` integer nullable (M7), `agreement_version` text nullable, `agreement_accepted_at` timestamptz nullable, `agreement_accepted_by` nullable FK users null on delete, `agreement_signed_name` text nullable (S2.11), `meta` jsonb not null default `{}`, timestamps, `deleted_at`. Unique (`parent_id`, `name`) NULLS NOT DISTINCT. Index on `path` with `text_pattern_ops` (raw `DB::statement` in the migration). There is no platform row: the platform is `PlatformScope`.
- `path` = the parent's path plus `{id}/`, starting with `/` (`/3/`, `/3/12/`, `/3/12/40/`); `depth` = number of ancestors. Set by `CreateOrganisation` in the same transaction as the insert. The parent never changes after creation (ADR-027).
- Allowed parents (`OrganisationType::allowedParents(): list<?self>`): federation → none (top); union → none or federation; council → union or council (any depth); branch → union or council. Anything else → `InvalidOrganisationParent`.
- `Organisation` (`HasUlids`, `SoftDeletes`, implements `SettingScope`, `LabelledScope`, Filament `HasName`): `parent()`, `children()`, `ancestorIds(): list<int>` (from `path`), `scopeWithinTree(Builder $q, self $root)` (`path like root.path%`, bound, `escapeLike`), `union(): ?self` (self if union, else nearest union ancestor), `isUsable(): bool` (it and every ancestor not suspended), `settingScopeType()` = `type` value (federation is not a settings level, so the cascade skips it: no definition allows it), `settingScopeId()` = `id`, `settingParent()` = `parent` or null, `getRouteKeyName()` = `ulid`.
- `CreateOrganisation::handle(User|string $actor, OrganisationData $data): Organisation` — users need `orgs.organisations.manage` (S2.09 adds the scope check); slug from `Str::slug(short_name ?: name)` with `-2`, `-3` on clashes when not given; audit `orgs.organisation.created` (after: `name`, `type`, `parent` ulid, `slug`, `state`). `UpdateOrganisation` changes `name`, `short_name`, `slug`, `state`, `lga` only; audit `orgs.organisation.updated` (before and after). `SetOrganisationStatus::handle(User $actor, Organisation $org, OrganisationStatus $status, string $reason)` — audit `orgs.organisation.status_changed` (`status` before and after, `reason` in meta). Suspending an organisation makes `isUsable()` false for its whole tree.
- Admin `OrganisationResource` (nav group "Unions", label "Organisations"; `orgs.organisations.view`): table ordered by `path`, name shown with its depth (indented with `ps-*` classes by depth, capped at 4), type badge, state, status badge; filters type, status, state (native selects); create form: type (native select), parent (native select of organisations whose type can hold the chosen type), name, short name, slug (optional), state (native select from `NigerianStates`), LGA. Edit: same, type and parent shown read-only. Row actions: Suspend or Reactivate (confirmation stating the effect: "Union admins and members of :name and every branch under it lose access to the union portal.", reason required). Page `OrganisationSettings` (`/admin/organisations/{record}/settings`): `EditsSettings` with `settingScope()` = the organisation; lists every definition whose scopes allow the organisation's type, grouped by module and group; empty state `orgs.settings.none` "No settings can be set for a :type yet." Saving each value calls `UpdateSetting` with the organisation as scope (the definition's permission applies).
- `NigerianStates::CODES` (37) and names in `orgs.states.{code}` (English names; other locales copy English).
- Lang `orgs.php`: module label "Unions and branches", types ("Federation", "Union", "State council", "Branch"), statuses ("Setting up", "Active", "Paused"), resource labels, the confirmation text above.

**Tests**
| File | Cases |
|---|---|
| `modules/Orgs/tests/Unit/OrganisationTypeTest.php` | allowed parents for each type |
| `modules/Orgs/tests/Feature/OrganisationTreeTest.php` | create federation → union → council → council → branch: paths and depths · union under a branch refused · branch at top refused · `withinTree` returns the subtree, not a sibling union's · `union()` from a branch · slug clash gets `-2` · create and update audited with before and after · status change audited; suspended union makes its branch not usable · parent cannot be changed by `UpdateOrganisation` |
| `modules/Orgs/tests/Feature/OrganisationSettingsCascadeTest.php` | (`useSettingsModules('org-settings')`) branch reads the platform value · council value beats platform for its branches · branch value beats council · a locked union value wins over a branch value and blocks saving at branch (`SettingLocked`) · federation level skipped · a council-only setting refused at union (`InvalidArgumentException`) · changing the union value shows on the next branch read (cache) · `source()` names the winning level |
| `modules/Orgs/tests/Feature/Panels/OrganisationResourceTest.php` | list needs `orgs.organisations.view` · create through the form with native selects · invalid parent shows a field error · suspend asks for a reason and audits · list query count below 10 with 30 organisations |
| `modules/Orgs/tests/Feature/Panels/OrganisationSettingsPageTest.php` | shows "Inherited from :name" and "Set here" · saving sets the value at that organisation · lock checkbox locks it · a field locked above is disabled with the message · empty state for a type with no settings |
| `modules/Core/tests/Feature/Panels/SettingsPageTest.php` | unchanged, still green (the platform page did not change) |

**Verify**
```bash
php artisan migrate                                   # organisations created
php artisan platform:sync                             # Orgs registered, permissions synced
php artisan db:seed --class='Modules\Orgs\Database\Seeders\DemoOrganisationsSeeder'   # local only
php artisan test --filter=Organisation                # all pass
composer check                                        # green
```
Browser sweep of the new admin screens under the CSP (no console errors; native selects; confirm modal; 360 px). Record it.

**Gotchas:** the settings cache key is per (key, level, id) and the cascade reads the ancestors at fill time. That is safe only because a parent never changes (ADR-027); a future "move" feature must forget every key for the moved subtree.

**Commit:** `feat(orgs): organisation tree with settings that cascade and lock by level [S2.08]`

---

## S2.09 Organisation-scoped roles, membership and scope

**Goal:** a person can hold a role in one organisation and nothing elsewhere; every organisation-owned query is limited to the current organisation's tree; a helper proves it for every scoped model (ADR-009, ADR-028, THREAT-MODEL T4).

**Create**
```
modules/Identity/database/migrations/2026_12_10_000002_add_context_to_roles_table.php
modules/Identity/src/Enums/RoleContext.php                       platform, organisation, partner
modules/Orgs/database/migrations/2026_12_10_000003_create_org_user_table.php
modules/Orgs/database/migrations/2026_12_10_000004_add_organisation_fks_to_permission_tables.php
modules/Orgs/src/Models/OrgUser.php
modules/Orgs/src/Support/OrgAccess.php
modules/Orgs/src/Support/OrgContext.php                          scoped singleton
modules/Orgs/src/Support/OrgContextMode.php                      enum: none, tree, denied
modules/Orgs/src/Scopes/OrgScope.php
modules/Orgs/src/Concerns/BelongsToOrganisation.php              trait for organisation-owned models
modules/Orgs/src/Actions/AddOrgMember.php
modules/Orgs/src/Actions/RemoveOrgMember.php
modules/Orgs/src/Http/Middleware/ApplyPlatformOrgContext.php      admin panel
modules/Orgs/src/Panels/Admin/Resources/OrganisationResource/RelationManagers/MembersRelationManager.php
app/Support/Permissions/PlatformPermission.php                   checks a permission with no team
tests/Concerns/OrgScopeAssertions.php
```

**Change**
- `app/Support/Modules/ManifestValidator.php` and `ModuleManifest`: optional key `org_permissions` (list, each also in the module's `permissions`) — the permissions an organisation role may hold.
- `modules/Orgs/module.php`: permissions add `orgs.scope.all`, `orgs.portal.access`, `orgs.dashboard.view`, `orgs.team.manage`, `orgs.agreement.accept`, `orgs.applications.review`; `org_permissions: [orgs.portal.access, orgs.dashboard.view, orgs.team.manage, orgs.agreement.accept]`.
- `database/seeders/RolesSeeder.php`: platform roles get `context = platform`; `Admin` gets `orgs.scope.all` (it gets every permission not excluded); new organisation roles `Union admin` (all four org permissions) and `Branch admin` (`orgs.portal.access`, `orgs.dashboard.view`).
- `modules/Identity/src/Panels/Admin/Resources/StaffResource.php`: role options only `context = platform`.
- `modules/Identity/src/Panels/Admin/Resources/RoleResource.php` and `Actions/SaveRole.php`: a "Used for" native select on create (Platform staff, Unions and branches), fixed after; the matrix of an organisation role lists only manifest `org_permissions`; `SaveRole` refuses any other permission on it.
- `modules/Core/src/Actions/UpdateSetting.php`: authorisation for a `User` actor — when the scope implements `App\Support\Settings\ScopeAuthorisation` (new interface, `userMay(User $user, string $permission): bool`), use it; otherwise `PlatformPermission::check($user, $permission)` (team null, so a role held in an organisation never counts for platform settings). `Organisation` implements `ScopeAuthorisation` through `OrgAccess::allows`.
- `modules/Orgs/src/Models/Organisation.php`: uses `BelongsToOrganisation` with column `id`.
- `app/Providers/Filament/AdminPanelProvider.php`: `ApplyPlatformOrgContext` in `authMiddleware` (persistent).
- `CreateOrganisation`: a `User` actor also needs `OrgAccess::allows($actor, 'orgs.organisations.manage', $parent)` when a parent is given.
- `tests/TestCase.php`: `use OrgScopeAssertions`; `orgUser(Organisation $org, array $permissions): User` (a `union` user, active, MFA set up, in `org_user`, with a throwaway organisation role holding the permissions).
- ADR-028. `docs/ARCHITECTURE.md` §6 (`orgs.scope.all` replaces `platform.scope.all`; modes), `docs/DATA-MODEL.md` (`roles.context`, `org_user` moved under Organisations), `docs/SECURITY.md` §2–3, `docs/THREAT-MODEL.md` §4 (helper name as built).

**Spec**
- `roles.context` text not null default `platform` (check `platform`, `organisation`, `partner`). Organisation roles are templates with `roles.organisation_id` null; a person gets one **in** an organisation through `model_has_roles.organisation_id` (spatie teams, S1.10).
- `org_user`: `id`, `organisation_id` FK restrict, `user_id` FK users cascade, `title` varchar(80) nullable, `is_primary` boolean default false, timestamps. Unique (`organisation_id`, `user_id`). Foreign keys added from `roles.organisation_id`, `model_has_roles.organisation_id` and `model_has_permissions.organisation_id` to `organisations` (restrict on delete).
- `PlatformPermission::check(User $user, string $permission): bool` — sets the team to null, unsets the cached `roles` and `permissions` relations, checks, then restores the previous team and relations in `finally`.
- `OrgAccess`:
  - `allows(User $user, string $permission, Organisation $org): bool` — true when (a) `PlatformPermission` gives both `$permission` and `orgs.scope.all`, or (b) one query finds `$permission` on a role the user holds with `model_has_roles.organisation_id` in `$org->ancestorIds()` plus `$org->id` (or as a direct permission in `model_has_permissions` for those ids), and `$org->isUsable()`.
  - `organisationsFor(User $user): Collection<Organisation>` — organisations with an `org_user` row for the user, usable, ordered by `path`; at most 2 queries.
  - `canEnter(User $user, Organisation $org): bool` — `org_user` row, usable, and `allows($user, 'orgs.portal.access', $org)`.
- `OrgContext`: `none()` (no filter: console, queue, public and member pages), `tree(Organisation $root)`, `denied()`; `mode(): OrgContextMode`, `root(): ?Organisation`. Default `none`.
- `OrgScope implements Scope` (added by `BelongsToOrganisation`; column from `static::orgScopeColumn()`, default `organisation_id`): `tree` → `whereIn(column, Organisation::withoutGlobalScopes()->select('id')->where('path', 'like', root.path.'%'))`; `denied` → `whereIn(column, [])`; `none` → nothing. No raw SQL.
- `ApplyPlatformOrgContext` (admin panel): `none` when `PlatformPermission::check($user, 'orgs.scope.all')`, else `denied`.
- `AddOrgMember::handle(User $actor, Organisation $org, User $person, Role $role, ?string $title): OrgUser` — actor allowed `orgs.team.manage` on `$org`; `$role->context` is organisation; every permission of the role is one the actor holds there (or the actor has `orgs.scope.all`); person is type `union`; creates `org_user` and assigns the role with team `$org->id`; audit `orgs.org_user.added` (meta `role`, `user` ulid). `RemoveOrgMember::handle(User $actor, OrgUser $membership)` removes the role rows at that organisation and the row; audit `orgs.org_user.removed`. Access ends on the next request (`canEnter`).
- `MembersRelationManager` (admin): lists people of the organisation with role, title, primary; Remove action (confirmation). Adding people is S2.11 (invite).
- `assertCannotSeeAcrossScope(string $model, Closure $make)`: builds two unions A and B, each with a council and a branch (`organisationTree()`), calls `$make($org)` for each branch and union, then asserts: with `tree(A)` only A's rows are returned by `get()`, `count()`, `find()` of a B row is null; with `tree(A's branch)` only that branch's rows; with `denied` nothing; with `none` everything.

**Tests**
| File | Cases |
|---|---|
| `modules/Core/tests/Unit/ManifestValidatorTest.php` | add: `org_permissions` not in `permissions` fails · not a list fails |
| `modules/Orgs/tests/Feature/OrgAccessTest.php` | a union admin role at the union allows on its branch, not on a sibling union · a branch admin does not reach the parent union · platform staff need `orgs.scope.all` as well · suspended union denies its whole tree · `organisationsFor` lists only the person's usable organisations in 2 queries |
| `modules/Orgs/tests/Feature/OrgScopeTest.php` | `assertCannotSeeAcrossScope(Organisation::class, …)` · `assertCannotSeeAcrossScope(OrgUser::class, …)` · admin panel without `orgs.scope.all` sees no organisations (list empty), with it sees all |
| `modules/Orgs/tests/Feature/OrgMembersTest.php` | add a union user with Union admin and audit · a platform role cannot be given in an organisation · a union admin cannot give a role with more than they hold · removing ends portal access (`canEnter` false) and audits · only union-type users can be added |
| `modules/Identity/tests/Feature/Panels/RoleResourceTest.php` | add: an organisation role's matrix shows only `org_permissions` · saving another permission on it is refused · staff role options exclude organisation roles |
| `modules/Core/tests/Feature/UpdateSettingPermissionTest.php` | add: a role held in an organisation does not allow a platform setting · `Organisation::userMay` allows the definition's permission held at an ancestor |

**Verify**
```bash
php artisan migrate                       # roles.context, org_user, foreign keys
php artisan db:seed --class=RolesSeeder   # Union admin and Branch admin created (twice: no change)
php artisan test --filter='Org|Role|UpdateSetting'   # all pass
composer check                            # green
```

**Gotchas**
- Spatie caches a model's roles and permissions; any code that switches the team must unset those relations and restore them (as `PlatformPermission` does), or a later check in the same request uses the wrong team.
- Code checks permissions only (S1.10 arch test); never `hasRole('Union admin')`.

**Commit:** `feat(orgs): organisation roles, membership, OrgAccess and OrgScope with a scope leak helper [S2.09]`

---

## S2.10 Union portal panel shell

**Goal:** a union admin signs in with email, password and an authenticator app, picks one of their organisations, and sees a placeholder dashboard for it; nothing from another union is reachable. Matches the prototype's back-office shell (`deskShell('union')`): panel-colour side rail, organisation name in the top bar.

**Create**
```
app/Providers/Filament/UnionPanelProvider.php
app/Providers/Filament/Concerns/SharedPanelSetup.php
modules/Orgs/src/Http/Middleware/ApplyTenantOrgContext.php    sets OrgContext::tree and the permission team
modules/Orgs/src/Panels/Union/Pages/Dashboard.php
modules/Orgs/resources/views/panels/union/dashboard.blade.php
```

**Change**
- `bootstrap/providers.php`: `UnionPanelProvider` after `AdminPanelProvider` (ModulesServiceProvider stays first).
- `AdminPanelProvider`: moves the shared parts (brand name, colours, theme CSS, avatar provider, CSP scope script, theme style, announcement, help markers, MFA, the middleware list without `AdminIpAllowlist`) into `SharedPanelSetup::shared(Panel $panel): Panel` and calls it. Admin behaviour does not change (its tests stay green).
- `modules/Identity/src/Models/User.php`: implements Filament `HasTenants`: `getTenants(Panel $panel)` → `OrgAccess::organisationsFor($this)` for `union`, else empty; `canAccessTenant(Model $tenant)` → `OrgAccess::canEnter`. `canAccessPanel('union')` → type `union`, status active.
- `modules/Orgs/module.php`: `panels.union: [Dashboard]`, help key `orgs.union.dashboard`.
- `modules/Core/src/Settings/Schema.php`: `core.hosts.union` (String, null = path `/union`, `core.system.manage`).
- `tests/TestCase.php`: `asUnionAdmin(Organisation $org, array $permissions = []): User` (with `orgs.portal.access`, `orgs.dashboard.view`; sets the union panel and tenant current).
- `docs/ARCHITECTURE.md` §2 (union portal as built).

**Spec**
- Panel `union`: path `union` (or `core.hosts.union`), `->login(Login::class)` (the Identity login page, `staff-login` limiter), MFA required (`AppAuthentication`, recoverable), `->tenant(Organisation::class, slugAttribute: 'ulid')`, `->tenantMenu()` (Filament's switcher: organisation name and type), pages and widgets from manifests `panels.union` / `widgets.union` only, no database notifications (inbox in M8), `spa(false)`. Resources in this panel set `$isScopedToTenant = false`: `OrgScope` does the scoping.
- `ApplyTenantOrgContext` (tenant middleware, persistent): `OrgContext::tree(Filament::getTenant())` and `setPermissionsTeamId($tenant->id)` (unsetting cached relations), so `$user->can()` in portal pages checks roles held at that organisation.
- `Dashboard` (`orgs.dashboard.view`): `h1` the organisation's name, its type and state, and an empty state `orgs.union.dashboard.empty` "Your dashboard fills up as members join. Member approvals start here in the next update." No figures (UNI-01 figures come with members in M3).
- Union admins never see the admin panel (`canAccessPanel('admin')` needs staff) and staff do not get the union panel in M2.
- CSP: the union panel gets the same CSP-safe scope script and view overrides as admin (ADR-023), checked by a test like `AdminPanelCspTest`.

**Tests**
| File | Cases |
|---|---|
| `modules/Orgs/tests/Feature/Panels/UnionPanelTest.php` | guest goes to `/union/login` · staff user refused · union user without MFA sent to set it up · union admin lands on their organisation's dashboard · switcher lists only their organisations · another union's tenant URL refused (404) · suspended union refused · branch admin sees their branch only · `OrgContext` is `tree` for the tenant inside the panel |
| `tests/Feature/Security/UnionPanelCspTest.php` | CSP header present with a nonce, the scope script carries it, no `unsafe-eval` |
| `modules/Core/tests/Feature/Panels/PanelShellTest.php` | add: the union panel registers only `panels.union` classes |

**Verify**
```bash
php artisan test --filter='UnionPanel|PanelShell|AdminPanelCsp'   # all pass
composer check                                                   # green
```
Browser sweep (headless Chrome, as in S1.11 notes) of `/union`: sign-in, MFA set-up, dashboard, organisation switcher, sign-out, 360 px, dark theme; no console errors under the CSP. Record it.

**Gotchas:** Filament's tenant menu is an Alpine dropdown; check it in the sweep. If it fails under the CSP-safe build, use the same fix as ADR-023 (a copied view with a pinned hash), not `'unsafe-eval'`.

**Commit:** `feat(orgs): union portal panel with organisation switcher and dashboard placeholder [S2.10]`

---

## S2.11 Union applications and onboarding

**Goal:** a union applies on the public site, platform staff approve it, the contact is invited as union admin, signs in to the portal and accepts the union agreement (placeholder text) before anything else (ORG-02).

**Create**
```
modules/Orgs/database/migrations/2026_12_11_000001_create_organisation_applications_table.php
modules/Orgs/src/Models/OrganisationApplication.php
modules/Orgs/src/Enums/ApplicationStatus.php                 submitted, approved, rejected
modules/Orgs/src/Data/UnionApplicationData.php
modules/Orgs/src/Actions/SubmitUnionApplication.php
modules/Orgs/src/Actions/ApproveUnionApplication.php
modules/Orgs/src/Actions/RejectUnionApplication.php
modules/Orgs/src/Actions/InviteOrgAdmin.php
modules/Orgs/src/Actions/AcceptUnionAgreement.php
modules/Orgs/src/Http/Controllers/UnionApplicationController.php   create, store, sent
modules/Orgs/src/Http/Middleware/EnsureUnionAgreementAccepted.php  union panel tenant middleware
modules/Orgs/src/Notifications/{UnionApplicationReceived,UnionApplicationAcknowledged,UnionApplicationRejected,OrgAdminInvited}.php
modules/Orgs/src/Panels/Admin/Resources/OrganisationApplicationResource.php (+ List and View pages)
modules/Orgs/src/Panels/Union/Pages/AgreementPage.php
modules/Orgs/resources/views/apply/{form,sent}.blade.php            layouts.site
app/Support/Security/Honeypot.php
```

**Change**
- `modules/Orgs/routes/web.php`: `GET /unions/apply` (`orgs.apply`), `POST /unions/apply`, `GET /unions/apply/sent`.
- `modules/Orgs/module.php`: `panels.admin` adds `OrganisationApplicationResource`; `panels.union` adds `AgreementPage`; notifications `orgs.application.received`, `orgs.application.acknowledged`, `orgs.application.rejected`, `orgs.admin.invited`; help keys `orgs.apply.form`, `orgs.admin.applications`, `orgs.union.agreement`.
- `MembersRelationManager`: "Invite admin" action (name, email, role from organisation roles) → `InviteOrgAdmin`.
- `modules/Identity/src/Http/Controllers/InvitationController.php`: after accepting, `staff` goes to the admin sign-in and `union` to the union panel sign-in.
- `UnionPanelProvider`: `EnsureUnionAgreementAccepted` in tenant middleware.
- Settings (Orgs, platform, `orgs.organisations.manage`): `orgs.applications.reply_days` (Integer, 5), `orgs.union_agreement.version` (String, `draft-1`), `orgs.union_agreement.summary` (Text, null). Core: `core.forms.min_fill_seconds` (Integer, 3), `core.forms.per_ip_per_hour` (Integer, 5), with a `public-form` named limiter reading the latter.
- `ui-copy.md` §9: an Organisations (`orgs.*`) table with the new keys. `docs/DATA-MODEL.md` (`organisation_applications` as built).

**Spec**
- `organisation_applications`: `id`, `ulid` unique, `details` jsonb (name, short_name, state, members_estimate, message), `contact_name` varchar(120), `contact_title` varchar(80) nullable, `contact_email` varchar(254), `contact_phone_e164` varchar(16) nullable, `status` text default `submitted` (check), `reviewer_id` nullable FK users null on delete, `decided_at` nullable, `decision_note` text nullable, `organisation_id` nullable FK organisations restrict, timestamps. Index (`status`, `created_at`).
- Form (`/unions/apply`, `layouts.site`, no prototype screen: built from `x-ui` field components and the prototype's form pattern): union name, short name (optional), state (native select), about how many members (optional, integer), your name, your role in the union (optional), email, phone (optional, `PhoneNumberRule`), anything else (optional, max 1,000), checkbox "I can act for this union" (required). Copy: title `orgs.apply.title` "Bring :brand to your union", body `orgs.apply.body` "Tell us about your union. It takes about 3 minutes. We'll reply by email within :days working days.", button `orgs.apply.button` "Send application". Sent page: `orgs.apply.sent` "Thanks. We've got your application. We'll reply by email within :days working days."
- `Honeypot`: `fields(): array` (hidden `website` input and an encrypted `started` timestamp) and `passes(Request $request): bool` (`website` empty and at least `core.forms.min_fill_seconds` since `started`). A failed check shows the sent page and stores nothing (so a bot learns nothing). The POST also counts against `public-form` (429 page with the ui-copy text).
- `SubmitUnionApplication::handle(UnionApplicationData $data): OrganisationApplication` — stores, notifies every active staff user with `orgs.applications.review` (`UnionApplicationReceived`, mail and database) and the contact (`UnionApplicationAcknowledged`, mail on demand).
- `OrganisationApplicationResource` (`orgs.applications.review`): list (status filter, newest first, contact email masked in the list), view; actions **Approve** and **Reject** (note required, confirmation).
- `ApproveUnionApplication::handle(User $actor, OrganisationApplication $app): Organisation` — in one transaction: `CreateOrganisation` (type union, top level, status onboarding, from `details`), `InviteOrgAdmin` for the contact with role `Union admin`, `status=approved`, `reviewer_id`, `decided_at`, `organisation_id`; audit `orgs.application.approved` (meta `organisation` ulid). An application not `submitted` → `LogicException`.
- `RejectUnionApplication::handle(User $actor, OrganisationApplication $app, string $note): void` — `status=rejected`, note, decision fields; `UnionApplicationRejected` to the contact with the note; audit `orgs.application.rejected`.
- `InviteOrgAdmin::handle(User|string $actor, Organisation $org, string $name, string $email, Role $role): User` — an existing `union` user with that email is added (`AddOrgMember`) and told by email; a new email creates a `union` user with status `invited`, then `AddOrgMember`, then `OrgAdminInvited` with a signed link to `identity.invitation.accept` valid `identity.invitation.valid_hours`; an email that belongs to a staff, member or partner user → `ValidationException` "This email is already used by another kind of account." Audit `orgs.admin.invited`.
- `EnsureUnionAgreementAccepted`: when the tenant's `union()` has `agreement_accepted_at` null, every portal page except `AgreementPage` and sign-out redirects to `AgreementPage`.
- `AgreementPage` (help key `orgs.union.agreement`): `h1` `orgs.agreement.title` "Accept the union agreement"; the `orgs.union_agreement.summary` setting, or `orgs.agreement.placeholder` "The full union agreement is still being written. We'll send it to you before your members can join. By accepting, you agree to work with us on the terms we discussed."; version shown; fields typed full name (`orgs.agreement.name` "Type your full name to sign") and the checkbox `orgs.agreement.confirm` "I accept the union agreement for :union"; button `orgs.agreement.button` "Accept and continue". Only people with `orgs.agreement.accept` at the union see the form; others see `orgs.agreement.waiting` "An admin of :union needs to accept the agreement first."
- `AcceptUnionAgreement::handle(User $actor, Organisation $union, string $signedName): void` — sets `agreement_version`, `agreement_accepted_at`, `agreement_accepted_by`, `agreement_signed_name`; status onboarding → active; audit `orgs.agreement.accepted` (meta `version`). Already accepted → no change. The `agreements` and `agreement_acceptances` tables arrive in M4; that slice copies these values across.
- Personal data: contact details live only in `organisation_applications` and the invited user; never logged; the list masks email.

**Tests**
| File | Cases |
|---|---|
| `modules/Orgs/tests/Feature/UnionApplicationFormTest.php` | form renders with help key and no brand name typed · valid application stored, reviewers and contact emailed · missing fields show the error summary · honeypot filled or sent too fast: sent page, nothing stored · sixth post in an hour gets 429 |
| `modules/Orgs/tests/Feature/UnionApplicationReviewTest.php` | needs `orgs.applications.review` · approve creates an onboarding union, invites the contact as Union admin, audits · approving twice refused · reject needs a note, emails the contact, audits · list masks email · list query count below 10 with 25 applications |
| `modules/Orgs/tests/Feature/InviteOrgAdminTest.php` | new email gets an invited union user, membership and signed link · existing union user is added · staff email refused · accepting the link sets a password and sends the person to the union sign-in |
| `modules/Orgs/tests/Feature/UnionAgreementTest.php` | onboarding union: dashboard redirects to the agreement page · a Branch admin sees the waiting text · accepting records version, time, person and name, makes the union active, audits · after accepting the dashboard opens · a council under the union follows the union's agreement |

**Verify**
```bash
php artisan migrate                            # organisation_applications created
php artisan test --filter='UnionApplication|InviteOrgAdmin|UnionAgreement'   # all pass
composer check                                 # green
```
Browser: apply at 360 px; approve in the admin panel; open the invite from Mailpit; set password and MFA; accept the agreement; see the dashboard. Record it.

**Commit:** `feat(orgs): union applications, admin invitations and agreement acceptance [S2.11]`

---

## S2.12 Member app shell

**Goal:** the member app has its frame: installable from brand settings, a service worker skeleton with an offline page, the top bar, the five-tab bar with the raised centre Card tab, the offline bar, the welcome and language screen, and a theme choice. Tab screens are placeholders that M3 fills. Screens: prototype **Welcome and language**, the member app shell (`TOPBAR_HOME`, `tabbar`), the offline bar on **Loading, empty, error, offline**, and the Settings list of **Me**.

**Create**
```
modules/Members/** (module:make Members)
modules/Members/module.php
modules/Members/src/MembersServiceProvider.php
modules/Members/src/Support/MemberTabs.php
modules/Members/src/Http/Controllers/WelcomeController.php
modules/Members/src/Http/Controllers/TabController.php      home, deals, card, wallet, me
modules/Members/resources/views/welcome.blade.php           layouts.flow
modules/Members/resources/views/tabs/{home,deals,card,wallet,me}.blade.php   layouts.app
modules/Members/resources/views/partials/tab-bar.blade.php
modules/Core/src/Http/Controllers/WebManifestController.php
modules/Core/src/Http/Controllers/AppIconController.php     svg, png
modules/Core/src/Http/Controllers/ServiceWorkerController.php
modules/Core/src/Actions/SetThemeMode.php
modules/Core/resources/js/sw.js                             template (version and file list filled in)
modules/Core/resources/views/offline.blade.php              layouts.flow
modules/Identity/database/migrations/2026_12_11_000002_make_users_theme_nullable.php
```

**Change**
- `modules/Core/routes/web.php`: `GET /manifest.webmanifest`, `GET /app-icon.svg`, `GET /app-icon-{size}.png` (`size` 192 or 512), `GET /sw.js`, `GET /offline`, `POST /theme` (`SetThemeMode`), and `GET /locale` (query `code`) on `LocaleController` beside the path form.
- `modules/Core/src/Http/Middleware/EnsureInstalled.php`: lets `/manifest.webmanifest`, `/sw.js`, `/app-icon*` and `/offline` through.
- `app/Http/Middleware/SecurityHeaders.php`: CSP adds `worker-src 'self'` and `manifest-src 'self'` (with `'strict-dynamic'`, `'self'` in `script-src` would not cover the worker).
- `resources/views/layouts/partials/head.blade.php`: `<link rel="manifest">`, `<meta name="theme-color">` (`theme.primary`), `<link rel="icon" href="/app-icon.svg" type="image/svg+xml">`, and `apple-touch-icon` (`/app-icon-192.png`) only when `brand.logo` is set.
- `resources/js/app.js`: registers `/sw.js` when `'serviceWorker' in navigator`; `Alpine.data('autoSubmit')` (submits its form on `change`).
- `resources/css/components.css`: port `.poster` and `.facts` from the prototype.
- `modules/Core/src/Theme/ThemeCss.php`: `mode()` order: `theme` cookie → signed-in user's `theme` (when not null) → `theme.default_mode`.
- `users.theme` becomes nullable with no default; existing `auto` rows become null (null = not chosen).
- `modules/Identity/src/Actions/SignOutMember.php` / `SignOutController`: redirect to `/welcome` (prototype: Sign out → Welcome). **Test change:** `modules/Identity/tests/Feature/SignOutTest.php` "sign out here" asserts `/welcome` instead of `/sign-in`.
- `bootstrap/app.php`: `redirectUsersTo('/app')` unchanged; `/welcome` for a signed-in member redirects to `/app`.
- `resources/svg/icons/`: add `globe.svg` and `logout.svg` from the prototype sprite (`lock.svg` is already there); list a name in `dynamic-icons.txt` only when it is passed as a prop.
- `ui-copy.md` §9: the new `members.*` keys below. `docs/ARCHITECTURE.md` §13 (PWA as built), `DESIGN.md` §8 (what the service worker caches in M2).

**Spec**
- Members manifest: `requires: [Core, Identity]`, `can_disable: false`, routes web, help keys `members.welcome`, `members.home`, `members.deals`, `members.card`, `members.wallet`, `members.me`.
- Routes: `GET /welcome` (`members.welcome`, no auth); `member-app` group: `GET /app` (`members.home`), `/app/deals`, `/app/card`, `/app/wallet`, `/app/me`.
- `MemberTabs::items(): array` — five items in this order with icons from the prototype: Home (`home`), Deals (`tag`), Card (`qr`, raised centre), Wallet (`wallet`), Me (`user`); labels `members.tabs.*`. Each tab view sets `@section('tab-bar')` with `current`.
- Top bar on tab screens: `x-ui.top-bar` with brand mark and `brand('name')`; messages and help icons are left out until the inbox (M8) and help centre (M9) exist (passing `null` hides them).
- Placeholders (each with `h1` and `x-ui.empty-state`): Home `members.home.hello` "Hello, :name" (or `members.home.hello_anon` "Hello" when the name is null) and `members.home.empty` "Your savings show here once you start using deals."; Deals `members.deals.title` "Deals", `members.deals.empty` "Deals for your union show here soon."; Card `members.card.title` "Your card", `members.card.empty` "Your member card shows here once your union confirms you."; Wallet `members.wallet.title` "Wallet", `members.wallet.empty` "Your wallet balance and history show here."; Me: settings list from the prototype's Me screen — "Security and devices" (meta `identity.devices.count` "Signed in on :count devices", link `/app/me/security`), "Language" (meta the current language, link `/welcome`), "Appearance" (`members.me.appearance`) with `x-ui.segmented` radios Match my phone / Light / Dark (`members.me.theme.auto|light|dark`) posting to `/theme`, and a Sign out button (POST `/sign-out`, `members.me.sign_out` "Sign out").
- Welcome (prototype `SCREENS.welcome`): `layouts.flow`, no stepper; `.poster` with display `h1` `members.welcome.title` and `members.welcome.body`; `.facts` list `members.welcome.fact_bills` "Airtime, data and bills for less", `members.welcome.fact_deals` "Deals at shops near you", `members.welcome.fact_group` "Buy together, pay less"; field `members.welcome.language` with a native select of `core.locales` (names from `core.locales.*`), inside a GET form to `/locale` (`back=/welcome`) with `autoSubmit` and a visible "Change language" button (`members.welcome.change_language`) for no-JS use; footer `members.welcome.start` "Get started" (primary, `/sign-in`) and `members.welcome.have_account` "I already have an account" (ghost, `/sign-in`).
- `SetThemeMode::handle(?User $user, string $mode): Cookie` — `auto`, `light` or `dark` else `InvalidArgumentException`; saves `users.theme` for a signed-in user; returns the `theme` cookie (1 year). Back to the referring page (same host) with the new `data-theme`.
- `/manifest.webmanifest` (`application/manifest+json`, `Cache-Control: public, max-age=300`): `name` `brand('name')`, `short_name` `brand('short_name')`, `start_url` `/app`, `scope` `/`, `display` `standalone`, `lang` the html lang, `background_color` the light paper token, `theme_color` `theme.primary`, `icons`: `/app-icon.svg` (`sizes: any`, `purpose: any maskable`) always, plus `/app-icon-192.png` and `/app-icon-512.png` when `brand.logo` is set. A brand change shows in the next response (no cache beyond 5 minutes, no build).
- `/app-icon.svg`: a square in `theme.primary` with the first letter of `brand('short_name')` in its `on-` colour (system font), `image/svg+xml`. `/app-icon-{size}.png`: the logo (PNG, JPEG or WebP read with GD) centred on the paper colour with 10% padding (maskable safe zone), cached on the public disk at `app-icons/{sha1(logo path)}-{size}.png`; 404 when there is no logo or GD cannot read it.
- `/sw.js` (`text/javascript`, `Cache-Control: no-cache`, `Service-Worker-Allowed: /`): `sw.js` with `__VERSION__` (sha1 of `public/build/manifest.json`) and `__PRECACHE__` (JSON: `/offline`, the built `app.css` and `app.js` URLs, `IconSprite::url()`, `/app-icon.svg`). Behaviour: install precaches into `app-shell-{version}`; activate deletes other `app-shell-*` caches; fetch handles same-origin GET only, never `/admin`, `/union`, `/livewire`, `/install` or `/sign-in*`; navigations network-first falling back to the cached `/offline`; `/build/*` and icons cache-first; everything else straight to the network. No writes offline. (The member card and receipts join the cache in M3 and M6.)
- `/offline` page: `core.offline.title` "You're offline", `core.offline.body` "Check your data or Wi-Fi, then try again."
- Offline bar: already in `layouts.app` and `layouts.flow`; `app.js` shows it on `offline` and hides it on `online` (S1.12). This slice checks it on the new screens.
- Brand: no name typed anywhere; the manifest, icon, top bar and titles read `brand()`.

**Tests**
| File | Cases |
|---|---|
| `modules/Members/tests/Feature/WelcomeTest.php` | shows the poster, facts, language select with five languages, both buttons and the help key · choosing Yorùbá sets `<html lang="yo">` on the next page (GET form) · signed-in member goes to `/app` |
| `modules/Members/tests/Feature/MemberShellTest.php` | each tab needs a member (guest → `/sign-in`) · tab bar has five items, the third is the centre tab, the current tab has `aria-current="page"` · top bar shows `brand('name')` · offline bar is present and hidden · Me lists security (with the device count), language, appearance and sign out · placeholders show their copy · renaming `brand.name` shows on the next request |
| `modules/Core/tests/Feature/WebManifestTest.php` | JSON fields from brand and theme settings · a brand rename shows at once · PNG icons listed only with a logo · reachable before install |
| `modules/Core/tests/Feature/AppIconTest.php` | SVG holds the first letter and the primary colour · PNG 192 and 512 made from a logo and cached · 404 without a logo |
| `modules/Core/tests/Feature/ServiceWorkerTest.php` | headers · version changes with the build manifest · precache list holds the built files and `/offline` · `node --check` passes on the output (`Process`) |
| `modules/Core/tests/Feature/ThemeModeTest.php` | `/theme` sets the cookie and the user's choice · user's choice used on another browser · default mode used when the user has not chosen · bad mode refused |
| `tests/Feature/Security/SecurityHeadersTest.php` | add a case: CSP holds `worker-src 'self'` and `manifest-src 'self'` |

**Verify**
```bash
php artisan migrate                       # users.theme nullable
npm run build && npm run budget           # JS and CSS under budget
php artisan test --filter='Welcome|MemberShell|WebManifest|AppIcon|ServiceWorker|ThemeMode|SecurityHeaders'   # all pass
composer check                            # green
```
Browser (Chromium, local): welcome at 360 px in light and dark, change language, sign in, every tab, Me → appearance dark, DevTools Application tab shows the manifest and an active service worker; go offline: the offline bar shows and a new navigation shows `/offline`; Lighthouse "installable" check passes (record whether it needs the PNG icons; if so, note that installing needs a logo upload). Compare with the prototype's Welcome and language, Home shell and offline states.

**Commit:** `feat(members): member app shell with manifest, service worker, tabs, offline bar, welcome and theme [S2.12]`

---

## S2.13 Milestone close

**Steps**
1. Fresh clone of the branch into a temp folder with its own database (as in S1.17), `bash scripts/setup-env.sh`, test keys, `composer check` green. Then `composer audit --locked` and `npm audit --omit=dev --audit-level=high` clean.
2. `php artisan migrate:fresh --seed && php artisan cache:clear && php artisan platform:sync && php artisan platform:sync` (second run changes nothing) and `php artisan audit:verify` → OK.
3. Manual smoke at 360 px in light and dark (record results in PROGRESS.md): installer with the SMS step (fake values, then "Set up later") and the health page SMS line; member sign-in by code (fake outbox), a second browser triggers the new-device notice, sign out the first from the second, sign out everywhere; app PIN on, reopen, unlock, forgot path; create federation → union → council → branch in the admin panel and open each organisation's settings page (no real setting allows union scope until M3, so the page shows its empty state; the cascade and locks are proved by `OrganisationSettingsCascadeTest` and `OrganisationSettingsPageTest` with the fixture module); apply as a union on `/unions/apply`, approve, accept the invite, set up MFA, accept the agreement, see the dashboard, switch organisation; welcome screen language change; every tab; offline bar and offline page; install check. Change `brand.name` and check it on the sign-in screens, the code text message (fake outbox), the new-device text, the welcome screen, the top bar, the manifest, the app icon letter, the union portal and the union application emails.
4. Headless browser sweep of the union portal and the new admin screens under the CSP (no console errors).
5. Docs match what was built: DATA-MODEL (sign_in_codes, devices, users changes, organisations, org_user, organisation_applications, roles.context), ARCHITECTURE §2, §6, §13, SECURITY §1–3, INTEGRATIONS §4, CONFIGURATION §3 and §14, MESSAGING §3 (SMS channel as built), THREAT-MODEL (T3, T4, T16, T17 status; review the threat table for M2 changes), ui-copy.md §9, DEPLOYMENT (installer steps, Termii set-up), AGENTS.md §5 (`sms:fake-outbox`).
6. PROGRESS.md: every M2 slice `done` with commit and test count; which environments ran the full gate; milestone status `done`.
7. Pull request from the M2 branch to `main` with the acceptance table, hosted CI (or "CI not run" as in M1), merge with a merge commit, tag `m2` (and `m1` if still missing, on `053b34d`), as in [README.md](README.md) §8.

**Done when:** all of the above, and the acceptance checks pass.

### M2 acceptance checks
| PRD ID | Check |
|---|---|
| MEM-01 | A person types a Nigerian mobile number, gets a 6-digit code by text message (fake driver in tests, Termii in production), types it and is signed in as a member. Codes are hashed, expire after 10 minutes, allow 5 tries and a resend after 60 seconds, with per-phone, per-IP and per-range caps and a region block. The WhatsApp link appears only when a WhatsApp sender is available. |
| MEM-11 | Security and devices lists where the member is signed in; signing out one device ends it on its next request; Sign out everywhere ends every other device; a new device triggers a text message; an optional app PIN locks the app after idle time and locks for 15 minutes after 5 wrong tries. |
| ORG-01 | Platform staff build federation → union → council (nested) → branch in the admin panel; invalid parents are refused; every change is audited. |
| ORG-02 | A union applies on the public site; staff approve; the contact is invited as union admin, signs in with MFA and must accept the union agreement before using the portal. |
| CFG-01 | A setting allowed at union and branch level resolves branch → council → union → platform → default, shows where its value comes from, and a lock at union stops branches changing it. |
| CFG-05 | A role held in one organisation gives nothing in another or on the platform; organisation roles can hold only `org_permissions`; `assertCannotSeeAcrossScope` passes for every scoped model. |
| PLT-01 | The installer sets up text messages and sends a test message, or records that the owner skipped it. |
| PLT-03 | The welcome screen lets a person choose any of the five languages before signing in. |
| PLT-04 | The health page shows whether text messages work (not set up, provider failing, test skipped, daily cap reached). |
| PLT-07 | A brand rename shows on the next request in the sign-in screens and texts, the welcome screen, the member app top bar, the web manifest, the app icon and the union portal. `scripts/check-terms.sh` passes. |
| UNI-01 (shell) | A union admin reaches only their own organisations in the union portal and sees a dashboard placeholder for each. |

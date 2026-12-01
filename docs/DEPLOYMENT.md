# Deployment

Target: one low-cost VPS running Coolify, with Cloudflare in front. After first setup, everything runs from Coolify (deploys) and the admin panel (configuration).

## 1. Starting setup

| Item | Choice | Rough monthly cost |
|---|---|---|
| VPS | 4 vCPU, 8 GB RAM, 160 GB NVMe, Ubuntu 24.04 LTS (for example Hetzner, DigitalOcean, Vultr, Contabo) | US$10–30 |
| Coolify | Self-hosted, on the same VPS at first | Free |
| DNS, TLS, CDN, firewall | Cloudflare free plan | Free |
| Object storage | Cloudflare R2 or Backblaze B2 (files and backups, separate buckets and keys) | Under US$5 at launch |
| Staging | A second small VPS (2 vCPU, 4 GB) or a separate Coolify project on the same server | US$5–10 |

Messaging (SMS, WhatsApp, email) and payment fees are usage-based and not included.

## 2. Services

Deployed as one Coolify **Docker Compose** resource from the repo (`docker-compose.coolify.yml`), plus Coolify-managed databases.

| Service | Image | Command | Notes |
|---|---|---|---|
| `web` | App image | PHP-FPM + Nginx (serversideup/php base) | Health check `/up`. Runs migrations and cache warm-up on start (only this service). |
| `worker` | App image | `php artisan horizon` | Graceful stop on deploy |
| `scheduler` | App image | `php artisan schedule:work` | One instance only |
| `postgres` | Coolify PostgreSQL 17 | | Scheduled backups to S3 |
| `valkey` | Coolify Valkey (or Redis) | | `maxmemory` 512 MB, `allkeys-lru` for the cache database; queue and session databases set to `noeviction` in a separate instance if memory pressure appears |

Memory plan on 8 GB: Coolify and system ~1.5 GB, Postgres 2 GB (`shared_buffers` 1 GB), Valkey 0.5–1 GB, web 1.5 GB (FPM `pm.max_children` sized to RAM), worker 1 GB, headroom 1 GB.

## 3. The image

This is the production image. The development tools image (`docker/dev/Dockerfile`, [DEVELOPMENT.md](DEVELOPMENT.md)) is separate and never deployed. Image, container, volume and database names are neutral (`app`, `platform`); none carries the brand.

Multi-stage `Dockerfile`:
1. `vendor` (`composer:2`): `composer install --no-dev --no-scripts --prefer-dist --no-autoloader`, then, with the source copied, `composer dump-autoload --no-dev --optimize --classmap-authoritative`. PHP extensions are checked in the final stage, which has them.
2. `assets` (`node:22-alpine`): `npm ci`, then only what the build reads (`resources`, `modules`, `app`, the build and budget scripts, `vite.config.js`, `budgets.json`, `.gitignore`, and Filament's CSS from the `vendor` stage), then `npm run build && npm run budget`. A budget over its limit fails the build.
3. `app` (`serversideup/php:8.4-fpm-nginx-alpine`, Alpine, ADR-029): extra extensions `intl bcmath gd exif redis pcntl zip` (`install-php-extensions`; `zip` and the built-in `xmlreader` read XLSX member lists, ADR-032; `exif` reads the orientation of payslip photos before they are re-encoded, S3.09; the CI image job checks all three) and `icu-data-full` (ICU data for every locale); `docker/php/conf.d/zz-app.ini` (OPcache with `validate_timestamps=0`, 192 MB, 20,000 files; realpath cache 4096K; `memory_limit` 256M; uploads 12M, posts 14M, so a member list of `members.lists.max_upload_mb` (default 10) fits; `expose_php` off; strict session ids); the app (minus `.dockerignore`), `vendor`, `public/build` and `public/fonts`; then `package:discover` and `filament:assets` with `APP_ENV=build`. Runs as `www-data`. Defaults: `PHP_OPCACHE_ENABLE=1`, `AUTORUN_ENABLED=false`, `SSL_MODE=off` (TLS ends at the proxy), and the same upload limits for the base image and Nginx: `PHP_UPLOAD_MAX_FILE_SIZE=12M`, `PHP_POST_MAX_SIZE=14M`, `NGINX_CLIENT_MAX_BODY_SIZE=14M` (keep the three and `zz-app.ini` together; raising `members.lists.max_upload_mb` above 10 needs them raised too, or the upload hint shows PHP's lower limit). Nginx listens on **8080**. No Node, no Composer, no dev tools. Size limit 300 MB (checked by CI).

The image holds no secrets and no environment. The app will not boot as production without `APP_KEY` and `HASH_KEY`, so nothing at build time caches config or boots it as production. To try an image by hand: `docker run --rm -e APP_KEY=base64:... -e HASH_KEY=base64:... app:test php artisan --version`.

Start-up (`docker-compose.coolify.yml`):

| Service | Command | Start-up |
|---|---|---|
| `web` | the base image's PHP-FPM and Nginx, port 8080 | `AUTORUN_ENABLED=true`: the base image links storage and runs `migrate --force` (`AUTORUN_LARAVEL_MIGRATION=true`), then `docker/entrypoint.d/60-platform-sync.sh` runs `php artisan platform:sync && php artisan optimize`. Health check `curl -fsS http://localhost:8080/up`. |
| `worker` | `php artisan horizon` | none. `stop_grace_period` 60 s, so jobs in progress finish. Health check `healthcheck-horizon` (base image). |
| `scheduler` | `php artisan schedule:work` | none. One instance only. Health check `healthcheck-schedule` (base image). |

All three read the same variables (§5); Coolify passes only the variables named in the compose file. With `FILESYSTEM_DISK=local`, uncomment the shared `app-storage` volume in the compose file so all three see the same files.

The hosted CI `image` job builds the image (not pushed), fails over 300 MB, checks `php artisan --version`, the extensions, WebP, Argon2id, Yoruba ICU data and the health check scripts, and scans it with Trivy, failing on critical vulnerabilities that have a fix.

## 4. First-time setup (the only terminal work)

1. Create the VPS. Add an SSH key, turn on the provider firewall (allow 22 from your IP only, 80 and 443 from Cloudflare ranges).
2. Install Coolify with its one-line installer. Open the Coolify dashboard and create the admin account. Turn on Coolify 2FA.
3. Point DNS at the server through Cloudflare (proxied): main domain plus `app`, `partners`, `unions`, `admin`, `api` subdomains (or one domain with paths). SSL mode: Full (strict).
4. In Coolify: add the Git repository (GitHub app or deploy key), create PostgreSQL and Valkey, then the Compose resource. Set environment variables (§5). Set the domains on the `web` service with its port, for example `https://example.ng:8080` (the worker and scheduler have no domain).
5. Set Coolify scheduled database backups to the backup bucket (hourly, keep 30 days) and Coolify notifications (email) for deploy failures and backups.
6. Set `INSTALL_TOKEN` in Coolify (32 or more random characters, for example `openssl rand -hex 24`), deploy, and open `https://<domain>/install`. Until setup finishes, every page goes there.
   - Enter the setup code (`INSTALL_TOKEN`). Five wrong codes lock the installer for 1 hour.
   - Server check: database, cache, disk space, email, `APP_KEY`, `HASH_KEY` (base64, 32+ bytes), file storage (write and delete on each disk), queue worker (a test job on each queue, run within 10 seconds), scheduled tasks (a warning only) and HTTPS. A failed check blocks Next.
   - Your account: name, email and password. It becomes the Owner, with every permission.
   - The brand: name, short name, code for member IDs (suggested from the name), help email address and default language. All can be changed later in Settings → Brand.
   - Email: shows the mail settings from the server and sends a test email to the owner. Skipping leaves a warning on System → Health.
   - Text messages: choose Termii (API key, sender ID registered with Termii, base URL from the Termii dashboard) or Set up later. The API key is saved encrypted at once and never shown again. Send a test message (at most 3 per setup session) to a phone number you type, then choose "Yes, it came" or "Skip for now". Skipping, or Set up later, leaves a warning on System → Health; with Set up later members cannot sign in until text messages are set up in Settings → Messaging.
   - Finish: records `core.installed_at`, after which `/install` answers 404. Sign in at `/admin`; the panel asks for an authenticator app first.
7. Remove `INSTALL_TOKEN` from Coolify and redeploy.

Later milestones add to the installer: VAPID keys for web push, and the email DNS records (§6).

## 5. Environment variables

Infrastructure and secrets only. Business settings live in the database.

```
APP_NAME=Platform    # fallback only, never shown; the brand comes from settings
APP_ENV=production
APP_KEY=             # php artisan key:generate --show (store a copy in a password manager)
APP_URL=https://example.ng
HASH_KEY=            # separate key for HMAC lookups, base64, 32 bytes
INSTALL_TOKEN=       # 32+ random characters; needed once to run /install, then remove
APP_MAINTENANCE_DRIVER=cache
DB_CONNECTION=pgsql
DB_HOST= DB_PORT=5432 DB_DATABASE= DB_USERNAME= DB_PASSWORD=
REDIS_CLIENT=phpredis
REDIS_HOST= REDIS_PASSWORD= REDIS_PORT=6379
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
FILESYSTEM_DISK=s3   # or local
AWS_ACCESS_KEY_ID= AWS_SECRET_ACCESS_KEY= AWS_DEFAULT_REGION=auto AWS_BUCKET= AWS_ENDPOINT= AWS_USE_PATH_STYLE_ENDPOINT=true
PRIVATE_BUCKET=
LOG_CHANNEL=stderr
LOG_LEVEL=info
TRUSTED_PROXIES=*    # behind Coolify proxy and Cloudflare
```

Provider credentials (payments, SMS, email API keys) are entered in the admin panel, not here. Until the email provider settings reach the admin panel, mail is sent with Laravel's `MAIL_*` variables (`MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`); `docker-compose.coolify.yml` passes them through. `.env.example` mirrors this list.

## 6. Email DNS

The installer and System → Health show the records needed and whether they are live: SPF include for the email provider, DKIM keys, DMARC (`p=none` at first, `quarantine` after 30 days of clean reports), and a return-path or bounce subdomain. Separate subdomains for transactional (`mail.`) and marketing (`news.`) mail.

## 7. Deploys

- During the build: each milestone is merged to `main` through a pull request that runs hosted CI, then tagged `mN`. Coolify deploys staging from the tag. Production deploys from a tag the owner picks.
- After launch: push to `main` → CI (tests, budgets, audit) → Coolify webhook deploys only if CI passes. Set the repository variable `CI_EVERY_PUSH` to `true` at that point.
- Coolify builds the new image, starts it, waits for `/up` to pass, then switches traffic and stops the old container. Workers finish current jobs before stopping (Horizon graceful terminate, `stop_grace_period` 60 s).
- Migrations must be backward compatible with the previous release (AGENTS.md §8) because old and new code overlap briefly.
- Roll back: redeploy the previous image from Coolify. Because migrations are additive, the old code runs against the new schema.
- The admin panel shows the running version and changelog after each deploy.

## 8. Backups and restore

| What | How | Kept |
|---|---|---|
| Database | Coolify scheduled `pg_dump` to the backup bucket, hourly | 30 days |
| Database, point in time (built in M10) | WAL archiving with a sidecar (wal-g) for point-in-time recovery | 7 days of WAL |
| Files | Already in object storage; bucket versioning on, lifecycle 30 days for old versions | 30 days |
| Config bundle | Nightly export of settings, templates, translations and pages (no secrets) to the backup bucket | 90 days |

Admin → System → Backups shows the latest backup time and size from Coolify's API and offers a "Back up now" button.

**Restore drill (quarterly, and before launch):** new VPS → Coolify → restore the latest dump into a new Postgres → deploy the same image → point a test domain → check sign-in, ledger balances and file access. Record the time taken.

## 9. Key rotation

- `APP_KEY`: Laravel's `APP_PREVIOUS_KEYS` lets the app read data encrypted with old keys while re-encrypting on write. A queued upgrade task re-encrypts all encrypted columns.
- `HASH_KEY`: rotation needs a re-hash task over member lists and lookup columns. Plan it; don't do it casually.
- Integration credentials: replace in the admin panel; old values kept for 24 hours for in-flight webhooks.

## 10. Monitoring

- Coolify: container health, restarts, disk, deploy notifications.
- Admin → System → Health: queues, failed jobs, scheduler heartbeat, Horizon status, slow queries, error groups, mail and SMS provider health, bills float, disk usage, last backup.
- External uptime check (any free monitor) on `/up` and the member app home, alerting by email and SMS.
- Alerts (email to owners, configurable): failed jobs over threshold, queue wait over 2 minutes, scheduler missed, disk over 80%, backup older than 2 hours, provider down, bills float low, daily error spike.

## 11. Scaling path

1. Bigger VPS (vertical) and tune FPM, Postgres and Horizon processes.
2. Move Postgres to its own server (or a managed database), keep the app on the first.
3. Add a second app server in Coolify. Sessions and cache already live in Valkey; files in object storage; only one `scheduler`.
4. Add Laravel Octane (FrankenPHP) for the member app if CPU becomes the limit (ADR needed: check for state leaks first).
5. Separate the `bulk` queue onto its own worker server during heavy broadcast periods.

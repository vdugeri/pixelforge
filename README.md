# Prompt Edit — Pixelforge image generation

A Laravel 12 + Inertia 3 + Vue 3 + TypeScript application where authenticated users
generate images through the [Pixelforge](https://pixelforge.promptedit.dev/docs) API.
Users see a conservative price estimate before submitting, watch live status, and are
charged Pixelforge's exact token cost plus a 25% markup in USD.

Everything runs locally in Docker: Laravel, Vite, a queue worker, the scheduler and
PostgreSQL 18.

## What is implemented

- Session auth (login, open registration, logout) with a seeded demo user and operator.
- Create page with prompt, size, quality and up to four reference image URLs.
- Live **estimated maximum** price, computed from `GET /v1/pricing` (text +15%,
  maximum reasoning tokens, exact output tokens).
- Asynchronous submission via the database queue with `Idempotency-Key` and
  `metadata.reference`.
- Webhook ingestion with raw-body HMAC verification, event-id deduplication,
  forward-only state transitions, out-of-order tolerance and charge-once ledger.
- Polling fallback, stale-generation watchdog and unprocessed-event recovery.
- Exact money in integer **nano-USD** (`1 USD = 1_000_000_000`); no floats.
- Structured JSON logs with `request_id`, generation/reference and provider ids.
- Per-operation circuit breakers (`create`, `read`, `pricing`, `usage`) backed by
  Postgres, plus an outbound request-rate limiter.
- Stretch: credit balances with holds/affordability blocking, fake credit purchases,
  and an admin report that reconciles provider cost/tokens against `GET /v1/usage`.

## Architecture

The app is organised by feature, not by technical layer:

```
app/Domain/
  Identity/     users, session auth
  Generation/   create/estimate/history, state machine, jobs, repository
  Billing/      nano-USD value object, ledger, holds, balances
  Pixelforge/   anti-corruption layer: HTTP clients, DTOs, pricing,
                signature verification, webhooks, circuit breakers, usage sync
  Reporting/    admin report, usage records, reconciliation
  Support/Logging/  JSON formatter, processors, correlation middleware/listeners
```

Every feature follows the same flow:

```
Controller (validate → call one service → return Inertia/JSON)
  → Service (business logic, transactions)
    → Repository (all Eloquent queries)
      → Actions (small stateless steps) / DTOs / value objects
```

Controllers only inject services. Services inject repository contracts, which are
bound to Eloquent implementations in each domain's service provider. Routes for each
feature live in `routes/domains/*.php`; `routes/webhooks.php` is stateless (no session,
no CSRF) and signature-protected.

## Money and pricing

- `NanoUsd` stores signed integers; the 9-decimal provider amounts parse exactly.
- Rate card comes from `GET /v1/pricing`, cached for five minutes with a last-known-good
  fallback. Each generation stores the `rates` returned at creation and is billed with
  those fixed rates.
- Provider cost = `Σ tokens × ratePerTokenNano`.
- User price = `ceil(providerCost × (100 + markup) / 100)`; the 25% markup can produce
  a fraction of a nano-dollar, so we round up.
- The pre-submit figure is a **conservative maximum** and is labelled that way. The
  actual amount is recorded when the generation succeeds.
- Failed generations cost nothing: actual costs are `0`, no ledger entry is written,
  and the credit hold is released.

## Idempotency and ordering

- `reference` (ULID) is both our correlation id and Pixelforge's `Idempotency-Key`;
  it is also sent as `metadata.reference`.
- `provider_events.provider_event_id` is unique, so the same webhook event is stored
  and processed at most once.
- `ledger_entries.generation_id` is unique, so a generation can be charged once even
  if two different events race.
- Status transitions are forward-only (`queued → processing → succeeded|failed`);
  terminal states never change and webhooks/polling share the same transition function.
  The one exception: a generation the watchdog failed with `provider_timeout` is
  recovered (and charged once) if the provider later reports it succeeded, because the
  provider bills us for it. A result whose provider id differs from the one already
  stored for that reference is ignored and logged.
- Events that arrive before the create response are resolved by `metadata.reference`.
- `ping` events are acknowledged and ignored.

## Rate limits and circuit breaking

- Outbound Pixelforge calls share a cache-backed budget of 55 requests/minute.
- `Retry-After` is honoured, with capped exponential backoff and jitter.
- Terminal errors (`content_policy_violation`, `validation_failed`, `invalid_api_key`,
  `idempotency_key_reused`, `daily_limit_exceeded`) fail the generation without retry
  and without billing.
- Separate breakers per operation: 5 qualifying failures in 60s opens the breaker for
  30s (doubling to 5 minutes); a half-open probe is leased for 20s. `4xx` and `429`
  responses do not trip the breaker. While open, jobs release and generations stay
  queued. After 15 minutes the watchdog asks the provider one last time: finished work
  is settled, still-running work is failed (`provider_timeout`, unbilled), and work it
  cannot verify is left alone until the 60-minute hard timeout. Poll and submit jobs
  are unique per generation, so outages do not accumulate duplicates.
- Inspect/reset with:

```bash
docker compose exec app php artisan pixelforge:circuit status
docker compose exec app php artisan pixelforge:circuit reset --operation=create
docker compose exec app php artisan ops:snapshot
```

## Local development (Docker)

Prerequisites: Docker Desktop (or Docker Engine + Compose v2). No host PHP/Node needed.

```bash
cp .env.example .env
# macOS: set WWWUSER=$(id -u) and WWWGROUP=$(id -g) in .env
docker compose build
docker compose run --rm app composer install
docker compose up -d
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

Or `make bootstrap`. The `vite` container installs npm dependencies into its named
`node_modules` volume on first start, so no host Node install is needed.

Set `WWWUSER`/`WWWGROUP` in `.env` to `id -u` / `id -g` so files written into the
bind mount keep host ownership (especially on macOS, where the default 501/20 differs
from the template's 1000/1000).

Services:

| Service | URL / purpose |
| --- | --- |
| `app` | http://localhost:8000 (`php artisan serve`) |
| `vite` | http://localhost:5173 (HMR) |
| `queue` | `queue:work --queue=webhooks,default` |
| `scheduler` | `schedule:work` (polling, watchdogs, usage sync, ops snapshot) |
| `pgsql` | postgres:18-alpine on port 5432, DB `prompt_edit` |
| `tunnel` | optional `cloudflared` profile for public webhooks (ngrok on the host is the default) |

Seeded accounts (override with `SEED_*` env vars):

- `demo@example.com` / `password` — $5.00 demo credit
- `admin@example.com` / `password` — operator, can see `/admin/report`

Set `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` in `.env` for live generations.
Without a key the app still prices generations (the pricing endpoint is public), but a
submission fails cleanly with “Image generation is not configured” and is not charged.

### Webhooks locally

Pixelforge rejects loopback/private webhook URLs, so expose the app through a tunnel.
With the ngrok CLI installed and authenticated (`ngrok config add-authtoken …`):

```bash
make tunnel      # ngrok http 8000
```

Register `https://<ngrok-host>/webhooks/pixelforge` for your local API key, then put
that key's `whsec_…` signing secret in `PIXELFORGE_WEBHOOK_SECRET` and restart the
worker so it picks up the change:

```bash
docker compose restart queue
```

The free tier only shows its browser interstitial to browsers, so Pixelforge's
server-side deliveries are unaffected. The URL changes on every restart, so
re-register it (or use a reserved domain); polling still works without webhooks.

Alternative: `docker compose --profile tunnel up -d tunnel` runs a `cloudflared`
tunnel; read the assigned URL from `docker compose logs tunnel`.

### Day-to-day commands

```bash
docker compose up -d
docker compose logs -f app queue scheduler vite
make test        # docker compose exec app php artisan test
make typecheck   # vue-tsc --noEmit
make lint        # Pint --test
make fresh       # migrate:fresh --seed
```

Tests use a dedicated `prompt_edit_test` database created by the Postgres init script.
`tests/TestCase.php` forces the test environment in `$_SERVER` before boot so tests can
never touch the development database.

## Configuration

| Variable | Default | Notes |
| --- | --- | --- |
| `PIXELFORGE_BASE_URL` | `https://pixelforge.promptedit.dev/v1` | |
| `PIXELFORGE_API_KEY` | — | required for live generations |
| `PIXELFORGE_WEBHOOK_SECRET` | — | `whsec_…` for the same key |
| `PIXELFORGE_MARKUP_PERCENT` | `25` | |
| `PIXELFORGE_CIRCUIT_BREAKER` | `true` | |
| `BILLING_ENABLED` | `true` | holds + affordability |
| `BILLING_WELCOME_CREDIT_NANO_USD` | `5000000000` | $5.00 on registration |
| `LOG_CHANNEL` | `structured` | JSON on stderr |
| `APP_VERSION` | `local` | emitted in every log record |

Related config files: `config/pixelforge.php`, `config/generation.php`,
`config/billing.php`, `config/logging.php`.

## Observability

Logs are one flat JSON object per line with `timestamp`, `level`, `event`, `message`,
service/environment/version and correlation fields:

```
request_id → generation_id/reference → provider_generation_id/provider_event_id
```

Queue and scheduler lifecycle events, provider HTTP outcomes, circuit transitions,
webhook reception/deduplication/processing, charges and reconciliation deltas are all
logged. Prompts, reference URLs, image URLs, bodies, signatures, cookies and secrets are
never logged; a redaction processor is defence in depth. Every HTTP response carries
`X-Request-Id`.

## Admin report

`/admin/report` (admin only) shows revenue charged to users, provider cost from
`GET /v1/usage`, local per-generation provider cost, profit and margin — per UTC day and
per user. “Refresh usage” syncs the last 30 days; the scheduler also syncs hourly.
Provider usage is billed on the UTC completion day, so local costs are grouped by
`completed_at`.

Every generation records a **fingerprint of the API key** that created it (a hash, never
the key). Because Pixelforge usage is per key, reconciliation compares only generations
created with the **current** key. Costs from retired keys are shown separately and still
count toward profit. The page also includes a **webhook health** panel: current key
fingerprint, events received in the last 24 hours, and how many recent generations have a
matching provider event.

Run the doctor after any key or credential change:

```bash
make doctor      # docker compose exec app php artisan pixelforge:doctor
```

It prints the key/secret fingerprints, last webhook event, event coverage and usage-sync
time, and **exits non-zero** when generations exist for the current key but no webhooks
have arrived.

### Rotating the Pixelforge key

1. Create the new key in the Pixelforge dashboard and note its `whsec_…` secret.
2. Set `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` on the host and redeploy.
3. Register `https://<host>/webhooks/pixelforge` **for the new key** and send a test event.
4. Run `pixelforge:doctor`; it must print `webhook_healthy yes`.
5. Run “Refresh usage”. Generations from the old key appear under “other API keys” and are
excluded from reconciliation.

Changing the public host also invalidates the registered URL. The admin report and
`pixelforge:doctor` print the URL the dashboard should use (`expected_webhook_url`); after
any domain change, re-register it and send a test event. The doctor treats webhooks as
stale once the newest accepted generation is more than ten minutes old with no event at or
after it.

## Deployment

A production image (`Dockerfile`) is included. The image runs nginx, php-fpm, the queue
worker and the scheduler in one container, so a single Railway service is enough. Railway
detects the root `Dockerfile`; set the health check path to `/up` in the service settings.

1. In Railway, create a project from `vdugeri/pixelforge` (the Railway GitHub app needs
   access to the private repo). Railway builds the root `Dockerfile`; set the health check
   path to `/up`.
2. Add **New → Database → PostgreSQL**.
3. On the web service, set the variables listed in `PLAN.md` §17 — notably
   `APP_KEY=${{secret(32)}}` and `DB_URL=${{Postgres.DATABASE_URL}}`.
4. **Settings → Networking → Generate Domain**.
5. Deploy; on boot the container runs `migrate --force --seed` (idempotent).
6. Register `https://<domain>/webhooks/pixelforge` for the production key.
7. Run the smoke checklist in `PLAN.md` §17.

The live service was deployed with the Railway CLI (`railway up`). Connect the GitHub repo in
the service settings to enable push-to-deploy.

Railway bills by usage, so the trial credit lasts longer if the service idles or if you
enable **Serverless** (sleep on inactivity). While it sleeps the worker and scheduler sleep
too; a webhook or page visit wakes the service and pending work resumes. The same image
also runs on Render, Laravel Cloud or Fly.io.

## Known limitations

- Images are not rehosted; Pixelforge signed URLs expire 24 hours after completion and a
  placeholder is shown afterwards.
- Credit purchases are fake (no payment provider).
- Webhooks require a public URL; local development uses polling or the tunnel profile.
- Registration is open and email verification/password reset are out of scope.

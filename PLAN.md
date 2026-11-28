# Pixelforge Image Generation — Implementation Plan

**Status:** implemented and running locally (Docker Compose + Postgres 18); public deployment pending host/Pixelforge credentials
**Stack:** Laravel 12 · Vue 3 · Inertia 3 · TypeScript (strict) · Tailwind 4 · PostgreSQL · database queue
**Local development:** fully containerized Docker Compose stack (Sail runtime, vendored) — app, Vite, queue worker, scheduler, Postgres
**Deployment target:** Laravel Cloud (public HTTPS + managed Postgres + queue worker + scheduler)

---

## 1. What we are building

Authenticated users submit image-generation prompts to Pixelforge. The app:

- shows an **estimated** user price before submission (Pixelforge cost + 25% markup);
- submits asynchronously and tracks `queued → processing → succeeded | failed`;
- receives signed Pixelforge webhooks, tolerates duplicates and out-of-order delivery;
- shows generation history with live status, estimated cost, actual cost and image;
- records each user's charge in a ledger exactly once; failed generations cost the user nothing;
- optionally adds an operator report (revenue, provider cost, profit per day/user) and user credit balances.

### Non-goals

- Real payments (credits top-up is a fake purchase, stretch goal only).
- Storing/rehosting generated images (Pixelforge URLs may expire; acceptable per brief).
- Websockets/SSE (polling is sufficient and simpler to operate).
- Prompt editing, teams, email verification, password reset.

---

## 2. Current repo state

| Item | State |
|---|---|
| Laravel | 12.74; local Docker runtime pins PHP 8.4 (host PHP is only used for optional host-side commands) |
| Inertia server/client | `inertiajs/inertia-laravel` 3.8 + `@inertiajs/vue3` 3.11, middleware registered, flash + `usePoll` in use |
| Frontend | Vue 3.5 + TypeScript strict (`vue-tsc`) + Tailwind 4; login/register, create, history, credits, admin report pages |
| Database | PostgreSQL 18 in Compose; `prompt_edit` dev DB + `prompt_edit_test` test DB created by the init script |
| Docker | `compose.yaml` (app, vite, queue, scheduler, pgsql, optional tunnel) + vendored `docker/8.4` Sail runtime + `docker/postgres/init` |
| Queue | `database` driver; `webhooks` queue prioritised over `default`; scheduler runs polling/watchdogs/usage sync/ops snapshot |
| Pixelforge | Full anti-corruption layer: client, pricing cache, DTOs, signature verifier, webhook ingestion, usage sync |
| Logging | Structured JSON channel active, `request_id` middleware, queue/scheduler listeners, redaction processor |
| Domain code | Feature-first domains: Identity, Generation, Billing, Pixelforge, Reporting |
| Tests | 46 PHPUnit tests / 246 assertions, run against the dedicated Postgres test DB |
| Deployment | Laravel Cloud configuration documented, not executed (needs Cloud + production Pixelforge credentials) |

### Implementation notes and deviations

- `generations.submit_attempts` was added so real create attempts can be capped while
  circuit/limiter waits use queue age rather than consuming the retry budget.
- Credit balances (stretch B) are implemented by default: `users.credit_balance_nano_usd`,
  `credit_holds`, fake purchases and affordability blocking. `BILLING_ENABLED=false`
  disables holds while still recording the ledger.
- The admin report (stretch A) is implemented, including hourly usage sync,
  token/cost reconciliation and a manual refresh.
- `pixelforge:circuit` is a single command: `pixelforge:circuit status` or
  `pixelforge:circuit reset [--operation=create]`.
- Docker maps the app to `http://localhost:8000` (container port 80). PostgreSQL 18 needs
  its volume mounted at `/var/lib/postgresql` (not `.../data`).
- Tests force `DB_DATABASE=prompt_edit_test` (plus `array` cache/session) in
  `tests/TestCase.php` before the app boots; Dotenv's `$_SERVER` precedence otherwise
  lets the container's dev DB win over `phpunit.xml`.
- The current state of the app is documented in `README.md`; the sections below remain the
  design record.

Note: Inertia 3 is in use, so we use its native flash API (`Inertia::flash(...)`, `usePage().flash`), `usePoll`, and `useHttp` rather than v2 patterns.

---

## 3. Decisions at a glance

| Decision | Choice | Why |
|---|---|---|
| Code organisation | `app/Domain/<Feature>` with per-domain providers, routes, migrations, tests | Feature-first as requested; each feature owns its controller → service → repository → action stack |
| Local development | Docker Compose using a vendored Sail runtime: `app`, `vite`, `queue`, `scheduler`, `postgres` | One-command, Linux-consistent stack; no host PHP/Node/Composer required; Postgres containerized as requested |
| Database | PostgreSQL 18 in Docker locally; managed Postgres on Laravel Cloud in prod | Ground rule; JSONB, strong constraints, `timestamptz` |
| Queue | `database` driver on Postgres; separate `webhooks` and `default` queues; worker container locally, Cloud worker in prod | No extra infra; priority webhook processing |
| Money | signed integers in **nano-USD** (`1 USD = 1_000_000_000`) | Provider costs are exact to 9 decimals and $12.50/1M tokens is 12,500 nano per token; floats would drift |
| Pricing | rates fetched from `GET /v1/pricing`; each generation's fixed `rates` stored and used for the actual bill; conservative estimate before submit | Matches the provider's model exactly; price changes don't rewrite history |
| Async behaviour | submission and polling via queued jobs; UI polls history every ~3 s while work is active | Resilience to rate limits; webhooks remain the primary update path |
| Resilience | retries with `Retry-After`/backoff + outbound rate limiter + per-operation DB-backed circuit breaker | Fast-fail a failing provider, spare queue workers, and recover deterministically |
| Auth | session auth implemented in an `Identity` domain (login, optional register, seeded admin) | Keeps feature-first layout instead of scattering Breeze code |
| Provider integration | anti-corruption layer in `Domain/Pixelforge` (client, pricing client, DTOs, signature verifier) | Contract changes stay isolated; easy to fake in tests |
| Observability | JSON structured logs via a dedicated Monolog channel + Laravel `Context`; `request_id`/`reference` correlation; redaction processor; Cloud log drain | Reconstruct any generation or webhook end-to-end without logging customer content or secrets |
| Testing | PHPUnit against the Dockerized Postgres (`testing` database); `Http::fake`, `Queue::fake` | Ground rule says Postgres; catches JSONB/constraint issues; no SQLite fallback |
| Deployment | Laravel Cloud (source build, no self-managed app container) | Easiest path to public URL, Postgres, worker, scheduler; Docker stays dev-only |

---

## 4. Pixelforge contract (captured)

- **Docs:** https://pixelforge.promptedit.dev/docs
- **Base URL:** `https://pixelforge.promptedit.dev/v1`
- **Auth:** `Authorization: Bearer <API key>`
- **Keys:** one API key per environment. Each key has its own webhook URL, signing secret (`whsec_…`) and usage report. Local and production use different keys.
- **Money:** exact decimal strings in USD (9 decimal places), never floats.
- **Ids:** `gen_…` for generations, `evt_…` for events.

### Endpoints

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/pricing` | Public rate card + token estimation tables; no auth |
| `POST` | `/generations` | Create a generation; `202` with a `queued` object |
| `GET` | `/generations/{id}` | Retrieve a generation (polling) |
| `GET` | `/generations` | List generations, newest first, cursor pagination; optional `status` |
| `GET` | `/usage` | Per-UTC-day provider billing for this API key |
| `POST` | our webhook URL | `generation.processing`, `generation.succeeded`, `generation.failed`, `ping` |

### Create a generation

| Parameter | Rules |
|---|---|
| `prompt` | required, ≤ 4,000 characters |
| `size` | `1024x1024` (default), `1536x1024`, `1024x1536` |
| `quality` | `low`, `medium` (default), `high` |
| `reference_images` | optional array of ≤ 4 `http(s)` URLs; each bills 765 input image tokens; Pixelforge does not download them |
| `metadata` | optional string→string map, ≤ 20 keys, values ≤ 500 chars; echoed on the generation and every webhook |

- Unknown parameters are rejected with `422`, so we send only documented fields.
- Send **`Idempotency-Key: <our ULID reference>`** (≤ 255 chars). Same key + same params replays the existing generation (`202`, `Idempotent-Replayed: true`, no extra billing or limits); same key + different params returns `409 idempotency_key_reused`.
- We send `metadata: {"reference": "<our ULID>"}` so webhooks can be correlated even before the create response is saved.
- The response is the full generation object, in `queued`, including the **rates fixed for that generation**.

### Errors to branch on

| Code | Status | Our handling |
|---|---|---|
| `invalid_api_key` | 401 | Fail + alert ops; never retry |
| `validation_failed` | 422 | Fail (local validation should prevent it); no retry |
| `content_policy_violation` | 400 | Fail; nothing created or billed; no retry |
| `not_found` | 404 | Retry a few times, then fail; poll fallback also applies |
| `idempotency_key_reused` | 409 | Fail + alert (indicates a reference/params bug) |
| `rate_limit_exceeded` | 429 | Honor `Retry-After`, exponential backoff, cap attempts |
| `concurrency_limit_exceeded` | 429 | Retry after `Retry-After` (5) once a slot frees |
| `daily_limit_exceeded` | 429 | Fail with "daily limit reached"; do not retry until the next UTC day |
| `overloaded` | 503 | Retry with the same Idempotency-Key and backoff; nothing was created |
| `date_range_too_long` | 422 | Chunk usage sync into ≤ 92-day windows |

### Rate limits and quotas (per account, all keys)

| Limit | Value |
|---|---|
| Requests | 60/min |
| Concurrent generations | 3 queued or processing |
| Generations | 500 per UTC day |

Rejected requests create nothing and cost nothing, but **every retry counts toward the 60/min limit**. Responses include `X-RateLimit-Limit` and `X-RateLimit-Remaining`; respect `Retry-After` and cap retries.

### Generation object

| Field | Meaning |
|---|---|
| `status` | `queued`, `processing`, `succeeded`, `failed` (terminal states are final) |
| `usage` | `null` until succeeded, then `input_text_tokens`, `input_image_tokens`, `output_tokens`, `reasoning_tokens`, `total_tokens` |
| `rates` | USD per 1M tokens for each token type, **fixed when the generation was created** |
| `image_url` / `image_url_expires_at` | Signed PNG URL once succeeded; expires 24 hours after completion |
| `error` | `null` unless failed, then `code` and `message` |
| timestamps | `created_at`, `started_at`, `completed_at` in UTC |

### Pricing and tokens

Only **succeeded** generations are billed. Failed generations are never billed.

| Token type | Price per 1M tokens |
|---|---|
| Input text | $5.00 |
| Input image | $10.00 |
| Output | $40.00 |
| Reasoning | $12.50 |

- Read rates from `GET /v1/pricing` rather than hardcoding; rates can change and each generation's fixed `rates` govern its bill.
- The API never returns a price; we compute every provider cost from `usage` tokens × rates.
- **Input text:** `ceil(Unicode characters / 4)` estimate. Actual is within ±15% and only known on completion.
- **Input image:** exactly 765 per reference image.
- **Output:** exact by quality/size (low 280/420/420; medium 1,100/1,650/1,650; high 4,300/6,450/6,450).
- **Reasoning:** only known on completion, but bounded by quality (low 0–500; medium 200–2,000; high 1,000–8,000).
- Costs are exact and never rounded; use integers (nano-USD) or decimal arithmetic, never floats.

### Usage (`GET /v1/usage`)

- Per UTC day for the calling key, with token totals and `cost_usd` (9-decimal string).
- Billing date is the UTC day the generation **completed**, not the day it was created.
- `start_date`/`end_date` inclusive, default last 30 days, maximum 92 days; days with no usage are returned with zeros.
- This is the **source of truth for provider costs**; aggregate our per-generation records by UTC completion day and reconcile against it.

### Webhooks

- Event body: `{ id: "evt_…", object: "event", type, created_at, data: { object: <full generation> } }`.
- Headers: `Pixelforge-Event-Id`, `Pixelforge-Event-Type`, `Pixelforge-Delivery-Attempt`, and `Pixelforge-Signature: t=<unix>,v1=<hex>`.
- Signature = HMAC-SHA256 of `"<timestamp>.<raw body>"` keyed with that API key's `whsec_…`; compare in constant time and reject timestamps older than 300 seconds.
- Any `2xx` within **10 seconds** counts as delivered; otherwise Pixelforge retries after 10s, 30s, 2m, 10m, 15m (max 6 attempts). Redirects are not followed. Persist + queue, respond fast.
- Delivery is **at least once, in any order**: duplicates use the same event id; `generation.processing` may arrive after `generation.succeeded`; an event may arrive before our create response. Delivery is not guaranteed — polling is the fallback.
- Webhook URLs must be public; loopback and private addresses are rejected. Local development needs a tunnel (host `ngrok http 8000` via `make tunnel`, or the optional `tunnel` profile).

### Images

- Signed PNG at the requested size; expires **24 hours after completion**.
- Fetching a fresh URL from the API returns the same expiry; download only if we later decide to persist images (out of scope).

### Provider test keywords

Include in a prompt for deterministic end-to-end checks: `[blocked]` (400), `[overloaded]` (503), `[fail]` (fails after acceptance), `[succeed]` (never random-fails), `[slow]` (60–90 s), `[duplicate]` (every webhook delivered twice).

---

## 5. Domain model

```mermaid
erDiagram
    users ||--o{ generations : owns
    users ||--o{ ledger_entries : has
    generations ||--o| ledger_entries : "charged by"
    generations ||--o{ provider_events : "updated by"
```

`provider_events` intentionally has no FK to `generations`: an event can arrive before our create response is persisted, so resolution happens by `metadata.reference` / `provider_generation_id`, with retries for orphans. `provider_usage_records` is keyed by UTC day, not by generation.

### `generations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigserial PK | |
| `reference` | ulid, unique | our correlation ID; used as `Idempotency-Key` and sent as `metadata.reference` |
| `user_id` | FK users, indexed | |
| `prompt` | text | ≤ 4,000 chars (validated) |
| `size` | varchar(20) | `1024x1024`, `1536x1024`, `1024x1536` |
| `quality` | varchar(20) | `low`, `medium`, `high` |
| `reference_image_urls` | jsonb | default `[]`, max 4 URLs |
| `status` | varchar(20), indexed | `queued`, `processing`, `succeeded`, `failed` |
| `provider_generation_id` | varchar(100), nullable, unique | `gen_…`, set when provider accepts |
| `provider_rates` | jsonb, nullable | rates returned at creation, fixed for this generation |
| `estimated_provider_cost_nano_usd` | bigint | conservative Pixelforge cost estimate |
| `estimated_user_cost_nano_usd` | bigint | estimate + markup |
| `actual_provider_cost_nano_usd` | bigint, nullable | computed from `usage` × this generation's fixed rates |
| `actual_user_cost_nano_usd` | bigint, nullable | `0` on failure; immutable once set |
| `input_text_tokens` / `input_image_tokens` / `output_tokens` / `reasoning_tokens` / `total_tokens` | int nullable | provider usage; null until succeeded |
| `image_url` | text nullable | signed provider URL |
| `image_url_expires_at` | timestamptz nullable | 24h after completion |
| `failure_code` / `failure_message` | varchar/text nullable | provider `error.code` / `message` |
| `submitted_at` / `provider_started_at` / `completed_at` | timestamptz nullable | our POST, provider `started_at`, provider `completed_at` |
| `created_at` / `updated_at` | timestamptz | |

Indexes: `(user_id, created_at desc)`, `status`, `(status, submitted_at)` for polling, unique `reference`, unique `provider_generation_id`.

Failed generations are never billed: `actual_provider_cost_nano_usd` and `actual_user_cost_nano_usd` are `0`, and no ledger entry is created.

### `provider_events`

| Column | Type | Notes |
|---|---|---|
| `id` | bigserial PK | |
| `provider_event_id` | varchar(100), unique | `evt_…`; deduplication key |
| `type` | varchar(50) | `generation.processing`, `generation.succeeded`, `generation.failed`, `ping` |
| `provider_generation_id` | varchar(100), nullable, indexed | from `data.object.id` |
| `generation_reference` | varchar(26), nullable | from `metadata.reference` |
| `delivery_attempt` | smallint | `Pixelforge-Delivery-Attempt` header |
| `payload` | jsonb | raw event (secrets absent) |
| `received_at` | timestamptz | |
| `processed_at` | timestamptz nullable | null = pending/needs retry |
| `attempts` | smallint | our processing attempts |
| `last_error` | text nullable | |

### `ledger_entries` (core, also enables stretch goals)

| Column | Type | Notes |
|---|---|---|
| `id` | bigserial PK | |
| `user_id` | FK users, indexed | |
| `generation_id` | FK generations, nullable, **unique** | exactly one charge per generation (Postgres allows multiple NULLs for purchases) |
| `type` | varchar(30) | `generation_charge`, `credit_purchase`, `adjustment` |
| `amount_nano_usd` | bigint | signed: charges negative, purchases positive |
| `description` | varchar(255) | |
| `created_at` | timestamptz | |

Balance (stretch) = `SUM(amount_nano_usd)` per user; a cached `users.credit_balance_nano_usd` is updated under a row lock.

### `provider_usage_records` (admin report / reconciliation)

One row per UTC day returned by `GET /v1/usage`: `usage_date` (unique), `generations`, the four token counts, `provider_cost_usd` (raw 9-decimal string), `provider_cost_nano_usd` (integer), raw JSON, and `synced_at`. Usage is reported per day, not per generation, and a generation is billed on the UTC day it **completed**.

### `users`

Laravel defaults + `is_admin` boolean. `App\Domain\Identity\Models\User` replaces `App\Models\User`; update `config/auth.php` and the factory namespace.

---

## 6. Architecture: feature-first

```
compose.yaml                  # local stack: app, vite, queue, scheduler, postgres
docker/
  8.4/                        # vendored Sail runtime: Dockerfile, entrypoint, supervisord, php.ini
  postgres/init/              # creates the `testing` database on first boot
Makefile                      # optional shortcuts: up, down, test, fresh
app/
  Domain/
    Identity/
      Actions/
      Controllers/            # login, register, logout
      Models/User.php
      Repositories/           # UserRepository + Eloquent impl
      Requests/
      Services/AuthService.php
      IdentityServiceProvider.php
    Generation/
      Actions/                # EstimateGenerationCost, ApplyStatusTransition
      Controllers/GenerationController.php, EstimateController.php
      Data/                   # GenerationInput, CostEstimate
      Enums/GenerationStatus.php
      Jobs/SubmitGenerationJob.php, PollGenerationJob.php, PollPendingGenerationsJob.php
      Models/Generation.php
      Repositories/           # GenerationRepository contract + Eloquent impl
      Requests/StoreGenerationRequest.php, EstimateGenerationRequest.php
      Resources/GenerationResource.php
      Services/GenerationService.php
      GenerationServiceProvider.php
    Billing/
      Actions/
      Enums/LedgerEntryType.php
      Models/LedgerEntry.php
      Repositories/           # LedgerRepository + Eloquent impl
      Services/BillingService.php
      ValueObjects/NanoUsd.php
      BillingServiceProvider.php
    Pixelforge/
      Circuit/                # CircuitBreaker state machine, repository, CircuitOpenException
      Client/                 # PixelforgeClient contract + HttpPixelforgeClient, request/response DTOs
      Data/                   # ProviderGeneration, Pricing, ProviderUsage, ProviderEventData
      Exceptions/
      Jobs/ProcessProviderEventJob.php, SyncProviderUsageJob.php
      Pricing/                # PricingClient (GET /v1/pricing), CostCalculator, TokenEstimator
      Support/                # SignatureVerifier, idempotency helpers
      Webhooks/PixelforgeWebhookController.php
      Services/ProviderEventProcessor.php, ProviderUsageSyncService.php
      Commands/CircuitStatusCommand.php, CircuitResetCommand.php
      Models/CircuitBreaker.php
      PixelforgeServiceProvider.php
    Reporting/                # stretch: admin report
      Controllers/AdminReportController.php
      Services/ReportService.php
      Repositories/           # ReportRepository + Eloquent impl
      ReportingServiceProvider.php
  Support/
    Logging/                  # StructuredJsonFormatter, processors, LogContext, request middleware, queue/scheduler listeners
routes/
  web.php                     # includes domain route files
  webhooks.php                # stateless, no session/CSRF
  domains/{auth,generations,reporting}.php
database/
  migrations/                 # flat (framework constraint); named per domain
  seeders/
config/
  pixelforge.php              # base URL, API key, webhook secret, markup, retry/queue, pricing cache, circuit breaker
  generation.php              # prompt/ref limits, polling/backoff knobs
  logging.php                 # structured JSON channel + processors
resources/
  js/
    app.ts
    layouts/AppLayout.vue
    components/               # shared: Button, Field, StatusBadge, MoneyAmount, FlashMessage
    lib/money.ts
    types/domain.ts
    pages/
      Auth/{Login,Register}.vue
      Generations/{Index,Create}.vue
      Generations/components/…
      Admin/Report.vue        # stretch
  views/app.blade.php
tests/
  Unit/                       # money, estimator, transitions, signatures
  Feature/{Generation,Webhook,Billing,Reporting}/…
```

### How the ground rules map

| Rule | Implementation |
|---|---|
| Thin controllers | Controller only: validate (FormRequest) → call one service method → return Inertia/redirect. No queries, no business branching |
| Only services injected into controllers | Constructor injection of the domain service; FormRequests/Resources are framework value objects, not dependencies |
| Business logic in services | `GenerationService`, `BillingService`, `AuthService`, `ProviderEventProcessor`, `ReportService`; services inject repository contracts |
| Repositories own DB access | No Eloquent query builders outside `Repositories/Eloquent`; services act on repository methods |
| Postgres | Postgres container via Compose locally; managed Postgres on Cloud; tests run against the containerized Postgres (`testing` DB) |
| Queue on Postgres | `QUEUE_CONNECTION=database`; webhook processing on `webhooks` queue, everything else on `default` |
| Actions for small steps | Stateless invokable classes for estimation, transition checks, charge calculation; composed by services |
| Established patterns | Feature modules, anti-corruption layer, value object for money, state machine for statuses, idempotent consumer, ledger, provider DTOs |

### Request flow

```mermaid
flowchart TD
    A[Create page] -->|POST estimate| B[EstimateController]
    B --> C[GenerationService estimate]
    C --> D[EstimateGenerationCost action]
    D --> E[JSON cost estimate]

    A -->|POST generations| F[GenerationController]
    F --> G[GenerationService request]
    G --> H[GenerationRepository create queued row]
    G -->|after commit| I[SubmitGenerationJob]
    I --> J[PixelforgeClient create generation]
    J -->|accepted| K[Repository mark processing]
    J -->|4xx| L[Repository mark failed]
    J -->|429/5xx| I

    M[Pixelforge webhook] --> N[Verify signature]
    N --> O[Store provider_event idempotently]
    O --> P[ProcessProviderEventJob]
    P --> Q[ProviderEventProcessor]
    Q --> R[GenerationService apply result]
    R --> S[BillingService charge once]
```

---

## 7. Pricing and money

### Representation

- All amounts: signed `bigint` **nano-USD** (`1_000_000_000 = $1.00`). The provider's costs are exact to 9 decimals, and `$12.50 / 1M tokens` is exactly 12,500 nano per token.
- `NanoUsd` value object: `add`, `subtract`, `multiplyPercentCeil`, `toUsdString()`; includes an exact parser for provider decimal strings (9 decimals).
- No floats anywhere in storage, parsing or calculations.
- Formatting only at the edge (`MoneyAmount.vue`, `money.ts`): show up to 9 decimals for exact costs and trim trailing zeros, with a minimum of 2.

### Rate card

- **Source:** `GET /v1/pricing` (public, no auth). Cache for a short TTL (e.g., 5 minutes) and reuse the last known response if the endpoint is unavailable; never hardcode rates.
- **Per generation:** the create response includes `rates` fixed at creation. Store them in `generations.provider_rates` and use those exact rates for the actual bill. Later price changes cannot rewrite history.
- `config/pixelforge.php` contains only base URL, API key, webhook secret, markup percentage, cache TTL, retry/queue settings. Token estimation tables come from the pricing endpoint.

Pricing response shape (abridged):

```json
{
  "rates": {
    "input_text_tokens": "5.00",
    "input_image_tokens": "10.00",
    "output_tokens": "40.00",
    "reasoning_tokens": "12.50"
  },
  "tokens": {
    "characters_per_text_token": 4,
    "text_token_variance": 0.15,
    "per_reference_image": 765,
    "output": { "high": { "1536x1024": 6450 } },
    "reasoning": { "high": { "min": 1000, "max": 8000 } }
  }
}
```

### Cost formulas (exact integer math)

```
ratePerTokenNano = rateUsdPer1MTokens * 1000    // $5.00/1M -> 5,000 nano/token
providerCostNano = sum(tokens * ratePerTokenNano)
userPriceNano    = ceil(providerCostNano * (100 + markupPercent) / 100)
```

Provider costs are exact integers. The 25% markup can produce a fraction of a nano-dollar; we round **up** at nano precision and document that choice.

**Worked example (matches the docs' maximum):** `high`, `1536x1024`, 400-character prompt, 2 reference images:

| Tokens | Count | Rate (nano/token) | Cost (nano-USD) |
|---|---|---|---|
| Input text (100 est. × 1.15) | 115 | 5,000 | 575,000 |
| Input image (2 × 765) | 1,530 | 10,000 | 15,300,000 |
| Output (exact) | 6,450 | 40,000 | 258,000,000 |
| Reasoning (high max) | 8,000 | 12,500 | 100,000,000 |
| **Provider total** | | | **373,875,000** ($0.373875000) |
| **User total (×1.25, ceil)** | | | **467,343,750** ($0.467343750) |

### Estimate before submit

Because actual input-text tokens (within ±15% of the estimate) and reasoning tokens are only known after completion — output tokens are exact by quality/size — the pre-submit price is a **conservative maximum**, labelled "Estimated maximum — you are charged the actual amount after completion":

```
baseTextTokens        = ceil(mb_strlen(prompt) / charactersPerTextToken)
estimatedTextTokens   = ceil(baseTextTokens * (100 + variancePercent) / 100)   // 15% -> 115 for base 100
estimatedImageTokens  = perReferenceImage * referenceCount
estimatedOutputTokens = outputTokens[quality][size]
estimatedReasoning    = reasoningMax[quality]
estimatedProviderCost = sum(estimatedTokens * ratePerToken)
estimatedUserPrice    = ceil(estimatedProviderCost * (100 + markup) / 100)
```

The actual bill is usually lower. We store both the estimate and the actual amount so the history is honest.

### Actual cost

- **Success:** Pixelforge returns `usage` and the fixed `rates`; compute `providerCostNano` exactly from those tokens, then user price with markup. Record once.
- **Failure:** Pixelforge never bills failed generations. Actual provider cost and user cost are `0`; no ledger entry is created.
- **Variance:** log `actual - estimated` and expose it in the admin report to keep the estimator calibrated.
- **Reconciliation:** aggregate local provider costs by UTC completion date and compare with `GET /v1/usage`; they should match exactly. Surface any daily or token-total delta in the admin report.

---

## 8. Generation lifecycle

```mermaid
stateDiagram-v2
    [*] --> queued
    queued --> processing: provider accepted
    queued --> succeeded: fast completion
    queued --> failed: rejected / retries exhausted
    processing --> succeeded: terminal success + usage
    processing --> failed: terminal failure
    succeeded --> succeeded: duplicate or stale event ignored
    failed --> failed: duplicate or stale event ignored
```

Rules:

1. Transitions only move forward (`queued < processing < terminal`); terminal states never change.
2. The same transition function is used by webhooks and polling, so both paths converge.
3. A `succeeded` event that arrives before `processing` wins; the later `processing` event is a no-op.
4. If a conflicting terminal event arrives (`failed` then `succeeded`), first terminal wins and we log the conflict for investigation.
5. Status changes and charge creation happen in one DB transaction with `SELECT … FOR UPDATE` on the generation row.

### Submission

- The generation row is committed **before** dispatching `SubmitGenerationJob` (`afterCommit`). `reference` is the `Idempotency-Key` and is also sent in `metadata.reference`.
- The job is `ShouldBeUnique` per generation; it calls `POST /v1/generations` and stores the returned `gen_…` id, status, and the fixed `rates`. A webhook may arrive **before** this response; the returned `queued` status must pass through the same transition guard and must never overwrite a later status. Store the id/rates regardless of the current status. If an idempotent replay returns an already-terminal generation, pass the full object through the same result handler so a missed webhook can still be settled.
- **Retries:** `429 rate_limit_exceeded` / `429 concurrency_limit_exceeded` → wait the `Retry-After` seconds, then exponential backoff; `503 overloaded` → retry with the same Idempotency-Key and backoff; connection errors → retry safely. Every attempt counts toward the 60/min limit.
- **Terminal failures:** `400 content_policy_violation`, `422 validation_failed`, `401 invalid_api_key`, `409 idempotency_key_reused`, and `429 daily_limit_exceeded` mark the generation failed with a user-safe message; none of these are billed. `daily_limit_exceeded` is not retried until the next UTC day.
- Cap attempts (e.g., 8) and respect the per-minute budget; after exhaustion mark failed with "provider unavailable" and alert ops.
- If the `create` circuit is open, release the job until `open_until` + jitter instead of attempting HTTP; the generation remains `queued`.
- Pixelforge allows only **3 queued/processing** generations per account. The queue absorbs bursts; a best-effort gate (see *Rate-limit strategy* below) keeps active submissions near 3, while the provider's 429 remains authoritative.
- A queued-but-unsubmitted watchdog retries or fails stale rows; it also caps how long a generation may sit `queued` while the breaker/open gate keeps rejecting work.

### Polling fallback

- Scheduler runs every minute: dispatch `PollGenerationJob` for non-terminal generations **with a `provider_generation_id`** and a submission older than 45 s.
- The job calls `GET /v1/generations/{id}` and applies the same transition function as webhooks. With at most 3 active provider generations, polling stays well under 60 req/min; still read `X-RateLimit-*` and honor `Retry-After`.
- If the `read` circuit is open, skip/release the poll; webhooks still advance state. Polling must not mark a generation failed merely because the breaker is open.
- Typical timing: a few seconds queued, then 5–30 s processing; `[slow]` takes 60–90 s. The terminal timeout is configurable around 10–15 minutes, after which we mark the generation failed and alert.
- Failed generations carry `generation_failed` or `internal_error`; Pixelforge never bills them.
- Unprocessed `provider_events` (`processed_at IS NULL`) are re-dispatched by the same scheduler.
- `GET /v1/generations` (cursor list) is available for reconciliation/backfill, but the UI reads our own history from Postgres.

### Rate-limit strategy

Pixelforge limits are per **account**: 60 requests/min, 3 queued-or-processing generations, and 500 generations per UTC day. Every HTTP retry counts toward 60/min, while idempotent replays do not consume concurrency or daily quota. We handle this in three layers:

1. **Admission (our app).** User actions get their own throttles (e.g., create 10/min/user, estimate 60/min/user). Every outbound Pixelforge request — create, poll, pricing, usage — goes through one cache-backed outbound limiter keyed by provider account (55–60/min). When exhausted, jobs release with `availableIn()` + jitter instead of failing. Pricing is cached and usage sync runs hourly, so polling and submissions get the budget.
2. **Provider signals.** Honor `Retry-After` exactly (plus jitter), then use capped exponential backoff. Retry only `429 rate_limit_exceeded`, `429 concurrency_limit_exceeded`, `503 overloaded`, connection errors and transient 5xx; `404` gets a few retries. Fail fast on `400 content_policy_violation`, `422 validation_failed`, `401 invalid_api_key`, `409 idempotency_key_reused`, and `429 daily_limit_exceeded`; none of these are billed. Cap create attempts (e.g., 8) and surface a "provider unavailable" failure after exhaustion.
3. **Concurrency smoothing.** Before submitting, count generations with a provider id in `queued`/`processing`; at 3, release the job with jitter. This is best-effort across workers — a race can still produce a 429, which is retryable. If strict enforcement is ever needed, a DB-backed semaphore can replace the count, but the provider's 429 already guarantees correctness.

- **Daily quota:** track accepted generations per UTC day for proactive UX; a `daily_limit_exceeded` response is terminal for that day (no blind retry loop).
- **Idempotency:** every create retry reuses `Idempotency-Key: <reference>` and the same parameters, so a retry after a lost response cannot create or bill a second generation.
- **Polling:** only non-terminal rows with provider ids, once a minute; at most 3 active rows keeps us far below 60/min. Back off on 429 rather than hammering.
- **Queue retries:** Laravel's database queue counts `release()` toward `attempts`. Waiting on a breaker or limiter must not consume the real retry budget: waiting jobs use `retryUntil()` (queue-age deadline) plus `maxExceptions()` for genuine errors, and a domain-side provider-attempt counter caps real create calls. Don't rely on `--tries` alone for waits.
- **Inbound webhooks:** they do not consume the outbound limiter. Do not aggressively throttle them (Pixelforge retries up to 6 times); persist and queue within the 10-second budget, relying on signature verification for safety.
- **Observability:** log `X-RateLimit-Limit`/`X-RateLimit-Remaining`, `Retry-After`, attempt counts and 429 codes; alert on sustained 429s or a daily-quota hit.
- **Account sharing:** limits are shared across keys. Local and production keys on the same Pixelforge account compete; use a separate account for development if quotas matter.

### Circuit breaking

Retries handle transient blips; rate limiting protects the provider's quota. A circuit breaker protects **us** during a sustained provider outage: it stops outbound HTTP calls, frees queue workers, and makes recovery deterministic. Retries/backoff remain the first response; the breaker is the escalation. This is outbound-only — inbound client abuse is handled by application throttles, and DB/cache outages surface as platform health failures rather than a provider circuit.

#### Breaker scope and storage

- Separate breakers per operation: `create`, `read` (poll/retrieve), `pricing`, `usage`. A create outage must not stop polling or inbound webhooks.
- Names are scoped by a **hashed API-key fingerprint** (never the secret) plus operation, so one breaker per environment today and multi-key-safe later.
- State lives in Postgres, not cache: `circuit_breakers` with `name` (PK), `state` (`closed`/`open`/`half_open`), `consecutive_failures`, `cooldown_seconds`, `opened_at`, `open_until`, `probe_started_at`, `last_failure_at`, `last_success_at`, `last_error_code`, `updated_at`.
- Transitions use a transaction with `SELECT … FOR UPDATE`; checks are one row read. This stays correct across queue workers and survives deploys/`cache:clear`, and gives operators something to inspect.

```mermaid
stateDiagram-v2
    [*] --> closed
    closed --> open: threshold failures
    open --> half_open: cooldown elapsed
    half_open --> closed: probe succeeds
    half_open --> open: probe fails (longer cooldown)
```

- **Closed:** calls allowed; count consecutive qualifying failures within a window; a success resets the counter.
- **Open:** fast-fail before HTTP until `open_until`; jobs release without consuming provider quota.
- **Half-open:** exactly one probe is allowed, guarded by the `probe_started_at` lease. Success closes and resets; failure reopens with a doubled cooldown (capped). If the probe worker dies, the lease expires and another worker can probe.
- Results from calls that were already in flight when the breaker opened are logged but do **not** change state; only the half-open probe controls recovery. This avoids flapping.

#### What trips it

| Counts as a failure | Never counts |
|---|---|
| Connection/DNS/TLS errors, timeouts | `400`, `401`, `403`, `404`, `409`, `422` |
| `500`, `502`, `503` (incl. `overloaded`), `504` | `429 rate_limit` / `concurrency` / `daily_limit` |
| Invalid/unparseable provider response | Domain failures (`generation_failed`, `internal_error`, `[fail]`) |

- `429` is a healthy quota signal handled by the rate limiter/backoff, not an outage. Terminal 4xx means our request/config is wrong — alert and fail fast, don't hide it behind a breaker.
- Check order is **breaker → limiter → HTTP → record outcome**. A fast-fail consumes no request budget.
- Set HTTP timeouts below the half-open lease (e.g., 5s connect / 15s total, lease 20s) so probes cannot overlap indefinitely.

#### Behavior while open

- **Create:** `SubmitGenerationJob` releases until `open_until` + jitter; the generation stays `queued` and is not marked failed. Only the queue-age watchdog (e.g., 15 minutes) can fail it.
- **Read/poll:** skip and let the next scheduled run retry; webhooks continue updating generations normally. The inbound webhook path never consults the outbound breaker.
- **Pricing:** serve the last cached pricing. If there is no cached quote, the estimate endpoint returns a friendly `503` and the form blocks submission — we never submit an unpriced generation.
- **Usage:** skip the sync and log; retry on the next schedule. The admin report shows the last successful sync and a staleness banner.
- **Rate limits:** submission jobs release with `retryUntil()` semantics rather than counting a breaker/limiter rejection as a job failure; idempotency keys make any later create retry safe.

#### Defaults and operations

- 5 consecutive qualifying failures within 60s; initial cooldown 30s, doubling to 5 minutes; half-open lease 20s.
- Configurable per operation in `config/pixelforge.php` (`circuit_breaker.enabled`, thresholds, cooldowns, timeouts); `PIXELFORGE_CIRCUIT_BREAKER=true` by default.
- `pixelforge:circuit status` and `pixelforge:circuit reset` commands for operators; reset closes the breaker, clears failures, and logs `circuit.reset` with the actor.
- Emits `circuit.opened` (warning), `circuit.half_opened`, `circuit.closed`, `circuit.rejected` and `circuit.reset`; `ops:snapshot` includes breaker state, failure count and `open_until`.

---

## 9. Webhooks

Endpoint: `POST /webhooks/pixelforge` in `routes/webhooks.php`, registered without the `web` group (no session, no CSRF), signature-protected, no user auth. The URL must be publicly reachable.

### Verification

- Read the **raw body** before any JSON decoding.
- `Pixelforge-Signature: t=<unix>,v1=<hex>`; expected signature is `hash_hmac('sha256', "{$t}.{$rawBody}", $whsec)`.
- Compare with `hash_equals`; reject when the timestamp differs from `time()` by more than 300 seconds; each delivery attempt has a fresh timestamp.
- Secret is per API key (`whsec_…`); local and production keys have different secrets. Store in `PIXELFORGE_WEBHOOK_SECRET`.
- Invalid/missing signature → `400`; never parse further.
- Store `Pixelforge-Event-Id`, `Pixelforge-Event-Type`, and `Pixelforge-Delivery-Attempt` for audit.

### Deduplication (event id is the key)

1. Parse the event; `event.id` (`evt_…`) is the deduplication key (also sent as `Pixelforge-Event-Id`).
2. Insert into `provider_events` with a **unique constraint** on `provider_event_id` (insert-if-absent).
3. If it already exists → respond `204` immediately; do not enqueue or process again. **The same event is stored and processed at most once**, even with `[duplicate]` delivery or provider retries.
4. Dispatch `ProcessProviderEventJob` on the `webhooks` queue after commit.
5. Respond `204` after persistence. Any `2xx` within 10s counts; slow work stays in the queue.

### Processing

- `ping` events are acknowledged and ignored.
- Resolve the generation by `metadata.reference` first, then `provider_generation_id`. An event may arrive **before** our create response is saved; keep it pending and retry with backoff instead of discarding it.
- In a transaction: lock the generation row, apply a forward-only transition, and on success compute actual costs from `usage` × the generation's fixed `rates`. If the event carries `rates` and we do not have them yet (webhook beat the create response), persist them first.
- The inbound webhook path is independent of the outbound circuit breakers: events are still accepted and processed while create/read/pricing/usage breakers are open. If processing needs a provider fetch (e.g., missing rates) and that breaker is open, leave the event pending and retry later.
- Charge through `BillingService::chargeOnce`: ledger insert with unique `generation_id`; a duplicate insert is a no-op. Defense in depth: event uniqueness **and** ledger uniqueness.
- Failed events set `failure_code`/`failure_message` from `error`, record zero cost, and create no ledger entry (Pixelforge does not bill failures).
- Mark `processed_at`; on unexpected failure leave it null and let the scheduler/provider retry re-process. If persistence itself fails, return `5xx` so Pixelforge retries.

### Out-of-order delivery

- Use the generation's status, not arrival order: `queued < processing < succeeded|failed`.
- A `generation.processing` event after `generation.succeeded` is a no-op; terminal states never move back.
- First terminal state wins; if a conflicting terminal event arrives later, log it with generation id, event id, incoming status and current status.
- Polling applies the same guard, so a late webhook cannot regress a polled state.
- Delivery is at least once but not guaranteed; the poller is the safety net.

---

## 10. Frontend

### Pages

| Route | Page | Contents |
|---|---|---|
| `/login`, `/register` | `Auth/*.vue` | Session auth forms, Inertia errors |
| `/generations` | `Generations/Index.vue` | History: prompt, size/quality, status badge, estimated vs actual user cost, image (with broken-URL placeholder), pagination; polls while any row is active |
| `/generations/create` | `Generations/Create.vue` | Prompt, size, quality, repeatable reference URLs; live price estimate; submit disabled while processing |
| `/admin/report` (stretch) | `Admin/Report.vue` | Date range, per-day and per-user revenue/provider cost/profit, reconciliation banner |
| `/credits` (stretch) | `Billing/Credits.vue` | Balance, fake top-up presets, ledger history |

### Details

- **Estimate UX:** debounce 300 ms → `useHttp` POST `/generations/estimate`; show "Estimated maximum: $0.46734375 — you are charged the actual amount after completion." On pricing failure, use the last cached pricing; if no quote can be produced, block submission with a clear message rather than submitting an unpriced generation.
- **Form constraints:** prompt ≤ 4,000 chars; sizes `1024x1024` / `1536x1024` / `1024x1536`; qualities `low` / `medium` / `high`; at most 4 reference image URLs (http/https).
- **Live status:** `usePoll(3000, { only: ['generations', 'hasActiveGenerations'] })`, started only while active rows exist. Inertia 3 native flash shows the "queued" confirmation.
- **Server is authoritative:** the client estimate is display-only; the backend recomputes on submit and sends `Idempotency-Key`/metadata.
- **Money:** shared nano-USD formatter (up to 9 decimals, trailing zeros trimmed, min 2); show `estimated` and `actual` as separate columns; failed rows show `$0.00` actual.
- **Images:** show `image_url` with an `onerror`/expiry placeholder; display or tooltip `image_url_expires_at` (URLs expire 24h after completion).
- **TypeScript:** strict mode, `vue-tsc --noEmit` in CI; `resources/js/types/domain.ts` mirrors the Inertia resources; Inertia config augmentation for `auth.user` and flash data.
- **Design:** Tailwind-only, small reusable components, accessible labels/errors, status is text + colour (not colour alone), responsive.

---

## 11. Stretch goal A — Admin report

- Access: `is_admin` gate + route middleware; seeded operator account.
- **Source of truth for provider cost:** `GET /v1/usage`, synced into `provider_usage_records` by a scheduled job (hourly for the current day, daily for prior days) plus an admin "Refresh" action. Requests are chunked into ≤92-day windows and use the key's date range; days with zeros are stored too.
- Report queries aggregate by **UTC completion date** (the day Pixelforge bills) and by user:
  - credit spend (per user) = `-SUM(ledger.amount_nano_usd)` for `generation_charge`;
  - provider cost (daily total) = `provider_usage_records.provider_cost_nano_usd`, parsed from the provider's 9-decimal `cost_usd`;
  - provider cost (per user) = sum of that user's `actual_provider_cost_nano_usd` for generations **completed** on that day;
  - profit = spend − provider cost; show margin.
- **Reconciliation:** the sum of per-user provider costs must equal the daily usage total; also compare token totals and generation counts. Surface any delta prominently, including missing/extra days. This is how we prove our records match `GET /v1/usage`.
- Usage is per API key; with one key per environment this maps directly. If multiple keys ever exist, aggregate them explicitly.
- The current UTC day is incomplete; label it as such. If the `usage` circuit is open or a sync is skipped, show the last successful sync time and a stale-data banner.
- Report repository does the aggregation SQL; service shapes the DTOs; controller stays thin.

---

## 12. Stretch goal B — Credit balances

- Ledger is already the audit trail; add `users.credit_balance_nano_usd` updated transactionally under a row lock.
- **Buy credits:** POST presets (e.g., $5/$10/$25) → positive `credit_purchase` ledger entry; no real payment; rate-limited; clearly labelled as fake.
- **Affordability:** available balance = `balance − sum(active holds)` (holds reserve part of the balance). Use a `credit_holds` table (or negative pending entries, in which case the balance already reflects them):
  - on submit, hold the **estimated maximum** price; reject with 422 if unaffordable;
  - on success, release the hold and charge the **actual** amount;
  - on failure, release the hold (Pixelforge charges nothing).
- Concurrency: hold creation and settlement run in DB transactions with row locks; each hold references one generation (unique).
- UI: balance in the header, Buy Credits dialog, disabled submit + explanation when unaffordable; server enforces regardless of UI.
- Edge case: a rate change between estimate and create could make the actual slightly higher than the hold; charge the actual amount and log the overdraw. Because the estimate uses maximum variable tokens, this should be rare.

---

## 13. Security

- Pixelforge API key/webhook secret only in env; never sent to the browser; never logged. Use one key per environment so webhooks and usage are isolated.
- Raw-body signature verification: `t=…,v1=<HMAC-SHA256(t.rawBody)>`, constant-time compare, 300-second tolerance, `400` on failure.
- Webhook endpoint is CSRF-exempt but signature-protected; no session; use a generous rate limit so legitimate provider retries are not rejected.
- Idempotency: our `reference` is the provider idempotency key; event ids and ledger `generation_id` are unique in Postgres.
- Authorization: every generation/ledger query scoped by `user_id`; admin routes behind `is_admin`; 404 (not 403) for other users' resources where appropriate.
- Validation: prompt ≤ 4,000 chars; size/quality allowlists; ≤ 4 reference URLs (http/https); metadata keys/values within provider limits. Unknown provider params are never sent.
- Rate limiting: our own auth/estimate/generation endpoints; provider 60/min, 3 concurrent and 500/day are respected by queue backoff and capped retries.
- Structured logs never contain prompts, reference URLs, signed image URLs, request/response bodies, API keys, signatures, cookies or passwords; the redaction processor enforces this. `Context` is serialized into queue payloads, so secrets must never be placed there.
- Logged values may be attacker-influenced (routes, provider messages); JSON encoding, truncation and redaction prevent log injection and accidental disclosure.
- Postgres constraints enforce invariants (unique event id, unique charge, unique provider id).
- `APP_DEBUG=false`, HTTPS, secure cookies in production; secrets rotated after any accidental exposure.
- Dependency and framework security updates as part of deployment.

---

## 14. Testing strategy

| Layer | Tests |
|---|---|
| Unit | `NanoUsd` arithmetic, exact parsing of 9-decimal strings, rate-per-1M→nano conversion, markup ceil; estimator (text `ceil(chars/4)`, ±15% max, 765/image, output table, reasoning max); status transitions; signature verification (valid/invalid/stale/malformed); idempotency-key handling; circuit breaker state machine (threshold, cooldown, half-open lease) |
| Feature — generations | auth required; estimate endpoint; create → queued row + job dispatched with `Idempotency-Key` and `metadata.reference`; validation (prompt 4,000, size/quality, ≤4 URLs); history scoping; pagination |
| Feature — webhooks | invalid/missing signature → 400; valid event stored once; duplicate event id → 204 and no reprocess; `ping` ignored; success charges exactly once; duplicate charge no-op; failure records zero; out-of-order `processing` after `succeeded` ignored; event-before-create retries then resolves |
| Feature — submission/polling | 429 rate/concurrency honors `Retry-After`; 503 overloaded retries with same key; 400 content policy and 429 daily limit fail without billing; 401/409 fail + alert; polling applies same transitions; `[slow]` watchdog; rate-limit headers respected |
| Feature — circuit breaker | opens after threshold qualifying failures; while open, no HTTP is sent and jobs release while generations stay queued; `open_until` cooldown; half-open allows exactly one probe (lease), success closes, failure extends cooldown; 4xx/429/domain failures do not trip; pricing falls back to cache; usage sync is skipped; reset command closes and clears |
| Feature — billing | signed nano amounts; unique generation charge; balances/affordability (stretch) |
| Feature — usage/reporting | usage sync chunks ≤92 days; daily cost/token reconciliation against local records; admin gate (stretch) |
| Observability | `X-Request-Id` response header; `Context` propagation into queued jobs/scheduled tasks; JSON schema and event fields; redaction drops secrets/prompts/URLs; webhook signature/duplicate logs; no sensitive data appears in output |
| HTTP contract | `Http::fake` asserts `/v1/generations`, `/v1/pricing`, `/v1/usage` URLs/headers/payloads; fixtures copied from the docs (including `[duplicate]`/`[fail]` events) |
| End-to-end | Provider test keywords: `[succeed]`, `[fail]`, `[blocked]`, `[overloaded]`, `[slow]`, `[duplicate]` |
| Database | `RefreshDatabase` on the Dockerized Postgres (the Compose init script creates the `testing` database on first boot); no SQLite fallback |

CI (GitHub Actions): Pint, `vue-tsc --noEmit`, `npm run build`, PHPUnit with a Postgres 18 service container using PHP 8.4 and Node 24 — the same versions as the local Compose stack. Locally, the canonical command is `docker compose exec app php artisan test`. Add optional Larastan level 6 if time allows.

---

## 15. Observability (structured logging)

Structured logs are the operational source of truth for *what happened and why*. They are not the financial source of truth — `ledger_entries`, `provider_events` and `provider_usage_records` remain the audit record.

### Principles

- **JSON only, one record per line.** No free-form multi-line messages in production.
- **Stable event names.** `message` is human-readable; `event` is the queryable dot-notation key.
- **Correlation everywhere.** Every record carries the request/job and generation identifiers needed to reconstruct a lifecycle.
- **Never log customer content or secrets.** No prompts, reference URLs, signed image URLs, request/response bodies, API keys, signatures, cookies or passwords.
- **Log at boundaries and state changes.** Controllers stay thin; services log domain events; the HTTP client logs provider calls; queue/scheduler listeners log job lifecycle.
- **Scope:** JSON logs, correlation ids, log-derived alerts and an ops snapshot. Full APM/distributed tracing is not required; the `request_id` → `reference` → provider-event chain provides end-to-end correlation and OpenTelemetry can be layered on later without changing event names.

### Log channel

Add a dedicated `structured` Monolog channel in `config/logging.php`:

```php
'structured' => [
    'driver' => 'monolog',
    'level' => env('LOG_LEVEL', 'info'),
    'handler' => StreamHandler::class,
    'with' => ['stream' => env('LOG_STREAM', 'php://stderr')],
    'formatter' => App\Support\Logging\StructuredJsonFormatter::class,
    'processors' => [
        App\Support\Logging\ServiceMetadataProcessor::class,
        App\Support\Logging\RedactSensitiveDataProcessor::class,
    ],
],
```

- Local and production both use JSON. Locally, read it with `docker compose logs -f app queue scheduler` (or the optional file channel for Pail); in production Laravel Cloud captures `stderr`.
- `LOG_LEVEL=debug` locally, `info` in production. Health checks and Vite assets are excluded from access logs.
- Optional production log drain to a managed log service (Better Stack, Axiom, Datadog) via Laravel Cloud; set retention there (e.g., 30 days).
- The formatter emits a **flat, documented schema** (below) and escapes exception traces, so each record remains a single JSON line. Unknown framework context is preserved under `context`.

### Correlation and context propagation

Use Laravel's `Context` facade (Laravel 12) as the single correlation store. The framework automatically dehydrates context into queued job payloads and hydrates it on `JobProcessing`, and passes it to scheduled commands via `__LARAVEL_CONTEXT` — so async work keeps the originating request id without custom plumbing.

| Key | Set where | Purpose |
|---|---|---|
| `request_id` | Inbound middleware (ULID), returned as `X-Request-Id` | Correlate all logs for one HTTP request |
| `user_id` | Auth-aware middleware/listener after authentication | Attribute actions without logging emails |
| `generation_id` | Generation service/job start | Internal id across submit → webhook → poll → charge |
| `reference` | At row creation | Provider idempotency key and cross-system correlation |
| `provider_generation_id` | After submit / from webhook | Pixelforge `gen_…` id |
| `provider_event_id` | Webhook ingress and processing job | Pixelforge `evt_…` id |
| `job_id`, `queue`, `attempt` | Queue listeners / job start | Async execution context |
| `duration_ms` | Around each unit of work | Latency analysis |

- The request middleware sets `request_id`, method, route/path, and starts the access-log timer. `user_id` is added after auth (event listener or auth-scoped middleware).
- Jobs add `generation_id`/`reference`/`provider_event_id` at start; do not rely on the queue payload alone for domain ids.
- **Never put secrets in `Context`.** It is serialized into the queue payload (stored in Postgres), so it is not a safe place for API keys, signatures or tokens.

### Log schema

Flat snake_case; event-specific fields live directly on the record to keep queries simple.

| Field | Type | Notes |
|---|---|---|
| `timestamp` | ISO 8601 UTC | Millisecond precision |
| `level` | string | `debug`, `info`, `notice`, `warning`, `error`, `critical` |
| `event` | string | Stable dot-notation event name |
| `message` | string | Short human-readable summary |
| `service` | string | `prompt-edit` |
| `environment` | string | `local`, `staging`, `production` |
| `version` | string | Git SHA / release id |
| `request_id` / `job_id` / `queue` / `attempt` | string/int | Correlation and execution context |
| `user_id` | int | Never email/name |
| `generation_id` / `reference` | int/string | Our ids |
| `provider_generation_id` / `provider_event_id` | string | Pixelforge ids |
| `duration_ms` | int | Unit-of-work latency |
| `outcome` | string | `success`, `failure`, `retry`, `skipped`, `duplicate` |
| `provider_http_status`, `provider_error_code`, `retry_after_seconds`, `rate_limit_remaining` | int/string | Provider signals |
| `circuit_name`, `circuit_state`, `circuit_failures` | string/int | Breaker observability |
| `input_text_tokens`, `input_image_tokens`, `output_tokens`, `reasoning_tokens`, `total_tokens` | int | Provider usage |
| `estimated_*_nano_usd`, `actual_*_nano_usd`, `amount_nano_usd` | int | Money as integers, never floats |
| `error_code`, `error_message`, `exception_class` | string | Sanitized/truncated |
| `context` | object | Fallback for framework/third-party fields |

Example record (ids truncated, no customer content):

```json
{
  "timestamp": "2026-11-28T10:15:00.123Z",
  "level": "info",
  "event": "generation.succeeded",
  "message": "Generation succeeded",
  "service": "prompt-edit",
  "environment": "production",
  "version": "a1b2c3d",
  "request_id": "01JC...",
  "job_id": "9f2...",
  "queue": "webhooks",
  "attempt": 1,
  "user_id": 42,
  "generation_id": 123,
  "reference": "01JC...",
  "provider_generation_id": "gen_01JC...",
  "provider_event_id": "evt_01JC...",
  "duration_ms": 812,
  "input_text_tokens": 12,
  "input_image_tokens": 765,
  "output_tokens": 6450,
  "reasoning_tokens": 3184,
  "total_tokens": 10411,
  "actual_provider_cost_nano_usd": 305510000,
  "actual_user_cost_nano_usd": 381887500
}
```

### Event catalog

| Event | Level | Key fields |
|---|---|---|
| `http.request.completed` | info | method, route, status, duration_ms, user_id |
| `auth.login` / `auth.logout` / `auth.failed` | info/warning | user_id (success), reason |
| `generation.estimate` | debug/info | size, quality, reference_count, prompt_length, estimated tokens/costs |
| `generation.created` | info | generation_id, reference, size, quality, reference_count, estimates |
| `generation.submitted` | info | provider_generation_id, attempt, duration_ms |
| `generation.submit_failed` | warning/error | provider_error_code, status, retryable, attempt |
| `generation.processing` | info | provider_generation_id, provider_event_id |
| `generation.succeeded` | info | usage tokens, actual provider/user costs, duration_ms |
| `generation.failed` | info/warning | error_code, duration_ms, zero charge |
| `generation.charged` | info | generation_id, ledger_entry_id, amount_nano_usd |
| `generation.charge_skipped` | warning | reason (`duplicate`, `terminal`, `failed`) |
| `webhook.received` | info | event type/id, delivery_attempt, signature_valid |
| `webhook.signature_rejected` | warning | reason, event_id if parseable |
| `webhook.duplicate` | info | provider_event_id, delivery_attempt |
| `webhook.processed` | info | provider_event_id, status from→to, duration_ms |
| `webhook.orphaned` | warning | provider_event_id, attempts |
| `provider.request` | info/debug | method, path template, status, duration_ms, attempt, retry_after, rate_limit_remaining |
| `provider.rate_limited` | warning | code, retry_after_seconds, attempt |
| `provider.error` | error | provider_error_code, status, attempt |
| `circuit.opened` | warning | circuit_name, consecutive_failures, open_until, last_error_code |
| `circuit.half_opened` | info | circuit_name, opened_at |
| `circuit.closed` | info | circuit_name, previous_state |
| `circuit.rejected` | debug/info | circuit_name, operation, generation_id, open_until |
| `circuit.reset` | warning | circuit_name, actor |
| `usage.synced` | info | start_date, end_date, days, provider_cost_nano_usd, delta_nano_usd |
| `report.reconciled` | info/warning | date, charged, provider_cost, profit, delta |
| `job.processing` / `job.processed` / `job.failed` | info/error | job class, queue, attempt, duration_ms |
| `scheduler.task_finished` / `scheduler.task_failed` | info/error | task, duration_ms, exit_code |
| `ops.snapshot` | info | active generations, pending events, failed jobs, stalled rows |
| `ledger.conflict` | critical | generation_id, existing/new amount, reason |

### Instrumentation points

- **HTTP middleware:** generate `request_id`, add `X-Request-Id` to every response, log one `http.request.completed` after the response for non-health routes. No request body or query string content.
- **Auth:** `auth.login`/`auth.logout` listeners; `auth.failed` without the submitted email.
- **Generation service:** `estimate`, `created`, `processing`, `succeeded`, `failed`, `charged`; log prompt length and reference count, never prompt text or URLs.
- **Pixelforge client:** one `provider.request` per HTTP attempt with method, templated path, status, duration, attempt, `Retry-After`, rate-limit headers. No Authorization header or body. Retries add `provider.rate_limited`/`provider.error`.
- **Circuit breaker:** `circuit.opened`/`circuit.half_opened`/`circuit.closed` on transitions and `circuit.rejected` on fast-fail; include operation, failure count, cooldown and `open_until`. Fast-fail rejections may be logged at debug after the first per interval to avoid noise.
- **Webhook controller:** `webhook.received` after signature verification, `webhook.signature_rejected` before any parsing beyond the envelope. Never log the raw body or signature.
- **Webhook processor:** `webhook.duplicate`, `webhook.processed`, `webhook.orphaned`, with event id and transition.
- **Queue listeners:** `job.processing/processed/failed` for every job with class, queue, attempt, duration, exception class. Do not log serialized payloads.
- **Scheduler listeners:** task start/finish/failure, duration and exit code.
- **Usage sync/report:** `usage.synced`, `report.reconciled`, including the delta against `GET /v1/usage`.
- **Ops snapshot:** a scheduled command logs `ops.snapshot` every 5 minutes (counts only); it is the basis for queue/stuck-work alerts.

### Redaction and privacy

- `RedactSensitiveDataProcessor` recursively masks or drops keys matching `authorization`, `api_key`, `token`, `secret`, `signature`, `cookie`, `password`, `prompt`, `reference_images`, `image_url`, `payload`, `body`, and truncates strings over 500 characters.
- Logging discipline is the primary defense; the processor is defense in depth. Never log `$request->all()`, provider response bodies, or webhook payloads.
- Provider error messages are truncated; log `error_code` and status. Image URLs are signed and expire — log only `image_url_expires_at`, not the URL.
- User content stays in Postgres with access control; logs carry ids, lengths and counts only. Do not log email addresses; user id is sufficient. If IPs are ever needed for abuse investigation, hash them and set a short retention.
- `APP_DEBUG=false` in production; exception traces are included in JSON (escaped) but request bodies are not.

### Alerts and operational checks

- Alerts derived from structured logs (Cloud/log drain): sustained provider 429s, daily-quota hit, provider 401/409, webhook signature-failure spike, webhook 5xx rate, failed-job count, queue depth, stalled generations, and any nonzero usage reconciliation delta.
- Circuit alerts: breaker open longer than a threshold (e.g., 5 minutes), repeated half-open probe failures, and any manual `circuit.reset`.
- If no managed drain is used, the `ops:snapshot` command (DB invariants) plus Cloud's error-rate/queue alerts provide the minimum coverage; the drain is recommended for search, retention and finer thresholds.
- `ledger.conflict`, missing API key, and charge failures are `critical` and page immediately.
- `ops.snapshot` provides a cheap heartbeat: active generations, unprocessed events, oldest queued age, failed jobs, and last usage-sync status.
- `/up` remains the platform health check; structured logs provide the diagnostic detail.

### Implementation checklist

- `config/logging.php` structured channel; `.env.example` and Cloud env use `LOG_CHANNEL=structured`, `LOG_LEVEL=info`, `APP_VERSION`/`GIT_SHA`.
- `app/Support/Logging/`: `StructuredJsonFormatter`, `ServiceMetadataProcessor`, `RedactSensitiveDataProcessor`, `LogContext` helper, `AssignRequestContext` middleware, queue/scheduler listeners.
- Register middleware (`bootstrap/app.php`) and listeners (`LoggingServiceProvider`).
- Add `X-Request-Id` response header and log the request id in Inertia/webhook responses.
- Add an `ops:snapshot` command and schedule it every 5 minutes; include breaker states, failure counts and `open_until`.
- Never place secrets in `Context`; queue payloads persist it.

### Operations and audit

- `provider_events`, `ledger_entries` and `provider_usage_records` are the business audit trail; structured logs are diagnostic and may be sampled/expired.
- All writes remain idempotent: provider calls use the idempotency key, event processing is deduplicated, and ledger entries are unique by generation. Retries must never create a second charge.
- Watchdogs cover stuck `queued` submissions, non-terminal generations (including `[slow]`), and unprocessed events; they emit `ops.snapshot`/alerts.
- Laravel Cloud Postgres automated backups; verify a restore procedure once before launch.

---

## 16. Local development (Docker)

Local development is fully containerized: the Laravel app, Vite dev server, queue worker, scheduler and PostgreSQL all run in Docker via Compose. We start from **Laravel Sail's official PHP 8.4 runtime**, but check the Dockerfile, entrypoint, supervisor config and php.ini into `docker/8.4/`, so the repo owns its container definition and no host PHP/Node/Composer is required for the runtime. Production is *not* containerized by us — Laravel Cloud builds from source.

### Why Sail's runtime

- Battle-tested Laravel container with `pdo_pgsql`, Composer, Node 24 and npm already installed.
- Vendoring the runtime into `docker/8.4/` keeps the build version-controlled and lets us add OS packages/extensions later without forking the image blindly.
- The `sail` CLI is an optional convenience (it is itself a PHP script, so it needs host PHP); with no host toolchain, use `docker compose exec app ...` exactly as shown below.

### Services (`compose.yaml`)

| Service | Image | Command / purpose |
|---|---|---|
| `app` | `prompt-edit/app` (built from `docker/8.4`) | `php artisan serve` on port 80; source bind-mounted |
| `vite` | `prompt-edit/app` | `npm run dev -- --host 0.0.0.0`; port 5173; HMR for Vue |
| `queue` | `prompt-edit/app` | `php artisan queue:work --queue=webhooks,default --tries=5 --backoff=10` |
| `scheduler` | `prompt-edit/app` | `php artisan schedule:work` (polling, watchdogs, usage sync) |
| `postgres` | `postgres:18-alpine` | Port 5432, named volume, healthcheck |
| `tunnel` (optional profile) | `cloudflare/cloudflared` | Alternative to `ngrok http 8000` on the host for local Pixelforge webhooks |

- `app`, `vite`, `queue` and `scheduler` share the repo bind mount. `node_modules` is a **named volume** so Linux binaries (esbuild) never collide with host-installed modules.
- `WWWGROUP` is passed as a build arg and `WWWUSER`/`WWWGROUP` at runtime so files written into the bind mount keep host ownership.
- `postgres` mounts `docker/postgres/init/10-create-testing-database.sql`, which creates the `testing` database used by PHPUnit.
- `app`, `queue` and `scheduler` wait for the Postgres healthcheck before starting.
- No MySQL, Redis or Mailpit services: Postgres backs database, queue, sessions and cache; mail uses the `log` driver.

### Local `.env`

```dotenv
APP_URL=http://localhost
DB_CONNECTION=pgsql
DB_HOST=pgsql
DB_PORT=5432
DB_DATABASE=prompt_edit
DB_USERNAME=sail
DB_PASSWORD=password
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
VITE_PORT=5173
LOG_CHANNEL=structured
LOG_LEVEL=debug
APP_VERSION=local

# use a local-development API key, separate from production
PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
PIXELFORGE_API_KEY=…
PIXELFORGE_WEBHOOK_SECRET=whsec_…
PIXELFORGE_MARKUP_PERCENT=25
PIXELFORGE_CIRCUIT_BREAKER=true
```

Set `WWWUSER`/`WWWGROUP` from `id -u` / `id -g` so bind-mounted files are not owned by root.

### Workflow

```bash
# one-time bootstrap — Docker only, no host PHP/Node/Composer
cp .env.example .env
docker compose build
docker compose run --rm app composer install
docker compose run --rm app npm ci          # Linux-targeted node_modules volume
docker compose up -d                       # app + vite + queue + scheduler + postgres
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed

# day to day
docker compose up -d
docker compose logs -f app queue
docker compose down
docker compose exec app php artisan test   # containerized Postgres, testing DB
docker compose exec app npm run typecheck
docker compose exec app ./vendor/bin/pint --test
```

If host PHP is available, `./vendor/bin/sail up`, `sail test` and friends are equivalent shorthand. The `Makefile` (`make up`, `make down`, `make test`, `make fresh`) uses plain `docker compose` so it stays toolchain-free.

### Notes and gotchas

- Run Node commands in the container (`docker compose exec app npm ...`). `node_modules` is Linux-targeted; the named volume keeps a host install from interfering. Production builds run in Cloud's Linux builders, so this matches.
- Run Composer in the container after bootstrap (`docker compose exec app composer ...`) so dependency resolution and the lock file stay aligned with PHP 8.4.
- Vite must bind `0.0.0.0` and publish port 5173. The Laravel Vite plugin writes `public/hot` into the shared volume, so the app container serves the correct asset URLs. Enable `server.watch.usePolling` if macOS file events are unreliable.
- Bind mounts are slower on macOS; use Docker Desktop's VirtioFS. Keep `vendor` as a bind mount and `node_modules` as a named volume.
- Host PHP 8.5 is irrelevant to the running app; the container (and CI/Cloud) pin PHP 8.4.
- If the Postgres volume predates the testing-DB init script, create it once: `docker compose exec postgres psql -U sail -d postgres -c 'CREATE DATABASE testing'`, or reset with `docker compose down -v`.
- **Webhooks locally:** Pixelforge rejects loopback/private URLs. Run `make tunnel` (`ngrok http 8000`) or start the optional `tunnel` profile, register the public URL in the dashboard for the **local** API key, and copy that key's `whsec_…` into `.env`; otherwise rely on the polling fallback.
- Logs are structured JSON on `stderr`: `docker compose logs -f app queue scheduler`. `LOG_LEVEL=debug` is local-only; never paste prompts, headers or payloads into log calls.
- Use the provider test keywords (`[succeed]`, `[fail]`, `[blocked]`, `[overloaded]`, `[slow]`, `[duplicate]`) while developing; the local key has the same 60/min, 3-concurrent and 500/day limits.
- Repeated `[overloaded]` submissions can legitimately open the `create` breaker; inspect/reset it with `docker compose exec app php artisan pixelforge:circuit status` and `...:reset`.
- Limits are **per account across keys**: if local and production keys share one account, local testing consumes the shared daily quota. Use a separate Pixelforge account for development if that becomes a problem.
- Docker is for local development and CI parity only; production uses Laravel Cloud's managed runtime and Postgres.

---

## 17. Production deployment (Railway)

The repository ships a production image (`Dockerfile`). The image runs nginx, php-fpm, the queue worker and the scheduler in one container, so a single Railway service covers the whole app and keeps usage-based billing low. Railway auto-detects the root `Dockerfile`; the service's health check path is `/up`.

### Steps

1. Push the repository to GitHub (done: `vdugeri/pixelforge`).
2. Railway → **New Project → Deploy from GitHub repo** → select the repo (Railway's GitHub app needs access to it). Railway detects the root `Dockerfile`; set **Settings → Health Check Path** to `/up`.
3. Add **New → Database → PostgreSQL**.
4. Set the web service variables (below), including `DB_URL=${{Postgres.DATABASE_URL}}`.
5. **Settings → Networking → Generate Domain**.
6. On boot the container waits for Postgres, runs `php artisan migrate --force --seed` (idempotent) and starts supervisord.
7. Register `https://<domain>/webhooks/pixelforge` in Pixelforge for the **production key** and store that key's signing secret as `PIXELFORGE_WEBHOOK_SECRET`.
8. Run the end-to-end smoke test (below).

This deployment was created with the CLI (`railway init`, `railway add --database postgres`, `railway variable set …`, `railway up`). Connect the GitHub repo in the service settings to switch to push-to-deploy.

### How the image works

- Multi-stage build: `npm ci && npm run build` (assets), `composer install --no-dev --optimize-autoloader` (vendor), then a `php:8.4-fpm-alpine` runtime with `pdo_pgsql`, `mbstring`, `bcmath`, `pcntl` and `opcache`.
- `docker/production/start.sh` renders nginx on `$PORT`, derives `APP_URL` from `RAILWAY_PUBLIC_DOMAIN` (falling back to Render's `RENDER_EXTERNAL_URL`), normalises a generated `APP_KEY` to Laravel's format, and runs the migrations.
- supervisord keeps `php-fpm`, `nginx`, `php artisan queue:work --queue=webhooks,default` and `php artisan schedule:work` alive together.
- The local `docker/8.4` Sail runtime and `compose.yaml` are development-only; production uses only the root `Dockerfile`.

### Environment variables

Set these on the web service:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_NAME=Prompt Edit
APP_KEY=${{secret(32)}}          # 32 raw bytes; Laravel accepts it directly

DB_CONNECTION=pgsql
DB_URL=${{Postgres.DATABASE_URL}}

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

LOG_CHANNEL=structured
LOG_LEVEL=info
BILLING_ENABLED=true

PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
PIXELFORGE_API_KEY=…
PIXELFORGE_WEBHOOK_SECRET=whsec_…
PIXELFORGE_MARKUP_PERCENT=25
PIXELFORGE_CIRCUIT_BREAKER=true
```

`APP_URL` is optional: the start script derives it from `RAILWAY_PUBLIC_DOMAIN`. If a platform generates a 44-character base64 `APP_KEY` instead of a raw 32-byte one, the script adds Laravel's `base64:` prefix automatically.

Use the **production** key here when possible; it has its own webhook URL and signing secret, separate from local.

### Key rotation and reconciliation

Each generation stores a fingerprint (hash) of the API key that created it. Pixelforge usage is per key, so reconciliation compares only generations created with the **current** key; costs from retired keys are listed separately and still count toward profit. After rotating a key: update both variables, register the webhook URL for the new key, send a test event, run `php artisan pixelforge:doctor` until `webhook_healthy` is `yes`, then refresh usage. The admin report's webhook panel shows key fingerprints and event coverage; the doctor exits non-zero when recent current-key generations have no webhook events. Changing the public host also invalidates the registered URL: both print the URL the dashboard should use (`expected_webhook_url`), so re-register it and send a test event after any domain change.

Logs are JSON on `stderr` and Railway captures them. Optionally add a log drain (Better Stack/Axiom/Datadog) for retention, search and alerts; configure alerts for the events listed in §15. Never enable `APP_DEBUG` in production.

### Usage-billing caveats

- Railway bills by usage against the trial credit. Enable **Serverless** (Settings → Serverless) to sleep after inactivity, or stop the service between demos. While asleep the worker and scheduler do not run; a webhook or page visit wakes the service and queued work resumes.
- Run one replica with a small memory limit so the credit lasts.
- Railway Postgres has no 30-day expiry; watch the volume size and the database's own usage.

### Smoke test after deploy

- Sign in; estimate responds with an "estimated maximum"; submit `[succeed]` and confirm queued → processing → succeeded.
- Confirm the image renders, `image_url_expires_at` is recorded, and the actual charge is recorded exactly once.
- Replay the same webhook event id → no duplicate ledger entry; send events out of order → state is not regressed.
- `[fail]` → status failed, user cost `$0`; `[blocked]` → submission rejected and no generation billed; `[overloaded]` → queued retry; `[duplicate]` → every event twice, no double charge; `[slow]` → eventually succeeds or times out correctly.
- Trip the `create` breaker with repeated `[overloaded]` submissions: confirm no further provider HTTP is sent, generations stay queued, then wait for half-open (or `pixelforge:circuit reset`) and confirm a successful probe closes it.
- Stop the queue worker, send a `[succeed]` generation, restart the worker → pending events recover.
- Admin report reconciles daily provider costs and token totals against `GET /v1/usage` (stretch).

### Fallback host

Render, Laravel Cloud and Fly.io accept the same `Dockerfile`; when the plan provides background workers, run the queue worker and scheduler as separate processes instead of inside the web container. The app must be publicly reachable over HTTPS for webhooks.

---

## 18. Implementation sequence

### Phase 0 — Contract + fixtures
- Docs reviewed; base URL and flows captured above. Obtain the local/prod API keys and per-key webhook secrets.
- Write JSON fixtures from the docs (pricing, generation, webhook events, usage) and a signature test vector.
- Done when: DTOs and fixtures reflect real payloads and the signature verifier passes the documented example.

### Phase 1 — Foundation
- Complete Inertia 3 + Vue + TS + Tailwind wiring (`app.ts`, root Blade, middleware registration, shared props, typecheck script).
- Stand up the containerized dev stack: `compose.yaml` (vendored Sail runtime app + Vite + queue + scheduler + Postgres), `.env`/`.env.example`, testing DB config; run migrations in-container.
- Retire the skeleton's host `composer dev` path: README and Composer scripts point to the Docker workflow; `.env.example` defaults to Postgres.
- Structured logging foundation: `structured` JSON channel, `request_id` middleware + `X-Request-Id`, `Context` helpers, redaction processor, service metadata, queue/scheduler listeners.
- Feature-first skeleton + domain provider registration; lint/typecheck/test CI.
- Auth domain (login/register/logout), layout, flash, seeded users.
- Done when: `docker compose up` serves login, JSON logs carry `request_id`/`user_id`, and tests, typecheck and Pint pass via `docker compose exec app`.

### Phase 2 — Pricing core
- `NanoUsd`, pricing client (`GET /v1/pricing`), cost calculator, conservative estimator, config, unit tests.
- Done when: exact parsing, rate conversion, markup and estimator tests pass with edge cases (0 tokens, tiny fractions, maximum reasoning).

### Phase 3 — Generation submission + UI
- Schema/repositories/services/actions; create + estimate endpoints; submit job with `Idempotency-Key`; Pixelforge client; form + history pages with polling.
- Done when: a real `[succeed]` provider generation reaches succeeded in the UI (webhook or polling) with actual cost recorded.

### Phase 4 — Webhooks + billing
- Signature verifier, event-id ingestion/dedup, processor job, transition guard, charge-once ledger, orphan retry, ping handling.
- Webhook log events (`received`, `signature_rejected`, `duplicate`, `processed`, `orphaned`) with event ids and transitions.
- Done when: duplicate/out-of-order/replay tests pass and charges occur exactly once.

### Phase 5 — Hardening + deployment
- Polling fallback, watchdogs, retry/backoff for 429/503, failure UX, logging, rate-limit handling.
- Circuit breaker: per-operation state machine, DB persistence, half-open lease, fast-fail releases, status/reset commands, breaker alerts.
- Ops snapshot + alert thresholds; production log drain/retention; verify `X-Request-Id` and generation-reference correlation across request → job → webhook → charge.
- Deploy to Cloud; run smoke test with provider keywords; register webhook.
- Done when: public URL passes the end-to-end checklist, and an incident can be reconstructed from structured logs alone using ids.

### Phase 6 — Stretch
- Admin report with daily usage sync + reconciliation.
- Credit balances with holds and fake purchases.
- Only after Phase 5 works end to end.

---

## 19. Risks and mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Duplicate webhook causes double charge | Financial correctness | Unique `provider_event_id`, unique ledger `generation_id`, transaction + row lock, tests |
| Out-of-order webhooks regress status | Wrong UI/charge | Forward-only state machine, terminal immutability, shared path with polling |
| Webhook arrives before create response persisted | Orphan event | `metadata.reference` correlation, retry with backoff, pending-event reprocessing |
| Webhook exceeds the 10s delivery budget | Provider retries/failures | Persist event + queue processing, respond 204 immediately |
| Provider rate limits (60/min), concurrency (3), daily quota (500) | Failed submissions | `Retry-After` + capped backoff; per-key submission gate; daily limit fails clearly without billing |
| Provider overload (503) | Failed submissions | Retry with the same Idempotency-Key and backoff; nothing is created on overload |
| Sustained provider outage / retry storm | Queue backlog, wasted workers | Per-operation circuit breaker fast-fails without HTTP; jobs release; cooldown doubles; half-open probe recovers |
| Breaker flapping or wedged half-open | Stuck or oscillating traffic | Consecutive-failure threshold, doubled cooldown cap, probe lease + DB row lock, operator status/reset commands |
| Idempotency key reuse (409) | Stuck/duplicate submissions | One reference per generation; alert on 409 |
| Actual cost differs from the estimate | User surprise | Estimate is a labelled conservative maximum; charge actual; log variance |
| Pricing changes between generations | Wrong historical costs | Store each generation's fixed `rates`; actual bill uses them, not current pricing |
| Decimal/rounding errors | Money bugs | Integer nano-USD everywhere; exact parser for 9-decimal strings; unit tests; no floats |
| Image URLs expire after 24h | Broken images | Placeholder/onerror fallback and expiry display; optional download later |
| Usage is only daily, not per generation | Admin report allocation | Sum local per-generation actual provider costs per user/day; reconcile daily totals and token counts against `/v1/usage` |
| Queue worker/scheduler not running in prod | Stuck generations | Cloud worker + scheduler, watchdogs, queue depth alerts |
| Queue/scheduler containers not running locally | Stuck generations during dev | Compose services + `docker compose logs`; polling/watchdog diagnostics |
| Docker bind mounts slow / HMR unreliable on macOS | Slow feedback loop | VirtioFS, named `node_modules` volume, Vite polling flag |
| macOS vs Linux Node binaries | Vite/build fails in container | Install npm deps in-container via named volume; run Node in the app container |
| Host/container DB confusion | Tests or app hit the wrong database | `DB_HOST=pgsql` in `.env`; tests use the `testing` DB in the same container; document host overrides |
| Port conflicts (80/5432/5173) | Stack won't start | `APP_PORT`, `FORWARD_DB_PORT`, `VITE_PORT` env overrides |
| Local webhook public-URL requirement | Slower development | Host `ngrok` (`make tunnel`) or the `tunnel` profile + local key's webhook secret, or polling-only local mode |
| PHP/Node version drift local vs Cloud | Deploy build failures | Pin Cloud build/runtime versions to match the container and CI (PHP 8.4, same Node major) |
| Secret leakage | Provider account compromise | Env-only secrets, one key per environment, no client exposure, rotation procedure |
| Customer content or secrets in logs | Security/compliance incident | No bodies/prompts/URLs/secrets in log calls; redaction processor as defense in depth; tests assert absence |
| Async correlation lost | Slow incident diagnosis | Laravel `Context` auto-propagates into jobs/scheduled tasks; explicit `generation_id`/`reference`/`provider_event_id` at job start; trace test |
| Log volume/cost/noise | Expensive, hard-to-search logs | JSON levels (`info` in prod), exclude health/assets, no `debug` in prod, managed retention, no per-request payloads |
| Log pipeline outage | Blind spots during incidents | `stderr` captured by Cloud; optional drain; DB audit tables remain; `ops.snapshot` heartbeat |
| Log injection via attacker-controlled fields | Forged log entries | JSON encoding, truncation and redaction; never log raw bodies or unsanitized headers |
| Concurrent balance spends (stretch) | Negative balance | Holds + row locks + transactions; documented overdraw policy |

---

## 20. Open questions

**Needed for full end-to-end verification**

1. Pixelforge API key + webhook secret for local development, and a separate key + secret for production.
2. GitHub repository and Laravel Cloud account access for deployment.

**Defaults I will use unless told otherwise**

3. The pre-submit price is a **conservative maximum** (text +15%, max reasoning); actual is charged on success and is usually lower.
4. Registration is open; operator account is seeded; no email verification.
5. Reference images: max 4, `http(s)` only. Prompt max 4,000 characters. Sizes/qualities exactly as documented.
6. Failed generations: no user charge and no provider charge (the provider never bills failures).
7. Deduplication by `evt_…` event id; `ping` events are acknowledged and ignored.
8. Timezone: UTC for all storage, usage sync and reporting; provider billing day is the UTC completion day.
9. Images are not rehosted; the provider URL (24h expiry) is stored and a placeholder is shown after expiry.
10. Deployment: Laravel Cloud; local development uses the Docker Compose stack above and is not self-containerized in production.
11. Circuit breaker defaults: 5 consecutive qualifying failures within 60s, 30s initial cooldown doubling to 5 minutes, 20s half-open lease, separate `create`/`read`/`pricing`/`usage` breakers.

---

## 21. Definition of done (base app)

- [ ] Local development runs via Docker Compose (`docker compose up`) with app, Vite, queue worker, scheduler and Postgres; migrations and tests run in-container.
- [ ] Users can sign in; routes are protected.
- [ ] Create page collects prompt, size, quality and optional reference URLs (≤4); constraints match the provider.
- [ ] A conservative price estimate is shown before submitting and clearly marked as an estimate.
- [ ] Submitting creates an async generation via the queued Pixelforge client with an `Idempotency-Key` and `metadata.reference`.
- [ ] History shows live status, image, estimated cost and actual cost.
- [ ] 25% markup applied consistently; exact 9-decimal costs handled with nano-USD integers.
- [ ] Successful generations record the actual charge exactly once; failed generations cost the user nothing.
- [ ] Webhooks verify the `t=…,v1=…` signature over the raw body, reject stale/invalid requests, and respond within 10s.
- [ ] Duplicate event ids and out-of-order events cannot double-record or regress state.
- [ ] Provider rate limits/concurrency/overload are retried with `Retry-After`/backoff; daily limits fail without billing.
- [ ] Sustained provider 5xx/network failures trip per-operation circuit breakers; open breakers fast-fail without HTTP, jobs release, generations stay queued, half-open probes recover, and 4xx/429/domain failures do not trip.
- [ ] Breaker state is visible/resettable (`pixelforge:circuit status|reset`) and alerting covers prolonged-open and repeated half-open failures.
- [ ] Polling recovers from missed webhooks and provider/queue hiccups.
- [ ] App is deployed publicly over HTTPS with a working webhook URL and a production API key.
- [ ] Every request/job/webhook/charge emits JSON logs correlated by `request_id`, `generation_id`/`reference`, and provider ids; `X-Request-Id` is returned.
- [ ] Logs contain no prompts, reference/image URLs, bodies, API keys, signatures or cookies; redaction is tested.
- [ ] Ops snapshot and alerts cover failed jobs, queue depth, webhook signature failures, provider 429/401/409, daily quota, and usage reconciliation deltas.
- [ ] Tests cover money math, idempotency, ordering, signatures, rate-limit handling, charging and structured-log output.
- [ ] Stretch (only if base is done): admin report reconciles daily provider costs and token totals with `GET /v1/usage`; balances block unaffordable generations and support fake top-ups.

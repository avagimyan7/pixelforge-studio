# Pixelforge Studio

A take-home assessment for PromptEdit: a Laravel + Vue + Inertia app where users generate images through the
(fictional) Pixelforge API and pay exactly what each image cost, plus 25%.

- **Generate**: write a prompt, pick size, quality and up to 4 reference image URLs, and see the price before submitting:
  a typical estimate and the most it can cost.
- **History**: live status (queued, processing, succeeded, failed), the estimate next to what was actually charged,
  the image, and a clear reason when something failed.
- **Webhooks**: signed, deduplicated, and safe to receive twice or out of order.
- **Stretch goals**: an admin report reconciled against Pixelforge's `GET /v1/usage`, and credit balances with a
  fake "Buy credits" button.

## Running it

Requirements: PHP 8.4 with `bcmath`, Composer, Node 22+. SQLite is the default database.

```bash
composer run setup        # install, .env, key, migrate, build
composer run dev          # server, queue worker, scheduler, logs and Vite
```

Set these in `.env` (see `.env.example`):

| Variable                    | What it is                                                             |
|-----------------------------|------------------------------------------------------------------------|
| `PIXELFORGE_API_KEY`        | A Pixelforge API key. Use one key per environment.                     |
| `PIXELFORGE_WEBHOOK_SECRET` | That key's signing secret (`whsec_…`).                                 |
| `ADMIN_EMAILS`              | Who may open `/admin/report`. Empty means every signed-in user (demo). |

In the Pixelforge dashboard, set the key's webhook URL to `https://<your app>/webhooks/pixelforge`. Pixelforge rejects
local addresses, so in development expose the app with a tunnel (Expose, ngrok, Cloudflare Tunnel). Without webhooks
the app still works: the scheduler polls generations that have been quiet for a minute.

Production needs three processes: the web server, a queue worker (`php artisan queue:work`) and the scheduler
(`php artisan schedule:work`, or cron running `schedule:run` every minute).

Tests (Pest), static analysis and formatting:

```bash
php artisan test
vendor/bin/phpstan analyse
vendor/bin/pint --test
```

No test talks to the real Pixelforge: `Http::preventStrayRequests()` is on for every test.

## How it works

```
Generate form ──► CreateGeneration ──► generations row (queued, estimate held) ──► SubmitGeneration job ──► POST /v1/generations
                                                                                                                   │
History page ◄── polls every 2s while anything runs ◄── GenerationSync ◄── webhook  ◄──────────────────────────────┘
                                                              ▲  └─────── poll GET /v1/generations/{id} (pixelforge:sync, every minute)
```

Everything Pixelforge tells us about a generation (the answer to our POST, a webhook, or a poll) goes through one class,
`App\Generations\GenerationSync`. That is the only place a status, a cost or a charge is written.

| Where                              | What                                                                                   |
|------------------------------------|----------------------------------------------------------------------------------------|
| `app/Support/Money.php`            | Integer nanodollars, conversion to and from Pixelforge's decimal strings.              |
| `app/Pricing/CostCalculator.php`   | Estimates before a generation, exact cost after it, the 25% markup.                    |
| `app/Generations/GenerationSync.php` | The state machine: forward-only status, cost recorded and charged once.              |
| `app/Generations/WebhookHandler.php` | Deduplicates events by id and applies them in one transaction.                       |
| `app/Jobs/SubmitGeneration.php`    | Sends the request with an Idempotency-Key, waits out limits and overloads.             |
| `app/Generations/Credits.php`      | The credit ledger and the "can they afford it" check.                                  |
| `app/Generations/AdminReport.php`  | Charged, provider cost and profit per day and user, checked against `GET /v1/usage`.   |

## Decisions

### Money: integer nanodollars, never rounded

Pixelforge prices are "USD per 1M tokens" and costs come back as nine-decimal strings. One token at $1.00 per 1M is
exactly 1,000 nanodollars, so every cost is an integer number of nanodollars (1 USD = 10⁹). Amounts are stored in
`BIGINT` columns, rates are parsed with `bcmath` rather than floats, and nothing is rounded on the way in.

- **Provider cost** = Σ tokens × rate, using the rates on the generation itself (Pixelforge fixes them at creation),
  not today's price list. It matches `cost_usd` from `GET /v1/usage` to the last digit.
- **User price** = provider cost × 125 / 100. This is the only rounding step: half up, to the nearest nanodollar.
  With the current rates every cost is a multiple of 500 nanodollars, so the markup never actually rounds.
- **Fractions of a cent are kept.** Users are charged the exact amount (for example $0.3818875). Rounding each image to
  a cent would either overcharge users or lose money on every image, and the daily totals would no longer reconcile.
  Credits are just dollars in a ledger, so there's nothing to settle in cents.
- **Display** rounds to four decimals ($0.3819). Hovering any amount shows the exact value; the admin report shows
  exact nine-decimal values throughout.
- **Failed generations are free**: their cost is recorded as zero and nothing is charged.

### The estimate

Output tokens and reference image tokens are exact. Prompt tokens are `ceil(characters / 4)` (Unicode characters)
and can be 15% off either way; reasoning tokens fall in a range set by quality. So the page shows two numbers:

- **≈ typical**: the plain prompt estimate and the middle of the reasoning range.
- **at most**: prompt tokens +15% (rounded up) and the maximum reasoning. The real cost can't exceed it.

The estimate comes from the same `CostCalculator` the bill uses (the page asks the server as you type), so the two can't
drift apart. Rates come from `GET /v1/pricing`, cached for ten minutes.

### Balances

A balance is the sum of the user's ledger rows (purchases positive, charges negative), so it can't drift from the
history that explains it. Each running generation holds its **maximum** price: a user can start a generation only if
balance minus holds covers its maximum. Since the real cost never exceeds the maximum, balances never go negative.
The check runs under a row lock on the user, so two quick clicks can't spend the same credits.

### Webhooks and idempotency

- **Signature**: HMAC-SHA256 of `"<t>.<raw body>"` with the key's secret, compared in constant time; timestamps more
  than five minutes off are rejected as replays. The route sits outside the web middleware group (no CSRF, no session).
- **Same event twice**: each event id is inserted into `webhook_events` (unique index) in the same transaction that
  applies it. A repeat inserts nothing and is answered `204` without acting. If applying fails, the insert rolls back
  too, so Pixelforge's retry gets a clean second chance.
- **Out of order**: status only moves forward (`queued → processing → succeeded | failed`). An older status is ignored,
  and a generation Pixelforge has settled never changes again.
- **Charged once**: the cost is computed and charged on the single transition into `succeeded`, inside a row lock.
  The unique index on `credit_transactions.generation_id` backs this up at the database level.
- **Webhook before our POST returns**: the row is committed before anything is sent, and we pass our id as
  `metadata.generation_id`, so an early webhook always finds it.
- **Missing webhooks**: `pixelforge:sync` (every minute) polls unfinished generations that have been quiet for 60 seconds.

### Submitting: limits, overloads and lost answers

`SubmitGeneration` is a queued job. Every attempt sends the same parameters, built from the stored row, with our
generation id as the `Idempotency-Key`, so a retry can never create or bill a second image.

- `503 overloaded`, `429 rate_limit_exceeded`, `429 concurrency_limit_exceeded` and network errors are retried:
  the job waits for `Retry-After` or its own backoff (2, 4, 8 … 60 seconds), whichever is longer, up to 10 attempts.
  Meanwhile the History card says what it's waiting for.
- `400 content_policy_violation`, `422`, `429 daily_limit_exceeded` fail at once with a plain explanation. Nothing was
  created, so nothing is charged.
- If we give up after timeouts, Pixelforge might still have created the image. That failure isn't treated as final:
  if a webhook or poll later shows the generation, Pixelforge's answer wins and is charged normally.

### Admin report

`/admin/report` shows what users were charged, what Pixelforge charged us and the profit, per UTC day and per user.
Like Pixelforge, a generation counts on the day it **completed**, not the day it was created. Each day's provider cost
and image count are compared with `GET /v1/usage` for the same key; a mismatch is highlighted.

In the demo every signed-in user can open it, so reviewers can see it. Set `ADMIN_EMAILS` to restrict it.

### Smaller choices

- Images aren't copied: Pixelforge's links expire after 24 hours and the History page says so.
- Email verification isn't required, because the demo sends no email.
- A failed generation has "Try again", which opens the form filled in with the same parameters.
- Pixelforge's test keywords (`[fail]`, `[slow]`, `[duplicate]`, `[blocked]`, `[overloaded]`) work as documented,
  since prompts are passed through unchanged.

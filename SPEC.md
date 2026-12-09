# Post API Provider — Project Specification

Version: 0.1 (draft for discussion)
Date: 2026-12-07

## 1. Overview

A Laravel web application that provides a public posts API to developers, modeled
after [dummyjson.com/docs/posts](https://dummyjson.com/docs/posts). Every user gets a
**private instance** of the posts list (first 30 posts from dummyjson, snapshotted at
API key creation). The service has a free tier and a paid tier bought via **one-time
payments** (no recurring subscriptions).

| | Free | Paid |
|---|---|---|
| Rate limit | 5 requests/min | 20 requests/min |
| Inactivity auto-delete | Yes (24h) | Only after paid period expires |
| Price | — | $1.00 / month or $5.00 / year (configurable, demo amounts) |

## 2. Goals / Non-goals

**Goals**

- Registration via login + email + password, or Google account.
- Private API key per user, shown once, used to authenticate API calls.
- Posts API: `GET /posts`, `GET /posts/{id}`, `POST /posts/add` — response shapes
  mirror dummyjson exactly, so clients can swap providers without changes.
- One-time card payments (Stripe Checkout) and crypto payments (USDC/USDT on
  Solana/Arbitrum) granting a paid period (30 or 365 days).
- Auto-deletion of inactive free (or expired-paid) accounts after 24h without API
  requests, with a warning email 1 hour before.
- Static documentation page + Swagger (OpenAPI 3.0) page.
- Support chatbot (site widget) answering questions about registration,
  payments, and the API from a static keyword-matched FAQ.
- Transactional notifications (email + WhatsApp): registration, API key
  creation, payment received, deletion warning.

**Non-goals (v1)**

- Email verification step for password users.
- Admin panel, usage analytics dashboards, VAT/tax handling, refunds flow.
- Chat exposed as a public API (site widget only).
- API versioning (routes are unversioned like dummyjson).

## 3. Functional Requirements

### 3.1 Registration & login

- **Password registration**: fields `login` (unique), `email` (unique),
  `password` (+ confirmation), plus an optional WhatsApp phone. Sends the
  welcome notification (email + WhatsApp when a phone is set). Logs the user
  in.
- **Google registration/login**: via Laravel Socialite. Account created on first
  sign-in (`google_id`, no password). `login` is derived from the Google name /
  email prefix, made unique. Sends the welcome email on first registration only.
- Standard logout and password reset flows come from the auth scaffolding.
- No email verification step (demo scope).

### 3.2 API key management

- Dashboard button **Create API key**. One active key per user; **Regenerate**
  replaces it (old key stops working immediately).
- Key format: 40+ random chars, e.g. `pk_live_...`. Stored **hashed** (SHA-256);
  the plaintext is shown exactly once after creation/regeneration.
- On first key creation the user's private post list is seeded: posts 1–30
  fetched from dummyjson and stored in `user_posts`. If dummyjson is unreachable,
  fall back to a snapshot of those 30 posts bundled in the app.
- Sends the "API key created" email.

### 3.3 Posts API

All routes under `/api/...`, authenticated by the `X-API-Key` header. No
user-facing auth (no login required for API calls).

**GET `/api/posts?limit={limit}&skip={skip}`**

- `limit` default 30, max 100; `skip` default 0. Returns the user's own posts.

```json
{
  "posts": [
    { "id": 1, "title": "His mother had always taught him...", "body": "...", "tags": ["history", "american"], "reactions": 2, "views": 305, "userId": 1 }
  ],
  "total": 30,
  "skip": 0,
  "limit": 30
}
```

**GET `/api/posts/{id}`**

- Returns a single post from the user's own list.
- Unknown id → `404` with `{"message": "Post with id 'X' not found"}` (mirrors dummyjson).

**POST `/api/posts/add`**

- Body: `title` (required), `body`, `tags`, `userId` (all optional — mirrors dummyjson).
- Creates the post in the user's own list with `id = max(id) + 1` (continues from 31),
  `views = 0`, `reactions = 0`, `userId` default 1.
- Returns `200` with the created post object (dummyjson behavior).
- Validation failure → `400` with `{"message": "..."}` (dummyjson style).

**Error contract**

| Case | Status | Body |
|---|---|---|
| Missing/invalid API key | 401 | `{"message": "Unauthorized"}` |
| Rate limit exceeded | 429 | `{"message": "Too many requests"}` + `Retry-After` header |
| Unknown post | 404 | `{"message": "Post with id 'X' not found"}` |
| Validation error | 400 | `{"message": "..."}` |

### 3.4 Payments (one-time, grants a paid period)

- **Plans**: `monthly` → $1.00, 30 days; `yearly` → $5.00, 365 days. Prices and
  durations live in `config/plans.php` (env-overridable). Demo amounts on purpose;
  $1.00 clears Stripe's per-currency minimum charges after card-currency conversion
  ($0.50 USD is rejected for EUR cards — €0.50 min ≈ $0.54).
- **Card payments**: Stripe Checkout (test mode by default). Webhook
  `checkout.session.completed` → mark payment paid → create/merge access grant.
- **Crypto payments**: self-custody on-chain acceptance (no processor, no KYC —
  see the decisions log). The user
  pays the USD amount in USDC/USDT on Solana or Arbitrum to the store's own wallet
  address; transfers are detected via public RPCs (payment-page polling + a
  per-minute sweep) and confirm → same grant flow. Unpaid invoices expire after
  24 h.
- **Granting**: a successful payment extends the user's paid period:
  `expires_at = max(now, current expires_at) + duration`.
- **Statuses**: payments go `pending` → `paid` | `failed` | `expired`
  (checkout sessions / crypto invoices that were never paid expire).
- Sends the "payment received" email on success.

### 3.5 Inactivity auto-deletion

- **Inactivity = no API requests.** The timer is `now - last_api_request_at`
  (for users who never called the API: since registration).
- Applies **only** to free-tier users and users whose paid period has expired.
  Users with an active grant are exempt.
- **Warning email** sent once when inactivity reaches 23h ("your account will be
  deleted in 1 hour; make any API request to keep it").
- **Deletion** at 24h: hard delete of the user and all owned records
  (api keys, posts, payments, grants) via FK cascades.
- Implemented as a scheduled command (every 15 min), idempotent, with a
  `deletion_warned_at` flag so the warning is sent once.

### 3.6 Support chatbot

- Floating widget on the site (public — also helps anonymous visitors).
- Static FAQ backend: `FaqService` keyword-matches the user message against the
  FAQ entries (registration, payments, API usage) and returns the best answer.
  (The original Gemini LLM plan was dropped on 2026-12-08 — see the decisions log.)
- Stateless server-side: conversation history is kept client-side per session,
  nothing stored in the DB.
- Endpoint: `POST /chat/message` → `{ "reply": "..." }`.

### 3.7 Emails & WhatsApp notifications

Queued Laravel notifications (database queue in dev, Mailpit for local preview),
delivered by email and — when the user has a WhatsApp phone on their profile —
by WhatsApp as well:

| Event | When |
|---|---|
| Welcome | On registration (password or first Google sign-in) |
| API key created | On key creation / regeneration |
| Payment received | On successful card or crypto payment |
| Deletion warning | At 23h of inactivity (free / expired-paid users) |

**WhatsApp details**

- Optional `whatsapp_phone` field at registration and in profile settings,
  stored normalized as international digits (E.164 without `+`).
- Delivery goes through [Green API](https://green-api.com) (custom notification
  channel `WhatsAppChannel` → `GreenApiGateway`). Without Green API credentials
  configured, notifications stay email-only. Sent messages are also logged to
  `storage/logs/whatsapp.log`.

### 3.8 Documentation & Swagger

- **`/docs`** — static Blade documentation: getting started, registration, API key
  usage, endpoint reference with curl examples, rate limits, pricing, the 24h
  cleanup policy, error contract.
- **`/docs/api`** — Swagger UI via `darkaonline/l5-swagger`, OpenAPI 3.0
  annotations on the API routes. JSON spec also served.

### 3.9 Theming

- The app ships with a **dark theme (default)** and a **light theme**.
- Every app page (public pages, auth screens, dashboard, profile, payments,
  docs, chat widget) must render correctly in both themes with adequate
  contrast. The Swagger UI page is a third-party embed and keeps its own
  theming.
- A toggle in the navigation switches themes. The choice is stored per-browser
  in `localStorage` — no server-side storage, no account setting, works for
  anonymous visitors too.
- Pages are server-rendered dark by default (`dark` class on `<html>`), so the
  app is dark even with JavaScript disabled and there is no flash of the wrong
  theme; a small inline script in `<head>` removes the class when the stored
  choice is light.
- Implementation: Tailwind CSS `darkMode: 'class'` strategy — `dark:` variants
  keyed off the `dark` class on `<html>`.

## 4. Data Model

```
users
  id, login (unique), email (unique), password (nullable — Google users),
  google_id (nullable, unique), whatsapp_phone (nullable — normalized
  international digits), last_api_request_at (nullable),
  deletion_warned_at (nullable), created_at, updated_at

api_keys
  id, user_id FK (cascade), key_hash (unique), created_at, updated_at
  — one active row per user; regenerate = rotate the row

user_posts
  id, user_id FK (cascade), seed_id (nullable, 1–30 for the snapshot),
  title, body (text), tags (json), reactions (json, nullable — dummyjson's
  {"likes": n, "dislikes": n} object; empty object for user-added posts),
  views (unsignedInt, 0), post_user_id (unsignedInt, 1 — dummyjson's "userId"),
  created_at, updated_at

plans (config, not a table) — monthly / yearly: price, duration_days

access_grants
  id, user_id FK (cascade), plan (monthly|yearly), starts_at, expires_at,
  payment_id FK (nullable), created_at

payments
  id, user_id FK (cascade), provider (stripe|onchain), method (card|crypto),
  plan (monthly|yearly), amount (decimal), currency (USD), status
  (pending|paid|failed|expired), provider_ref (nullable), created_at, updated_at

onchain_transfers
  id, payment_id FK (cascade), txid, currency, network, amount,
  unique (txid, currency, network), created_at — each detected transfer is
  credited to exactly one payment
```

## 5. Rate Limiting

- Laravel rate limiter keyed **per API key** (`api-key:{id}`), not per IP.
- Limit resolved dynamically: 5/min if the user has no active grant, 20/min if
  they do. Config: `config/api.php`.
- Exceeded → `429` + `Retry-After` (see error contract).

## 6. Security

- API keys stored hashed, plaintext shown once (HTTPS only).
- Stripe webhooks verified via signature (SDK); on-chain crypto transfers verified
  against public RPC data (amount, coin, wallet address, time window; each transfer
  credits exactly one payment).
- Google OAuth via Socialite state/CSRF protection.
- Validation on all API inputs; posts queries scoped to the authenticated user
  (no cross-tenant access).
- Rate limiting doubles as brute-force protection on the API.

## 7. Tech Stack

| Area | Choice |
|---|---|
| Framework | Laravel 13 (PHP ^8.3, SQLite dev / MySQL or Postgres prod) |
| Auth UI | Official auth scaffolding (Blade starter kit) + custom `login` field |
| Google OAuth | laravel/socialite |
| Frontend | Blade + Tailwind CSS (dark mode via `class` strategy) + Vite |
| Card payments | Stripe Checkout via stripe-php (or Cashier single charges — decided at implementation) |
| Crypto | Self-custody on-chain detection (Solana/Arbitrum JSON-RPC, no processor) |
| Chatbot | Static keyword-matched FAQ (`FaqService`) |
| Swagger | darkaonline/l5-swagger |
| Emails | Notifications + queue (database driver in dev, Mailpit preview; dev delivers through the Resend HTTP API) |
| WhatsApp | Custom notification channel + Green API gateway (unofficial WhatsApp Web bridge; env-gated) |
| Cleanup | Scheduler + `users:purge-inactive` command (every 15 min) |

## 8. Testing Strategy (Pest, feature tests)

- Registration (password + Google), login, password reset.
- API key creation: hashing, plaintext shown once, seeding of posts 1–30
  (and snapshot fallback when dummyjson is down).
- Posts API: auth (401), list pagination, single post + 404, add post
  (validation, id continuation, isolation between users).
- Rate limits: 429 for free (5/min) and paid (20/min) with `Retry-After`.
- Payments: Stripe webhook (fake signed events) grants the period; on-chain crypto
  detection (faked RPC responses) same; failed/expired payments grant nothing;
  grant extension logic.
- Cleanup command with time travel: warning at 23h sent once, hard delete at 24h,
  paid users exempt, expired-paid users deleted.
- Chatbot: keyword-matched FAQ answers.
- Emails asserted with `Mail::fake()` / `Notification::fake()`.
- WhatsApp: channel routing (enabled/disabled, user has/has no phone), Green API
  request payloads via `Http::fake()`, error handling, and phone validation +
  normalization at registration and in profile settings.
- Theming: every layout renders dark by default (`dark` class on `<html>`) and
  exposes the theme toggle + inline theme script.

## 9. Deployment

- **Live demo: https://post-api-provider-production-mwtgfg.laravel.cloud**
  (Laravel Cloud, Starter plan, `us-east-1`; deployed 2026-12-09).
- MySQL database; sessions, cache, and queue on the `database` driver; scheduler
  toggle on (on-chain sweep every minute, purge every 15 min); queued jobs
  processed by a `queue:work` background process on the App cluster.
- **Transactional emails are disabled on the live demo** (no verified Resend
  sending domain — see the decisions log). Accepted as a demo limitation.
  WhatsApp delivery is likewise disabled unless Green API credentials are
  configured on the environment.
- Production requires: real Stripe test→live keys (blocked until the maintainer has
  an entity that passes KYC), on-chain wallet addresses (`ONCHAIN_*_ADDRESS`),
  a mail provider (SMTP) if email is re-enabled, cache/queue backends (Redis
  recommended for rate limiting).
- Demo-first posture: everything ships configured for sandbox/test mode.

## 10. Decisions Log

| Decision | Choice | Reason |
|---|---|---|
| Billing model | One-time payments granting 30/365 days | No recurring complexity; user preference |
| Card processor | Stripe (test mode) | Card networks require a processor; Stripe test mode = free fake-card payments, $0.50 charges OK |
| Prices | $1.00 / $5.00, configurable | Demo amounts; $1.00 clears Stripe's per-currency minimums after conversion (EUR €0.50 ≈ $0.54, CHF 0.50 ≈ $0.60) |
| Crypto gateway | Self-custody on-chain detection (2026-12-08; after NOWPayments and Cryptomus were dropped over KYC) | No processor, no KYC, no fees; funds land in the store's own wallet; demo-grade matching (fixed prices, 24 h window) |
| Inactivity | API requests only reset the 24h timer; free + expired-paid users affected; paid users with active grant exempt | User decision |
| Warning timing | Email at 23h inactivity, delete at 24h | User decision |
| Chatbot | Static keyword-matched FAQ only (Gemini LLM removed 2026-12-08) | Gemini was unreachable from the dev network (~7/8 requests timed out without a VPN) and the z.ai alternative had no free tier; the FAQ needs no API key and always works |
| Key policy | One active key per user, regenerable | Simplicity |
| Post seeding | dummyjson posts 1–30 snapshot at first key creation; added posts continue ids from 31 | Per spec; offline-safe via bundled fallback |
| Theming | Dark theme as default + light theme; Tailwind class strategy; choice kept in localStorage | User request (dark default); localStorage keeps it per-browser with no server state |
| Mail provider | Resend over SMTP in production; dev keeps Mailpit and additionally sends through the Resend HTTP API (SMTP egress is blocked on the dev network) | Simple transports (no extra package); generous free tier; API path lets demo emails reach the owner's inbox from dev |
| WhatsApp provider | Green API (2026-12-09) — unofficial WhatsApp Web bridge linked to the store owner's phone; the four transactional notifications also go to WhatsApp when the user has a WhatsApp phone on their profile | Meta's official endpoints are unreachable from the dev network and Meta business verification is not available for this project right now, while `api.green-api.com` is reachable and its free developer plan needs no verification; the notification channel is provider-agnostic (`WhatsAppChannel` → `GreenApiGateway`) so the official Cloud API (or a BSP) can replace the gateway for production volumes |
| Sending domain | None — the postapi.help purchase was cancelled (2026-12-09) and the live demo ships with transactional emails disabled | No verified domain means the Resend dev sender can only reach the account owner's inbox; a demo without mail was accepted over buying a domain |

## 11. Open Items

1. Fiat acquiring: Stripe stays test-mode until a live account can be onboarded
   (merchant KYC is currently unavailable). On-chain crypto is the production
   payment path for now.
2. Production values for plans/prices (whenever the demo goes live).
3. Email: decide whether/when to verify any sending domain in Resend (postapi.help
   was cancelled 2026-12-09) and re-enable the queued notifications on the live
   demo.
4. WhatsApp production path: Green API is unofficial and demo-grade. If WhatsApp
   becomes a production channel (e.g. real customer messaging), replace
   `GreenApiGateway` with the official Meta Cloud API (directly or via a BSP)
   once Meta business verification is available; message templates will be
   required for business-initiated sends.
5. App name, branding.
6. Optional: also email on final account deletion (spec currently emails the warning only).

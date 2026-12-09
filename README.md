# Post API Provider

A Laravel application that provides a **private, dummyjson-compatible posts API** to developers. Every user gets their own instance of the posts dataset (30 posts snapshotted from dummyjson at API key creation), accessed with a personal API key.

## Live demo

**https://post-api-provider-production-mwtgfg.laravel.cloud** — running on Laravel Cloud. Transactional emails are disabled on the live demo (see [SPEC.md](SPEC.md) decisions log).

## Features

- **Posts API** — `GET /api/posts`, `GET /api/posts/{id}`, `POST /api/posts/add` with response shapes that mirror [dummyjson](https://dummyjson.com/docs/posts) exactly.
- **Auth** — registration with login + email + password, or Google sign-in (Laravel Socialite).
- **API keys** — one active key per user (`pk_live_...`), hashed at rest, plaintext shown once.
- **Tiers** — free: 5 requests/min; paid: 20 requests/min, bought with one-time payments (Stripe Checkout in test mode, or self-custody USDC/USDT on Solana/Arbitrum).
- **Inactivity cleanup** — free (or expired-paid) accounts are hard-deleted after 24h without API requests, with a warning email at 23h.
- **Docs** — static documentation page (`/docs`) and Swagger UI (`/docs/api`) via l5-swagger.
- **Support chatbot** — site widget answering from a static keyword-matched FAQ.
- **Emails** — queued notifications: welcome, API key created, payment received, deletion warning.
- **Theming** — dark by default, with a light-mode toggle kept in `localStorage`.

## Quickstart

Requirements: PHP ^8.3, Composer, Bun.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
bun install
bun run build
composer run dev
```

`composer run dev` runs the dev server, queue worker, Vite, and (if installed) Mailpit via Laravel's dev commands.

## Testing

```bash
php artisan test
```

The Pest feature suite covers auth, API keys, the posts API, rate limiting, payments (Stripe + on-chain), the inactivity purge, the chat widget, emails, and theming.

## Documentation

- **[SPEC.md](SPEC.md)** — product specification, data model, and decisions log.
- **`/docs`** — user-facing API documentation (in-app).
- **`/docs/api`** — interactive Swagger (OpenAPI 3.0) UI (in-app).
- **DEVELOPMENT.md** — maintainer dev guide (local-only, not committed).

## Tech stack

Laravel 13 · Blade + Tailwind CSS (dark-mode class strategy) + Alpine.js + Vite · SQLite (dev) / MySQL or Postgres (prod) · Stripe PHP · laravel/socialite · darkaonline/l5-swagger

## License

MIT.

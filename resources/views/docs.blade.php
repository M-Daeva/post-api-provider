@extends('layouts.marketing')

@section('title', 'Documentation — Posts API')

@section('content')
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
        <h1 class="text-4xl font-bold tracking-tight text-gray-900 dark:text-white">Documentation</h1>
        <p class="mt-4 text-lg text-gray-600 dark:text-gray-400">
            Everything you need to integrate the Posts API. For a machine-readable reference see the
            <a href="{{ route('l5-swagger.default.api') }}" class="font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400 dark:hover:text-indigo-300">API reference (Swagger)</a>.
        </p>

        <section class="mt-12">
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">1. Registration &amp; API key</h2>
            <p class="mt-3 text-gray-700 leading-7 dark:text-gray-300">
                Register with a login, email and password — or use your Google account. After signing in,
                open the dashboard and click <strong>Create API key</strong>. Your private posts list
                (the first 30 posts of the dataset) is seeded into your account at that moment.
            </p>
            <p class="mt-3 text-gray-700 leading-7 dark:text-gray-300">
                The key is shown <strong>once</strong>. Authenticate every request by sending it in the
                <code class="rounded bg-gray-100 px-1.5 py-0.5 text-sm dark:bg-gray-700">X-API-Key</code> header:
            </p>
            <pre class="mt-4 rounded-lg bg-gray-900 p-4 text-sm text-gray-100 overflow-x-auto dark:bg-gray-800"><code>curl -H "X-API-Key: pk_your_key" \
  https://{{ request()->getHost() }}/api/posts</code></pre>
            <p class="mt-3 text-gray-700 leading-7 dark:text-gray-300">
                Treat the key like a password. You can regenerate it from the dashboard at any time —
                the old key stops working immediately.
            </p>
        </section>

        <section class="mt-12">
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">2. Endpoints</h2>

            <h3 class="mt-6 text-lg font-semibold text-gray-900 dark:text-white">GET /api/posts</h3>
            <p class="mt-2 text-gray-700 dark:text-gray-300">Lists the posts of your private instance.</p>
            <table class="mt-4 w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-gray-700 dark:text-gray-400">
                        <th class="pb-2 font-medium">Parameter</th>
                        <th class="pb-2 font-medium">Type</th>
                        <th class="pb-2 font-medium">Default</th>
                        <th class="pb-2 font-medium">Description</th>
                    </tr>
                </thead>
                <tbody class="text-gray-700 dark:text-gray-300">
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <td class="py-2"><code>limit</code></td>
                        <td class="py-2">integer</td>
                        <td class="py-2">30</td>
                        <td class="py-2">Number of posts to return (1–100)</td>
                    </tr>
                    <tr>
                        <td class="py-2"><code>skip</code></td>
                        <td class="py-2">integer</td>
                        <td class="py-2">0</td>
                        <td class="py-2">Number of posts to skip</td>
                    </tr>
                </tbody>
            </table>
            <p class="mt-4 text-gray-700 dark:text-gray-300">Example response:</p>
            <pre class="mt-3 rounded-lg bg-gray-900 p-4 text-sm text-gray-100 overflow-x-auto dark:bg-gray-800"><code>{
  "posts": [
    {
      "id": 1,
      "title": "His mother had always taught him",
      "body": "...",
      "tags": ["history", "american", "crime"],
      "reactions": { "likes": 192, "dislikes": 25 },
      "views": 305,
      "userId": 121
    }
  ],
  "total": 30,
  "skip": 0,
  "limit": 30
}</code></pre>

            <h3 class="mt-10 text-lg font-semibold text-gray-900 dark:text-white">GET /api/posts/{id}</h3>
            <p class="mt-2 text-gray-700 dark:text-gray-300">Returns a single post from your instance. Unknown ids return
                <code class="rounded bg-gray-100 px-1.5 py-0.5 text-sm dark:bg-gray-700">404</code> with
                <code class="rounded bg-gray-100 px-1.5 py-0.5 text-sm dark:bg-gray-700">{"message": "Post with id 'X' not found"}</code>.</p>

            <h3 class="mt-10 text-lg font-semibold text-gray-900 dark:text-white">POST /api/posts/add</h3>
            <p class="mt-2 text-gray-700 dark:text-gray-300">Adds a post to your private instance. Only <code>title</code> is required;
                <code>body</code>, <code>tags</code> and <code>userId</code> are optional. The id continues from your
                highest existing post (31 for a fresh instance).</p>
            <pre class="mt-3 rounded-lg bg-gray-900 p-4 text-sm text-gray-100 overflow-x-auto dark:bg-gray-800"><code>curl -X POST -H "X-API-Key: pk_your_key" \
  -H "Content-Type: application/json" \
  -d '{"title": "Hello world", "body": "My first post", "tags": ["demo"]}' \
  https://{{ request()->getHost() }}/api/posts/add</code></pre>
        </section>

        <section class="mt-12">
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">3. Errors</h2>
            <table class="mt-4 w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-gray-700 dark:text-gray-400">
                        <th class="pb-2 font-medium">Status</th>
                        <th class="pb-2 font-medium">Meaning</th>
                    </tr>
                </thead>
                <tbody class="text-gray-700 dark:text-gray-300">
                    <tr class="border-b border-gray-100 dark:border-gray-800"><td class="py-2"><code>401</code></td><td class="py-2">Missing or invalid API key</td></tr>
                    <tr class="border-b border-gray-100 dark:border-gray-800"><td class="py-2"><code>429</code></td><td class="py-2">Rate limit exceeded (see <code>Retry-After</code> header)</td></tr>
                    <tr class="border-b border-gray-100 dark:border-gray-800"><td class="py-2"><code>404</code></td><td class="py-2">Post not found</td></tr>
                    <tr><td class="py-2"><code>400</code></td><td class="py-2">Invalid request body or parameters</td></tr>
                </tbody>
            </table>
        </section>

        <section class="mt-12">
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">4. Rate limits</h2>
            <ul class="mt-3 list-disc ps-5 text-gray-700 leading-7 dark:text-gray-300">
                <li>Free keys: <strong>5 requests per minute</strong>.</li>
                <li>Keys with an active paid plan: <strong>20 requests per minute</strong>.</li>
                <li>Limits are per API key. Exceeding them returns <code>429</code> with a <code>Retry-After</code> header.</li>
            </ul>
        </section>

        <section class="mt-12">
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">5. Plans &amp; payments</h2>
            <p class="mt-3 text-gray-700 leading-7 dark:text-gray-300">
                Plans are bought with a <strong>one-time payment</strong> — there is no subscription and no
                automatic renewal. The <strong>Monthly</strong> plan costs ${{ number_format(config('plans.monthly.price'), 2) }}
                and lasts {{ config('plans.monthly.duration_days') }} days; the <strong>Yearly</strong> plan costs
                ${{ number_format(config('plans.yearly.price'), 2) }} and lasts {{ config('plans.yearly.duration_days') }} days.
                Buying a plan while one is active extends your paid period.
            </p>
            <p class="mt-3 text-gray-700 leading-7 dark:text-gray-300">
                Pay by Visa/Mastercard (Stripe Checkout) or with crypto — USDC and USDT on the Solana
                and Arbitrum networks. This is a demo service: payments run in test/sandbox mode and
                no real money is charged.
            </p>
        </section>

        <section class="mt-12">
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">6. Account lifecycle</h2>
            <p class="mt-3 text-gray-700 leading-7 dark:text-gray-300">
                Accounts that make no API requests for <strong>24 hours</strong> are automatically deleted,
                together with their key and posts. A warning email is sent 1 hour before deletion — any API
                request resets the timer. Accounts with an <strong>active</strong> paid plan are exempt;
                once the paid period expires, the standard inactivity rules apply.
            </p>
        </section>

        <section class="mt-12 rounded-xl bg-indigo-50 p-6 ring-1 ring-indigo-200 dark:bg-indigo-500/10 dark:ring-indigo-500/40">
            <h2 class="text-lg font-semibold text-indigo-900 dark:text-indigo-200">Questions?</h2>
            <p class="mt-2 text-sm text-indigo-800 dark:text-indigo-300">
                Ask the support chat (bottom-right corner) about registration, payments or API usage.
            </p>
        </section>
    </div>
@endsection

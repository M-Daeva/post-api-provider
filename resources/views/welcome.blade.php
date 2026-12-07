@extends('layouts.marketing')

@section('title', 'Posts API — your private posts API')

@section('content')
    <section class="bg-white dark:bg-gray-900">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-20 text-center">
            <h1 class="text-4xl sm:text-5xl font-bold tracking-tight text-gray-900 dark:text-white">
                A posts API for your next project
            </h1>
            <p class="mt-6 text-lg leading-8 text-gray-600 max-w-2xl mx-auto dark:text-gray-400">
                Register in seconds, get a private API key and receive your own instance of the
                posts dataset. Free tier with 5 requests per minute, paid tier with 20.
            </p>
            <div class="mt-8 flex justify-center gap-4">
                <a href="{{ route('register') }}" class="rounded-md bg-indigo-600 px-6 py-3 text-base font-semibold text-white shadow-sm hover:bg-indigo-500">
                    Get your API key
                </a>
                <a href="{{ route('docs') }}" class="rounded-md bg-white px-6 py-3 text-base font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-100 dark:ring-gray-600 dark:hover:bg-gray-700">
                    Read the docs
                </a>
            </div>
            <div class="mt-12 max-w-xl mx-auto rounded-lg bg-gray-900 p-4 text-left dark:bg-gray-800">
                <pre class="text-sm text-gray-100 overflow-x-auto"><code>curl -H "X-API-Key: pk_your_key" \
  https://{{ request()->getHost() }}/api/posts?limit=5</code></pre>
            </div>
        </div>
    </section>

    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Your own posts instance</h3>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Every API key gets a private copy of the posts dataset (30 posts), stored separately in the database. Your changes never affect other users.</p>
            </div>
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Familiar endpoints</h3>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">GET /posts, GET /posts/{id} and POST /posts/add with the same response shapes you already know. Swap providers without touching your client code.</p>
            </div>
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Fair rate limits</h3>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Free keys get 5 requests per minute. A one-time payment unlocks 20 requests per minute — pay by Visa/Mastercard or crypto (USDC/USDT on Solana or Arbitrum).</p>
            </div>
        </div>
    </section>

    <section class="bg-white border-y border-gray-200 dark:bg-gray-900 dark:border-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 text-center">
            <h2 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-white">Simple, one-time pricing</h2>
            <p class="mt-4 text-gray-600 dark:text-gray-400">No recurring subscriptions. Pay once, enjoy the paid tier for the whole period.</p>
            <div class="mt-10 grid grid-cols-1 sm:grid-cols-2 gap-6 max-w-3xl mx-auto">
                <div class="rounded-xl bg-gray-50 p-8 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                    <p class="text-sm font-semibold text-indigo-600 dark:text-indigo-400">Monthly</p>
                    <p class="mt-4 text-4xl font-bold text-gray-900 dark:text-white">${{ number_format(config('plans.monthly.price'), 2) }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">30 days · 20 requests/min</p>
                </div>
                <div class="rounded-xl bg-gray-50 p-8 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                    <p class="text-sm font-semibold text-indigo-600 dark:text-indigo-400">Yearly</p>
                    <p class="mt-4 text-4xl font-bold text-gray-900 dark:text-white">${{ number_format(config('plans.yearly.price'), 2) }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">365 days · 20 requests/min</p>
                </div>
            </div>
            <a href="{{ route('pricing') }}" class="mt-8 inline-block rounded-md bg-indigo-600 px-6 py-3 text-base font-semibold text-white shadow-sm hover:bg-indigo-500">
                See plans
            </a>
        </div>
    </section>
@endsection

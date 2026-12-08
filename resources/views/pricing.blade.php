@extends('layouts.marketing')

@section('title', 'Pricing — Posts API')

@section('content')
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
        <div class="text-center">
            <h1 class="text-4xl font-bold tracking-tight text-gray-900 dark:text-white">Pricing</h1>
            <p class="mt-4 text-lg text-gray-600 dark:text-gray-400">
                One-time payments — no subscriptions, no automatic renewal.
                Demo prices run in test/sandbox mode.
            </p>
        </div>

        @if ($errors->any())
            <div class="mt-8 rounded-md bg-red-50 p-4 ring-1 ring-red-200 dark:bg-red-500/10 dark:ring-red-500/40">
                <ul class="list-disc ps-5 text-sm text-red-700 space-y-1 dark:text-red-300">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="mt-12 grid grid-cols-1 md:grid-cols-2 gap-8">
            @foreach ($plans as $plan)
                <div class="rounded-xl bg-white p-8 shadow-sm ring-1 ring-gray-200 flex flex-col dark:bg-gray-900 dark:ring-gray-800">
                    <p class="text-sm font-semibold text-indigo-600 dark:text-indigo-400">{{ $plan->label() }}</p>
                    <p class="mt-4 text-4xl font-bold text-gray-900 dark:text-white">${{ number_format($plan->price(), 2) }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">{{ $plan->durationDays() }} days of the paid tier</p>

                    <ul class="mt-6 space-y-3 text-sm text-gray-700 dark:text-gray-300">
                        <li class="flex items-center gap-2">✓ 20 requests per minute</li>
                        <li class="flex items-center gap-2">✓ Exempt from the 24h inactivity deletion</li>
                        <li class="flex items-center gap-2">✓ Full posts API access</li>
                        <li class="flex items-center gap-2">✓ One-time payment</li>
                    </ul>

                    @if (auth()->user()?->activeGrant()?->plan === $plan)
                        <div class="mt-8 rounded-md bg-green-50 p-4 text-center text-sm font-medium text-green-700 ring-1 ring-green-200 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/40">
                            Active until {{ auth()->user()->activeGrant()->expires_at->format('Y-m-d') }}.
                            Paying again extends it by {{ $plan->durationDays() }} more days.
                        </div>
                    @endif

                    <div class="mt-8 space-y-3">
                        <form method="POST" action="{{ route('payments.card', ['plan' => $plan->value]) }}">
                            @csrf
                            <button type="submit" class="w-full rounded-md bg-indigo-600 px-4 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                                Pay by card
                            </button>
                        </form>

                        <a href="{{ route('checkout.crypto', ['plan' => $plan->value]) }}" class="block w-full rounded-md bg-white px-4 py-3 text-center text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-100 dark:ring-gray-600 dark:hover:bg-gray-700">
                            Pay with crypto
                        </a>

                        @if (! config('services.stripe.secret'))
                            <p class="text-xs text-amber-600 dark:text-amber-400">Card payments not configured yet (STRIPE_KEY / STRIPE_SECRET).</p>
                        @endif
                        @if (! collect(config('services.onchain.pay_currencies'))->contains(fn ($option) => filled($option['address'] ?? null)))
                            <p class="text-xs text-amber-600 dark:text-amber-400">Crypto payments not configured yet (ONCHAIN_*_ADDRESS).</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <p class="mt-10 text-center text-sm text-gray-500 dark:text-gray-400">
            Visa, Mastercard and other cards are processed through Stripe Checkout (test mode).
            Crypto payments accept USDC and USDT on Solana and Arbitrum.
        </p>
    </div>
@endsection

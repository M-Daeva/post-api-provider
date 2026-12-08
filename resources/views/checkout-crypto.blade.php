@extends('layouts.marketing')

@section('title', 'Crypto checkout — Posts API')

@section('content')
    <div class="max-w-lg mx-auto px-4 sm:px-6 lg:px-8 py-16">
        <div class="rounded-xl bg-white p-8 shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-800">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Crypto checkout</h1>
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
                {{ $plan->label() }} plan · ${{ number_format($plan->price(), 2) }} · {{ $plan->durationDays() }} days
            </p>

            @if ($errors->any())
                <div class="mt-4 rounded-md bg-red-50 p-4 ring-1 ring-red-200 dark:bg-red-500/10 dark:ring-red-500/40">
                    <ul class="list-disc ps-5 text-sm text-red-700 space-y-1 dark:text-red-300">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('payments.crypto', ['plan' => $plan->value]) }}" class="mt-6 space-y-4">
                @csrf

                <fieldset>
                    <legend class="text-sm font-medium text-gray-900 dark:text-gray-100">Choose network</legend>
                    <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach ($payCurrencies as $code => $option)
                            <label class="flex items-center gap-3 rounded-md border border-gray-300 p-3 text-sm hover:bg-gray-50 cursor-pointer dark:border-gray-700 dark:hover:bg-gray-800">
                                <input type="radio" name="pay_currency" value="{{ $code }}" class="h-4 w-4 border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600" @checked($loop->first)>
                                {{ $option['label'] }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <button type="submit" class="w-full rounded-md bg-indigo-600 px-4 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                    Create payment invoice
                </button>

                <a href="{{ route('pricing') }}" class="block w-full text-center text-sm text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white">
                    Cancel
                </a>
            </form>

            <p class="mt-6 text-xs text-gray-500 dark:text-gray-400">
                You will be shown a deposit address — send the exact amount from your own wallet and
                access is granted automatically once the transfer is detected on-chain.
            </p>
        </div>
    </div>
@endsection

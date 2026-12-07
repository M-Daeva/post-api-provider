<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight dark:text-gray-100">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('status'))
                <div class="rounded-md bg-green-50 p-4 text-sm font-medium text-green-700 ring-1 ring-green-200 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/40">
                    {{ session('status') }}
                </div>
            @endif

            {{-- API key --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-900 dark:ring-1 dark:ring-gray-800">
                <div class="p-6">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Your API key') }}</h3>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                Authenticate API requests with the <code class="rounded bg-gray-100 px-1 py-0.5 text-xs dark:bg-gray-700">X-API-Key</code> header.
                            </p>
                        </div>

                        <form method="POST" action="{{ route('dashboard.api-key') }}">
                            @csrf
                            <x-primary-button>
                                {{ $apiKey ? __('Regenerate key') : __('Create API key') }}
                            </x-primary-button>
                        </form>
                    </div>

                    @if ($plainApiKey)
                        <div class="mt-4 rounded-md bg-amber-50 p-4 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:ring-amber-500/40">
                            <p class="text-sm font-medium text-amber-800 dark:text-amber-300">
                                This is your API key — it is shown <strong>only once</strong>. Copy it now and store it somewhere safe.
                            </p>
                            <div class="mt-3 flex items-center gap-2">
                                <code id="api-key" class="flex-1 break-all rounded bg-gray-900 p-3 text-sm text-gray-100 dark:bg-gray-800">{{ $plainApiKey }}</code>
                                <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('api-key').textContent)" class="rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-100 dark:ring-gray-600 dark:hover:bg-gray-700">
                                    Copy
                                </button>
                            </div>
                        </div>
                    @elseif ($apiKey)
                        <div class="mt-4 rounded-md bg-gray-50 p-4 text-sm text-gray-600 ring-1 ring-gray-200 dark:bg-gray-800 dark:text-gray-400 dark:ring-gray-700">
                            Your key is stored securely (only a hash is kept). Regenerate it if it has been lost or exposed —
                            the old key stops working immediately.
                        </div>
                    @else
                        <div class="mt-4 rounded-md bg-gray-50 p-4 text-sm text-gray-600 ring-1 ring-gray-200 dark:bg-gray-800 dark:text-gray-400 dark:ring-gray-700">
                            No key yet. Creating one also seeds your private posts list (30 posts).
                        </div>
                    @endif
                </div>
            </div>

            {{-- Stats --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-900 dark:ring-1 dark:ring-gray-800">
                    <div class="p-6">
                        <h3 class="text-sm font-medium text-gray-500 dark:text-gray-400">Plan status</h3>
                        @if ($activeGrant)
                            <p class="mt-2 text-2xl font-bold text-gray-900 dark:text-white">{{ $activeGrant->plan->label() }} plan</p>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Active until {{ $activeGrant->expires_at->format('Y-m-d H:i') }} (UTC)</p>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Rate limit: 20 requests/min</p>
                        @else
                            <p class="mt-2 text-2xl font-bold text-gray-900 dark:text-white">Free</p>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Rate limit: 5 requests/min</p>
                            <a href="{{ route('pricing') }}" class="mt-3 inline-block text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400 dark:hover:text-indigo-300">Upgrade →</a>
                        @endif
                    </div>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-900 dark:ring-1 dark:ring-gray-800">
                    <div class="p-6">
                        <h3 class="text-sm font-medium text-gray-500 dark:text-gray-400">Posts in your instance</h3>
                        <p class="mt-2 text-2xl font-bold text-gray-900 dark:text-white">{{ $postsCount }}</p>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Stored separately per user</p>
                    </div>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-900 dark:ring-1 dark:ring-gray-800">
                    <div class="p-6">
                        <h3 class="text-sm font-medium text-gray-500 dark:text-gray-400">Account lifecycle</h3>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
                            Free accounts with no API requests for 24 hours are deleted automatically
                            (warning email 1 hour before). Paid plans are exempt while active.
                        </p>
                    </div>
                </div>
            </div>

            {{-- Payments --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-900 dark:ring-1 dark:ring-gray-800">
                <div class="p-6">
                    <div class="flex items-center justify-between gap-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Payments') }}</h3>
                        <a href="{{ route('pricing') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400 dark:hover:text-indigo-300">Buy a plan →</a>
                    </div>

                    @if ($payments->isEmpty())
                        <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">No payments yet.</p>
                    @else
                        <table class="mt-4 w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                    <th class="pb-2 font-medium">Plan</th>
                                    <th class="pb-2 font-medium">Method</th>
                                    <th class="pb-2 font-medium">Amount</th>
                                    <th class="pb-2 font-medium">Status</th>
                                    <th class="pb-2 font-medium">Date</th>
                                    <th class="pb-2 font-medium"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($payments as $payment)
                                    <tr class="border-b border-gray-100 last:border-0 dark:border-gray-800">
                                        <td class="py-3">{{ $payment->plan->label() }}</td>
                                        <td class="py-3">{{ ucfirst($payment->method->value) }}</td>
                                        <td class="py-3">${{ number_format((float) $payment->amount, 2) }}</td>
                                        <td class="py-3">{{ ucfirst($payment->status->value) }}</td>
                                        <td class="py-3 text-gray-500 dark:text-gray-400">{{ $payment->created_at->format('Y-m-d') }}</td>
                                        <td class="py-3">
                                            @if ($payment->status->value === 'pending')
                                                <a href="{{ route('payments.show', $payment) }}" class="font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400 dark:hover:text-indigo-300">Continue →</a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>

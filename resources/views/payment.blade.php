<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight dark:text-gray-100">
            {{ __('Payment') }} #{{ $payment->id }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-6 rounded-md bg-blue-50 p-4 text-sm font-medium text-blue-700 ring-1 ring-blue-200 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/40">
                    {{ session('status') }}
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-900 dark:ring-1 dark:ring-gray-800">
                <div class="p-6 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $payment->plan->label() }} plan · {{ $payment->method->value }}</p>
                            <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">${{ number_format((float) $payment->amount, 2) }}</p>
                        </div>

                        <span @class([
                            'rounded-full px-3 py-1 text-sm font-medium',
                            'bg-yellow-100 text-yellow-800 dark:bg-yellow-500/10 dark:text-yellow-300' => $payment->status->value === 'pending',
                            'bg-green-100 text-green-800 dark:bg-green-500/10 dark:text-green-300' => $payment->status->value === 'paid',
                            'bg-red-100 text-red-800 dark:bg-red-500/10 dark:text-red-300' => $payment->status->value === 'failed',
                            'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300' => $payment->status->value === 'expired',
                        ])>
                            {{ ucfirst($payment->status->value) }}
                        </span>
                    </div>

                    @if ($payment->status->value === 'pending')
                        @if ($payment->provider->value === 'onchain')
                            <div class="rounded-lg bg-gray-50 p-4 space-y-3 dark:bg-gray-800">
                                <p class="text-sm text-gray-700 dark:text-gray-300">
                                    Send exactly <span class="font-semibold">${{ number_format((float) $payment->amount, 2) }}</span>
                                    in {{ $payCurrencyLabel }} to the address below:
                                </p>

                                @if ($payment->provider_data['address'] ?? null)
                                    <div class="flex items-center gap-2">
                                        <code id="pay-address" class="flex-1 break-all rounded bg-gray-900 p-3 text-sm text-gray-100 dark:bg-gray-950">{{ $payment->provider_data['address'] }}</code>
                                        <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('pay-address').textContent)" class="rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:bg-gray-900 dark:text-gray-100 dark:ring-gray-600 dark:hover:bg-gray-700">
                                            Copy
                                        </button>
                                    </div>
                                @endif

                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Access is granted automatically once the transfer is detected (checks run every minute,
                                    and this page also polls every 5 seconds). Unpaid invoices expire after 24 hours.
                                </p>
                            </div>
                        @elseif ($payment->provider->value === 'stripe')
                            <div class="rounded-lg bg-gray-50 p-4 space-y-3 dark:bg-gray-800">
                                <p class="text-sm text-gray-700 dark:text-gray-300">Your card payment is waiting for confirmation.</p>
                                @if ($payment->provider_ref)
                                    <a href="https://checkout.stripe.com/c/pay/{{ $payment->provider_ref }}" class="inline-block rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                                        Open Stripe checkout
                                    </a>
                                @endif
                            </div>
                        @endif
                    @elseif ($payment->status->value === 'paid')
                        <div class="rounded-lg bg-green-50 p-4 text-sm font-medium text-green-700 ring-1 ring-green-200 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/40">
                            Payment complete — your paid plan is active. Enjoy 20 requests per minute!
                        </div>
                    @else
                        <div class="rounded-lg bg-red-50 p-4 text-sm text-red-700 ring-1 ring-red-200 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/40">
                            This payment was not completed. You can
                            <a href="{{ route('pricing') }}" class="font-medium underline">try again</a>.
                        </div>
                    @endif

                    <div class="flex items-center justify-between pt-4 border-t border-gray-200 text-sm dark:border-gray-700">
                        <a href="{{ route('dashboard') }}" class="font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400 dark:hover:text-indigo-300">← Back to dashboard</a>
                        <span class="text-gray-500 dark:text-gray-400">Created {{ $payment->created_at->format('Y-m-d H:i') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if ($payment->status->value === 'pending')
        <script>
            (function () {
                const check = async () => {
                    try {
                        const response = await fetch('{{ route('payments.status', $payment) }}', {
                            headers: { 'Accept': 'application/json' },
                        });
                        const data = await response.json();

                        if (data.paid) {
                            window.location.href = '{{ route('dashboard') }}';
                            return;
                        }
                    } catch (e) {
                        // transient failure — retry on the next tick
                    }

                    setTimeout(check, 5000);
                };

                setTimeout(check, 5000);
            })();
        </script>
    @endif
</x-app-layout>

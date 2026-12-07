<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SupportChatController;
use App\Http\Controllers\Webhook\NowPaymentsWebhookController;
use App\Http\Controllers\Webhook\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::get('/pricing', [PricingController::class, 'index'])->name('pricing');

Route::view('/docs', 'docs')->name('docs');

Route::post('/chat/message', [SupportChatController::class, 'message'])
    ->name('chat.message')
    ->middleware('throttle:10,1');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/api-key', [DashboardController::class, 'storeKey'])->name('dashboard.api-key');

    Route::get('/checkout/{plan}/crypto', [PaymentController::class, 'createCrypto'])->name('checkout.crypto');
    Route::post('/payments/{plan}/card', [PaymentController::class, 'payByCard'])->name('payments.card');
    Route::post('/payments/{plan}/crypto', [PaymentController::class, 'payByCrypto'])->name('payments.crypto');
    Route::get('/payments/stripe/return/{payment}', [PaymentController::class, 'stripeReturn'])->name('payments.stripe.return');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    Route::get('/payments/{payment}/status', [PaymentController::class, 'status'])->name('payments.status');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::post('/webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');
Route::post('/webhooks/nowpayments', NowPaymentsWebhookController::class)->name('webhooks.nowpayments');

require __DIR__.'/auth.php';

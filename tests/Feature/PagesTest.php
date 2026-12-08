<?php

use App\Models\AccessGrant;
use App\Models\User;

test('marketing pages render', function (string $url) {
    $this->get($url)->assertOk();
})->with([
    '/',
    '/pricing',
    '/docs',
    '/docs/api',
]);

test('the pricing page keeps pay buttons visible while a plan is active', function () {
    $user = User::factory()->create();
    AccessGrant::factory()->create([
        'user_id' => $user->id,
        'plan' => 'monthly',
        'expires_at' => now()->addDays(10),
    ]);

    $this->actingAs($user)
        ->get(route('pricing'))
        ->assertOk()
        ->assertSee('Active until')
        ->assertSee('Pay by card')
        ->assertSee('Pay with crypto');
});

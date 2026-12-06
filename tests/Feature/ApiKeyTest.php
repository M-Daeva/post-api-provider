<?php

use App\Models\ApiKey;
use App\Models\User;
use App\Notifications\ApiKeyCreatedNotification;
use App\Services\ApiKeyService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

test('dashboard page can be rendered', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();
});

test('creating an api key stores only its hash and shows the plaintext once', function () {
    Http::preventStrayRequests();
    Notification::fake();

    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('dashboard.api-key'));

    $response->assertRedirect(route('dashboard'));
    $response->assertSessionHas('plain_api_key');

    $plainKey = session('plain_api_key');

    expect($plainKey)->toStartWith('pk_');

    $this->assertDatabaseHas('api_keys', [
        'user_id' => $user->id,
        'key_hash' => ApiKey::hash($plainKey),
    ]);

    Notification::assertSentTo($user, ApiKeyCreatedNotification::class);
});

test('creating an api key seeds 30 posts from the bundled snapshot', function () {
    Http::preventStrayRequests();

    $user = User::factory()->create();

    $this->actingAs($user)->post(route('dashboard.api-key'));

    expect($user->posts()->count())->toBe(30);
    expect($user->posts()->orderBy('id')->pluck('seed_id')->all())->toBe(range(1, 30));
});

test('regenerating the key replaces the previous one', function () {
    Http::preventStrayRequests();

    $user = User::factory()->create();

    $this->actingAs($user)->post(route('dashboard.api-key'));
    $firstKey = session('plain_api_key');

    $this->actingAs($user)->post(route('dashboard.api-key'));
    $secondKey = session('plain_api_key');

    expect($secondKey)->not->toBe($firstKey);
    expect(ApiKey::where('user_id', $user->id)->count())->toBe(1);
    expect(ApiKey::findByPlainKey($firstKey))->toBeNull();
    expect(ApiKey::findByPlainKey($secondKey))->not->toBeNull();
});

test('regenerating the key does not duplicate seeded posts', function () {
    Http::preventStrayRequests();

    $user = User::factory()->create();

    $this->actingAs($user)->post(route('dashboard.api-key'));
    $this->actingAs($user)->post(route('dashboard.api-key'));

    expect($user->posts()->count())->toBe(30);
});

test('an api key is resolved from the stored hash', function () {
    $user = User::factory()->create();

    $plainKey = app(ApiKeyService::class)->create($user);

    expect(ApiKey::findByPlainKey($plainKey))->not->toBeNull();
    expect(ApiKey::findByPlainKey('pk_unknown'))->toBeNull();
});

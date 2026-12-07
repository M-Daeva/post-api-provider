<?php

use App\Models\AccessGrant;
use App\Models\User;
use App\Services\ApiKeyService;
use Illuminate\Support\Facades\RateLimiter;

test('free keys receive a 429 after 5 requests per minute', function () {
    $user = User::factory()->create();
    $key = app(ApiKeyService::class)->create($user);
    RateLimiter::clear('api-key:'.$user->id);

    foreach (range(1, 5) as $i) {
        $this->getJson('/api/posts', ['X-API-Key' => $key])->assertOk();
    }

    $response = $this->getJson('/api/posts', ['X-API-Key' => $key]);

    $response->assertStatus(429)->assertJson(['message' => 'Too many requests']);
    $response->assertHeader('Retry-After');
});

test('keys with an active paid period receive a 429 after 20 requests per minute', function () {
    $user = User::factory()->has(AccessGrant::factory(), 'grants')->create();
    $key = app(ApiKeyService::class)->create($user);
    RateLimiter::clear('api-key:'.$user->id);

    foreach (range(1, 20) as $i) {
        $this->getJson('/api/posts', ['X-API-Key' => $key])->assertOk();
    }

    $this->getJson('/api/posts', ['X-API-Key' => $key])
        ->assertStatus(429)
        ->assertJson(['message' => 'Too many requests']);
});

test('keys with an expired paid period fall back to the free limit', function () {
    $user = User::factory()->has(AccessGrant::factory()->expired(), 'grants')->create();
    $key = app(ApiKeyService::class)->create($user);
    RateLimiter::clear('api-key:'.$user->id);

    foreach (range(1, 5) as $i) {
        $this->getJson('/api/posts', ['X-API-Key' => $key])->assertOk();
    }

    $this->getJson('/api/posts', ['X-API-Key' => $key])
        ->assertStatus(429)
        ->assertJson(['message' => 'Too many requests']);
});

test('the rate limit counts each key independently', function () {
    $firstUser = User::factory()->create();
    $firstKey = app(ApiKeyService::class)->create($firstUser);
    $secondUser = User::factory()->create();
    $secondKey = app(ApiKeyService::class)->create($secondUser);

    foreach (range(1, 5) as $i) {
        $this->getJson('/api/posts', ['X-API-Key' => $firstKey])->assertOk();
    }

    $this->getJson('/api/posts', ['X-API-Key' => $secondKey])->assertOk();
});

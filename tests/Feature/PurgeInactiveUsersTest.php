<?php

use App\Models\AccessGrant;
use App\Models\ApiKey;
use App\Models\User;
use App\Models\UserPost;
use App\Notifications\DeletionWarningNotification;
use App\Services\ApiKeyService;
use Illuminate\Support\Facades\Notification;

test('sends a warning email once when inactivity reaches 23 hours', function () {
    Notification::fake();
    $this->freezeTime();

    $user = User::factory()->create();
    $user->forceFill(['last_api_request_at' => now()->subHours(23)->subMinute()])->save();

    $this->artisan('users:purge-inactive')->assertSuccessful();

    Notification::assertSentTo($user, DeletionWarningNotification::class);
    expect($user->fresh()->deletion_warned_at)->not->toBeNull();
});

test('does not send the warning email twice', function () {
    $this->freezeTime();

    $user = User::factory()->create();
    $user->forceFill([
        'last_api_request_at' => now()->subHours(23)->subMinute(),
        'deletion_warned_at' => now()->subHours(1),
    ])->save();

    Notification::fake();

    $this->artisan('users:purge-inactive')->assertSuccessful();

    Notification::assertNotSentTo($user, DeletionWarningNotification::class);
});

test('deletes free users after 24 hours of inactivity along with their data', function () {
    $this->freezeTime();

    $user = User::factory()->create();
    $user->forceFill(['last_api_request_at' => now()->subHours(24)->subMinute()])->save();

    $post = UserPost::factory()->create(['user_id' => $user->id]);
    ApiKey::factory()->create(['user_id' => $user->id]);

    $this->artisan('users:purge-inactive')->assertSuccessful();

    expect(User::find($user->id))->toBeNull();
    $this->assertDatabaseMissing('user_posts', ['id' => $post->id]);
    $this->assertDatabaseMissing('api_keys', ['user_id' => $user->id]);
});

test('deletes users who registered more than 24 hours ago and never used the api', function () {
    $this->freezeTime();

    $user = User::factory()->create(['last_api_request_at' => null]);
    $user->forceFill(['created_at' => now()->subHours(25)])->save();

    $this->artisan('users:purge-inactive')->assertSuccessful();

    expect(User::find($user->id))->toBeNull();
});

test('does not delete users with an active paid period', function () {
    $this->freezeTime();

    $user = User::factory()->has(AccessGrant::factory(), 'grants')->create();
    $user->forceFill(['last_api_request_at' => now()->subDays(2)])->save();

    $this->artisan('users:purge-inactive')->assertSuccessful();

    expect(User::find($user->id))->not->toBeNull();
    expect($user->fresh()->deletion_warned_at)->toBeNull();
});

test('deletes users whose paid period has expired', function () {
    $this->freezeTime();

    $user = User::factory()->has(AccessGrant::factory()->expired(), 'grants')->create();
    $user->forceFill(['last_api_request_at' => now()->subDays(2)])->save();

    $this->artisan('users:purge-inactive')->assertSuccessful();

    expect(User::find($user->id))->toBeNull();
});

test('does not delete recently active users', function () {
    $this->freezeTime();

    $user = User::factory()->create(['last_api_request_at' => now()->subHour()]);

    $this->artisan('users:purge-inactive')->assertSuccessful();

    expect(User::find($user->id))->not->toBeNull();
});

test('an api request resets the inactivity timer', function () {
    $this->freezeTime();

    $user = User::factory()->create();
    $user->forceFill(['last_api_request_at' => now()->subHours(23)->subMinute()])->save();

    $key = app(ApiKeyService::class)->create($user);

    $this->getJson('/api/posts', ['X-API-Key' => $key])->assertOk();

    $this->travel(1)->hours();

    $this->artisan('users:purge-inactive')->assertSuccessful();

    expect(User::find($user->id))->not->toBeNull();
});

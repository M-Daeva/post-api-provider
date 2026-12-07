<?php

use App\Models\User;
use App\Models\UserPost;
use App\Services\ApiKeyService;
use App\Services\PostSnapshotService;
use Illuminate\Support\Facades\Http;

function apiKeyFor(User $user): string
{
    return app(ApiKeyService::class)->create($user);
}

test('posts api returns 401 without an api key', function () {
    $this->getJson('/api/posts')
        ->assertStatus(401)
        ->assertJson(['message' => 'Unauthorized']);
});

test('posts api returns 401 for an unknown api key', function () {
    $this->getJson('/api/posts', ['X-API-Key' => 'pk_unknown'])
        ->assertStatus(401)
        ->assertJson(['message' => 'Unauthorized']);
});

test('lists only the posts of the authenticated user', function () {
    $user = User::factory()->create();
    $key = apiKeyFor($user);
    UserPost::factory()->count(3)->create(['user_id' => $user->id]);

    $otherUser = User::factory()->create();
    UserPost::factory()->count(5)->create(['user_id' => $otherUser->id]);

    $response = $this->getJson('/api/posts', ['X-API-Key' => $key]);

    $response->assertOk()
        ->assertJsonCount(3, 'posts')
        ->assertJsonPath('total', 3)
        ->assertJsonPath('skip', 0)
        ->assertJsonPath('limit', 30)
        ->assertJsonStructure(['posts' => [['id', 'title', 'body', 'tags', 'reactions', 'views', 'userId']]]);
});

test('applies limit and skip to the post list', function () {
    $user = User::factory()->create();
    $key = apiKeyFor($user);
    UserPost::factory()->count(3)->create(['user_id' => $user->id]);

    $response = $this->getJson('/api/posts?limit=1&skip=2', ['X-API-Key' => $key]);

    $response->assertOk()
        ->assertJsonCount(1, 'posts')
        ->assertJsonPath('total', 3)
        ->assertJsonPath('skip', 2)
        ->assertJsonPath('limit', 1);
});

test('returns 400 for an invalid limit value', function () {
    $user = User::factory()->create();
    $key = apiKeyFor($user);

    $this->getJson('/api/posts?limit=abc', ['X-API-Key' => $key])
        ->assertStatus(400)
        ->assertJsonStructure(['message']);
});

test('returns a single post with the dummyjson shape', function () {
    $user = User::factory()->create();
    $key = apiKeyFor($user);
    $post = UserPost::factory()->create([
        'user_id' => $user->id,
        'seed_id' => 1,
        'post_user_id' => 2,
    ]);

    // A seeded post is addressed by its snapshot id, not the database key.
    $response = $this->getJson('/api/posts/1', ['X-API-Key' => $key]);

    $response->assertOk()
        ->assertJson([
            'id' => 1,
            'title' => $post->title,
            'userId' => 2,
        ])
        ->assertJsonStructure(['id', 'title', 'body', 'tags', 'reactions', 'views', 'userId']);
});

test('returns 404 for a missing post', function () {
    $user = User::factory()->create();
    $key = apiKeyFor($user);

    $this->getJson('/api/posts/999', ['X-API-Key' => $key])
        ->assertStatus(404)
        ->assertJson(['message' => "Post with id '999' not found"]);
});

test('post ids start at 1 for a fresh account even after accounts were deleted', function () {
    Http::preventStrayRequests();

    // Creating and deleting accounts burns database auto-increment ids;
    // the API must still number the new user's posts 1..30.
    foreach (range(1, 3) as $i) {
        $deleted = User::factory()->create();
        app(PostSnapshotService::class)->seedFor($deleted);
        $deleted->delete();
    }

    $user = User::factory()->create();
    app(PostSnapshotService::class)->seedFor($user);

    $response = $this->getJson('/api/posts', ['X-API-Key' => apiKeyFor($user)]);

    $response->assertOk()
        ->assertJsonPath('total', 30)
        ->assertJsonCount(30, 'posts');

    expect($response->json('posts.*.id'))->toBe(range(1, 30));

    $this->getJson('/api/posts/1', ['X-API-Key' => apiKeyFor($user)])
        ->assertOk()
        ->assertJsonPath('id', 1);
});

test('returns 404 for a post owned by another user', function () {
    $otherUser = User::factory()->create();
    $post = UserPost::factory()->create(['user_id' => $otherUser->id]);

    $user = User::factory()->create();
    $key = apiKeyFor($user);

    $this->getJson("/api/posts/{$post->id}", ['X-API-Key' => $key])
        ->assertStatus(404)
        ->assertJson(['message' => "Post with id '{$post->id}' not found"]);
});

test('adds a post with a continuing id and dummyjson defaults', function () {
    Http::preventStrayRequests();

    $user = User::factory()->create();
    app(PostSnapshotService::class)->seedFor($user);
    $key = apiKeyFor($user);

    $response = $this->postJson('/api/posts/add', [
        'title' => 'My new post',
        'body' => 'The body',
        'tags' => ['demo', 'test'],
        'userId' => 5,
    ], ['X-API-Key' => $key]);

    $response->assertOk()
        ->assertJson([
            'id' => 31,
            'title' => 'My new post',
            'body' => 'The body',
            'tags' => ['demo', 'test'],
            'views' => 0,
            'userId' => 5,
        ])
        ->assertJsonPath('reactions', []);

    $this->assertDatabaseHas('user_posts', [
        'user_id' => $user->id,
        'title' => 'My new post',
    ]);

    $this->getJson('/api/posts/31', ['X-API-Key' => $key])
        ->assertOk()
        ->assertJson(['id' => 31, 'title' => 'My new post']);
});

test('defaults userId to 1 when adding a post without one', function () {
    $user = User::factory()->create();
    $key = apiKeyFor($user);

    $response = $this->postJson('/api/posts/add', ['title' => 'Minimal post'], ['X-API-Key' => $key]);

    $response->assertOk()->assertJsonPath('userId', 1);
});

test('returns 400 when adding a post without a title', function () {
    $user = User::factory()->create();
    $key = apiKeyFor($user);

    $this->postJson('/api/posts/add', ['body' => 'No title'], ['X-API-Key' => $key])
        ->assertStatus(400)
        ->assertJsonStructure(['message']);
});

test('returns 400 when tags is not an array', function () {
    $user = User::factory()->create();
    $key = apiKeyFor($user);

    $this->postJson('/api/posts/add', ['title' => 'Post', 'tags' => 'not-an-array'], ['X-API-Key' => $key])
        ->assertStatus(400)
        ->assertJsonStructure(['message']);
});

test('recording api activity updates the last request timestamp', function () {
    $user = User::factory()->create(['last_api_request_at' => null]);
    $key = apiKeyFor($user);

    $this->getJson('/api/posts', ['X-API-Key' => $key])->assertOk();

    expect($user->fresh()->last_api_request_at)->not->toBeNull();
});

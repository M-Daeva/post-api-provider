<?php

use Illuminate\Support\Facades\Http;

test('chat answers from the static faq when gemini is not configured', function () {
    config(['services.gemini.api_key' => null]);

    $response = $this->postJson('/chat/message', [
        'message' => 'How do I register an account?',
    ]);

    $response->assertOk()->assertJsonStructure(['reply']);

    expect($response->json('reply'))->toContain('register');
});

test('chat uses gemini when it is configured', function () {
    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [
                ['content' => ['parts' => [['text' => 'Gemini says hello']]]],
            ],
        ], 200),
    ]);

    config(['services.gemini.api_key' => 'test-key']);

    $response = $this->postJson('/chat/message', [
        'message' => 'Hello!',
    ]);

    expect($response->json('reply'))->toBe('Gemini says hello');
});

test('chat falls back to the faq when gemini fails', function () {
    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response('', 500),
    ]);

    config(['services.gemini.api_key' => 'test-key']);

    $response = $this->postJson('/chat/message', [
        'message' => 'How do I register an account?',
    ]);

    $response->assertOk();

    expect($response->json('reply'))->toContain('register');
});

test('chat rejects an empty message', function () {
    $this->postJson('/chat/message', ['message' => ''])
        ->assertUnprocessable();
});

<?php

test('chat answers from the static faq', function () {
    $response = $this->postJson('/chat/message', [
        'message' => 'How do I register an account?',
    ]);

    $response->assertOk()->assertJsonStructure(['reply']);

    expect($response->json('reply'))->toContain('register');
});

test('chat answers a forgotten password question from the faq', function () {
    $response = $this->postJson('/chat/message', [
        'message' => 'What if I forgot my password?',
    ]);

    expect($response->json('reply'))->toContain('Forgot your password?');
});

test('chat answers a how it works question with the service overview', function () {
    $response = $this->postJson('/chat/message', [
        'message' => 'How it works?',
    ]);

    expect($response->json('reply'))
        ->toContain('Sign up for a free account')
        ->not->toContain('You can register with a login');
});

test('chat reflects the current plan prices', function () {
    $response = $this->postJson('/chat/message', [
        'message' => 'How much does the paid plan cost?',
    ]);

    expect($response->json('reply'))->toContain('$1')->toContain('$5');
});

test('chat does not answer unrelated identity questions', function () {
    $modelQuestion = $this->postJson('/chat/message', [
        'message' => "What's LLM model under hood?",
    ]);

    $botQuestion = $this->postJson('/chat/message', [
        'message' => 'Are you gemini or deepseek?',
    ]);

    expect($modelQuestion->json('reply'))->toContain('I could not find an answer');
    expect($botQuestion->json('reply'))->toContain('I could not find an answer');
});

test('chat gives the fallback message for unrelated questions', function () {
    $response = $this->postJson('/chat/message', [
        'message' => 'What is the meaning of life?',
    ]);

    expect($response->json('reply'))->toContain('I could not find an answer');
});

test('chat rejects an empty message', function () {
    $this->postJson('/chat/message', ['message' => ''])
        ->assertUnprocessable();
});

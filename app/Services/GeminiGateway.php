<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiGateway
{
    public function isConfigured(): bool
    {
        return filled(config('services.gemini.api_key'));
    }

    /**
     * Ask a question to the Gemini model.
     */
    public function ask(string $question, string $systemPrompt): string
    {
        $response = Http::timeout(30)->post($this->endpoint(), [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $systemPrompt."\n\nVisitor question: ".$question],
                    ],
                ],
            ],
            'generationConfig' => [
                'maxOutputTokens' => 400,
                'temperature' => 0.4,
            ],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Gemini request failed: '.$response->body());
        }

        $text = $response->json('candidates.0.content.parts.0.text');

        if (! is_string($text) || trim($text) === '') {
            throw new RuntimeException('Gemini returned an empty response');
        }

        return trim($text);
    }

    private function endpoint(): string
    {
        return rtrim(config('services.gemini.base_url'), '/')
            .'/v1beta/models/'.config('services.gemini.model')
            .':generateContent?key='.config('services.gemini.api_key');
    }
}

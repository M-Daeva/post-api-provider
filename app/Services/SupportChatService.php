<?php

namespace App\Services;

use Throwable;

class SupportChatService
{
    public function __construct(
        private GeminiGateway $gemini,
        private FaqService $faq,
    ) {
        //
    }

    /**
     * Answer a support question. Uses the Gemini free tier when configured,
     * otherwise (or on failure) falls back to the static FAQ.
     */
    public function answer(string $question): string
    {
        if ($this->gemini->isConfigured()) {
            try {
                return $this->gemini->ask($question, $this->systemPrompt());
            } catch (Throwable) {
                // Fall back to the static FAQ below.
            }
        }

        return $this->faq->answer($question);
    }

    private function systemPrompt(): string
    {
        $faq = collect($this->faq->entries())
            ->map(fn (array $entry) => "Q: {$entry['question']}\nA: {$entry['answer']}")
            ->implode("\n\n");

        return <<<PROMPT
You are the support assistant for "Posts API", a service that gives developers a private posts API.
Answer the visitor's question using only the information in the FAQ below. Be friendly, short and concrete.
If the question is not covered by the FAQ, say that you can only help with registration, payments and API usage, and point to the documentation page (/docs).

FAQ:
{$faq}
PROMPT;
    }
}

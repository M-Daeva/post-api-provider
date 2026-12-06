<?php

namespace App\Services;

class FaqService
{
    /**
     * Static FAQ used as the chatbot fallback and as context for the LLM.
     *
     * @return array<int, array{question: string, answer: string}>
     */
    public function entries(): array
    {
        return [
            [
                'question' => 'How do I register an account?',
                'answer' => 'You can register with a login, email address and password, or sign up with your Google account using the "Continue with Google" button on the login page. Registration is free.',
            ],
            [
                'question' => 'How do I get an API key?',
                'answer' => 'Sign in and open your dashboard, then click "Create API key". Your key is shown exactly once, so copy it immediately. You can regenerate it at any time from the dashboard.',
            ],
            [
                'question' => 'How do I use the API key?',
                'answer' => 'Send your key in the X-API-Key header of every request, for example: curl -H "X-API-Key: pk_..." https://example.com/api/posts. Treat your key like a password and never share it.',
            ],
            [
                'question' => 'What are the rate limits?',
                'answer' => 'Free API keys can make up to 5 requests per minute. Keys with an active paid plan can make up to 20 requests per minute. When you exceed the limit you will receive a 429 response with a Retry-After header.',
            ],
            [
                'question' => 'How much does the paid plan cost?',
                'answer' => 'Plans are bought with a one-time payment: $0.01 for 30 days of access or $0.10 for 365 days. There is no automatic renewal. Prices are demo amounts and can be changed in the application configuration.',
            ],
            [
                'question' => 'Which payment methods are supported?',
                'answer' => 'You can pay by Visa or Mastercard (and other cards) through Stripe Checkout, or with crypto: USDC or USDT on the Solana or Arbitrum networks.',
            ],
            [
                'question' => 'Why are the prices so low?',
                'answer' => 'This is a demo project. Payments run in test/sandbox mode and no real money is charged. The prices are configurable, so they can be set to realistic values for production.',
            ],
            [
                'question' => 'What happens if I do not use the API?',
                'answer' => 'To keep the service tidy, accounts that make no API requests for 24 hours are automatically deleted. You will receive a warning email 1 hour before deletion. Paid users are exempt while their paid period is active.',
            ],
            [
                'question' => 'Which endpoints are available?',
                'answer' => 'There are three endpoints: GET /posts to list your posts with limit and skip parameters, GET /posts/{id} to fetch a single post, and POST /posts/add to create a new post in your private list.',
            ],
            [
                'question' => 'Do users share the same posts?',
                'answer' => 'No. Every user gets a private copy of the first 30 posts, stored separately in the database. Posts you add or edit are visible only to you.',
            ],
        ];
    }

    /**
     * Pick the FAQ entry whose text shares the most keywords with the
     * question. Returns a fallback message when nothing matches.
     */
    public function answer(string $question): string
    {
        $bestAnswer = null;
        $bestScore = 0;

        foreach ($this->entries() as $entry) {
            $score = $this->score($question, $entry['question'].' '.$entry['answer']);

            if ($score > $bestScore) {
                $bestAnswer = $entry['answer'];
                $bestScore = $score;
            }
        }

        return $bestAnswer ?? 'I could not find an answer to that question. Please check the documentation page or try asking about registration, payments, API keys, or rate limits.';
    }

    private function score(string $question, string $text): int
    {
        $score = 0;

        foreach ($this->keywords($question) as $word) {
            if (stripos($text, $word) !== false) {
                $score++;
            }
        }

        return $score;
    }

    /**
     * @return array<int, string>
     */
    private function keywords(string $text): array
    {
        return array_values(array_filter(
            str_word_count(strtolower($text), 1),
            fn (string $word) => strlen($word) > 2,
        ));
    }
}

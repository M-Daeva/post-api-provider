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
                'question' => 'I forgot my password. How do I reset it?',
                'answer' => 'Click "Forgot your password?" on the login page and enter your email address. We will email you a link to set a new password. If you signed up with Google, just use "Continue with Google" — Google accounts do not have a password stored with us.',
            ],
            [
                'question' => 'How does the service work?',
                'answer' => 'Sign up for a free account, create an API key on your dashboard, then call the API with the X-API-Key header. You can list, read and add posts with GET /api/posts, GET /api/posts/{id} and POST /api/posts/add. Free keys allow 5 requests per minute, paid keys 20.',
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
                'question' => 'How much does the paid plan cost? What are the prices?',
                'answer' => 'Plans are bought with a one-time payment: $1 for 30 days of access or $5 for 365 days. There is no automatic renewal. Prices are demo amounts and can be changed in the application configuration.',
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
     * Pick the FAQ entry that best matches the question. A match needs at
     * least one keyword shared with the entry question or two keywords
     * found in its answer; otherwise a fallback message is returned.
     */
    public function answer(string $question): string
    {
        $keywords = $this->keywords($question);
        $bestAnswer = null;
        $bestScore = 0;

        foreach ($this->entries() as $entry) {
            $score = $this->score($keywords, $entry['question'], $entry['answer']);

            if ($score > $bestScore) {
                $bestAnswer = $entry['answer'];
                $bestScore = $score;
            }
        }

        if ($bestAnswer === null || $bestScore < 2) {
            return 'I could not find an answer to that question. Please check the documentation page or try asking about registration, password reset, payments, API keys, or rate limits.';
        }

        return $bestAnswer;
    }

    /**
     * Score an entry against the question keywords. A keyword shared with
     * the entry question is a strong signal (3 points), one found only in
     * the answer is weaker (1 point).
     *
     * @param  array<int, string>  $keywords
     */
    private function score(array $keywords, string $entryQuestion, string $entryAnswer): int
    {
        $questionWords = $this->keywords($entryQuestion);
        $answerWords = $this->keywords($entryAnswer);
        $score = 0;

        foreach ($keywords as $keyword) {
            if ($this->matchesAny($keyword, $questionWords)) {
                $score += 3;
            } elseif ($this->matchesAny($keyword, $answerWords)) {
                $score += 1;
            }
        }

        return $score;
    }

    /**
     * Whether a keyword matches one of the entry words, tolerating light
     * variants: "passwords" matches "password", "forgot" matches
     * "forgotten".
     *
     * @param  array<int, string>  $words
     */
    private function matchesAny(string $keyword, array $words): bool
    {
        foreach ($words as $word) {
            if ($keyword === $word || str_starts_with($keyword, $word) || str_starts_with($word, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lowercase words longer than 2 characters, without filler/pronoun
     * words that would only add noise to the scoring. Apostrophes split
     * words so that "what's" becomes "what" and "s", not one token.
     *
     * @return array<int, string>
     */
    private function keywords(string $text): array
    {
        return array_values(array_filter(
            str_word_count(str_replace("'", ' ', strtolower($text)), 1),
            fn (string $word) => ! in_array($word, self::STOP_WORDS, true) && strlen($word) > 2,
        ));
    }

    /**
     * @var array<int, string>
     */
    private const STOP_WORDS = [
        'a', 'an', 'the', 'and', 'or', 'but', 'for', 'nor', 'so',
        'i', 'me', 'my', 'we', 'our', 'us', 'you', 'your', 'it', 'its', 'they', 'them', 'their',
        'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am',
        'do', 'does', 'did', 'done',
        'have', 'has', 'had', 'having',
        'will', 'would', 'shall', 'should', 'can', 'could', 'may', 'might', 'must',
        'to', 'of', 'in', 'on', 'at', 'with', 'about', 'from', 'as', 'than',
        'that', 'this', 'these', 'those', 'there', 'here',
        'not', 'no', 'yes', 'when', 'where', 'which', 'who', 'why', 'what', 'how', 'if',
    ];
}

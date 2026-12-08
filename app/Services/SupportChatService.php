<?php

namespace App\Services;

class SupportChatService
{
    public function __construct(
        private FaqService $faq,
    ) {
        //
    }

    /**
     * Answer a support question from the static FAQ.
     */
    public function answer(string $question): string
    {
        return $this->faq->answer($question);
    }
}

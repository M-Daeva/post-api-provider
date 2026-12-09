<?php

namespace App\Notifications;

class WhatsAppMessage
{
    /**
     * The lines of the message.
     *
     * @var list<string>
     */
    public array $lines = [];

    /**
     * Add a line of text to the message.
     */
    public function line(string $line): static
    {
        $this->lines[] = $line;

        return $this;
    }

    /**
     * The full message content (lines joined by newlines).
     */
    public function content(): string
    {
        return implode("\n", $this->lines);
    }
}

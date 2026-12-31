<?php

namespace App\Assistant;

/**
 * A finished answer and how it ended.
 */
final readonly class Reply
{
    public function __construct(
        public string $text,
        public ?string $stopReason,
        public ?string $model = null,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
        // Of the input tokens, those read from the cache and those written to it. They are priced differently.
        public ?int $cacheReadTokens = null,
        public ?int $cacheWriteTokens = null,
        // An answer that used tools is written in several requests. The token counts above are then the sum of them all,
        // $costUsd is what they cost together, and $contextTokens is how much of the conversation the last one held.
        public ?float $costUsd = null,
        public ?int $contextTokens = null,
    ) {}

    /**
     * True when the answer is real but ran into the length limit.
     */
    public function cutOff(): bool
    {
        return in_array($this->stopReason, ['max_tokens', 'model_context_window_exceeded'], true) && trim($this->text) !== '';
    }

    /**
     * A plain reason when there is no usable answer, else null.
     */
    public function failure(): ?string
    {
        if ($this->stopReason === 'refusal') {
            return 'Claude declined to answer this question.';
        }

        if (trim($this->text) === '') {
            return 'Claude sent back an empty answer. Ask again.';
        }

        if ($this->cutOff() || in_array($this->stopReason, ['end_turn', 'stop_sequence'], true)) {
            return null;
        }

        return 'The answer stopped before it was finished. Ask again.';
    }
}

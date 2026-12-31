<?php

namespace App\Assistant;

use RuntimeException;

/**
 * The answer could not be produced. The message is written for the person asking.
 */
class AssistantError extends RuntimeException
{
    public function __construct(string $message, public readonly string $partial = '', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}

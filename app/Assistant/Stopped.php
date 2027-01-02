<?php

namespace App\Assistant;

/**
 * The person stopped the answer while it was being written. What was written until then is kept as the answer.
 */
class Stopped extends AssistantError
{
    /**
     * @param  Reply|null  $reply  What the stopped answer is known to have used, where the assistant can tell.
     */
    public function __construct(string $partial = '', public readonly ?Reply $reply = null)
    {
        parent::__construct('This answer was stopped.', $partial);
    }
}

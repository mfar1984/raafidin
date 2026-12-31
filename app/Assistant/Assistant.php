<?php

namespace App\Assistant;

interface Assistant
{
    /**
     * Asks for the next answer in a conversation.
     *
     * @param  list<array{role: string, content: string, files?: list<\App\Models\ChatFile>}>  $messages  The conversation, ending with the new question. A question may carry files.
     * @param  callable(string): void  $onText  Called with each piece of the answer as it arrives.
     *
     * @throws AssistantError when no answer could be produced.
     */
    public function answer(string $system, array $messages, callable $onText): Reply;
}

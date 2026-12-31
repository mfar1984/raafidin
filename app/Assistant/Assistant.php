<?php

namespace App\Assistant;

interface Assistant
{
    /**
     * Asks for the next answer in a conversation.
     *
     * @param  list<array{role: string, content: string, files?: list<\App\Models\ChatFile>, context?: string}>  $messages  The conversation, ending with the new question. A question may carry files, and the details of a case whose folder came with it.
     * @param  callable(string): void  $onText  Called with each piece of the answer as it arrives.
     * @param  (callable(?string): void)|null  $onProgress  Called while the answer is being worked out, before and between its pieces:
     *                                                     with a short line saying what the assistant is working on, or with null when it is only still busy.
     * @param  Tools|null  $tools  What the assistant may do on the server while it answers, such as changing a case's workflow.
     *
     * @throws AssistantError when no answer could be produced.
     */
    public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null, ?Tools $tools = null): Reply;
}

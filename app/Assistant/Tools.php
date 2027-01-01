<?php

namespace App\Assistant;

/**
 * Things the assistant may do on the server while it writes an answer, beyond writing text.
 */
interface Tools
{
    /**
     * The tools as Claude is told about them, under the PHP SDK's names.
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(): array;

    /**
     * Does what one tool call asks. Never throws: a call that cannot be carried out
     * comes back as an error with the reason, for the assistant to read.
     * A call may also give back content blocks (a document it opened), which follow the results.
     *
     * @return array{text: string, error: bool, blocks?: list<array<string, mixed>>}
     */
    public function run(string $name, mixed $input): array;

    /**
     * Called when the calls the assistant made together have all been run.
     */
    public function settled(): void;
}

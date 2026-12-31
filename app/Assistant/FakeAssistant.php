<?php

namespace App\Assistant;

/**
 * A fixed sample reply that calls nobody. For tests, and for trying the chat
 * screen on a computer with no API key. Never used when APP_ENV is production.
 */
class FakeAssistant implements Assistant
{
    public const SAMPLE = <<<'TEXT'
**This is a sample reply, not legal information.** No AI is connected on this computer, so the text below only shows how an answer is laid out.

A statement of law is followed by the number of its source [1]. A second point can rely on another source [2], and the first can be used again [1].

- A list item
- Another list item, with **bold** text

When a document is asked for, it appears as a draft that can be copied or downloaded:

<draft title="Sample letter, first draft">
^ **SAMPLE LETTER**

Our ref: [reference]
Date: [date]

1. This paragraph stands in for the body of the letter.

Yours faithfully,
[Firm name]
</draft>

<source n="1" kind="Act" cite="Sample Act 0000, section 1">A sample source, to show where the Act and section are named.</source>
<source n="2" kind="Case" cite="Sample v Sample [0000] 0 MLJ 0">A second sample source.</source>

<next>
What does a real answer look like?
</next>
TEXT;

    public function answer(string $system, array $messages, callable $onText, ?callable $onProgress = null): Reply
    {
        // A few sample lines of "what it is working on", as Claude sends while it thinks.
        foreach (['Reading the question.', 'Looking at what was attached.', 'Putting the sample answer in order.'] as $line) {
            if ($onProgress) {
                $onProgress($line);
            }
            if (! app()->runningUnitTests()) {
                usleep(900000);
            }
        }

        // Names the files that arrived, so attaching can be tried without a key.
        $names = [];
        foreach ($messages as $message) {
            foreach ($message['files'] ?? [] as $file) {
                $names[] = $file->name.' ('.$file->kind.')';
            }
        }
        $told = array_filter(array_column($messages, 'context'));

        $text = ($names ? 'Files that reached the assistant in this chat: '.implode(', ', $names).".\n\n" : '')
            .($told ? "Case details that reached the assistant:\n\n".implode("\n\n", array_map(fn (string $c) => '- '.str_replace("\n", "\n- ", $c), $told))."\n\n" : '')
            .self::SAMPLE;

        foreach (mb_str_split($text, 24) as $piece) {
            $onText($piece);

            if (! app()->runningUnitTests()) {
                usleep(40000);
            }
        }

        return new Reply($text, 'end_turn', 'sample', 1200, 300);
    }
}

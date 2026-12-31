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

    public function answer(string $system, array $messages, callable $onText): Reply
    {
        // Names the files that arrived, so attaching can be tried without a key.
        $names = [];
        foreach ($messages as $message) {
            foreach ($message['files'] ?? [] as $file) {
                $names[] = $file->name.' ('.$file->kind.')';
            }
        }
        $text = ($names ? 'Files that reached the assistant in this chat: '.implode(', ', $names).".\n\n" : '').self::SAMPLE;

        foreach (mb_str_split($text, 24) as $piece) {
            $onText($piece);

            if (! app()->runningUnitTests()) {
                usleep(40000);
            }
        }

        return new Reply($text, 'end_turn', 'sample', 1200, 300);
    }
}

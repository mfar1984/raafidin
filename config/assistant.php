<?php

return [

    /*
    | "claude" asks Claude through the Anthropic API. "fake" gives a fixed sample
    | reply without calling anyone; it is for tests and for trying the screens on
    | a computer with no API key, and is refused when APP_ENV is production.
    */
    'driver' => env('ASSISTANT_DRIVER', 'claude'),

    /*
    | The Claude API key. It stays on the server: it is never sent to the browser.
    */
    'key' => env('ANTHROPIC_API_KEY'),

    'model' => env('ASSISTANT_MODEL', 'claude-opus-5-6'),

    /*
    | How hard the model works on each answer: low, medium, high, xhigh or max.
    | Higher is more careful, slower and costs more.
    */
    'effort' => env('ASSISTANT_EFFORT', 'high'),

    /*
    | The most tokens one answer may use, the model's own reasoning included.
    */
    'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 32000),

    /*
    | When a chat has grown past this many tokens, its earlier questions are
    | archived before the next one: kept for reading, no longer sent to Claude.
    */
    'archive_after_tokens' => (int) env('ASSISTANT_ARCHIVE_AFTER_TOKENS', 400000),

    'question_max_chars' => 20000,

    /*
    | While Claude thinks, it can send short lines saying what it is working on,
    | which the chat shows during the wait. Set to false to ask without them.
    */
    'thinking_titles' => (bool) env('ASSISTANT_THINKING_TITLES', true),

    /*
    | An answer goes on being written on the server after the person has left
    | the page, and says every second or two that it is still alive. When
    | nothing has been heard for this many seconds the work is taken as dead,
    | and the question is shown as not answered.
    */
    'stale_seconds' => (int) env('ASSISTANT_STALE_SECONDS', 240),

    /*
    | List prices in US dollars for a million tokens, used to show what each
    | answer cost. Check them against https://claude.com/pricing when the model
    | changes. cache_write is the 5-minute cache, which is the one the chat uses.
    */
    'prices' => [
        'claude-opus-5-6' => ['input' => 4.00, 'output' => 20.00, 'cache_read' => 0.20, 'cache_write' => 5.00],
        'claude-opus-5-5' => ['input' => 4.00, 'output' => 20.00, 'cache_read' => 0.20, 'cache_write' => 5.00],
        'claude-opus-5' => ['input' => 5.00, 'output' => 25.00, 'cache_read' => 0.50, 'cache_write' => 6.25],
        'claude-opus-4-8' => ['input' => 5.00, 'output' => 25.00, 'cache_read' => 0.50, 'cache_write' => 6.25],
        'claude-sonnet-5-6' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.10, 'cache_write' => 2.50],
        'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.10, 'cache_write' => 2.50],
        'claude-sonnet-5' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.20, 'cache_write' => 2.50],
        // Haiku costs five times as much once the prompt is over 100,000 tokens.
        'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50, 'cache_read' => 0.01, 'cache_write' => 0.125,
            'over' => ['tokens' => 100000, 'input' => 0.50, 'output' => 2.50, 'cache_read' => 0.05, 'cache_write' => 0.625]],
    ],

    /*
    | Ringgit for one US dollar. When set, the cost of an answer is also shown
    | in ringgit. Leave empty to show US dollars only.
    */
    'myr_rate' => env('ASSISTANT_MYR_RATE') ? (float) env('ASSISTANT_MYR_RATE') : null,

    /*
    | Files attached to a question. A file is sent to Claude again with every
    | later question in the same part of the chat, so the total is capped too.
    */
    'files' => [
        'types' => ['pdf', 'docx', 'xlsx', 'pptx', 'csv', 'txt', 'md', 'png', 'jpg', 'jpeg'],
        'per_question' => 10,
        // A case folder brought into a chat may carry more files than that, up to this many in one question.
        'folder_files' => 150,
        'pdf_mb' => 30,
        'other_mb' => 10,
        // The most that one part of a chat may hold, counted as sent to Claude.
        'chat_mb' => (int) env('ASSISTANT_FILES_CHAT_MB', 40),
        // Claude reads at most this many PDF pages in one request.
        'pdf_pages' => 600,
        // Text taken from a Word, Excel, PowerPoint or text file. About four characters make one token.
        'text_chars' => 800000,
        // Pictures larger than this are made smaller before they are sent; Claude does not use more detail.
        'image_edge' => 2576,
        'image_bytes' => 5 * 1024 * 1024,
        // Uploads that were never sent with a question are deleted after this many hours.
        'unused_hours' => 24,
    ],

];

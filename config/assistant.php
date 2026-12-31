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
    'archive_after_tokens' => (int) env('ASSISTANT_ARCHIVE_AFTER_TOKENS', 150000),

    'question_max_chars' => 20000,

];

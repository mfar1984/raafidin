<?php

namespace App\Support;

use App\Assistant\Stopped;
use App\Models\ChatMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * An answer while it is being written. The request that asked the question goes on writing the answer after the
 * person has left the page, so what is written so far is kept with the question every second or two. A page opened
 * later reads it from there, and a request to stop the answer is seen here.
 */
final class LiveAnswer
{
    /** How often, in seconds, the question is told how far the answer has got. */
    private const EVERY = 1.5;

    private string $text = '';

    /** @var list<string> */
    private array $lines = [];

    private float $saved = 0.0;

    public function __construct(private readonly ChatMessage $question) {}

    /**
     * A question whose answer has shown no sign of life since this time is taken as abandoned:
     * the server was restarted, or the work was killed.
     */
    public static function cutoff(): Carbon
    {
        return now()->subSeconds(max(30, (int) config('assistant.stale_seconds', 240)));
    }

    /**
     * A piece of the answer arrived.
     *
     * @throws Stopped when the person has asked for the answer to be stopped.
     */
    public function wrote(string $piece): void
    {
        $this->text .= $piece;
        $this->beat();
    }

    /**
     * The assistant said what it is working on. Only the last few lines are kept.
     */
    public function note(string $line): void
    {
        $this->lines[] = mb_substr($line, 0, 300);
        $this->lines = array_slice($this->lines, -8);
    }

    public function text(): string
    {
        return $this->text;
    }

    /**
     * Shows the work is alive, saves how far it has got, and looks for a request to stop.
     * It does so at most once every second or two, however often it is called.
     *
     * @throws Stopped when the person has asked for the answer to be stopped.
     */
    public function beat(): void
    {
        if (microtime(true) - $this->saved < self::EVERY) {
            return;
        }

        $this->saved = microtime(true);
        $row = DB::table('chat_messages')->where('id', $this->question->id);
        $row->update(['working_at' => now(), 'so_far' => $this->text, 'doing' => json_encode($this->lines, JSON_UNESCAPED_UNICODE)]);

        if ($row->value('stop_asked')) {
            throw new Stopped($this->text);
        }
    }

    /**
     * The answer is saved as a message of its own, so the question no longer carries it.
     */
    public function end(): void
    {
        DB::table('chat_messages')->where('id', $this->question->id)
            ->update(['working_at' => null, 'so_far' => null, 'doing' => null, 'stop_asked' => false]);
    }
}

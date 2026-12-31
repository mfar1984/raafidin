<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['user_id', 'title', 'asked_at'])]
class Chat extends Model
{
    protected function casts(): array
    {
        return ['asked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class)->orderBy('id');
    }

    /**
     * Questions paired with their answers, in order.
     *
     * @param  Collection<int, ChatMessage>  $messages
     * @return list<array{question: ChatMessage, answer: ?ChatMessage}>
     */
    public static function turns(Collection $messages): array
    {
        $turns = [];

        foreach ($messages as $message) {
            if ($message->role === 'user') {
                $turns[] = ['question' => $message, 'answer' => null];
            } elseif ($turns && $turns[array_key_last($turns)]['answer'] === null) {
                $turns[array_key_last($turns)]['answer'] = $message;
            }
        }

        return $turns;
    }

    /**
     * What Claude is sent as the conversation so far: the current part only,
     * and only the turns that were answered in full. Always the stored text,
     * unchanged, so the same history is sent every time.
     *
     * @return list<array{role: string, content: string}>
     */
    public function history(): array
    {
        $history = [];

        foreach (static::turns($this->messages()->where('part', 0)->get()) as $turn) {
            $answer = $turn['answer'];

            if ($answer && $answer->error === null && $answer->content !== '') {
                $history[] = ['role' => 'user', 'content' => $turn['question']->content];
                $history[] = ['role' => 'assistant', 'content' => $answer->content];
            }
        }

        return $history;
    }

    /**
     * Archives the current part when the last answer shows the chat has grown past the limit.
     * Returns the number of the new archived part, or null when nothing was archived.
     */
    public function archiveIfLong(int $limit): ?int
    {
        $last = $this->messages()->where('part', 0)->where('role', 'assistant')->whereNotNull('input_tokens')->latest('id')->first();

        if (! $last || $last->input_tokens + $last->output_tokens <= $limit) {
            return null;
        }

        $part = (int) $this->messages()->max('part') + 1;
        $this->messages()->where('part', 0)->update(['part' => $part, 'archived_at' => now()]);

        return $part;
    }
}

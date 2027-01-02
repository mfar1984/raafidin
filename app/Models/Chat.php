<?php

namespace App\Models;

use App\Support\LiveAnswer;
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
     * An answer the person stopped counts too, as far as it was written, because the question that follows
     * usually builds on it. Where nothing had been written yet, the question stands alone and the next one follows it.
     *
     * @return list<array{role: string, content: string, files?: list<ChatFile>}>
     */
    public function history(): array
    {
        $history = [];

        foreach (static::turns($this->messages()->where('part', 0)->with('files')->get()) as $turn) {
            $answer = $turn['answer'];

            if (! $answer || $answer->error !== null) {
                continue;
            }

            $said = trim($answer->content) !== '';

            if ($said || $answer->stop_reason === 'stopped') {
                $history[] = ['role' => 'user', 'content' => $turn['question']->content, 'files' => $turn['question']->files->all()]
                    + ($turn['question']->context === null ? [] : ['context' => $turn['question']->context]);
            }
            if ($said) {
                $history[] = ['role' => 'assistant', 'content' => $answer->content];
            }
        }

        return $history;
    }

    /**
     * The question whose answer is being written right now, if there is one.
     */
    public function answering(): ?ChatMessage
    {
        return $this->messages()->where('role', 'user')->where('working_at', '>', LiveAnswer::cutoff())->reorder()->latest('id')->first();
    }

    /**
     * True when the last answer shows the current part has grown past the limit,
     * so the next question will start a new part.
     */
    public function isLong(int $limit): bool
    {
        $last = $this->messages()->where('part', 0)->where('role', 'assistant')->whereNotNull('input_tokens')->latest('id')->first();

        // An answer written in several requests counted the conversation several times; context_tokens is its size once.
        return $last !== null && ($last->context_tokens ?? $last->input_tokens + $last->output_tokens) > $limit;
    }

    /**
     * The cases whose folders were brought into the current part of the chat.
     *
     * @return list<int>
     */
    public function caseIds(): array
    {
        $byFile = ChatFile::query()
            ->join('chat_file_chat_message as link', 'link.chat_file_id', '=', 'chat_files.id')
            ->join('chat_messages as m', 'm.id', '=', 'link.chat_message_id')
            ->where('m.chat_id', $this->id)->where('m.part', 0)
            ->whereNotNull('link.folder')->whereNotNull('chat_files.legal_case_id')
            ->distinct()->orderBy('chat_files.legal_case_id')->pluck('chat_files.legal_case_id')
            ->map(fn ($id) => (int) $id)->all();

        // A question also names its cases itself, for a folder that came into the chat without any of its files.
        $named = $this->messages()->where('part', 0)->whereNotNull('case_ids')->pluck('case_ids')->flatten()->map(fn ($id) => (int) $id)->all();
        $all = array_values(array_unique(array_merge($byFile, $named)));
        sort($all);

        return $all;
    }

    /**
     * The size of the files Claude is sent with the current part, in bytes.
     * A file attached to two questions is sent twice, so it counts twice.
     */
    public function sentBytes(): int
    {
        return (int) $this->partFiles()->sum('sent_size');
    }

    /**
     * The files of the current part, one entry for each time a question carries one.
     *
     * @return \Illuminate\Support\Collection<int, ChatFile>
     */
    public function partFiles(): \Illuminate\Support\Collection
    {
        return ChatFile::query()->select('chat_files.*')
            ->join('chat_file_chat_message as link', 'link.chat_file_id', '=', 'chat_files.id')
            ->join('chat_messages as m', 'm.id', '=', 'link.chat_message_id')
            ->where('m.chat_id', $this->id)->where('m.part', 0)
            ->get()->toBase();
    }

    /**
     * Deletes the chat with its questions and answers. A file that only this chat used is deleted too;
     * one that is in a case folder, or that another chat used, stays.
     */
    public function deleteWithFiles(): void
    {
        $files = ChatFile::whereHas('messages', fn ($m) => $m->where('chat_id', $this->id))->get();
        $this->delete();
        foreach ($files as $file) {
            // (A file the assistant took out of a case folder is kept until it can no longer be put back.)
            if ($file->legal_case_id === null && $file->removed_at === null && ! $file->messages()->exists()) {
                $file->deleteWithContents();
            }
        }
    }

    /**
     * Archives the current part when the last answer shows the chat has grown past the limit.
     * Returns the number of the new archived part, or null when nothing was archived.
     */
    public function archiveIfLong(int $limit): ?int
    {
        if (! $this->isLong($limit)) {
            return null;
        }

        $part = (int) $this->messages()->max('part') + 1;
        $this->messages()->where('part', 0)->update(['part' => $part, 'archived_at' => now()]);

        return $part;
    }
}

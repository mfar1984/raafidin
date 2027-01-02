<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * A file someone attached to a question or put in a case folder. Kept in private storage, never under public/.
 */
#[Fillable(['user_id', 'name', 'kind', 'size', 'path', 'sent_path', 'sent_mime', 'sent_size', 'pages', 'legal_case_id', 'digest', 'removed_from', 'removed_at'])]
class ChatFile extends Model
{
    /** How long a file the assistant took out of a case folder is kept, so that it can be put back. */
    public const KEEP_DAYS = 30;

    protected function casts(): array
    {
        return ['removed_at' => 'datetime'];
    }

    /**
     * Deletes for good the files the assistant took out of case folders longer ago than they are kept.
     * One that a chat used stays with that chat, like any file taken out of a folder.
     */
    public static function purgeRemoved(): void
    {
        foreach (self::whereNotNull('removed_at')->where('removed_at', '<', now()->subDays(self::KEEP_DAYS))->get() as $file) {
            if ($file->messages()->exists()) {
                $file->update(['removed_from' => null, 'removed_at' => null]);
            } else {
                $file->deleteWithContents();
            }
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): BelongsToMany
    {
        return $this->belongsToMany(ChatMessage::class);
    }

    /**
     * The bytes Claude is sent, or null when the file is no longer on the server.
     */
    public function sentContents(): ?string
    {
        return Storage::disk('local')->get($this->sent_path);
    }

    public function legalCase(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class);
    }

    /**
     * Takes the file out of its case folder. A chat that used it keeps it; otherwise it is deleted.
     */
    public function leaveCase(): void
    {
        if ($this->messages()->exists()) {
            $this->update(['legal_case_id' => null]);
        } else {
            $this->deleteWithContents();
        }
    }

    public function deleteWithContents(): void
    {
        Storage::disk('local')->delete(array_unique([$this->path, $this->sent_path]));
        $this->delete();
    }

    /**
     * @return array{id: int, name: string, size: int, kind: string, pages: ?int, added: ?string}
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'size' => $this->size,
            'kind' => $this->kind,
            'pages' => $this->pages,
            'added' => $this->created_at?->toIso8601String(),
        ];
    }
}

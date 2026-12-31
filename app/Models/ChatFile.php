<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * A file someone attached to a question. Kept in private storage, never under public/.
 */
#[Fillable(['user_id', 'name', 'kind', 'size', 'path', 'sent_path', 'sent_mime', 'sent_size', 'pages'])]
class ChatFile extends Model
{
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

    public function deleteWithContents(): void
    {
        Storage::disk('local')->delete(array_unique([$this->path, $this->sent_path]));
        $this->delete();
    }

    /**
     * @return array{id: int, name: string, size: int, kind: string, added: ?string}
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'size' => $this->size,
            'kind' => $this->kind,
            'added' => $this->created_at?->toIso8601String(),
        ];
    }
}

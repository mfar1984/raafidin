<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['chat_id', 'role', 'content', 'part', 'archived_at', 'stop_reason', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'cost_usd', 'context', 'error'])]
class ChatMessage extends Model
{
    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    /**
     * The files attached to this question, in the order they were added.
     */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(ChatFile::class)->withPivot('position', 'folder')->orderByPivot('position');
    }
}

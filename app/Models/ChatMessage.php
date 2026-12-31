<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['chat_id', 'role', 'content', 'part', 'archived_at', 'stop_reason', 'model', 'input_tokens', 'output_tokens', 'error'])]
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
}

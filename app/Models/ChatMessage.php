<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['chat_id', 'role', 'content', 'part', 'archived_at', 'stop_reason', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'cost_usd', 'context', 'error', 'workflow_changes', 'context_tokens', 'library', 'bank', 'case_ids', 'working_at', 'so_far', 'doing', 'stop_asked'])]
class ChatMessage extends Model
{
    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'workflow_changes' => 'array', 'library' => 'array', 'bank' => 'array', 'case_ids' => 'array',
            'working_at' => 'datetime', 'doing' => 'array', 'stop_asked' => 'boolean'];
    }

    /**
     * What this answer changed (kind "workflow", "notes", "bundles", "templates", "files" for files it took out of a case folder, or "case" for a case it registered), as the chat screen shows it:
     * without the copy of how things were before, which is kept for undoing.
     *
     * @return list<array{case: int, kind: string, name: string, lines: list<string>, undone: bool}>|null
     */
    public function workflowChanges(): ?array
    {
        // (Not named "changes": Eloquent keeps a list of its own under that name.)
        $changes = $this->workflow_changes;

        return $changes
            ? array_map(fn (array $c) => ['case' => $c['case'], 'kind' => $c['kind'] ?? 'workflow', 'name' => $c['name'], 'lines' => $c['lines'], 'undone' => ! empty($c['undone'])], $changes)
            : null;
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

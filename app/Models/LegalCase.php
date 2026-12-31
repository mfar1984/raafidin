<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A case of the firm: who it is for, the workflow it follows, its bundles, and a folder of documents.
 * (PHP keeps the word "case" for itself, so the class is named LegalCase.)
 */
#[Fillable(['user_id', 'name', 'client', 'authority', 'number', 'flow', 'bundles'])]
class LegalCase extends Model
{
    protected function casts(): array
    {
        return ['flow' => 'array', 'bundles' => 'array'];
    }

    /**
     * The documents in the case folder, newest first.
     */
    public function files(): HasMany
    {
        return $this->hasMany(ChatFile::class)->latest('id');
    }

    /**
     * Deletes the case. A folder file that a chat still uses stays with that chat; the rest are deleted.
     */
    public function deleteWithFolder(): void
    {
        $this->files()->get()->each->leaveCase();
        $this->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'client' => $this->client,
            'authority' => $this->authority,
            'number' => $this->number,
            'updated' => $this->updated_at?->toIso8601String(),
            'flow' => $this->flow,
            'bundles' => $this->bundles ?? [],
            'files' => $this->files->map->summary()->all(),
        ];
    }
}

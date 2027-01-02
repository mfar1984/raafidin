<?php

namespace App\Models;

use App\Support\Bundles;
use App\Support\CaseNotes;
use App\Support\Workflow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A case of the firm: who it is for, the workflow it follows, its bundles, and a folder of documents.
 * (PHP keeps the word "case" for itself, so the class is named LegalCase.)
 */
#[Fillable(['user_id', 'name', 'client', 'authority', 'number', 'flow', 'bundles', 'notes'])]
class LegalCase extends Model
{
    protected function casts(): array
    {
        return ['flow' => 'array', 'bundles' => 'array', 'notes' => 'array'];
    }

    /**
     * The documents in the case folder, newest first.
     */
    public function files(): HasMany
    {
        return $this->hasMany(ChatFile::class)->latest('id');
    }

    /**
     * The people added to the case. They matter only while the firm limits case folders to them.
     */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * May this person open the case? Everyone may, unless the firm limits case folders to the people on each case.
     * Then it is the admins, the partners, whoever registered the case, and the people added to it.
     */
    public function openTo(User $user): bool
    {
        return $user->seesEveryCase() || $this->user_id === $user->id || $this->people()->whereKey($user->id)->exists();
    }

    public function scopeOpenTo(Builder $query, User $user): void
    {
        if (! $user->seesEveryCase()) {
            $query->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhereHas('people', fn (Builder $p) => $p->whereKey($user->id)));
        }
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
     * The case as Claude is told about it when its folder comes into a chat: who the firm acts for,
     * in which role, and where the workflow stands. The documents alone do not say this.
     */
    public function brief(): string
    {
        $flow = $this->flow ?? [];
        $lines = [
            'Case details from the firm\'s register, for the case folder "'.$this->name.'". The firm entered these; they are not taken from the documents.',
            'Case: '.$this->name,
        ];

        if ($this->client !== '') {
            $lines[] = 'The firm acts for: '.$this->client;
        }

        $side = match ($flow['side'] ?? null) {
            'applicant' => 'the side that brings the claim or application (plaintiff, petitioner, purchaser)',
            'respondent' => 'the side that answers the claim or application (defendant, respondent, vendor)',
            default => null,
        };
        $role = trim((string) ($flow['role'] ?? ''));

        if ($role !== '' || $side) {
            $lines[] = 'The client\'s role in this matter: '.($role !== '' && $side ? $role.', '.$side : ($role !== '' ? $role : $side));
        }

        if (! empty($flow['tpl'])) {
            $lines[] = 'Workflow the case follows: '.implode(' + ', array_merge([$flow['tpl']], $flow['added'] ?? []));
        }

        if ($this->authority !== '') {
            $lines[] = 'Court or authority: '.$this->authority;
        }

        if ($this->number !== '') {
            $lines[] = 'Case number: '.$this->number;
        }

        $steps = array_values(array_filter($flow['steps'] ?? [], fn ($step) => empty($step['skipped'])));

        if ($steps) {
            $done = array_values(array_filter($steps, fn ($step) => ! empty($step['done'])));
            $next = collect($steps)->first(fn ($step) => empty($step['done']));
            $lines[] = 'Workflow progress: '.count($done).' '.(count($done) === 1 ? 'step' : 'steps').' marked done so far.'
                .($done ? ' Last step marked done: '.end($done)['name'].'.' : '')
                .($next ? ' First step not yet done: '.$next['name'].'.' : '');
        }

        // Every step with its id, and the folder's files by name: what the assistant needs to change the workflow when asked.
        $lines[] = 'Case id: '.$this->id;
        $listed = Workflow::listing($flow);
        $lines[] = $listed
            ? "Workflow steps, in order. Each line is [step id] stage > step, then where the step stands:\n".implode("\n", $listed)
            : 'Workflow steps: none yet.';

        $names = $this->files()->reorder('id')->pluck('name')->all();
        if ($names) {
            $lines[] = 'Files in the case folder, by name: '.implode('; ', $names);
        }

        if ($this->bundles) {
            $lines[] = 'Bundles of documents of this case: '.implode('; ', array_map(fn ($b) => '[bundle '.$b['id'].'] '.Bundles::title($b).', '.count($b['rows'] ?? []).' '.(count($b['rows'] ?? []) === 1 ? 'document' : 'documents'), $this->bundles)).'.';
        }

        // What the firm and the assistant noted about the case in earlier chats.
        $notes = CaseNotes::listing($this->notes);
        if ($notes) {
            $lines[] = "Case notes, kept from earlier chats and by the lawyers. Each line is [note id] topic (who wrote it, date): the note\n".implode("\n", $notes);
        }

        return implode("\n", $lines);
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
            'notes' => array_values($this->notes ?? []),
            'files' => $this->files->map->summary()->all(),
            'owner' => $this->user_id,
            'people' => $this->people->pluck('id')->all(),
        ];
    }
}
